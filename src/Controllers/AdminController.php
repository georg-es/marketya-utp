<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Repositories\OrdenRepository;
use App\Repositories\UsuarioRepository;
use App\Repositories\WebhookRepository;

final class AdminController
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepo,
        private readonly OrdenRepository $ordenRepo,
        private readonly WebhookRepository $webhookRepo
    ) {
    }

    public function usuarios(): void
    {
        Response::json(['usuarios' => $this->usuarioRepo->findAll()]);
    }

    public function ordenes(): void
    {
        Response::json(['ordenes' => $this->ordenRepo->findForRole('admin', 0)]);
    }

    public function webhooks(): void
    {
        Response::json(['webhooks' => $this->webhookRepo->findAll()]);
    }
}