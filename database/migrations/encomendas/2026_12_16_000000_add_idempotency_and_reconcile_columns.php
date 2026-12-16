<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE orders ADD COLUMN IF NOT EXISTS idempotency_key text UNIQUE;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS reconciled_at timestamptz;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE orders DROP COLUMN IF EXISTS idempotency_key, DROP COLUMN IF EXISTS reconciled_at');
    }
};
