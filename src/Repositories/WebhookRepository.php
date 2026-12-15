<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class WebhookRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function existsByEventoId(string $eventoId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM webhook_eventos WHERE evento_id = :eid LIMIT 1');
        $stmt->execute(['eid' => $eventoId]);
        return $stmt->fetchColumn() !== false;
    }

    public function save(
        string $eventoId,
        string $tipoEvento,
        string $firmaRecibida,
        bool $firmaValida,
        int $estadoHttp,
        string $payloadJson
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO webhook_eventos (evento_id, tipo_evento, firma_recibida, firma_valida, estado_http, payload)
             VALUES (:eid, :tipo, :firma, :valida, :http, :payload)'
        );
        $stmt->execute([
            'eid' => $eventoId,
            'tipo' => $tipoEvento,
            'firma' => $firmaRecibida,
            'valida' => $firmaValida ? 1 : 0,
            'http' => $estadoHttp,
            'payload' => $payloadJson,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function findAll(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM webhook_eventos ORDER BY id DESC LIMIT 100');
        return $stmt->fetchAll();
    }
}