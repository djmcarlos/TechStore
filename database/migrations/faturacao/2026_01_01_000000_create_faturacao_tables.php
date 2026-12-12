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
CREATE TABLE IF NOT EXISTS invoices (
  order_id uuid PRIMARY KEY, invoice_id uuid NOT NULL, total numeric(12,2) NOT NULL, issued_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE IF NOT EXISTS settings (key text PRIMARY KEY, value text NOT NULL);
INSERT INTO settings(key, value) VALUES ('fault', 'off') ON CONFLICT DO NOTHING;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS settings, invoices, processed_messages, outbox');
    }
};
