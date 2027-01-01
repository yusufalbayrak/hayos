<?php
// Şube (locations) yoneticisi: şubeler birinci sınıf varlık.
// GET  -> {ok, locations:[{id,name,slug,street,locality,region,postal_code,
//          country,lat,lng,phone,email,opening_hours,is_primary,active,sort_order}]}
// POST {locations:[...]} -> dogrula + tabloyu degistir + siteyi yeniden uret.
// SchemaService her aktif şubeyi JSON-LD LocalBusiness dugumu olarak
// kurulusa (parentOrganization/department) baglar.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/SchemaService.php';

global $pdo;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $rows = [];
    try {
        $rows = $pdo->query(
            'SELECT id, name, slug, street, locality, region, postal_code, country, lat, lng, phone, email,'
            . ' opening_hours, is_primary, active, sort_order FROM locations'
            . ' ORDER BY is_primary DESC, sort_order ASC, id ASC'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }
    out(['ok' => true, 'locations' => array_values($rows)]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$list = $b['locations'] ?? null;
if (!is_array($list)) fail('invalid', 422, ['message' => 'locations dizisi zorunlu.']);
if (count($list) > 50) fail('too_many', 422, ['message' => 'At most 50 branches can be saved.']);

$clean = [];
$seenSlug = [];
foreach ($list as $row) {
    if (!is_array($row)) fail('invalid', 422);
    $name = mb_substr(trim((string)($row['name'] ?? '')), 0, 120);
    if ($name === '') fail('required', 422, ['message' => 'Branch name is required.']);
    $slug = strtolower(trim((string)($row['slug'] ?? '')));
    if ($slug === '') $slug = SchemaService::slugify($name);
    if ($slug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || mb_strlen($slug) > 120) {
        fail('slug', 422, ['message' => 'Invalid branch slug: ' . $slug]);
    }
    if (isset($seenSlug[$slug])) fail('duplicate', 422, ['message' => 'Duplicate branch slug: ' . $slug]);
    $seenSlug[$slug] = true;

    $country = strtoupper(trim((string)($row['country'] ?? '')));
    if ($country !== '' && !preg_match('/^[A-Z]{2}$/', $country)) fail('invalid_value', 422, ['field' => 'country']);
    $lat = trim((string)($row['lat'] ?? ''));
    $lng = trim((string)($row['lng'] ?? ''));
    if ($lat !== '' && SchemaService::decimalInRange($lat, -90.0, 90.0) === null) fail('invalid_value', 422, ['field' => 'lat']);
    if ($lng !== '' && SchemaService::decimalInRange($lng, -180.0, 180.0) === null) fail('invalid_value', 422, ['field' => 'lng']);
    $email = trim((string)($row['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email', 422, ['message' => 'Invalid branch e-mail.']);

    $clean[] = [
        'name' => $name,
        'slug' => $slug,
        'street' => mb_substr(trim((string)($row['street'] ?? '')), 0, 200),
        'locality' => mb_substr(trim((string)($row['locality'] ?? '')), 0, 120),
        'region' => mb_substr(trim((string)($row['region'] ?? '')), 0, 120),
        'postal_code' => mb_substr(trim((string)($row['postal_code'] ?? '')), 0, 20),
        'country' => $country,
        'lat' => $lat,
        'lng' => $lng,
        'phone' => mb_substr(trim((string)($row['phone'] ?? '')), 0, 40),
        'email' => mb_substr($email, 0, 160),
        'opening_hours' => mb_substr(trim((string)($row['opening_hours'] ?? $row['hours'] ?? '')), 0, 255),
        'is_primary' => !empty($row['is_primary']) ? 1 : 0,
        'active' => array_key_exists('active', $row) ? (!empty($row['active']) ? 1 : 0) : 1,
        'sort_order' => max(-9999, min(9999, (int)($row['sort_order'] ?? 0))),
    ];
}

try {
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM locations');
    $ins = $pdo->prepare(
        'INSERT INTO locations (name, slug, street, locality, region, postal_code, country, lat, lng, phone, email, opening_hours, is_primary, active, sort_order)'
        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($clean as $r) {
        $ins->execute([
            $r['name'], $r['slug'], $r['street'], $r['locality'], $r['region'], $r['postal_code'], $r['country'],
            $r['lat'], $r['lng'], $r['phone'], $r['email'], $r['opening_hours'], $r['is_primary'], $r['active'], $r['sort_order'],
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('locations save: ' . $e->getMessage());
    // Tablo yoksa (eski kurulum, migration çalışmamış) genel "store" mesajı
    // yerine nedeni söyle: kullanıcı ne yapacağını bilsin.
    if ($e instanceof PDOException && ($e->errorInfo[1] ?? 0) === 1146) {
        fail('store', 500, ['message' => 'Branches table is missing. Run the database update (admin/db/migrate.php).']);
    }
    fail('store', 500);
}
$publication = site_rebuild();
audit('locations_save', count($clean) . 'branch');
out_with_publication(['ok' => true, 'saved_count' => count($clean), 'locations' => $clean], $publication);
