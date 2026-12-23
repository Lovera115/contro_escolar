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

    $hasIndex = static function (string $table, string $index) use ($pdo): bool {
        $query = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name'
        );
        $query->execute(['table_name' => $table, 'index_name' => $index]);
        return (int) $query->fetchColumn() > 0;
    };

    $hasConstraint = static function (string $table, string $constraint) use ($pdo): bool {
        $query = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table_name
                AND CONSTRAINT_NAME = :constraint_name'
        );
        $query->execute(['table_name' => $table, 'constraint_name' => $constraint]);
        return (int) $query->fetchColumn() > 0;
    };

    $dropSingleColumnForeignKey = static function (
        string $table,
        string $column,
        string $referencedTable,
        string $referencedColumn
    ) use ($pdo): void {
        $query = $pdo->prepare(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name
                AND REFERENCED_TABLE_NAME = :referenced_table
                AND REFERENCED_COLUMN_NAME = :referenced_column
             GROUP BY CONSTRAINT_NAME
             HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) = :column_name'
        );
        $query->execute([
            'table_name' => $table,
            'referenced_table' => $referencedTable,
            'referenced_column' => $referencedColumn,
            'column_name' => $column,
        ]);
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $constraintName) {
            $quotedName = str_replace('`', '``', (string) $constraintName);
            $pdo->exec("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$quotedName}`");
        }
    };

    $addIndex = static function (
        string $table,
        string $index,
        string $definition
    ) use ($pdo, $hasIndex): void {
        if (!$hasIndex($table, $index)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD {$definition}");
        }
    };

    $addConstraint = static function (
        string $table,
        string $name,
        string $definition
    ) use ($pdo, $hasConstraint): void {
        if (!$hasConstraint($table, $name)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` {$definition}");
        }
    };

    $addIndex('ceptri_academic_grades', 'ix_grades_enrollment_subject',
        'INDEX ix_grades_enrollment_subject (enrollment_id, group_subject_id)');
    $addConstraint(
        'ceptri_academic_grades',
        'fk_grades_student_subject',
        'FOREIGN KEY (enrollment_id, group_subject_id)
         REFERENCES ceptri_academic_student_subjects (enrollment_id, group_subject_id)
         ON DELETE CASCADE'
    );

    $addIndex('ceptri_academic_attendance', 'ix_attendance_enrollment_subject',
        'INDEX ix_attendance_enrollment_subject (enrollment_id, group_subject_id)');
    $addConstraint(
        'ceptri_academic_attendance',
        'fk_attendance_student_subject',
        'FOREIGN KEY (enrollment_id, group_subject_id)
         REFERENCES ceptri_academic_student_subjects (enrollment_id, group_subject_id)
         ON DELETE CASCADE'
    );

    $addIndex('ceptri_financial_charges', 'uq_financial_charges_account_id',
        'UNIQUE KEY uq_financial_charges_account_id (account_id, id)');
    $addIndex('ceptri_financial_payments', 'uq_financial_payments_account_id',
        'UNIQUE KEY uq_financial_payments_account_id (account_id, id)');

    $dropSingleColumnForeignKey(
        'ceptri_financial_payments',
        'charge_id',
        'ceptri_financial_charges',
        'id'
    );
    $addConstraint(
        'ceptri_financial_payments',
        'fk_payment_charge_same_account',
        'FOREIGN KEY (account_id, charge_id)
         REFERENCES ceptri_financial_charges (account_id, id)
         ON DELETE RESTRICT ON UPDATE RESTRICT'
    );

    $dropSingleColumnForeignKey(
        'ceptri_financial_events',
        'payment_id',
        'ceptri_financial_payments',
        'id'
    );
    $addConstraint(
        'ceptri_financial_events',
        'fk_financial_event_payment_same_account',
        'FOREIGN KEY (account_id, payment_id)
         REFERENCES ceptri_financial_payments (account_id, id)
         ON DELETE RESTRICT ON UPDATE RESTRICT'
    );

    $addConstraint(
        'ceptri_financial_payments',
        'chk_financial_payment_amount_positive',
        'CHECK (amount > 0)'
    );
    $addConstraint(
        'ceptri_financial_payments',
        'chk_financial_payment_month',
        'CHECK (payment_month BETWEEN 1 AND 12)'
    );
    $addConstraint(
        'ceptri_financial_charges',
        'chk_financial_charge_month',
        'CHECK (charge_month BETWEEN 1 AND 12)'
    );
} catch (Throwable $exception) {
    fwrite(STDERR, "No se pudo aplicar la migración de integridad relacional: {$exception->getMessage()}\n");
    exit(1);
}

echo "Restricciones de integridad relacional listas en ceptri_dev.\n";
