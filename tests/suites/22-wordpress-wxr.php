<?php
declare(strict_types=1);

use MiniCms\Services\TransferService;
use MiniCms\Services\WordPressWxrImporter;

$__wxr = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0"
 xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/"
 xmlns:content="http://purl.org/rss/1.0/modules/content/"
 xmlns:wp="http://wordpress.org/export/1.2/">
<channel>
  <title>Eski Site</title>
  <link>https://old.example.com</link>
  <wp:wxr_version>1.2</wp:wxr_version>
  <wp:base_site_url>https://old.example.com</wp:base_site_url>
  <wp:author>
    <wp:author_id>1</wp:author_id>
    <wp:author_login>testuser</wp:author_login>
    <wp:author_email>test@example.com</wp:author_email>
  </wp:author>
  <wp:term>
    <wp:term_id>7</wp:term_id>
    <wp:term_taxonomy>nav_menu</wp:term_taxonomy>
    <wp:term_slug>primary-menu</wp:term_slug>
    <wp:term_name><![CDATA[Primary Menu]]></wp:term_name>
  </wp:term>
  <item>
    <title>Merhaba Dünya</title>
    <link>https://old.example.com/merhaba-dunya/</link>
    <guid isPermaLink="false">https://old.example.com/?p=10</guid>
    <category domain="category" nicename="seo"><![CDATA[SEO]]></category>
    <excerpt:encoded><![CDATA[Kısa özet]]></excerpt:encoded>
    <content:encoded><![CDATA[<p>İçerik <a href="https://old.example.com/hakkimizda/">hakkımızda</a></p><script>evil()</script><img src="https://old.example.com/wp-content/uploads/a.jpg" alt="A">]]></content:encoded>
    <wp:post_id>10</wp:post_id>
    <wp:post_date>2025-01-02 10:00:00</wp:post_date>
    <wp:post_modified>2025-01-03 11:00:00</wp:post_modified>
    <wp:post_name>merhaba-dunya</wp:post_name>
    <wp:status>publish</wp:status>
    <wp:post_type>post</wp:post_type>
    <wp:comment>
      <wp:comment_id>101</wp:comment_id>
      <wp:comment_author><![CDATA[Ayşe]]></wp:comment_author>
      <wp:comment_author_email>ayse@example.com</wp:comment_author_email>
      <wp:comment_date>2025-01-02 11:00:00</wp:comment_date>
      <wp:comment_content><![CDATA[Güzel yazı <a href="https://example.com">link</a>]]></wp:comment_content>
      <wp:comment_approved>1</wp:comment_approved>
      <wp:comment_parent>0</wp:comment_parent>
    </wp:comment>
    <wp:comment>
      <wp:comment_id>102</wp:comment_id>
      <wp:comment_author><![CDATA[Mehmet]]></wp:comment_author>
      <wp:comment_author_email>mehmet@example.com</wp:comment_author_email>
      <wp:comment_date>2025-01-02 12:00:00</wp:comment_date>
      <wp:comment_content><![CDATA[Bekleyen yorum]]></wp:comment_content>
      <wp:comment_approved>0</wp:comment_approved>
      <wp:comment_parent>101</wp:comment_parent>
    </wp:comment>
  </item>
  <item>
    <title>Hakkımızda</title>
    <link>https://old.example.com/hakkimizda/</link>
    <content:encoded><![CDATA[<p>Sayfa içeriği</p>]]></content:encoded>
    <wp:post_id>11</wp:post_id>
    <wp:post_date>2025-01-01 09:00:00</wp:post_date>
    <wp:post_name>hakkimizda</wp:post_name>
    <wp:status>publish</wp:status>
    <wp:post_type>page</wp:post_type>
  </item>
  <item>
    <title>Taslak Yazı</title>
    <wp:post_id>12</wp:post_id>
    <wp:post_name>taslak-yazi</wp:post_name>
    <wp:status>draft</wp:status>
    <wp:post_type>post</wp:post_type>
  </item>
  <item>
    <title>Ürün</title>
    <wp:post_id>13</wp:post_id>
    <wp:post_name>urun</wp:post_name>
    <wp:status>publish</wp:status>
    <wp:post_type>product</wp:post_type>
  </item>
  <item>
    <title>A</title>
    <wp:post_id>14</wp:post_id>
    <wp:post_type>attachment</wp:post_type>
    <wp:status>inherit</wp:status>
    <wp:attachment_url>https://old.example.com/wp-content/uploads/a.jpg</wp:attachment_url>
  </item>
  <item>
    <title>Çağrı Şölen</title>
    <wp:post_id>15</wp:post_id>
    <wp:post_name></wp:post_name>
    <wp:status>publish</wp:status>
    <wp:post_type>post</wp:post_type>
    <content:encoded><![CDATA[<p>Test</p>]]></content:encoded>
  </item>
  <item>
    <title></title>
    <wp:post_id>50</wp:post_id>
    <wp:menu_order>1</wp:menu_order>
    <wp:status>publish</wp:status>
    <wp:post_type>nav_menu_item</wp:post_type>
    <category domain="nav_menu" nicename="primary-menu"><![CDATA[Primary Menu]]></category>
    <wp:postmeta><wp:meta_key>_menu_item_type</wp:meta_key><wp:meta_value><![CDATA[post_type]]></wp:meta_value></wp:postmeta>
    <wp:postmeta><wp:meta_key>_menu_item_object</wp:meta_key><wp:meta_value><![CDATA[page]]></wp:meta_value></wp:postmeta>
    <wp:postmeta><wp:meta_key>_menu_item_object_id</wp:meta_key><wp:meta_value><![CDATA[11]]></wp:meta_value></wp:postmeta>
    <wp:postmeta><wp:meta_key>_menu_item_menu_item_parent</wp:meta_key><wp:meta_value><![CDATA[0]]></wp:meta_value></wp:postmeta>
  </item>
</channel>
</rss>
XML;

t('wxr: format algilanir', WordPressWxrImporter::isWxr($__wxr));
t('wxr: JSON format algilanmaz', !WordPressWxrImporter::isWxr('{"format":"hayos-transfer"}'));

$data = WordPressWxrImporter::toTransfer($__wxr);
t('wxr: transfer formati ve surumu', ($data['format'] ?? '') === 'hayos-transfer' && (int)($data['version'] ?? 0) === 1);
t('wxr: 3 yazi + 1 sayfa', count($data['tables']['posts'] ?? []) === 3 && count($data['tables']['pages'] ?? []) === 1);
$p1 = $data['tables']['posts'][0] ?? [];
t('wxr: yazi alanlari ve tarih', ($p1['slug'] ?? '') === 'merhaba-dunya' && ($p1['title'] ?? '') === 'Merhaba Dünya' && ($p1['status'] ?? '') === 'published' && ($p1['category'] ?? '') === 'SEO' && str_starts_with((string)($p1['published_at'] ?? ''), '2025-01-02'));
t('wxr: ic baglanti yeni slug adresine cevrildi', str_contains((string)($p1['body'] ?? ''), 'href="/hakkimizda"'));
t('wxr: script temizlendi', !str_contains((string)($p1['body'] ?? ''), '<script'));
t('wxr: dis gorsel korunur (resolver yok)', str_contains((string)($p1['body'] ?? ''), 'src="https://old.example.com/wp-content/uploads/a.jpg"'));
t('wxr: taslak yazi draft olur', (($data['tables']['posts'][1]['status'] ?? '') === 'draft'));
t('wxr: turkce baslik sluglanir', (($data['tables']['posts'][2]['slug'] ?? '') === 'cagri-solen'));
t('wxr: kategori olusturulur', count($data['tables']['categories'] ?? []) === 1 && ($data['tables']['categories'][0]['slug'] ?? '') === 'seo');
t('wxr: desteklenmeyen post tipi uyarilir', implode(' ', $data['notes']['warnings'] ?? []) !== '' && str_contains(implode(' ', $data['notes']['warnings'] ?? []), 'product'));
t('wxr: transfer dogrulamasi gecer', TransferService::validate($data) === []);
t('wxr: kullanici tasinir', count($data['tables']['authors'] ?? []) === 1 && ($data['tables']['authors'][0]['username'] ?? '') === 'testuser' && ($data['tables']['authors'][0]['role'] ?? '') === 'author');
t('wxr: yorumlar tasinir', count($data['tables']['comments'] ?? []) === 2 && ($data['tables']['comments'][0]['status'] ?? '') === 'onayli' && ($data['tables']['comments'][1]['status'] ?? '') === 'bekliyor');
t('wxr: yorum html temizlenir', !str_contains((string)($data['tables']['comments'][0]['body'] ?? ''), '<a'));
t('wxr: kullanici sifre uyarisi', str_contains(implode(' ', $data['notes']['warnings'] ?? []), 'password'));
t('wxr: menu ve menu ogeleri tasinir', count($data['tables']['menus'] ?? []) === 1 && count($data['tables']['menu_items'] ?? []) === 1);
t('wxr: menu ogesi sayfa basligi ve temiz url alir', ($data['tables']['menu_items'][0]['label'] ?? '') === 'Hakkımızda' && ($data['tables']['menu_items'][0]['url'] ?? '') === '/hakkimizda');

$resolved = WordPressWxrImporter::toTransfer($__wxr, static function (string $url, string $alt): array {
    return [
        'url' => '/uploads/a.jpg',
        'row' => ['filename' => 'a.jpg', 'orig_name' => 'a.jpg', 'mime' => 'image/jpeg', 'size_kb' => 1, 'width' => 10, 'height' => 10, 'alt' => $alt],
    ];
});
$rp = $resolved['tables']['posts'][0] ?? [];
t('wxr: resolver gorseli lokale cevirir', str_contains((string)($rp['body'] ?? ''), 'src="/uploads/a.jpg"') && count($resolved['tables']['media'] ?? []) === 1);
t('wxr: media kaydi eklenir', ($resolved['tables']['media'][0]['filename'] ?? '') === 'a.jpg');

try {
    WordPressWxrImporter::toTransfer('<rss><bozuk');
    t('wxr: bozuk xml reddedilir', false);
} catch (RuntimeException $e) {
    t('wxr: bozuk xml reddedilir', true);
}

$__extImg = '<p><img src="https://cdn.example.com/x.jpg" alt="X"></p>';
t('clean_body: dis gorsel varsayilan kaldirilir', !str_contains(clean_body($__extImg), 'src='));
t('clean_body: import icin dis gorsel opsiyonla korunur', str_contains(clean_body($__extImg, true), 'src="https://cdn.example.com/x.jpg"'));
$__cls = '<h1 class="uagb-ifb-title">Başlık</h1><p class="lead">Metin</p>';
t('clean_body: tasarim siniflari varsayilan korunmaz', !str_contains(clean_body($__cls), 'class='));
t('clean_body: goc icin class ozniteligi korunur', str_contains(clean_body($__cls, false, true), 'class="uagb-ifb-title"') && str_contains(clean_body($__cls, false, true), 'class="lead"'));

$__tmpUploads = sys_get_temp_dir() . '/hayos-wxr-test-' . bin2hex(random_bytes(4));
@mkdir($__tmpUploads, 0755, true);
$__resolver = WordPressWxrImporter::mediaResolver($__tmpUploads);
try { $__resolver('http://127.0.0.1/x.jpg', 'x'); t('wxr media: private host reddedilir', false); } catch (RuntimeException $e) { t('wxr media: private host reddedilir', true); }
try { $__resolver('https://example.com/x.svg', 'x'); t('wxr media: desteklenmeyen uzanti reddedilir', false); } catch (RuntimeException $e) { t('wxr media: desteklenmeyen uzanti reddedilir', true); }
@rmdir($__tmpUploads);
