<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class ChatRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function findByOrden(int $ordenId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, u.nombre AS remitente_nombre, u.rol AS remitente_rol
             FROM mensajes_chat m
             INNER JOIN usuarios u ON u.id = m.remitente_id
             WHERE m.orden_id = :oid
             ORDER BY m.id ASC'
        );
        $stmt->execute(['oid' => $ordenId]);
        return $stmt->fetchAll();
    }

    public function create(int $ordenId, int $remitenteId, string $mensaje): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mensajes_chat (orden_id, remitente_id, mensaje) VALUES (:oid, :uid, :msg)'
        );
        $stmt->execute(['oid' => $ordenId, 'uid' => $remitenteId, 'msg' => $mensaje]);
        return (int) $this->pdo->lastInsertId();
    }
}