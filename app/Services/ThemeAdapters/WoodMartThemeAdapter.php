<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class WoodMartThemeAdapter extends ThemeAdapter
{
    public function family(): string { return 'woodmart'; }
    public function pageOpen(): string { return '<div class="wd-page-wrapper website-wrapper">'; }
    public function pageClose(): string { return '</div>'; }

    public function wrapperHtml(string $kind, string $slot, string $mainClass, array $defaults): string
    {
        $mc = $mainClass !== '' ? $mainClass : (string)($defaults[$kind] ?? '');
        if ($mc === '') $mc = 'wd-content-layout content-layout-wrapper container';
        return '<div class="wd-page-content main-page-wrapper"><main id="main-content" class="' . htmlspecialchars($mc, ENT_QUOTES, 'UTF-8') . '" role="main">' . $slot . '</main></div>';
    }
}
