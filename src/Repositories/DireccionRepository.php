<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class DireccionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function findByUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM direcciones WHERE usuario_id = :uid ORDER BY id DESC');
        $stmt->execute(['uid' => $usuarioId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM direcciones WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(int $usuarioId, string $etiqueta, string $calle, string $ciudad, ?string $referencia): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO direcciones (usuario_id, etiqueta, calle, ciudad, referencia)
             VALUES (:uid, :etiqueta, :calle, :ciudad, :referencia)'
        );
        $stmt->execute([
            'uid' => $usuarioId,
            'etiqueta' => $etiqueta,
            'calle' => $calle,
            'ciudad' => $ciudad,
            'referencia' => $referencia,
        ]);
        return (int) $this->pdo->lastInsertId();
    }
}