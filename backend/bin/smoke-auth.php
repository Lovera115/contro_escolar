<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);
if (!is_file($backendRoot . '/.env')) {
    fwrite(STDERR, "No existe backend/.env.\n");
    exit(1);
}

putenv('APP_ENV=development');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$smokeBaseUrl = rtrim((string) (getenv('SMOKE_BASE_URL') ?: 'http://127.0.0.1:8081'), '/');
$smokeHost = (string) parse_url($smokeBaseUrl, PHP_URL_HOST);
$smokePort = parse_url($smokeBaseUrl, PHP_URL_PORT);
$_SERVER['HTTP_HOST'] = $smokeHost . ($smokePort === null ? '' : ':' . $smokePort);
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTPS'] = 'off';
require_once $backendRoot . '/app/config/bee_config.php';

if (($_ENV['APP_ENV'] ?? '') !== 'development' || $_ENV['DB_NAME'] !== 'ceptri_dev') {
    fwrite(STDERR, "La prueba de autenticación solo se permite en APP_ENV=development y DB_NAME=ceptri_dev.\n");
    exit(1);
}

if (!extension_loaded('curl')) {
    fwrite(STDERR, "La extensión curl de PHP es necesaria para la prueba HTTP.\n");
    exit(1);
}

$dsn = sprintf(
    '%s:host=%s;dbname=%s;charset=%s',
    $_ENV['DB_ENGINE'],
    $_ENV['DB_HOST'],
    $_ENV['DB_NAME'],
    $_ENV['DB_CHARSET']
);
$pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$username = 'auth-smoke-' . bin2hex(random_bytes(6));
$email = $username . '@example.invalid';
$password = 'Smoke-' . bin2hex(random_bytes(16));
$userId = null;
$managedUserId = null;
$studentId = null;
$controlUserId = null;
$financeUserId = null;
$teacherUserId = null;
$studentPortalUserId = null;
$documentTempPath = null;
$documentFileKeys = [];
$financeReceiptFileKeys = [];
$academicGroupId = null;
$roleSlug = 'smoke-' . bin2hex(random_bytes(6));
$roleId = null;
$managedPassword = 'Managed-' . bin2hex(random_bytes(12));
$controlUsername = 'control-smoke-' . bin2hex(random_bytes(6));
$controlPassword = 'Control-' . bin2hex(random_bytes(12));
$financeUsername = 'finance-smoke-' . bin2hex(random_bytes(6));
$financePassword = 'Finance-' . bin2hex(random_bytes(12));
$teacherUsername = 'teacher-smoke-' . bin2hex(random_bytes(6));
$teacherPassword = 'Teacher-' . bin2hex(random_bytes(12));
$studentPortalUsername = 'student-portal-smoke-' . bin2hex(random_bytes(6));
$studentPortalPassword = 'StudentPortal-' . bin2hex(random_bytes(12));
$studentRegistration = 'SMK-' . strtoupper(bin2hex(random_bytes(4)));
$curl = curl_init();
$controlCurl = null;
$financeCurl = null;
$teacherCurl = null;
$studentPortalCurl = null;
$sessionPrimaryCurl = null;
$sessionCurl = null;

if ($curl === false) {
    throw new RuntimeException('No se pudo iniciar curl para la prueba HTTP.');
}

curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_COOKIEFILE => '',
    CURLOPT_TIMEOUT => 10,
    CURLOPT_USERAGENT => 'CEPTRI local auth smoke test',
]);

function requestPage(CurlHandle $curl, string $url, ?array $form = null, bool $acceptJson = false): array
{
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_POST, $form !== null);
    curl_setopt($curl, CURLOPT_HTTPGET, $form === null);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $acceptJson ? ['Accept: application/json'] : []);
    $multipart = $form !== null && (
        ($form['document_file'] ?? null) instanceof CURLFile ||
        ($form['receipt_pdf'] ?? null) instanceof CURLFile
    );
    curl_setopt(
        $curl,
        CURLOPT_POSTFIELDS,
        $form === null ? null : ($multipart ? $form : http_build_query($form))
    );
    $body = curl_exec($curl);
    if ($body === false) {
        throw new RuntimeException('Fallo de prueba HTTP: ' . curl_error($curl));
    }

    return [
        'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'url' => (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL),
        'content_type' => (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
        'body' => $body,
    ];
}

function csrfFromPage(string $html): string
{
    if (!preg_match('/name="csrf"[^>]*value="([^"]+)"/', $html, $matches)) {
        throw new RuntimeException('La vista no contiene el token CSRF esperado.');
    }

    return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

try {
    $adminRoleId = $pdo->query("SELECT id FROM bee_roles WHERE slug = 'administrador'")->fetchColumn();
    if ($adminRoleId === false) {
        throw new RuntimeException('No existe el rol administrador.');
    }

    $insertUser = $pdo->prepare(
        'INSERT INTO bee_users (username, password, email, nombre_completo)
         VALUES (:username, :password, :email, :name)'
    );
    $insertUser->execute([
        'username' => $username,
        'password' => password_hash($password . $_ENV['AUTH_SALT'], PASSWORD_BCRYPT),
        'email' => $email,
        'name' => 'Cuenta temporal de prueba',
    ]);
    $userId = (int) $pdo->lastInsertId();

    $assignRole = $pdo->prepare(
        'INSERT INTO ceptri_user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $assignRole->execute(['user_id' => $userId, 'role_id' => (int) $adminRoleId]);

    $baseUrl = $smokeBaseUrl;
    $teacherRoleId = $pdo->query("SELECT id FROM bee_roles WHERE slug = 'docente'")->fetchColumn();
    if ($teacherRoleId === false) {
        throw new RuntimeException('No existe el rol Docente para probar las asignaciones.');
    }
    $insertTeacher = $pdo->prepare(
        'INSERT INTO bee_users (username, password, email, nombre_completo)
         VALUES (:username, :password, :email, :name)'
    );
    $insertTeacher->execute([
        'username' => $teacherUsername,
        'password' => password_hash($teacherPassword . $_ENV['AUTH_SALT'], PASSWORD_BCRYPT),
        'email' => $teacherUsername . '@example.invalid',
        'name' => 'Docente temporal de prueba',
    ]);
    $teacherUserId = (int) $pdo->lastInsertId();
    $assignTeacherRole = $pdo->prepare(
        'INSERT INTO ceptri_user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $assignTeacherRole->execute(['user_id' => $teacherUserId, 'role_id' => (int) $teacherRoleId]);

    $loginPage = requestPage($curl, $baseUrl . '/auth');
    if ($loginPage['status'] !== 200) {
        throw new RuntimeException('La página de acceso no respondió HTTP 200.');
    }

    $login = requestPage($curl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($loginPage['body']),
        'identifier' => $username,
        'password' => $password,
    ]);
    if ($login['status'] !== 200 || !str_ends_with($login['url'], '/admin') ||
        !str_contains($login['body'], 'Administración CEPTRI')) {
        throw new RuntimeException(sprintf(
            'La cuenta temporal no pudo iniciar sesión o entrar al panel (HTTP %d, ruta %s).',
            $login['status'],
            (string) parse_url($login['url'], PHP_URL_PATH)
        ));
    }

    $adminCsrf = csrfFromPage($login['body']);
    $usersPage = requestPage($curl, $baseUrl . '/admin/users');
    $rolesPage = requestPage($curl, $baseUrl . '/admin/roles');
    if ($usersPage['status'] !== 200 || !str_contains($usersPage['body'], 'Gestión de usuarios')) {
        throw new RuntimeException('La pantalla de gestión de usuarios no respondió correctamente.');
    }
    if (!str_contains($usersPage['body'], 'Padrón de alumnos') ||
        !str_contains($usersPage['body'], 'Grupos y asignaciones') ||
        !str_contains($usersPage['body'], 'aria-current="page"') ||
        !str_contains($usersPage['body'], 'Roles y permisos')) {
        throw new RuntimeException('El menú lateral de administración no muestra los módulos autorizados.');
    }
    if ($rolesPage['status'] !== 200 || !str_contains($rolesPage['body'], 'Roles y permisos')) {
        throw new RuntimeException('La matriz de roles y permisos no respondió correctamente.');
    }
    $csrfRejected = requestPage($curl, $baseUrl . '/admin/save-role', [
        'csrf' => 'invalid-token',
        'nombre' => 'Rol rechazado',
        'slug' => 'csrf-rejected-' . bin2hex(random_bytes(4)),
    ]);
    if ($csrfRejected['status'] !== 400) {
        throw new RuntimeException('La administración aceptó un formulario sin token CSRF válido.');
    }

    $createRole = requestPage($curl, $baseUrl . '/admin/save-role', [
        'csrf' => csrfFromPage($rolesPage['body']),
        'nombre' => 'Rol de prueba',
        'slug' => $roleSlug,
    ]);
    if ($createRole['status'] !== 200 || !str_contains($createRole['body'], $roleSlug)) {
        throw new RuntimeException('No se pudo crear un rol de prueba desde el panel.');
    }
    $findRole = $pdo->prepare('SELECT id FROM bee_roles WHERE slug = :slug');
    $findRole->execute(['slug' => $roleSlug]);
    $roleId = (int) $findRole->fetchColumn();
    if ($roleId < 1) {
        throw new RuntimeException('El rol creado no quedó persistido en la base de datos.');
    }

    $permissionId = $pdo->query("SELECT id FROM bee_permisos WHERE slug = 'finance.view'")->fetchColumn();
    if ($permissionId === false) {
        throw new RuntimeException('No existe el permiso finance.view para probar la matriz.');
    }
    $matrix = requestPage($curl, $baseUrl . '/admin/save-role-permissions', [
        'csrf' => csrfFromPage($createRole['body']),
        'role_slug' => $roleSlug,
        'permissions' => [(string) $permissionId],
    ]);
    if ($matrix['status'] !== 200) {
        throw new RuntimeException('No se pudo guardar la matriz del rol temporal.');
    }
    $checkRolePermission = $pdo->prepare(
        'SELECT 1 FROM bee_roles_permisos WHERE id_role = :role_id AND id_permiso = :permission_id'
    );
    $checkRolePermission->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
    if ($checkRolePermission->fetchColumn() === false) {
        throw new RuntimeException('La matriz no persistió el permiso seleccionado.');
    }

    $usersPage = requestPage($curl, $baseUrl . '/admin/users');
    $managedUsername = 'managed-smoke-' . bin2hex(random_bytes(6));
    $manageUser = requestPage($curl, $baseUrl . '/admin/manage-users', [
        'csrf' => csrfFromPage($usersPage['body']),
        'nombre_completo' => 'Usuario temporal de administración',
        'username' => $managedUsername,
        'email' => $managedUsername . '@example.invalid',
        'role_slug' => $roleSlug,
        'password' => $managedPassword,
        'activo' => '1',
    ]);
    if ($manageUser['status'] !== 200 || !str_contains($manageUser['body'], $managedUsername)) {
        throw new RuntimeException('No se pudo crear un usuario desde la pantalla de administración.');
    }
    $findManagedUser = $pdo->prepare('SELECT id FROM bee_users WHERE username = :username');
    $findManagedUser->execute(['username' => $managedUsername]);
    $managedUserId = (int) $findManagedUser->fetchColumn();
    if ($managedUserId < 1) {
        throw new RuntimeException('El usuario creado no quedó persistido en la base de datos.');
    }

    $editUserPage = requestPage($curl, $baseUrl . '/admin/users?edit=' . $managedUserId);
    $saveOverride = requestPage($curl, $baseUrl . '/admin/save-user-overrides', [
        'csrf' => csrfFromPage($editUserPage['body']),
        'user_id' => (string) $managedUserId,
        'overrides' => ['finance.view' => 'deny'],
    ]);
    if ($saveOverride['status'] !== 200) {
        throw new RuntimeException('No se pudo guardar la excepción individual de permisos.');
    }
    $checkOverride = $pdo->prepare(
        'SELECT up.allowed
         FROM ceptri_user_permissions up
         INNER JOIN bee_permisos p ON p.id = up.permission_id
         WHERE up.user_id = :user_id AND p.slug = :permission'
    );
    $checkOverride->execute(['user_id' => $managedUserId, 'permission' => 'finance.view']);
    if ((int) $checkOverride->fetchColumn() !== 0) {
        throw new RuntimeException('La excepción individual no negó el permiso heredado del rol.');
    }

    $studentsPage = requestPage($curl, $baseUrl . '/students');
    if ($studentsPage['status'] !== 200 || !str_contains($studentsPage['body'], 'Padrón e inscripción de alumnos')) {
        throw new RuntimeException('El padrón de alumnos no respondió correctamente para Control Escolar.');
    }
    $createStudent = requestPage($curl, $baseUrl . '/students/save', [
        'csrf' => csrfFromPage($studentsPage['body']),
        'matricula' => $studentRegistration,
        'nombre_completo' => 'Alumno temporal de prueba',
        'email' => strtolower($studentRegistration) . '@example.invalid',
        'telefono' => '722 123 4567',
        'carrera' => 'Especialidad en Derecho Administrativo (EDA)',
        'estado' => 'activo',
        'period_key' => '2026-1',
    ]);
    if ($createStudent['status'] !== 200 || !str_contains($createStudent['body'], 'Alumno temporal de prueba')) {
        throw new RuntimeException('No se pudo registrar un alumno e inscribirlo a su primer cuatrimestre.');
    }
    $findStudent = $pdo->prepare(
        'SELECT id, generation_year FROM ceptri_students WHERE matricula = :matricula'
    );
    $findStudent->execute(['matricula' => $studentRegistration]);
    $createdStudent = $findStudent->fetch(PDO::FETCH_ASSOC);
    $studentId = (int) ($createdStudent['id'] ?? 0);
    if ($studentId < 1) {
        throw new RuntimeException('El expediente creado no quedó persistido en la base de datos.');
    }
    if ((int) $createdStudent['generation_year'] !== 2025) {
        throw new RuntimeException('La generación 2025-2026 no se guardó para una inscripción 2026-1.');
    }
    $studentFilterPage = requestPage(
        $curl,
        $baseUrl . '/students?' . http_build_query([
            'q' => $studentRegistration,
            'status' => 'activo',
            'period' => '2026-1',
            'generation' => '2025-2026',
        ])
    );
    $studentRegistrationCell = '<strong>' . htmlspecialchars($studentRegistration, ENT_QUOTES, 'UTF-8') . '</strong>';
    if ($studentFilterPage['status'] !== 200 ||
        !str_contains($studentFilterPage['body'], 'name="generation"') ||
        !str_contains($studentFilterPage['body'], 'value="2025-2026" selected') ||
        !str_contains($studentFilterPage['body'], $studentRegistrationCell)) {
        throw new RuntimeException(sprintf(
            'Control Escolar no combinó generación, cuatrimestre, estado y búsqueda (HTTP %d, matrícula=%s, generación=%s).',
            $studentFilterPage['status'],
            str_contains($studentFilterPage['body'], $studentRegistrationCell) ? 'presente' : 'ausente',
            str_contains($studentFilterPage['body'], 'value="2025-2026" selected') ? 'seleccionada' : 'sin seleccionar'
        ));
    }
    $otherGenerationQuery = $pdo->prepare(
        'SELECT DISTINCT generation_year FROM ceptri_students
         WHERE generation_year <> :generation_year
         ORDER BY generation_year DESC LIMIT 1'
    );
    $otherGenerationQuery->execute(['generation_year' => 2025]);
    $otherGeneration = $otherGenerationQuery->fetchColumn();
    if ($otherGeneration !== false) {
        $otherGenerationPage = requestPage(
            $curl,
            $baseUrl . '/students?generation=' . rawurlencode(
                (int) $otherGeneration . '-' . ((int) $otherGeneration + 1)
            )
        );
        if (!str_contains(
            $otherGenerationPage['body'],
            'value="' . (int) $otherGeneration . '-' . ((int) $otherGeneration + 1) . '" selected'
        ) || str_contains($otherGenerationPage['body'], $studentRegistrationCell)) {
            throw new RuntimeException(sprintf(
                'El filtro Control Escolar por otra generación falló (opción=%s; matrícula=%s; ciclo=%s).',
                str_contains(
                    $otherGenerationPage['body'],
                    'value="' . (int) $otherGeneration . '-' . ((int) $otherGeneration + 1) . '" selected'
                ) ? 'ok' : 'no seleccionada',
                str_contains($otherGenerationPage['body'], $studentRegistrationCell) ? 'presente' : 'ausente',
                (string) $otherGeneration
            ));
        }
    }
    $checkInitialEnrollment = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_student_enrollments WHERE student_id = :student_id AND period_key = :period'
    );
    $checkInitialEnrollment->execute(['student_id' => $studentId, 'period' => '2026-1']);
    if ((int) $checkInitialEnrollment->fetchColumn() !== 1) {
        throw new RuntimeException('El registro del alumno no creó su inscripción inicial.');
    }
    $findFinancialAccount = $pdo->prepare(
        'SELECT a.id, a.amount_due, a.status
         FROM ceptri_financial_accounts a
         INNER JOIN ceptri_student_enrollments e ON e.id = a.enrollment_id
         WHERE e.student_id = :student_id AND e.period_key = :period'
    );
    $findFinancialAccount->execute(['student_id' => $studentId, 'period' => '2026-1']);
    $financialAccount = $findFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if (!$financialAccount || $financialAccount['status'] !== 'adeudo' ||
        (float) $financialAccount['amount_due'] !== 0.0) {
        throw new RuntimeException('La inscripción inicial no generó una cuenta con estado Adeudo.');
    }
    $accountId = (int) $financialAccount['id'];
    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    if ($financePage['status'] !== 200 ||
        !str_contains($financePage['body'], 'Administración de pagos y registro de alumnos') ||
        !str_contains($financePage['body'], '2026-1 · Enero-Abril') ||
        !str_contains($financePage['body'], 'class="status-badge status-review">Adeudo</span>') ||
        !str_contains($financePage['body'], 'Estado académico')) {
        throw new RuntimeException('La pantalla de Finanzas no mostró la cuenta recién creada con adeudo.');
    }
    $saveFinancialAccount = requestPage($curl, $baseUrl . '/finance/save-account', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'amount_due' => '1000.00',
        'status' => 'adeudo',
        'status_note' => '',
    ]);
    $checkFinancialAccount = $pdo->prepare(
        'SELECT amount_due, status FROM ceptri_financial_accounts WHERE id = :id'
    );
    $checkFinancialAccount->execute(['id' => $accountId]);
    $accountAfterEdit = $checkFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if ($saveFinancialAccount['status'] !== 200 || !$accountAfterEdit ||
        (float) $accountAfterEdit['amount_due'] !== 1000.0 || $accountAfterEdit['status'] !== 'adeudo') {
        throw new RuntimeException(sprintf(
            'No se pudieron editar los cargos individuales del estado de cuenta (HTTP %d; cuota %s; estado %s; respuesta %s).',
            $saveFinancialAccount['status'],
            (string) ($accountAfterEdit['amount_due'] ?? 'sin cuenta'),
            (string) ($accountAfterEdit['status'] ?? 'sin cuenta'),
            trim(preg_replace('/\s+/', ' ', strip_tags(substr($saveFinancialAccount['body'], -400))))
        ));
    }

    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    $chargeDueOn = date('Y-m-d', strtotime('+30 days'));
    $saveFinancialCharge = requestPage($curl, $baseUrl . '/finance/save-charge', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'charge_concept' => 'Inscripción cuatrimestral ' . $studentRegistration,
        'base_amount' => '1000.00',
        'discount_amount' => '50.00',
        'charge_month' => (int) date('n', strtotime($chargeDueOn)),
        'due_on' => $chargeDueOn,
    ]);
    $findFinancialCharge = $pdo->prepare(
        'SELECT id, concept, charge_month, base_amount, discount_amount, due_on
         FROM ceptri_financial_charges WHERE account_id = :account_id'
    );
    $findFinancialCharge->execute(['account_id' => $accountId]);
    $financialCharge = $findFinancialCharge->fetch(PDO::FETCH_ASSOC);
    if ($saveFinancialCharge['status'] !== 200 || !$financialCharge ||
        (float) $financialCharge['base_amount'] !== 1000.0 ||
        (float) $financialCharge['discount_amount'] !== 50.0 ||
        (int) $financialCharge['charge_month'] !== (int) date('n', strtotime($chargeDueOn)) ||
        $financialCharge['due_on'] !== $chargeDueOn) {
        preg_match('/<div class="flash[^"]*"[^>]*>(.*?)<\/div>/s', $saveFinancialCharge['body'], $chargeFlash);
        $chargeError = isset($chargeFlash[1])
            ? trim(html_entity_decode(strip_tags($chargeFlash[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : 'sin mensaje';
        throw new RuntimeException(sprintf(
            'No se pudo guardar el concepto, descuento y vencimiento (HTTP %d, URL %s; mensaje %s; datos %s).',
            $saveFinancialCharge['status'],
            $saveFinancialCharge['url'],
            $chargeError,
            json_encode($financialCharge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'sin fila'
        ));
    }
    $chargeId = (int) $financialCharge['id'];
    $checkFinancialAccount->execute(['id' => $accountId]);
    $accountAfterCharge = $checkFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if (!$accountAfterCharge || (float) $accountAfterCharge['amount_due'] !== 950.0) {
        throw new RuntimeException('El saldo de la cuenta no se sincronizó con el monto neto del concepto.');
    }
    $financeSearch = requestPage(
        $curl,
        $baseUrl . '/finance?' . http_build_query(['q' => $financialCharge['concept'], 'period' => '2026-1'])
    );
    if ($financeSearch['status'] !== 200 ||
        !str_contains($financeSearch['body'], $studentRegistration) ||
        !str_contains($financeSearch['body'], '2026-1 · Enero-Abril')) {
        throw new RuntimeException('La búsqueda por concepto y el filtro cuatrimestral no localizaron la cuenta.');
    }

    $documentTempPath = tempnam(sys_get_temp_dir(), 'ceptri-document-smoke-');
    if ($documentTempPath === false ||
        file_put_contents($documentTempPath, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n") === false) {
        throw new RuntimeException('No se pudo crear el PDF temporal de prueba.');
    }

    $paymentFolio = 'SMK-' . strtoupper(bin2hex(random_bytes(5)));
    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    $registerPayment = requestPage($curl, $baseUrl . '/finance/register-payment', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'charge_id' => (string) $chargeId,
        'folio' => $paymentFolio,
        'concept' => 'Pago parcial de prueba',
        'amount' => '250.00',
        'paid_on' => date('Y-m-d'),
        'payment_month' => (int) date('n'),
        'payment_method' => 'transferencia',
        'movement_number' => 'MOV-SMOKE-1',
        'payment_reference' => 'SMOKE-REF-1',
        'notes' => 'Prueba HTTP temporal',
        'receipt_pdf' => new CURLFile($documentTempPath, 'application/pdf', 'recibo-smoke.pdf'),
    ], true);
    $findFinancialPayment = $pdo->prepare(
        'SELECT id, charge_id, amount, status, payment_month, movement_number, payment_reference, receipt_file_key
         FROM ceptri_financial_payments WHERE folio = :folio'
    );
    $findFinancialPayment->execute(['folio' => $paymentFolio]);
    $financialPayment = $findFinancialPayment->fetch(PDO::FETCH_ASSOC);
    if ($registerPayment['status'] !== 200 || !$financialPayment ||
        (int) $financialPayment['charge_id'] !== $chargeId ||
        (float) $financialPayment['amount'] !== 250.0 || $financialPayment['status'] !== 'registrado' ||
        (int) $financialPayment['payment_month'] !== (int) date('n') ||
        $financialPayment['movement_number'] !== 'MOV-SMOKE-1' ||
        !preg_match('/\A[a-f0-9]{64}\.pdf\z/', (string) $financialPayment['receipt_file_key'])) {
        throw new RuntimeException('No se pudo registrar un pago vinculado al concepto y con comprobante privado.');
    }
    $paymentJson = json_decode($registerPayment['body'], true);
    if (!is_array($paymentJson) || ($paymentJson['success'] ?? false) !== true ||
        ($paymentJson['movement_number'] ?? null) !== 'MOV-SMOKE-1' ||
        ($paymentJson['payment_reference'] ?? null) !== 'SMOKE-REF-1' ||
        ($paymentJson['history_pdf_url'] ?? null) !== $baseUrl . '/finance/history-pdf?student_id=' . $studentId ||
        !str_contains((string) ($paymentJson['receipt_url'] ?? ''), '/finance/receipt-file?id=')) {
        throw new RuntimeException('La respuesta JSON del pago no incluyó movimiento, comprobante e historial PDF.');
    }
    $paymentId = (int) $financialPayment['id'];
    $financeReceiptFileKeys[] = $financialPayment['receipt_file_key'];
    $movementSearch = requestPage(
        $curl,
        $baseUrl . '/finance?' . http_build_query(['q' => 'MOV-SMOKE-1', 'period' => '2026-1'])
    );
    if ($movementSearch['status'] !== 200 || !str_contains($movementSearch['body'], $studentRegistration)) {
        throw new RuntimeException('La búsqueda por número de movimiento no encontró la cuenta del alumno.');
    }
    $paymentMonth = requestPage($curl, $baseUrl . '/finance?month=' . (int) date('n'));
    if ($paymentMonth['status'] !== 200 || !str_contains($paymentMonth['body'], $studentRegistration)) {
        throw new RuntimeException('El filtro mensual no incluyó cuentas con pagos realizados en ese mes.');
    }
    $paymentModalPage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId . '&payment=1');
    if ($paymentModalPage['status'] !== 200 ||
        !str_contains($paymentModalPage['body'], 'finance-payment-backdrop is-open') ||
        !str_contains($paymentModalPage['body'], 'Comprobante / No. Referencia')) {
        throw new RuntimeException(sprintf(
            'El acceso de pago no abrió el modal con las referencias requeridas (HTTP %d; URL %s; modal=%s; referencia=%s; clase=%s; pago=%s; inicio=%s).',
            $paymentModalPage['status'],
            $paymentModalPage['url'],
            str_contains($paymentModalPage['body'], 'finance-payment-backdrop is-open') ? 'abierto' : 'cerrado',
            str_contains($paymentModalPage['body'], 'Comprobante / No. Referencia') ? 'presente' : 'ausente',
            str_contains($paymentModalPage['body'], 'finance-payment-modal') ? 'existente' : 'ausente',
            str_contains($paymentModalPage['body'], 'Registrar Pago') ? 'visible' : 'ausente',
            trim(substr(preg_replace('/\s+/', ' ', strip_tags($paymentModalPage['body'])), 0, 400))
        ));
    }
    $financeTrajectory = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    if ($financeTrajectory['status'] !== 200 ||
        !str_contains($financeTrajectory['body'], 'MOV-SMOKE-1') ||
        !str_contains($financeTrajectory['body'], 'SMOKE-REF-1') ||
        !str_contains($financeTrajectory['body'], 'Monto cobrado real') ||
        !str_contains($financeTrajectory['body'], 'Cuatrimestre')) {
        throw new RuntimeException('La trayectoria no mostró folio, movimiento, referencia y desglose del pago.');
    }
    $receiptDownload = requestPage($curl, $baseUrl . '/finance/receipt-file?id=' . $paymentId);
    if ($receiptDownload['status'] !== 200 ||
        !str_starts_with($receiptDownload['content_type'], 'application/pdf') ||
        !str_starts_with($receiptDownload['body'], '%PDF-')) {
        throw new RuntimeException('No se pudo descargar el comprobante PDF privado del pago.');
    }

    $editPaymentPage = requestPage(
        $curl,
        $baseUrl . '/finance?account_id=' . $accountId . '&edit_payment=' . $paymentId
    );
    if ($editPaymentPage['status'] !== 200 ||
        !str_contains($editPaymentPage['body'], 'Corregir pago') ||
        !str_contains($editPaymentPage['body'], 'Pago parcial de prueba')) {
        throw new RuntimeException('No se pudo abrir el formulario de corrección del pago.');
    }
    $editFinancialPayment = requestPage($curl, $baseUrl . '/finance/edit-payment', [
        'csrf' => csrfFromPage($editPaymentPage['body']),
        'account_id' => (string) $accountId,
        'payment_id' => (string) $paymentId,
        'charge_id' => (string) $chargeId,
        'folio' => $paymentFolio,
        'concept' => 'Pago corregido de prueba',
        'amount' => '200.00',
        'paid_on' => date('Y-m-d'),
        'payment_month' => (int) date('n'),
        'payment_method' => 'transferencia',
        'movement_number' => 'MOV-SMOKE-2',
        'payment_reference' => 'SMOKE-REF-2',
        'notes' => 'Referencia corregida',
    ]);
    $findFinancialPayment->execute(['folio' => $paymentFolio]);
    $financialPayment = $findFinancialPayment->fetch(PDO::FETCH_ASSOC);
    if ($editFinancialPayment['status'] !== 200 || !$financialPayment ||
        (float) $financialPayment['amount'] !== 200.0) {
        throw new RuntimeException('No se pudo corregir un pago vigente.');
    }

    $historyPdf = requestPage($curl, $baseUrl . '/finance/history-pdf?student_id=' . $studentId);
    if ($historyPdf['status'] !== 200 || !str_starts_with($historyPdf['content_type'], 'application/pdf') ||
        !str_starts_with($historyPdf['body'], '%PDF-')) {
        throw new RuntimeException('No se pudo descargar el historial de pagos en PDF.');
    }

    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    $voidPayment = requestPage($curl, $baseUrl . '/finance/void-payment', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'payment_id' => (string) $paymentId,
        'void_reason' => 'Anulación de prueba HTTP.',
    ]);
    $checkPaymentVoid = $pdo->prepare(
        'SELECT status, void_reason FROM ceptri_financial_payments WHERE id = :id'
    );
    $checkPaymentVoid->execute(['id' => $paymentId]);
    $voidedPayment = $checkPaymentVoid->fetch(PDO::FETCH_ASSOC);
    if ($voidPayment['status'] !== 200 || !$voidedPayment ||
        $voidedPayment['status'] !== 'anulado' || $voidedPayment['void_reason'] !== 'Anulación de prueba HTTP.') {
        throw new RuntimeException('No se pudo anular el pago preservando el motivo.');
    }

    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    $settlementFolio = 'SMK-' . strtoupper(bin2hex(random_bytes(5)));
    $settleAccount = requestPage($curl, $baseUrl . '/finance/register-payment', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'charge_id' => (string) $chargeId,
        'folio' => $settlementFolio,
        'concept' => 'Liquidación de prueba',
        'amount' => '950.00',
        'paid_on' => date('Y-m-d'),
        'payment_month' => (int) date('n'),
        'payment_method' => 'efectivo',
        'movement_number' => 'MOV-SMOKE-3',
        'payment_reference' => 'SMOKE-REF-3',
        'notes' => '',
    ]);
    $checkFinancialAccount->execute(['id' => $accountId]);
    $settledAccount = $checkFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if ($settleAccount['status'] !== 200 || !$settledAccount ||
        $settledAccount['status'] !== 'al_corriente') {
        throw new RuntimeException('Al liquidar el saldo, la cuenta no quedó al corriente.');
    }
    $financePage = requestPage($curl, $baseUrl . '/finance?account_id=' . $accountId);
    $setAccountAgreement = requestPage($curl, $baseUrl . '/finance/save-account', [
        'csrf' => csrfFromPage($financePage['body']),
        'account_id' => (string) $accountId,
        'amount_due' => '950.00',
        'status' => 'convenio',
        'status_note' => 'Convenio de prueba',
    ]);
    $checkFinancialAccount->execute(['id' => $accountId]);
    $agreementAccount = $checkFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if ($setAccountAgreement['status'] !== 200 || !$agreementAccount ||
        $agreementAccount['status'] !== 'convenio') {
        throw new RuntimeException('No se pudo editar el estado de cuenta a convenio.');
    }
    $countFinanceEvents = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_financial_events WHERE account_id = :account_id'
    );
    $countFinanceEvents->execute(['account_id' => $accountId]);
    if ((int) $countFinanceEvents->fetchColumn() < 5) {
        throw new RuntimeException('No quedaron auditados los cambios y movimientos financieros de la prueba.');
    }

    $recordsPage = requestPage($curl, $baseUrl . '/records?student_id=' . $studentId);
    if ($recordsPage['status'] !== 200 || !str_contains($recordsPage['body'], 'Revisión de expedientes')) {
        throw new RuntimeException('La pantalla de revisión de expedientes no respondió correctamente.');
    }
    $uploadDocument = requestPage($curl, $baseUrl . '/records/upload', [
        'csrf' => csrfFromPage($recordsPage['body']),
        'student_id' => (string) $studentId,
        'requirement_id' => 'acta',
        'document_file' => new CURLFile($documentTempPath, 'application/pdf', 'acta-smoke.pdf'),
    ]);
    if ($uploadDocument['status'] !== 200 || !str_contains($uploadDocument['body'], 'quedó en revisión')) {
        throw new RuntimeException('No se pudo cargar un documento para revisión.');
    }
    $findDocument = $pdo->prepare(
        'SELECT id, file_key, status FROM ceptri_student_documents
         WHERE student_id = :student_id AND requirement_id = :requirement_id ORDER BY id DESC LIMIT 1'
    );
    $findDocument->execute(['student_id' => $studentId, 'requirement_id' => 'acta']);
    $document = $findDocument->fetch(PDO::FETCH_ASSOC);
    if (!$document || $document['status'] !== 'en_revision') {
        throw new RuntimeException('El documento no quedó persistido con estado En revisión.');
    }
    $documentFileKeys[] = $document['file_key'];
    $viewDocument = requestPage($curl, $baseUrl . '/records/file?id=' . (int) $document['id']);
    if ($viewDocument['status'] !== 200 ||
        !str_contains($viewDocument['content_type'], 'application/pdf') ||
        !str_starts_with($viewDocument['body'], '%PDF-1.4')) {
        throw new RuntimeException('El archivo privado no se pudo consultar mediante la ruta autorizada.');
    }

    $recordsPage = requestPage($curl, $baseUrl . '/records?student_id=' . $studentId);
    $approveDocument = requestPage($curl, $baseUrl . '/records/decide', [
        'csrf' => csrfFromPage($recordsPage['body']),
        'student_id' => (string) $studentId,
        'document_id' => (string) $document['id'],
        'decision' => 'aprobado',
        'observation' => '',
    ]);
    $checkDocumentStatus = $pdo->prepare(
        'SELECT status FROM ceptri_student_documents WHERE id = :id'
    );
    $checkDocumentStatus->execute(['id' => $document['id']]);
    if ($approveDocument['status'] !== 200 || $checkDocumentStatus->fetchColumn() !== 'aprobado') {
        throw new RuntimeException('No se pudo aprobar el documento ni guardar la decisión.');
    }

    $recordsPage = requestPage($curl, $baseUrl . '/records?student_id=' . $studentId);
    $uploadDocument = requestPage($curl, $baseUrl . '/records/upload', [
        'csrf' => csrfFromPage($recordsPage['body']),
        'student_id' => (string) $studentId,
        'requirement_id' => 'acta',
        'document_file' => new CURLFile($documentTempPath, 'application/pdf', 'acta-smoke.pdf'),
    ]);
    $findDocument->execute(['student_id' => $studentId, 'requirement_id' => 'acta']);
    $replacementDocument = $findDocument->fetch(PDO::FETCH_ASSOC);
    if ($uploadDocument['status'] !== 200 || !$replacementDocument ||
        $replacementDocument['status'] !== 'en_revision' || $replacementDocument['id'] === $document['id']) {
        throw new RuntimeException('No se pudo guardar una nueva versión del documento.');
    }
    $documentFileKeys[] = $replacementDocument['file_key'];
    $recordsPage = requestPage($curl, $baseUrl . '/records?student_id=' . $studentId);
    $rejectDocument = requestPage($curl, $baseUrl . '/records/decide', [
        'csrf' => csrfFromPage($recordsPage['body']),
        'student_id' => (string) $studentId,
        'document_id' => (string) $replacementDocument['id'],
        'decision' => 'rechazado',
        'observation' => 'El documento de prueba requiere corrección.',
    ]);
    $checkDocumentStatus->execute(['id' => $replacementDocument['id']]);
    if ($rejectDocument['status'] !== 200 || $checkDocumentStatus->fetchColumn() !== 'rechazado') {
        throw new RuntimeException('No se pudo rechazar el documento ni guardar el motivo.');
    }

    $academicPage = requestPage($curl, $baseUrl . '/academic?period=2026-1');
    if ($academicPage['status'] !== 200 ||
        !str_contains($academicPage['body'], 'Grupos y asignación académica')) {
        throw new RuntimeException('La vista de grupos y asignación académica no respondió correctamente.');
    }
    $subjectQuery = $pdo->prepare(
        'SELECT id FROM ceptri_academic_subjects
         WHERE career = :career AND subject_name = :subject
         LIMIT 1'
    );
    $subjectQuery->execute([
        'career' => 'Especialidad en Derecho Administrativo (EDA)',
        'subject' => 'Derecho Administrativo',
    ]);
    $academicSubjectId = (int) $subjectQuery->fetchColumn();
    if ($academicSubjectId < 1) {
        throw new RuntimeException('La migración académica no instaló el catálogo de materias esperado.');
    }
    $createGroup = requestPage($curl, $baseUrl . '/academic/save-group', [
        'csrf' => csrfFromPage($academicPage['body']),
        'career' => 'Especialidad en Derecho Administrativo (EDA)',
        'period_key' => '2026-1',
        'group_name' => 'Grupo temporal',
        'subject_ids' => [(string) $academicSubjectId],
    ]);
    if ($createGroup['status'] !== 200 || !str_contains($createGroup['body'], 'Grupo temporal')) {
        throw new RuntimeException('No se pudo crear un grupo académico con su materia.');
    }
    $findAcademicGroup = $pdo->prepare(
        'SELECT id FROM ceptri_academic_groups
         WHERE career = :career AND period_key = :period AND group_name = :group_name'
    );
    $findAcademicGroup->execute([
        'career' => 'Especialidad en Derecho Administrativo (EDA)',
        'period' => '2026-1',
        'group_name' => 'Grupo temporal',
    ]);
    $academicGroupId = (int) $findAcademicGroup->fetchColumn();
    if ($academicGroupId < 1) {
        throw new RuntimeException('El grupo creado no quedó persistido en MariaDB.');
    }
    $academicPage = requestPage($curl, $baseUrl . '/academic?period=2026-1');
    $duplicateGroup = requestPage($curl, $baseUrl . '/academic/save-group', [
        'csrf' => csrfFromPage($academicPage['body']),
        'career' => 'Especialidad en Derecho Administrativo (EDA)',
        'period_key' => '2026-1',
        'group_name' => 'Grupo temporal',
        'subject_ids' => [(string) $academicSubjectId],
    ]);
    if ($duplicateGroup['status'] !== 200 ||
        !str_contains($duplicateGroup['body'], 'Ya existe un grupo con ese nombre')) {
        throw new RuntimeException('Se permitió duplicar un grupo para la misma carrera y cuatrimestre.');
    }
    $findGroupSubject = $pdo->prepare(
        'SELECT id FROM ceptri_academic_group_subjects WHERE group_id = :group_id AND subject_id = :subject_id'
    );
    $findGroupSubject->execute(['group_id' => $academicGroupId, 'subject_id' => $academicSubjectId]);
    $groupSubjectId = (int) $findGroupSubject->fetchColumn();
    if ($groupSubjectId < 1) {
        throw new RuntimeException('La materia no quedó relacionada al grupo creado.');
    }

    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $assignTeacherResponse = requestPage($curl, $baseUrl . '/academic/assign-teacher', [
        'csrf' => csrfFromPage($groupPage['body']),
        'group_id' => (string) $academicGroupId,
        'group_subject_id' => (string) $groupSubjectId,
        'teacher_id' => (string) $teacherUserId,
        'period_key' => '2026-1',
    ]);
    $checkTeacher = $pdo->prepare(
        'SELECT teacher_user_id FROM ceptri_academic_teacher_assignments WHERE group_subject_id = :id'
    );
    $checkTeacher->execute(['id' => $groupSubjectId]);
    if ($assignTeacherResponse['status'] !== 200 || (int) $checkTeacher->fetchColumn() !== $teacherUserId ||
        !str_contains($assignTeacherResponse['body'], 'Docente temporal de prueba')) {
        throw new RuntimeException('No se pudo asignar el docente activo a la materia del grupo.');
    }
    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $saveSchedule = requestPage($curl, $baseUrl . '/academic/save-schedule', [
        'csrf' => csrfFromPage($groupPage['body']),
        'group_id' => (string) $academicGroupId,
        'group_subject_id' => (string) $groupSubjectId,
        'period_key' => '2026-1',
        'day_of_week' => '1',
        'start_time' => '08:00',
        'end_time' => '09:30',
        'room' => 'Aula SMK',
    ]);
    $checkSchedule = $pdo->prepare(
        'SELECT room FROM ceptri_academic_group_schedules
         WHERE group_subject_id = :group_subject_id AND day_of_week = 1 AND start_time = "08:00:00"'
    );
    $checkSchedule->execute(['group_subject_id' => $groupSubjectId]);
    if ($saveSchedule['status'] !== 200 || $checkSchedule->fetchColumn() !== 'Aula SMK' ||
        !str_contains($saveSchedule['body'], 'Horario semanal')) {
        throw new RuntimeException('No se pudo registrar el horario semanal de la materia.');
    }

    $findAcademicEnrollment = $pdo->prepare(
        'SELECT id FROM ceptri_student_enrollments WHERE student_id = :student_id AND period_key = :period'
    );
    $findAcademicEnrollment->execute(['student_id' => $studentId, 'period' => '2026-1']);
    $academicEnrollmentId = (int) $findAcademicEnrollment->fetchColumn();
    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $enrollSubject = requestPage($curl, $baseUrl . '/academic/enroll-students', [
        'csrf' => csrfFromPage($groupPage['body']),
        'group_id' => (string) $academicGroupId,
        'enrollment_id' => (string) $academicEnrollmentId,
        'period_key' => '2026-1',
        'group_subject_ids' => [(string) $groupSubjectId],
    ]);
    $checkStudentSubject = $pdo->prepare(
        'SELECT id FROM ceptri_academic_student_subjects
         WHERE enrollment_id = :enrollment_id AND group_subject_id = :group_subject_id'
    );
    $checkStudentSubject->execute([
        'enrollment_id' => $academicEnrollmentId,
        'group_subject_id' => $groupSubjectId,
    ]);
    $studentSubjectId = (int) $checkStudentSubject->fetchColumn();
    if ($enrollSubject['status'] !== 200 || $studentSubjectId < 1 ||
        !str_contains($enrollSubject['body'], $studentRegistration)) {
        throw new RuntimeException(sprintf(
            'No se pudo inscribir el alumno elegible a la materia (HTTP %d, registro %d): %s',
            $enrollSubject['status'],
            $studentSubjectId,
            trim(preg_replace('/\s+/', ' ', strip_tags(substr($enrollSubject['body'], -500))))
        ));
    }

    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $duplicateSubject = requestPage($curl, $baseUrl . '/academic/enroll-students', [
        'csrf' => csrfFromPage($groupPage['body']),
        'group_id' => (string) $academicGroupId,
        'enrollment_id' => (string) $academicEnrollmentId,
        'period_key' => '2026-1',
        'group_subject_ids' => [(string) $groupSubjectId],
    ]);
    if ($duplicateSubject['status'] !== 200 ||
        !str_contains($duplicateSubject['body'], 'ya tiene una o más de esas materias')) {
        throw new RuntimeException('Se permitió duplicar la inscripción de materia del alumno.');
    }

    $report = requestPage($curl, $baseUrl . '/academic/report?group_id=' . $academicGroupId);
    if ($report['status'] !== 200 || !str_starts_with($report['content_type'], 'application/pdf') ||
        !str_starts_with($report['body'], '%PDF-')) {
        throw new RuntimeException('El reporte PDF del grupo no se generó correctamente.');
    }

    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $removeStudentSubject = requestPage($curl, $baseUrl . '/academic/remove-student-subject', [
        'csrf' => csrfFromPage($groupPage['body']),
        'id' => (string) $studentSubjectId,
        'group_id' => (string) $academicGroupId,
    ]);
    $checkRemovedSubject = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_academic_student_subjects WHERE id = :id'
    );
    $checkRemovedSubject->execute(['id' => $studentSubjectId]);
    if ($removeStudentSubject['status'] !== 200 || (int) $checkRemovedSubject->fetchColumn() !== 0) {
        throw new RuntimeException('No se pudo retirar una inscripción académica.');
    }
    $groupPage = requestPage($curl, $baseUrl . '/academic?period=2026-1&group_id=' . $academicGroupId);
    $removeTeacher = requestPage($curl, $baseUrl . '/academic/remove-teacher', [
        'csrf' => csrfFromPage($groupPage['body']),
        'id' => (string) $groupSubjectId,
        'group_id' => (string) $academicGroupId,
    ]);
    $checkRemovedTeacher = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_academic_teacher_assignments WHERE group_subject_id = :id'
    );
    $checkRemovedTeacher->execute(['id' => $groupSubjectId]);
    if ($removeTeacher['status'] !== 200 || (int) $checkRemovedTeacher->fetchColumn() !== 0) {
        throw new RuntimeException('No se pudo retirar la asignación docente.');
    }

    $studentPage = requestPage($curl, $baseUrl . '/students?edit=' . $studentId);
    $editStudent = requestPage($curl, $baseUrl . '/students/save', [
        'csrf' => csrfFromPage($studentPage['body']),
        'student_id' => (string) $studentId,
        'matricula' => $studentRegistration,
        'nombre_completo' => 'Alumno temporal actualizado',
        'email' => strtolower($studentRegistration) . '@example.invalid',
        'telefono' => '722 123 4567',
        'carrera' => 'Especialidad en Derecho Administrativo (EDA)',
        'estado' => 'activo',
    ]);
    $checkStudentName = $pdo->prepare('SELECT nombre_completo FROM ceptri_students WHERE id = :id');
    $checkStudentName->execute(['id' => $studentId]);
    if ($editStudent['status'] !== 200 || $checkStudentName->fetchColumn() !== 'Alumno temporal actualizado') {
        throw new RuntimeException('No se pudo actualizar el expediente del alumno.');
    }

    $studentPage = requestPage($curl, $baseUrl . '/students?edit=' . $studentId);
    $addEnrollment = requestPage($curl, $baseUrl . '/students/enroll', [
        'csrf' => csrfFromPage($studentPage['body']),
        'student_id' => (string) $studentId,
        'period_key' => '2027-2',
    ]);
    if ($addEnrollment['status'] !== 200) {
        throw new RuntimeException('No se pudo agregar una inscripción de cuatrimestre posterior.');
    }
    $checkEnrollmentCount = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_student_enrollments WHERE student_id = :student_id'
    );
    $checkEnrollmentCount->execute(['student_id' => $studentId]);
    if ((int) $checkEnrollmentCount->fetchColumn() !== 2) {
        throw new RuntimeException('La inscripción posterior no quedó registrada.');
    }
    $findFinancialAccount->execute(['student_id' => $studentId, 'period' => '2027-2']);
    $newPeriodAccount = $findFinancialAccount->fetch(PDO::FETCH_ASSOC);
    if (!$newPeriodAccount || $newPeriodAccount['status'] !== 'adeudo') {
        throw new RuntimeException('La reinscripción no generó una cuenta de adeudo para el nuevo cuatrimestre.');
    }
    $generationFinancePage = requestPage(
        $curl,
        $baseUrl . '/finance?generation=2025-2026&period=2027-2&career=' .
            rawurlencode('Especialidad en Derecho Administrativo (EDA)')
    );
    $studentRegistrationCell = '<td><strong>' .
        htmlspecialchars($studentRegistration, ENT_QUOTES, 'UTF-8') . '</strong></td>';
    if ($generationFinancePage['status'] !== 200 ||
        !str_contains($generationFinancePage['body'], 'name="generation"') ||
        !str_contains($generationFinancePage['body'], 'value="2025-2026" selected') ||
        !str_contains($generationFinancePage['body'], $studentRegistrationCell)) {
        throw new RuntimeException('El filtro de generación no combinó correctamente el año, cuatrimestre y carrera.');
    }
    $academicStatusFinancePage = requestPage(
        $curl,
        $baseUrl . '/finance?academic_status=activo&generation=2025-2026&period=2027-2&career=' .
            rawurlencode('Especialidad en Derecho Administrativo (EDA)')
    );
    if ($academicStatusFinancePage['status'] !== 200 ||
        !str_contains($academicStatusFinancePage['body'], 'name="academic_status"') ||
        !str_contains($academicStatusFinancePage['body'], 'value="activo" selected') ||
        !str_contains($academicStatusFinancePage['body'], $studentRegistrationCell) ||
        !str_contains($academicStatusFinancePage['body'], 'Estado académico')) {
        throw new RuntimeException('El filtro académico de Finanzas no combinó estado, generación, cuatrimestre y carrera.');
    }
    $inactiveAcademicStatusFinancePage = requestPage(
        $curl,
        $baseUrl . '/finance?academic_status=baja&generation=2025-2026&period=2027-2&career=' .
            rawurlencode('Especialidad en Derecho Administrativo (EDA)')
    );
    if (!str_contains($inactiveAcademicStatusFinancePage['body'], 'value="baja" selected') ||
        str_contains($inactiveAcademicStatusFinancePage['body'], $studentRegistrationCell)) {
        throw new RuntimeException('El filtro académico de Finanzas incluyó un alumno Activo al solicitar Baja.');
    }
    $otherFinanceGenerationQuery = $pdo->prepare(
        'SELECT DISTINCT generation_year FROM ceptri_students
         WHERE generation_year <> :generation_year
         ORDER BY generation_year DESC LIMIT 1'
    );
    $otherFinanceGenerationQuery->execute(['generation_year' => 2025]);
    $otherFinanceGeneration = $otherFinanceGenerationQuery->fetchColumn();
    if ($otherFinanceGeneration !== false) {
        $otherFinanceGenerationLabel = (int) $otherFinanceGeneration . '-' . ((int) $otherFinanceGeneration + 1);
        $otherGenerationFinancePage = requestPage(
            $curl,
            $baseUrl . '/finance?generation=' . rawurlencode($otherFinanceGenerationLabel) . '&period=2027-2'
        );
        if (!str_contains(
            $otherGenerationFinancePage['body'],
            'value="' . $otherFinanceGenerationLabel . '" selected'
        ) || str_contains($otherGenerationFinancePage['body'], $studentRegistrationCell)) {
            throw new RuntimeException('El filtro de generación incluyó un alumno de otra cohorte.');
        }
    }

    $studentPage = requestPage($curl, $baseUrl . '/students?edit=' . $studentId);
    $duplicateEnrollment = requestPage($curl, $baseUrl . '/students/enroll', [
        'csrf' => csrfFromPage($studentPage['body']),
        'student_id' => (string) $studentId,
        'period_key' => '2027-2',
    ]);
    if ($duplicateEnrollment['status'] !== 200 ||
        !str_contains($duplicateEnrollment['body'], 'ya tiene una inscripción registrada')) {
        throw new RuntimeException('Se aceptó una inscripción duplicada para el mismo cuatrimestre.');
    }

    $self = $pdo->prepare(
        'SELECT username, email, nombre_completo FROM bee_users WHERE id = :user_id'
    );
    $self->execute(['user_id' => $userId]);
    $selfAccount = $self->fetch(PDO::FETCH_ASSOC);
    $usersPage = requestPage($curl, $baseUrl . '/admin/users');
    $selfUpdate = requestPage($curl, $baseUrl . '/admin/manage-users', [
        'csrf' => csrfFromPage($usersPage['body']),
        'user_id' => (string) $userId,
        'nombre_completo' => $selfAccount['nombre_completo'],
        'username' => $selfAccount['username'],
        'email' => $selfAccount['email'],
        'role_slug' => 'administrador',
    ]);
    $selfStatus = $pdo->prepare('SELECT activo FROM bee_users WHERE id = :user_id');
    $selfStatus->execute(['user_id' => $userId]);
    if ($selfUpdate['status'] !== 200 || (int) $selfStatus->fetchColumn() !== 1 ||
        !str_contains($selfUpdate['body'], 'No puedes desactivar tu cuenta')) {
        throw new RuntimeException('La administración permitió desactivar la cuenta administradora actual.');
    }

    $logout = requestPage($curl, $baseUrl . '/auth/logout', ['csrf' => $adminCsrf]);
    if ($logout['status'] !== 200 || !str_ends_with($logout['url'], '/auth') ||
        !str_contains($logout['body'], 'Iniciar sesión')) {
        throw new RuntimeException('El cierre de sesión no redirigió correctamente al acceso.');
    }

    $restrictedLogin = requestPage($curl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($logout['body']),
        'identifier' => $managedUsername,
        'password' => $managedPassword,
    ]);
    $studentAccessDenied = requestPage($curl, $baseUrl . '/students');
    if ($studentAccessDenied['status'] !== 403) {
        throw new RuntimeException(sprintf(
            'La prueba de autorización respondió HTTP %d en %s, no HTTP 403.',
            $studentAccessDenied['status'],
            (string) parse_url($studentAccessDenied['url'], PHP_URL_PATH)
        ));
    }
    $academicAccessDenied = requestPage($curl, $baseUrl . '/academic');
    if ($academicAccessDenied['status'] !== 403) {
        throw new RuntimeException('Una cuenta sin academic.assign pudo consultar grupos y asignaciones.');
    }
    $financeAccessDenied = requestPage($curl, $baseUrl . '/finance');
    if ($financeAccessDenied['status'] !== 403) {
        throw new RuntimeException('Una cuenta sin finance.view pudo consultar cuentas financieras.');
    }
    $recordsAccessDenied = requestPage($curl, $baseUrl . '/records');
    if ($recordsAccessDenied['status'] !== 403) {
        throw new RuntimeException('Una cuenta sin records.review pudo consultar expedientes escolares.');
    }
    $documentFileAccessDenied = requestPage(
        $curl,
        $baseUrl . '/records/file?id=' . (int) $document['id']
    );
    if ($documentFileAccessDenied['status'] !== 403) {
        throw new RuntimeException('Una cuenta sin records.review pudo consultar un archivo documental privado.');
    }

    $controlRoleId = $pdo->query("SELECT id FROM bee_roles WHERE slug = 'control-escolar'")->fetchColumn();
    if ($controlRoleId === false) {
        throw new RuntimeException('No existe el rol Control Escolar para comprobar su acceso al módulo.');
    }
    $insertControlUser = $pdo->prepare(
        'INSERT INTO bee_users (username, password, email, nombre_completo)
         VALUES (:username, :password, :email, :name)'
    );
    $insertControlUser->execute([
        'username' => $controlUsername,
        'password' => password_hash($controlPassword . $_ENV['AUTH_SALT'], PASSWORD_BCRYPT),
        'email' => $controlUsername . '@example.invalid',
        'name' => 'Cuenta temporal de Control Escolar',
    ]);
    $controlUserId = (int) $pdo->lastInsertId();
    $assignControlRole = $pdo->prepare(
        'INSERT INTO ceptri_user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $assignControlRole->execute(['user_id' => $controlUserId, 'role_id' => (int) $controlRoleId]);

    $controlCurl = curl_init();
    if ($controlCurl === false) {
        throw new RuntimeException('No se pudo iniciar la sesión HTTP de prueba para Control Escolar.');
    }
    curl_setopt_array($controlCurl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'CEPTRI local control-school smoke test',
    ]);
    $controlLoginPage = requestPage($controlCurl, $baseUrl . '/auth');
    $controlLogin = requestPage($controlCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($controlLoginPage['body']),
        'identifier' => $controlUsername,
        'password' => $controlPassword,
    ]);
    if ($controlLogin['status'] !== 200 ||
        !str_ends_with($controlLogin['url'], '/academic') ||
        !str_contains($controlLogin['body'], 'Grupos y asignación académica') ||
        !str_contains($controlLogin['body'], 'Revisión de expedientes') ||
        !str_contains($controlLogin['body'], 'Padrón de alumnos') ||
        !str_contains($controlLogin['body'], 'Grupos y asignaciones') ||
        str_contains($controlLogin['body'], 'Usuarios y cuentas')) {
        throw new RuntimeException(sprintf(
            'El rol Control Escolar no recibió su menú autorizado (HTTP %d, ruta %s).',
            $controlLogin['status'],
            (string) parse_url($controlLogin['url'], PHP_URL_PATH)
        ));
    }
    $controlFinanceAccess = requestPage($controlCurl, $baseUrl . '/finance');
    if (str_contains($controlLogin['body'], '>Finanzas</span>') ||
        $controlFinanceAccess['status'] !== 403) {
        throw new RuntimeException('El rol Control Escolar recibió acceso no autorizado a Finanzas.');
    }
    $controlHome = requestPage($controlCurl, $baseUrl . '/auth');
    if ($controlHome['status'] !== 200 || !str_ends_with($controlHome['url'], '/academic')) {
        throw new RuntimeException('Una sesión de Control Escolar no regresó a grupos y asignaciones al abrir /auth.');
    }

    $restoreTeacherAssignment = $pdo->prepare(
        'INSERT INTO ceptri_academic_teacher_assignments (group_subject_id, teacher_user_id, assigned_by)
         VALUES (:group_subject_id, :teacher_id, :assigned_by)'
    );
    $restoreTeacherAssignment->execute([
        'group_subject_id' => $groupSubjectId,
        'teacher_id' => $teacherUserId,
        'assigned_by' => $userId,
    ]);
    $restoreStudentSubject = $pdo->prepare(
        'INSERT INTO ceptri_academic_student_subjects (enrollment_id, group_subject_id, created_by)
         VALUES (:enrollment_id, :group_subject_id, :created_by)'
    );
    $restoreStudentSubject->execute([
        'enrollment_id' => $academicEnrollmentId,
        'group_subject_id' => $groupSubjectId,
        'created_by' => $userId,
    ]);

    $teacherCurl = curl_init();
    if ($teacherCurl === false) {
        throw new RuntimeException('No se pudo iniciar la sesión HTTP de prueba para Docencia.');
    }
    curl_setopt_array($teacherCurl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'CEPTRI local teacher smoke test',
    ]);
    $teacherLoginPage = requestPage($teacherCurl, $baseUrl . '/auth');
    $teacherLogin = requestPage($teacherCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($teacherLoginPage['body']),
        'identifier' => $teacherUsername,
        'password' => $teacherPassword,
    ]);
    if ($teacherLogin['status'] !== 200 || !str_ends_with($teacherLogin['url'], '/teacher')) {
        throw new RuntimeException(sprintf(
            'El docente no pudo iniciar sesión (HTTP %d, ruta %s): %s',
            $teacherLogin['status'],
            (string) parse_url($teacherLogin['url'], PHP_URL_PATH),
            trim(preg_replace('/\s+/', ' ', strip_tags(substr($teacherLogin['body'], -500))))
        ));
    }
    $teacherPage = requestPage(
        $teacherCurl,
        $baseUrl . '/teacher?period=2026-1&assignment_id=' . $groupSubjectId
    );
    if ($teacherPage['status'] !== 200 || !str_contains($teacherPage['body'], 'Aula SMK')) {
        $assignmentDiagnostic = $pdo->prepare(
            'SELECT COUNT(*) FROM ceptri_academic_teacher_assignments ta
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ta.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             WHERE ta.teacher_user_id = :teacher_id AND g.period_key = "2026-1" AND gs.id = :group_subject_id'
        );
        $assignmentDiagnostic->execute([
            'teacher_id' => $teacherUserId,
            'group_subject_id' => $groupSubjectId,
        ]);
        throw new RuntimeException(sprintf(
            'El docente no pudo consultar el horario (HTTP %d, asignaciones DB %d): %s',
            $teacherPage['status'],
            (int) $assignmentDiagnostic->fetchColumn(),
            trim(preg_replace('/\s+/', ' ', strip_tags(substr($teacherPage['body'], -500))))
        ));
    }
    $attendanceDate = date('Y-m-d');
    $saveAttendance = requestPage($teacherCurl, $baseUrl . '/teacher/save-attendance', [
        'csrf' => csrfFromPage($teacherPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'period' => '2026-1',
        'attendance_date' => $attendanceDate,
        'status[' . $academicEnrollmentId . ']' => 'presente',
        'observation[' . $academicEnrollmentId . ']' => 'Asistencia de prueba',
    ]);
    $checkAttendance = $pdo->prepare(
        'SELECT status FROM ceptri_academic_attendance
         WHERE group_subject_id = :group_subject_id AND enrollment_id = :enrollment_id AND attendance_date = :date'
    );
    $checkAttendance->execute([
        'group_subject_id' => $groupSubjectId,
        'enrollment_id' => $academicEnrollmentId,
        'date' => $attendanceDate,
    ]);
    if ($saveAttendance['status'] !== 200 || $checkAttendance->fetchColumn() !== 'presente') {
        throw new RuntimeException('El docente no pudo guardar la asistencia de su alumno asignado.');
    }
    $saveGrades = requestPage($teacherCurl, $baseUrl . '/teacher/save-grades', [
        'csrf' => csrfFromPage($teacherPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'period' => '2026-1',
        'grades[' . $academicEnrollmentId . '][partial_1]' => '8.00',
        'grades[' . $academicEnrollmentId . '][partial_2]' => '9.00',
        'grades[' . $academicEnrollmentId . '][partial_3]' => '10.00',
    ]);
    $checkGrades = $pdo->prepare(
        'SELECT partial_1, partial_2, partial_3 FROM ceptri_academic_grades
         WHERE group_subject_id = :group_subject_id AND enrollment_id = :enrollment_id'
    );
    $checkGrades->execute(['group_subject_id' => $groupSubjectId, 'enrollment_id' => $academicEnrollmentId]);
    $gradeRow = $checkGrades->fetch(PDO::FETCH_ASSOC);
    if ($saveGrades['status'] !== 200 || !$gradeRow ||
        (float) $gradeRow['partial_1'] !== 8.0 || (float) $gradeRow['partial_2'] !== 9.0 ||
        (float) $gradeRow['partial_3'] !== 10.0) {
        throw new RuntimeException('El docente no pudo guardar los tres parciales de su materia.');
    }
    $teacherPage = requestPage($teacherCurl, $baseUrl . '/teacher?period=2026-1&assignment_id=' . $groupSubjectId);
    $badSignature = requestPage($teacherCurl, $baseUrl . '/teacher/submit-acta', [
        'csrf' => csrfFromPage($teacherPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'period' => '2026-1',
        'signature_password' => 'incorrecta',
    ]);
    $checkActa = $pdo->prepare('SELECT status FROM ceptri_academic_actas WHERE group_subject_id = :id');
    $checkActa->execute(['id' => $groupSubjectId]);
    if ($badSignature['status'] !== 200 || $checkActa->fetchColumn() !== 'borrador') {
        throw new RuntimeException('El sistema firmó un acta con una contraseña incorrecta.');
    }
    $teacherPage = requestPage($teacherCurl, $baseUrl . '/teacher?period=2026-1&assignment_id=' . $groupSubjectId);
    $submitActa = requestPage($teacherCurl, $baseUrl . '/teacher/submit-acta', [
        'csrf' => csrfFromPage($teacherPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'period' => '2026-1',
        'signature_password' => $teacherPassword,
    ]);
    $checkActa->execute(['id' => $groupSubjectId]);
    if ($submitActa['status'] !== 200 || $checkActa->fetchColumn() !== 'enviada') {
        throw new RuntimeException('El docente no pudo firmar y enviar el acta completa.');
    }
    $actsPage = requestPage($controlCurl, $baseUrl . '/acts?acta_id=' . $groupSubjectId);
    if ($actsPage['status'] !== 200 || !str_contains($actsPage['body'], 'Recepción y revisión de actas')) {
        throw new RuntimeException('Control Escolar no pudo consultar el acta enviada.');
    }
    $returnActa = requestPage($controlCurl, $baseUrl . '/acts/decide', [
        'csrf' => csrfFromPage($actsPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'decision' => 'rechazada',
        'observation' => 'Revisión temporal de prueba.',
    ]);
    $checkActa->execute(['id' => $groupSubjectId]);
    if ($returnActa['status'] !== 200 || $checkActa->fetchColumn() !== 'rechazada') {
        throw new RuntimeException('Control Escolar no pudo devolver el acta con observación.');
    }
    $teacherPage = requestPage($teacherCurl, $baseUrl . '/teacher?period=2026-1&assignment_id=' . $groupSubjectId);
    $resubmitActa = requestPage($teacherCurl, $baseUrl . '/teacher/submit-acta', [
        'csrf' => csrfFromPage($teacherPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'period' => '2026-1',
        'signature_password' => $teacherPassword,
    ]);
    $checkActa->execute(['id' => $groupSubjectId]);
    if ($resubmitActa['status'] !== 200 || $checkActa->fetchColumn() !== 'enviada') {
        throw new RuntimeException('El docente no pudo reenviar el acta devuelta.');
    }
    $actsPage = requestPage($controlCurl, $baseUrl . '/acts?acta_id=' . $groupSubjectId);
    $approveActa = requestPage($controlCurl, $baseUrl . '/acts/decide', [
        'csrf' => csrfFromPage($actsPage['body']),
        'assignment_id' => (string) $groupSubjectId,
        'decision' => 'aprobada',
        'observation' => '',
    ]);
    $checkActa->execute(['id' => $groupSubjectId]);
    if ($approveActa['status'] !== 200 || $checkActa->fetchColumn() !== 'aprobada') {
        throw new RuntimeException('Control Escolar no pudo aprobar el acta completa.');
    }
    $officialActaPdf = requestPage($controlCurl, $baseUrl . '/acts/pdf?assignment_id=' . $groupSubjectId);
    if ($officialActaPdf['status'] !== 200 ||
        !str_starts_with($officialActaPdf['content_type'], 'application/pdf') ||
        !str_starts_with($officialActaPdf['body'], '%PDF-')) {
        throw new RuntimeException('No se pudo descargar el acta oficial aprobada en PDF.');
    }

    $studentRoleId = $pdo->query("SELECT id FROM bee_roles WHERE slug = 'alumno'")->fetchColumn();
    if ($studentRoleId === false) {
        throw new RuntimeException('No existe el rol Alumno para comprobar el portal.');
    }
    $insertPortalUser = $pdo->prepare(
        'INSERT INTO bee_users (username, password, email, nombre_completo)
         VALUES (:username, :password, :email, :name)'
    );
    $insertPortalUser->execute([
        'username' => $studentPortalUsername,
        'password' => password_hash($studentPortalPassword . $_ENV['AUTH_SALT'], PASSWORD_BCRYPT),
        'email' => $studentPortalUsername . '@example.invalid',
        'name' => 'Alumno temporal de prueba',
    ]);
    $studentPortalUserId = (int) $pdo->lastInsertId();
    $assignPortalRole = $pdo->prepare(
        'INSERT INTO ceptri_user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $assignPortalRole->execute(['user_id' => $studentPortalUserId, 'role_id' => (int) $studentRoleId]);
    $linkPortalAccount = $pdo->prepare(
        'INSERT INTO ceptri_student_portal_accounts (user_id, student_id, linked_by)
         VALUES (:user_id, :student_id, :linked_by)'
    );
    $linkPortalAccount->execute([
        'user_id' => $studentPortalUserId,
        'student_id' => $studentId,
        'linked_by' => $controlUserId,
    ]);
    $studentPortalCurl = curl_init();
    if ($studentPortalCurl === false) {
        throw new RuntimeException('No se pudo iniciar la sesión HTTP de prueba del portal del alumno.');
    }
    curl_setopt_array($studentPortalCurl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'CEPTRI local student portal smoke test',
    ]);
    $studentLoginPage = requestPage($studentPortalCurl, $baseUrl . '/auth');
    $studentLogin = requestPage($studentPortalCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($studentLoginPage['body']),
        'identifier' => $studentPortalUsername,
        'password' => $studentPortalPassword,
    ]);
    if ($studentLogin['status'] !== 200 || !str_ends_with($studentLogin['url'], '/portal')) {
        throw new RuntimeException('El alumno no pudo consultar su portal, horario e inscripción vinculados.');
    }
    $studentPortalHome = requestPage($studentPortalCurl, $baseUrl . '/portal?period=2026-1');
    if ($studentPortalHome['status'] !== 200 ||
        !str_contains($studentPortalHome['body'], $studentRegistration) ||
        !str_contains($studentPortalHome['body'], 'Aula SMK')) {
        throw new RuntimeException('El alumno no pudo consultar su horario del cuatrimestre e inscripción vinculados.');
    }
    $gradesPortal = requestPage($studentPortalCurl, $baseUrl . '/portal?section=grades&period=2026-1');
    if ($gradesPortal['status'] !== 200 || !str_contains($gradesPortal['body'], 'Calificaciones y asistencia') ||
        !str_contains($gradesPortal['body'], '10.0')) {
        throw new RuntimeException('El alumno no pudo consultar sus calificaciones del cuatrimestre.');
    }
    $profilePage = requestPage($studentPortalCurl, $baseUrl . '/portal?section=profile');
    $saveProfile = requestPage($studentPortalCurl, $baseUrl . '/portal/save-profile', [
        'csrf' => csrfFromPage($profilePage['body']),
        'email' => strtolower($studentRegistration) . '-updated@example.invalid',
        'email_confirmation' => strtolower($studentRegistration) . '-updated@example.invalid',
        'home_phone' => '7221234567',
        'work_phone' => '',
        'mobile_phone' => '7227654321',
        'address_state' => 'Estado de prueba',
        'address_municipality' => 'Municipio de prueba',
        'address_neighborhood' => 'Centro',
        'address_street' => 'Calle de prueba',
        'address_exterior' => '10',
        'address_interior' => '',
        'address_between_1' => '',
        'address_between_2' => '',
        'address_references' => 'Referencia de prueba',
    ]);
    $checkProfile = $pdo->prepare(
        'SELECT s.email, profile.address_municipality
         FROM ceptri_students s
         LEFT JOIN ceptri_student_profiles profile ON profile.student_id = s.id
         WHERE s.id = :student_id'
    );
    $checkProfile->execute(['student_id' => $studentId]);
    $profileRow = $checkProfile->fetch(PDO::FETCH_ASSOC);
    if ($saveProfile['status'] !== 200 || !$profileRow ||
        $profileRow['email'] !== strtolower($studentRegistration) . '-updated@example.invalid' ||
        $profileRow['address_municipality'] !== 'Municipio de prueba') {
        throw new RuntimeException('El alumno no pudo actualizar sus datos de contacto y domicilio.');
    }
    $documentsPortal = requestPage($studentPortalCurl, $baseUrl . '/portal?section=documents');
    $portalUpload = requestPage($studentPortalCurl, $baseUrl . '/portal/upload-document', [
        'csrf' => csrfFromPage($documentsPortal['body']),
        'requirement_id' => 'acta',
        'document_file' => new CURLFile($documentTempPath, 'application/pdf', 'portal-smoke.pdf'),
    ]);
    $findPortalDocument = $pdo->prepare(
        'SELECT id, file_key, status FROM ceptri_student_documents
         WHERE student_id = :student_id AND requirement_id = "acta"
         ORDER BY id DESC LIMIT 1'
    );
    $findPortalDocument->execute(['student_id' => $studentId]);
    $portalDocument = $findPortalDocument->fetch(PDO::FETCH_ASSOC);
    if ($portalUpload['status'] !== 200 || !$portalDocument ||
        $portalDocument['status'] !== 'en_revision' || $portalDocument['file_key'] === '') {
        throw new RuntimeException('El alumno no pudo cargar su documento privado para revisión.');
    }
    $documentFileKeys[] = $portalDocument['file_key'];
    $portalDocumentFile = requestPage(
        $studentPortalCurl,
        $baseUrl . '/portal/document-file?id=' . (int) $portalDocument['id']
    );
    if ($portalDocumentFile['status'] !== 200 ||
        !str_starts_with($portalDocumentFile['content_type'], 'application/pdf') ||
        !str_starts_with($portalDocumentFile['body'], '%PDF-')) {
        throw new RuntimeException('El alumno vinculado no pudo consultar su archivo documental privado.');
    }
    if (requestPage($studentPortalCurl, $baseUrl . '/finance')['status'] !== 403 ||
        requestPage($studentPortalCurl, $baseUrl . '/acts')['status'] !== 403) {
        throw new RuntimeException('El alumno recibió acceso a módulos ajenos a sus permisos.');
    }

    $sessionPrimaryCurl = curl_init();
    $sessionCurl = curl_init();
    if ($sessionPrimaryCurl === false || $sessionCurl === false) {
        throw new RuntimeException('No se pudieron iniciar las sesiones HTTP para probar la concurrencia.');
    }
    foreach ([$sessionPrimaryCurl, $sessionCurl] as $sessionTestCurl) {
        curl_setopt_array($sessionTestCurl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'CEPTRI local session smoke test',
        ]);
    }
    $primaryLoginPage = requestPage($sessionPrimaryCurl, $baseUrl . '/auth');
    $primaryLogin = requestPage($sessionPrimaryCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($primaryLoginPage['body']),
        'identifier' => $username,
        'password' => $password,
    ]);
    if ($primaryLogin['status'] !== 200 || !str_ends_with($primaryLogin['url'], '/admin')) {
        throw new RuntimeException('No se pudo iniciar la sesión principal para probar la concurrencia.');
    }
    $secondLoginPage = requestPage($sessionCurl, $baseUrl . '/auth');
    $secondLogin = requestPage($sessionCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($secondLoginPage['body']),
        'identifier' => $username,
        'password' => $password,
    ]);
    if ($secondLogin['status'] !== 200 || !str_ends_with($secondLogin['url'], '/auth') ||
        !str_contains(
            $secondLogin['body'],
            'Esta cuenta ya está abierta o activa, debe esperar 20 minutos si dejó la sesión activa en otro lado'
        )) {
        throw new RuntimeException('El inicio de sesión concurrente no fue bloqueado con el mensaje esperado.');
    }

    $primarySessionAfterDeniedLogin = requestPage($sessionPrimaryCurl, $baseUrl . '/admin');
    if ($primarySessionAfterDeniedLogin['status'] !== 200 ||
        !str_ends_with($primarySessionAfterDeniedLogin['url'], '/admin') ||
        !str_contains($primarySessionAfterDeniedLogin['body'], 'Administración CEPTRI')) {
        throw new RuntimeException('El inicio de sesión rechazado afectó la sesión que ya estaba activa.');
    }

    $expireSession = $pdo->prepare(
        'UPDATE ceptri_user_sessions SET last_activity = :last_activity WHERE user_id = :user_id'
    );
    $expireSession->execute([
        'last_activity' => time() - 1200,
        'user_id' => $userId,
    ]);
    $expiredSession = requestPage($sessionPrimaryCurl, $baseUrl . '/admin');
    if (!str_ends_with($expiredSession['url'], '/auth/expired?reason=inactive') ||
        !str_contains($expiredSession['body'], 'Su sesión ha expirado por inactividad')) {
        throw new RuntimeException('Una sesión inactiva por 20 minutos no fue finalizada correctamente.');
    }
    $activeSessionCount = $pdo->prepare(
        'SELECT COUNT(*) FROM ceptri_user_sessions WHERE user_id = :user_id'
    );
    $activeSessionCount->execute(['user_id' => $userId]);
    if ((int) $activeSessionCount->fetchColumn() !== 0) {
        throw new RuntimeException('La expiración por inactividad no limpió el registro de sesión activa.');
    }

    $reauthPage = requestPage($sessionPrimaryCurl, $baseUrl . '/auth');
    $reauth = requestPage($sessionPrimaryCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($reauthPage['body']),
        'identifier' => $username,
        'password' => $password,
    ]);
    if ($reauth['status'] !== 200 || !str_ends_with($reauth['url'], '/admin')) {
        throw new RuntimeException('El usuario no pudo volver a autenticarse inmediatamente tras la expiración.');
    }

    $financeRoleId = $pdo->query("SELECT id FROM bee_roles WHERE slug = 'finanzas'")->fetchColumn();
    if ($financeRoleId === false) {
        throw new RuntimeException('No existe el rol Finanzas para comprobar el acceso al módulo.');
    }
    $insertFinanceUser = $pdo->prepare(
        'INSERT INTO bee_users (username, password, email, nombre_completo)
         VALUES (:username, :password, :email, :name)'
    );
    $insertFinanceUser->execute([
        'username' => $financeUsername,
        'password' => password_hash($financePassword . $_ENV['AUTH_SALT'], PASSWORD_BCRYPT),
        'email' => $financeUsername . '@example.invalid',
        'name' => 'Cuenta temporal de Finanzas',
    ]);
    $financeUserId = (int) $pdo->lastInsertId();
    $assignFinanceRole = $pdo->prepare(
        'INSERT INTO ceptri_user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $assignFinanceRole->execute(['user_id' => $financeUserId, 'role_id' => (int) $financeRoleId]);

    $financeCurl = curl_init();
    if ($financeCurl === false) {
        throw new RuntimeException('No se pudo iniciar la sesión HTTP de prueba para Finanzas.');
    }
    curl_setopt_array($financeCurl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'CEPTRI local finance smoke test',
    ]);
    $financeLoginPage = requestPage($financeCurl, $baseUrl . '/auth');
    $financeLogin = requestPage($financeCurl, $baseUrl . '/auth/login', [
        'csrf' => csrfFromPage($financeLoginPage['body']),
        'identifier' => $financeUsername,
        'password' => $financePassword,
    ]);
    if ($financeLogin['status'] !== 200 ||
        !str_ends_with($financeLogin['url'], '/finance') ||
        !str_contains($financeLogin['body'], 'Administración de pagos y registro de alumnos') ||
        !str_contains($financeLogin['body'], '>Finanzas</span>')) {
        throw new RuntimeException(sprintf(
            'El rol Finanzas no recibió su espacio autorizado (HTTP %d, ruta %s).',
            $financeLogin['status'],
            (string) parse_url($financeLogin['url'], PHP_URL_PATH)
        ));
    }
    $financeStudentHistory = requestPage($financeCurl, $baseUrl . '/finance/history-pdf?student_id=' . $studentId);
    if ($financeStudentHistory['status'] !== 200 ||
        !str_starts_with($financeStudentHistory['content_type'], 'application/pdf') ||
        !str_starts_with($financeStudentHistory['body'], '%PDF-')) {
        throw new RuntimeException('El rol Finanzas no pudo exportar el historial de pagos permitido.');
    }
    $financeRestrictedResponses = [
        requestPage($financeCurl, $baseUrl . '/students'),
        requestPage($financeCurl, $baseUrl . '/academic'),
        requestPage($financeCurl, $baseUrl . '/records'),
    ];
    if (array_filter($financeRestrictedResponses, static fn (array $response): bool => $response['status'] !== 403)) {
        throw new RuntimeException(sprintf(
            'El rol Finanzas recibió acceso a un módulo fuera de sus permisos (HTTP %d, %d, %d).',
            $financeRestrictedResponses[0]['status'],
            $financeRestrictedResponses[1]['status'],
            $financeRestrictedResponses[2]['status']
        ));
    }

    echo "Pruebas HTTP OK: administración, padrón, expediente digital, Finanzas, portal alumno, perfil, horarios, asistencia, calificaciones, actas con firma y revisión, PDF, CSRF, permisos, sesión única y expiración tras 20 minutos.\n";
} finally {
    $receiptStorageDirectory = dirname(__DIR__) . '/private/finance-receipts';
    foreach (array_unique($financeReceiptFileKeys) as $fileKey) {
        if (preg_match('/\A[a-f0-9]{64}\.pdf\z/', $fileKey) &&
            is_file($receiptStorageDirectory . DIRECTORY_SEPARATOR . $fileKey) &&
            !unlink($receiptStorageDirectory . DIRECTORY_SEPARATOR . $fileKey)) {
            error_log('No se pudo limpiar el comprobante de prueba ' . $fileKey);
        }
    }
    if ($studentId !== null && $documentFileKeys) {
        $storageDirectory = dirname(__DIR__) . '/private/student-documents';
        foreach (array_unique($documentFileKeys) as $fileKey) {
            if (preg_match('/\A[a-f0-9]{64}\.(pdf|jpg|jpeg|png)\z/', $fileKey) &&
                is_file($storageDirectory . DIRECTORY_SEPARATOR . $fileKey) &&
                !unlink($storageDirectory . DIRECTORY_SEPARATOR . $fileKey)) {
                error_log('No se pudo limpiar el archivo de prueba ' . $fileKey);
            }
        }
    }
    if ($academicGroupId !== null) {
        $deleteGroup = $pdo->prepare('DELETE FROM ceptri_academic_groups WHERE id = :group_id');
        $deleteGroup->execute(['group_id' => $academicGroupId]);
    }
    if ($controlUserId !== null) {
        $deleteControlUser = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteControlUser->execute(['user_id' => $controlUserId]);
    }
    if ($financeUserId !== null) {
        $deleteFinanceUser = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteFinanceUser->execute(['user_id' => $financeUserId]);
    }
    if ($studentId !== null) {
        $accountCondition = 'account_id IN (
            SELECT account.id
            FROM ceptri_financial_accounts account
            INNER JOIN ceptri_student_enrollments enrollment ON enrollment.id = account.enrollment_id
            WHERE enrollment.student_id = :student_id
        )';
        foreach (['ceptri_financial_events', 'ceptri_financial_payments', 'ceptri_financial_charges'] as $table) {
            $deleteFinancialChildren = $pdo->prepare(
                'DELETE FROM ' . $table . ' WHERE ' . $accountCondition
            );
            $deleteFinancialChildren->execute(['student_id' => $studentId]);
        }
        $deleteFinancialAccounts = $pdo->prepare(
            'DELETE FROM ceptri_financial_accounts
             WHERE enrollment_id IN (
                 SELECT id FROM ceptri_student_enrollments WHERE student_id = :student_id
             )'
        );
        $deleteFinancialAccounts->execute(['student_id' => $studentId]);
        $deleteStudent = $pdo->prepare('DELETE FROM ceptri_students WHERE id = :student_id');
        $deleteStudent->execute(['student_id' => $studentId]);
    }
    if (is_string($documentTempPath) && is_file($documentTempPath) && !unlink($documentTempPath)) {
        error_log('No se pudo eliminar el PDF temporal de prueba.');
    }
    if ($managedUserId !== null) {
        $deleteManagedUser = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteManagedUser->execute(['user_id' => $managedUserId]);
    }
    if ($roleId !== null) {
        $deleteRole = $pdo->prepare('DELETE FROM bee_roles WHERE id = :role_id');
        $deleteRole->execute(['role_id' => $roleId]);
    }
    if ($userId !== null) {
        $deleteUser = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteUser->execute(['user_id' => $userId]);
    }
    if ($teacherUserId !== null) {
        $deleteTeacher = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteTeacher->execute(['user_id' => $teacherUserId]);
    }
    if ($studentPortalUserId !== null) {
        $deleteStudentPortalUser = $pdo->prepare('DELETE FROM bee_users WHERE id = :user_id');
        $deleteStudentPortalUser->execute(['user_id' => $studentPortalUserId]);
    }
    if ($controlCurl instanceof CurlHandle) {
        curl_close($controlCurl);
    }
    if ($financeCurl instanceof CurlHandle) {
        curl_close($financeCurl);
    }
    if ($teacherCurl instanceof CurlHandle) {
        curl_close($teacherCurl);
    }
    if ($studentPortalCurl instanceof CurlHandle) {
        curl_close($studentPortalCurl);
    }
    if ($sessionCurl instanceof CurlHandle) {
        curl_close($sessionCurl);
    }
    if ($sessionPrimaryCurl instanceof CurlHandle) {
        curl_close($sessionPrimaryCurl);
    }
    curl_close($curl);
}
