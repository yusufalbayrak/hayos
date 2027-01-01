<?php
/**
 * POST /admin/api/themes_upload.php
 * ZIP tema yukleme ve dogrulama (guvenilmeyen girdi).
 * Akis: auth+CSRF -> MIME+magic -> validator (gecici alan) -> transaction-benzeri
 * tasi+DB -> hata durumunda gecici temizlik. Dogrulama bitmeden DB'ye yazilmaz.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeValidator.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

if (!isset($_FILES['theme_zip']) || $_FILES['theme_zip']['error'] !== UPLOAD_ERR_OK) {
    $err = $_FILES['theme_zip']['error'] ?? UPLOAD_ERR_NO_FILE;
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'File is too large (php.ini limit)',
        UPLOAD_ERR_FORM_SIZE => 'File is too large (form limit)',
        UPLOAD_ERR_PARTIAL => 'Partial upload',
        UPLOAD_ERR_NO_FILE => 'No file selected',
        UPLOAD_ERR_NO_TMP_DIR => 'No temporary folder',
        UPLOAD_ERR_CANT_WRITE => 'Write error',
        UPLOAD_ERR_EXTENSION => 'Blocked by the PHP extension',
    ];
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'UPLOAD_FAILED', 'message' => $messages[$err] ?? 'Upload error']);
    exit;
}

/** @var string $tmpPath Girilecek paketin yolu (ZIP). Tek-dosya HTML'de gecici ZIP'e donusturulur. */
$tmpPath = $_FILES['theme_zip']['tmp_name'];
$uploadName = (string)($_FILES['theme_zip']['name'] ?? '');

// MIME + magic byte.
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string)$finfo->file($tmpPath);

// Tek-dosya AI teması (HTML) mı? ZIP degilse ve text/html ise AIThemeAdaptor
// ile gecerli bir HayOS paketine cevir; uretim ZIP'i normal validator akisina
// verilir. Adaptor ciktisi yine guvenilmez girdi sayilir (validator taranir).
if ($mime !== 'application/zip' && $mime !== 'application/x-zip-compressed') {
    $isHtml = $mime === 'text/html'
        || $mime === 'application/xhtml+xml'
        || strtolower((string)pathinfo($uploadName, PATHINFO_EXTENSION)) === 'html';
    if (!$isHtml) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'INVALID_ZIP', 'message' => 'File is not a valid ZIP (MIME: ' . $mime . ')']);
        exit;
    }
    $rawHtml = file_get_contents($tmpPath);
    if ($rawHtml === false) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'HTML_READ_FAILED', 'message' => 'HTML file could not be read']);
        exit;
    }
    require_once __DIR__ . '/../lib/AIThemeAdaptor.php';
    $adaptor = new AIThemeAdaptor();
    $converted = $adaptor->convert($rawHtml, $uploadName);
    if (!$converted['ok']) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $converted['error'] ?? 'CONVERT_FAILED', 'message' => 'Single-file theme could not be converted', 'warnings' => $converted['warnings'] ?? []]);
        exit;
    }
    $convertedDir = (string)$converted['dir'];
    $convertedZip = $convertedDir . '/.paket.zip';
    $za = new ZipArchive();
    if ($za->open($convertedZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        $adaptor->cleanup();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'ZIP_FAILED', 'message' => 'Converted package could not be zipped']);
        exit;
    }
    $base = rtrim($convertedDir, '/') . '/';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($convertedDir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $f) {
        if ($f->isDir()) continue;
        $name = $f->getPathname();
        if ($name === $convertedZip) continue;
        $za->addFile($name, str_replace($base, '', $name));
    }
    $za->close();
    // ZIP'i adaptor dizini disina tasi (adaptor cleanup outDir'i siler).
    $outerZip = sys_get_temp_dir() . '/theme_package_' . bin2hex(random_bytes(8)) . '.zip';
    if (!@rename($convertedZip, $outerZip)) {
        if (!@copy($convertedZip, $outerZip)) {
            $adaptor->cleanup();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'ZIP_FAILED', 'message' => 'Converted package could not be moved']);
            exit;
        }
    }
    $tmpPath = $outerZip;
    $adaptor->cleanup();
    $mime = 'application/zip';
}

$handle = fopen($tmpPath, 'rb');
$signature = $handle ? fread($handle, 4) : false;
if ($handle) fclose($handle);
if ($signature !== 'PK' . chr(3) . chr(4) && $signature !== 'PK' . chr(5) . chr(6) && $signature !== 'PK' . chr(7) . chr(8)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'INVALID_ZIP', 'message' => 'Invalid ZIP signature']);
    exit;
}

// Validator ile dogrula (gecici alanda; kalici alana/DB'ye henuz yazilmaz).
// Orijinal dosya adi manifestsiz paketlerde slug uretiminde kullanilir.
$validator = new ThemeValidator();
$result = $validator->validate($tmpPath, (string)($_FILES['theme_zip']['name'] ?? ''));

if (!$result['ok']) {
    $validator->cleanup();
    audit('theme.upload_rejected', (string)($result['errors'][0]['code'] ?? 'VALIDATION_FAILED'));
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $result['errors'][0]['code'] ?? 'VALIDATION_FAILED',
        'message' => $result['errors'][0]['message'] ?? 'Validation failed',
        'details' => $result['errors'],
        'warnings' => $result['warnings'] ?? [],
    ]);
    exit;
}

// Manifest ve tema bilgisi.
$manifest = $result['manifest'];
$slug = (string)$manifest['slug'];
$version = (string)$manifest['version'];
$extractPath = (string)$result['extract_path'];


// Cakisma kontrolu (DB).
// Onceki davranis: ayni slug+version daima 409 -> kullanici "ayni surumu
// tekrar yukledim, bir sey olmadi" diyordu ve eski tema kalsiyordu. Artik
// replace=1 ile acikca ayni surumun UZERINE yazilir (yedek klasor alinir).
$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$existing = $repo->getBySlugAndVersion($slug, $version);
$replaceExisting = false;
if ($existing) {
    $replaceExisting = ($_POST['replace'] ?? '') === '1';
    if (!$replaceExisting) {
        $validator->cleanup();
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'error' => 'THEME_EXISTS',
            'message' => "This theme (slug: $slug, version: $version) is already installed",
            'existing' => [
                'id' => (int)$existing['id'],
                'name' => (string)$existing['name'],
                'version' => (string)$existing['version'],
                'checksum' => (string)$existing['checksum'],
                'status' => (string)$existing['status'],
                'installed_at' => (string)$existing['installed_at'],
                'storage_path' => (string)$existing['storage_path'],
            ],
        ]);
        exit;
    }
    audit('theme.upload_replace', $slug . ' ' . $version);
}

// rename() farkli dosya sistemleri arasinda calismaz (EXDEV; orn. Docker
// bind-mount). Once rename dene, olmazsa kopyala + kaynagi sil.
function hayos_move_dir(string $src, string $dst): bool {
    if (@rename($src, $dst)) return true;
    if (!is_dir($src) || is_dir($dst)) return false;
    if (!@mkdir($dst, 0755, true)) return false;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $target = $dst . '/' . $it->getSubPathName();
        if ($item->isLink()) return false;
        if ($item->isDir()) {
            if (!@mkdir($target, 0755)) return false;
        } elseif (!@copy($item->getPathname(), $target)) {
            return false;
        }
    }
    // Kaynagi temizle (basarisiz silme kalinti birakir; yukleme yine basarili sayilir).
    $del = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($del as $item) {
        if ($item->isDir()) @rmdir($item->getPathname());
        else @unlink($item->getPathname());
    }
    @rmdir($src);
    return is_dir($dst);
}

// Transaction-benzeri akis: once dosya, sonra DB; hata durumunda hepsini temizle.
$themesDir = $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes';
if (!is_dir($themesDir)) mkdir($themesDir, 0755, true);
$themeDir = $themesDir . '/' . $slug . '_' . $version;
$moved = false;
$backupDir = '';
try {
    if (is_dir($themeDir)) {
        if (!$replaceExisting) {
            throw new RuntimeException('target folder already exists: ' . basename($themeDir));
        }
        // Mevcut surumu yedekle: DB guncellemesi/tema medya senkronu
        // basarisiz olursa geri alinabilir olmali (onceki surum sessizce
        // kaybolmamali).
        $backupDir = $themeDir . '.replaced-' . date('Ymd-His');
        if (!hayos_move_dir($themeDir, $backupDir)) {
            throw new RuntimeException('current theme could not be backed up');
        }
    }
    if (!hayos_move_dir($extractPath, $themeDir)) {
        throw new RuntimeException('temporary folder could not be moved');
    }
    $moved = true;
    chmod($themeDir, 0755);

    // Checksum (tum dosyalarin SHA256).
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($themeDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $hashes = [];
    foreach ($files as $file) {
        if (!$file->isDir() && !$file->isLink()) {
            $hashes[] = hash_file('sha256', $file->getPathname());
        }
    }
    sort($hashes);
    $checksum = hash('sha256', implode('', $hashes));

    if ($replaceExisting) {
        // AYNI satir guncellenir: aktif temada id korunur, theme_blocks /
        // theme_edits / theme_rerels yabancilasmaz.
        $repo->replace((int)$existing['id'], [
            'name' => $manifest['name'],
            'version' => $version,
            'author' => $manifest['author'] ?? '',
            'description' => $manifest['description'] ?? '',
            'manifest' => $manifest,
            'storage_path' => $themeDir,
            'checksum' => $checksum,
        ]);
    } else {
        $repo->create([
            'slug' => $slug,
            'name' => $manifest['name'],
            'version' => $version,
            'author' => $manifest['author'] ?? '',
            'description' => $manifest['description'] ?? '',
            'manifest' => $manifest,
            'storage_path' => $themeDir,
            'checksum' => $checksum,
            'status' => 'installed',
        ]);
    }

    // Tema medyasini kutuphaneye entegre et (ortak adim; yuklemeyi asla bozmaz).
    require_once __DIR__ . '/../lib/ThemeMediaSync.php';
    $sync = ThemeMediaSync::sync($pdo, (string)($config['paths']['uploads_dir'] ?? ''), $themeDir, $slug);
    audit('theme.media_import', $slug . ' ' . $version . ': ' . $sync['imported'] . ' yeni, ' . $sync['skipped'] . ' mevcut');

    // Basarili: yedek klasoru birakma yerine temizle. Basarisizlik halinde
    // (asagida) yedek geri alinir.
    if ($backupDir !== '' && is_dir($backupDir)) {
        $del = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($backupDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($del as $item) {
            if ($item->isLink()) @unlink($item->getPathname());
            elseif ($item->isDir()) @rmdir($item->getPathname());
            else @unlink($item->getPathname());
        }
        @rmdir($backupDir);
        $backupDir = '';
    }
} catch (Throwable $e) {
    error_log('theme upload: ' . $e->getMessage());
    if ($moved && is_dir($themeDir)) {
        $cleanup = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($themeDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($cleanup as $file) {
            if ($file->isLink()) unlink($file->getPathname());
            elseif ($file->isDir()) rmdir($file->getPathname());
            else unlink($file->getPathname());
        }
        @rmdir($themeDir);
    }
    // Degistirme yarim kaldiginda eski surum yerine geri konur; DB satiri
    // hala eski checksum/manifest tasiyor (ya da insert olmadi), yalnizca
    // dosya agacini onarmak yeterli.
    if ($backupDir !== '' && is_dir($backupDir)) {
        if (hayos_move_dir($backupDir, $themeDir)) {
            error_log('theme upload: eski surum geri alindi ' . basename($themeDir));
        } else {
            error_log('theme upload: YEDEK GERI ALINAMADI ' . $backupDir);
        }
    }
    $validator->cleanup();
    audit('theme.upload_failed', $slug . ' ' . $version);
    // Paralel ayni slug+version: UNIQUE ihlali 409 olmali.
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'THEME_EXISTS', 'message' => "This theme (slug: $slug, version: $version) is already installed"]);
        exit;
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'STORE_FAILED', 'message' => 'Tema kaydedilemedi: ' . $e->getMessage()]);
    exit;
}

// Basarili yukleme artik validator gecici yolunu tasidi; extract referansini sifirla.
$validator->cleanup();
audit('theme.upload', $slug . ' ' . $version);
try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    \Onboarding::mark($pdo, 'theme');
} catch (Throwable $e) {
    error_log('theme onboarding: ' . $e->getMessage());
}
if (!empty($manifest['php_enabled'])) {
    audit('theme.php_trust', $slug . ' ' . $version . ' (theme runs PHP)');
}

$previewUrl = '';
if (!empty($manifest['preview_image']) && is_file($themeDir . '/' . $manifest['preview_image'])) {
    $previewUrl = '/admin/theme-assets/' . rawurlencode($slug) . '/' . rawurlencode($version) . '/' . ltrim((string)$manifest['preview_image'], '/');
}

echo json_encode([
    'ok' => true,
    'message' => $replaceExisting
        ? 'Theme overwrote the same version and was validated'
        : 'Theme uploaded and validated successfully',
    'replaced' => $replaceExisting,
    'theme' => [
        'slug' => $slug,
        'name' => $manifest['name'],
        'version' => $version,
        'author' => $manifest['author'] ?? '',
        'status' => 'installed',
        'preview' => $previewUrl,
        'warnings' => $result['warnings'] ?? [],
    ],
]);
