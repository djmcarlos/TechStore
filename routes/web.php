<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    abort_unless(config('techstore.service') === 'encomendas', 404);

    return Inertia::render('Dashboard', [
        'mode' => config('techstore.mode'),
    ]);
});
