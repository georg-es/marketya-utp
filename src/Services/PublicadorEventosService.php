<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class PublicadorEventosService implements PublicadorInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $payload */
    public function publicar(string $canal, string $evento, array $payload): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ws_eventos (canal, evento, payload, procesado) VALUES (:canal, :evento, :payload, 0)'
        );
        $stmt->execute([
            'canal' => $canal,
            'evento' => $evento,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}