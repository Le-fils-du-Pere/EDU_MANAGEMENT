-- Compteurs d'essais de connexion par compte + adresse IP et par adresse IP (EF-02).
-- users.failed_attempts et users.locked_until ne sont plus utilisées ; elles sont conservées sans être supprimées.
CREATE TABLE IF NOT EXISTS login_throttle (
    throttle_key CHAR(64) NOT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (throttle_key),
    KEY idx_login_throttle_expires (expires_at),
    KEY idx_login_throttle_user (user_id),
    CONSTRAINT fk_login_throttle_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
