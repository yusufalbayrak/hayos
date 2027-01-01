# Üçüncü taraf lisans bildirimi (admin build)

| Paket | Lisans | Kullanım |
|---|---|---|
| React / React DOM | MIT | Admin uygulama çalışma zamanı |
| shadcn/ui + Radix UI | MIT | Erişilebilir bileşen kaynakları |
| Tailwind CSS | MIT | Derlenmiş admin stilleri |
| Lucide React | ISC | Build içine alınan ikonlar |
| TanStack Query / Table | MIT | Veri sorguları ve tablolar |
| React Hook Form / Zod | MIT | Form ve giriş doğrulaması |
| TypeScript / Vite / ESLint | Apache-2.0 / MIT | Yalnızca geliştirme ve CI |

Kesin sürümler `package-lock.json` içinde sabitlenir. CDN yoktur; tüm production
dosyaları `public/admin/assets/` altında self host edilir. Production hostingde
Node.js gerekmez.

## Resmi açık kaynak temalar

| Tema | Kaynak | Lisans | Kullanım |
|---|---|---|---|
| Clean Blog | Start Bootstrap (startbootstrap-clean-blog) | MIT, Copyright (c) 2013-2023 Start Bootstrap LLC | `examples/clean-blog`; lisans metni `LICENSE.txt` |
| Agency | Start Bootstrap (startbootstrap-agency) | MIT, Copyright (c) 2013-2023 Start Bootstrap LLC | `examples/agency`; lisans metni `LICENSE.txt` |
| Business Casual | Start Bootstrap (startbootstrap-business-casual) | MIT, Copyright (c) 2013-2023 Start Bootstrap LLC | `examples/business-casual`; lisans metni `LICENSE.txt` |

Temalar HayOS şablon sözleşmesine uyarlanmıştır (Mustache şablonları, bloklar, yerel WebP görseller, güvenli özel JS). Özgün lisans ve telif bildirimleri her tema klasöründeki `LICENSE.txt` dosyasında korunur.

## Modern açık kaynak temalar (galeri)

| Tema | Kaynak | Lisans | Kullanım |
|---|---|---|---|
| DevTools | SaaS Design (`hannah-wright/saas-landing-page-template`) | MIT, Copyright (c) 2026 SaaS Design | `examples/devtools`; lisans metni `LICENSE.txt` |
| Cocoon | templatedeck.com (`holger1411/cocoon-template`) | MIT, Copyright (c) 2026 Holger Könemann | `examples/cocoon`; lisans metni `LICENSE.txt` |
| AstroWind | onWidget / Arthelokyo (`arthelokyo/astrowind`) | MIT, Copyright (c) 2023 onWidget | `examples/astrowind`; lisans metni `LICENSE.txt` |

Bu temalar HayOS şablon sözleşmesine uyarlanmıştır; özgün lisans ve telif metinleri her tema klasöründe korunur.

## Novpix ve PaulleDemon modern tema koleksiyonu

| Kaynak | Lisans | Temalar |
|---|---|---|
| Novpix / ZumaTools (`Novpix/free-html-templates`) | MIT, Copyright (c) 2026 Novpix LLC (ZumaTools) | Pulse, Sprout, Ember & Olive, Meridian, Volt, Wildcard, Iris, SHIFT/26, Amelia & James, Mara Lind |
| PaulleDemon (`PaulleDemon/awesome-landing-pages`) | MIT, Copyright (c) 2024 Paul | Celestial, Law Group |

Özgün lisans metinleri her tema klasöründeki `LICENSE.txt` dosyasında korunur. Celestial temasında Bootstrap Icons (MIT) yerel dosyalardan sunulur.

## PaulleDemon ek modern temalar

| Kaynak | Lisans | Temalar |
|---|---|---|
| PaulleDemon (`PaulleDemon/awesome-landing-pages`) | MIT, Copyright (c) 2024 Paul | SaaS AI, SaaSy Dark, Brick Property, Bistro, Nutrio, Jr Dev, Project Africa, Chat Origin |

GSAP/Swiper gibi harici script bağımlılıkları bu kopyalarda statik HayOS davranışıyla değiştirilmiştir; Bootstrap Icons (MIT) yerel dosyalardan sunulur.
