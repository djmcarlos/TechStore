<?php

namespace App\Console\Commands;

use App\Support\Amqp;
use App\Support\Util;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Throwable;

/**
 * Relé do Transactional Outbox: publica as mensagens pendentes, por ordem, com confirmação do broker (publisher confirms)
 * e `mandatory` (falha se não houver fila ligada). Em caso de falha a mensagem mantém-se pendente para nova tentativa.
 * Escreve também o estado da ligação ao broker (lido pelo /health).
 */
class Relay extends Command
{
    protected $signature = 'app:relay {--interval=200 : Intervalo entre ciclos, em ms}';
    protected $description = 'Publica as mensagens pendentes do outbox no RabbitMQ';

    public function handle(): int
    {
        $interval = max(50, (int) $this->option('interval')) * 1000;
        while (true) {
            $conn = null;
            try {
                $conn = Amqp::connect();
                $ch = $conn->channel();
                Amqp::topology($ch);
                $ch->confirm_select();
                $returned = false;
                $ch->set_return_listener(function () use (&$returned) { $returned = true; });
                $ch->set_ack_handler(function () {});
                $ch->set_nack_handler(fn () => throw new RuntimeException('broker recusou a mensagem (nack)'));
                Util::info('relé do outbox ligado ao RabbitMQ');
                while (true) {
                    // ping ao broker (falha de imediato se tiver caído) e estado para o /health
                    $ch->exchange_declare(Amqp::EXCHANGE, 'topic', false, true, false);
                    Util::brokerUp(true);
                    for ($i = 0; $i < 100; $i++) {
                        $more = DB::transaction(function () use ($ch, &$returned) {
                            $row = DB::selectOne('SELECT id, routing_key, payload FROM outbox WHERE published_at IS NULL ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED');
                            if (! $row) {
                                return false;
                            }
                            $env = json_decode($row->payload, true);
                            $returned = false;
                            $msg = new AMQPMessage($row->payload, [
                                'content_type' => 'application/json', 'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                                'message_id' => $env['messageId'], 'correlation_id' => $env['correlationId'], 'type' => $env['type'],
                            ]);
                            $ch->basic_publish($msg, Amqp::EXCHANGE, $row->routing_key, true);
                            $ch->wait_for_pending_acks_returns(5);
                            if ($returned) {
                                throw new RuntimeException("mensagem {$env['type']} não encaminhada (sem fila ligada)");
                            }
                            DB::update('UPDATE outbox SET published_at = clock_timestamp() WHERE id = ?', [$row->id]);

                            return true;
                        });
                        if (! $more) {
                            break;
                        }
                    }
                    usleep($interval);
                }
            } catch (Throwable $e) {
                Util::brokerUp(false);
                Util::warn('outbox: publicação adiada', $e->getMessage());
                try {
                    DB::reconnect();
                    $conn?->close();
                } catch (Throwable) {
                    // ligação já perdida
                }
                sleep(1);
            }
        }
    }
}
