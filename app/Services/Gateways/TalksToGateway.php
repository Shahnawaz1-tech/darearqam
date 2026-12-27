<?php

namespace App\Services\Gateways;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

trait TalksToGateway
{
    /** A redirect could carry the keys to another host, so none is followed. */
    private function http(int $seconds = 8): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout($seconds)->withoutRedirecting();
    }

    /**
     * @param  callable(): Response  $call
     * @return array<array-key, mixed>
     */
    private function answer(string $what, callable $call): array
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GatewayProblem("{$what}: no answer.");
        }
        $json = $response->json();

        return $response->successful() && is_array($json)
            ? $json
            : throw new GatewayProblem("{$what}: HTTP {$response->status()}.");
    }

    /** @param array<array-key, mixed> $from */
    private function word(array $from, string $path): string
    {
        $value = data_get($from, $path);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
