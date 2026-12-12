<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Settings;
final class Seasonal
{
    public const THEMES = ['off', 'christmas', 'new_month', 'new_year'];
    public const STOREFRONT_DESIGNS = ['glow', 'framed', 'centered'];
    private static function date(string $value): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)
            && (int) $m[1] > 0 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
    private static function defaultTheme(string $today): string
    {
        if (!self::date($today)) return 'off';
        $month=(int) substr($today,5,2); $day=(int) substr($today,8,2);
        if ($month===12 && $day<=25) return 'christmas';
        if (($month===12 && $day>=26) || ($month===1 && $day<=3)) return 'new_year';
        return 'off';
    }
    public static function validateSettings(array $form): array
    {
        $theme = (string) ($form['theme'] ?? '');
        $greeting = trim((string) ($form['greeting'] ?? ''));
        $start = trim((string) ($form['start_date'] ?? ''));
        $end = trim((string) ($form['end_date'] ?? ''));
        if (!in_array($theme, self::THEMES, true)) throw new \InvalidArgumentException('Invalid seasonal theme.');
        if (mb_strlen($greeting, 'UTF-8') > 160) throw new \InvalidArgumentException('The greeting must be 160 characters or fewer.');
        if (($start !== '') !== ($end !== '')) throw new \InvalidArgumentException('Enter both a start date and an end date, or leave both blank.');
        if ($start !== '') {
            if (!self::date($start) || !self::date($end)) throw new \InvalidArgumentException('Enter valid dates in YYYY-MM-DD format.');
            if ($start > $end) throw new \InvalidArgumentException('The start date must not be after the end date.');
        }
        return ['theme'=>$theme, 'greeting'=>$greeting, 'start_date'=>$start, 'end_date'=>$end];
    }
    public static function saveSettings(string $key, array $settings): void
    {
        Settings::set($key,$settings['theme']); Settings::set($key.'_greeting',$settings['greeting']);
        Settings::set($key.'_start',$settings['start_date']); Settings::set($key.'_end',$settings['end_date']);
    }
    public static function loadSettings(string $key, ?string $today = null): array
    {
        $today=$today ?? gmdate('Y-m-d');
        $settings=['theme'=>Settings::get($key,self::defaultTheme($today)),'greeting'=>Settings::get($key.'_greeting'),'start_date'=>Settings::get($key.'_start'),'end_date'=>Settings::get($key.'_end')];
        try { self::validateSettings($settings); } catch (\InvalidArgumentException $e) { error_log('Invalid seasonal settings for '.$key.': '.$e->getMessage()); $settings['active_theme']='off'; return $settings; }
        $active=$settings['theme'];
        if ($settings['start_date'] !== '' && ($today < $settings['start_date'] || $today > $settings['end_date'])) $active='off';
        $settings['active_theme']=$active; return $settings;
    }
    public static function loadStorefrontStyle(array $shop): array
    {
        $key='storefront_seasonal_theme_'.$shop['id']; $out=[];
        foreach (['color'=>['primary_color','#2563eb'],'accent'=>['accent_color','#0f172a']] as $field=>[$source,$fallback]) {
            $default=(string) ($shop[$source] ?? ''); if (!preg_match('/^#[0-9a-fA-F]{6}$/D',$default)) $default=$fallback;
            $value=Settings::get($key.'_'.$field,$default); if (!preg_match('/^#[0-9a-fA-F]{6}$/D',$value)) $value=$default;
            $out[$field]=strtolower($value);
        }
        $design=Settings::get($key.'_design','glow'); $out['design']=in_array($design,self::STOREFRONT_DESIGNS,true)?$design:'glow';
        return $out;
    }
    public static function validateStorefrontStyle(array $form, array $current): array
    {
        $style=['color'=>strtolower(trim((string)($form['seasonal_color'] ?? $current['color']))),'accent'=>strtolower(trim((string)($form['seasonal_accent'] ?? $current['accent']))),'design'=>(string)($form['seasonal_design'] ?? $current['design'])];
        if (!preg_match('/^#[0-9a-f]{6}$/D',$style['color']) || !preg_match('/^#[0-9a-f]{6}$/D',$style['accent'])) throw new \InvalidArgumentException('Choose valid seasonal colors.');
        if (!in_array($style['design'],self::STOREFRONT_DESIGNS,true)) throw new \InvalidArgumentException('Choose a valid seasonal design.');
        return $style;
    }
    public static function saveStorefrontStyle(int $shopId, array $style): void
    {
        $key='storefront_seasonal_theme_'.$shopId; foreach (['color','accent','design'] as $field) Settings::set($key.'_'.$field,$style[$field]);
    }
    public static function context(?array $shop = null): array
    {
        $settings=self::loadSettings($shop ? 'storefront_seasonal_theme_'.$shop['id'] : 'dashboard_seasonal_theme');
        return ['seasonal_settings'=>$settings,'seasonal_theme'=>$settings['active_theme'],'seasonal_storefront_style'=>$shop ? self::loadStorefrontStyle($shop) : null,'seasonal_brand'=>$shop['name'] ?? setting('brand_short')];
    }
}