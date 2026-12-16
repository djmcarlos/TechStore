<?php

use App\Services\Encomendas;
use App\Support\OrderItems;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$mode = config('techstore.mode');

Route::get('/health', fn () => ['service' => 'encomendas', 'mode' => $mode, 'brokerConnected' => Util::brokerConnected()]);
Route::get('/catalogo', fn () => array_map(fn ($p) => ['sku' => $p['sku'], 'nome' => $p['nome'], 'preco' => $p['preco']], config('techstore.catalog')));

Route::post('/orders', function (Request $req) use ($mode) {
    $b = $req->json()->all();
    $items = $b['items'] ?? null;
    if (! OrderItems::isValid($items, fn (string $sku) => Encomendas::price($sku) !== null)) {
        return response()->json(['error' => 'items[{sku (do catálogo), quantity ≥ 1}] obrigatório'], 400);
    }
    $items = OrderItems::normalize($items);
    $customer = (isset($b['customer']) && is_string($b['customer']) && $b['customer'] !== '') ? $b['customer'] : 'cliente-demo';
    $key = $req->header('Idempotency-Key');
    if ($key !== null && ($key === '' || strlen($key) > 255)) {
        return response()->json(['error' => 'Idempotency-Key deve ter entre 1 e 255 caracteres'], 400);
    }
    $id = Encomendas::create($customer, $items, $key);
    if ($id === null) {
        // pedido repetido: devolve a encomenda original, sem novos efeitos
        $o = Encomendas::findByKey($key);
        if ($o->customer !== $customer || json_decode($o->items, true) != $items) {
            return response()->json(['error' => 'Idempotency-Key já usada com um pedido diferente'], 422);
        }

        return response()->json(Encomendas::formatOrder($o), $mode === 'sync' ? 200 : 202);
    }
    if ($mode === 'sync') {
        Encomendas::advanceSync($id);

        return response()->json(Encomendas::formatOrder(Encomendas::find($id)), 200);
    }

    return response()->json(['id' => $id, 'status' => 'pendente'], 202);
});

Route::get('/orders', function (Request $req) {
    $limit = max(1, min((int) $req->query('limit', 50), 500));

    return array_map([Encomendas::class, 'formatOrder'], DB::select('SELECT * FROM orders ORDER BY created_at DESC LIMIT ?', [$limit]));
});

Route::get('/orders/{id}', function (string $id) {
    if (! Util::isUuid($id)) {
        return response()->json(['error' => 'id inválido'], 400);
    }
    $o = Encomendas::find($id);
    if (! $o) {
        return response()->json(['error' => 'encomenda inexistente'], 404);
    }
    $h = array_map(fn ($r) => ['status' => $r->status, 'note' => $r->note, 'at' => Util::iso($r->at)],
        DB::select('SELECT status, note, at FROM order_history WHERE order_id = ? ORDER BY id', [$id]));

    return Encomendas::formatOrder($o) + ['history' => $h];
});

Route::post('/admin/reset', function () {
    DB::statement('TRUNCATE orders, order_history, outbox, processed_messages RESTART IDENTITY');

    return ['ok' => true];
});
