# Ödeme ve Satıcı Portalı

Mağaza siparişleri, ödeme sağlayıcıları (`manual`, `test`, `stripe`) ve satıcı hesapları.
Panel: **Sistem → Satıcılar** (`/saticilar`, admin) + satıcı portalı `/admin/seller.php`.

## Tablolar (migration 068)

- `sellers`: slug (tekil), name, email (tekil), password_hash, status (`active|suspended`),
  commission_rate (0-100, varsayılan 20), payout_note, tarihler.
  Satıcılar admin tarafından oluşturulur; kendi kayıt formu yoktur.
- `store_orders`: order_no (tekil, `HS<YYYYMMDD>-<6hex>`), plugin_slug/name,
  seller_slug, buyer_email/name, amount_cents, currency (`TRY|USD|EUR`),
  provider (`manual|test|stripe`), provider_ref, status
  (`pending|paid|failed|cancelled|refunded`), `license_key_enc` (lisans tokeni
  IntegrationVault secretbox ile şifreli), license_plan, license_expires_at,
  created_at, paid_at, updated_at.

## Katalog alanları (eklentiler)

`PluginStore::normalize()` artık `price_cents` (tam sayı, >=0),
`currency` (TRY/USD/EUR, varsayılan TRY) ve `seller_slug` (opsiyonel) alanlarını
da doğrular/normalize eder. Ücretli paketlerde sipariş açmak için `price_cents > 0` şart.

## Ödeme akışı (`StoreOrders` + `PaymentGateway`)

1. `StoreOrders::createOrder()` katalogdan paketi bulur, siparişi `pending` açar,
   `PaymentGateway::start()` çağırır:
   - `manual`: `pending`; havale/EFT talimatı + sipariş numarası döner. Admin
     "Ödeme onayla" (`markPaid`) deyince lisans üretilir.
   - `test`: simülasyon; anında `paid` + lisans üretimi (geliştirme/demo).
   - `stripe`: entegrasyon kasasındaki `stripe` bilgileriyle
     `POST https://api.stripe.com/v1/checkout/sessions` (mode=payment,
     client_reference_id=order_no, line_items price_data, success/cancel URL).
     Checkout `url` döner, sipariş `pending` kalır; `provider_ref` = session id.
2. Ödeme tamamlanınca **webhook** (`admin/api/store_webhook.php`, herkese açık):
   `Stripe-Signature: t=...,v1=...` başlığı `HMAC-SHA256("{t}.{rawBody}", webhook_secret)`
   ile doğrulanır (300 sn tolerans); `checkout.session.completed` olayında sipariş
   `provider_ref` ya da `client_reference_id` ile bulunur ve `markPaid()` çağrılır.
   İmza hatalıysa 400; bilinmeyen olay 200 `handled:false`.
3. `StoreOrders::markPaid()` idempotent: sipariş `paid`, `paid_at` dolar; daha önce
   lisans yoksa ve `LicenseManager::signingKeySet()` doğruysa
   `LicenseManager::issue()` ile Ed25519 imzalı token üretilir (standart plan,
   365 gün, alan adı host'a bağlı), `licenses` kaydı oluşturulur ve token sipariş
   satırında şifreli saklanır. İmzalama anahtarı yoksa sipariş ödenmiş kalır,
   lisans üretilmez (admin anahtarı ekleyip yeniden onaylayabilir).

### Lisans imzalama gizli anahtarı

- Mağaza ayarlarındaki `signing_key` alanı (`store.php` action `config`):
  64 bayt Ed25519 secret (base64). `LicenseManager::saveSigningKey()` IntegrationVault
  secretbox ile şifreli saklar (`store_license_secret_enc`); API yalnız
  `signingKeySet()` bayrağını döndürür. Anahtar üretme: `php scripts/store-license-sign.php --gen`
  çıktısındaki `secret_key` (yalnız güvenli ortamda tutun).

## Satıcı portalı (`/admin/seller.php`)

- Bağımsız, sunucu taraflı hafif sayfa (`public/admin/seller.php` +
  `public/admin/seller.css` (`/admin/seller.css` rotası)); router `/admin/seller.php` yolunu login gibi
  host kontrolünden muaf sunar.
- E-posta + şifre girişi (IP başına 15 dk'da 10 deneme); oturumda `seller_id`.
  Kendi CSRF anahtarı formlarda `csrf` alanı olarak taşınır.
- Panel: özet kartları (ödenen sipariş, toplam satış, komisyon, hak ediş),
  katalogda `seller_slug` eşleşen **Ürünlerim**, `listForSeller()` ile **Satışlarım**
  (alıcı e-postaları maskeli: `a***@ornek.test`).

## Admin API'leri (admin yetkisi)

- `admin/api/sellers.php`: `GET` liste; `POST create|update|delete`
  (update: name/email/status/commission_rate/payout_note/password).
- `admin/api/store_orders.php`: `GET` özet + siparişler + sağlayıcılar +
  ücretli katalog paketleri + `signing_key_set`; `POST checkout|mark_paid`.
- `admin/api/store.php` `config`: `signing_key` (opsiyonel, boş gönderilince
  mevcut korunur) + GET `config.signing_key_set`.
- `admin/api/store_webhook.php`: Stripe webhook (imza doğrulamalı).
- `StoreOrders::summary($pdo, ?sellerSlug)`: paid sipariş sayısı/adet/tutar,
  komisyon (`amount * seller.commission_rate /100`), hak ediş (value - komisyon).
  Satıcıya ait olmayan (seller_slug boş) siparişlerde komisyon %0 sayılır.

## Panel ekranı

`/saticilar` (`sellers-page.tsx`): özet kartları, satıcı oluşturma/askıya alma/silme,
sipariş oluşturma (paket + alıcı + sağlayıcı), sipariş listesi ve bekleyen
siparişler için "Ödeme onayla". Satıcı portalı bağlantısı sağ üsttedir.

## Sıradaki adımlar

- Satıcı ürün gönderimi (ZIP yükleme + moderasyon) ve katalog yayını.
- Stripe dışı sağlayıcılar (Paddle, iyzico) ve iade/abonelik akışları.
- Satıcı hakediş ödeme takibi (payout dönemleri, faturalar).
