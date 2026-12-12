<?php

use App\Services\Armazem;
use App\Support\OrderItems;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['service' => 'armazem', 'brokerConnected' => Util::brokerConnected()]);
Route::get('/stock', fn () => DB::select('SELECT sku, quantity FROM stock ORDER BY sku'));
Route::get('/reservations', fn () => array_map(fn ($r) => [
    'orderId' => $r->order_id, 'items' => json_decode($r->items, true), 'status' => $r->status, 'createdAt' => Util::iso($r->created_at),
], DB::select('SELECT order_id, items, status, created_at FROM reservations ORDER BY created_at')));

Route::post('/reservations', function (Request $req) {
    $b = $req->json()->all();
    if (! Util::isUuid($b['orderId'] ?? null) || ! OrderItems::isValid($b['items'] ?? null)) {
        return response()->json(['error' => 'orderId (uuid) e items[{sku,quantity}] obrigatórios'], 400);
    }
    $items = OrderItems::normalize($b['items']);
    $r = DB::transaction(fn () => Armazem::reserve($b['orderId'], $items));
    if ($r['ok']) {
        return response()->json(['orderId' => $b['orderId'], 'status' => 'reservada'], $r['existing'] ? 200 : 201);
    }

    return response()->json(['orderId' => $b['orderId'], 'status' => 'rejeitada', 'reason' => $r['reason']], 409);
});

Route::delete('/reservations/{orderId}', function (string $orderId) {
    if (! Util::isUuid($orderId)) {
        return response()->json(['error' => 'orderId inválido'], 400);
    }

    return ['orderId' => $orderId, 'released' => DB::transaction(fn () => Armazem::release($orderId))];
});

Route::post('/admin/reset', function () {
    DB::statement('TRUNCATE reservations, outbox, processed_messages RESTART IDENTITY');
    foreach (config('techstore.catalog') as $p) {
        DB::update('UPDATE stock SET quantity = ? WHERE sku = ?', [$p['stock'], $p['sku']]);
    }

    return ['ok' => true];
});

Route::post('/admin/stock', function (Request $req) {
    $b = $req->json()->all();
    if (! is_string($b['sku'] ?? null) || ! is_int($b['quantity'] ?? null) || $b['quantity'] < 0) {
        return response()->json(['error' => 'sku e quantity obrigatórios'], 400);
    }
    DB::update('UPDATE stock SET quantity = ? WHERE sku = ?', [$b['quantity'], $b['sku']]);

    return ['ok' => true];
});
