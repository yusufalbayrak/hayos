<?php
// HayOS sablon motoru: guvenilir, bakimli, logicless Mustache alt kumesi.
// Kendi regex motoru YOK: tum render MiniCms\Theme\MustacheLite uzerinden.
// Kurallar:
// - {{ var }} varsayilan HTML escape.
// - {{{ var }}} yalnizca beyaz listedeki sanitize edilmis alanlarda (post.body_html, post.faq_html).
// - Sablon PHP/keyfi fonksiyon calistiramaz; include yolu tema koku disina cikamaz.
// - Dongu/kosul/degisken/ceviri/asset URL testleri tests/run.php icindedir.
declare(strict_types=1);

namespace MiniCms\Theme;

// Menü cache yolu tek kaynaktan (MINICMS_STORAGE'a saygılı).
require_once __DIR__ . '/../Support/LogDir.php';

final class MustacheLite
{
    /** @var list<string> */
    private array $allowedRaw;

    /** @var array<string,string> ad => partial icerigi (render suresince) */
    private array $partials = [];

    /** @param list<string> $allowedRaw */
    public function __construct(array $allowedRaw = ['post.body_html', 'post.faq_html'])
    {
        $this->allowedRaw = $allowedRaw;
    }

    /**
     * @param array<string,string> $partials ad => icerik (ad: 'header' ya da
     *        'partials/header.html'; normalizePartialName ile esitlenir)
     */
    public function render(string $template, array $data, array $partials = []): string
    {
        $this->partials = $partials;
        // {{> ad }} partial'larini once ac (ic ice partial + dongu korumasi).
        $template = $this->expandPartials($template, 0);
        // Özel tag'ler: menü ve breadcrumb
        $template = $this->specialTags($template, $data);
        return $this->section($template, $data);
    }

    /** Partial adini kanonik bicime getirir: 'partials/x.html' -> 'x'. */
    public static function normalizePartialName(string $name): string
    {
        $n = str_replace('\\', '/', trim($name));
        $n = ltrim($n, '/');
        if (str_starts_with($n, 'partials/')) $n = substr($n, strlen('partials/'));
        if (str_ends_with(strtolower($n), '.html')) $n = substr($n, 0, -5);
        return $n;
    }

    /**
     * {{> ad }} etiketlerini partial icerigiyle degistirir. Bagimsiz satirdaki
     * etiketin girintisi partial'in her satirina uygulanir (Mustache spec).
     * Derinlik siniri dongu korumasidir; tanimsiz partial bos doner.
     */
    private function expandPartials(string $tpl, int $depth): string
    {
        if ($depth > 8 || !str_contains($tpl, '{{')) return $tpl;
        $tpl = (string)preg_replace_callback(
            '/^([ \t]*)\{\{\s*>\s*([A-Za-z0-9_][\w.\/-]*)\s*\}\}[ \t]*$/m',
            function (array $m) use ($depth): string {
                $content = $this->partialContent($m[2], $depth);
                if ($content === '') return '';
                $content = rtrim($content, "\r\n");
                $indent = $m[1];
                if ($indent === '') return $content;
                $lines = explode("\n", $content);
                $last = count($lines) - 1;
                foreach ($lines as $i => $line) {
                    if ($i === $last && $line === '') continue;
                    $lines[$i] = $indent . $line;
                }
                return implode("\n", $lines);
            },
            $tpl
        );
        return (string)preg_replace_callback(
            '/\{\{\s*>\s*([A-Za-z0-9_][\w.\/-]*)\s*\}\}/',
            fn (array $m): string => $this->partialContent($m[1], $depth),
            $tpl
        );
    }

    private function partialContent(string $name, int $depth): string
    {
        $norm = self::normalizePartialName($name);
        $raw = $this->partials[$norm] ?? $this->partials[$name] ?? null;
        if (!is_string($raw)) return '';
        return $this->expandPartials($raw, $depth + 1);
    }

    private function specialTags(string $tpl, array $data): string
    {
        // {{menu:primary}} tag'ı - dosya cache'li menü render
        $tpl = preg_replace_callback('/\{\{\s*menu:(\w+)\s*\}\}/', function ($m) {
            $location = $m[1];
            $cacheDir = hayos_storage_dir() . '/cache';
            $cacheFile = $cacheDir . '/menus.json';
            if (!is_file($cacheFile)) return '';
            $menus = json_decode(file_get_contents($cacheFile), true);
            if (!is_array($menus) || empty($menus[$location])) return '';
            return $this->renderMenu($menus[$location]);
        }, $tpl);

        // {{breadcrumb}} tag'ı - sayfa hiyerarşisinden otomatik
        $tpl = preg_replace_callback('/\{\{\s*breadcrumb\s*\}\}/', function () use ($data) {
            return $this->renderBreadcrumb($data['page'] ?? null);
        }, $tpl);

        return $tpl;
    }

    private function renderMenu(array $items, int $depth = 0): string
    {
        if ($depth > 2) return '';
        $html = '<ul class="menu menu-depth-' . $depth . '">';
        foreach ($items as $item) {
            $html .= '<li class="menu-item">';
            $html .= '<a href="' . htmlspecialchars($item['url'] ?? '/') . '"';
            if (($item['target'] ?? '_self') === '_blank') $html .= ' target="_blank" rel="noopener"';
            $html .= '>' . htmlspecialchars($item['label'] ?? '') . '</a>';
            if (!empty($item['children'])) {
                $html .= $this->renderMenu($item['children'], $depth + 1);
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    private function renderBreadcrumb(array|null $page): string
    {
        if (!$page) return '';
        $items = [];
        // Publisher ebeveyn zincirini (kok -> onceki) {{ page.breadcrumb }} ile
        // saglar; burada yalnizca duz yapi render edilir (veri tasimasi yok).
        foreach ((array)($page['breadcrumb'] ?? []) as $item) {
            $title = trim((string)($item['title'] ?? ''));
            if ($title === '') continue;
            $items[] = '<a href="' . htmlspecialchars((string)($item['url'] ?? '/')) . '">' . htmlspecialchars($title) . '</a>';
        }
        $currentTitle = trim((string)($page['title'] ?? ''));
        if ($currentTitle === '') return '';
        // Hiyerarsi yoksa tek oge (guncel sayfa) yazilir; eski davranis korunur.
        $items[] = '<a href="' . htmlspecialchars((string)($page['url'] ?? '/')) . '">' . htmlspecialchars($currentTitle) . '</a>';
        return '<nav class="breadcrumb">' . implode(' / ', $items) . '</nav>';
    }

    private function section(string $tpl, array $data): string
    {
        // En ic ice section'lari once coz (ters sira): while ile tekrar tara.
        $prev = null;
        while ($prev !== $tpl) {
            $prev = $tpl;
            $tpl = $this->onePass($tpl, $data);
        }
        // Raw (sadece beyaz liste) + escape'li degiskenler.
        $tpl = $this->rawVars($tpl, $data);
        $tpl = $this->escVars($tpl, $data);
        return $tpl;
    }

    private function onePass(string $tpl, array $data): string
    {
        // {{#key}}...{{/key}}, {{^key}}...{{/key}} ve dot-form {{#.}}...{{/.}}.
        // Recursive descent: ayni key ic ice de dogru eslesir (derinlik sayaci).
        $out = '';
        $pos = 0;
        $len = strlen($tpl);
        $openPat = '/\{\{\s*([#^])\s*(@[\w][\w.]*|[\w][\w.]*|#|\.)\s*\}\}/';
        while (preg_match($openPat, $tpl, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $type = $m[1][0];
            $key = $m[2][0];
            $openStart = $m[0][1];
            $openEnd = $openStart + strlen($m[0][0]);
            $tagPat = '/\{\{\s*([#^\/])\s*' . preg_quote($key, '/') . '(?=\s*\}\})\s*\}\}/';
            // Liste ogesi meta anahtarlari (@index/@first/@last) close eslesmesinde
            // duz metin sayilir; depth'i etkilemez (or. breadcrumb {{^@last}}).
            $depth = 1;
            $search = $openEnd;
            $closeStart = null;
            $closeEnd = null;
            while ($depth > 0 && preg_match($tagPat, $tpl, $t, PREG_OFFSET_CAPTURE, $search)) {
                if ($t[1][0] === '/') $depth--;
                else $depth++;
                $search = $t[0][1] + strlen($t[0][0]);
                if ($depth === 0) {
                    $closeStart = $t[0][1];
                    $closeEnd = $search;
                }
            }
            if ($closeStart === null || $closeEnd === null || $closeEnd > $len) {
                // Kapanis yok: duz metin olarak birak (sonraki asamada degisken gibi islenir).
                $out .= substr($tpl, $pos, $openEnd - $pos);
                $pos = $openEnd;
                continue;
            }
            $out .= substr($tpl, $pos, $openStart - $pos);
            $inner = substr($tpl, $openEnd, $closeStart - $openEnd);
            $pos = $closeEnd;
            $val = $this->lookup($data, $key);
            if ($type === '^') {
                $out .= $this->truthy($val) ? '' : $this->section($inner, $data);
                continue;
            }
            // {{#key}} : dizi ise dongu, truthy ise tek kosul.
            if (is_array($val) && $this->isList($val)) {
                $n = count($val);
                foreach ($val as $i => $item) {
                    $scope = $data;
                    if (is_array($item)) {
                        foreach ($item as $k => $v) $scope[$k] = $v;
                    } else {
                        $scope['.'] = $item;
                    }
                    $scope['@index'] = $i;
                    $scope['@first'] = ($i === 0);
                    $scope['@last'] = ($i === $n - 1);
                    $out .= $this->section($inner, $scope);
                    // Dongu sonrasi scope metadata temizle (ic ice dongu sorunu)
                    unset($scope['@index'], $scope['@first'], $scope['@last']);
                }
                continue;
            }
            if (is_array($val)) {
                // assoc dizi: scope genislet + tek blok.
                $scope = $data;
                foreach ($val as $k => $v) $scope[$k] = $v;
                $out .= $this->truthy($val) ? $this->section($inner, $scope) : '';
                continue;
            }
            $out .= $this->truthy($val) ? $this->section($inner, $data) : '';
        }
        $out .= substr($tpl, $pos);
        return $out;
    }

    private function rawVars(string $tpl, array $data): string
    {
        $tpl = (string)preg_replace_callback('/\{\{\{\s*([\w][\w.]*)\s*\}\}\}/', function ($m) use ($data) {
            $key = $m[1];
            if (!in_array($key, $this->allowedRaw, true)) return '';
            $v = $this->lookup($data, $key);
            if ($v === null || is_array($v) || is_object($v)) return '';
            return (string)$v;
        }, $tpl);
        // Beyaz liste disi raw kalmis ise temizle (sessiz tasarim bozma yerine validator zaten reddeder).
        return (string)preg_replace('/\{\{\{\s*[^}]+\s*\}\}\}/', '', $tpl);
    }

    private function escVars(string $tpl, array $data): string
    {
        $tpl = (string)preg_replace_callback('/\{\{\s*([\w][\w.]*|#|\.)\s*\}\}/', function ($m) use ($data) {
            $key = $m[1];
            if ($key === 'current_year') return (string)date('Y');
            if ($key === 'current_date') return date('Y-m-d');
            $v = $this->lookup($data, $key);
            if ($v === null) return '';
            if (is_bool($v)) return $v ? 'true' : 'false';
            if (is_array($v) || is_object($v)) return '';
            return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }, $tpl);
        // Bilinmeyen yardimci cagri formlari (foo(...)) aynen birakilmaz, temizlenir.
        return (string)preg_replace('/\{\{\s*[^}]+\([^}]*\)\s*\}\}/', '', $tpl);
    }

    private function lookup(array $data, string $path): mixed
    {
        if ($path === '.') return $data['.'] ?? null;
        // {{#.}} / {{/.}} destegi: liste icindeki skaler oge '.' anahtarinda tutulur.
        if ($path === '#') return $data['.'] ?? null;
        $cur = $data;
        foreach (explode('.', $path) as $k) {
            if (is_array($cur) && array_key_exists($k, $cur)) $cur = $cur[$k];
            else return null;
        }
        return $cur;
    }

    private function truthy(mixed $v): bool
    {
        if ($v === null || $v === false) return false;
        if (is_string($v)) return $v !== '';
        if (is_array($v)) return $v !== [];
        if (is_int($v) || is_float($v)) return $v != 0;
        return true;
    }

    private function isList(array $a): bool
    {
        if ($a === []) return true;
        return array_keys($a) === range(0, count($a) - 1);
    }
}
