<?php

declare(strict_types=1);

namespace Tests;

use App\Core\AuthMiddleware;
use App\Core\HttpException;
use App\Core\JwtService;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class AuthAndRoleTest extends TestCase
{
    private JwtService $jwt;

    protected function setUp(): void
    {
        $this->jwt = new JwtService('test_secret_key_for_phpunit_32_chars_min', 3600, 86400);
    }

    public function testPasswordHashYVerifyFuncionanCorrectamente(): void
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash('ClaveSegura2026!', $algo);

        $this->assertTrue(password_verify('ClaveSegura2026!', $hash));
        $this->assertFalse(password_verify('ClaveIncorrecta', $hash));
    }

    public function testJwtValidoSeDecodificaConClaimsCorrectos(): void
    {
        $token = $this->jwt->createAccessToken([
            'id' => 4,
            'email' => 'comprador@marketplace.test',
            'rol' => 'comprador',
            'nombre' => 'Ana Compradora',
        ]);

        $claims = $this->jwt->decode($token);
        $this->assertSame(4, $claims['sub']);
        $this->assertSame('comprador', $claims['rol']);
    }

    public function testJwtInvalidoLanza401(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(401);
        $this->jwt->decode('token.totalmente.invalido');
    }

    public function testAccesoDenegadoConRolEquivocadoLanza403(): void
    {
        $token = $this->jwt->createAccessToken([
            'id' => 4,
            'email' => 'comprador@marketplace.test',
            'rol' => 'comprador',
            'nombre' => 'Ana',
        ]);

        $req = new Request('GET', '/api/v1/admin/webhooks', ['authorization' => 'Bearer ' . $token], [], [], '');
        $middleware = (new AuthMiddleware($this->jwt))->handle(['admin']);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(403);
        $middleware($req);
    }
}