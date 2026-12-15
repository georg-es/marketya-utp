# MarketYa UTP — Plataforma Marketplace en Tiempo Real (PHP Puro)

Proyecto final de Desarrollo Web (Facultad de Ingeniería en Sistemas Computacionales, Lic. en Ciberseguridad — Universidad Tecnológica de Panamá).

Desarrollado en **PHP 8.3+ puro (probado en PHP 8.5.11) sin frameworks**, integrando **API REST (`/api/v1`)**, **WebSockets en tiempo real (Ratchet)** y **Webhooks firmados (HMAC-SHA256 + idempotencia)**.

## Stack Tecnológico
- **Backend:** PHP 8.3+ puro con arquitectura MVC propia (`Router`, `Controllers`, `Services`, `Repositories` con PDO preparado)
- **Base de datos:** MySQL 8 (MAMP) — 11 tablas núcleo en 3FN + tabla puente `ws_eventos`
- **Tiempo real:** Ratchet (`cboden/ratchet`) sobre ReactPHP (`ws://localhost:8080`)
- **Seguridad:** JWT (`firebase/php-jwt`) + refresh token, `Argon2id`/`bcrypt`, middleware por rol y dueño, rate limiting (60 req/min), validación HMAC-SHA256 con `hash_equals`
- **Calidad y documentación:** PHPUnit 11 (16 pruebas), PHPStan nivel 5, OpenAPI 3 + Swagger UI

## Instalación y Ejecución (MAMP + IDE)

1. **Clonar el repositorio:**
   ```bash
   git clone <URL_DE_TU_REPO>
   cd <CARPETA_DEL_PROYECTO>