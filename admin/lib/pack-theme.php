<?php
// Temayi paketler. Kurallar ThemeValidator'in kendi sabitlerinden okunur
// (ALLOWED/FORBIDDEN uzantilar, yasakli adlar, cift uzanti) ki paket
// ile yukleyici dogrulamasi birbirinden ayrilmasin.
//
// Bir dosya icerik kaybina yol acar veya dogrulayicidan gecemezse paket
// YAZILMAZ; bu yuzden eksik varlik sessizce uretilmis bir bozuk paket olarak
// uretilmez. Bilerek istisna isteniyorsa --allow-missing verilir.
//
// Kullanım: php admin/lib/pack-theme.php <tema-dizini> [--allow-missing]
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/autoload.php';
require_once __DIR__ . '/ThemeValidator.php';

$root = dirname(__DIR__, 2);
$allowMissing = in_array('--allow-missing', array_slice($argv, 1), true);
$theme = '';
foreach (array_slice($argv, 1) as $a) {
    if (!str_starts_with($a, '--')) $theme = $a;
}
if ($theme === '' || !is_dir($theme)) {
    fwrite(STDERR, "kullanim: php admin/lib/pack-theme.php storage/themes/<slug>_<surum> [--allow-missing]\n");
    exit(1);
}
$base = realpath($theme);
$manifest = json_decode((string)file_get_contents($base . '/theme.json'), true);
if (!is_array($manifest)) {
    fwrite(STDERR, "theme.json okunamadi\n");
    exit(1);
}
$outDir = $root . '/theme-packages';
if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "theme-packages olusturulamadi\n");
    exit(1);
}
$out = $outDir . '/' . $manifest['slug'] . '-' . $manifest['version'] . '.zip';
$tmp = $out . '.tmp';
@unlink($tmp);

$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "zip acilamadi\n");
    exit(1);
}

$dirs = [];
$files = [];
$skipped = [];   // icerik kaybi: paket icerigini eksik cikarir, varsayilan olarak HATA
$ignored = [];   // isletim sistemi copu: icerik degil, sessizce atlanir
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $f) {
    $rel = ltrim(str_replace($base . '/', '', $f->getPathname()), '/');
    $name = basename($rel);
    if ($name === '.DS_Store' || str_starts_with($name, '.')) {
        $ignored[] = $rel . ' (nokta dosyasi)';
        continue;
    }
    if ($f->isDir()) {
        $dirs[$rel . '/'] = true;
        continue;
    }
    // Dogrulayiciyla ayni kurallar: yasakli uzantilar ve cift uzanti reddi.
    $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        $skipped[] = $rel . ' (SVG v1 desteklenmiyor)';
        continue;
    }
    if (in_array($ext, ThemeValidator::FORBIDDEN_EXTENSIONS, true)) {
        $skipped[] = $rel . ' (yasakli uzanti)';
        continue;
    }
    if (in_array(strtolower($name), ThemeValidator::FORBIDDEN_BASENAMES, true)) {
        $skipped[] = $rel . ' (yasakli ad)';
        continue;
    }
    if (preg_match('/\.[^.\/]+\.[^.\/]+$/', $rel) && !in_array($ext, ['tar', 'gz'], true)) {
        $skipped[] = $rel . ' (cift uzanti)';
        continue;
    }
    if (!in_array($ext, ThemeValidator::ALLOWED_EXTENSIONS, true)) {
        $skipped[] = $rel . ' (izin verilmeyen uzanti)';
        continue;
    }
    $files[$rel] = $f->getPathname();
}
ksort($dirs);
ksort($files);

// Kapı: icerik kaybi varsa paket uretilmez. Aksi halde eksik varlikli bir
// paket "gecerli" diye dogrulandigi icin sorun ancak canliya cikinca fark edilir.
if ($skipped !== [] && !$allowMissing) {
    fwrite(STDERR, sprintf(
        "DOGRULAMA BASARISIZ, paket yazilmadi: %d dosya pakete giremez.\n"
        . "  Bunlar ya silinmeli ya da kurallara uyacak sekilde yeniden adlandirilmali.\n"
        . "  (Gercekten kasitli istisna gerekiyorsa: --allow-missing)\n",
        count($skipped)
    ));
    foreach ($skipped as $s) fwrite(STDERR, '    - ' . $s . "\n");
    exit(1);
}

foreach (array_keys($dirs) as $d) {
    $zip->addEmptyDir(rtrim($d, '/'));
}
foreach ($files as $rel => $abs) {
    $zip->addFile($abs, $rel);
    $zip->setCompressionName($rel, ZipArchive::CM_DEFLATE);
}
$zip->close();

// Kendi dogrulayicimizla dogrula: paket yuklenebilir olmali.
$v = new ThemeValidator();
$r = $v->validate($tmp, basename($out));
$v->cleanup();
if (empty($r['ok'])) {
    fwrite(STDERR, "DOGRULAMA BASARISIZ, paket yazilmadi:\n");
    foreach (($r['errors'] ?? []) as $e) fwrite(STDERR, '  [' . $e['code'] . '] ' . $e['message'] . "\n");
    @unlink($tmp);
    exit(1);
}
rename($tmp, $out);

printf("paketlendi: theme-packages/%s\n", basename($out));
printf("  dosya: %d  dizin: %d  boyut: %.0f KB\n", count($files), count($dirs), filesize($out) / 1024);
printf("  dogrulama: GECTI (ok)\n");
if ($skipped !== []) {
    printf("  !! bilerek atlanan: %d dosya (--allow-missing)\n", count($skipped));
    foreach ($skipped as $s) echo '    - ', $s, "\n";
}
if ($ignored !== []) {
    printf("  isletim sistemi copu atlandi: %d dosya\n", count($ignored));
}
