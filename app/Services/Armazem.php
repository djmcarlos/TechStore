<?php

namespace App\Services;

use App\Support\Outbox;
use App\Support\Util;
use Illuminate\Support\Facades\DB;

/** ARMAZÉM: stock e reservas atómicas. Idempotente por orderId. */
final class Armazem
{
    /** @return array{ok: bool, existing: bool, reason?: string, sku?: string} */
    public static function reserve(string $orderId, array $items): array
    {
        $ex = DB::selectOne('SELECT status FROM reservations WHERE order_id = ?', [$orderId]);
        if ($ex) {
            return $ex->status === 'reservada'
                ? ['ok' => true, 'existing' => true]
                : ['ok' => false, 'existing' => true, 'reason' => "reserva {$ex->status}"];
        }
        usort($items, fn ($a, $b) => strcmp($a['sku'], $b['sku'])); // ordem fixa evita deadlocks
        $json = json_encode($items);
        DB::statement('SAVEPOINT r');
        foreach ($items as $it) {
            $n = DB::affectingStatement('UPDATE stock SET quantity = quantity - ? WHERE sku = ? AND quantity >= ?', [$it['quantity'], $it['sku'], $it['quantity']]);
            if ($n === 0) {
                DB::statement('ROLLBACK TO SAVEPOINT r');
                DB::insert("INSERT INTO reservations(order_id, items, status) VALUES (?, ?::jsonb, 'rejeitada')", [$orderId, $json]);

                return ['ok' => false, 'existing' => false, 'reason' => "stock insuficiente para {$it['sku']}", 'sku' => $it['sku']];
            }
        }
        DB::insert("INSERT INTO reservations(order_id, items, status) VALUES (?, ?::jsonb, 'reservada')", [$orderId, $json]);

        return ['ok' => true, 'existing' => false];
    }

    /** Compensação: devolve o stock de uma reserva ativa. Idempotente. */
    public static function release(string $orderId): bool
    {
        $r = DB::selectOne('SELECT items, status FROM reservations WHERE order_id = ? FOR UPDATE', [$orderId]);
        if (! $r || $r->status !== 'reservada') {
            return false;
        }
        foreach (json_decode($r->items, true) as $it) {
            DB::update('UPDATE stock SET quantity = quantity + ? WHERE sku = ?', [$it['quantity'], $it['sku']]);
        }
        DB::update("UPDATE reservations SET status = 'libertada', updated_at = clock_timestamp() WHERE order_id = ?", [$orderId]);

        return true;
    }

    /** Consumidor (modo híbrido): OrderCreated e ReleaseStock. */
    public static function consumer(): array
    {
        return [
            'queue' => 'armazem.q',
            'bindings' => ['OrderCreated', 'ReleaseStock'],
            'onExhausted' => [
                // erro técnico persistente na reserva: rejeita a encomenda (ReleaseStock é sempre reentregue)
                'OrderCreated' => function (array $msg): void {
                    $d = $msg['data'];
                    DB::insert("INSERT INTO reservations(order_id, items, status) VALUES (?, ?::jsonb, 'rejeitada')", [$d['orderId'], json_encode($d['items'])]);
                    Outbox::enqueue('StockRejected', $msg['correlationId'], ['orderId' => $d['orderId'], 'reason' => 'erro técnico no armazém']);
                },
            ],
            'handler' => function (array $msg): void {
                $d = $msg['data'];
                if ($msg['type'] === 'OrderCreated') {
                    $r = self::reserve($d['orderId'], $d['items']);
                    if ($r['existing']) {
                        return; // pedido repetido: sem efeitos duplicados
                    }
                    if ($r['ok']) {
                        Outbox::enqueue('StockReserved', $msg['correlationId'], ['orderId' => $d['orderId'], 'items' => $d['items'], 'total' => $d['total']]);
                    } else {
                        Outbox::enqueue('StockRejected', $msg['correlationId'], ['orderId' => $d['orderId'], 'reason' => $r['reason']] + (isset($r['sku']) ? ['sku' => $r['sku']] : []));
                    }
                } elseif ($msg['type'] === 'ReleaseStock') {
                    $done = self::release($d['orderId']);
                    Util::info("compensação {$d['orderId']}: ".($done ? 'stock devolvido' : 'nada a devolver'));
                    Outbox::enqueue('StockReleased', $msg['correlationId'], ['orderId' => $d['orderId']]);
                }
            },
        ];
    }
}
