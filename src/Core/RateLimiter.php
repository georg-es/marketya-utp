<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public function __construct(
        private readonly string $storageDir,
        private readonly int $maxRequestsPerMinute = 60
    ) {
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0775, true);
        }
    }

    public function handle(): callable
    {
        return function (Request $request): void {
            $key = $request->user !== null
                ? 'user_' . $request->user['id']
                : 'ip_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

            $file = $this->storageDir . '/' . preg_replace('/[^a-zA-Z0-9_]/', '_', $key) . '.json';
            $now = time();
            $windowStart = $now - 60;

            $timestamps = [];
            if (is_file($file)) {
                $raw = file_get_contents($file);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($decoded)) {
                    $timestamps = array_values(array_filter(
                        $decoded,
                        static fn (mixed $ts): bool => is_int($ts) && $ts >= $windowStart
                    ));
                }
            }

            if (count($timestamps) >= $this->maxRequestsPerMinute) {
                throw new HttpException(429, 'Limite de 60 peticiones por minuto excedido');
            }

            $timestamps[] = $now;
            file_put_contents($file, json_encode($timestamps));
        };
    }
}