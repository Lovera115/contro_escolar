CREATE TABLE IF NOT EXISTS ceptri_financial_charges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id BIGINT UNSIGNED NOT NULL,
    concept VARCHAR(120) NOT NULL,
    base_amount DECIMAL(12,2) NOT NULL,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_on DATE NULL,
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_ceptri_financial_charges_account_due (account_id, due_on),
    CONSTRAINT fk_ceptri_financial_charges_account
        FOREIGN KEY (account_id) REFERENCES ceptri_financial_accounts (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_financial_charges_created_by
        FOREIGN KEY (created_by) REFERENCES bee_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_ceptri_financial_charges_updated_by
        FOREIGN KEY (updated_by) REFERENCES bee_users (id) ON DELETE SET NULL,
    CONSTRAINT chk_ceptri_financial_charges_amounts
        CHECK (base_amount >= 0 AND discount_amount >= 0 AND discount_amount <= base_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
