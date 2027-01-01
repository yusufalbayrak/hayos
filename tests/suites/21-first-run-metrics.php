<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/admin/lib/FirstRunMetrics.php';

$__pdo = new PDO('sqlite::memory:');
$__pdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__pdo->exec('CREATE TABLE admins (id INTEGER PRIMARY KEY, created_at TEXT)');
$__pdo->exec("INSERT INTO admins (id, created_at) VALUES (1, '2026-12-28 10:00:00')");

$__initial = FirstRunMetrics::report($__pdo);
t('ilk yayin: baslangic admin hesabindan turetilir, yayin yoksa sure yok', $__initial['started_at'] !== null && $__initial['published'] === false && $__initial['seconds'] === null && $__initial['formatted'] === null);

FirstRunMetrics::ensureStarted($__pdo, '2026-12-28T10:00:00+03:00');
$__marked = FirstRunMetrics::markPublished($__pdo, '2026-12-28T10:05:30+03:00');
t('ilk yayin: basarili yayin suresi hesaplanir ve formatlanir', $__marked['published'] === true && $__marked['seconds'] === 330 && $__marked['formatted'] === '5 dk 30 sn');
$__late = FirstRunMetrics::markPublished($__pdo, '2026-12-28T11:00:00+03:00');
t('ilk yayin: ilk yayin zamani sonraki yayinlarda degismez', ($__late['published_at'] ?? '') === '2026-12-28T10:05:30+03:00' && $__late['seconds'] === 330);
t('ilk yayin: sure bicimleri dogru', FirstRunMetrics::formatDuration(30) === '30 sn' && FirstRunMetrics::formatDuration(90) === '1 dk 30 sn' && FirstRunMetrics::formatDuration(3660) === '1 sa 1 dk' && FirstRunMetrics::formatDuration(90000) === '1 gün 1 sa');

$__pdo2 = new PDO('sqlite::memory:');
$__pdo2->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
t('ilk yayin: yayin tarihi verilince baslangic olmadan da rapor uretir', FirstRunMetrics::report($__pdo2, true, '2026-12-28T12:00:00+03:00')['published'] === true);

$__root = dirname(__DIR__, 2);
$__install = (string)file_get_contents($__root . '/admin/install.php');
$__publish = (string)file_get_contents($__root . '/admin/api/site_publish.php');
$__publishTrait = (string)file_get_contents($__root . '/admin/lib/ThemePublisher/PublishTrait.php');
$__stats = (string)file_get_contents($__root . '/admin/api/stats_get.php');
$__card = (string)file_get_contents($__root . '/src/features/dashboard/dashboard-onboarding-card.tsx');
$__types = (string)file_get_contents($__root . '/src/lib/api/types.ts');
$__cli = (string)file_get_contents($__root . '/scripts/first-run-report.php');
t('ilk yayin: kurulum ve yayin basari kancalari bagli', str_contains($__install, 'FirstRunMetrics::ensureStarted') && str_contains($__publish, 'FirstRunMetrics::markPublished') && !str_contains($__publishTrait, 'markPublished'));
t('ilk yayin: stats ucu first_run alanini doner, panel gosterir', str_contains($__stats, "'first_run' => \$firstRun") && str_contains($__stats, 'FirstRunMetrics::report') && str_contains($__card, 'stats.first_run') && str_contains($__types, 'FirstRunReadiness') && str_contains($__cli, 'FirstRunMetrics::report'));
$__pdoTz = new PDO('sqlite::memory:');
$__pdoTz->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__pdoTz->exec('CREATE TABLE admins (id INTEGER PRIMARY KEY, created_at TEXT)');
$__tzStart = FirstRunMetrics::ensureStarted($__pdoTz);
$__tzMark = FirstRunMetrics::markPublished($__pdoTz);
t('ilk yayin: yeni kayitlar UTC damgali ve sure hesaplanir', str_ends_with($__tzStart, '+00:00') && str_ends_with((string)$__tzMark['published_at'], '+00:00') && $__tzMark['seconds'] !== null);
$__instSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/install.php');
t('ilk yayin: kurucu baslangic temasini provision eder', str_contains($__instSrc, 'ThemeProvisioner') && str_contains($__instSrc, '->ensure()'));

t('ilk yayin: kurucu formun ilk acilis anini baslangic olarak kullanir', str_contains($__instSrc, "install_started_at") && str_contains($__instSrc, 'ensureStarted($pdo, isset($_SESSION'));

$__instForm = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/install.php');
t('kurulum formu: hata sonrasi alan degerleri korunur', str_contains($__instForm, 'name="site_name" value="<?= $__old(\'site_name\') ?>"') && str_contains($__instForm, 'name="aemail" type="email" value="<?= $__old(\'aemail\') ?>"') && str_contains($__instForm, 'name="host" value="<?= $__old(\'host\', \'127.0.0.1\') ?>"'));
t('kurulum formu: parolalar geri yazilmaz ve hata ipucu gosterilir', str_contains($__instForm, 'name="pass" type="password"') && str_contains($__instForm, 'name="apass" type="password"') && str_contains($__instForm, 'Parolalar güvenlik gereği saklanmaz'));
t('kurulum formu: veritabani kimlik hatasinda yerel root ipucu verir', str_contains($__instForm, 'Yerel kurulumda yönetici hesabı') && str_contains($__instForm, 'kullanıcı otomatik oluşturulur'));
t('kurulum formu: yerel veritabani ve kullaniciyi otomatik olusturur', str_contains($__instForm, 'db_admin_user') && str_contains($__instForm, 'CREATE USER') && str_contains($__instForm, 'GRANT ALL PRIVILEGES'));
t('kurulum formu: otomatik olusturma yalnizca yerel sunucuda calisir', str_contains($__instForm, "in_array(strtolower(\$host), ['127.0.0.1', 'localhost', '::1'], true)"));

$__migFiles = glob(dirname(__DIR__, 2) . '/database/migrations/*.php') ?: [];
$__migEcho = [];
foreach ($__migFiles as $__mf) {
    if (preg_match('/^\s*echo\s+/m', (string)file_get_contents($__mf))) $__migEcho[] = basename($__mf);
}
t('migration: hicbir migration web ciktisina echo basmaz', $__migEcho === []);
$__migSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/DB/Migrations.php');
t('migration: runner cikti tamponuyla korunur', str_contains($__migSrc, 'ob_start()') && str_contains($__migSrc, 'ob_end_clean()'));
t('kurulum formu: gecersiz alanlar yazarken canli uyarilir', str_contains($__instForm, 'pattern="[A-Za-z0-9_]+"') && str_contains($__instForm, 'input:not(:placeholder-shown):invalid') && str_contains($__instForm, 'field-hint'));
t('kurulum formu: basarili kurulumdan sonra giris ekranina yonlendirir', str_contains($__instForm, "header('Location: login.php?installed=1', true, 302)") && str_contains($__instForm, 'exit;'));
t('kurulum formu: tarayici dogrulama balonu kapali, kisa ipucu acik', str_contains($__instForm, '<form class="card" method="post" autocomplete="off" novalidate>') && str_contains($__instForm, 'field-hint'));
$__lifecycle = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/LifecycleTrait.php');
t('yayin dogrulama: kategori alt dizin yollarini sitemap ile eslestirir', str_contains($__lifecycle, "str_replace(\$releasePath, '', (string)\$a)") && str_contains($__lifecycle, "prettyPath(\$rel)"));
