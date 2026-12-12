<?php

namespace App\Support;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Wire\AMQPTable;

/** Topologia partilhada: exchange topic `techstore.events` + dead-letter (fanout → fila `techstore.dead-letter`). */
final class Amqp
{
    public const EXCHANGE = 'techstore.events';
    public const DLX = 'techstore.dead-letter.x';
    public const DLQ = 'techstore.dead-letter';

    public static function connect(): AMQPStreamConnection
    {
        $u = parse_url(config('techstore.amqp_url'));

        return new AMQPStreamConnection(
            $u['host'] ?? 'localhost', $u['port'] ?? 5672,
            isset($u['user']) ? urldecode($u['user']) : 'guest', isset($u['pass']) ? urldecode($u['pass']) : 'guest',
            ! empty($u['path']) && $u['path'] !== '/' ? urldecode(ltrim($u['path'], '/')) : '/',
            false, 'AMQPLAIN', null, 'en_US', 3.0, 30.0, null, true, 10,
        );
    }

    public static function topology(AMQPChannel $ch): void
    {
        $ch->exchange_declare(self::EXCHANGE, 'topic', false, true, false);
        $ch->exchange_declare(self::DLX, 'fanout', false, true, false);
        $ch->queue_declare(self::DLQ, false, true, false, false);
        $ch->queue_bind(self::DLQ, self::DLX);
    }

    public static function declareQueue(AMQPChannel $ch, string $queue, array $bindings): void
    {
        $ch->queue_declare($queue, false, true, false, false, false, new AMQPTable(['x-dead-letter-exchange' => self::DLX]));
        foreach ($bindings as $key) {
            $ch->queue_bind($queue, self::EXCHANGE, $key);
        }
    }
}
