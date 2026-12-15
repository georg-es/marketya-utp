<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Enums\EstadoOrden;
use App\Repositories\OrdenRepository;

final class EstadoOrdenService
{
    public function __construct(
        private readonly OrdenRepository $ordenRepo,
        private readonly PublicadorInterface $publicador
    ) {
    }

    public function validarTransicion(EstadoOrden $actual, EstadoOrden $destino): void
    {
        if (!$actual->puedeTransicionarA($destino)) {
            throw new HttpException(
                409,
                sprintf('Transicion invalida de %s a %s', $actual->value, $destino->value)
            );
        }
    }

    /** @return array<string, mixed> */
    public function transicionar(
        int $ordenId,
        string $nuevoEstadoStr,
        ?int $usuarioId,
        ?string $nota = null,
        ?int $mensajeroId = null
    ): array {
        $orden = $this->ordenRepo->findById($ordenId);
        if ($orden === null) {
            throw new HttpException(404, 'Orden no encontrada');
        }

        $actual = EstadoOrden::from((string) $orden['estado']);
        $destino = EstadoOrden::tryFrom($nuevoEstadoStr);
        if ($destino === null) {
            throw new HttpException(400, 'Estado de orden desconocido: ' . $nuevoEstadoStr);
        }

        $this->validarTransicion($actual, $destino);

        $this->ordenRepo->updateEstado($ordenId, $destino->value, $mensajeroId);
        $this->ordenRepo->addHistorial($ordenId, $actual->value, $destino->value, $usuarioId, $nota);

        $eventoPayload = [
            'orden_id' => $ordenId,
            'estado_anterior' => $actual->value,
            'estado' => $destino->value,
            'nota' => $nota,
            'timestamp' => date(DATE_ATOM),
        ];

        $this->publicador->publicar('usuario_' . $orden['comprador_id'], 'EstadoOrdenActualizado', $eventoPayload);
        $this->publicador->publicar('tienda_' . $orden['tienda_id'], 'EstadoOrdenActualizado', $eventoPayload);

        return $eventoPayload;
    }
}