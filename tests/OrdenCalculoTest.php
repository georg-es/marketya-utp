<?php

declare(strict_types=1);

namespace Tests;

use App\Core\HttpException;
use App\Services\OrdenCalculoService;
use PHPUnit\Framework\TestCase;

final class OrdenCalculoTest extends TestCase
{
    private OrdenCalculoService $service;

    /** @var array<int, array<string, mixed>> */
    private array $catalogo;

    protected function setUp(): void
    {
        $this->service = new OrdenCalculoService();
        $this->catalogo = [
            1 => ['id' => 1, 'tienda_id' => 1, 'nombre' => 'Teclado RGB', 'precio' => 59.99, 'stock' => 10],
            2 => ['id' => 2, 'tienda_id' => 1, 'nombre' => 'Mouse Pro', 'precio' => 34.50, 'stock' => 5],
        ];
    }

    public function testCalculaTotalExactoConProductosValidos(): void
    {
        $res = $this->service->validarYCalcular([
            ['producto_id' => 1, 'cantidad' => 2],
            ['producto_id' => 2, 'cantidad' => 1],
        ], $this->catalogo);

        $this->assertSame(154.48, $res['total']);
        $this->assertSame(1, $res['tienda_id']);
        $this->assertCount(2, $res['items']);
        $this->assertSame(8, $res['items'][0]['stock_restante']);
    }

    public function testProductoInexistenteLanza404(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);

        $this->service->validarYCalcular([
            ['producto_id' => 999, 'cantidad' => 1],
        ], $this->catalogo);
    }

    public function testStockInsuficienteLanza409(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(409);

        $this->service->validarYCalcular([
            ['producto_id' => 2, 'cantidad' => 50],
        ], $this->catalogo);
    }

    public function testOrdenVaciaLanza400(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(400);

        $this->service->validarYCalcular([], $this->catalogo);
    }
}