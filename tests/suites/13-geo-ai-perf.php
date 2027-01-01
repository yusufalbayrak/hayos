<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- GEO motoru: llms.txt + GEO denetimi ---
require_once dirname(__DIR__, 2) . '/admin/lib/GeoAssets.php';
require_once dirname(__DIR__, 2) . '/admin/lib/GeoAudit.php';
$__geoDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-' . bin2hex(random_bytes(4));
mkdir($__geoDir, 0777, true);
$__geoLd = json_encode([
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Organization', 'name' => 'Test Kurum'],
        ['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'Nasıl çalışır?']], 'dateModified' => '2027-01-10'],
    ],
], JSON_UNESCAPED_UNICODE);
$__geoPara = 'Kurumsal boya hizmeti aynı gün keşifle başlar ve 3 gün içinde tamamlanır.';
$__geoLong = str_repeat($__geoPara . ' ', 30);
$__geoGood = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Boya Rehberi ve Fiyatlar | Test</title>'
    . '<meta name="description" content="Kurumsal boya hizmetleri, süreçler ve 2027 fiyat rehberi; sık sorulan sorularla birlikte.">'
    . '<link rel="canonical" href="https://ornek.test/"><script type="application/ld+json">' . $__geoLd . '</script></head><body>'
    . '<h1>Kurumsal Boya Rehberi</h1><p>' . $__geoPara . '</p>'
    . '<h2>Boya kaç kat uygulanır?</h2><p>İki kat astar ve iki kat son kat uygulanır; kuruma süresi 24 saattir.</p>'
    . '<h2>Fiyat nasıl hesaplanır?</h2><p>Metrekare başı 250 TL olarak 2027 yılında hesaplanır.</p>'
    . '<ul><li>Keşif ve ölçüm</li><li>Yüzey hazırlığı</li><li>Boya uygulaması</li></ul>'
    . '<p>Kaynak: <a href="https://standartlar.ornek.org/boya">Boya standardı</a></p>'
    . str_repeat('<p>' . str_repeat($__geoPara . ' ', 5) . '</p>', 6)
    . '<time datetime="2027-01-10">10 Ocak 2027</time>'
    . '</body></html>';
$__geoPoor = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kısa Sayfa | Test</title></head><body>'
    . '<h1>Kısa</h1><p>Kısa bir paragraf burada yazıyor.</p><p>' . $__geoLong . '</p></body></html>';
$__geoNoindex = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Gizli | Test</title><meta name="robots" content="noindex"></head><body><p>gizli</p></body></html>';
file_put_contents($__geoDir . '/index.html', $__geoGood);
file_put_contents($__geoDir . '/sayfa-a.html', $__geoPoor);
file_put_contents($__geoDir . '/gizli.html', $__geoNoindex);
file_put_contents($__geoDir . '/404.html', '<!doctype html><html><head><title>404</title></head><body>yok</body></html>');
file_put_contents($__geoDir . '/robots.txt', "User-agent: *\nAllow: /\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /\n");

$__geoBuilt = GeoAssets::build($__geoDir, 'https://ornek.test', 'Test Site', 'Site açıklaması');
t('geo: llms.txt icerigi uretilir (404/noindex haric, ana sayfa ilk)', $__geoBuilt['pages'] === 2 && str_contains($__geoBuilt['llms'], '# Test Site') && str_contains($__geoBuilt['llms'], '> Site açıklaması') && str_contains($__geoBuilt['llms'], '- [Kurumsal Boya Rehberi ve Fiyatlar | Test](https://ornek.test/)') && str_contains($__geoBuilt['llms'], 'https://ornek.test/sayfa-a') && !str_contains($__geoBuilt['llms'], 'Gizli') && !str_contains($__geoBuilt['llms'], '404'));
t('geo: llms-full tam metin icerir, boyut siniri var', str_contains($__geoBuilt['full'], $__geoPara) && str_contains($__geoBuilt['full'], 'URL: https://ornek.test/sayfa-a') && strlen($__geoBuilt['full']) <= GeoAssets::MAX_FULL_BYTES + 500);
$__geoW = GeoAssets::write($__geoDir, 'https://ornek.test', 'Test Site', 'Site açıklaması');
t('geo: llms dosyalari release klasorune yazilir', $__geoW['written'] === true && $__geoW['pages'] === 2 && is_file($__geoDir . '/llms.txt') && is_file($__geoDir . '/llms-full.txt') && filesize($__geoDir . '/llms.txt') > 50);
$__geoClosedDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-closed-' . bin2hex(random_bytes(4));
mkdir($__geoClosedDir, 0777, true);
file_put_contents($__geoClosedDir . '/index.html', $__geoGood);
$__geoCW = GeoAssets::write($__geoClosedDir, 'https://ornek.test', 'Test Site', '', true);
t('geo: arama kapaliyken llms yazilmaz', $__geoCW['written'] === false && !is_file($__geoClosedDir . '/llms.txt'));
@unlink($__geoClosedDir . '/index.html'); @rmdir($__geoClosedDir);

$__geoRep = GeoAudit::run($__geoDir);
$__geoSum = $__geoRep['summary'];
$__geoByPath = [];
foreach ($__geoRep['pages'] as $gp) $__geoByPath[$gp['path']] = $gp;
$__geoGoodIss = $__geoByPath['/']['issues'] ?? ['missing'];
t('geo denetimi: iyi sayfa yuksek puan, eksiklerde sorun kodu uretir', $__geoSum['pages'] === 2 && ($__geoByPath['/']['score'] ?? 0) >= 85 && $__geoGoodIss === [] && ($__geoByPath['/sayfa-a']['score'] ?? 100) < 60 && in_array('no_faq', $__geoByPath['/sayfa-a']['issues'], true) && in_array('desc_missing', $__geoByPath['/sayfa-a']['issues'], true) && in_array('long_paragraphs', $__geoByPath['/sayfa-a']['issues'], true) && in_array('no_citations', $__geoByPath['/sayfa-a']['issues'], true) && in_array('no_structured_data', $__geoByPath['/sayfa-a']['issues'], true));
t('geo denetimi: llms ve AI bot politikasi site seviyesinde olculur', ($__geoSum['llms']['exists'] ?? false) === true && ($__geoSum['llms']['bytes'] ?? 0) > 50 && ($__geoSum['ai_policy']['explicit'] ?? false) === true && in_array('GPTBot', $__geoSum['ai_policy']['bots'] ?? [], true) && in_array('ClaudeBot', $__geoSum['ai_policy']['bots'] ?? [], true) && $__geoSum['site_issues'] === []);
t('geo denetimi: site puani ve oneriler uretilir', $__geoSum['score'] >= 0 && $__geoSum['score'] <= 100 && $__geoSum['site_issues'] === [] && count($__geoSum['recommendations']) >= 3 && isset($__geoRep['issue_labels']['no_faq'], $__geoRep['issue_labels']['llms_missing']));
$__geoBrief = null; $__geoBriefPaths = [];
foreach ((array)($__geoRep['content_briefs'] ?? []) as $__b) { $__geoBriefPaths[] = (string)($__b['path'] ?? ''); if (($__b['path'] ?? '') === '/sayfa-a') $__geoBrief = $__b; }
t('geo icerik brifi: dusuk puanli sayfa icin kontrol listesi, H2 ve SSS sorulari uretir', is_array($__geoBrief) && ($__geoSum['content_briefs'] ?? 0) >= 1 && (int)($__geoBrief['score'] ?? 100) < 60 && ($__geoBrief['target_words'] ?? 0) >= 400 && count($__geoBrief['checklist'] ?? []) >= 3 && in_array('Short answer', $__geoBrief['headings'] ?? [], true) && count($__geoBrief['faq'] ?? []) === 4 && !in_array('/', $__geoBriefPaths, true));
require_once dirname(__DIR__, 2) . '/admin/lib/ContentBrief.php';
t('geo icerik brifi: yasal sayfalar hedef disi', ContentBrief::isNonContentPath('/geri-odeme-ve-iade-politikasi') && ContentBrief::isNonContentPath('/sartlar-ve-kosullar') && ContentBrief::isNonContentPath('/iptal-ve-iade-politikasi') && ContentBrief::isNonContentPath('/blog') && !ContentBrief::isNonContentPath('/hizmetlerimiz'));
$__geoListDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-list-' . bin2hex(random_bytes(4));
mkdir($__geoListDir, 0777, true);
file_put_contents($__geoListDir . '/dijital-magaza.html', '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Dijital Mağaza | Test</title></head><body class="archive post-type-archive woocommerce"><h1>Mağaza</h1><p>Tek bir sonuç gösteriliyor.</p></body></html>');
$__geoListRep = GeoAudit::run($__geoListDir);
t('geo denetimi: listeleme/arsiv sayfalari icerik brifi uretmez', ($__geoListRep['pages'][0]['listing'] ?? false) === true && ($__geoListRep['content_briefs'] ?? []) === [] && ($__geoListRep['faq_drafts'] ?? []) === [] && ($__geoListRep['summary']['content_pages'] ?? -1) === 0 && ($__geoListRep['summary']['listing_pages'] ?? 0) === 1);
@unlink($__geoListDir . '/dijital-magaza.html'); @unlink($__geoListDir . '/llms.txt'); @unlink($__geoListDir . '/llms-full.txt'); @rmdir($__geoListDir);
$__geoHomeDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-home-' . bin2hex(random_bytes(4));
mkdir($__geoHomeDir, 0777, true);
file_put_contents($__geoHomeDir . '/index.html', '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Anasayfa | Test</title></head><body><h1>Anasayfa</h1><p>Kısa bir anasayfa paragrafı burada yer alıyor.</p></body></html>');
$__geoHomeRep = GeoAudit::run($__geoHomeDir);
$__geoHomeBrief = null;
foreach ((array)($__geoHomeRep['content_briefs'] ?? []) as $__hb) if (($__hb['path'] ?? '') === '/') $__geoHomeBrief = $__hb;
t('geo denetimi: anasayfa brifi home olarak isaretlenir', is_array($__geoHomeBrief) && ($__geoHomeBrief['home'] ?? false) === true && ($__geoHomeRep['summary']['content_pages'] ?? -1) === 1 && ($__geoHomeRep['summary']['listing_pages'] ?? -1) === 0);
@unlink($__geoHomeDir . '/index.html'); @unlink($__geoHomeDir . '/llms.txt'); @unlink($__geoHomeDir . '/llms-full.txt'); @rmdir($__geoHomeDir);
$__geoStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-out-' . bin2hex(random_bytes(4));
$__geoFile = GeoAudit::save($__geoRep, $__geoStore);
$__geoLoad = GeoAudit::load($__geoStore);
t('geo denetimi: rapor kaydedilir ve okunur', is_file($__geoFile) && is_array($__geoLoad) && $__geoLoad['summary']['score'] === $__geoSum['score']);

// Eksik llms + robots
$__geoNoLlmsDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geo-nollms-' . bin2hex(random_bytes(4));
mkdir($__geoNoLlmsDir, 0777, true);
file_put_contents($__geoNoLlmsDir . '/index.html', $__geoGood);
$__geoNoLlms = GeoAudit::run($__geoNoLlmsDir);
t('geo denetimi: llms ve AI politikasi yoksa site sorunu bildirilir', ($__geoNoLlms['summary']['llms']['exists'] ?? true) === false && ($__geoNoLlms['summary']['ai_policy']['explicit'] ?? true) === false && in_array('llms_missing', $__geoNoLlms['summary']['site_issues'], true) && in_array('ai_policy_missing', $__geoNoLlms['summary']['site_issues'], true) && $__geoNoLlms['summary']['score'] <= 90);
$__geoErr = '';
try { GeoAudit::run($__geoDir . '/yok-dizin'); } catch (Throwable $e) { $__geoErr = $e->getMessage(); }
t('geo denetimi: yayin yoksa acik hata verir', str_contains($__geoErr, 'Published site'));
foreach ([$__geoDir, $__geoNoLlmsDir] as $__gd) { foreach (glob($__gd . '/*') ?: [] as $f) { is_dir($f) ? null : @unlink($f); } @rmdir($__gd); }
@unlink($__geoFile); @rmdir($__geoStore . '/seo'); @rmdir($__geoStore);

$__geoFiles = ['admin/lib/GeoAssets.php', 'admin/lib/GeoAudit.php', 'admin/api/geo_engine.php', 'public/admin/api/geo_engine.php', 'src/features/operations/geo-engine-page.tsx', 'docs/GEO_ENGINE.md'];
$__geoMissing = array_values(array_filter($__geoFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__geoPubSrc = (string)themePublisherSource();
$__geoMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__geoMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__geoRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('geo motoru: modul dosyalari, yayin kablosu, menu ve rota ayarli', $__geoMissing === [] && str_contains($__geoPubSrc, 'GeoAssets::write(') && str_contains($__geoMods, "'geo_motoru' =>") && str_contains($__geoMods, 'GEO Motoru') && str_contains($__geoMl, "'geo_motoru'") && str_contains($__geoRouter, "path: 'geo-motoru'"));



// --- AI yonlendirme takibi ---
require_once dirname(__DIR__, 2) . '/admin/lib/AiReferral.php';
require_once dirname(__DIR__, 2) . '/admin/lib/AnalyticsBeacon.php';
t('ai referral: host eslesmesi kaynaklari dogru siniflandirir', (AiReferral::classify('https://chatgpt.com/c/123')['source'] ?? '') === 'chatgpt' && (AiReferral::classify('https://www.perplexity.ai/search?q=x')['source'] ?? '') === 'perplexity' && (AiReferral::classify('https://gemini.google.com/app')['source'] ?? '') === 'gemini' && (AiReferral::classify('https://copilot.microsoft.com/chats/x')['source'] ?? '') === 'copilot' && (AiReferral::classify('https://claude.ai/chat/x')['source'] ?? '') === 'claude' && (AiReferral::classify('https://chat.deepseek.com/')['source'] ?? '') === 'deepseek' && (AiReferral::classify('https://grok.com/chat')['source'] ?? '') === 'grok');
t('ai referral: AI olmayan referrer ve bilinmeyen utm null doner', AiReferral::classify('https://www.google.com/search?q=x') === null && AiReferral::classify('') === null && AiReferral::classify('https://ornek.com', 'newsletter') === null);
t('ai referral: referrer yoksa utm_source siniflandirir', (AiReferral::classify('', 'chatgpt')['source'] ?? '') === 'chatgpt' && (AiReferral::classify('', 'perplexity_ai')['source'] ?? '') === 'perplexity' && (AiReferral::classify('', 'claude.ai')['source'] ?? '') === 'claude' && AiReferral::hostOf('www.chatgpt.com') === 'chatgpt.com' && AiReferral::hostOf('') === '');
t('ai referral: alt alan adlari ve www soyulur', (AiReferral::classify('https://sub.chatgpt.com/x')['source'] ?? '') === 'chatgpt' && AiReferral::hostOf('https://WWW.Perplexity.ai/x') === 'perplexity.ai');

$__beaconDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-beacon-' . bin2hex(random_bytes(4));
mkdir($__beaconDir . '/blocks', 0777, true);
file_put_contents($__beaconDir . '/index.html', '<!doctype html><html><head><title>A</title></head><body><h1>A</h1></body></html>');
file_put_contents($__beaconDir . '/sayfa-a.html', '<!doctype html><html><body><p>a</p></body></html>');
file_put_contents($__beaconDir . '/404.html', '<!doctype html><html><body>404</body></html>');
file_put_contents($__beaconDir . '/blocks/partial.html', '<div>parça</div>');
$__beacon = AnalyticsBeacon::inject($__beaconDir, true, 'panel.ornek.test');
$__beaconJs = (string)@file_get_contents($__beaconDir . '/assets/js/hayos-track.js');
t('ai referral: beacon betigi yazilir, sayfalara script eklenir', $__beacon['written'] === true && $__beacon['pages'] === 3 && str_contains($__beacon['endpoint'], 'https://panel.ornek.test/admin/api/track.php') && str_contains($__beaconJs, 'https://panel.ornek.test/admin/api/track.php') && str_contains($__beaconJs, 'sendBeacon') && str_contains((string)file_get_contents($__beaconDir . '/index.html'), 'hayos-track.js') && str_contains((string)file_get_contents($__beaconDir . '/sayfa-a.html'), 'hayos-track.js') && !str_contains((string)file_get_contents($__beaconDir . '/blocks/partial.html'), 'hayos-track.js'));
t('ai referral: 404 sayfasina kayip URL beaconu (data-404) eklenir', (bool)preg_match('#hayos-track\.js[^"]*"[^>]*data-404="1"#', (string)file_get_contents($__beaconDir . '/404.html')) && str_contains($__beaconJs, "event:'404'"));
$__beacon2 = AnalyticsBeacon::inject($__beaconDir, true, 'panel.ornek.test');
t('ai referral: beacon ikinci kez eklenmez (idempotent)', $__beacon2['written'] === true && $__beacon2['pages'] === 0 && substr_count((string)file_get_contents($__beaconDir . '/index.html'), 'hayos-track.js') === 1);
t('ai referral: beacon betigi surum damgali yuklenir', (bool)preg_match('#hayos-track\.js\?v=[a-f0-9]{12}#', (string)file_get_contents($__beaconDir . '/index.html')));
$__beaconOff = AnalyticsBeacon::inject($__beaconDir, false);
t('ai referral: analitik kapaliyken beacon eklenmez', $__beaconOff['written'] === false);
@unlink($__beaconDir . '/assets/js/hayos-track.js'); @rmdir($__beaconDir . '/assets/js'); @rmdir($__beaconDir . '/assets'); @rmdir($__beaconDir . '/blocks'); @unlink($__beaconDir . '/index.html'); @unlink($__beaconDir . '/sayfa-a.html'); @unlink($__beaconDir . '/404.html'); @rmdir($__beaconDir);

try {
    $__aiPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    AiReferral::ensure($__aiPdo);
    $__aiPdo->exec("DELETE FROM pageviews WHERE path LIKE '/zzai-%'");
    $__ins = $__aiPdo->prepare('INSERT INTO pageviews (path, referrer_host, ai_source, viewed_at) VALUES (?,?,?,?)');
    $__now = date('Y-m-d H:i:s');
    $__old = date('Y-m-d H:i:s', time() - 40 * 86400);
    $__ins->execute(['/zzai-a', 'chatgpt.com', 'chatgpt', $__now]);
    $__ins->execute(['/zzai-a', 'chatgpt.com', 'chatgpt', $__now]);
    $__ins->execute(['/zzai-b', 'perplexity.ai', 'perplexity', $__now]);
    $__ins->execute(['/zzai-c', null, null, $__now]);
    $__ins->execute(['/zzai-old', 'chatgpt.com', 'chatgpt', $__old]);
    $__ai7 = AiReferral::summary($__aiPdo, 7);
    $__ai60 = AiReferral::summary($__aiPdo, 60);
    $__aiSources = [];
    foreach ($__ai7['sources'] as $r) $__aiSources[$r['source']] = $r;
    $__aiTop = 0;
    foreach ($__ai7['top_pages'] as $r) if ($r['path'] === '/zzai-a') $__aiTop = $r['count'];
    t('ai referral: ozet gunluk seri, kaynak dagilimi ve sayfa listesi uretir', $__ai7['days'] === 7 && count($__ai7['daily']) === 7 && $__ai7['ai_total'] >= 3 && $__ai7['total_views'] >= 5 && $__ai7['ai_share'] > 0 && ($__aiSources['chatgpt']['count'] ?? 0) >= 2 && ($__aiSources['perplexity']['count'] ?? 0) >= 1 && ($__aiSources['chatgpt']['label'] ?? '') === 'ChatGPT' && $__aiTop >= 2 && count($__ai7['recent']) >= 3);
    t('ai referral: gun araligi eski kayitlari disarida birakir', $__ai60['ai_total'] > $__ai7['ai_total'] && $__ai60['days'] === 60 && count($__ai60['daily']) === 60);
    $__aiPdo->exec("DELETE FROM pageviews WHERE path LIKE '/zzai-%'");
} catch (Throwable $e) {
    echo 'SKIP ai referral db testleri: ' . $e->getMessage() . "\n";
}

$__aiTrackSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/track.php');
t('ai referral: track ucu temiz yol + referrer/utm siniflandirmasi + yeni kolonlari yazar', str_contains($__aiTrackSrc, 'AiReferral::classify') && str_contains($__aiTrackSrc, 'INSERT INTO pageviews (path, referrer_host, ai_source)') && str_contains($__aiTrackSrc, '[a-z0-9][a-z0-9/_-]'));
$__aiFiles = ['database/migrations/065_pageviews_ai.php', 'admin/lib/AiReferral.php', 'admin/lib/AnalyticsBeacon.php', 'admin/api/ai_referrals.php', 'public/admin/api/ai_referrals.php', 'src/features/operations/ai-referrals-page.tsx', 'docs/AI_REFERRALS.md'];
$__aiMissing = array_values(array_filter($__aiFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__aiPub = (string)themePublisherSource();
$__aiMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__aiMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__aiRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('ai referral: modul dosyalari, yayin enjeksiyonu, menu ve rota ayarli', $__aiMissing === [] && str_contains($__aiPub, 'AnalyticsBeacon::inject') && str_contains($__aiMods, "'ai_referrals' =>") && str_contains($__aiMods, 'AI Yönlendirmeleri') && str_contains($__aiMl, "'ai_referrals'") && str_contains($__aiRouter, "path: 'ai-yonlendirmeleri'"));



// --- Hiz motoru: Core Web Vitals RUM + Cloudflare onbellek temizligi ---
require_once dirname(__DIR__, 2) . '/admin/lib/WebVitals.php';
require_once dirname(__DIR__, 2) . '/admin/lib/CachePurge.php';
t('hiz: CWV esikleri ve p75 hesabi', WebVitals::rating('lcp', 2500) === 'good' && WebVitals::rating('lcp', 2501) === 'ni' && WebVitals::rating('lcp', 4001) === 'poor' && WebVitals::rating('cls', 0.1) === 'good' && WebVitals::rating('cls', 0.2) === 'ni' && WebVitals::rating('cls', 0.26) === 'poor' && WebVitals::rating('inp', 200) === 'good' && WebVitals::rating('inp', 501) === 'poor' && WebVitals::p75([4.0, 1.0, 3.0, 2.0]) === 3.0 && WebVitals::p75([]) === 0.0);

$__wvBeaconDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-wvbeacon-' . bin2hex(random_bytes(4));
mkdir($__wvBeaconDir, 0777, true);
file_put_contents($__wvBeaconDir . '/index.html', '<!doctype html><html><body><h1>x</h1></body></html>');
$__wvB = AnalyticsBeacon::inject($__wvBeaconDir, true, '');
$__wvJs = (string)@file_get_contents($__wvBeaconDir . '/assets/js/hayos-track.js');
t('hiz: beacon vitals ucunu ve CWV gozlemcilerini icerir', ($__wvB['vitals_endpoint'] ?? '') === '/admin/api/vitals.php' && ($__wvB['endpoint'] ?? '') === '/admin/api/track.php' && str_contains($__wvJs, '/admin/api/vitals.php') && str_contains($__wvJs, 'largest-contentful-paint') && str_contains($__wvJs, 'layout-shift') && str_contains($__wvJs, 'PerformanceObserver') && str_contains($__wvJs, 'pagehide'));
@unlink($__wvBeaconDir . '/assets/js/hayos-track.js'); @rmdir($__wvBeaconDir . '/assets/js'); @rmdir($__wvBeaconDir . '/assets'); @unlink($__wvBeaconDir . '/index.html'); @rmdir($__wvBeaconDir);

try {
    $__wvPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    WebVitals::ensure($__wvPdo);
    $__wvPdo->exec("DELETE FROM web_vitals WHERE path LIKE '/zzwv-%'");
    foreach ([1000, 2000, 3000, 5000] as $i => $v) WebVitals::record($__wvPdo, '/zzwv-a', 'lcp', (float)$v, $i % 2 === 0 ? 'mobile' : 'desktop');
    foreach ([0.05, 0.2, 0.3, 0.4] as $v) WebVitals::record($__wvPdo, '/zzwv-a', 'cls', $v, 'mobile');
    foreach ([100, 150, 250, 600] as $v) WebVitals::record($__wvPdo, '/zzwv-b', 'inp', (float)$v, 'desktop');
    t('hiz: olcum kaydi gecersiz metrigi reddeder', WebVitals::record($__wvPdo, '/zzwv-x', 'fcp', 100.0) === false && WebVitals::record($__wvPdo, '/zzwv-x', 'lcp', -5.0) === false);
    $__wvSum = WebVitals::summary($__wvPdo, 7);
    $__wvPages = [];
    foreach ($__wvSum['pages'] as $p) $__wvPages[$p['path']] = $p;
    t('hiz: CWV ozeti p75, dagilim ve genel durum uretir', $__wvSum['has_data'] === true && $__wvSum['totals']['lcp']['p75'] === 3000 && $__wvSum['totals']['lcp']['rating'] === 'ni' && $__wvSum['totals']['lcp']['samples'] === 4 && $__wvSum['totals']['cls']['p75'] === 0.3 && $__wvSum['totals']['cls']['rating'] === 'poor' && $__wvSum['totals']['inp']['p75'] === 250 && $__wvSum['totals']['inp']['rating'] === 'ni' && $__wvSum['overall_rating'] === 'poor' && $__wvSum['totals']['lcp']['distribution']['good'] === 2);
    t('hiz: sayfa bazli p75 listesi uretilir', isset($__wvPages['/zzwv-a']) && $__wvPages['/zzwv-a']['lcp_p75'] === 3000 && $__wvPages['/zzwv-a']['cls_p75'] === 0.3 && isset($__wvPages['/zzwv-b']) && $__wvPages['/zzwv-b']['inp_p75'] === 250 && $__wvPages['/zzwv-a']['samples'] === 8);

    // Cloudflare purge (mock HTTP)
    $__wvStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-wvstore-' . bin2hex(random_bytes(4));
    mkdir($__wvStore, 0777, true);
    $__wvVault = new IntegrationVault($__wvPdo, $__wvStore);
    $__wvPdo->exec("DELETE FROM integrations WHERE provider = 'cloudflare'");
    $__wvSkip = CachePurge::purge($__wvPdo, $__wvStore);
    t('hiz: Cloudflare tanimli degilse purge atlanir', ($__wvSkip['skipped'] ?? false) === true && ($__wvSkip['error'] ?? '') === 'not_configured');
    $__wvVault->save('cloudflare', ['api_token' => str_repeat('c', 30), 'zone_id' => str_repeat('a', 32)]);
    $__wvReq = [];
    $__wvOk = static function (string $method, string $url, array $headers, string $body) use (&$__wvReq): array {
        $__wvReq = ['method' => $method, 'url' => $url, 'headers' => implode("\n", $headers), 'body' => $body];
        return ['status' => 200, 'body' => json_encode(['success' => true, 'errors' => []])];
    };
    $__wvRes = CachePurge::purge($__wvPdo, $__wvStore, $__wvOk);
    t('hiz: Cloudflare purge istegi dogru gonderilir ve kaydedilir', ($__wvRes['ok'] ?? false) === true && $__wvReq['method'] === 'POST' && str_contains($__wvReq['url'], '/zones/' . str_repeat('a', 32) . '/purge_cache') && str_contains($__wvReq['headers'], 'Bearer ' . str_repeat('c', 30)) && str_contains($__wvReq['body'], '"purge_everything":true') && (CachePurge::last($__wvStore)['ok'] ?? false) === true && CachePurge::status($__wvPdo, $__wvStore)['configured'] === true);
    $__wvBad = CachePurge::purge($__wvPdo, $__wvStore, static fn(string $m, string $u, array $h, string $b): array => ['status' => 403, 'body' => '{"success":false,"errors":[{"code":10000}]}']);
    t('hiz: Cloudflare hata yaniti basarisiz raporlanir', ($__wvBad['ok'] ?? true) === false && ($__wvBad['error'] ?? '') === 'http_403' && (CachePurge::last($__wvStore)['ok'] ?? true) === false);
    $__wvPdo->exec("DELETE FROM integrations WHERE provider = 'cloudflare'");
    $__wvPdo->exec("DELETE FROM web_vitals WHERE path LIKE '/zzwv-%'");
    foreach ([$__wvStore . '/cache/purge-latest.json', $__wvStore . '/integrations/.key'] as $f) @unlink($f);
    @rmdir($__wvStore . '/cache'); @rmdir($__wvStore . '/integrations'); @rmdir($__wvStore);
} catch (Throwable $e) {
    echo 'SKIP hiz db testleri: ' . $e->getMessage() . "\n";
}

$__wvFiles = ['database/migrations/066_web_vitals.php', 'admin/lib/WebVitals.php', 'admin/lib/CachePurge.php', 'admin/api/vitals.php', 'admin/api/perf_vitals.php', 'admin/api/perf_purge.php', 'public/admin/api/vitals.php', 'public/admin/api/perf_vitals.php', 'public/admin/api/perf_purge.php', 'src/features/operations/perf-engine-page.tsx', 'docs/PERF_ENGINE.md'];
$__wvMissing = array_values(array_filter($__wvFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__wvPub = (string)themePublisherSource();
$__wvMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__wvMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__wvRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('hiz: modul dosyalari, yayin purge kablosu, menu ve rota ayarli', $__wvMissing === [] && str_contains($__wvPub, 'CachePurge::purge(') && str_contains($__wvMods, "'perf_engine' =>") && str_contains($__wvMods, 'Hız Motoru') && str_contains($__wvMl, "'perf_engine'") && str_contains($__wvRouter, "path: 'hiz-motoru'"));



// --- PerfGate kati modu ---
require_once dirname(__DIR__, 2) . '/admin/lib/PerfGate.php';
$__pfReport = [
    'ok' => false,
    'summary' => ['pages' => 3, 'warnings' => 4, 'breaching_pages' => 2],
    'pages' => [
        ['file' => 'index.html', 'warnings' => [['code' => 'js_size', 'message' => 'Toplam JS 40 KB gzip (hedef <= 30)']]],
        ['file' => 'sayfa-a.html', 'warnings' => [['code' => 'css_blocking', 'message' => '2 render blocking CSS dosyası (hedef <= 2)']]],
        ['file' => 'sayfa-b.html', 'warnings' => []],
    ],
];
$__pfClean = ['ok' => true, 'summary' => ['pages' => 1, 'warnings' => 0, 'breaching_pages' => 0], 'pages' => []];
$__pfSum = PerfGate::warningSummary($__pfReport);
t('perf esik: uyari ozeti sayfa/kod/mesaj icerir', str_contains($__pfSum, '2 page(s) with 4 performance budget warning(s)') && str_contains($__pfSum, 'index.html [js_size]') && str_contains($__pfSum, 'sayfa-a.html [css_blocking]') && PerfGate::warningSummary($__pfClean) === '0 page(s) with 0 performance budget warning(s)');
t('perf esik: kati mod karari dogru (warn/off gecirir, strict uyari ve raporsuz durdurur)', PerfGate::strictBlock($__pfReport, 'warn') === null && PerfGate::strictBlock($__pfReport, 'off') === null && PerfGate::strictBlock($__pfClean, 'strict') === null && ($b = PerfGate::strictBlock($__pfReport, 'strict')) !== null && str_contains($b, 'Performance gate (strict mode)') && str_contains($b, '2 page(s) with 4') && ($b2 = PerfGate::strictBlock(null, 'strict')) !== null && str_contains($b2, 'could not be measured') && PerfGate::strictBlock(null, 'warn') === null);
$__pfDefaults = (string)file_get_contents(dirname(__DIR__, 2) . '/config/defaults.php');
$__pfSave = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
$__pfPub = (string)themePublisherSource();
$__pfUi = (string)settingsPageSource();
$__pfDoc = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/PERF_ENGINE.md');
t('perf esik: ayar varsayilani, dogrulama, yayin kapisi ve panel alani bagli', str_contains($__pfDefaults, "'perf_gate_mode' => 'warn'") && str_contains($__pfSave, "'perf_gate_mode'") && str_contains($__pfSave, "['off', 'warn', 'strict', '']") && str_contains($__pfPub, 'PerfGate::strictBlock') && str_contains($__pfPub, "perf_gate_mode") && str_contains($__pfPub, 'if ($perfBlock !== null) throw new RuntimeException($perfBlock);') && str_contains($__pfUi, 'perf_gate_mode') && str_contains($__pfDoc, 'PerfGate katı modu'));



