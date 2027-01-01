# Kapsam genişlemesi ve tema PHP motoru

## Bağlam

İlk sürüm sözü tek site, statik yayın ve güvenli tema hattıydı; ödeme, pazaryeri ve çoklu site kapsam dışı bırakılmıştı. `product-core` dalında ürün; mağaza/satıcı/hakediş, Fleet, yerel eklenti altyapısı ve AI tema sözleşmesiyle genişledi. Ayrıca tema motoru `mustache` yanında `raw` ve koşullu `php` desteği kazandı.

## Karar

1. Çekirdek güven modeli korunur: tema dosyaları güvenilmeyen girdidir; Mustache varsayılandır, önizleme izoledir, yayın `public/site` altına atomiktir.
2. `php` motoru yalnızca üç koşul birlikte açıkken kabul edilir: manifestte `engine=php`, `php_enabled=true` ve gizli yapılandırmada `features.theme_php=true`. Bu, yönetici tarafından bilinçli verilen bir güven kararıdır.
3. Mağaza, Fleet ve eklenti modülleri çekirdek yayın hattını değiştirmez; ayrı modül ve feature flag'lerle çalışır. Yerel eklentiler de varsayılan kapalıdır (`features.plugins=false`).
4. Ürün anlatısı tek yerde tutulur: `docs/PRODUCT.md` kapsam matrisi ve hedef kullanıcıyı; `docs/theme-contract.json` tema sözleşmesini tanımlar. README yalnızca özet verir.
5. Release artefaktı `tests/release-smoke.php` ile doğrulanır; yeni örnek tema, sözleşme dosyaları ve üretim scripti paket dışında bırakılamaz.

## Sonuç

Kod, doküman ve release paketi aynı kapsamı anlatır. Gelecekte yeni bir modül veya motor eklenirse `docs/PRODUCT.md`, `README.md`, `tests/release-smoke.php` ve CI birlikte güncellenir.
