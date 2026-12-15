<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\JwtService;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UsuarioRepository;

final class AuthController
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepo,
        private readonly JwtService $jwt
    ) {
    }

    public function register(Request $request): void
    {
        $nombre = trim((string) ($request->body['nombre'] ?? ''));
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        $password = (string) ($request->body['password'] ?? '');
        $rol = (string) ($request->body['rol'] ?? 'comprador');

        if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            throw new HttpException(400, 'Nombre, email valido y password (min 6 caracteres) son obligatorios');
        }
        if (!in_array($rol, ['comprador', 'vendedor', 'mensajero'], true)) {
            throw new HttpException(400, 'Rol permitido para registro: comprador, vendedor o mensajero');
        }
        if ($this->usuarioRepo->findByEmail($email) !== null) {
            throw new HttpException(409, 'Ya existe un usuario con ese correo');
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($password, $algo);
        $id = $this->usuarioRepo->create($nombre, $email, $hash, $rol);

        $user = ['id' => $id, 'nombre' => $nombre, 'email' => $email, 'rol' => $rol];
        Response::json([
            'usuario' => $user,
            'access_token' => $this->jwt->createAccessToken($user),
            'refresh_token' => $this->jwt->createRefreshToken($id),
        ], 201);
    }

    public function login(Request $request): void
    {
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        $password = (string) ($request->body['password'] ?? '');

        $row = $this->usuarioRepo->findByEmail($email);
        if ($row === null || !password_verify($password, (string) $row['password_hash'])) {
            throw new HttpException(401, 'Credenciales invalidas');
        }

        $user = [
            'id' => (int) $row['id'],
            'nombre' => (string) $row['nombre'],
            'email' => (string) $row['email'],
            'rol' => (string) $row['rol'],
        ];

        Response::json([
            'usuario' => $user,
            'access_token' => $this->jwt->createAccessToken($user),
            'refresh_token' => $this->jwt->createRefreshToken($user['id']),
        ]);
    }

    public function refresh(Request $request): void
    {
        $token = (string) ($request->body['refresh_token'] ?? '');
        if ($token === '') {
            throw new HttpException(400, 'refresh_token es obligatorio');
        }
        $claims = $this->jwt->decode($token);
        if (($claims['type'] ?? '') !== 'refresh') {
            throw new HttpException(401, 'Token de refresco invalido');
        }
        $row = $this->usuarioRepo->findById((int) $claims['sub']);
        if ($row === null) {
            throw new HttpException(401, 'Usuario no encontrado');
        }
        $user = [
            'id' => (int) $row['id'],
            'nombre' => (string) $row['nombre'],
            'email' => (string) $row['email'],
            'rol' => (string) $row['rol'],
        ];
        Response::json(['access_token' => $this->jwt->createAccessToken($user)]);
    }

    public function me(Request $request): void
    {
        Response::json(['usuario' => $request->user]);
    }
}