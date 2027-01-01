<?php
// Oturumun CSRF jetonunu verir (oturum cerezi ayni kaynaktan okunur).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if (!adminId()) fail('auth', 401);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
out(['ok' => true, 'csrf' => $_SESSION['csrf']]);
