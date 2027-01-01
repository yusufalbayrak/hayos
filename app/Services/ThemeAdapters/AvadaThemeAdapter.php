<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class AvadaThemeAdapter extends ThemeAdapter
{
    public function family(): string { return 'avada'; }
    public function pageOpen(): string { return '<div id="wrapper" class="fusion-wrapper">'; }
    public function pageClose(): string { return '</div>'; }
    public function footerSlot(string $slot): string { return '<div class="fusion-footer">' . $slot . '</div>'; }

    public function wrapperHtml(string $kind, string $slot, string $mainClass, array $defaults): string
    {
        $mc = $mainClass !== '' ? $mainClass : (string)($defaults[$kind] ?? '');
        if ($mc === '') $mc = 'clearfix width-100';
        if (!preg_match('/\bwidth-100\b/', $mc)) $mc = trim($mc . ' width-100');
        return '<main id="main" class="' . htmlspecialchars($mc, ENT_QUOTES, 'UTF-8') . '">' . $slot . '</main>';
    }
}
