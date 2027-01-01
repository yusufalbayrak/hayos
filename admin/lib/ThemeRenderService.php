<?php
/**
 * ThemeRenderService - TEK render hatti (yayin + onizleme).
 *
 * Neden var: onceki duzende ayni sayfanin uc ayri basimi vardi:
 *   1) Yayin   : ThemePublisher::collectSiteData() + homeContext() (gercek DB)
 *   2) Tema editoru canli onizlemesi: tarayicida yeniden yazilmis Mustache
 *      (src/lib/theme-preview.ts) + ORNEK veri
 *   3) Tema listesi onizlemesi: ThemeRenderer::sampleData() (ORNEK veri)
 * Motor ve veri kaynagi farkli oldugu icin onizleme ile canli site asla
 * birebir olamiyordu. Bu servis tek noktadan render eder; onizleme yalnizca
 * IKI parametre degistirir:
 *   - dosya kaynagi: taslak katmani (overlay) verilirse kaydedilmemis
 *     editor degisiklikleri onizlenir, yoksa disk okunur.
 *   - veri kaynagi: daima gercek DB (collectSiteData + homeContext).
 *
 * Yayin tarafi zaten bu metodlari kullandigi icin panel onizlemesi artik
 * canli siteyle ayni motoru, ayni sablonu, ayni veriyi ve ayni blok
 * kompozisyonunu paylasir.
 */
declare(strict_types=1);

require_once __DIR__ . '/ThemeRepository.php';
require_once __DIR__ . '/ThemeRenderer.php';
require_once __DIR__ . '/ThemePublisher.php';

class ThemeRenderService
{
    private PDO $pdo;
    private array $config;
    private ThemeRepository $repo;

    public function __construct(PDO $pdo, array $config, ?ThemeRepository $repo = null)
    {
        $this->pdo = $pdo;
        $this->config = $config;
        $this->repo = $repo ?? new ThemeRepository(
            $pdo,
            (string)($config['paths']['themes_dir'] ?? dirname(__DIR__, 2) . '/storage/themes')
        );
    }

    /**
     * Gercek site verisi + (varsa) taslak katmaniyla sablon render et.
     *
     * @param string               $themePath tema kok dizini (gercek yol)
     * @param string               $template  tema-relative sablon yolu
     * @param array<string,string> $drafts    taslak katmani (yol => icerik)
     * @param array<string,mixed>  $manifest  tema manifesti
     * @param int                  $themeId   blok kayitlari icin (0 = DB blogu atla)
     * @return array{ok:bool,html:string,template:string,error:string}
     */
    public function renderTemplate(
        string $themePath,
        string $template,
        array $drafts,
        array $manifest,
        int $themeId = 0
    ): array {
        try {
            $renderer = $this->renderer($themePath, $drafts, $manifest);
            $publisher = $this->publisher($themePath, $renderer);
            $data = $publisher->collectSiteData();
            $publisher->populateBlocks($data, $themePath, $manifest, $themeId);
            $this->hydratePageContext($publisher, $data, $manifest, $template);
            $renderer->setData($data);
            $html = $renderer->render($template);
        } catch (Throwable $e) {
            error_log('theme render: ' . $e->getMessage());
            return ['ok' => false, 'html' => '', 'template' => $template, 'error' => 'Template could not be rendered: ' . $e->getMessage()];
        }
        return ['ok' => true, 'html' => $html, 'template' => $template, 'error' => ''];
    }

    /**
     * collectSiteData() 'page' icin yalnizca title/description/canonical
     * uretir; govde (`page.body`), kapak, SSS ve ceviri alanlari YOKTUR.
     * Bu ham baglamla render edilen page.html'da `{{{ page.body }}}` bos
     * kaliyor -> CSS/JS duzenlenirken onizlemede yalniz header+footer
     * gorunuyordu. Yayinin kullandigi pageView baglamini (homeContext)
     * taslaklarla birlikte devreye aliyoruz; boylece onizleme ile yayin
     * ayni govdeyi basar.
     */
    private function hydratePageContext(
        \ThemePublisher $publisher,
        array &$data,
        array $manifest,
        string $template
    ): void {
        if (basename($template) !== ($manifest['templates']['page'] ?? 'page.html')) return;
        $ctx = $publisher->homeContext($data, $manifest);
        $page = $ctx['page'] ?? null;
        if (is_array($page) && $page !== []) {
            $data['page'] = array_merge((array)($data['page'] ?? []), $page);
        }
        // Yayin, bloklari render ettikten sonra sayfa govdesini baglar;
        // onizlemede ayni sira essential (bloklar sayfayi sarar).
        $data['page']['body'] = (string)($data['page']['body'] ?? '');
    }

    /**
     * Yayinin birebir kullandigi yollarla rol bazli sayfa render et
     * (home/posts/post/not_found). Editorde "hangi sablonu basmak istiyorum"
     * sorusu bu rolle cozulur; boylece yayinla ayni sablon secilir.
     *
     * @param array<string,string> $drafts
     * @return array{ok:bool,html:string,template:string,error:string}
     */
    public function renderRole(
        string $themePath,
        string $role,
        array $drafts,
        array $manifest,
        int $themeId = 0
    ): array {
        if (!in_array($role, ['home', 'posts', 'post', 'not_found'], true)) $role = 'home';
        $template = '';
        try {
            $renderer = $this->renderer($themePath, $drafts, $manifest);
            $publisher = $this->publisher($themePath, $renderer);
            $data = $publisher->collectSiteData();
            $publisher->populateBlocks($data, $themePath, $manifest, $themeId);
            $renderer->setData($data);
            $html = match ($role) {
                // Anasayfada sablonu yayinin kendisi secer (static_page_home
                // sayfasi varsa page.html, yoksa manifest.templates.home).
                'home' => (function () use ($publisher, $data, $manifest, &$template): string {
                    $out = $publisher->renderHomeHtml($data, $manifest);
                    $template = (string)($out['template'] ?? '');
                    return (string)($out['html'] ?? '');
                })(),
                // Diger roller sablonu manifest'ten alir; yayinla ayni anahtar.
                'posts' => $this->withTemplate($publisher->renderPostsHtml($data, $manifest), $manifest, $role, $template),
                'post' => $this->withTemplate($publisher->renderPostHtml($data, $manifest), $manifest, $role, $template),
                'not_found' => $this->withTemplate($publisher->renderNotFoundHtml($data, $manifest), $manifest, $role, $template),
            };
        } catch (Throwable $e) {
            error_log('theme render role: ' . $e->getMessage());
            return ['ok' => false, 'html' => '', 'template' => '', 'error' => 'Sayfa render edilemedi: ' . $e->getMessage()];
        }
        return ['ok' => true, 'html' => $html, 'template' => $template, 'error' => ''];
    }

    /**
     * Editorun ilk acilisinda hangi sablonu gostermesi gerektigini coz
     * (yayinin anasayfa icin bastigi gercek sablon).
     */    public function homeTemplate(string $themePath, array $manifest): string
    {
        $renderer = $this->renderer($themePath, [], $manifest);
        $publisher = $this->publisher($themePath, $renderer);
        $ctx = $publisher->homeContext($publisher->collectSiteData(), $manifest);
        return (string)($ctx['template'] ?? (string)($manifest['templates']['home'] ?? 'index.html'));
    }

    /**
     * Yayinin bastigi sablonu dondururken HTML'i de dondur: posts/post/
     * not_found tek satirdir ama cagrinin hangi sablonu okudugu bilinmiyordu
     * (onceki surumde `template` bu rollerde hep bos kaliyordu).
     */
    private function withTemplate(string $html, array $manifest, string $role, string &$template): string
    {
        $template = (string)($manifest['templates'][$role] ?? '');
        return $html;
    }

    /**
     * Taslak katmanini dogrular. ThemeRenderer yalnizca COZULECEGI bir anahtari
     * okur; kotu niyetli/bozuk bir anahtar sessizce yok sayilir ve cagiran
     * hatayi fark etmez. Servis bu yuzden taslagi girmeden once reddeder:
     * kok disina cikan, noktali ya da gorunmeyen yol kabul edilmez.
     * (Uct de ayni kontrolu yapiyor; bu derinlik savunmasi.)
     *
     * @param array<string,string> $drafts
     * @return array<string,string>
     */
    private function filterDrafts(string $themePath, array $drafts): array
    {
        $base = realpath($themePath);
        if ($base === false) throw new RuntimeException('Theme folder missing');
        $out = [];
        foreach ($drafts as $rel => $content) {
            $rel = ltrim(str_replace('\\', '/', (string)$rel), '/');
            if ($rel === '' || str_contains($rel, "\0")) continue;
            // Noktali segment: ../, ./, gizli dosya. Yol tabanli hicbir
            // normalizasyon gerekmez; reddetmek daha guvenli.
            $bad = false;
            foreach (explode('/', $rel) as $seg) {
                if ($seg === '' || $seg === '.' || $seg === '..' || str_starts_with($seg, '.')) $bad = true;
            }
            if ($bad) throw new RuntimeException("Invalid draft path: $rel");
            $full = $base . '/' . $rel;
            $real = realpath($full);
            if ($real !== false) {
                if (is_link($real) || !is_file($real)) throw new RuntimeException("Not a draft file: $rel");
                if (!str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException("Draft escapes the theme: $rel");
                }
            } elseif (realpath(dirname($full)) === false) {
                throw new RuntimeException("Draft directory missing: $rel");
            }
            $out[$rel] = (string)$content;
        }
        return $out;
    }

    /** Manifest motor + PHP iznini taslayan, overlay'li renderer. */
    private function renderer(string $themePath, array $drafts, array $manifest): ThemeRenderer
    {
        $renderer = new ThemeRenderer($themePath, null, $this->filterDrafts($themePath, $drafts));
        $renderer->setEngine((string)($manifest['engine'] ?? 'mustache'));
        $renderer->setPhpEnabled(!empty($manifest['php_enabled']) && ($this->config['features']['theme_php'] ?? false));
        return $renderer;
    }

    private function publisher(string $themePath, ThemeRenderer $renderer): ThemePublisher
    {
        return new ThemePublisher(
            $this->pdo,
            (string)($this->config['paths']['public'] ?? dirname(__DIR__, 2) . '/public'),
            (string)($this->config['paths']['releases_dir'] ?? dirname(__DIR__, 2) . '/storage/releases'),
            $renderer,
            $this->repo,
            $this->config
        );
    }
}
