<?php
declare(strict_types=1);

use App\Controllers\ApiKeysController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/api-docs', [ApiKeysController::class, 'docs'], ['auth']);
    $router->post('/api-key/regenerate', [ApiKeysController::class, 'regenerateKey'], ['auth']);
    $router->post('/api-key/webhook', [ApiKeysController::class, 'saveWebhook'], ['auth']);
    $router->post('/api-key/webhook-secret/regenerate', [ApiKeysController::class, 'regenerateWebhookSecret'], ['auth']);
};
