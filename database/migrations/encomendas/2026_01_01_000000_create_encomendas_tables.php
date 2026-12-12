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
CREATE TABLE IF NOT EXISTS orders (
  id uuid PRIMARY KEY, customer text NOT NULL, items jsonb NOT NULL, total numeric(12,2) NOT NULL,
  status text NOT NULL, invoice_id uuid, reason text, attempts int NOT NULL DEFAULT 0,
  created_at timestamptz NOT NULL DEFAULT clock_timestamp(), updated_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE IF NOT EXISTS order_history (
  id bigserial PRIMARY KEY, order_id uuid NOT NULL, status text NOT NULL, note text,
  at timestamptz NOT NULL DEFAULT clock_timestamp());
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS order_history, orders, processed_messages, outbox');
    }
};
