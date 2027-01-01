<?php
// Mini CMS ürün sözleşmesi: tüm varsayılanlar tek dosyada.
// Öncelik: ortam değişkeni > ~/.panel-secrets/config.php > buradaki varsayılan.
// Zorunlu marka alanları boş bırakılamaz; eksikler Sistem Sağlığı ekranında hata verir.
declare(strict_types=1);

return [
    'product' => [
        'name' => 'HayOS',
        'tagline' => 'powered by Yusuf Albayrak',
        'author_url' => 'https://yusufalbayrak.dev',
        'version' => '0.1.0',
        'namespace' => 'MiniCms',
        'session_name' => 'minicms_sid',
    ],
    'system' => [
        'env' => getenv('MINICMS_ENV') ?: 'production',
        // Scriptli ziyaretci temalari ancak farkli hostlarda guvenlidir.
        // Ornek: admin.example.com ve www.example.com. Bosken scriptsiz mod.
        'admin_host' => getenv('MINICMS_ADMIN_HOST') ?: '',
        'site_host' => getenv('MINICMS_SITE_HOST') ?: '',
        'storage_path' => getenv('MINICMS_STORAGE') ?: '',
        'trusted_proxies' => array_filter(array_map('trim', explode(',', (string)(getenv('MINICMS_TRUSTED_PROXIES') ?: '')))),
    ],
    'session' => [
        'idle_timeout' => 3600,
        'absolute_timeout' => 12 * 3600,
    ],
    'features' => [
        'translate' => false,
        'newsletter' => false,
        'analytics' => false,
        'contact_form' => true,
        'scheduled_publish' => true,
        'tasks' => false,
        'chat' => false,
        'calendar' => false,
        // Tema PHP yurutmesi (WordPress guven siniri: yukleyen admin'e
        // guvenilir). Varsayilan KAPALI: acmak icin ~/.panel-secrets/config.php
        // uzerinden features.theme_php => true yazin.
        'theme_php' => false,
        // Yerel eklentiler (storage/plugins/*.php, site sahibinin dosyasi).
        // Varsayilan KAPALI: acmak icin ~/.panel-secrets/config.php uzerinden
        // features.plugins => true yazin. Pazaryeri/uzak kod desteklenmez.
        'plugins' => false,
    ],
    'limits' => [
        'upload_max_kb' => 5120,
        'image_max_px' => 6000,
    ],
    'brand_required' => ['site_name', 'author_name', 'domain'],
    'brand_defaults' => [
        'site_name' => '',
        'domain' => '',
        'site_desc' => '',
        'author_name' => '',
        'author_bio' => '',
        'author_avatar' => '',
        'logo' => '',
        'favicon' => '',
        'default_lang' => 'tr',
        'timezone' => 'Europe/Istanbul',
        'theme_color' => '#05070f',
        'posts_page_slug' => '',
        'social_x' => '',
        'social_linkedin' => '',
        'social_instagram' => '',
        // Yerel is schema.org dugumu (LocalBusiness): hepsi opsiyonel.
        // Bos kalan alanlar JSON-LD'de olarak cikmaz.
        'address_street' => '',
        'address_locality' => '',
        'address_region' => '',
        'postal_code' => '',
        'address_country' => '',
        'geo_lat' => '',
        'geo_lng' => '',
        'opening_hours' => '',
        'price_range' => '',
        'area_served' => '',
        // SEO kapisi modu: off (kapali) | warn (rapor, varsayilan) | strict (hata varken yayin iptal)
        'seo_gate_mode' => 'warn',
        'seo_score_min' => '0',
        'perf_gate_mode' => 'warn',
        'store_catalog_url' => '',
        'store_public_key' => '',
    ],
];
