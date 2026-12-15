<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\DireccionRepository;

final class DireccionController
{
    public function __construct(private readonly DireccionRepository $direccionRepo)
    {
    }

    public function index(Request $request): void
    {
        $uid = (int) ($request->user['id'] ?? 0);
        Response::json(['direcciones' => $this->direccionRepo->findByUsuario($uid)]);
    }

    public function store(Request $request): void
    {
        $etiqueta = trim((string) ($request->body['etiqueta'] ?? 'Casa'));
        $calle = trim((string) ($request->body['calle'] ?? ''));
        $ciudad = trim((string) ($request->body['ciudad'] ?? 'Ciudad de Panama'));
        $ref = isset($request->body['referencia']) ? trim((string) $request->body['referencia']) : null;

        if ($calle === '') {
            throw new HttpException(400, 'La calle es obligatoria');
        }

        $id = $this->direccionRepo->create((int) ($request->user['id'] ?? 0), $etiqueta, $calle, $ciudad, $ref);
        Response::json(['id' => $id, 'etiqueta' => $etiqueta, 'calle' => $calle, 'ciudad' => $ciudad], 201);
    }
}