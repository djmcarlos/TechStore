<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Transactional Outbox: a mensagem fica na mesma transação local que a alteração de dados; o relé publica-a depois. */
final class Outbox
{
    public static function enqueue(string $type, string $correlationId, array $data): void
    {
        $env = [
            'messageId' => Util::uuid(), 'type' => $type, 'version' => 1,
            'correlationId' => $correlationId, 'occurredAt' => Util::now(), 'data' => $data,
        ];
        DB::insert('INSERT INTO outbox(message_id, routing_key, payload) VALUES (?, ?, ?::jsonb)',
            [$env['messageId'], $type, json_encode($env, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
}
