<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Config\Database;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\DireccionController;
use App\Controllers\OrdenController;
use App\Controllers\ProductoController;
use App\Controllers\TiendaController;
use App\Controllers\WebhookController;
use App\Core\AuthMiddleware;
use App\Core\HttpException;
use App\Core\JwtService;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\ChatRepository;
use App\Repositories\DireccionRepository;
use App\Repositories\OrdenRepository;
use App\Repositories\ProductoRepository;
use App\Repositories\TiendaRepository;
use App\Repositories\UsuarioRepository;
use App\Repositories\WebhookRepository;
use App\Services\EstadoOrdenService;
use App\Services\PublicadorEventosService;
use App\Services\WebhookService;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Signature');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $pdo = Database::getConnection();
    $jwt = new JwtService(
        $_ENV['JWT_SECRET'] ?? 'clave_desarrollo_insegura_cambiar_en_env',
        (int) ($_ENV['JWT_TTL_SECONDS'] ?? 3600),
        (int) ($_ENV['JWT_REFRESH_TTL_SECONDS'] ?? 604800)
    );
    $auth = new AuthMiddleware($jwt);
    $rate = new RateLimiter(dirname(__DIR__) . '/storage/ratelimit', 60);

    $usuarioRepo = new UsuarioRepository($pdo);
    $tiendaRepo = new TiendaRepository($pdo);
    $productoRepo = new ProductoRepository($pdo);
    $direccionRepo = new DireccionRepository($pdo);
    $ordenRepo = new OrdenRepository($pdo);
    $webhookRepo = new WebhookRepository($pdo);
    $chatRepo = new ChatRepository($pdo);

    $publicador = new PublicadorEventosService($pdo);
    $estadoService = new EstadoOrdenService($ordenRepo, $publicador);
    $webhookService = new WebhookService(
        $webhookRepo,
        $ordenRepo,
        $estadoService,
        $publicador,
        $_ENV['WEBHOOK_SECRET'] ?? 'whsec_marketplace_utp_2026_secreto_demo'
    );

    $authCtrl = new AuthController($usuarioRepo, $jwt);
    $tiendaCtrl = new TiendaController($tiendaRepo);
    $productoCtrl = new ProductoController($productoRepo, $tiendaRepo, $publicador);
    $direccionCtrl = new DireccionController($direccionRepo);
    $ordenCtrl = new OrdenController($ordenRepo, $productoRepo, $direccionRepo, $chatRepo, $estadoService, $publicador);
    $webhookCtrl = new WebhookController($webhookService);
    $adminCtrl = new AdminController($usuarioRepo, $ordenRepo, $webhookRepo);

    $router = new Router();

    $router->add('GET', '/api/v1/health', static function (): void {
        Response::json(['status' => 'ok', 'service' => 'Marketplace API v1', 'php' => PHP_VERSION]);
    });

    // Auth
    $router->add('POST', '/api/v1/auth/register', [$authCtrl, 'register'], [$rate->handle()]);
    $router->add('POST', '/api/v1/auth/login', [$authCtrl, 'login'], [$rate->handle()]);
    $router->add('POST', '/api/v1/auth/refresh', [$authCtrl, 'refresh'], [$rate->handle()]);
    $router->add('GET', '/api/v1/auth/me', [$authCtrl, 'me'], [$auth->handle(), $rate->handle()]);

    // Tiendas y Categorias
    $router->add('GET', '/api/v1/tiendas', [$tiendaCtrl, 'index'], [$rate->handle()]);
    $router->add('POST', '/api/v1/tiendas', [$tiendaCtrl, 'store'], [$auth->handle(['vendedor', 'admin']), $rate->handle()]);
    $router->add('GET', '/api/v1/categorias', [$tiendaCtrl, 'categorias'], [$rate->handle()]);

    // Productos
    $router->add('GET', '/api/v1/productos', [$productoCtrl, 'index'], [$rate->handle()]);
    $router->add('GET', '/api/v1/productos/{id}', [$productoCtrl, 'show'], [$rate->handle()]);
    $router->add('POST', '/api/v1/productos', [$productoCtrl, 'store'], [$auth->handle(['vendedor', 'admin']), $rate->handle()]);
    $router->add('PUT', '/api/v1/productos/{id}', [$productoCtrl, 'update'], [$auth->handle(['vendedor', 'admin']), $rate->handle()]);

    // Direcciones
    $router->add('GET', '/api/v1/direcciones', [$direccionCtrl, 'index'], [$auth->handle(['comprador', 'admin']), $rate->handle()]);
    $router->add('POST', '/api/v1/direcciones', [$direccionCtrl, 'store'], [$auth->handle(['comprador', 'admin']), $rate->handle()]);

    // Ordenes y Chat
    $router->add('POST', '/api/v1/ordenes', [$ordenCtrl, 'store'], [$auth->handle(['comprador']), $rate->handle()]);
    $router->add('GET', '/api/v1/ordenes', [$ordenCtrl, 'index'], [$auth->handle(), $rate->handle()]);
    $router->add('GET', '/api/v1/ordenes/{id}', [$ordenCtrl, 'show'], [$auth->handle(), $rate->handle()]);
    $router->add('PATCH', '/api/v1/ordenes/{id}/estado', [$ordenCtrl, 'cambiarEstado'], [$auth->handle(['vendedor', 'mensajero', 'admin', 'comprador']), $rate->handle()]);
    $router->add('GET', '/api/v1/ordenes/{id}/mensajes', [$ordenCtrl, 'mensajes'], [$auth->handle(), $rate->handle()]);
    $router->add('POST', '/api/v1/ordenes/{id}/mensajes', [$ordenCtrl, 'enviarMensaje'], [$auth->handle(), $rate->handle()]);

    // Admin
    $router->add('GET', '/api/v1/admin/usuarios', [$adminCtrl, 'usuarios'], [$auth->handle(['admin']), $rate->handle()]);
    $router->add('GET', '/api/v1/admin/ordenes', [$adminCtrl, 'ordenes'], [$auth->handle(['admin']), $rate->handle()]);
    $router->add('GET', '/api/v1/admin/webhooks', [$adminCtrl, 'webhooks'], [$auth->handle(['admin']), $rate->handle()]);

    // Webhook externo (sin JWT; usa firma HMAC-SHA256)
    $router->add('POST', '/webhooks/pagos', [$webhookCtrl, 'recibirPago']);

    $router->dispatch(Request::fromGlobals());
} catch (HttpException $e) {
    Response::error($e->getMessage(), $e->statusCode, $e->details);
} catch (Throwable $e) {
    Response::error('Error interno del servidor: ' . $e->getMessage(), 500);
}