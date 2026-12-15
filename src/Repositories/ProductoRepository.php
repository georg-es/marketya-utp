<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class ProductoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{items: array<int, array<string, mixed>>, total: int} */
    public function paginate(int $page, int $limit, ?int $tiendaId = null): array
    {
        $offset = ($page - 1) * $limit;
        $where = 'WHERE p.activo = 1';
        $params = [];

        if ($tiendaId !== null) {
            $where .= ' AND p.tienda_id = :tienda_id';
            $params['tienda_id'] = $tiendaId;
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM productos p {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.*, t.nombre AS tienda_nombre, c.nombre AS categoria_nombre
                FROM productos p
                INNER JOIN tiendas t ON t.id = p.tienda_id
                INNER JOIN categorias c ON c.id = p.categoria_id
                {$where}
                ORDER BY p.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM productos WHERE id = :id AND activo = 1 LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(int $tiendaId, int $categoriaId, string $nombre, ?string $descripcion, float $precio, int $stock): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO productos (tienda_id, categoria_id, nombre, descripcion, precio, stock)
             VALUES (:tienda_id, :categoria_id, :nombre, :descripcion, :precio, :stock)'
        );
        $stmt->execute([
            'tienda_id' => $tiendaId,
            'categoria_id' => $categoriaId,
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'precio' => $precio,
            'stock' => $stock,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $nombre, float $precio, int $stock): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE productos SET nombre = :nombre, precio = :precio, stock = :stock WHERE id = :id'
        );
        $stmt->execute(['nombre' => $nombre, 'precio' => $precio, 'stock' => $stock, 'id' => $id]);
    }

    public function decrementStock(int $id, int $cantidad): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE productos SET stock = stock - :cantidad WHERE id = :id AND stock >= :cantidad_check'
        );
        $stmt->execute([
            'cantidad' => $cantidad,
            'id' => $id,
            'cantidad_check' => $cantidad,
        ]);
        return $stmt->rowCount() > 0;
    }
}