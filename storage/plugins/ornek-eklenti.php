<?php
// ORNEK eklenti (etkisiz). Dosya adi kucuk harf + tire/altcizgi olmali.
// Yuklenmesi icin: ~/.panel-secrets/config.php icine
//   ['features' => ['plugins' => true]]
// yazin. Bu dosya tek basina hicbir sey yapmaz; asagidaki ornek
// yorumu acarak kendi dinleyicinizi ekleyin.
//
// MiniCms\Support\Hooks::addAction('post.published', function (array $payload): void {
//     error_log('ornek eklenti: yayinlanan yazi ' . ($payload['slug'] ?? '?'));
// });
declare(strict_types=1);
