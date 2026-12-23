CREATE TABLE IF NOT EXISTS ceptri_password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ceptri_password_resets_token (token_hash),
    KEY ix_ceptri_password_resets_user_created (user_id, created_at),
    KEY ix_ceptri_password_resets_expiry (expires_at),
    CONSTRAINT fk_ceptri_password_resets_user
        FOREIGN KEY (user_id) REFERENCES bee_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
