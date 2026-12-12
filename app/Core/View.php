<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Plain PHP templates in /views. View::render('dashboard/index', $data) renders
 * views/dashboard/index.php inside layouts/base.php unless a layout is given
 * (pass null for none). Layouts echo $content. Use e() to escape.
 */
final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'layouts/base'): string
    {
        try {
            $shop = isset($data['storefront']) && is_array($data['storefront']) ? $data['storefront'] : null;
            $data += \App\Services\Seasonal::context($shop);
            if (Auth::isAdmin()) {
                if (!Session::get('seasonal_theme_token')) Session::set('seasonal_theme_token', bin2hex(random_bytes(32)));
                $data += ['seasonal_theme_token' => Session::get('seasonal_theme_token')];
            }
        } catch (\Throwable $e) {
            error_log('Seasonal context unavailable: ' . $e->getMessage());
            $data += ['seasonal_theme'=>'off','seasonal_settings'=>['theme'=>'off','greeting'=>'','start_date'=>'','end_date'=>'','active_theme'=>'off'],'seasonal_storefront_style'=>null,'seasonal_brand'=>setting('brand_short')];
        }
        $content = self::partial($view, $data);
        if ($layout === null) {
            return $content;
        }
        return self::partial($layout, $data + ['content' => $content]);
    }

    public static function partial(string $view, array $data = []): string
    {
        $file = BASE_PATH . '/views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
