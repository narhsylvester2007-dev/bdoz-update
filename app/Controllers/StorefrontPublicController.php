<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{App, DB, Env, Request, Response};
use App\Services\Storefront;

final class StorefrontPublicController
{
    public function dispatchHost(Request $req, array $shop): Response
    {
        $path = trim($req->path, '/');
        if ($path === 'storefront-assets/logo') {
            return $this->image($shop['logo_data'], $shop['logo_mime'], ['image/png','image/jpeg','image/webp']);
        }
        if (preg_match('#^storefront-assets/flyers/(\d+)$#', $path, $match)) {
            $flyer = DB::one('SELECT image_data, image_mime FROM storefront_advertisements WHERE id = ? AND storefront_id = ?', [(int) $match[1], $shop['id']]);
            return $flyer ? $this->image($flyer['image_data'], $flyer['image_mime'], ['image/png','image/jpeg','image/webp']) : new Response('', 404);
        }
        if ($path === '') return $this->home($shop);
        if ($shop['status'] === 'suspended' && !str_contains($path, '/')) return $this->home($shop, false);
        if (!str_contains($path, '/')) {
            $agent = DB::one("SELECT path_slug FROM storefront_agents WHERE storefront_id = ? AND path_slug = ? AND status = 'active'", [$shop['id'], $path]);
            if ($agent) return Response::redirect('/buy/' . rawurlencode($agent['path_slug']), 301);
        }
        return App::notFound($req);
    }

    private function home(array $shop, bool $showAds = true): Response
    {
        $base = strtolower(trim((string) Env::get('STOREFRONT_BASE_DOMAIN', 'bestdataofferzone.shop'), '.'));
        $host = $shop['custom_domain'] && $shop['custom_domain_status'] === 'verified' ? $shop['custom_domain'] : $shop['subdomain'] . '.' . $base;
        $ads = $showAds ? DB::all('SELECT id, note, social_url FROM storefront_advertisements WHERE storefront_id = ? ORDER BY created_at DESC, id DESC', [$shop['id']]) : [];
        return view('storefront/home', ['storefront'=>$shop, 'owner_purchase_url'=>'https://' . $host . '/buy/owner', 'is_owner'=>Storefront::owner($shop) !== null, 'advertisements'=>$ads], null);
    }

    private function image(?string $data, ?string $mime, array $allowed): Response
    {
        if (!$data || !in_array($mime, $allowed, true)) return new Response('', 404);
        $bytes = base64_decode($data, true);
        if ($bytes === false) return new Response('', 404);
        return new Response($bytes, 200, ['Content-Type'=>$mime, 'X-Content-Type-Options'=>'nosniff', 'Cache-Control'=>'no-store']);
    }
}