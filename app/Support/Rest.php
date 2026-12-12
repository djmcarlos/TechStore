<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Chamada REST com reentrega para falhas de rede/5xx (resultado incerto).
 * 2xx → ok; 409 → rejected (recusa de negócio); 422 → failed (falha explícita e definitiva); GET 404 → rejected; resto → error.
 * Devolve ['kind' => ..., 'status' => int, 'body' => array] ou ['kind' => 'error', 'error' => string].
 */
final class Rest
{
    public static function call(string $method, string $url, ?array $body = null, int $retries = 3, array $headers = []): array
    {
        $last = 'sem tentativas';
        for ($i = 0; $i < $retries; $i++) {
            try {
                $req = Http::timeout(2)->connectTimeout(2)->acceptJson()->withHeaders($headers);
                $res = $req->send($method, $url, $body === null ? [] : ['json' => $body]);
                $s = $res->status();
                $json = $res->json() ?? [];
                if ($s >= 200 && $s < 300) {
                    return ['kind' => 'ok', 'status' => $s, 'body' => $json];
                }
                if ($s === 409) {
                    return ['kind' => 'rejected', 'status' => $s, 'body' => $json];
                }
                if ($s === 422) {
                    return ['kind' => 'failed', 'status' => $s, 'body' => $json];
                }
                if ($s === 404 && $method === 'GET') {
                    return ['kind' => 'rejected', 'status' => 404, 'body' => $json];
                }
                $last = "HTTP $s";
            } catch (ConnectionException $e) {
                $last = $e->getMessage();
            }
            if ($i < $retries - 1) {
                usleep(200_000 * ($i + 1));
            }
        }

        return ['kind' => 'error', 'error' => $last];
    }
}
