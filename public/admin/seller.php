<?php
// Satici portali: e-posta + sifre ile giris; kendi urunleri, satislari ve
// gelir ozetini gorur (alici e-postalari maskeli). Panelden bagimsiz durur;
// hesaplar admin tarafindan "Saticilar" ekranindan olusturulur.
declare(strict_types=1);

use MiniCms\Security\RateLimit;

$__appRoot = dirname(__DIR__, 2);
$__rootFile = dirname(__DIR__) . '/app_root.txt';
if (is_file($__rootFile)) {
    $__cand = trim((string)@file_get_contents($__rootFile));
    if ($__cand !== '') {
        if ($__cand[0] !== '/') $__cand = dirname(__DIR__) . '/' . $__cand;
        if (is_dir($__cand)) $__appRoot = rtrim($__cand, '/');
    }
}
require_once $__appRoot . '/app/autoload.php';
require_once $__appRoot . '/admin/lib/config-loader.php';
if (!panel_config()) {
    http_response_code(503);
    echo '<!doctype html><html lang="tr"><head><meta charset="UTF-8"><title>Kurulum gerekli</title></head><body><p>Kurulum gerekli.</p></body></html>';
    exit;
}
require $__appRoot . '/app/bootstrap.php';
require_once $__appRoot . '/admin/lib/SellerManager.php';
require_once $__appRoot . '/admin/lib/StoreOrders.php';
require_once $__appRoot . '/admin/lib/PluginStore.php';
require_once $__appRoot . '/admin/lib/StoreSubmissions.php';
require_once $__appRoot . '/admin/lib/SellerPayouts.php';
require_once $__appRoot . '/admin/lib/ThemeContract.php';

global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? ($__appRoot . '/storage')), '/');
if (empty($_SESSION['seller_csrf'])) $_SESSION['seller_csrf'] = bin2hex(random_bytes(24));
$csrf = (string)$_SESSION['seller_csrf'];
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        $err = 'Oturum anahtarı geçersiz. Sayfayı yenileyip tekrar deneyin.';
    } elseif ($action === 'request_payout') {
        $cur = SellerManager::current($pdo);
        if ($cur === null) {
            $err = 'Oturumunuz sona erdi; lütfen tekrar giriş yapın.';
        } else {
            try {
                SellerPayouts::request($pdo, (string)$cur['slug'], (string)($_POST['currency'] ?? 'TRY'));
                header('Location: seller.php?hakedis=ok');
                exit;
            } catch (Throwable $e) {
                $err = $e->getMessage();
            }
        }
    } elseif ($action === 'logout') {
        SellerManager::logout();
        header('Location: seller.php');
        exit;
    } elseif ($action === 'submit_product') {
        $cur = SellerManager::current($pdo);
        if ($cur === null) {
            $err = 'Oturumunuz sona erdi; lütfen tekrar giriş yapın.';
        } else {
            $file = $_FILES['package'] ?? null;
            $upErr = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            if ($upErr !== UPLOAD_ERR_OK) {
                $err = match ($upErr) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Paket çok büyük (en fazla 20 MB).',
                    UPLOAD_ERR_NO_FILE => 'Lütfen bir .zip paketi seçin.',
                    UPLOAD_ERR_PARTIAL => 'Paket yükleme yarıda kaldı, tekrar deneyin.',
                    default => 'Paket yüklenemedi (kod ' . $upErr . ').',
                };
            } else {
                $type = ((string)($_POST['type'] ?? 'paid')) === 'free' ? 'free' : 'paid';
                $priceTl = str_replace(',', '.', trim((string)($_POST['price_tl'] ?? '0')));
                $cents = (int)round(max(0.0, (float)$priceTl) * 100);
                try {
                    StoreSubmissions::submitFile($pdo, $storage, $cur, (string)$file['tmp_name'], (string)$file['name'], [
                        'type' => $type,
                        'price_cents' => $cents,
                        'currency' => (string)($_POST['currency'] ?? 'TRY'),
                        'license_required' => isset($_POST['license_required']),
                        'description' => (string)($_POST['description'] ?? ''),
                    ]);
                    header('Location: seller.php?basvuru=ok');
                    exit;
                } catch (Throwable $e) {
                    $err = 'Başvuru kaydedilemedi: ' . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'withdraw_submission') {
        $cur = SellerManager::current($pdo);
        if ($cur === null) {
            $err = 'Oturumunuz sona erdi; lütfen tekrar giriş yapın.';
        } else {
            try {
                StoreSubmissions::withdraw($pdo, $storage, (int)($_POST['id'] ?? 0), (string)$cur['slug']);
                header('Location: seller.php');
                exit;
            } catch (Throwable $e) {
                $err = $e->getMessage();
            }
        }
    } elseif ($action === 'login') {
        if (!RateLimit::hit($pdo, 'seller_login', 10, 900, RateLimit::trustedProxies())) {
            $err = 'Çok fazla giriş denemesi. Lütfen biraz sonra tekrar deneyin.';
        } else {
            $row = SellerManager::authenticate($pdo, (string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            if ($row === null) {
                $err = 'E-posta veya şifre hatalı ya da hesap askıya alınmış.';
            } else {
                SellerManager::login((int)$row['id']);
                header('Location: seller.php');
                exit;
            }
        }
    }
}

$seller = SellerManager::current($pdo);
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$fmt = static fn(int $cents, string $cur = 'TRY'): string => number_format($cents / 100, 2, ',', '.') . ' ' . $cur;
$statusLabels = ['paid' => 'Ödendi', 'pending' => 'Bekliyor', 'failed' => 'Başarısız', 'cancelled' => 'İptal', 'refunded' => 'İade'];

/** Tema yazarları için herkese açık sözleşme, llms.txt ve örnek paket bağlantıları. */
function sellerThemeGuide(): string
{
    $v = (string)ThemeContract::CONTRACT_VERSION;
    return '<section class="seller-card seller-theme-guide" aria-labelledby="theme-guide-title">'
        . '<h2 id="theme-guide-title">Tema Yazarı Rehberi</h2>'
        . '<p class="seller-muted">HayOS teması; theme.json, zorunlu şablonlar, blocks/ ve assets/ klasörlerinden oluşur. Sözleşmeyi ve çalışan örnek paketi aşağıdan inceleyebilirsiniz.</p>'
        . '<div class="seller-guide-links">'
        . '<a href="/theme-contract.json" target="_blank" rel="noopener">Sözleşme JSON</a>'
        . '<a href="/llms.txt" target="_blank" rel="noopener">llms.txt</a>'
        . '<a href="/theme-example.zip">Örnek tema paketi (ZIP)</a>'
        . '</div>'
        . '<p class="seller-muted">Tema sözleşmesi sürümü: v' . h($v) . '. Tema ZIP dosyanızı yönetici panelindeki Temalar ekranından yükleyin; bu sayfadaki ürün başvurusu plugin paketleri içindir.</p>'
        . '</section>';
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Satıcı Portalı - HayOS</title>
<link rel="stylesheet" href="/admin/seller.css">
</head>
<body>
<div class="seller-wrap">
<?php if ($seller === null): ?>
  <div class="seller-card seller-login">
    <h1>Satıcı Portalı</h1>
    <p class="seller-muted">Mağaza satıcı hesabınızla giriş yapın. Hesabınız yoksa yöneticiden davet isteyin.</p>
    <?php if ($err !== ''): ?><p class="seller-error"><?= h($err) ?></p><?php endif; ?>
    <form method="post" action="seller.php">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="login">
      <label>E-posta<input type="email" name="email" required autocomplete="username"></label>
      <label>Şifre<input type="password" name="password" required autocomplete="current-password"></label>
      <button type="submit">Giriş yap</button>
    </form>
  </div>
  <?= sellerThemeGuide() ?>
<?php else:
    $summary = StoreOrders::summary($pdo, (string)$seller['slug']);
    $orders = StoreOrders::listForSeller($pdo, $storage, (string)$seller['slug'], 100);
    $catalog = PluginStore::load($storage);
    $products = [];
    foreach ((array)($catalog['items'] ?? []) as $it) if (($it['seller_slug'] ?? '') === (string)$seller['slug']) $products[] = $it;
    $submissions = StoreSubmissions::forSeller($pdo, (string)$seller['slug']);
    $subLabels = ['pending' => 'İncelemede', 'approved' => 'Onaylı', 'rejected' => 'Reddedildi'];
    $payouts = SellerPayouts::forSeller($pdo, (string)$seller['slug'], 100);
    $balances = SellerPayouts::balances($pdo, (string)$seller['slug'], (float)$seller['commission_rate']);
    $payoutLabels = ['requested' => 'Talep edildi', 'paid' => 'Ödendi', 'rejected' => 'Reddedildi'];
    $currencies = array_values(array_unique(array_merge(array_keys($balances['available']), array_keys($balances['requested']), array_keys($balances['paid']))));
    sort($currencies);
    $availableCurrencies = array_keys(array_filter($balances['available'], static fn(array $a): bool => ($a['net_cents'] ?? 0) > 0));
?>
  <header class="seller-header">
    <div>
      <h1>Satıcı Portalı</h1>
      <p class="seller-muted"><?= h((string)$seller['name']) ?> · <?= h((string)$seller['email']) ?> · komisyon %<?= h(number_format((float)$seller['commission_rate'], 2, ',', '.')) ?></p>
    </div>
    <form method="post" action="seller.php">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="logout">
      <button type="submit" class="seller-secondary">Çıkış</button>
    </form>
  </header>
  <?php if ($err !== ''): ?><p class="seller-error"><?= h($err) ?></p><?php endif; ?>
  <?= sellerThemeGuide() ?>
  <section class="seller-stats">
    <div class="seller-stat"><span>Ödenen sipariş</span><strong><?= $summary['orders_paid'] ?></strong></div>
    <div class="seller-stat"><span>Toplam satış</span><strong><?= h($fmt((int)$summary['revenue_cents'])) ?></strong></div>
    <div class="seller-stat"><span>Komisyon (%<?= h(number_format((float)$seller['commission_rate'], 0)) ?>)</span><strong><?= h($fmt((int)$summary['commission_cents'])) ?></strong></div>
    <div class="seller-stat"><span>Hak ediş</span><strong><?= h($fmt((int)$summary['earnings_cents'])) ?></strong></div>
  </section>
  <?php if (!empty($seller['payout_note'])): ?><p class="seller-muted">Ödeme notu: <?= h((string)$seller['payout_note']) ?></p><?php endif; ?>
  <?php if (isset($_GET['basvuru']) && $_GET['basvuru'] === 'ok'): ?><p class="seller-success">Başvuru alındı. Paketiniz yönetici incelemesinden sonra katalogda yayınlanır.</p><?php endif; ?>
  <?php if (isset($_GET['hakedis']) && $_GET['hakedis'] === 'ok'): ?><p class="seller-success">Hakediş talebiniz alındı. Yönetici ödemeyi tamamladığında burada "Ödendi" olarak görünür.</p><?php endif; ?>

  <section class="seller-card">
    <h2>Hakedişler</h2>
    <p class="seller-muted">Ödenmiş siparişlerinizden komisyon düşüldükten sonra kalan tutar para birimi bazında birikir. Hakediş talep ettiğinizde o para birimindeki tüm uygun siparişler kilitlenir; yönetici ödemeyi onaylayınca "Ödendi" olur, reddedilirse siparişler tekrar bakiyenize döner.</p>
    <?php if ($currencies === []): ?>
      <p class="seller-muted">Henüz hakediş bakiyeniz yok.</p>
    <?php else: ?>
    <table class="seller-table">
      <thead><tr><th>Para birimi</th><th>Kullanılabilir</th><th>Talep halinde</th><th>Ödenen</th></tr></thead>
      <tbody>
      <?php foreach ($currencies as $cur): ?>
        <tr>
          <td><?= h((string)$cur) ?></td>
          <td><?= h($fmt((int)($balances['available'][$cur]['net_cents'] ?? 0), (string)$cur)) ?> <small><?= (int)($balances['available'][$cur]['orders'] ?? 0) ?> sipariş</small></td>
          <td><?= h($fmt((int)($balances['requested'][$cur] ?? 0), (string)$cur)) ?></td>
          <td><?= h($fmt((int)($balances['paid'][$cur] ?? 0), (string)$cur)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
    <?php if ($availableCurrencies !== []): ?>
    <form method="post" action="seller.php" class="seller-form seller-pay-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="request_payout">
      <label>Hakediş talebi (para birimi)
        <select name="currency">
          <?php foreach ($availableCurrencies as $cur): ?>
            <option value="<?= h((string)$cur) ?>"><?= h((string)$cur) ?> · <?= h($fmt((int)$balances['available'][$cur]['net_cents'], (string)$cur)) ?> talep edilecek</option>
          <?php endforeach; ?>
        </select>
      </label>
      <button type="submit">Hakediş talep et</button>
    </form>
    <?php endif; ?>
    <?php if ($payouts !== []): ?>
    <table class="seller-table">
      <thead><tr><th>Talep</th><th>Tutar</th><th>Durum</th><th>Talep tarihi</th><th>Ödeme ref.</th><th>Not</th></tr></thead>
      <tbody>
      <?php foreach ($payouts as $pay): ?>
        <tr>
          <td><code><?= h((string)$pay['payout_no']) ?></code> <small><?= (int)$pay['order_count'] ?> sipariş</small></td>
          <td><?= h($fmt((int)$pay['amount_cents'], (string)$pay['currency'])) ?></td>
          <td><span class="seller-badge seller-badge-<?= $pay['status'] === 'paid' ? 'approved' : ($pay['status'] === 'rejected' ? 'rejected' : 'pending') ?>"><?= h($payoutLabels[(string)$pay['status']] ?? (string)$pay['status']) ?></span></td>
          <td><?= h((string)($pay['requested_at'] ?? '')) ?></td>
          <td><?= h((string)($pay['payout_ref'] ?? '')) ?></td>
          <td><?= h((string)($pay['admin_note'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="seller-card">
    <h2>Yeni Ürün Başvurusu</h2>
    <p class="seller-muted">Paketinizi <code>.zip</code> olarak yükleyin (en fazla 20 MB). Ürün adı, sürüm ve açıklama paketteki <code>plugin.json</code> dosyasından okunur; fiyat ve lisans bilgisini aşağıdan belirleyin. Onaydan sonra ürün katalogda yayınlanır.</p>
    <form method="post" action="seller.php" enctype="multipart/form-data" class="seller-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="submit_product">
      <label>Paket (.zip)<input type="file" name="package" accept=".zip,application/zip" required></label>
      <div class="seller-form-grid">
        <label>Tür
          <select name="type">
            <option value="paid">Ücretli</option>
            <option value="free">Ücretsiz</option>
          </select>
        </label>
        <label>Fiyat (₺ / para birimi)
          <input type="number" name="price_tl" min="0" step="0.01" value="0" placeholder="örn. 149">
        </label>
        <label>Para birimi
          <select name="currency">
            <option value="TRY">TRY (₺)</option>
            <option value="USD">USD ($)</option>
            <option value="EUR">EUR (€)</option>
          </select>
        </label>
      </div>
      <label class="seller-check"><input type="checkbox" name="license_required" value="1" checked> Lisans anahtarı gerekli (ücretli ürünlerde önerilir)</label>
      <label>Açıklama (opsiyonel, paketteki açıklamayı geçersiz kılar)
        <textarea name="description" rows="2" maxlength="1000"></textarea>
      </label>
      <button type="submit">Başvuruyu gönder</button>
    </form>

    <?php if ($submissions === []): ?>
      <p class="seller-muted">Henüz ürün başvurunuz yok.</p>
    <?php else: ?>
    <table class="seller-table">
      <thead><tr><th>Ürün</th><th>Sürüm</th><th>Tür / Fiyat</th><th>Durum</th><th>Not</th><th>Tarih</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($submissions as $sub): ?>
        <tr>
          <td><?= h((string)$sub['name']) ?> <small><?= h((string)$sub['slug']) ?></small></td>
          <td>v<?= h((string)$sub['version']) ?></td>
          <td><?= ($sub['type'] === 'paid') ? 'Ücretli · ' . h($fmt((int)$sub['price_cents'], (string)$sub['currency'])) : 'Ücretsiz' ?></td>
          <td><span class="seller-badge seller-badge-<?= h((string)$sub['status']) ?>"><?= h($subLabels[(string)$sub['status']] ?? (string)$sub['status']) ?></span></td>
          <td><?= h((string)($sub['review_note'] ?? '')) ?></td>
          <td><?= h((string)($sub['submitted_at'] ?? '')) ?></td>
          <td>
            <?php if ($sub['status'] !== 'approved'): ?>
            <form method="post" action="seller.php" class="seller-inline">
              <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="withdraw_submission">
              <input type="hidden" name="id" value="<?= (int)$sub['id'] ?>">
              <button type="submit" class="seller-small seller-danger">Geri çek</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="seller-card">
    <h2>Ürünlerim (<?= count($products) ?>)</h2>
    <?php if ($products === []): ?>
      <p class="seller-muted">Katalogda bu satıcıya ait ürün yok.</p>
    <?php else: ?>
    <table class="seller-table">
      <thead><tr><th>Ürün</th><th>Sürüm</th><th>Tür</th><th>Fiyat</th><th>Lisans</th></tr></thead>
      <tbody>
      <?php foreach ($products as $it): ?>
        <tr>
          <td><?= h((string)$it['name']) ?> <small><?= h((string)$it['slug']) ?></small></td>
          <td>v<?= h((string)$it['version']) ?></td>
          <td><?= ($it['type'] ?? 'free') === 'paid' ? 'Ücretli' : 'Ücretsiz' ?></td>
          <td><?= (!empty($it['price_cents'])) ? h($fmt((int)$it['price_cents'], (string)($it['currency'] ?? 'TRY'))) : h((string)($it['price'] ?? '-')) ?></td>
          <td><?= !empty($it['license_required']) ? 'Gerekli' : 'Gerekmez' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="seller-card">
    <h2>Satışlarım (<?= count($orders) ?>)</h2>
    <?php if ($orders === []): ?>
      <p class="seller-muted">Henüz sipariş yok.</p>
    <?php else: ?>
    <table class="seller-table">
      <thead><tr><th>Sipariş</th><th>Ürün</th><th>Alıcı</th><th>Tutar</th><th>Ödeme</th><th>Durum</th><th>Tarih</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><code><?= h((string)$o['order_no']) ?></code></td>
          <td><?= h((string)$o['plugin_name']) ?></td>
          <td><?= h((string)$o['buyer_email']) ?></td>
          <td><?= h($fmt((int)$o['amount_cents'], (string)$o['currency'])) ?></td>
          <td><?= h((string)$o['provider']) ?></td>
          <td><?= h($statusLabels[(string)$o['status']] ?? (string)$o['status']) ?></td>
          <td><?= h((string)$o['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
<?php endif; ?>
</div>
</body>
</html>
