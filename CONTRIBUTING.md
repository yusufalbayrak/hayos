# Contributing

- Work on the `product-core` branch; `main` never breaks the personal site.
- PHP 8.1+; no commit without green `php -l` and `npm run typecheck`.
- A schema change is a new migration file; `schema.sql` is the 1.0.0 baseline only and is never edited by hand.
- Do not commit personal brand or content; use `seed_demo.php` for demo data.
- Do not open a public issue for security findings; follow `SECURITY.md`.
