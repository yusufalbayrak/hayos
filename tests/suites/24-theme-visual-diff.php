<?php
declare(strict_types=1);

use MiniCms\Services\ThemeVisualDiff;

$__diffDir = sys_get_temp_dir() . '/hayos-visual-diff-' . bin2hex(random_bytes(4));
@mkdir($__diffDir, 0755, true);
$__mk = static function (string $path, array $pixels): void {
    $im = imagecreatetruecolor(10, 10);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    foreach ($pixels as [$x, $y, $r, $g, $b]) imagesetpixel($im, $x, $y, imagecolorallocate($im, $r, $g, $b));
    imagepng($im, $path);
    imagedestroy($im);
};
$__a = $__diffDir . '/a.png'; $__b = $__diffDir . '/b.png'; $__c = $__diffDir . '/c.png';
$__mk($__a, []);
$__mk($__b, []);
$__mk($__c, [[0, 0, 255, 0, 0]]);
$svc = new ThemeVisualDiff();
$r1 = $svc->compareFiles($__a, $__b, ['max_changed_pct' => 0.0, 'diff_path' => $__diffDir . '/d1.png']);
t('visual diff: ayni goruntuler gecer', ($r1['pass'] ?? false) === true && ($r1['changed_pct'] ?? 1) === 0.0 && is_file($__diffDir . '/d1.png'));
$r2 = $svc->compareFiles($__a, $__c, ['max_changed_pct' => 0.5, 'diff_path' => $__diffDir . '/d2.png']);
t('visual diff: farkli piksel esik asar', ($r2['pass'] ?? true) === false && ($r2['changed_pct'] ?? 0) === 1.0 && ($r2['reason'] ?? '') === 'diff');
$r3 = $svc->compareFiles($__a, $__c, ['max_changed_pct' => 1.0]);
t('visual diff: esik altinda gecer', ($r3['pass'] ?? false) === true);
$__d = $__diffDir . '/d.png';
$im = imagecreatetruecolor(5, 5); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); imagepng($im, $__d); imagedestroy($im);
$r4 = $svc->compareFiles($__a, $__d);
t('visual diff: boyut farki basarisiz', ($r4['pass'] ?? true) === false && ($r4['reason'] ?? '') === 'size_mismatch');
