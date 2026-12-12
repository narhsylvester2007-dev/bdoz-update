<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;

final class BrandingController
{
    private const COLORS = ['brand_primary', 'brand_accent', 'brand_bg', 'brand_surface', 'brand_text'];

    public function index(Request $req): Response
    {
        if ($req->method !== 'POST') {
            return view('admin/branding', ['pageTitle' => 'Branding & Theme', 'active' => 'branding'], 'layouts/dashboard');
        }
        if ($req->str('action') === 'reset') {
            DB::transaction(function () use ($req): void {
                foreach (Settings::DEFAULTS as $key => $value) {
                    Settings::set($key, $value);
                }
                $this->audit($req, 'branding_reset');
            });
            return redirect('/admin/branding', 'completed', 'Branding reset to defaults.');
        }
        $values = [];
        foreach (Settings::DEFAULTS as $key => $default) {
            $value = $req->str($key);
            if (mb_strlen($value) > 200 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                return redirect('/admin/branding', 'error', 'Values must be at most 200 characters and contain no control characters.');
            }
            if (in_array($key, self::COLORS, true) && !preg_match('/^#[0-9a-fA-F]{6}$/D', $value)) {
                return redirect('/admin/branding', 'error', 'Colours must be in #RRGGBB format.');
            }
            $values[$key] = $value;
        }
        if ($values['brand_name'] === '' || $values['brand_short'] === '') {
            return redirect('/admin/branding', 'error', 'Brand name and short name are required.');
        }
        $url = $values['brand_logo_url'];
        if ($url !== '' && !preg_match('~^/(?!/)[^\s\\\\]*$~D', $url) && !(filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))) {
            return redirect('/admin/branding', 'error', 'Logo URL must be a local path or an HTTP(S) URL.');
        }
        if ($values['support_email'] !== '' && !filter_var($values['support_email'], FILTER_VALIDATE_EMAIL)) {
            return redirect('/admin/branding', 'error', 'Please enter a valid support email.');
        }
        $uploaded = null;
        try {
            $uploaded = $this->upload($req->files['brand_logo'] ?? null);
            if ($uploaded !== null) {
                $values['brand_logo_url'] = '/uploads/' . $uploaded;
            }
            DB::transaction(function () use ($values, $req): void {
                foreach ($values as $key => $value) {
                    Settings::set($key, $value);
                }
                $this->audit($req, 'branding_updated');
            });
        } catch (\InvalidArgumentException $e) {
            return redirect('/admin/branding', 'error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($uploaded !== null) { @unlink(BASE_PATH . '/public/uploads/' . $uploaded); }
            throw $e;
        }
        return redirect('/admin/branding', 'completed', 'Branding and theme saved.');
    }

    private function audit(Request $req, string $action): void
    {
        DB::insert('audit_logs', ['admin_id' => Auth::id(), 'action' => $action, 'target' => 'site_config', 'detail' => 'Branding & Theme', 'ip_address' => $req->ip(), 'created_at' => DB::now()]);
    }

    private function upload(?array $file): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) <= 0 || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('Logo must be an image no larger than 2 MB.');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $valid = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
        if (!isset($valid[$ext]) || $mime !== $valid[$ext]) {
            throw new \InvalidArgumentException('Logo must be a JPG, PNG, WebP or SVG image.');
        }
        if ($ext === 'svg') {
            $this->validateSvg((string) file_get_contents($file['tmp_name']));
        } elseif (@getimagesize($file['tmp_name']) === false) {
            throw new \InvalidArgumentException('Invalid image file.');
        }
        $dir = BASE_PATH . '/public/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Unable to create upload directory.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new \RuntimeException('Unable to save logo.');
        }
        return $name;
    }

    private function validateSvg(string $data): void
    {
        if (!class_exists(\DOMDocument::class) || stripos($data, '<!DOCTYPE') !== false || stripos($data, '<!ENTITY') !== false || preg_match('/<\?(?!xml(?:\s|\?>))/i', $data)) {
            throw new \InvalidArgumentException('Invalid or unsafe SVG logo.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            if (!$doc->loadXML($data, LIBXML_NONET) || !$doc->documentElement || $doc->documentElement->localName !== 'svg') {
                throw new \InvalidArgumentException('Invalid or unsafe SVG logo.');
            }
            $allowed = ['svg','g','path','rect','circle','ellipse','line','polyline','polygon','defs','linearGradient','radialGradient','stop','clipPath','mask','title','desc'];
            foreach ($doc->getElementsByTagName('*') as $node) {
                if ($node->namespaceURI !== 'http://www.w3.org/2000/svg' || !in_array($node->localName, $allowed, true)) {
                    throw new \InvalidArgumentException('Invalid or unsafe SVG logo.');
                }
                foreach ($node->attributes as $attr) {
                    $name = strtolower($attr->localName);
                    $value = strtolower($attr->value);
                    if (str_starts_with($name, 'on') || in_array($name, ['style','href','src'], true) || preg_match('/url\s*\(|javascript:|data:|[\x00-\x08\x0b\x0c\x0e-\x1f]/i', $value)) {
                        throw new \InvalidArgumentException('Invalid or unsafe SVG logo.');
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
