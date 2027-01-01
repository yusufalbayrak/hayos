<?php
declare(strict_types=1);

namespace MiniCms\Support;

final class DbConnection
{
    /**
     * Baglanti havuzu/limit kaynakli gecici hatalarda kisa backoff ile yeniden dener.
     * Son denemede de basarisiz olursa gercek SQLSTATE loglanir ve RuntimeException firlatilir.
     *
     * @param array{db_host:string,db_name:string,db_user:string,db_pass:string} $creds
     */
    public static function connect(array $creds, string $context = 'db'): \PDO
    {
        $dsn = 'mysql:host=' . $creds['db_host'] . ';dbname=' . $creds['db_name'] . ';charset=utf8mb4';
        $attempt = 0;
        $maxAttempts = 3;

        while (true) {
            $attempt++;
            try {
                return new \PDO($dsn, $creds['db_user'], $creds['db_pass'], [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]);
            } catch (\Throwable $e) {
                $message = $e->getMessage();
                $transient = self::isTransient($message);
                if ($transient && $attempt < $maxAttempts) {
                    usleep(150000 * $attempt);
                    continue;
                }
                error_log('hayos db connect failed [' . $context . '] attempt=' . $attempt . ': ' . $message);
                throw new DbConnectionException($message, (int)$e->getCode(), $e);
            }
        }
    }

    public static function isTransient(string $message): bool
    {
        return (bool)preg_match(
            '/\[(1226|1040|2002|2003|2006|2013)\]|max_user_connections|Too many connections|Connection refused|server has gone away/i',
            $message
        );
    }

    public static function failResponse(bool $retryable = true): never
    {
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            if ($retryable) header('Retry-After: 1');
        }
        echo json_encode([
            'ok' => false,
            'error' => 'db',
            'retryable' => $retryable,
            'message' => 'Veritabanı şu anda yoğun. Lütfen birkaç saniye sonra tekrar deneyin.',
        ]);
        exit;
    }
}
