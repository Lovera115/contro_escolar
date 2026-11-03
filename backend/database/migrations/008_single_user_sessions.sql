CREATE TABLE IF NOT EXISTS ceptri_user_sessions (
    user_id INT NOT NULL,
    session_hash CHAR(64) NOT NULL,
    last_activity BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_ceptri_user_sessions_hash (session_hash),
    CONSTRAINT fk_ceptri_user_sessions_user
        FOREIGN KEY (user_id) REFERENCES bee_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
