<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class GenericThemeAdapter extends ThemeAdapter
{
    public function family(): string { return 'generic'; }
}
