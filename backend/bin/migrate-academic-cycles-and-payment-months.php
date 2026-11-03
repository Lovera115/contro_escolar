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

if (($_ENV['APP_ENV'] ?? getenv('APP_ENV')) !== 'development' ||
    ($_ENV['DB_NAME'] ?? '') !== 'ceptri_dev') {
    fwrite(STDERR, "Esta migración solo se permite en APP_ENV=development y DB_NAME=ceptri_dev.\n");
    exit(1);
}

foreach (['DB_ENGINE', 'DB_HOST', 'DB_USER', 'DB_PASS', 'DB_CHARSET'] as $key) {
    if (!isset($_ENV[$key]) || $_ENV[$key] === '') {
        fwrite(STDERR, "Configura la variable {$key} en backend/.env.\n");
        exit(1);
    }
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

    $columnExists = static function (string $table, string $column) use ($pdo): bool {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $check->execute(['table_name' => $table, 'column_name' => $column]);
        return (int) $check->fetchColumn() > 0;
    };
    $indexExists = static function (string $table, string $index) use ($pdo): bool {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name'
        );
        $check->execute(['table_name' => $table, 'index_name' => $index]);
        return (int) $check->fetchColumn() > 0;
    };

    if (!$columnExists('ceptri_financial_charges', 'charge_month')) {
        $pdo->exec(
            'ALTER TABLE ceptri_financial_charges
             ADD COLUMN charge_month TINYINT UNSIGNED NULL AFTER concept'
        );
    }
    $pdo->exec(
        'UPDATE ceptri_financial_charges
         SET charge_month = MONTH(due_on)
         WHERE charge_month IS NULL AND due_on IS NOT NULL'
    );
    if (!$indexExists('ceptri_financial_charges', 'ix_ceptri_financial_charges_account_month')) {
        $pdo->exec(
            'CREATE INDEX ix_ceptri_financial_charges_account_month
             ON ceptri_financial_charges (account_id, charge_month)'
        );
    }

    if (!$columnExists('ceptri_financial_payments', 'payment_month')) {
        $pdo->exec(
            'ALTER TABLE ceptri_financial_payments
             ADD COLUMN payment_month TINYINT UNSIGNED NULL AFTER paid_on'
        );
    }
    $pdo->exec(
        'UPDATE ceptri_financial_payments
         SET payment_month = MONTH(paid_on)
         WHERE payment_month IS NULL'
    );
    $pdo->exec(
        'ALTER TABLE ceptri_financial_payments
         MODIFY COLUMN payment_month TINYINT UNSIGNED NOT NULL'
    );
    if (!$indexExists('ceptri_financial_payments', 'ix_ceptri_financial_payments_account_month')) {
        $pdo->exec(
            'CREATE INDEX ix_ceptri_financial_payments_account_month
             ON ceptri_financial_payments (account_id, payment_month, status)'
        );
    }

    $pdo->exec(
        'UPDATE ceptri_students student
         LEFT JOIN (
             SELECT student_id, MIN(period_key) AS first_period
             FROM ceptri_student_enrollments
             GROUP BY student_id
         ) cohort ON cohort.student_id = student.id
         SET student.generation_year = CASE
             WHEN cohort.first_period IS NOT NULL THEN
                 CAST(LEFT(cohort.first_period, 4) AS UNSIGNED) -
                 (CAST(SUBSTRING_INDEX(cohort.first_period, "-", -1) AS UNSIGNED) < 3)
             ELSE YEAR(student.created_at) - (MONTH(student.created_at) < 9)
         END'
    );
} catch (PDOException $exception) {
    fwrite(STDERR, "No se pudo aplicar ciclos y meses de pago: {$exception->getMessage()}\n");
    exit(1);
}

echo "Ciclos académicos y meses de cargo/pago listos en ceptri_dev.\n";
