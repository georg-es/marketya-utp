<?php

declare(strict_types=1);

namespace App\Core;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

final class JwtService
{
    public function __construct(
        private readonly string $secret,
        private readonly int $ttlSeconds = 3600,
        private readonly int $refreshTtlSeconds = 604800
    ) {
    }

    /** @param array{id: int, email: string, rol: string, nombre: string} $user */
    public function createAccessToken(array $user): string
    {
        $now = time();
        return JWT::encode([
            'sub' => $user['id'],
            'email' => $user['email'],
            'rol' => $user['rol'],
            'nombre' => $user['nombre'],
            'type' => 'access',
            'iat' => $now,
            'exp' => $now + $this->ttlSeconds,
        ], $this->secret, 'HS256');
    }

    public function createRefreshToken(int $userId): string
    {
        $now = time();
        return JWT::encode([
            'sub' => $userId,
            'type' => 'refresh',
            'iat' => $now,
            'exp' => $now + $this->refreshTtlSeconds,
        ], $this->secret, 'HS256');
    }

    /** @return array<string, mixed> */
    public function decode(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, 'HS256'));
            return (array) $decoded;
        } catch (Throwable) {
            throw new HttpException(401, 'Token JWT invalido o expirado');
        }
    }
}