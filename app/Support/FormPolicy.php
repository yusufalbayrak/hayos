<?php
// Form action allowlist: TEK KAYNAK. Tüketiciler: app/Support/Content.php
// (kayıt temizliği), admin/lib/ThemeValidator.php (yükleme doğrulaması).
// Yeni çekirdek uç eklenirse sadece buraya eklenir.
declare(strict_types=1);

namespace MiniCms\Support;

final class FormPolicy
{
    /** @var string[] */
    private const ALLOWED = ['/api/contact', '/api/subscribe', '/api/comments'];

    /** @return string[] */
    public static function allowed(): array
    {
        return self::ALLOWED;
    }

    public static function allows(string $action): bool
    {
        return in_array(trim($action), self::ALLOWED, true);
    }

    public static function pattern(): string
    {
        return '/\baction\s*=\s*["\']\/(?:api\/contact|api\/subscribe|api\/comments)["\']/i';
    }
}
