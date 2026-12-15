<?php

declare(strict_types=1);

namespace App\WebSocket;

use App\Core\JwtService;
use PDO;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use SplObjectStorage;
use Throwable;

final class MarketplaceWsServer implements MessageComponentInterface
{
    /** @var SplObjectStorage<ConnectionInterface, array{user_id: int, rol: string, canales: array<int, string>}> */
    private SplObjectStorage $clients;

    public function __construct(
        private readonly PDO $pdo,
        private readonly JwtService $jwt
    ) {
        $this->clients = new SplObjectStorage();
    }

    public function onOpen(ConnectionInterface $conn): void
    {
        /** @phpstan-ignore-next-line */
        $queryString = $conn->httpRequest->getUri()->getQuery();
        parse_str($queryString, $query);
        $token = (string) ($query['token'] ?? '');

        try {
            $claims = $this->jwt->decode($token);
            $userId = (int) $claims['sub'];
            $rol = (string) $claims['rol'];

            $canales = ['stock_global', 'usuario_' . $userId];
            if ($rol === 'vendedor') {
                $stmt = $this->pdo->prepare('SELECT id FROM tiendas WHERE vendedor_id = :uid');
                $stmt->execute(['uid' => $userId]);
                foreach ($stmt->fetchAll() as $row) {
                    $canales[] = 'tienda_' . $row['id'];
                }
            }

            $this->clients->attach($conn, [
                'user_id' => $userId,
                'rol' => $rol,
                'canales' => $canales,
            ]);

            $conn->send((string) json_encode([
                'evento' => 'Conectado',
                'canales' => $canales,
            ]));
            echo "[WS] Conectado usuario #{$userId} ({$rol})\n";
        } catch (Throwable) {
            $conn->send((string) json_encode(['evento' => 'Error', 'mensaje' => 'Token JWT invalido']));
            $conn->close();
        }
    }

    public function onMessage(ConnectionInterface $from, $msg): void
    {
        $from->send((string) json_encode(['evento' => 'Info', 'mensaje' => 'Solo lectura: usa la API REST']));
    }

    public function onClose(ConnectionInterface $conn): void
    {
        if ($this->clients->contains($conn)) {
            $this->clients->detach($conn);
        }
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        echo "[WS] Error: {$e->getMessage()}\n";
        $conn->close();
    }

    public function despacharEventosPendientes(): void
    {
        $stmt = $this->pdo->query('SELECT * FROM ws_eventos WHERE procesado = 0 ORDER BY id ASC LIMIT 50');
        $eventos = $stmt->fetchAll();

        foreach ($eventos as $ev) {
            $canal = (string) $ev['canal'];
            $mensaje = (string) json_encode([
                'canal' => $canal,
                'evento' => $ev['evento'],
                'payload' => json_decode((string) $ev['payload'], true),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            foreach ($this->clients as $client) {
                $meta = $this->clients[$client];
                if (in_array($canal, $meta['canales'], true) || $meta['rol'] === 'admin') {
                    $client->send($mensaje);
                }
            }

            $upd = $this->pdo->prepare('UPDATE ws_eventos SET procesado = 1 WHERE id = :id');
            $upd->execute(['id' => $ev['id']]);
        }
    }
}