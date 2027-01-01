<?php
declare(strict_types=1);

namespace MiniCms\Http;

final class Response
{
    public static function json(mixed $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * fail() mesajlari insan diline cevrilir.
     *
     * ONCEKI HAL: fail() yalnizca {"ok":false,"error":"required"} donduruyordu.
     * Panel de "message" olmadiginda jenerik "İşlem tamamlanamadı" gostermesi
     * gerekirdi, yani kullanicinin tasadugu hata (eksik alan, yanlis uzunluk,
     * kota dolmasi) ekranda hiç gorunmuyordu. Bu yuzden parola degistirme ve
     * kurulum gibi akislar "sessizce calismiyor" hissediliyordu.
     *
     * - $extra['message'] verilmis ise O kazanir (alan bazli ayrintili mesajlar).
     * - Yoksa kod haritasindan secilir; haritada yoksa kod ekrana basilir
     *   (destek gorusunde "hangi hata" sorusunu hemen kapatir).
     * - Dil Accept-Language'den secilir; frontend degismeden calisir.
     *
     * @var array<string, array{tr:string,en:string}>
     */
    private const MESSAGES = [
        'method'          => ['tr' => 'Bu istek yontemi bu adresde desteklenmiyor.', 'en' => 'This HTTP method is not supported here.'],
        'required'        => ['tr' => 'Zorunlu alanlar eksik. İsaretli alanlari doldurun.', 'en' => 'Required fields are missing.'],
        'notfound'        => ['tr' => 'Kayit bulunamadi. Silinmis veya adresi degismis olabilir.', 'en' => 'Record not found.'],
        'not_found'       => ['tr' => 'Kayit bulunamadi.', 'en' => 'Record not found.'],
        'store'           => ['tr' => 'Kaydedilemedi. Veritabani yazma hatasi.', 'en' => 'Could not save (database write error).'],
        'write_failed'    => ['tr' => 'Dosya yazilamadi. Sunucuda yazma izni yok.', 'en' => 'Could not write file (check permissions).'],
        'id'              => ['tr' => 'Gecersiz kayit numarasi.', 'en' => 'Invalid record id.'],
        'slug_taken'      => ['tr' => 'Bu adres (slug) baska kayit tarafindan kullaniliyor.', 'en' => 'That slug is already in use.'],
        'invalid'         => ['tr' => 'Gonderilen deger gecersiz.', 'en' => 'Invalid value.'],
        'invalid_value'   => ['tr' => 'Gecersiz deger.', 'en' => 'Invalid value.'],
        'invalid_field'   => ['tr' => 'Gecersiz alan.', 'en' => 'Invalid field.'],
        'action'          => ['tr' => 'Bilinmeyen islem.', 'en' => 'Unknown action.'],
        'parent'          => ['tr' => 'Ust kayit gecersiz.', 'en' => 'Invalid parent.'],
        'forbidden'       => ['tr' => 'Bu islem icin yetkiniz yok.', 'en' => 'You do not have permission for this.'],
        'too_long'        => ['tr' => 'Metin cok uzun. Siniri kisa bir metne dusurun.', 'en' => 'Text is too long.'],
        'too_large'       => ['tr' => 'Dosya cok buyuk. Sinirin altinda bir dosya secin.', 'en' => 'File is too large.'],
        'status'          => ['tr' => 'Gecersiz durum degeri.', 'en' => 'Invalid status.'],
        'auth'            => ['tr' => 'Oturumunuz sona erdi. Yeniden giris yapin.', 'en' => 'Your session has expired.'],
        'token'           => ['tr' => 'Güvenlik jetonu gecersiz veya suresi dolmus.', 'en' => 'Security token is invalid or expired.'],
        'csrf'            => ['tr' => 'Sayfayi yenileyip tekrar deneyin (guvenlik jetonu eslesmedi).', 'en' => 'Reload the page and try again (CSRF mismatch).'],
        'rate_limit'      => ['tr' => 'Cok fazla deneme oldu. Bir kac dakika sonra tekrar deneyin.', 'en' => 'Too many attempts. Try again in a few minutes.'],
        'locked'          => ['tr' => 'Güvenlik sebebiyle giris geçici olarak kilitli. Bir kac dakika sonra tekrar deneyin.', 'en' => 'Sign-in is temporarily locked for security. Try again shortly.'],
        'no_active_theme' => ['tr' => 'Aktif tema yok. Once bir tema yukleyip aktif edin.', 'en' => 'No active theme. Upload and activate one first.'],
        'theme_missing'   => ['tr' => 'Tema bulunamadi.', 'en' => 'Theme not found.'],
        'email'           => ['tr' => 'E-posta adresi gecersiz.', 'en' => 'Invalid email address.'],
        'url'             => ['tr' => 'Adres (URL) gecersiz.', 'en' => 'Invalid URL.'],
        'weak'            => ['tr' => 'Parola cok zayıf. En az 12 karakter kullanin.', 'en' => 'Password is too weak (12+ characters).'],
        'totp'            => ['tr' => 'Dogrulama kodu gecersiz.', 'en' => 'Invalid verification code.'],
        'role'            => ['tr' => 'Gecersiz rol.', 'en' => 'Invalid role.'],
        'per_page'        => ['tr' => 'Sayfa basina gosterim degeri gecersiz.', 'en' => 'Invalid page size.'],
        'scheduled_at'    => ['tr' => 'Zamanlanmis tarih gecersiz.', 'en' => 'Invalid schedule date.'],
        'invalid_to'      => ['tr' => 'Yonlendirme hedefi gecersiz.', 'en' => 'Invalid redirect target.'],
        'invalid_from'    => ['tr' => 'Yonlendirme kaynagi gecersiz.', 'en' => 'Invalid redirect source.'],
        'duplicate'       => ['tr' => 'Ayni kayit zaten var.', 'en' => 'Duplicate entry.'],
        'too_many'        => ['tr' => 'Kayit sayisi ust siniri asmisti.', 'en' => 'Too many entries.'],
        'self_lock'       => ['tr' => 'Kendi hesabinizin erisimini kapatamazsiniz.', 'en' => 'You cannot lock yourself out.'],
        'no_change'       => ['tr' => 'Degisiklik yok.', 'en' => 'Nothing changed.'],
    ];

    /**
     * Kod icin insan mesaji. Global fail() yardimcisi da bunu kullanir;
     * iki ayrı yol ayni metni uretmelidir (tek kaynak).
     *
     * @return array{message:string,message_key:string}
     */
    public static function messageFor(string $error): array
    {
        $lang = self::lang();
        $message = self::MESSAGES[$error][$lang]
            ?? ($lang === 'en' ? "Request failed ($error)." : "Islem tamamlanamadi ($error).");
        return ['message' => $message, 'message_key' => $error];
    }

    public static function fail(string $error, int $code = 400, array $extra = []): void
    {
        if (!isset($extra['message']) || !is_string($extra['message']) || $extra['message'] === '') {
            $extra = self::messageFor($error) + $extra;
        }
        // Tanilama aciksa (HAYOS_DEBUG=1) fail yanitlari debug.log'a duser.
        // class_exists korumasi: bootstrap'siz cagrilarda (test/CLI) patlamaz.
        if (class_exists('Debug')) \Debug::logApiFail($error, $code, $extra);
        self::json(['ok' => false, 'error' => $error] + $extra, $code);
    }

    private static function lang(): string
    {
        $al = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        return str_starts_with($al, 'tr') ? 'tr' : 'en';
    }
}
