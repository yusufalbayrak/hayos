# HayOS

An open source mini CMS for a single site with a single admin, built to run on shared hosting (PHP 8.1+ and MySQL/MariaDB). It publishes static HTML: visitor pages load without PHP or a database.

Website: https://yusufalbayrak.dev · Languages: [English](README.md) · [Türkçe](README.tr.md)

![HayOS](docs/social-preview.jpg)

## Promise

Download from GitHub, run the installer, get a working CMS. Upload an HTML/CSS/JS site you built with any AI tool as a ZIP, preview it, activate it, and roll back to the previous theme in one click if something goes wrong.

## Scope

The core product is single site management, static publishing, a safe theme pipeline, SEO/GEO and backup/restore. The extended product branch adds:

- **Store:** local catalog, license keys, Stripe checkout, seller portal, product moderation and seller payouts.
- **Fleet:** manage several HayOS sites from one panel, bulk operations and scheduled tasks.
- **Plugins/integrations:** manifest based local plugins (disabled by default), webhooks and an integration vault.
- **Theme PHP engine:** only when `engine=php`, `php_enabled:true` and `features.theme_php` are enabled; Mustache is the default safe engine.

The detailed scope matrix lives in `docs/PRODUCT.md`. Multi tenant SaaS, enterprise CRM and a general purpose CMS race are still not product goals.

## Highlights

![HayOS admin dashboard](docs/screenshots/01-dashboard.png)

- **Static HTML output**: pages, posts and the home page are published as static files by `ThemePublisher`; visitors never hit PHP or the database.
- **Themes from any AI tool**: copy the AI prompt, drop the ZIP in the panel → `theme.json` contract validation → desktop/tablet/mobile preview → activate. 23 MIT licensed starter themes included.
- **Atomic publish + one click rollback** to the previous theme.
- **SEO/GEO built in**: sitemap, robots.txt, structured data, canonical, redirects, SEO score gate, `llms.txt`, IndexNow and Search Console, plus a GEO engine that measures AI assistant visibility.
- **Performance gate**: Core Web Vitals, CSS/font/image optimisation and a report before publish (warn/strict).
- **Backup/restore, import and updates** from the panel.
- **Optional modules**: Store (catalog, license keys, Stripe checkout, seller portal), Fleet (multi site agent, bulk ops, scheduled tasks), plugins/integrations (manifest based, off by default).
- **Security model**: CSRF protected admin API, strict theme validation, previews isolated from the admin origin, PHP in themes off unless `features.theme_php` is enabled.
- **Tested in CI**: 1,266 unit tests, fresh install smoke (72 migrations), publish/rollback smoke, preview isolation and E2E flows. No Composer packages at runtime: it runs on plain shared hosting.

## Screenshots

![Post editor](docs/screenshots/02-post-editor.png)
![Posts list](docs/screenshots/03-posts.png)
![Site setup](docs/screenshots/04-settings.png)
![SEO dashboard](docs/screenshots/06-seo-dashboard.png)
![Theme gallery](docs/screenshots/07-themes.png)
![System status](docs/screenshots/08-system.png)

More in `docs/screenshots/`: dashboard, post editor, posts list, site setup, media library, SEO dashboard, theme gallery, system status, SEO audit, GEO tracking and integrations.

## Fresh install

```bash
unzip hayos-v*.zip -d /var/www/hayos
# create an empty MariaDB database, then:
open https://your-site/admin/install.php
```

1. Unzip the release into the app directory; point the domain's DocumentRoot to the `public/` folder in it.
2. Open `https://your-site/admin/install.php`.
3. If the environment checks are green, enter the database, admin and brand details.
4. Log in at `/admin/login.php`.
5. Optional demo data: `php admin/db/seed_demo.php`.

Installer: base schema (`database/schema-1.0.0.sql`) plus every migration (`database/migrations`, in order). Running again does not wipe data; an interrupted run reports `ERR_INSTALL_FAILED`.

## Preparing and uploading a theme

1. Copy the AI prompt: panel **Themes → AI Prompts** (source: `docs/AI-THEME-GUIDE.md`; public endpoints: `/theme-contract.json`, `/llms.txt`, `/theme-example.zip`).
2. In another AI tool, generate a zipable folder (`theme.json` + `index.html` + `posts.html` + `post.html` + `404.html` + `blocks/` + `assets/`; `preview.png` is optional). Ready made starter: `examples/theme-author-starter/`.
3. Panel **Themes**: drag and drop the ZIP (max 10 MB) → manifest/validation report → desktop/tablet/mobile and template preview → **Activate**.
4. If something breaks, **Roll back to previous theme** (one click).
5. The safe starter theme used at install time is `examples/minimal-theme/`; read `docs/theme-contract.json` and `docs/THEMES.md` together. The seller portal's **Theme Author Guide** points to the same sources.

Security model: theme files are untrusted input; PHP runs only with `engine=php` + `php_enabled:true` + `features.theme_php`; previews are isolated from the admin origin; live JS usage is declared in the manifest via `scripts_enabled`.

## Commands

- `php admin/db/migrate.php`, `php admin/lib/publish-site.php`, `php tests/run.php`, `php admin/lib/publish-due.php`
- Admin build: `npm ci && npm run typecheck && npm run lint && npm run build:admin` (single source `src/` React+TypeScript → hashed manifest in `public/admin/assets/`, self hosted)
- Scheduled publishing cron (every minute): `php admin/lib/publish-due.php`
- Admin recovery: `php app/recover.php --user=USER --password=«redacted-secret» [--disable-2fa]`

## Layout

- `app/` PSR 4 core (Controllers, Services, Repositories, Security, Support, Config, DB, Http, Theme)
- `config/defaults.php` product contract
- `database/` single source of migrations
- `examples/minimal-theme/` safe starter theme copied and published during install
- `storage/` output and working area (uploads, backups, cache, logs, themes, releases)
- `public/` single canonical document root (`public/admin/` immutable panel, `public/site/` atomic theme output)
- `src/` React+TypeScript panel source (Vite+Tailwind+shadcn/ui, self hosted build → `public/admin/assets/`)
- `admin/api/` panel API endpoints (session+CSRF), `app/` PSR 4 core
- `admin/lib/ThemePublisher.php` + `admin/lib/ThemePublisher/*Trait.php` (publish pipeline) and `admin/lib/ThemeValidator.php` + `admin/lib/ThemeValidator/*Trait.php` (theme security validation) are thin entry classes over trait groups.

## Creating a release

```bash
git tag v1.1.0 && git push origin v1.1.0
# .github/workflows/release.yml builds only the runtime files + SHA 256
```

The CMS uses no third party PHP packages at runtime; it ships its own PSR 4 autoloader. `vendor/` is added to neither the source repo nor the release ZIP.

## Docs

- `CHANGELOG.md`, `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `LICENSE` (MIT)
- `docs/PRODUCT.md`, `docs/INSTALL.md`, `docs/HOSTING.md`, `docs/THEMES.md`, `docs/AI-THEME-GUIDE.md`, `docs/theme-contract.json`, `docs/llms.txt`, `docs/adr/`

> Most documents under `docs/` are currently in Turkish; English translations are in progress.
