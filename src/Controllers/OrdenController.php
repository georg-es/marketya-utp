<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ChatRepository;
use App\Repositories\DireccionRepository;
use App\Repositories\OrdenRepository;
use App\Repositories\ProductoRepository;
use App\Services\EstadoOrdenService;
use App\Services\OrdenCalculoService;
use App\Services\PublicadorInterface;
use Throwable;

final class OrdenController
{
    private readonly OrdenCalculoService $calculoService;

    public function __construct(
        private readonly OrdenRepository $ordenRepo,
        private readonly ProductoRepository $productoRepo,
        private readonly DireccionRepository $direccionRepo,
        private readonly ChatRepository $chatRepo,
        private readonly EstadoOrdenService $estadoService,
        private readonly PublicadorInterface $publicador
    ) {
        $this->calculoService = new OrdenCalculoService();
    }

    public function store(Request $request): void
    {
        $uid = (int) ($request->user['id'] ?? 0);
        $direccionId = (int) ($request->body['direccion_id'] ?? 0);
        $itemsReq = is_array($request->body['items'] ?? null) ? $request->body['items'] : [];

        $dir = $this->direccionRepo->findById($direccionId);
        if ($dir === null || (int) $dir['usuario_id'] !== $uid) {
            throw new HttpException(400, 'Direccion de envio invalida');
        }

        $catalogoById = [];
        foreach ($itemsReq as $it) {
            $pid = (int) ($it['producto_id'] ?? 0);
            if ($pid > 0 && !isset($catalogoById[$pid])) {
                $p = $this->productoRepo->findById($pid);
                if ($p !== null) {
                    $catalogoById[$pid] = $p;
                }
            }
        }

        $calculo = $this->calculoService->validarYCalcular($itemsReq, $catalogoById);

        $pdo = $this->ordenRepo->getPdo();
        $pdo->beginTransaction();
        try {
            foreach ($calculo['items'] as $item) {
                $ok = $this->productoRepo->decrementStock($item['producto_id'], $item['cantidad']);
                if (!$ok) {
                    throw new HttpException(409, 'Stock agotado durante la compra');
                }
            }

            $ordenId = $this->ordenRepo->create(
                $uid,
                $calculo['tienda_id'],
                $direccionId,
                $calculo['total'],
                $calculo['items']
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        foreach ($calculo['items'] as $item) {
            $this->publicador->publicar('stock_global', 'StockActualizado', [
                'producto_id' => $item['producto_id'],
                'stock' => $item['stock_restante'],
            ]);
        }

        Response::json([
            'orden_id' => $ordenId,
            'estado' => 'PENDIENTE_PAGO',
            'total' => $calculo['total'],
            'pago_url' => ($_ENV['APP_URL'] ?? 'http://localhost:8000') . '/simulador-pago?orden_id=' . $ordenId,
        ], 201);
    }

    public function index(Request $request): void
    {
        $ordenes = $this->ordenRepo->findForRole(
            (string) ($request->user['rol'] ?? 'comprador'),
            (int) ($request->user['id'] ?? 0)
        );
        Response::json(['ordenes' => $ordenes]);
    }

    public function show(Request $request): void
    {
        $orden = $this->ordenRepo->findById((int) $request->params['id']);
        if ($orden === null) {
            throw new HttpException(404, 'Orden no encontrada');
        }

        $rol = (string) ($request->user['rol'] ?? '');
        if ($rol === 'comprador') {
            AuthMiddleware::assertOwnerOrAdmin($request->user ?? [], (int) $orden['comprador_id']);
        } elseif ($rol === 'vendedor') {
            AuthMiddleware::assertOwnerOrAdmin($request->user ?? [], (int) $orden['vendedor_id']);
        }

        Response::json(['orden' => $orden]);
    }

    public function cambiarEstado(Request $request): void
    {
        $ordenId = (int) $request->params['id'];
        $nuevoEstado = strtoupper(trim((string) ($request->body['estado'] ?? '')));
        $nota = isset($request->body['nota']) ? trim((string) $request->body['nota']) : null;

        if ($nuevoEstado === 'PAGADO') {
            throw new HttpException(403, 'El estado PAGADO solo puede establecerse via Webhook de pagos');
        }

        $rol = (string) ($request->user['rol'] ?? '');
        $uid = (int) ($request->user['id'] ?? 0);
        $mensajeroId = $rol === 'mensajero' ? $uid : null;

        $resultado = $this->estadoService->transicionar($ordenId, $nuevoEstado, $uid, $nota, $mensajeroId);
        Response::json($resultado);
    }

    public function mensajes(Request $request): void
    {
        $ordenId = (int) $request->params['id'];
        $orden = $this->ordenRepo->findById($ordenId);
        if ($orden === null) {
            throw new HttpException(404, 'Orden no encontrada');
        }
        Response::json(['mensajes' => $this->chatRepo->findByOrden($ordenId)]);
    }

    public function enviarMensaje(Request $request): void
    {
        $ordenId = (int) $request->params['id'];
        $orden = $this->ordenRepo->findById($ordenId);
        if ($orden === null) {
            throw new HttpException(404, 'Orden no encontrada');
        }
        $texto = trim((string) ($request->body['mensaje'] ?? ''));
        if ($texto === '') {
            throw new HttpException(400, 'El mensaje no puede estar vacio');
        }

        $uid = (int) ($request->user['id'] ?? 0);
        $id = $this->chatRepo->create($ordenId, $uid, $texto);

        $payload = [
            'id' => $id,
            'orden_id' => $ordenId,
            'remitente_id' => $uid,
            'remitente_nombre' => $request->user['nombre'] ?? '',
            'remitente_rol' => $request->user['rol'] ?? '',
            'mensaje' => $texto,
            'creado_en' => date(DATE_ATOM),
        ];

        $this->publicador->publicar('usuario_' . $orden['comprador_id'], 'NuevoMensaje', $payload);
        $this->publicador->publicar('tienda_' . $orden['tienda_id'], 'NuevoMensaje', $payload);

        Response::json($payload, 201);
    }
}