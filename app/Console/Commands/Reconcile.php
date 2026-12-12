<?php

namespace App\Console\Commands;

use App\Services\Encomendas;
use App\Support\Util;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** No modo síncrono, retoma uma vez por segundo as encomendas que ficaram por concluir. */
class Reconcile extends Command
{
    protected $signature = 'app:reconcile';
    protected $description = 'Reconcilia encomendas pendentes (modo síncrono)';

    public function handle(): int
    {
        while (true) {
            try {
                Encomendas::reconcileOnce();
            } catch (Throwable $e) {
                Util::warn('reconciliação', $e->getMessage());
                try {
                    DB::reconnect();
                } catch (Throwable) {
                }
            }
            sleep(1);
        }
    }
}
