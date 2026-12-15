<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class TiendaRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT t.*, u.nombre AS vendedor_nombre
             FROM tiendas t
             INNER JOIN usuarios u ON u.id = t.vendedor_id
             WHERE t.activa = 1
             ORDER BY t.id DESC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM tiendas WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByVendedor(int $vendedorId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM tiendas WHERE vendedor_id = :vendedor_id LIMIT 1');
        $stmt->execute(['vendedor_id' => $vendedorId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(int $vendedorId, string $nombre, ?string $descripcion, ?string $telefono): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tiendas (vendedor_id, nombre, descripcion, telefono)
             VALUES (:vendedor_id, :nombre, :descripcion, :telefono)'
        );
        $stmt->execute([
            'vendedor_id' => $vendedorId,
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'telefono' => $telefono,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public function findAllCategorias(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM categorias ORDER BY nombre ASC');
        return $stmt->fetchAll();
    }
}