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
            'onExhausted' => [
                // erro técnico persistente: confirma se há fatura antes de declarar a falha definitiva
                'StockReserved' => function (array $msg): void {
                    $orderId = $msg['data']['orderId'];
                    $ex = DB::selectOne('SELECT invoice_id, total FROM invoices WHERE order_id = ?', [$orderId]);
                    if ($ex) {
                        Outbox::enqueue('InvoiceIssued', $msg['correlationId'], ['orderId' => $orderId, 'invoiceId' => $ex->invoice_id, 'total' => (float) $ex->total]);
                    } else {
                        Outbox::enqueue('InvoiceFailed', $msg['correlationId'], ['orderId' => $orderId, 'reason' => 'erro técnico na faturação']);
                    }
                },
            ],
            'handler' => function (array $msg): void {
                $orderId = $msg['data']['orderId'];
                $total = (float) $msg['data']['total'];
                $attempts = config('techstore.invoice_attempts');
                $r = null;
                for ($attempt = 1; $attempt <= $attempts && ! $r; $attempt++) {
                    $r = self::issue($orderId, $total);
                    if (! $r && $attempt < $attempts) {
                        usleep(config('techstore.invoice_retry_ms') * 1000);
                    }
                }
                if (! $r) {
                    Outbox::enqueue('InvoiceFailed', $msg['correlationId'], ['orderId' => $orderId, 'reason' => "falha na emissão após $attempts tentativas"]);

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
