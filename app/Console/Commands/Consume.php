<?php

namespace App\Console\Commands;

use App\Services\Armazem;
use App\Services\Encomendas;
use App\Services\Faturacao;
use App\Support\Amqp;
use App\Support\Contracts;
use App\Support\Util;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

/**
 * Consumidor do serviço (modo híbrido). Idempotente (tabela processed_messages, na mesma transação do tratamento);
 * mensagens inválidas/não-JSON vão para a dead-letter; falhas de tratamento são repetidas até 5 vezes.
 * Usa php-amqplib diretamente (e não os jobs de fila do Laravel) para manter os contratos das mensagens limpos.
 */
class Consume extends Command
{
    protected $signature = 'app:consume';
    protected $description = 'Consome eventos/comandos do RabbitMQ para o serviço atual';

    private const MAX_ATTEMPTS = 5;

    /** @var array<string,int> */
    private array $attempts = [];

    public function handle(): int
    {
        $def = match (config('techstore.service')) {
            'armazem' => Armazem::consumer(),
            'faturacao' => Faturacao::consumer(),
            default => Encomendas::consumer(),
        };
        while (true) {
            try {
                $conn = Amqp::connect();
                $ch = $conn->channel();
                Amqp::topology($ch);
                Amqp::declareQueue($ch, $def['queue'], $def['bindings']);
                $ch->basic_qos(0, 10, false);
                $ch->basic_consume($def['queue'], '', false, false, false, false, fn (AMQPMessage $m) => $this->process($def, $m));
                Util::info("consumidor ligado a {$def['queue']}");
                while ($ch->is_consuming()) {
                    try {
                        $ch->wait(null, false, 1);
                    } catch (AMQPTimeoutException) {
                        // sem mensagens: continua (mantém os heartbeats)
                    }
                }
            } catch (Throwable $e) {
                Util::warn('RabbitMQ indisponível, nova tentativa em 1s', $e->getMessage());
                sleep(1);
            }
        }
    }

    private function process(array $def, AMQPMessage $m): void
    {
        $queue = $def['queue'];
        $msg = json_decode($m->getBody(), true);
        if (! is_array($msg)) {
            Util::warn("[$queue] mensagem não-JSON → dead-letter");
            $m->nack(false);

            return;
        }
        if ($err = Contracts::validate($msg)) {
            Util::warn("[$queue] contrato inválido → dead-letter", $err);
            $m->nack(false);

            return;
        }
        try {
            DB::transaction(function () use ($def, $msg, $queue) {
                $n = DB::affectingStatement('INSERT INTO processed_messages(consumer, message_id) VALUES (?, ?) ON CONFLICT DO NOTHING', [$queue, $msg['messageId']]);
                if ($n === 0) {
                    Util::info("[$queue] duplicada ignorada {$msg['type']} {$msg['messageId']}");

                    return;
                }
                ($def['handler'])($msg);
            });
            unset($this->attempts[$msg['messageId']]);
            $m->ack();
        } catch (Throwable $e) {
            $n = ($this->attempts[$msg['messageId']] ?? 0) + 1;
            $this->attempts[$msg['messageId']] = $n;
            Util::warn("[$queue] falha a processar {$msg['type']} (tentativa $n/".self::MAX_ATTEMPTS.')', $e->getMessage());
            try {
                DB::reconnect();
            } catch (Throwable) {
                // a próxima tentativa volta a ligar
            }
            if ($n >= self::MAX_ATTEMPTS) {
                unset($this->attempts[$msg['messageId']]);
                $m->nack(false);
            } else {
                usleep(300_000 * $n);
                $m->nack(true);
            }
        }
    }
}
