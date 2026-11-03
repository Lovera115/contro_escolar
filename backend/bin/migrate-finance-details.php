<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);
$autoload = $backendRoot . '/app/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Faltan dependencias de Bee. Ejecuta composer install dentro de backend/app.\n");
    exit(1);
}

require_once $autoload;
Dotenv\Dotenv::createImmutable($backendRoot)->safeLoad();

if (($_ENV['APP_ENV'] ?? getenv('APP_ENV')) !== 'development' || ($_ENV['DB_NAME'] ?? '') !== 'ceptri_dev') {
    fwrite(STDERR, "Esta migración solo se permite en APP_ENV=development y DB_NAME=ceptri_dev.\n");
    exit(1);
}

foreach (['DB_ENGINE', 'DB_HOST', 'DB_USER', 'DB_PASS', 'DB_CHARSET'] as $key) {
    if (!isset($_ENV[$key]) || $_ENV[$key] === '') {
        fwrite(STDERR, "Configura la variable {$key} en backend/.env.\n");
        exit(1);
    }
}

$migration = file_get_contents($backendRoot . '/database/migrations/007_finance_details.sql');
if ($migration === false) {
    fwrite(STDERR, "No se pudo leer la migración de detalles financieros.\n");
    exit(1);
}

$dsn = sprintf(
    '%s:host=%s;dbname=%s;charset=%s',
    $_ENV['DB_ENGINE'],
    $_ENV['DB_HOST'],
    $_ENV['DB_NAME'],
    $_ENV['DB_CHARSET']
);

try {
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($migration)) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }

    $columns = [
        'charge_id' => 'BIGINT UNSIGNED NULL',
        'movement_number' => 'VARCHAR(120) NULL',
        'receipt_file_key' => 'VARCHAR(68) NULL',
        'receipt_original_name' => 'VARCHAR(255) NULL',
        'receipt_file_size' => 'INT UNSIGNED NULL',
    ];
    foreach ($columns as $column => $definition) {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "ceptri_financial_payments"
                AND COLUMN_NAME = :column_name'
        );
        $check->execute(['column_name' => $column]);
        if ((int) $check->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE ceptri_financial_payments ADD COLUMN `' . $column . '` ' . $definition);
        }
    }

    $indexCheck = $pdo->query(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "ceptri_financial_payments"
            AND INDEX_NAME = "ix_ceptri_financial_payments_charge"'
    );
    if ((int) $indexCheck->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE ceptri_financial_payments ADD INDEX ix_ceptri_financial_payments_charge (charge_id, status)');
    }

    $foreignKeyCheck = $pdo->query(
        'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = "fk_ceptri_financial_payments_charge"'
    );
    if ((int) $foreignKeyCheck->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE ceptri_financial_payments
             ADD CONSTRAINT fk_ceptri_financial_payments_charge
             FOREIGN KEY (charge_id) REFERENCES ceptri_financial_charges (id) ON DELETE SET NULL'
        );
    }

    $backfill = $pdo->prepare(
        'INSERT INTO ceptri_financial_charges (account_id, concept, base_amount, discount_amount, due_on)
         SELECT account.id, "Saldo anterior", account.amount_due, 0, NULL
         FROM ceptri_financial_accounts account
         WHERE account.amount_due > 0
            AND NOT EXISTS (
                SELECT 1 FROM ceptri_financial_charges charge WHERE charge.account_id = account.id
            )'
    );
    $backfill->execute();
} catch (PDOException $exception) {
    fwrite(STDERR, "No se pudo aplicar el desglose financiero: {$exception->getMessage()}\n");
    exit(1);
}

echo "Desglose de cargos y campos para comprobantes PDF listos en ceptri_dev.\n";
