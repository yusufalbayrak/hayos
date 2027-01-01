-- Migration 002: login_attempts (D7 rate limit). Tekrar calistirilabilir.
CREATE TABLE IF NOT EXISTS login_attempts (
  ip VARCHAR(64) NOT NULL,
  username VARCHAR(64) NOT NULL,
  fails TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (ip, username)
) ENGINE=InnoDB;
