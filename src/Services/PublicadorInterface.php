<?php

declare(strict_types=1);

namespace App\Services;

interface PublicadorInterface
{
    /** @param array<string, mixed> $payload */
    public function publicar(string $canal, string $evento, array $payload): void;
}