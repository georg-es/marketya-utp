<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\TiendaRepository;

final class TiendaController
{
    public function __construct(private readonly TiendaRepository $tiendaRepo)
    {
    }

    public function index(): void
    {
        Response::json(['tiendas' => $this->tiendaRepo->findAll()]);
    }

    public function store(Request $request): void
    {
        $nombre = trim((string) ($request->body['nombre'] ?? ''));
        if ($nombre === '') {
            throw new HttpException(400, 'El nombre de la tienda es obligatorio');
        }
        $vendedorId = (int) ($request->user['id'] ?? 0);
        $id = $this->tiendaRepo->create(
            $vendedorId,
            $nombre,
            isset($request->body['descripcion']) ? (string) $request->body['descripcion'] : null,
            isset($request->body['telefono']) ? (string) $request->body['telefono'] : null
        );
        Response::json(['id' => $id, 'nombre' => $nombre], 201);
    }

    public function categorias(): void
    {
        Response::json(['categorias' => $this->tiendaRepo->findAllCategorias()]);
    }
}