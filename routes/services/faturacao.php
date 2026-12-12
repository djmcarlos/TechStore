<?php

use App\Services\Faturacao;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['service' => 'faturacao', 'brokerConnected' => Util::brokerConnected(), 'fault' => Faturacao::fault()]);

Route::get('/invoices', fn () => array_map(fn ($r) => [
    'orderId' => $r->order_id, 'invoiceId' => $r->invoice_id, 'total' => (float) $r->total, 'issuedAt' => Util::iso($r->issued_at),
], DB::select('SELECT order_id, invoice_id, total, issued_at FROM invoices ORDER BY issued_at')));

Route::get('/invoices/{orderId}', function (string $orderId) {
    if (! Util::isUuid($orderId)) {
        return response()->json(['error' => 'orderId inválido'], 400);
    }
    $r = DB::selectOne('SELECT order_id, invoice_id, total FROM invoices WHERE order_id = ?', [$orderId]);

    return $r
        ? ['orderId' => $r->order_id, 'invoiceId' => $r->invoice_id, 'total' => (float) $r->total]
        : response()->json(['error' => 'sem fatura'], 404);
});

Route::post('/invoices', function (Request $req) {
    $b = $req->json()->all();
    $total = $b['total'] ?? null;
    if (! Util::isUuid($b['orderId'] ?? null) || ! (is_int($total) || is_float($total)) || $total < 0) {
        return response()->json(['error' => 'orderId (uuid) e total obrigatórios'], 400);
    }
    $existing = DB::selectOne('SELECT invoice_id FROM invoices WHERE order_id = ?', [$b['orderId']]);
    $internalToken = (string) config('techstore.internal_token');
    $providedToken = (string) $req->bearerToken();
    if (! $existing && ($internalToken === '' || ! hash_equals($internalToken, $providedToken))) {
        return response()->json(['error' => 'emissão reservada à coordenação interna'], 403);
    }
    $r = DB::transaction(fn () => Faturacao::issue($b['orderId'], (float) $total));
    if (! $r) {
        return response()->json(['error' => 'emissao_falhada'], 422);
    }

    return response()->json(['orderId' => $b['orderId'], 'invoiceId' => $r['invoiceId']], $r['existing'] ? 200 : 201);
});

Route::get('/admin/fault', fn () => ['mode' => Faturacao::fault()]);
Route::post('/admin/fault', function (Request $req) {
    $m = $req->json()->get('mode');
    if ($m !== 'off' && $m !== 'fail') {
        return response()->json(['error' => "mode ∈ {'off','fail'}"], 400);
    }
    Faturacao::setFault($m);
    Util::info("falha de emissão: $m");

    return ['mode' => $m];
});

Route::post('/admin/reset', function () {
    DB::statement('TRUNCATE invoices, outbox, processed_messages RESTART IDENTITY');
    Faturacao::setFault('off');

    return ['ok' => true];
});
