<?php
declare(strict_types=1);

$__root = dirname(__DIR__, 2);
$__e2eFiles = [
    'playwright.config.ts', 'e2e/server.mjs', 'e2e/seed.php', 'e2e/helpers.ts',
    'e2e/admin.spec.ts', 'e2e/accessibility.spec.ts', 'e2e/visual.spec.ts',
    'e2e/__screenshots__/login-page.png', 'e2e/__screenshots__/themes-gallery.png',
];
$__missing = [];
foreach ($__e2eFiles as $__file) {
    if (!is_file($__root . '/' . $__file)) $__missing[] = $__file;
}
t('e2e: altyapi, spec ve gorsel baseline dosyalari tamam', $__missing === []);

$__pkg = json_decode((string)file_get_contents($__root . '/package.json'), true);
$__scripts = is_array($__pkg['scripts'] ?? null) ? $__pkg['scripts'] : [];
t('e2e: npm test:e2e ve snapshot guncelleme scriptleri var', ($__scripts['test:e2e'] ?? '') === 'playwright test' && ($__scripts['test:e2e:update'] ?? '') === 'playwright test --update-snapshots');
$__dev = is_array($__pkg['devDependencies'] ?? null) ? $__pkg['devDependencies'] : [];
t('e2e: Playwright ve Axe gelistirme bagimliliklari tanimli', isset($__dev['@playwright/test']) && isset($__dev['@axe-core/playwright']));

$__config = (string)file_get_contents($__root . '/playwright.config.ts');
t('e2e: config Chrome, webServer, global setup ve screenshot toleransi icerir', str_contains($__config, "channel: 'chrome'") && str_contains($__config, 'node e2e/server.mjs') && str_contains($__config, 'globalSetup') && str_contains($__config, 'toHaveScreenshot'));
$__adminSpec = (string)file_get_contents($__root . '/e2e/admin.spec.ts');
$__a11ySpec = (string)file_get_contents($__root . '/e2e/accessibility.spec.ts');
$__visualSpec = (string)file_get_contents($__root . '/e2e/visual.spec.ts');
t('e2e: admin akislari galeri, rol/API kapisi ve mobil hizli eylemleri kapsar', str_contains($__adminSpec, 'themes_gallery.php') && str_contains($__adminSpec, 'media_list.php') && str_contains($__adminSpec, 'Hızlı Erişim'));
t('e2e: erisilebilirlik kapisi Axe serious/critical ihlalleri engeller', str_contains($__a11ySpec, '@axe-core/playwright') && str_contains($__a11ySpec, "impact === 'serious'") && str_contains($__a11ySpec, "impact === 'critical'"));
t('e2e: gorsel regresyon giris ve tema galerisi ekranlarini kilitler', str_contains($__visualSpec, 'login-page.png') && str_contains($__visualSpec, 'themes-gallery.png') && str_contains($__visualSpec, 'E2E_SKIP_VISUAL'));
