# Satıcı Hakediş Takibi

Ödenmiş siparişlerden komisyon düşülmüş satıcı bakiyesi para birimi bazında
tutulur. Satıcı portalından talep edilir; admin "Ödendi" veya "Reddet" olarak
sonuçlandırır. Panel: **Sistem → Hakedişler** (`/hakedisler`, admin).

## Tablolar (migration 070)

- `seller_payouts`: payout_no (`HP<Ymd>-<6hex>` tekil), seller_slug, currency
  (`TRY|USD|EUR`), gross_cents, commission_cents, amount_cents (net), order_count,
  status (`requested|paid|rejected`), payout_ref, admin_note, requested_at,
  processed_at, created_at, updated_at. `ensure()` tabloyu idempotent oluşturur.
- `store_orders.payout_id` (INT NULL, index): hakedişe bağlanan siparişler.
  Migration 070 `ALTER TABLE` ile ekler; `SellerPayouts::ensure()` eski DB'ler için
  kolonu yoksa ekler.

## Bakiye hesabı (`SellerPayouts`)

- **Kullanılabilir**: `status='paid' AND payout_id IS NULL` siparişler; para
  birimi bazında `orders`, `gross_cents`, `commission_cents` (sipariş başına
  `round(amount * seller.commission_rate / 100)`), `net_cents`. Komisyon oranı
  satıcının güncel `commission_rate` değeridir.
- **Talep halinde**: `status='requested'` payoutların `amount_cents` toplamı.
- **Ödenen**: `status='paid'` payoutların toplamı.
- `balances($pdo,$slug,$rate)` üçünü döndürür; `sellerBalances($pdo)` tüm satıcılar
  için (admin ekranı); `totalsByCurrency` kullanılır.

## Talep akışı

- `SellerPayouts::request($pdo,$sellerSlug,$currency)` (transaction + `SELECT ... FOR UPDATE`):
  satıcının o para birimindeki uygun ödenmiş siparişlerini kilitler; yoksa
  `Bu para biriminde uygun hakediş bakiyesi yok.`; brüt/komisyon/net hesaplar,
  `seller_payouts` kaydı (`requested`) açar, siparişlerin `payout_id` alanını
  doldurur. Çift talep/çift kilitlenme engellenir.
- `markPaid($pdo,$id,$note='',$ref='')`: yalnız `requested`; `paid`, `processed_at`,
  `payout_ref` (<=120), `admin_note` (<=500).
- `reject($pdo,$id,$note)`: neden zorunlu (2-500); yalnız `requested`; siparişlerin
  `payout_id` alanını NULL yapar (bakiye tekrar kullanılabilir).
- `all()` admin listesi (satıcı adı join, sıralama requested→paid→rejected),
  `forSeller()`, `get()`, `stats()` (durum sayıları + bekleyen taleplerin para
  birimi toplamları).

## Satıcı portalı (`/admin/seller.php`)

- **Hakedişler** bölümü: para birimi tablosu (Kullanılabilir / Talep halinde /
  Ödenen), uygun para birimi varsa "Hakediş talep et" formu (`request_payout`,
  CSRF, başarıda `?hakedis=ok` flash), talep geçmişi tablosu (talep no, tutar,
  durum rozeti, tarih, ödeme ref., not). Durum eşlemesi: requested→pending rozeti
  "Talep edildi", paid→approved "Ödendi", rejected→"Reddedildi".

## Admin API + panel

- `admin/api/payouts.php` + `public/admin/api/payouts.php` köprüsü:
  `GET` → `{payouts, balances, stats}`; `POST {action:"mark_paid", id, note?, ref?}`
  ve `{action:"reject", id, note}`; `audit('payout_paid'|'payout_reject')`.
- `/hakedisler` (`payouts-page.tsx`): bekleyen/ödenen/reddedilen kartları,
  satıcı bakiyeleri (kullanılabilir/talep/ödenen), talep kartları (ref + not
  alanları, "Ödendi işaretle", "Reddet" — not zorunlu).
- Modül: `payouts` "Hakedişler", Wallet ikonu, sort 17, admin.

## Test notları

- Unit: iki satıcı + çok para birimli siparişler (paid/pending), komisyon
  başına yuvarlama, `availableByCurrency` (pending ve başka satıcı hariç),
  `request` kilidi + ikinci talep reddi, `mark_paid` (tekrar imkânsız),
  `reject` not zorunlu + siparişlerin serbest kalması + yeniden talep,
  `balances/forSeller/stats`, wiring.
- Canlı tur: migrate 070, build; geçici admin + satıcı; katalog önbelleği +
  imzalama anahtarı ile `test` checkout (paid + lisans); satıcı portalında
  hakediş bakiyesi (komisyon sonrası); `request_payout` formu; admin
  `/admin/api/payouts.php` GET/Mark paid; portalda "Ödendi"; temizlik.
