<?php
// Medya degistirme: mevcut dosya adi KORUNUR (yazi/icerik referanslari bozulmaz),
// yeni dosya eski turle ayni kategoriden olmali (image/pdf/audio/video).
// multipart/form-data, alanlar: id, file.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Security\RateLimit;
use MiniCms\Services\MediaService;

require_once __DIR__ . '/../lib/MediaSchema.php';

// Degistirme de yukleme kadar pahali: ayni kota.
RateLimit::check($pdo, 'media:upload', 60, 3600, RateLimit::trustedProxies());

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) fail('id', 400);
$stmt = $pdo->prepare('SELECT filename, theme_path FROM media WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) fail('notfound', 404);

$dir = (string)$config['paths']['uploads_dir'];
$base = basename((string)$row['filename']);
$path = $dir . '/' . $base;
$varPath = $dir . '/' . (string)preg_replace('/\.\w+$/', '.webp', $base);
// Yedek: dosya takası başarılı olup DB yazılamazsa geri alınabilsin.
$backup = is_file($path) ? tempnam(sys_get_temp_dir(), 'mr') : false;
if ($backup !== false && $backup !== null) @copy($path, $backup);
$backupVar = is_file($varPath) ? tempnam(sys_get_temp_dir(), 'mrv') : false;
if ($backupVar !== false && $backupVar !== null) @copy($varPath, $backupVar);
$cleanupBackups = static function () use ($backup, $backupVar): void {
    if (is_string($backup)) @unlink($backup);
    if (is_string($backupVar)) @unlink($backupVar);
};
try {
    $stored = (new MediaService($dir))->replace((string)$row['filename'], $_FILES['file'] ?? []);
} catch (RuntimeException $e) {
    $cleanupBackups();
    $msg = $e->getMessage();
    fail($msg, in_array($msg, ['type', 'kind', 'dimensions', 'size', 'file', 'crop'], true) ? 422 : 500);
}

try {
    MediaSchema::ensureVariants($pdo);
    $pdo->prepare('UPDATE media SET mime = ?, size_kb = ?, width = ?, height = ?, variants = ? WHERE id = ?')
        ->execute([$stored['mime'], $stored['size_kb'], $stored['width'], $stored['height'], json_encode($stored['variants'] ?? [], JSON_UNESCAPED_SLASHES), $id]);
} catch (Throwable $e) {
    // DB yazılamadı: dosya sistemini yedekten geri al, yarım durum bırakma.
    if (is_string($backup) && is_file($backup)) @copy($backup, $path);
    if (is_string($backupVar) && is_file($backupVar)) {
        @copy($backupVar, $varPath);
    } elseif ($backupVar === false && is_file($varPath)) {
        @unlink($varPath); // takas sırasında oluşmuş yeni varyantı kaldır
    }
    $cleanupBackups();
    error_log('media_replace: ' . $e->getMessage());
    fail('store', 500);
}
// Tema kaynagina yazma: uzanti ayniyken birebir kopya (pdf/ses/video her
// zaman bu yoldadir); gorselde uzanti farkliysa GD ile hedef bicime donustur.
// Atomik takas (gecici + rename) kullanir; basarisizsa false doner.
$syncThemeAsset = static function (string $srcFile, string $dstFile): bool {
    if (!is_file($srcFile)) return false;
    $dstExt = strtolower((string)pathinfo($dstFile, PATHINFO_EXTENSION));
    $srcExt = strtolower((string)pathinfo($srcFile, PATHINFO_EXTENSION));
    $atomic = static function (string $tmp) use ($dstFile): bool {
        if (!is_file($tmp)) { @unlink($tmp); return false; }
        if (!@rename($tmp, $dstFile)) { @unlink($tmp); return false; }
        return true;
    };
    if ($dstExt === $srcExt) {
        $tmp = $dstFile . '.new-' . bin2hex(random_bytes(8));
        if (!@copy($srcFile, $tmp)) return false;
        return $atomic($tmp);
    }
    $bin = @file_get_contents($srcFile);
    if ($bin === false) return false;
    $img = @imagecreatefromstring($bin);
    if ($img === false) return false;
    $tmp = $dstFile . '.new-' . bin2hex(random_bytes(8));
    $ok = match ($dstExt) {
        'jpg', 'jpeg' => function_exists('imagejpeg') && @imagejpeg($img, $tmp, 90),
        'png' => function_exists('imagepng') && @imagepng($img, $tmp, 6),
        'gif' => function_exists('imagegif') && @imagegif($img, $tmp),
        'webp' => function_exists('imagewebp') && @imagewebp($img, $tmp, 85),
        default => false,
    };
    unset($img);
    if (!$ok) { @unlink($tmp); return false; }
    return $atomic($tmp);
};
// Tema senkronu: kayit bir tema kaynagindan gelmisse (theme_path) ve karsiligi
// aktif temada duruyorsa, yeni gorseli tema kaynagina da yazip siteyi yeniden
// uret. Sablonlar tema yolunu kullandigi icin "Degistir" sonrasi on yuzdeki
// ilgili yer aninda guncellenir. Bayt esitligi ARANMAZ: ice aktarma GD ile
// yeniden kodladigi icin kutuphane kopyasi tema dosyasindan her zaman farklidir;
// baglantinin kaniti theme_path kaydidir (ThemeMediaSync).
// Senkron asla degistirmeyi bozmaz: her hata yalnizca theme_sync'e duser.
$themeSync = 'none';
$publication = null;
try {
    $themeRel = (string)($row['theme_path'] ?? '');
    if ($themeRel !== '' && !str_contains($themeRel, '..') && $themeRel[0] !== '/') {
        require_once __DIR__ . '/../lib/ThemeRepository.php';
        $repo = new \ThemeRepository($pdo, (string)$config['paths']['themes_dir']);
        $active = $repo->getActive();
        $tbase = is_array($active) ? (string)($active['storage_path'] ?? '') : '';
        if ($tbase !== '' && is_dir($tbase)) {
            $realBase = realpath($tbase);
            $realCand = realpath($tbase . '/' . $themeRel);
            if ($realBase !== false && $realCand !== false
                && str_starts_with($realCand, $realBase . DIRECTORY_SEPARATOR)
                && is_file($realCand)) {
                if ($syncThemeAsset($path, $realCand)) {
                    $themeSync = 'updated';
                    $publication = site_rebuild();
                } else {
                    $themeSync = 'write_failed';
                }
            } else {
                $themeSync = 'skipped';
            }
        }
    }
} catch (Throwable $e) {
    error_log('media_replace theme sync: ' . $e->getMessage());
    $themeSync = 'error';
}
$cleanupBackups();
audit('media_replace', $stored['filename']);
$payload = ['ok' => true, 'id' => $id, 'theme_sync' => $themeSync] + $stored;
if ($publication !== null) $payload['publication'] = $publication;
out($payload);
