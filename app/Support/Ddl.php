<?php

namespace App\Support;

/** Tabelas comuns a todos os serviços: outbox (publicação fiável) e mensagens processadas (idempotência). */
final class Ddl
{
    public const COMMON = <<<'SQL'
CREATE TABLE IF NOT EXISTS outbox (
  id           bigserial PRIMARY KEY,
  message_id   uuid NOT NULL,
  routing_key  text NOT NULL,
  payload      jsonb NOT NULL,
  created_at   timestamptz NOT NULL DEFAULT clock_timestamp(),
  published_at timestamptz
);
CREATE INDEX IF NOT EXISTS outbox_pending ON outbox (id) WHERE published_at IS NULL;
CREATE TABLE IF NOT EXISTS processed_messages (
  consumer     text NOT NULL,
  message_id   uuid NOT NULL,
  processed_at timestamptz NOT NULL DEFAULT clock_timestamp(),
  PRIMARY KEY (consumer, message_id)
);
SQL;
}
