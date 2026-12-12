<?php

namespace App\Support;

/**
 * Define e valida os contratos dos eventos e comandos trocados entre serviços.
 * O envelope exige messageId, type, version, correlationId, occurredAt e data, sem campos extra.
 */
final class Contracts
{
    /** Mapeia cada tipo de mensagem para os campos esperados em data; ? assinala campos opcionais. */
    private const DATA = [
        'OrderCreated' => ['orderId' => 'uuid', 'customer' => 'str+', 'items' => 'items', 'total' => 'money'],
        'StockReserved' => ['orderId' => 'uuid', 'items' => 'items', 'total' => 'money'],
        'StockRejected' => ['orderId' => 'uuid', 'reason' => 'str', 'sku?' => 'str'],
        'InvoiceIssued' => ['orderId' => 'uuid', 'invoiceId' => 'uuid', 'total' => 'money'],
        'InvoiceFailed' => ['orderId' => 'uuid', 'reason' => 'str'],
        'ReleaseStock' => ['orderId' => 'uuid'],
        'StockReleased' => ['orderId' => 'uuid'],
    ];

    private const ENVELOPE = ['messageId', 'type', 'version', 'correlationId', 'occurredAt', 'data'];

    /** Devolve null se válido, ou a descrição do erro. */
    public static function validate(mixed $msg): ?string
    {
        if (! is_array($msg) || array_is_list($msg)) {
            return 'envelope não é um objeto';
        }
        $type = $msg['type'] ?? null;
        if (! is_string($type) || ! isset(self::DATA[$type])) {
            return 'tipo desconhecido: '.(is_string($type) ? $type : gettype($type));
        }
        $keys = array_keys($msg);
        if (array_diff(self::ENVELOPE, $keys) || array_diff($keys, self::ENVELOPE)) {
            return 'campos do envelope inválidos';
        }
        if (! Util::isUuid($msg['messageId']) || ! Util::isUuid($msg['correlationId'])) {
            return 'messageId/correlationId devem ser UUID';
        }
        if ($msg['version'] !== 1) {
            return 'version deve ser 1';
        }
        if (! is_string($msg['occurredAt']) || strtotime($msg['occurredAt']) === false) {
            return 'occurredAt inválido';
        }

        return self::validateData(self::DATA[$type], $msg['data']);
    }

    private static function validateData(array $spec, mixed $data): ?string
    {
        if (! is_array($data) || (array_is_list($data) && $data !== [])) {
            return 'data não é um objeto';
        }
        $allowed = [];
        foreach ($spec as $name => $kind) {
            $optional = str_ends_with($name, '?');
            $field = rtrim($name, '?');
            $allowed[] = $field;
            if (! array_key_exists($field, $data)) {
                if (! $optional) {
                    return "data.$field em falta";
                }
                continue;
            }
            if (! self::check($kind, $data[$field])) {
                return "data.$field inválido";
            }
        }
        foreach (array_keys($data) as $k) {
            if (! in_array($k, $allowed, true)) {
                return "data.$k não permitido";
            }
        }

        return null;
    }

    private static function check(string $kind, mixed $v): bool
    {
        return match ($kind) {
            'uuid' => Util::isUuid($v),
            'str' => is_string($v),
            'str+' => is_string($v) && $v !== '',
            'money' => (is_int($v) || is_float($v)) && $v >= 0,
            'items' => is_array($v) && $v !== [] && array_is_list($v) && array_reduce($v, fn ($ok, $i) => $ok && self::item($i), true),
            default => false,
        };
    }

    private static function item(mixed $i): bool
    {
        return is_array($i) && count($i) === 2 && is_string($i['sku'] ?? null) && $i['sku'] !== ''
            && is_int($i['quantity'] ?? null) && $i['quantity'] >= 1;
    }
}
