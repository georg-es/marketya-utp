<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class OrdenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<int, array{producto_id: int, cantidad: int, precio_unitario: float, subtotal: float}> $items */
    public function create(int $compradorId, int $tiendaId, int $direccionId, float $total, array $items): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ordenes (comprador_id, tienda_id, direccion_id, estado, total)
             VALUES (:comprador_id, :tienda_id, :direccion_id, :estado, :total)'
        );
        $stmt->execute([
            'comprador_id' => $compradorId,
            'tienda_id' => $tiendaId,
            'direccion_id' => $direccionId,
            'estado' => 'PENDIENTE_PAGO',
            'total' => $total,
        ]);
        $ordenId = (int) $this->pdo->lastInsertId();

        $detStmt = $this->pdo->prepare(
            'INSERT INTO ordenes_detalle (orden_id, producto_id, cantidad, precio_unitario, subtotal)
             VALUES (:orden_id, :producto_id, :cantidad, :precio_unitario, :subtotal)'
        );
        foreach ($items as $item) {
            $detStmt->execute([
                'orden_id' => $ordenId,
                'producto_id' => $item['producto_id'],
                'cantidad' => $item['cantidad'],
                'precio_unitario' => $item['precio_unitario'],
                'subtotal' => $item['subtotal'],
            ]);
        }

        $pagoStmt = $this->pdo->prepare(
            'INSERT INTO pagos (orden_id, monto, estado) VALUES (:orden_id, :monto, :estado)'
        );
        $pagoStmt->execute(['orden_id' => $ordenId, 'monto' => $total, 'estado' => 'PENDIENTE']);

        $this->addHistorial($ordenId, null, 'PENDIENTE_PAGO', $compradorId, 'Orden creada por el comprador');

        return $ordenId;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.*, u.nombre AS comprador_nombre, t.nombre AS tienda_nombre, t.vendedor_id
             FROM ordenes o
             INNER JOIN usuarios u ON u.id = o.comprador_id
             INNER JOIN tiendas t ON t.id = o.tienda_id
             WHERE o.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $orden = $stmt->fetch();
        if (!is_array($orden)) {
            return null;
        }

        $det = $this->pdo->prepare(
            'SELECT d.*, p.nombre AS producto_nombre
             FROM ordenes_detalle d
             INNER JOIN productos p ON p.id = d.producto_id
             WHERE d.orden_id = :id'
        );
        $det->execute(['id' => $id]);
        $orden['items'] = $det->fetchAll();

        $hist = $this->pdo->prepare('SELECT * FROM ordenes_historial WHERE orden_id = :id ORDER BY id ASC');
        $hist->execute(['id' => $id]);
        $orden['historial'] = $hist->fetchAll();

        return $orden;
    }

    /** @return array<int, array<string, mixed>> */
    public function findForRole(string $rol, int $userId): array
    {
        if ($rol === 'admin') {
            $stmt = $this->pdo->query(
                'SELECT o.*, u.nombre AS comprador_nombre, t.nombre AS tienda_nombre
                 FROM ordenes o
                 INNER JOIN usuarios u ON u.id = o.comprador_id
                 INNER JOIN tiendas t ON t.id = o.tienda_id
                 ORDER BY o.id DESC'
            );
            return $stmt->fetchAll();
        }
        if ($rol === 'vendedor') {
            $stmt = $this->pdo->prepare(
                'SELECT o.*, u.nombre AS comprador_nombre, t.nombre AS tienda_nombre
                 FROM ordenes o
                 INNER JOIN usuarios u ON u.id = o.comprador_id
                 INNER JOIN tiendas t ON t.id = o.tienda_id
                 WHERE t.vendedor_id = :uid
                 ORDER BY o.id DESC'
            );
            $stmt->execute(['uid' => $userId]);
            return $stmt->fetchAll();
        }
        if ($rol === 'mensajero') {
            $stmt = $this->pdo->prepare(
                "SELECT o.*, u.nombre AS comprador_nombre, t.nombre AS tienda_nombre
                 FROM ordenes o
                 INNER JOIN usuarios u ON u.id = o.comprador_id
                 INNER JOIN tiendas t ON t.id = o.tienda_id
                 WHERE o.estado IN ('EMPACADO', 'ENVIADO', 'ENTREGADO')
                 ORDER BY o.id DESC"
            );
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            'SELECT o.*, u.nombre AS comprador_nombre, t.nombre AS tienda_nombre
             FROM ordenes o
             INNER JOIN usuarios u ON u.id = o.comprador_id
             INNER JOIN tiendas t ON t.id = o.tienda_id
             WHERE o.comprador_id = :uid
             ORDER BY o.id DESC'
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function updateEstado(int $ordenId, string $nuevoEstado, ?int $mensajeroId = null): void
    {
        if ($mensajeroId !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE ordenes SET estado = :estado, mensajero_id = :mensajero_id WHERE id = :id'
            );
            $stmt->execute(['estado' => $nuevoEstado, 'mensajero_id' => $mensajeroId, 'id' => $ordenId]);
            return;
        }
        $stmt = $this->pdo->prepare('UPDATE ordenes SET estado = :estado WHERE id = :id');
        $stmt->execute(['estado' => $nuevoEstado, 'id' => $ordenId]);
    }

    public function addHistorial(int $ordenId, ?string $estadoAnterior, string $estadoNuevo, ?int $usuarioId, ?string $nota): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ordenes_historial (orden_id, estado_anterior, estado_nuevo, usuario_id, nota)
             VALUES (:orden_id, :anterior, :nuevo, :usuario_id, :nota)'
        );
        $stmt->execute([
            'orden_id' => $ordenId,
            'anterior' => $estadoAnterior,
            'nuevo' => $estadoNuevo,
            'usuario_id' => $usuarioId,
            'nota' => $nota,
        ]);
    }

    public function updatePago(int $ordenId, string $estadoPago, string $referencia): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE pagos SET estado = :estado, referencia_externa = :ref WHERE orden_id = :orden_id'
        );
        $stmt->execute(['estado' => $estadoPago, 'ref' => $referencia, 'orden_id' => $ordenId]);
    }
}