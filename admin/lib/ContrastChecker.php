<?php
/**
 * ContrastChecker - tema renk token'lari ve WCAG kontrast denetimi (Katman 5).
 *
 * Tema CSS'inden :root/html/body ozel ozelliklerini (--bg, --ink, --muted,
 * --brand, --surface, --line ve esdegerleri) toplar; var() zincirlerini
 * cozer; metin/arka plan (>= 4.5), soluk metin (>= 4.5), marka/arka plan
 * (>= 3) ve marka uzeri metin (>= 4.5) kontrast oranlarini hesaplar.
 * Eksik token rolleri de raporlanir. Hepsi UYARI'dir (yayini engellemez);
 * ThemeValidator bunlari paket dogrulama uyarilarina ekler.
 */
declare(strict_types=1);

final class ContrastChecker
{
    public const TEXT_MIN = 4.5;
    public const UI_MIN = 3.0;

    /** Rol => kabul edilen token adlari (ilk bulunan kullanilir). */
    public const ROLES = [
        'background' => ['--bg', '--background', '--color-bg', '--paper', '--base', '--page-bg'],
        'surface' => ['--surface', '--card', '--bg2', '--panel', '--color-surface', '--card-bg'],
        'text' => ['--ink', '--text', '--fg', '--foreground', '--color-text', '--color-ink', '--nvi'],
        'muted' => ['--muted', '--mut', '--muted-foreground', '--color-muted', '--text-muted', '--nvm'],
        'brand' => ['--brand', '--accent', '--primary', '--color-brand', '--acc', '--accb'],
        'brand_ink' => ['--brand-ink', '--on-brand', '--brand-text', '--color-on-brand', '--button-text'],
        'line' => ['--line', '--border', '--color-border', '--divider', '--nvb'],
    ];

    /** Renk metnini [r,g,b,a] olarak cozer; cozulemezse null. */
    public static function parse(string $color): ?array
    {
        $c = strtolower(trim($color));
        if ($c === '') return null;
        $named = [
            'white' => '#ffffff', 'black' => '#000000', 'red' => '#ff0000', 'green' => '#008000',
            'blue' => '#0000ff', 'gray' => '#808080', 'grey' => '#808080', 'transparent' => 'rgba(0,0,0,0)',
        ];
        if (isset($named[$c])) $c = $named[$c];

        if (preg_match('/^#([0-9a-f]+)$/', $c, $m)) {
            $h = $m[1];
            $len = strlen($h);
            if ($len === 3 || $len === 4) {
                return [
                    'r' => (int)hexdec($h[0] . $h[0]),
                    'g' => (int)hexdec($h[1] . $h[1]),
                    'b' => (int)hexdec($h[2] . $h[2]),
                    'a' => $len === 4 ? hexdec($h[3] . $h[3]) / 255 : 1.0,
                ];
            }
            if ($len === 6 || $len === 8) {
                return [
                    'r' => (int)hexdec(substr($h, 0, 2)),
                    'g' => (int)hexdec(substr($h, 2, 2)),
                    'b' => (int)hexdec(substr($h, 4, 2)),
                    'a' => $len === 8 ? hexdec(substr($h, 6, 2)) / 255 : 1.0,
                ];
            }
            return null;
        }
        if (preg_match('/^rgba?\(([^)]+)\)$/', $c, $m)) {
            $parts = preg_split('/[\s,\/]+/', trim($m[1])) ?: [];
            if (count($parts) < 3) return null;
            $ch = static function (string $p): ?int {
                if (str_ends_with($p, '%')) {
                    $n = rtrim($p, '%');
                    if (!is_numeric($n)) return null;
                    return (int)round(max(0, min(100, (float)$n)) * 2.55);
                }
                if (!is_numeric($p)) return null;
                return (int)max(0, min(255, round((float)$p)));
            };
            $r = $ch($parts[0]);
            $g = $ch($parts[1]);
            $b = $ch($parts[2]);
            if ($r === null || $g === null || $b === null) return null;
            $a = 1.0;
            if (isset($parts[3]) && $parts[3] !== '') {
                $ap = $parts[3];
                $a = str_ends_with($ap, '%') ? (float)rtrim($ap, '%') / 100 : (float)$ap;
                $a = max(0.0, min(1.0, $a));
            }
            return ['r' => $r, 'g' => $g, 'b' => $b, 'a' => $a];
        }
        if (preg_match('/^hsla?\(([^)]+)\)$/', $c, $m)) {
            $parts = preg_split('/[\s,\/]+/', trim($m[1])) ?: [];
            if (count($parts) < 3) return null;
            $h = fmod((float)rtrim($parts[0], 'deg'), 360.0);
            if ($h < 0) $h += 360;
            if (!is_numeric(rtrim($parts[1], '%')) || !is_numeric(rtrim($parts[2], '%'))) return null;
            $sat = max(0, min(100, (float)rtrim($parts[1], '%'))) / 100;
            $l = max(0, min(100, (float)rtrim($parts[2], '%'))) / 100;
            $a = 1.0;
            if (isset($parts[3]) && $parts[3] !== '') {
                $a = str_ends_with($parts[3], '%') ? (float)rtrim($parts[3], '%') / 100 : (float)$parts[3];
                $a = max(0.0, min(1.0, $a));
            }
            $ch = (1 - abs(2 * $l - 1)) * $sat;
            $x = $ch * (1 - abs(fmod($h / 60, 2) - 1));
            $mm = $l - $ch / 2;
            $rgb = match (true) {
                $h < 60 => [$ch, $x, 0.0],
                $h < 120 => [$x, $ch, 0.0],
                $h < 180 => [0.0, $ch, $x],
                $h < 240 => [0.0, $x, $ch],
                $h < 300 => [$x, 0.0, $ch],
                default => [$ch, 0.0, $x],
            };
            return [
                'r' => (int)round(($rgb[0] + $mm) * 255),
                'g' => (int)round(($rgb[1] + $mm) * 255),
                'b' => (int)round(($rgb[2] + $mm) * 255),
                'a' => $a,
            ];
        }
        return null;
    }

    /** #rrggbb (ya da alfa varsa rgba(...)) bicimine cevirir. */
    public static function hex(array $c): string
    {
        $a = $c['a'] ?? 1.0;
        if ($a < 0.999) return 'rgba(' . $c['r'] . ',' . $c['g'] . ',' . $c['b'] . ',' . round($a, 2) . ')';
        return sprintf('#%02x%02x%02x', $c['r'], $c['g'], $c['b']);
    }

    /** Yari saydam rengi arka plan uzerine birlestirir (alpha compositing). */
    public static function blend(array $fg, array $bg): array
    {
        $a = (float)($fg['a'] ?? 1.0);
        if ($a >= 1.0) return ['r' => (int)$fg['r'], 'g' => (int)$fg['g'], 'b' => (int)$fg['b'], 'a' => 1.0];
        if ((float)($bg['a'] ?? 1.0) < 1.0) $bg = self::blend($bg, ['r' => 255, 'g' => 255, 'b' => 255, 'a' => 1.0]);
        return [
            'r' => (int)round($fg['r'] * $a + $bg['r'] * (1 - $a)),
            'g' => (int)round($fg['g'] * $a + $bg['g'] * (1 - $a)),
            'b' => (int)round($fg['b'] * $a + $bg['b'] * (1 - $a)),
            'a' => 1.0,
        ];
    }

    /** WCAG 2 goreli parlaklik. */
    public static function luminance(array $c): float
    {
        $lin = static function (int $v): float {
            $s = $v / 255;
            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $lin($c['r']) + 0.7152 * $lin($c['g']) + 0.0722 * $lin($c['b']);
    }

    /** WCAG kontrast orani (1.0 - 21.0). fg yari saydamsa bg uzerine bindirilir. */
    public static function ratio(array $fg, array $bg): float
    {
        $fg2 = self::blend($fg, $bg);
        $bg2 = self::blend($bg, ['r' => 255, 'g' => 255, 'b' => 255, 'a' => 1.0]);
        $l1 = self::luminance($fg2);
        $l2 = self::luminance($bg2);
        $hi = max($l1, $l2);
        $lo = min($l1, $l2);
        return round(($hi + 0.05) / ($lo + 0.05), 2);
    }

    /** var(--x) / var(--x, fallback) zincirlerini cozer. */
    public static function resolveVars(string $value, array $tokens, int $depth = 0): string
    {
        $value = trim($value);
        if ($depth > 6 || !str_contains($value, 'var(')) return $value;
        $out = (string)preg_replace_callback(
            '/var\(\s*(--[A-Za-z0-9_-]+)\s*(?:,\s*([^()]+))?\)/',
            static function (array $m) use ($tokens, $depth): string {
                $name = $m[1];
                if (isset($tokens[$name])) return self::resolveVars($tokens[$name], $tokens, $depth + 1);
                return isset($m[2]) ? self::resolveVars($m[2], $tokens, $depth + 1) : '';
            },
            $value
        );
        return trim($out);
    }

    /**
     * :root/html/body bloklarindan ozel ozellikleri toplar (sonraki tanim
     * oncekinin uzerine yazar; CSS sirasi). Blok yoksa tum dosya taranir.
     * @return array<string,string>
     */
    public static function collectTokens(string $css): array
    {
        $tokens = [];
        $blocks = [];
        if (preg_match_all('/(?:^|[}\s,])(?:html|body|:root)\s*(?:,[^{]*)?\{([^}]*)\}/i', $css, $m)) {
            $blocks = $m[1];
        }
        foreach ($blocks as $b) {
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;}]+)/', $b, $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) $tokens[$p[1]] = trim($p[2]);
            }
        }
        if ($tokens === []) {
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;}]+)/', $css, $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) {
                    if (!isset($tokens[$p[1]])) $tokens[$p[1]] = trim($p[2]);
                }
            }
        }
        return $tokens;
    }

    /** @return array{0:string,1:array}|null [token adi, renk] */
    public static function roleColor(array $tokens, array $aliases): ?array
    {
        foreach ($aliases as $alias) {
            if (!array_key_exists($alias, $tokens)) continue;
            $c = self::parse(self::resolveVars($tokens[$alias], $tokens));
            if ($c !== null) return [$alias, $c];
        }
        return null;
    }

    /**
     * Tema CSS'ini denetler.
     * @return array{tokens:array<string,string>,ratios:array<string,float>,warnings:list<array{code:string,message:string}>}
     */
    public static function analyze(string $css): array
    {
        $tokens = self::collectTokens($css);
        $warnings = [];
        $add = static function (string $code, string $message) use (&$warnings): void {
            $warnings[] = ['code' => $code, 'message' => $message];
        };
        $roles = [];
        foreach (self::ROLES as $role => $aliases) {
            $roles[$role] = self::roleColor($tokens, $aliases);
        }
        // Rol varligi (kontrast denetlenebilmesi icin gerekli).
        foreach (['background', 'surface', 'text', 'muted', 'brand', 'line'] as $role) {
            if ($roles[$role] === null) {
                $aliases = implode(', ', self::ROLES[$role]);
                $add('MISSING_TOKEN', "Root token not found: {$role} ({$aliases}); contrast for this role could not be checked.");
            }
        }
        $fmt = static fn(?array $r): string => $r === null ? '-' : $r[0] . ' ' . self::hex($r[1]);
        $ratios = [];

        if ($roles['background'] !== null && $roles['text'] !== null) {
            $ratio = self::ratio($roles['text'][1], $roles['background'][1]);
            $ratios['text_on_bg'] = $ratio;
            if ($ratio < self::TEXT_MIN) {
                $add('CONTRAST_TEXT', "Text/background contrast is low: {$fmt($roles['text'])} / {$fmt($roles['background'])} = {$ratio}:1 (target ≥ 4.5:1).");
            }
            if ($roles['surface'] !== null && $roles['surface'][0] !== $roles['background'][0]) {
                $sr = self::ratio($roles['text'][1], $roles['surface'][1]);
                $ratios['text_on_surface'] = $sr;
                if ($sr < self::TEXT_MIN) {
                    $add('CONTRAST_TEXT', "Text/surface contrast is low: {$fmt($roles['text'])} / {$fmt($roles['surface'])} = {$sr}:1 (target ≥ 4.5:1).");
                }
            }
        }
        if ($roles['background'] !== null && $roles['muted'] !== null) {
            $ratio = self::ratio($roles['muted'][1], $roles['background'][1]);
            $ratios['muted_on_bg'] = $ratio;
            if ($ratio < self::TEXT_MIN) {
                $add('CONTRAST_MUTED', "Muted text contrast is low: {$fmt($roles['muted'])} / {$fmt($roles['background'])} = {$ratio}:1 (target ≥ 4.5:1).");
            }
        }
        if ($roles['background'] !== null && $roles['brand'] !== null) {
            $ratio = self::ratio($roles['brand'][1], $roles['background'][1]);
            $ratios['brand_on_bg'] = $ratio;
            if ($ratio < self::UI_MIN) {
                $add('CONTRAST_BRAND', "Brand colour is weak on the background: {$fmt($roles['brand'])} / {$fmt($roles['background'])} = {$ratio}:1 (target ≥ 3:1).");
            }
            if ($roles['brand_ink'] !== null) {
                $onRatio = self::ratio($roles['brand_ink'][1], $roles['brand'][1]);
                $onDesc = $fmt($roles['brand_ink']);
            } else {
                $white = ['r' => 255, 'g' => 255, 'b' => 255, 'a' => 1.0];
                $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1.0];
                $rw = self::ratio($white, $roles['brand'][1]);
                $rk = self::ratio($black, $roles['brand'][1]);
                $onRatio = max($rw, $rk);
                $onDesc = $rw >= $rk ? '#ffffff' : '#000000';
            }
            $ratios['on_brand'] = $onRatio;
            if ($onRatio < self::TEXT_MIN) {
                $add('CONTRAST_ON_BRAND', "Text contrast on the brand colour is low: {$onDesc} / {$fmt($roles['brand'])} = {$onRatio}:1 (target ≥ 4.5:1).");
            }
        }
        return ['tokens' => $tokens, 'ratios' => $ratios, 'warnings' => $warnings];
    }
}
