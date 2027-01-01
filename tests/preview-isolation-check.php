<?php
// Faz 7 izolasyon dogrulamasi: kotu niyetli tema onizlemede etkisizlesmeli.
require dirname(__DIR__) . '/admin/lib/ThemeValidator.php';
require dirname(__DIR__) . '/admin/lib/ThemeRenderer.php';
// ayni strip fonksiyonu preview endpoint ile birebir (kopya degil, dosya include):
$src = file_get_contents(dirname(__DIR__) . '/admin/api/themes_preview.php');
// script-src direktifi sart; satir-ici/enjeksiyon calistiricilar yasak.
// (scripts_enabled temalarda host betikleri opaque origin'de calisabilir;
//  Same-origin + script bir arada asla verilmez - asagidaki sandbox denetimi.)
if (!preg_match('/script-src[^;"]*/', $src, $mSs)) { echo "HATA: CSP script-src yok\n"; exit(1); }
if (str_contains($mSs[0], 'unsafe-inline') || str_contains($mSs[0], 'unsafe-eval')) { echo "HATA: script-src icinde unsafe var\n"; exit(1); }
foreach (["default-src 'none'", "connect-src 'self'", "form-action 'none'", "object-src 'none'", "base-uri 'self'", "frame-ancestors"] as $need) {
  if (!str_contains($src, $need)) { echo "HATA: CSP parcasi yok: $need\n"; exit(1); }
}
$codeOnly = preg_replace('/\/\*.*?\*\//s', '', preg_replace('/\/\/.*$/m', '', $src));
if (str_contains($codeOnly, "unsafe-eval")) { echo "HATA: kodda unsafe-eval var\n"; exit(1); }
$frameSrc = (string)file_get_contents(dirname(__DIR__) . '/src/features/operations/themes-page.tsx');
// Opaque model: ayni cercevede allow-scripts + allow-same-origin BIR ARADA
// asla verilmez (uc dalli dinamik sandbox'ta dallar ayridir).
foreach (['themes-page.tsx', 'theme-editor-page.tsx'] as $tsxFile) {
  $tsx = (string)file_get_contents(dirname(__DIR__) . '/src/features/operations/' . $tsxFile);
  if (!preg_match_all('/sandbox\s*=\s*(?:"([^"]*)"|\{([^}]*)\})/', $tsx, $mSb, PREG_SET_ORDER)) continue;
  foreach ($mSb as $m) {
    // Dinamik dallar (uc operatoru) dahil: her tirnakli dal ayri denetlenir.
    // Ayni dalda script + same-origin bir arada olamaz.
    if (preg_match_all("/'([^']*)'/", ($m[1] ?? '') . ' ' . ($m[2] ?? ''), $mLit)) {
      foreach ($mLit[1] as $lit) {
        if (str_contains($lit, 'allow-scripts') && str_contains($lit, 'allow-same-origin')) {
          echo "HATA: $tsxFile sandbox dalinda script+same-origin var\n";
          exit(1);
        }
      }
    }
  }
}
if (!str_contains($frameSrc, 'sandbox=')) { echo "HATA: korumali iframe sandbox ayari yok\n"; exit(1); }
echo "ok: CSP siki + unsafe-eval yok + opaque sandbox modeli\n";
// strip testi: uzak iframe/form/script temizlenmeli
// fonksiyonlari dogrudan cagirmak icin dosyayi fonksiyon-bolgesinden yukle
// (TemaRenderService ayrimi sonrasi previewStripRemote themes_preview.php
//  icinde kaldi; yalnizca fonksiyon govdesi alinir).
$code = $src;
$pos = strpos($code, "function previewStripRemote");
if ($pos === false) { echo "HATA: previewStripRemote bulunamadi\n"; exit(1); }
$fn = substr($code, $pos);
$cut = strpos($fn, "\n}");
if ($cut !== false) $fn = substr($fn, 0, $cut + 2);
eval($fn);
$html = '<body><iframe src="https://evil.example/x"></iframe><form action="https://evil.example"><input></form><script src="https://evil.example/a.js"></script><p>icerik</p></body>';
$out = previewStripRemote($html);
$pass = !str_contains($out, "evil.example") && str_contains($out, "icerik");
echo ($pass ? "ok" : "HATA") . ": uzak iframe/form/script temizligi\n";
exit($pass ? 0 : 1);
