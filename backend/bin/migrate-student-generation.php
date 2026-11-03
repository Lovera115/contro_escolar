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

    $columnCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = "ceptri_students"
            AND COLUMN_NAME = "generation_year"'
    );
    $columnCheck->execute();
    if ((int) $columnCheck->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE ceptri_students
             ADD COLUMN generation_year SMALLINT UNSIGNED NULL AFTER estado'
        );
    }

    $pdo->exec(
        'UPDATE ceptri_students student
         LEFT JOIN (
             SELECT student_id, MIN(period_key) AS first_period
             FROM ceptri_student_enrollments
             GROUP BY student_id
         ) cohort ON cohort.student_id = student.id
         SET student.generation_year = COALESCE(
             CAST(LEFT(cohort.first_period, 4) AS UNSIGNED),
             YEAR(student.created_at)
         )
         WHERE student.generation_year IS NULL'
    );
    $nullabilityCheck = $pdo->prepare(
        'SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = "ceptri_students"
            AND COLUMN_NAME = "generation_year"'
    );
    $nullabilityCheck->execute();
    if ($nullabilityCheck->fetchColumn() === 'YES') {
        $pdo->exec(
            'ALTER TABLE ceptri_students
             MODIFY COLUMN generation_year SMALLINT UNSIGNED NOT NULL'
        );
    }

    $indexCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = "ceptri_students"
            AND INDEX_NAME = "ix_ceptri_students_generation"'
    );
    $indexCheck->execute();
    if ((int) $indexCheck->fetchColumn() === 0) {
        $pdo->exec(
            'CREATE INDEX ix_ceptri_students_generation
             ON ceptri_students (generation_year)'
        );
    }
} catch (PDOException $exception) {
    fwrite(STDERR, "No se pudo aplicar la generación de alumnos: {$exception->getMessage()}\n");
    exit(1);
}

echo "Generación de cohorte lista en ceptri_dev.\n";
