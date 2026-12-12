<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;

final class Util
{
    public static function uuid(): string
    {
        return Str::uuid()->toString();
    }

    public static function isUuid(mixed $s): bool
    {
        return is_string($s) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s) === 1;
    }

    /** Converte um timestamp para ISO 8601 em UTC, com precisão até aos milissegundos. */
    public static function iso(?string $ts): ?string
    {
        return $ts === null ? null : Carbon::parse($ts)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function now(): string
    {
        return now()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function log(string $level, string $msg, ?string $detail = null): void
    {
        $line = sprintf("%s %-5s [%s] %s%s\n", date('H:i:s'), $level, config('techstore.service'), $msg, $detail ? " — $detail" : '');
        error_log(rtrim($line, "\n"));
    }

    public static function info(string $msg): void
    {
        self::log('info', $msg);
    }

    public static function warn(string $msg, ?string $detail = null): void
    {
        self::log('warn', $msg, $detail);
    }

    /** Ficheiro de estado escrito pelo processo que fala com o broker (lido pelo /health). */
    public static function brokerFile(): string
    {
        return storage_path('framework/broker.up');
    }

    public static function brokerUp(bool $up): void
    {
        if ($up) {
            @touch(self::brokerFile());
        } else {
            @unlink(self::brokerFile());
        }
    }

    public static function brokerConnected(): bool
    {
        clearstatcache(true, self::brokerFile());

        return is_file(self::brokerFile()) && (time() - filemtime(self::brokerFile())) <= 3;
    }

    public static function money(float $v): float
    {
        return round($v, 2);
    }
}
