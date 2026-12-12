<?php
declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\ApiOrderController;
use App\Core\{DB, Middleware, Request, Response, Router};

return static function (Router $router): void {
    Middleware::register('api-key', static function (Request $request, callable $next): Response {
        $key = $request->header('X-API-KEY') ?: $request->str('api_key');
        $user = $key !== '' && $key !== null
            ? DB::one('SELECT id FROM users WHERE api_key = ? AND is_active = 1', [$key])
            : null;
        if (!$user) return Response::json(['status' => 0, 'message' => 'Invalid API key'], 401);
        $request->params['_api_user_id'] = (string) $user['id'];
        return $next($request);
    });

    $router->group('/api/v1', ['api-key'], static function (Router $router): void {
        $router->get('/', [ApiController::class, 'index']);
        $router->get('/balance', [ApiController::class, 'balance']);
        $router->get('/balance/{msisdn}', [ApiController::class, 'balance']);
        $router->get('/user', [ApiController::class, 'userInfo']);
        $router->get('/networks', [ApiController::class, 'networks']);
        $router->get('/bundles', [ApiController::class, 'bundles']);
        $router->get('/transactions', [ApiController::class, 'transactions']);
        $router->get('/checker/prices', [ApiController::class, 'checkerPrices']);
        $router->get('/smm/services', [ApiController::class, 'smmServices']);
        $router->post('/checker/buy', [ApiController::class, 'checkerBuy'], ['nocsrf']);
        $router->get('/checker/status', [ApiController::class, 'checkerStatus']);
        $router->post('/smm/buy', [ApiController::class, 'smmBuy'], ['nocsrf']);
        $router->get('/smm/status', [ApiController::class, 'smmStatus']);
        $router->post('/withdrawals', [ApiController::class, 'withdrawalsCreate'], ['nocsrf']);
        $router->get('/withdrawals', [ApiController::class, 'withdrawalsList']);
        $router->get('/withdrawals/meta/limits', [ApiController::class, 'withdrawalLimits']);
        $router->get('/withdrawals/{reference}', [ApiController::class, 'withdrawalStatus']);
        $router->post('/buy', [ApiOrderController::class, 'buy'], ['nocsrf']);
        $router->post('/order', [ApiOrderController::class, 'order'], ['nocsrf']);
        $router->get('/order-status', [ApiOrderController::class, 'status']);
        $router->get('/order/{id}', [ApiOrderController::class, 'orderStatus']);
    });
};
