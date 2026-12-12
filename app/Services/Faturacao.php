<?php

namespace App\Services;

use App\Support\Outbox;
use Illuminate\Support\Facades\DB;

/** FATURAÇÃO: emissão (simulada) de faturas, só após confirmação da reserva. */
final class Faturacao
{
    /** Modo de falha injetada para os testes ('off' | 'fail'); guardado na BD porque há vários processos PHP. */
    public static function fault(): string
    {
        return DB::selectOne("SELECT value FROM settings WHERE key = 'fault'")?->value ?? 'off';
    }

    public static function setFault(string $mode): void
    {
        DB::statement("INSERT INTO settings(key, value) VALUES ('fault', ?) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value", [$mode]);
    }

    /** Emissão idempotente por orderId. Devolve null se a emissão falhar (falha injetada). */
    public static function issue(string $orderId, float $total): ?array
    {
        $ex = DB::selectOne('SELECT invoice_id FROM invoices WHERE order_id = ?', [$orderId]);
        if ($ex) {
            return ['invoiceId' => $ex->invoice_id, 'existing' => true];
        }
        if (self::fault() === 'fail') {
            return null;
        }
        $invoiceId = \App\Support\Util::uuid();
        DB::insert('INSERT INTO invoices(order_id, invoice_id, total) VALUES (?, ?, ?)', [$orderId, $invoiceId, $total]);

        return ['invoiceId' => $invoiceId, 'existing' => false];
    }

    /** Consumidor (modo híbrido): reage a StockReserved. */
    public static function consumer(): array
    {
        return [
            'queue' => 'faturacao.q',
            'bindings' => ['StockReserved'],
            'handler' => function (array $msg): void {
                $orderId = $msg['data']['orderId'];
                $total = (float) $msg['data']['total'];
                $r = null;
                for ($attempt = 1; $attempt <= 3 && ! $r; $attempt++) {
                    $r = self::issue($orderId, $total);
                    if (! $r) {
                        usleep(100_000);
                    }
                }
                if (! $r) {
                    Outbox::enqueue('InvoiceFailed', $msg['correlationId'], ['orderId' => $orderId, 'reason' => 'falha na emissão após 3 tentativas']);

                    return;
                }
                if ($r['existing']) {
                    return;
                }
                Outbox::enqueue('InvoiceIssued', $msg['correlationId'], ['orderId' => $orderId, 'invoiceId' => $r['invoiceId'], 'total' => $total]);
            },
        ];
    }
}
