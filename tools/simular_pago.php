<?php

declare(strict_types=1);

/**
 * Simulador de Pasarela de Pagos (Webhook HMAC-SHA256)
 * Uso:
 *   php tools/simular_pago.php --orden=1 --accion=aprobar
 *   php tools/simular_pago.php --orden=1 --accion=rechazar
 *   php tools/simular_pago.php --orden=1 --accion=duplicar
 *   php tools/simular_pago.php --orden=1 --accion=firma-invalida
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$opts = getopt('', ['orden:', 'accion:', 'url::']);
$ordenId = (int) ($opts['orden'] ?? 1);
$accion = (string) ($opts['accion'] ?? 'aprobar');
$baseUrl = rtrim((string) ($opts['url'] ?? ($_ENV['APP_URL'] ?? 'http://localhost:8000')), '/');
$secret = $_ENV['WEBHOOK_SECRET'] ?? 'whsec_marketplace_utp_2026_secreto_demo';

function enviarWebhook(string $url, array $payload, string $firma): void
{
    $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-Signature: {$firma}\r\n",
            'content' => $json,
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);
    $response = file_get_contents($url, false, $ctx);
    $statusLine = $http_response_header[0] ?? 'SIN RESPUESTA';
    echo "-> {$statusLine}\n{$response}\n\n";
}

$endpoint = $baseUrl . '/webhooks/pagos';
$eventoId = 'evt_' . $ordenId . '_' . time();
$tipo = $accion === 'rechazar' ? 'pago.rechazado' : 'pago.aprobado';

$payload = [
    'evento_id' => $eventoId,
    'tipo' => $tipo,
    'orden_id' => $ordenId,
    'referencia' => 'PAY-' . strtoupper(bin2hex(random_bytes(4))),
    'timestamp' => date(DATE_ATOM),
];

$rawJson = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$firmaValida = hash_hmac('sha256', $rawJson, $secret);

echo "=== Simulador de Webhook ({$accion}) -> {$endpoint} ===\n";

if ($accion === 'firma-invalida') {
    enviarWebhook($endpoint, $payload, 'firma_alterada_falsa_123456');
} elseif ($accion === 'duplicar') {
    echo "[Envio 1 - original]\n";
    enviarWebhook($endpoint, $payload, $firmaValida);
    echo "[Envio 2 - duplicado con mismo evento_id: {$eventoId}]\n";
    enviarWebhook($endpoint, $payload, $firmaValida);
} else {
    enviarWebhook($endpoint, $payload, $firmaValida);
}