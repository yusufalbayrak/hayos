<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class ThemeAdapterRegistry
{
    public static function detect(string $html): ThemeAdapter
    {
        if (preg_match('/wp-theme-astra|astra-\d|ast-header-break-point/i', $html)) return new AstraThemeAdapter();
        if (str_contains($html, 'woodmart')) return new WoodMartThemeAdapter();
        if (str_contains($html, 'wp-theme-Avada') || str_contains($html, 'theme-Avada') || str_contains($html, 'fusion-builder')) return new AvadaThemeAdapter();
        if (str_contains($html, 'wp-theme-dt-the7') || str_contains($html, 'theme-dt-the7') || str_contains($html, 'themes/dt-the7')) return new The7ThemeAdapter();
        return new GenericThemeAdapter();
    }
}
