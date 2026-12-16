<?php

namespace App\Services;

use App\Support\Outbox;
use App\Support\Rest;
use App\Support\Util;
use Illuminate\Support\Facades\DB;

/**
 * ENCOMENDAS: regista pedidos e acompanha o estado.
 *  hybrid → publica OrderCreated e reage a eventos (coreografia); só coordena a compensação.
 *  sync   → coordena as chamadas ao armazém e à faturação por REST, em sequência.
 */
final class Encomendas
{
    public const TERMINAL = ['confirmada', 'rejeitada', 'cancelada'];

    public static function price(string $sku): ?float
    {
        foreach (config('techstore.catalog') as $p) {
            if ($p['sku'] === $sku) {
                return (float) $p['preco'];
            }
        }

        return null;
    }

    public static function find(string $id): ?object
    {
        return DB::selectOne('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    /** Transição de estado só a partir dos estados permitidos → sem regressões por mensagens atrasadas/duplicadas. */
    public static function transition(string $id, array $from, string $to, ?string $note = null, ?string $invoiceId = null): bool
    {
        return DB::transaction(function () use ($id, $from, $to, $note, $invoiceId) {
            $n = DB::affectingStatement(
                'UPDATE orders SET status = ?, updated_at = clock_timestamp(), reason = COALESCE(?, reason), invoice_id = COALESCE(?::uuid, invoice_id)
                 WHERE id = ? AND status = ANY(?::text[])',
                [$to, $note, $invoiceId, $id, '{'.implode(',', $from).'}']);
            if ($n > 0) {
                DB::insert('INSERT INTO order_history(order_id, status, note) VALUES (?, ?, ?)', [$id, $to, $note]);
            }

            return $n > 0;
        });
    }

    /**
     * Regista a encomenda. Com chave de idempotência, um pedido repetido não cria nada de novo.
     * Devolve null se a chave já tiver sido usada (mesmo por um pedido simultâneo).
     */
    public static function create(string $customer, array $items, ?string $key = null): ?string
    {
        $id = Util::uuid();
        $total = Util::money(array_reduce($items, fn ($s, $i) => $s + self::price($i['sku']) * $i['quantity'], 0.0));

        return DB::transaction(function () use ($id, $customer, $items, $total, $key) {
            $n = DB::affectingStatement(
                "INSERT INTO orders(id, customer, items, total, status, idempotency_key) VALUES (?, ?, ?::jsonb, ?, 'pendente', ?)
                 ON CONFLICT (idempotency_key) DO NOTHING",
                [$id, $customer, json_encode($items), $total, $key]);
            if ($n === 0) {
                return null;
            }
            DB::insert("INSERT INTO order_history(order_id, status) VALUES (?, 'pendente')", [$id]);
            if (config('techstore.mode') === 'hybrid') {
                Outbox::enqueue('OrderCreated', $id, ['orderId' => $id, 'customer' => $customer, 'items' => $items, 'total' => $total]);
            }

            return $id;
        });
    }

    public static function findByKey(string $key): ?object
    {
        return DB::selectOne('SELECT * FROM orders WHERE idempotency_key = ?', [$key]);
    }

    public static function formatOrder(object $order): array
    {
        return [
            'id' => $order->id,
            'customer' => $order->customer,
            'items' => json_decode($order->items, true),
            'total' => (float) $order->total,
            'status' => $order->status,
            'invoiceId' => $order->invoice_id,
            'reason' => $order->reason,
            'createdAt' => Util::iso($order->created_at),
            'updatedAt' => Util::iso($order->updated_at),
            'terminal' => in_array($order->status, self::TERMINAL, true),
        ];
    }

    // ── Modo híbrido ────────────────────────────────────────────────────────
    public static function consumer(): array
    {
        return [
            'queue' => 'encomendas.q',
            'bindings' => ['StockReserved', 'StockRejected', 'InvoiceIssued', 'InvoiceFailed', 'StockReleased'],
            'handler' => function (array $msg): void {
                $d = $msg['data'];
                $id = $d['orderId'];
                switch ($msg['type']) {
                    case 'StockReserved':
                        self::transition($id, ['pendente'], 'reservada');
                        break;
                    case 'StockRejected':
                        self::transition($id, ['pendente'], 'rejeitada', $d['reason']);
                        break;
                    case 'InvoiceIssued':
                        self::transition($id, ['pendente', 'reservada'], 'confirmada', null, $d['invoiceId']);
                        break;
                    case 'InvoiceFailed':
                        // falha definitiva (tentativas esgotadas na faturação) → compensação: libertar a reserva
                        if (self::transition($id, ['pendente', 'reservada'], 'em_compensacao', $d['reason'])) {
                            Outbox::enqueue('ReleaseStock', $msg['correlationId'], ['orderId' => $id]);
                        }
                        break;
                    case 'StockReleased':
                        self::transition($id, ['em_compensacao'], 'cancelada');
                        break;
                }
            },
        ];
    }

    // ── Modo síncrono: coordenação por REST e reconciliação ───────────────────
    public static function advanceSync(string $id): void
    {
        $armazem = config('techstore.armazem_url');
        $faturacao = config('techstore.faturacao_url');
        $o = self::find($id);
        if (! $o) {
            return;
        }
        if ($o->status === 'pendente') {
            $r = Rest::call('POST', "$armazem/reservations", ['orderId' => $id, 'items' => json_decode($o->items, true)]);
            if ($r['kind'] === 'ok') {
                self::transition($id, ['pendente'], 'reservada');
            } elseif ($r['kind'] === 'rejected') {
                self::transition($id, ['pendente'], 'rejeitada', $r['body']['reason'] ?? null);

                return;
            } else {
                return; // resultado incerto → a reconciliação retoma
            }
            $o = self::find($id);
        }
        if ($o->status === 'reservada') {
            // mesma política de tentativas do modo híbrido (ver Faturacao::consumer)
            $attempts = config('techstore.invoice_attempts');
            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                $r = Rest::call('POST', "$faturacao/invoices", ['orderId' => $id, 'total' => (float) $o->total], 3,
                    ['Authorization' => 'Bearer '.config('techstore.internal_token')]);
                if ($r['kind'] !== 'failed') {
                    break;
                }
                DB::update('UPDATE orders SET attempts = attempts + 1 WHERE id = ?', [$id]);
                if ($attempt < $attempts) {
                    usleep(config('techstore.invoice_retry_ms') * 1000);
                }
            }
            if ($r['kind'] === 'ok') {
                self::transition($id, ['reservada'], 'confirmada', null, $r['body']['invoiceId'] ?? null);
            } elseif ($r['kind'] === 'failed') {
                // antes de libertar stock confirma-se que não existe fatura (resultado incerto exige reconciliação)
                $chk = Rest::call('GET', "$faturacao/invoices/$id", null, 1);
                if ($chk['kind'] === 'ok') {
                    self::transition($id, ['reservada'], 'confirmada', null, $chk['body']['invoiceId'] ?? null);
                } elseif ($chk['kind'] === 'rejected') {
                    self::transition($id, ['reservada'], 'em_compensacao', "falha na emissão após $attempts tentativas");
                }
            }
            $o = self::find($id);
        }
        if ($o->status === 'em_compensacao') {
            $r = Rest::call('DELETE', "$armazem/reservations/$id");
            if ($r['kind'] === 'ok') {
                self::transition($id, ['em_compensacao'], 'cancelada');
            }
        }
    }

    /**
     * Uma passagem do reconciliador (modo síncrono): retoma encomendas paradas há > 1 s.
     * Começa pelas que esperam há mais tempo por uma tentativa, para as antigas não bloquearem as recentes.
     */
    public static function reconcileOnce(): void
    {
        $rows = DB::select("SELECT id FROM orders WHERE status IN ('pendente','reservada','em_compensacao')
                            AND updated_at < clock_timestamp() - interval '1 second' ORDER BY COALESCE(reconciled_at, created_at) LIMIT 20");
        foreach ($rows as $r) {
            DB::update('UPDATE orders SET reconciled_at = clock_timestamp() WHERE id = ?', [$r->id]);
            self::advanceSync($r->id);
        }
    }
}
