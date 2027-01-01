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
        'method'          => ['tr' => 'This request method is not supported at this address.', 'en' => 'This HTTP method is not supported here.'],
        'required'        => ['tr' => 'Required fields are missing. Fill in the marked fields.', 'en' => 'Required fields are missing.'],
        'notfound'        => ['tr' => 'Record not found. It may have been deleted or the address changed.', 'en' => 'Record not found.'],
        'not_found'       => ['tr' => 'Record not found.', 'en' => 'Record not found.'],
        'store'           => ['tr' => 'Kaydedilemedi. Veritabani yazma hatasi.', 'en' => 'Could not save (database write error).'],
        'write_failed'    => ['tr' => 'File could not be written. No write permission on the server.', 'en' => 'Could not write file (check permissions).'],
        'id'              => ['tr' => 'Gecersiz kayit numarasi.', 'en' => 'Invalid record id.'],
        'slug_taken'      => ['tr' => 'Bu adres (slug) baska kayit tarafindan kullaniliyor.', 'en' => 'That slug is already in use.'],
        'invalid'         => ['tr' => 'Submitted value is invalid.', 'en' => 'Invalid value.'],
        'invalid_value'   => ['tr' => 'Gecersiz deger.', 'en' => 'Invalid value.'],
        'invalid_field'   => ['tr' => 'Gecersiz alan.', 'en' => 'Invalid field.'],
        'action'          => ['tr' => 'Bilinmeyen islem.', 'en' => 'Unknown action.'],
        'parent'          => ['tr' => 'Parent record is invalid.', 'en' => 'Invalid parent.'],
        'forbidden'       => ['tr' => 'You are not authorised for this action.', 'en' => 'You do not have permission for this.'],
        'too_long'        => ['tr' => 'Text is too long. Shorten it under the limit.', 'en' => 'Text is too long.'],
        'too_large'       => ['tr' => 'File is too large. Pick a file under the limit.', 'en' => 'File is too large.'],
        'status'          => ['tr' => 'Gecersiz durum degeri.', 'en' => 'Invalid status.'],
        'auth'            => ['tr' => 'Oturumunuz sona erdi. Yeniden giris yapin.', 'en' => 'Your session has expired.'],
        'token'           => ['tr' => 'Security token is invalid or has expired.', 'en' => 'Security token is invalid or expired.'],
        'csrf'            => ['tr' => 'Sayfayi yenileyip tekrar deneyin (guvenlik jetonu eslesmedi).', 'en' => 'Reload the page and try again (CSRF mismatch).'],
        'rate_limit'      => ['tr' => 'Cok fazla deneme oldu. Bir kac dakika sonra tekrar deneyin.', 'en' => 'Too many attempts. Try again in a few minutes.'],
        'locked'          => ['tr' => 'Login is temporarily locked for security. Try again in a few minutes.', 'en' => 'Sign-in is temporarily locked for security. Try again shortly.'],
        'no_active_theme' => ['tr' => 'No active theme. Upload and activate a theme first.', 'en' => 'No active theme. Upload and activate one first.'],
        'theme_missing'   => ['tr' => 'Theme not found.', 'en' => 'Theme not found.'],
        'email'           => ['tr' => 'E-mail address is invalid.', 'en' => 'Invalid email address.'],
        'url'             => ['tr' => 'Address (URL) is invalid.', 'en' => 'Invalid URL.'],
        'weak'            => ['tr' => 'Password is too weak. Use at least 12 characters.', 'en' => 'Password is too weak (12+ characters).'],
        'totp'            => ['tr' => 'Verification code is invalid.', 'en' => 'Invalid verification code.'],
        'role'            => ['tr' => 'Gecersiz rol.', 'en' => 'Invalid role.'],
        'per_page'        => ['tr' => 'Items-per-page value is invalid.', 'en' => 'Invalid page size.'],
        'scheduled_at'    => ['tr' => 'Scheduled date is invalid.', 'en' => 'Invalid schedule date.'],
        'invalid_to'      => ['tr' => 'Redirect target is invalid.', 'en' => 'Invalid redirect target.'],
        'invalid_from'    => ['tr' => 'Redirect source is invalid.', 'en' => 'Invalid redirect source.'],
        'duplicate'       => ['tr' => 'The same record already exists.', 'en' => 'Duplicate entry.'],
        'too_many'        => ['tr' => 'Kayit sayisi ust siniri asmisti.', 'en' => 'Too many entries.'],
        'self_lock'       => ['tr' => 'Kendi hesabinizin erisimini kapatamazsiniz.', 'en' => 'You cannot lock yourself out.'],
        'no_change'       => ['tr' => 'No changes.', 'en' => 'Nothing changed.'],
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
