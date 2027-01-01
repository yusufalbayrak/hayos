<?php
// Publish/rollback smoke: CI + yerel uyumlu. DB baglantisi PANEL_DB_* env'den
// (yoksa yerel varsayilan: 127.0.0.1/hayos_fresh/root/bos parola).
$ROOT = dirname(__DIR__);
require $ROOT . "/app/autoload.php";
require $ROOT . "/app/Support/Content.php";
require $ROOT . "/admin/lib/ThemeValidator.php";
require $ROOT . "/admin/lib/ThemeRenderer.php";
require $ROOT . "/admin/lib/ThemeRepository.php";
require $ROOT . "/admin/lib/ThemePublisher.php";
require $ROOT . "/admin/lib/ThemeRollbackService.php";
$dbHost = getenv('PANEL_DB_HOST') ?: '127.0.0.1';
$dbName = getenv('PANEL_DB_NAME') ?: 'hayos_fresh';
$dbUser = getenv('PANEL_DB_USER') ?: 'root';
$dbPass = getenv('PANEL_DB_PASS') !== false ? (string)getenv('PANEL_DB_PASS') : '';
$pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
// temizle
$pdo->exec("DELETE FROM theme_releases WHERE slug IN ('minimal-theme','rollback-a','rollback-b')");
$pdo->exec("DELETE FROM themes WHERE slug IN ('minimal-theme','rollback-a','rollback-b')");
$pdo->exec("DELETE FROM settings WHERE k='previous_theme'");
$themesDir="/tmp/hayos-rb-themes"; $relDir="/tmp/hayos-rb-releases"; $pubDir="/tmp/hayos-rb-public";
exec("rm -rf ".escapeshellarg($themesDir)." ".escapeshellarg($relDir)." ".escapeshellarg($pubDir));
foreach ([$themesDir,$relDir,$pubDir] as $d) mkdir($d,0755,true);
function mkTheme(PDO $pdo, string $dir, string $slug, string $ver, string $label): string {
  global $ROOT;
  $td = "$dir/{$slug}_{$ver}"; mkdir($td,0755,true);
  exec("cp -r " . escapeshellarg($ROOT . "/examples/minimal-theme/.") . " " . escapeshellarg($td . "/"));
  file_put_contents("$td/index.html", str_replace("{{ site.name }}", "$label - {{ site.name }}", file_get_contents($ROOT . "/examples/minimal-theme/index.html")));
  $mf = json_decode(file_get_contents("$td/theme.json"), true); $mf["slug"]=$slug; $mf["version"]=$ver; $mf["name"]=$label;
  file_put_contents("$td/theme.json", json_encode($mf));
  $repo = new ThemeRepository($pdo, $dir);
  $repo->create(["slug"=>$slug,"name"=>$label,"version"=>$ver,"author"=>"","description"=>"","manifest"=>$mf,"storage_path"=>$td,"checksum"=>"x","status"=>"installed"]);
  return $td;
}
$repo = new ThemeRepository($pdo, $themesDir);
$tdA = mkTheme($pdo,$themesDir,"rollback-a","1.0.0","Tema A");
$tdB = mkTheme($pdo,$themesDir,"rollback-b","1.0.0","Tema B");
$pub = new ThemePublisher($pdo,$pubDir,$relDir,new ThemeRenderer($tdA),$repo);
$rA = $pub->publish("rollback-a","1.0.0");
echo "PUB-A: ".($rA["ok"]?"OK":"FAIL ".$rA["message"])."\n";
echo "  public marker: ".(str_contains(file_get_contents("$pubDir/site/index.html"),"Tema A")?"A-AKTIF":"??")."\n";
file_put_contents("$pubDir/site/sentinel.txt","canli");
// bozuk B denemesi: canli korunmali
file_put_contents("$tdB/index.html","{{#unclosed");
$pubB = new ThemePublisher($pdo,$pubDir,$relDir,new ThemeRenderer($tdB),$repo);
$rBb = $pubB->publish("rollback-b","1.0.0");
echo "PUB-B-BOZUK: ".($rBb["ok"]?"KABUL(YANLIS)":"RET(DOGRU)")." sentinel=".file_get_contents("$pubDir/site/sentinel.txt")."\n";
// B duzelt + publish
exec("cp " . escapeshellarg($ROOT . "/examples/minimal-theme/index.html") . " " . escapeshellarg("$tdB/index.html"));
file_put_contents("$tdB/index.html", str_replace("{{ site.name }}", "Tema B - {{ site.name }}", file_get_contents("$tdB/index.html")));
$pdo->exec("DELETE FROM theme_releases WHERE slug='rollback-b' AND status='failed'");
$rB = $pubB->publish("rollback-b","1.0.0");
echo "PUB-B: ".($rB["ok"]?"OK":"FAIL ".$rB["message"])."\n";
echo "  public marker: ".(str_contains(file_get_contents("$pubDir/site/index.html"),"Tema B")?"B-AKTIF":"??")."\n";
$rb = new ThemeRollbackService($pdo,$pubDir,$relDir,$repo);
$rr = $rb->rollback();
echo "ROLLBACK: ".($rr["ok"]?"OK slug=".$rr["slug"]." ver=".$rr["version"]:"FAIL ".($rr["error"]??"")." ".$rr["message"])."\n";
echo "  public marker: ".(str_contains(file_get_contents("$pubDir/site/index.html"),"Tema A")?"A-GERI-DONDU (DOGRU)":"??")."\n";
echo "  releases>=3 korundu mu: ".count(glob("$relDir/release_*"))." klasor\n";
@mkdir("$pubDir/admin", 0755, true);
file_put_contents("$pubDir/admin/sentinel-admin.txt", "admin-korunur");
file_put_contents("$pubDir/index.php", "<?php // admin giris korunur");
$pubC = new ThemePublisher($pdo,$pubDir,$relDir,new ThemeRenderer($tdB),$repo);
$rC = $pubC->publish("rollback-b","1.0.0");
echo "ADMIN-KORUMA: ".(is_file("$pubDir/admin/sentinel-admin.txt") && is_file("$pubDir/index.php") ? "OK (admin+index.php korundu)" : "HATA (admin dosyasi silindi)")."\n";
echo "SITE-YAZILDI: ".(is_file("$pubDir/site/index.html") ? "OK" : "HATA")."\n";
