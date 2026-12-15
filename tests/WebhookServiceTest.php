<?php

declare(strict_types=1);

namespace Tests;

use App\Core\HttpException;
use App\Repositories\OrdenRepository;
use App\Repositories\WebhookRepository;
use App\Services\EstadoOrdenService;
use App\Services\PublicadorInterface;
use App\Services\WebhookService;
use PHPUnit\Framework\TestCase;

final class WebhookServiceTest extends TestCase
{
    private const SECRET = 'whsec_test_secret_123';

    public function testWebhookConFirmaValidaApruebaPagoYNotifica(): void
    {
        $webhookRepo = $this->createMock(WebhookRepository::class);
        $webhookRepo->method('existsByEventoId')->with('evt_001')->willReturn(false);
        $webhookRepo->expects($this->once())->method('save');

        $ordenRepo = $this->createMock(OrdenRepository::class);
        $ordenRepo->method('findById')->with(1)->willReturn([
            'id' => 1,
            'comprador_id' => 4,
            'comprador_nombre' => 'Ana',
            'tienda_id' => 1,
            'total' => 59.99,
            'estado' => 'PENDIENTE_PAGO',
        ]);
        $ordenRepo->expects($this->once())->method('updatePago')->with(1, 'APROBADO', 'REF-1');

        $publicador = $this->createMock(PublicadorInterface::class);
        $publicador->expects($this->atLeast(2))->method('publicar');

        $estadoService = new EstadoOrdenService($ordenRepo, $publicador);
        $service = new WebhookService($webhookRepo, $ordenRepo, $estadoService, $publicador, self::SECRET);

        $raw = (string) json_encode([
            'evento_id' => 'evt_001',
            'tipo' => 'pago.aprobado',
            'orden_id' => 1,
            'referencia' => 'REF-1',
        ]);
        $firma = hash_hmac('sha256', $raw, self::SECRET);

        $res = $service->procesarPago($raw, $firma);
        $this->assertSame('procesado', $res['status']);
        $this->assertSame('PAGADO', $res['nuevo_estado']);
    }

    public function testWebhookConFirmaInvalidaLanza401(): void
    {
        $webhookRepo = $this->createMock(WebhookRepository::class);
        $webhookRepo->expects($this->once())->method('save');

        $ordenRepo = $this->createMock(OrdenRepository::class);
        $publicador = $this->createMock(PublicadorInterface::class);
        $estadoService = new EstadoOrdenService($ordenRepo, $publicador);
        $service = new WebhookService($webhookRepo, $ordenRepo, $estadoService, $publicador, self::SECRET);

        $raw = (string) json_encode(['evento_id' => 'evt_bad', 'tipo' => 'pago.aprobado', 'orden_id' => 1]);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(401);

        $service->procesarPago($raw, 'firma_totalmente_falsa');
    }

    public function testWebhookDuplicadoNoReprocesaPorIdempotencia(): void
    {
        $webhookRepo = $this->createMock(WebhookRepository::class);
        $webhookRepo->method('existsByEventoId')->with('evt_dup')->willReturn(true);
        $webhookRepo->expects($this->never())->method('save');

        $ordenRepo = $this->createMock(OrdenRepository::class);
        $ordenRepo->expects($this->never())->method('updatePago');

        $publicador = $this->createMock(PublicadorInterface::class);
        $publicador->expects($this->never())->method('publicar');

        $estadoService = new EstadoOrdenService($ordenRepo, $publicador);
        $service = new WebhookService($webhookRepo, $ordenRepo, $estadoService, $publicador, self::SECRET);

        $raw = (string) json_encode(['evento_id' => 'evt_dup', 'tipo' => 'pago.aprobado', 'orden_id' => 1]);
        $firma = hash_hmac('sha256', $raw, self::SECRET);

        $res = $service->procesarPago($raw, $firma);
        $this->assertTrue($res['idempotente']);
        $this->assertSame('ignorado_duplicado', $res['status']);
    }

    public function testWebhookPagoRechazadoMarcaPagoFallido(): void
    {
        $webhookRepo = $this->createMock(WebhookRepository::class);
        $webhookRepo->method('existsByEventoId')->willReturn(false);

        $ordenRepo = $this->createMock(OrdenRepository::class);
        $ordenRepo->method('findById')->with(2)->willReturn([
            'id' => 2,
            'comprador_id' => 4,
            'comprador_nombre' => 'Ana',
            'tienda_id' => 1,
            'total' => 30.00,
            'estado' => 'PENDIENTE_PAGO',
        ]);
        $ordenRepo->expects($this->once())->method('updatePago')->with(2, 'RECHAZADO', 'REF-FAIL');

        $publicador = $this->createMock(PublicadorInterface::class);
        $estadoService = new EstadoOrdenService($ordenRepo, $publicador);
        $service = new WebhookService($webhookRepo, $ordenRepo, $estadoService, $publicador, self::SECRET);

        $raw = (string) json_encode([
            'evento_id' => 'evt_fail',
            'tipo' => 'pago.rechazado',
            'orden_id' => 2,
            'referencia' => 'REF-FAIL',
        ]);
        $firma = hash_hmac('sha256', $raw, self::SECRET);

        $res = $service->procesarPago($raw, $firma);
        $this->assertSame('PAGO_FALLIDO', $res['nuevo_estado']);
    }
}