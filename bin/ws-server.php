<?php

declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Config\Database;
use App\Core\JwtService;
use App\WebSocket\MarketplaceWsServer;
use Dotenv\Dotenv;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SocketServer;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$pdo = Database::getConnection();
$jwt = new JwtService($_ENV['JWT_SECRET'] ?? 'clave_desarrollo_insegura_cambiar_en_env');

$wsApp = new MarketplaceWsServer($pdo, $jwt);
$port = (int) ($_ENV['WS_PORT'] ?? 8080);

$loop = Loop::get();
$loop->addPeriodicTimer(1.0, static function () use ($wsApp): void {
    $wsApp->despacharEventosPendientes();
});

$socket = new SocketServer('0.0.0.0:' . $port, [], $loop);
$server = new IoServer(new HttpServer(new WsServer($wsApp)), $socket, $loop);

echo "Servidor WebSocket escuchando en ws://localhost:{$port}\n";
$server->run();