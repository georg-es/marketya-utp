<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Repositories\OrdenRepository;
use App\Repositories\WebhookRepository;

final class WebhookService
{
    public function __construct(
        private readonly WebhookRepository $webhookRepo,
        private readonly OrdenRepository $ordenRepo,
        private readonly EstadoOrdenService $estadoService,
        private readonly PublicadorInterface $publicador,
        private readonly string $webhookSecret
    ) {
    }

    public function verificarFirma(string $rawBody, string $signatureHeader): bool
    {
        if ($signatureHeader === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);
        return hash_equals($expected, $signatureHeader);
    }

    /** @return array<string, mixed> */
    public function procesarPago(string $rawBody, string $signatureHeader): array
    {
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw new HttpException(400, 'Payload JSON invalido');
        }

        $eventoId = (string) ($payload['evento_id'] ?? '');
        $tipoEvento = (string) ($payload['tipo'] ?? 'pago.desconocido');
        $ordenId = (int) ($payload['orden_id'] ?? 0);

        if ($eventoId === '' || $ordenId <= 0) {
            throw new HttpException(400, 'evento_id y orden_id son obligatorios');
        }

        if (!$this->verificarFirma($rawBody, $signatureHeader)) {
            $this->webhookRepo->save(
                $eventoId . '_invalid_' . uniqid(),
                $tipoEvento,
                $signatureHeader,
                false,
                401,
                $rawBody
            );
            throw new HttpException(401, 'Firma X-Signature invalida');
        }

        if ($this->webhookRepo->existsByEventoId($eventoId)) {
            return [
                'status' => 'ignorado_duplicado',
                'idempotente' => true,
                'evento_id' => $eventoId,
                'mensaje' => 'Evento ya procesado previamente',
            ];
        }

        $orden = $this->ordenRepo->findById($ordenId);
        if ($orden === null) {
            throw new HttpException(404, 'Orden no encontrada para el webhook');
        }

        $aprobado = $tipoEvento === 'pago.aprobado';
        $nuevoEstado = $aprobado ? 'PAGADO' : 'PAGO_FALLIDO';
        $estadoPago = $aprobado ? 'APROBADO' : 'RECHAZADO';
        $referencia = (string) ($payload['referencia'] ?? $eventoId);

        $this->webhookRepo->save($eventoId, $tipoEvento, $signatureHeader, true, 200, $rawBody);
        $this->ordenRepo->updatePago($ordenId, $estadoPago, $referencia);

        $this->estadoService->transicionar(
            $ordenId,
            $nuevoEstado,
            null,
            'Actualizado por Webhook (' . $tipoEvento . ')'
        );

        if ($aprobado) {
            $this->publicador->publicar('tienda_' . $orden['tienda_id'], 'NuevaOrden', [
                'orden_id' => $ordenId,
                'comprador' => $orden['comprador_nombre'],
                'total' => (float) $orden['total'],
                'estado' => 'PAGADO',
                'timestamp' => date(DATE_ATOM),
            ]);
        }

        return [
            'status' => 'procesado',
            'evento_id' => $eventoId,
            'orden_id' => $ordenId,
            'nuevo_estado' => $nuevoEstado,
        ];
    }
}