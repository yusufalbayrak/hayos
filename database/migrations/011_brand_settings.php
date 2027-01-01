<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Nötr marka anahtarlari: yalnizca bos olanlari doldurur, kurucunun girdisini ezmez.
    // Varsayilanlar config/defaults.php -> brand_defaults ile ayni tutulur.
    $defaults = [
        'site_name' => '',
        'site_desc' => '',
        'author_name' => '',
        'author_bio' => '',
        'author_avatar' => 'assets/avatar.png',
        'logo' => 'assets/logo.png',
        'favicon' => 'assets/logo.png',
        'default_lang' => 'tr',
        'timezone' => 'Europe/Istanbul',
        'theme_color' => '#05070f',
        'social_x' => '',
        'social_linkedin' => '',
        'social_instagram' => '',
    ];
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($defaults as $k => $v) {
        $chk = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
        $chk->execute([$k]);
        $cur = $chk->fetchColumn();
        if ($cur === false || trim((string)$cur) === '') {
            $stmt->execute([$k, $v]);
        }
    }
};
