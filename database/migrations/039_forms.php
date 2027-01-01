<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Ozel formlar: alan tanimlari JSON, gonderimler JSON.
    $pdo->exec('CREATE TABLE IF NOT EXISTS forms (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL DEFAULT "",
        slug VARCHAR(80) NOT NULL,
        fields JSON NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_slug (slug)
    ) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS form_submissions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        form_id INT UNSIGNED NOT NULL,
        data JSON NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_form (form_id),
        CONSTRAINT fk_sub_form FOREIGN KEY (form_id) REFERENCES forms (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
