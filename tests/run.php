<?php
// MiniCMS çekirdek birim testleri. Çalıştır: php tests/run.php
declare(strict_types=1);
require dirname(__DIR__) . '/app/autoload.php';

$pass = 0;
$fail = 0;
function t(string $name, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "ok: $name\n";
    } else {
        $fail++;
        echo "HATA: $name\n";
    }
}

require __DIR__ . '/suites/01-core-theme-validation.php';
require __DIR__ . '/suites/02-content-mustache-renderer.php';
require __DIR__ . '/suites/03-publish-router-login.php';
require __DIR__ . '/suites/04-services-core.php';
require __DIR__ . '/suites/05-schema-settings-assets.php';
require __DIR__ . '/suites/06-router-ownership-integrity.php';
require __DIR__ . '/suites/07-preview-publish-parity.php';
require __DIR__ . '/suites/08-pagination-seo-schema.php';
require __DIR__ . '/suites/09-media-perf-font-css.php';
require __DIR__ . '/suites/10-robots-indexnow-contrast.php';
require __DIR__ . '/suites/11-links-plugins-updates.php';
require __DIR__ . '/suites/12-integrations-seo-score.php';
require __DIR__ . '/suites/13-geo-ai-perf.php';
require __DIR__ . '/suites/14-store-payments-sellers.php';
require __DIR__ . '/suites/15-fleet-contract-architecture.php';
require __DIR__ . '/suites/16-site-readiness.php';
require __DIR__ . '/suites/17-package-access.php';
require __DIR__ . '/suites/18-official-theme-gallery.php';
require __DIR__ . '/suites/19-e2e-quality-gates.php';
require __DIR__ . '/suites/20-operations.php';
require __DIR__ . '/suites/21-first-run-metrics.php';
require __DIR__ . '/suites/22-wordpress-wxr.php';
require __DIR__ . '/suites/23-theme-capture.php';
require __DIR__ . '/suites/24-theme-visual-diff.php';
require __DIR__ . '/suites/25-theme-page-asset-isolation.php';

echo "---\n$pass geçti, $fail hata\n";
exit($fail > 0 ? 1 : 0);
