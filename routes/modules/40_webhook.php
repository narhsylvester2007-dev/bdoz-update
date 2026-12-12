<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\WebhookController;
return static function (Router $r): void {
    $r->post('/webhook/paystack', [WebhookController::class, 'paystack'], ['nocsrf']);
    $r->post('/webhook/moolre', [WebhookController::class, 'moolre'], ['nocsrf']);
    $r->any('/webhook/poll', [WebhookController::class, 'poll'], ['nocsrf']);
    $r->get('/webhook/debug-order', [WebhookController::class, 'debugOrder'], ['nocsrf']);
    $r->get('/webhook/debug-datamart', [WebhookController::class, 'debugDatamart'], ['nocsrf']);
    $r->post('/webhook', [WebhookController::class, 'elsbee'], ['nocsrf']);
    $r->post('/webhook/datamart', [WebhookController::class, 'datamart'], ['nocsrf']);
    $r->post('/webhook/browndatahub', [WebhookController::class, 'browndatahub'], ['nocsrf']);
    $r->post('/webhook/rezolv', [WebhookController::class, 'rezolv'], ['nocsrf']);
    $r->post('/webhook/wigal-sms', [WebhookController::class, 'wigalSms'], ['nocsrf']);
};
