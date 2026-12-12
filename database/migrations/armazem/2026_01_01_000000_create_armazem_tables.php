<?php

use App\Support\Ddl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(Ddl::COMMON);
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS stock (sku text PRIMARY KEY, quantity int NOT NULL CHECK (quantity >= 0));
CREATE TABLE IF NOT EXISTS reservations (
  order_id uuid PRIMARY KEY, items jsonb NOT NULL, status text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT clock_timestamp(), updated_at timestamptz NOT NULL DEFAULT clock_timestamp());
SQL);
        foreach (config('techstore.catalog') as $p) {
            DB::insert('INSERT INTO stock(sku, quantity) VALUES (?, ?) ON CONFLICT DO NOTHING', [$p['sku'], $p['stock']]);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS reservations, stock, processed_messages, outbox');
    }
};
