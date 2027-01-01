<?php
// 072: Fleet zamanlanmış toplu işlem planları.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS fleet_schedules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        action VARCHAR(20) NOT NULL,
        site_ids_json TEXT NOT NULL,
        frequency VARCHAR(12) NOT NULL DEFAULT 'once',
        run_at DATETIME NULL,
        time_of_day VARCHAR(5) NULL,
        weekday TINYINT NULL,
        interval_minutes INT NULL,
        next_run_at DATETIME NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'active',
        last_run_at DATETIME NULL,
        last_status VARCHAR(12) NULL,
        last_summary_json TEXT NULL,
        last_results_json MEDIUMTEXT NULL,
        run_count INT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        KEY idx_fleet_sched_due (status, next_run_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
