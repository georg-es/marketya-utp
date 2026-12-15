<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\WebhookService;

final class WebhookController
{
    public function __construct(private readonly WebhookService $webhookService)
    {
    }

    public function recibirPago(Request $request): void
    {
        $signature = $request->header('x-signature') ?? '';
        $result = $this->webhookService->procesarPago($request->rawBody, $signature);
        Response::json($result, 200);
    }
}