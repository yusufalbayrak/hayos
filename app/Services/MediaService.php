<?php
declare(strict_types=1);

namespace MiniCms\Services;

use MiniCms\Repositories\MediaRepository;

// Yuklenen dosyalari dogrular ve storage/uploads'a guvenli bicimde yazar.
// Gorseller GD ile yeniden kodlanir (metadata temizlenir); PNG/JPEG/GIF/WebP.
// PDF/ses/video ham kopyalanir; tur ve boyut sunucu tarafinda finfo/limits ile dogrulanir.
final class MediaService
{
    /** mime => [uzanti, tur] */
    private const MAP = [
        'image/jpeg' => ['jpg', 'image'],
        'image/png' => ['png', 'image'],
        'image/webp' => ['webp', 'image'],
        'image/gif' => ['gif', 'image'],
        'application/pdf' => ['pdf', 'pdf'],
        'audio/mpeg' => ['mp3', 'audio'],
        'audio/mp4' => ['m4a', 'audio'],
        'audio/x-m4a' => ['m4a', 'audio'],
        'audio/ogg' => ['ogg', 'audio'],
        'audio/wav' => ['wav', 'audio'],
        'audio/x-wav' => ['wav', 'audio'],
        'video/mp4' => ['mp4', 'video'],
        'video/webm' => ['webm', 'video'],
        'video/ogg' => ['ogv', 'video'],
        'video/quicktime' => ['mov', 'video'],
    ];

    /** tur => KB cinsinden ust sinir */
    private const LIMITS_KB = ['image' => 5120, 'pdf' => 20480, 'audio' => 20480, 'video' => 51200];

    /** Responsive WebP varyant genislikleri (orijinalden kucuk olanlar uretilir). */
    private const RESPONSIVE_WIDTHS = [600, 900, 1200];

    public function __construct(private string $uploadDir, private int $maxKb = 5120, private int $maxPx = 6000)
    {
    }

    /** @return array{filename:string,variant:string,width:int,height:int,mime:string,size_kb:int,kind:string} */
    public function store(array $file, string $base): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new \RuntimeException('file');
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) throw new \RuntimeException('file');
        [$mime, $ext, $kind] = $this->detect($tmp);
        $this->assertSize((int)($file['size'] ?? 0), $kind);
        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0755, true)) throw new \RuntimeException('store');

        $fname = $this->uniqueName($base, $ext);
        $w = 0;
        $h = 0;
        $variant = '';
        $variants = [];
        if ($kind === 'image') {
            // Piksel bombasi (kucuk dosya -> dev gorsel) GERCEK boyutlar uzerinden
            // decode'dan ONCE elenir: getimagesize yalnizca baslik okur, bellek
            // ayirmaz; imagecreatefrom png/webp ise tum pikselleri acar (OOM/CPU).
            $imgHdr = @getimagesize($tmp);
            if ($imgHdr !== false && ($imgHdr[0] > $this->maxPx || $imgHdr[1] > $this->maxPx)) {
                throw new \RuntimeException('dimensions');
            }
            $src = $this->decode($tmp, $mime);
            if ($src === false) throw new \RuntimeException('type');
            $w = imagesx($src);
            $h = imagesy($src);
            if ($w > $this->maxPx || $h > $this->maxPx) {
                unset($src);
                throw new \RuntimeException('dimensions');
            }
            $ok = $this->encode($src, $this->uploadDir . '/' . $fname, $ext);
            $variant = $this->writeVariant($src, $fname, $ext);
            $variants = $this->writeResponsiveVariants($src, $fname);
            unset($src);
            if (!$ok) throw new \RuntimeException('store');
        } elseif (!$this->move($tmp, $this->uploadDir . '/' . $fname)) {
            throw new \RuntimeException('store');
        }

        return [
            'filename' => $fname,
            'variant' => $variant,
            'variants' => $variants,
            'width' => (int)$w,
            'height' => (int)$h,
            'mime' => $mime,
            'size_kb' => $this->sizeKb($fname),
            'kind' => $kind,
        ];
    }

    // Sunucudaki mevcut bir dosyayi (orn. tema dosyasi) kutuphaneye aktarir:
    // gorseller GD ile yeniden kodlanir; ses/video/belge ham kopyalanir.
    // Benzersiz ad alir, kaynak dosya degismez.
    /** @return array{filename:string,variant:string,width:int,height:int,mime:string,size_kb:int,kind:string} */
    public function import(string $srcPath, string $base): array
    {
        if (!is_file($srcPath)) throw new \RuntimeException('notfound');
        $img = @getimagesize($srcPath);
        $mime = is_array($img) ? (string)($img['mime'] ?? '') : '';
        if ($mime === '' || !isset(self::MAP[$mime])) $mime = $this->detectMime($srcPath);
        if (!isset(self::MAP[$mime])) throw new \RuntimeException('type');
        $kind = self::MAP[$mime][1];
        $this->assertSize((int)filesize($srcPath), $kind);
        // Piksel bombasi: baslik boyutlarini decode'dan once kontrol et.
        if (is_array($img) && ($img[0] > $this->maxPx || $img[1] > $this->maxPx)) {
            throw new \RuntimeException('dimensions');
        }
        $ext = self::MAP[$mime][0];
        if ($kind !== 'image') {
            $fname = $this->uniqueName($base, $ext);
            if (!@copy($srcPath, $this->uploadDir . '/' . $fname)) throw new \RuntimeException('store');
            return [
                'filename' => $fname,
                'variant' => '',
                'variants' => [],
                'width' => 0,
                'height' => 0,
                'mime' => $mime,
                'size_kb' => $this->sizeKb($fname),
                'kind' => $kind,
            ];
        }
        $src = $this->decode($srcPath, $mime);
        if ($src === false) throw new \RuntimeException('type');
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w > $this->maxPx || $h > $this->maxPx) {
            unset($src);
            throw new \RuntimeException('dimensions');
        }
        $fname = $this->uniqueName($base, $ext);
        $ok = $this->encode($src, $this->uploadDir . '/' . $fname, $ext);
        $variant = $ok ? $this->writeVariant($src, $fname, $ext) : '';
        $variants = $ok ? $this->writeResponsiveVariants($src, $fname) : [];
        unset($src);
        if (!$ok) throw new \RuntimeException('store');

        return [
            'filename' => $fname,
            'variant' => $variant,
            'variants' => $variants,
            'width' => (int)$w,
            'height' => (int)$h,
            'mime' => $mime,
            'size_kb' => $this->sizeKb($fname),
            'kind' => 'image',
        ];
    }

    // Mevcut dosya adini KORUYARAK icerigi degistirir: yazi/icerik referanslari
    // (filename) bozulmaz. Yeni dosya eski turle ayni olmali (image/pdf/audio/video).
    /** @return array{filename:string,variant:string,width:int,height:int,mime:string,size_kb:int,kind:string} */
    public function replace(string $filename, array $file): array
    {
        $filename = basename($filename);
        $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
        $kind = $this->kindOfExt($ext);
        if ($kind === '') throw new \RuntimeException('type');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new \RuntimeException('file');
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) throw new \RuntimeException('file');
        [, , $newKind] = $this->detect($tmp);
        if ($newKind !== $kind) throw new \RuntimeException('kind');
        $this->assertSize((int)($file['size'] ?? 0), $kind);

        $path = $this->uploadDir . '/' . $filename;
        $mime = $this->mimeOfExt($ext);
        $w = 0;
        $h = 0;
        $variant = '';
        $variants = [];
        // Atomik takas: önce geçici dosyaya yaz, hepsi hazır olunca rename
        // ile yerine koy. Yarı yazılmış dosya bırakılmaz; hata durumunda
        // eski dosya olduğu gibi korunur.
        $suffix = '.new-' . bin2hex(random_bytes(8));
        $tmpNew = $path . $suffix;
        $variantPath = null;
        $tmpVar = null;
        try {
            if ($kind === 'image') {
                $src = $this->decode($tmp, $this->detectMime($tmp));
                if ($src === false) throw new \RuntimeException('type');
                $w = imagesx($src);
                $h = imagesy($src);
                if ($w > $this->maxPx || $h > $this->maxPx) {
                    unset($src);
                    throw new \RuntimeException('dimensions');
                }
                $ok = $this->encode($src, $tmpNew, $ext);
                if ($ok) {
                    // Responsive varyantlar yeni icerikten uretilir (eski kalinti silinir).
                    $this->clearResponsiveVariants($filename);
                    $variants = $this->writeResponsiveVariants($src, $filename);
                }
                if ($ok && function_exists('imagewebp') && $ext !== 'webp') {
                    $variant = $this->variantName($filename);
                    $variantPath = $this->uploadDir . '/' . $variant;
                    $tmpVar = $variantPath . $suffix;
                    @imagewebp($src, $tmpVar, 82);
                    if (!is_file($tmpVar)) {
                        $variant = '';
                        $variantPath = null;
                        $tmpVar = null;
                    }
                }
                unset($src);
                if (!$ok) throw new \RuntimeException('store');
            } elseif (!$this->move($tmp, $tmpNew)) {
                throw new \RuntimeException('store');
            }
            if (!@rename($tmpNew, $path)) throw new \RuntimeException('store');
            if ($tmpVar !== null && $variantPath !== null) {
                if (!@rename($tmpVar, $variantPath)) $variant = '';
            } else {
                // Yeni varyant yoksa eski kalıntıyı temizle.
                $this->clearVariant($filename);
                if ($kind === 'image' && $variant !== '' && !is_file($this->uploadDir . '/' . $variant)) $variant = '';
            }
        } catch (\Throwable $e) {
            @unlink($tmpNew);
            if ($tmpVar !== null) @unlink($tmpVar);
            throw $e;
        }

        return [
            'filename' => $filename,
            'variant' => $variant,
            'variants' => $variants,
            'width' => (int)$w,
            'height' => (int)$h,
            'mime' => $mime,
            'size_kb' => $this->sizeKb($filename),
            'kind' => $kind,
        ];
    }

    // Yalnizca gorseller icin: crop -> flip -> rotate sirasiyla uygulanir, ayni
    // uzantiya yeniden kodlanir. @param array{rotate?:int,flip_h?:bool,flip_v?:bool,crop?:array{x?:int,y?:int,w?:int,h?:int}} $ops
    /** @return array{width:int,height:int,size_kb:int,mime:string} */
    public function edit(string $filename, array $ops): array
    {
        $filename = basename($filename);
        $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
        if ($this->kindOfExt($ext) !== 'image') throw new \RuntimeException('type');
        $path = $this->uploadDir . '/' . $filename;
        if (!is_file($path)) throw new \RuntimeException('notfound');
        $mime = $this->mimeOfExt($ext);
        $src = $this->decode($path, $mime);
        if ($src === false) throw new \RuntimeException('type');

        $crop = $ops['crop'] ?? null;
        if (is_array($crop)) $src = $this->applyCrop($src, $crop);

        $flipH = !empty($ops['flip_h']);
        $flipV = !empty($ops['flip_v']);
        if ($flipH && $flipV) {
            imageflip($src, IMG_FLIP_BOTH);
        } elseif ($flipH) {
            imageflip($src, IMG_FLIP_HORIZONTAL);
        } elseif ($flipV) {
            imageflip($src, IMG_FLIP_VERTICAL);
        }

        $rotate = ((int)($ops['rotate'] ?? 0)) % 360;
        if ($rotate !== 0) $src = $this->applyRotate($src, $rotate);

        if (imagesx($src) > $this->maxPx || imagesy($src) > $this->maxPx) {
            unset($src);
            throw new \RuntimeException('dimensions');
        }
        $ok = $this->encode($src, $path, $ext);
        $this->clearVariant($filename);
        $this->writeVariant($src, $filename, $ext);
        $this->clearResponsiveVariants($filename);
        $variants = $this->writeResponsiveVariants($src, $filename);
        $w = imagesx($src);
        $h = imagesy($src);
        unset($src);
        if (!$ok) throw new \RuntimeException('store');

        return ['width' => (int)$w, 'height' => (int)$h, 'size_kb' => $this->sizeKb($filename), 'mime' => $mime, 'variants' => $variants];
    }

    public function delete(string $filename, MediaRepository $repo): void
    {
        $used = $repo->usedIn($filename);
        if ($used) throw new \RuntimeException('in_use:' . implode(', ', array_slice($used, 0, 3)));
        @unlink($this->uploadDir . '/' . basename($filename));
        @unlink($this->uploadDir . '/' . $this->variantName(basename($filename)));
        $this->clearResponsiveVariants(basename($filename));
    }

    /** @return array{0:string,1:string,2:string} [mime, uzanti, tur] */
    private function detect(string $tmp): array
    {
        $mime = $this->detectMime($tmp);
        if (!isset(self::MAP[$mime])) throw new \RuntimeException('type');
        return [$mime, self::MAP[$mime][0], self::MAP[$mime][1]];
    }

    private function detectMime(string $tmp): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string)finfo_file($finfo, $tmp);
                finfo_close($finfo);
            }
        }
        // Gorsellerde getimagesize daha guvenilir; ayrica kodlanabilirligi garantiler.
        $img = @getimagesize($tmp);
        if ($img && isset($img['mime']) && isset(self::MAP[$img['mime']]) && self::MAP[$img['mime']][1] === 'image') {
            $mime = (string)$img['mime'];
        }
        return $mime;
    }

    private function decode(string $path, string $mime): \GdImage|false
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif' => @imagecreatefromgif($path),
            default => false,
        };
    }

    private function encode(\GdImage $im, string $path, string $ext): bool
    {
        return match ($ext) {
            'jpg', 'jpeg' => imagejpeg($im, $path, 88),
            'png' => imagepng($im, $path, 6),
            'webp' => function_exists('imagewebp') ? imagewebp($im, $path, 88) : false,
            'gif' => imagegif($im, $path),
            default => false,
        };
    }

    /** @param array{x?:int,y?:int,w?:int,h?:int} $crop */
    private function applyCrop(\GdImage $im, array $crop): \GdImage
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $x = max(0, (int)($crop['x'] ?? 0));
        $y = max(0, (int)($crop['y'] ?? 0));
        $cw = (int)($crop['w'] ?? 0);
        $ch = (int)($crop['h'] ?? 0);
        if ($cw <= 0 || $ch <= 0) return $im;
        if ($x >= $w || $y >= $h) throw new \RuntimeException('crop');
        $cw = min($cw, $w - $x);
        $ch = min($ch, $h - $y);
        $out = imagecrop($im, ['x' => $x, 'y' => $y, 'width' => $cw, 'height' => $ch]);
        return $out === false ? $im : $out;
    }

    private function applyRotate(\GdImage $im, int $deg): \GdImage
    {
        if ($deg % 90 !== 0) return $im;
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $bg = imagecolorallocatealpha($im, 0, 0, 0, 127);
        $out = imagerotate($im, -$deg, $bg);
        return $out === false ? $im : $out;
    }

    private function writeVariant(\GdImage $im, string $filename, string $ext): string
    {
        if (!function_exists('imagewebp') || $ext === 'webp') return '';
        $variant = $this->variantName($filename);
        @imagewebp($im, $this->uploadDir . '/' . $variant, 82);
        return is_file($this->uploadDir . '/' . $variant) ? $variant : '';
    }

    private function variantName(string $filename): string
    {
        return (string)preg_replace('/\.\w+$/', '.webp', $filename);
    }

    // Varyant temizligi: WebP ana dosyada varyant ad ana adla aynidir;
    // korunmasi gereken dosyayi silmemek icin esitlikte dokunulmaz.
    private function clearVariant(string $filename): void
    {
        $variant = $this->variantName($filename);
        if ($variant !== $filename) @unlink($this->uploadDir . '/' . $variant);
        $this->clearResponsiveVariants($filename);
    }

    /**
     * Orijinalden kucuk 600/900/1200 genislikleri icin WebP varyantlari
     * uretir (oran korunur; upscale yapilmaz). Ad: <ad>-600.webp.
     * Boylece templates srcset/sizes kullanabilir, mobil LCP kucuk dosya ceker.
     * @return list<string> uretilen dosya adlari
     */
    private function writeResponsiveVariants(\GdImage $im, string $filename): array
    {
        if (!function_exists('imagewebp')) return [];
        $sw = imagesx($im);
        $sh = imagesy($im);
        if ($sw <= 0 || $sh <= 0) return [];
        $out = [];
        foreach (self::RESPONSIVE_WIDTHS as $w) {
            if ($sw <= $w) continue; // upscale yok
            $h = (int)max(1, round($sh * ($w / $sw)));
            $scaled = @imagescale($im, $w, $h);
            if ($scaled === false) continue;
            $name = $this->responsiveName($filename, $w);
            @imagewebp($scaled, $this->uploadDir . '/' . $name, 82);
            if (is_file($this->uploadDir . '/' . $name)) $out[] = $name;
        }
        return $out;
    }

    private function responsiveName(string $filename, int $w): string
    {
        return (string)preg_replace('/\.\w+$/', '-' . $w . '.webp', $filename);
    }

    private function clearResponsiveVariants(string $filename): void
    {
        foreach (self::RESPONSIVE_WIDTHS as $w) {
            @unlink($this->uploadDir . '/' . $this->responsiveName($filename, $w));
        }
    }

    private function uniqueName(string $base, string $ext): string
    {
        for ($try = 0; $try < 5; $try++) {
            $cand = $base . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (!is_file($this->uploadDir . '/' . $cand)) return $cand;
        }
        throw new \RuntimeException('store');
    }

    private function move(string $tmp, string $dest): bool
    {
        return move_uploaded_file($tmp, $dest);
    }

    private function assertSize(int $bytes, string $kind): void
    {
        $limit = self::LIMITS_KB[$kind] ?? $this->maxKb;
        if ((int)ceil($bytes / 1024) > $limit) throw new \RuntimeException('size');
    }

    private function sizeKb(string $filename): int
    {
        return (int)ceil((int)filesize($this->uploadDir . '/' . $filename) / 1024);
    }

    private function kindOfExt(string $ext): string
    {
        if ($ext === 'jpeg') $ext = 'jpg';
        foreach (self::MAP as [$e, $k]) {
            if ($e === $ext) return $k;
        }
        return '';
    }

    private function mimeOfExt(string $ext): string
    {
        if ($ext === 'jpeg') $ext = 'jpg';
        foreach (self::MAP as $m => [$e]) {
            if ($e === $ext) return $m;
        }
        return 'application/octet-stream';
    }
}
