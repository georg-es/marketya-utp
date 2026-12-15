<?php

declare(strict_types=1);

namespace App\Core;

final class AuthMiddleware
{
    public function __construct(private readonly JwtService $jwt)
    {
    }

    /** @param array<int, string> $allowedRoles */
    public function handle(array $allowedRoles = []): callable
    {
        return function (Request $request) use ($allowedRoles): void {
            $token = $request->bearerToken();
            if ($token === null) {
                throw new HttpException(401, 'Falta cabecera Authorization Bearer');
            }

            $claims = $this->jwt->decode($token);
            if (($claims['type'] ?? '') !== 'access') {
                throw new HttpException(401, 'Tipo de token invalido');
            }

            $request->user = [
                'id' => (int) $claims['sub'],
                'email' => (string) $claims['email'],
                'rol' => (string) $claims['rol'],
                'nombre' => (string) $claims['nombre'],
            ];

            if ($allowedRoles !== [] && !in_array($request->user['rol'], $allowedRoles, true)) {
                throw new HttpException(403, 'Acceso denegado para el rol: ' . $request->user['rol']);
            }
        };
    }

    /** @param array<string, mixed> $user */
    public static function assertOwnerOrAdmin(array $user, int $ownerId): void
    {
        if (($user['rol'] ?? '') === 'admin') {
            return;
        }
        if ((int) ($user['id'] ?? 0) !== $ownerId) {
            throw new HttpException(403, 'No tienes permiso para acceder a este recurso');
        }
    }
}