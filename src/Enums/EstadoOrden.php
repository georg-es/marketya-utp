<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoOrden: string
{
    case PENDIENTE_PAGO = 'PENDIENTE_PAGO';
    case PAGADO = 'PAGADO';
    case PAGO_FALLIDO = 'PAGO_FALLIDO';
    case EMPACADO = 'EMPACADO';
    case ENVIADO = 'ENVIADO';
    case ENTREGADO = 'ENTREGADO';
    case CANCELADO = 'CANCELADO';

    /** @return array<int, self> */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::PENDIENTE_PAGO => [self::PAGADO, self::PAGO_FALLIDO, self::CANCELADO],
            self::PAGADO => [self::EMPACADO, self::CANCELADO],
            self::EMPACADO => [self::ENVIADO],
            self::ENVIADO => [self::ENTREGADO],
            self::PAGO_FALLIDO, self::ENTREGADO, self::CANCELADO => [],
        };
    }

    public function puedeTransicionarA(self $destino): bool
    {
        return in_array($destino, $this->transicionesPermitidas(), true);
    }
}