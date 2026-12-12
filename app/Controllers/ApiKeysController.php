<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, DB, Request, Response};

final class ApiKeysController
{
    public function docs(Request $req): Response
    {
        $user = DB::one('SELECT * FROM users WHERE id = ?', [Auth::id()]);
        $response = view('dashboard/api_docs', [
            'user' => $user,
            'pageTitle' => 'API Documentation',
            'active' => 'api_keys.api_docs',
        ], 'layouts/dashboard');
        $response->headers['Cache-Control'] = 'no-store';
        return $response;
    }

    public function regenerateKey(Request $req): Response
    {
        do {
            $key = bin2hex(random_bytes(32));
        } while (DB::val('SELECT 1 FROM users WHERE api_key = ?', [$key]));
        DB::update('users', ['api_key' => $key], 'id = ?', [Auth::id()]);
        if ($req->header('X-Requested-With') === 'XMLHttpRequest') {
            $response = Response::json(['status' => 1, 'api_key' => $key]);
            $response->headers['Cache-Control'] = 'no-store';
            return $response;
        }
        return redirect('/api-docs', 'success', 'API key regenerated successfully.');
    }

    public function saveWebhook(Request $req): Response
    {
        $url = $req->str('webhook_url');
        if ($url !== '' && !str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
            return redirect('/api-docs#webhooks', 'error', 'Webhook URL must start with http:// or https://');
        }
        $events = [];
        foreach (['order.created', 'order.processing', 'order.completed', 'order.failed', 'order.refunded'] as $event) {
            if (!empty($req->post[str_replace('.', '_', $event)])) {
                $events[] = $event;
            }
        }
        $user = DB::one('SELECT webhook_secret FROM users WHERE id = ?', [Auth::id()]);
        $changes = [
            'webhook_url' => $url !== '' ? $url : null,
            'webhook_events' => $events ? implode(',', $events) : 'order.completed',
        ];
        if ($url !== '' && empty($user['webhook_secret'])) {
            $changes['webhook_secret'] = bin2hex(random_bytes(32));
        }
        DB::update('users', $changes, 'id = ?', [Auth::id()]);
        return redirect('/api-docs#webhooks', 'success', $url !== '' ? 'Webhook saved.' : 'Webhook URL removed.');
    }

    public function regenerateWebhookSecret(Request $req): Response
    {
        DB::update('users', ['webhook_secret' => bin2hex(random_bytes(32))], 'id = ?', [Auth::id()]);
        return redirect('/api-docs#webhooks', 'success', 'Webhook secret regenerated.');
    }
}
