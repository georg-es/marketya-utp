<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductoRepository;
use App\Repositories\TiendaRepository;
use App\Services\PublicadorInterface;

final class ProductoController
{
    public function __construct(
        private readonly ProductoRepository $productoRepo,
        private readonly TiendaRepository $tiendaRepo,
        private readonly PublicadorInterface $publicador
    ) {
    }

    public function index(Request $request): void
    {
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $limit = min(50, max(1, (int) ($request->query['limit'] ?? 12)));
        $tiendaId = isset($request->query['tienda_id']) ? (int) $request->query['tienda_id'] : null;

        $result = $this->productoRepo->paginate($page, $limit, $tiendaId);
        Response::json([
            'data' => $result['items'],
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / $limit),
            ],
        ]);
    }

    public function show(Request $request): void
    {
        $prod = $this->productoRepo->findById((int) $request->params['id']);
        if ($prod === null) {
            throw new HttpException(404, 'Producto no encontrado');
        }
        Response::json(['producto' => $prod]);
    }

    public function store(Request $request): void
    {
        $tienda = $this->tiendaRepo->findByVendedor((int) ($request->user['id'] ?? 0));
        if ($tienda === null) {
            throw new HttpException(400, 'Primero debes crear tu tienda antes de publicar productos');
        }

        $nombre = trim((string) ($request->body['nombre'] ?? ''));
        $categoriaId = (int) ($request->body['categoria_id'] ?? 1);
        $precio = (float) ($request->body['precio'] ?? 0);
        $stock = (int) ($request->body['stock'] ?? 0);

        if ($nombre === '' || $precio <= 0 || $stock < 0) {
            throw new HttpException(400, 'Nombre, precio > 0 y stock >= 0 son obligatorios');
        }

        $id = $this->productoRepo->create(
            (int) $tienda['id'],
            $categoriaId,
            $nombre,
            isset($request->body['descripcion']) ? (string) $request->body['descripcion'] : null,
            $precio,
            $stock
        );

        Response::json(['id' => $id, 'nombre' => $nombre, 'precio' => $precio, 'stock' => $stock], 201);
    }

    public function update(Request $request): void
    {
        $id = (int) $request->params['id'];
        $prod = $this->productoRepo->findById($id);
        if ($prod === null) {
            throw new HttpException(404, 'Producto no encontrado');
        }
        $tienda = $this->tiendaRepo->findById((int) $prod['tienda_id']);
        if ($tienda !== null) {
            AuthMiddleware::assertOwnerOrAdmin($request->user ?? [], (int) $tienda['vendedor_id']);
        }

        $nombre = trim((string) ($request->body['nombre'] ?? $prod['nombre']));
        $precio = (float) ($request->body['precio'] ?? $prod['precio']);
        $stock = (int) ($request->body['stock'] ?? $prod['stock']);

        $this->productoRepo->update($id, $nombre, $precio, $stock);
        $this->publicador->publicar('stock_global', 'StockActualizado', [
            'producto_id' => $id,
            'stock' => $stock,
        ]);

        Response::json(['id' => $id, 'nombre' => $nombre, 'precio' => $precio, 'stock' => $stock]);
    }
}