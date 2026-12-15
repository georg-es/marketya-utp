<?php

declare(strict_types=1);

namespace Tests;

use App\Core\HttpException;
use App\Enums\EstadoOrden;
use App\Repositories\OrdenRepository;
use App\Services\EstadoOrdenService;
use App\Services\PublicadorInterface;
use PHPUnit\Framework\TestCase;

final class EstadoOrdenServiceTest extends TestCase
{
    public function testTransicionesValidasSonPermitidas(): void
    {
        $this->assertTrue(EstadoOrden::PENDIENTE_PAGO->puedeTransicionarA(EstadoOrden::PAGADO));
        $this->assertTrue(EstadoOrden::PAGADO->puedeTransicionarA(EstadoOrden::EMPACADO));
        $this->assertTrue(EstadoOrden::EMPACADO->puedeTransicionarA(EstadoOrden::ENVIADO));
        $this->assertTrue(EstadoOrden::ENVIADO->puedeTransicionarA(EstadoOrden::ENTREGADO));
    }

    public function testTransicionInvalidaDePendienteAEnviadoLanza409(): void
    {
        $ordenRepo = $this->createMock(OrdenRepository::class);
        $publicador = $this->createMock(PublicadorInterface::class);
        $service = new EstadoOrdenService($ordenRepo, $publicador);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(409);

        $service->validarTransicion(EstadoOrden::PENDIENTE_PAGO, EstadoOrden::ENVIADO);
    }

    public function testTransicionDesdeEntregadoLanza409(): void
    {
        $ordenRepo = $this->createMock(OrdenRepository::class);
        $publicador = $this->createMock(PublicadorInterface::class);
        $service = new EstadoOrdenService($ordenRepo, $publicador);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(409);

        $service->validarTransicion(EstadoOrden::ENTREGADO, EstadoOrden::EMPACADO);
    }

    public function testCambiarEstadoLlamaAlPublicadorConCanalCorrecto(): void
    {
        $ordenRepo = $this->createMock(OrdenRepository::class);
        $ordenRepo->method('findById')->with(10)->willReturn([
            'id' => 10,
            'comprador_id' => 4,
            'tienda_id' => 1,
            'estado' => 'PAGADO',
        ]);
        $ordenRepo->expects($this->once())->method('updateEstado')->with(10, 'EMPACADO', null);
        $ordenRepo->expects($this->once())->method('addHistorial');

        $canalesLlamados = [];
        $publicador = $this->createMock(PublicadorInterface::class);
        $publicador->expects($this->exactly(2))
            ->method('publicar')
            ->willReturnCallback(function (string $canal, string $evento, array $payload) use (&$canalesLlamados): void {
                $canalesLlamados[] = [$canal, $evento, $payload['estado']];
            });

        $service = new EstadoOrdenService($ordenRepo, $publicador);
        $res = $service->transicionar(10, 'EMPACADO', 2, 'Empacado en bodega');

        $this->assertSame('EMPACADO', $res['estado']);
        $this->assertSame(['usuario_4', 'EstadoOrdenActualizado', 'EMPACADO'], $canalesLlamados[0]);
        $this->assertSame(['tienda_1', 'EstadoOrdenActualizado', 'EMPACADO'], $canalesLlamados[1]);
    }
}