<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;

final class OrdenCalculoService
{
    /**
     * @param array<int, array<string, mixed>> $solicitados
     * @param array<int, array<string, mixed>> $catalogoById
     * @return array{total: float, tienda_id: int, items: array<int, array{producto_id: int, cantidad: int, precio_unitario: float, subtotal: float, stock_restante: int}>}
     */
    public function validarYCalcular(array $solicitados, array $catalogoById): array
    {
        if ($solicitados === []) {
            throw new HttpException(400, 'La orden debe contener al menos un producto');
        }

        $total = 0.0;
        $tiendaId = null;
        $items = [];

        foreach ($solicitados as $entry) {
            $prodId = (int) ($entry['producto_id'] ?? 0);
            $cantidad = (int) ($entry['cantidad'] ?? 0);

            if ($prodId <= 0 || $cantidad <= 0) {
                throw new HttpException(400, 'producto_id y cantidad deben ser enteros positivos');
            }

            if (!isset($catalogoById[$prodId])) {
                throw new HttpException(404, "Producto #{$prodId} no existe o esta inactivo");
            }

            $prod = $catalogoById[$prodId];
            if ((int) $prod['stock'] < $cantidad) {
                throw new HttpException(409, "Stock insuficiente para {$prod['nombre']}");
            }

            if ($tiendaId === null) {
                $tiendaId = (int) $prod['tienda_id'];
            } elseif ($tiendaId !== (int) $prod['tienda_id']) {
                throw new HttpException(400, 'Todos los productos de una orden deben ser de la misma tienda');
            }

            $precio = (float) $prod['precio'];
            $subtotal = round($precio * $cantidad, 2);
            $total = round($total + $subtotal, 2);

            $items[] = [
                'producto_id' => $prodId,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'subtotal' => $subtotal,
                'stock_restante' => (int) $prod['stock'] - $cantidad,
            ];
        }

        return [
            'total' => $total,
            'tienda_id' => (int) $tiendaId,
            'items' => $items,
        ];
    }
}