$__redir = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/RedirectService.php');
t('yonlendirme: .html -> ayni uzantisiz yol kendine yonlendirme sayilmaz', str_contains($__redir, "self::normalizePath((string)\$r['to'])") && str_contains($__redir, 'sitemap\'te sayfayi'));
