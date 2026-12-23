<?php

class authController extends Controller implements ControllerInterface
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $user = CeptriAccess::currentUser();
        if ($user !== null) {
            $this->redirectToWorkspace($user);
        }

        $this->setTitle('Iniciar sesión · CEPTRI');
        $this->setView('index');
        $this->setData([
            'csrfToken' => CSRF_TOKEN,
            'error' => $_SESSION['auth_error'] ?? '',
        ]);
        unset($_SESSION['auth_error']);
        $this->render();
    }

    public function forgot_password()
    {
        $this->setTitle('Recuperar contraseña · CEPTRI');
        $this->setView('forgot');
        $this->setData([
            'csrfToken' => CSRF_TOKEN,
            'notice' => $_SESSION['password_reset_notice'] ?? '',
        ]);
        unset($_SESSION['password_reset_notice']);
        $this->render();
    }

    public function request_password_reset()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        $csrfToken = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!Csrf::validate($csrfToken, true)) {
            $_SESSION['password_reset_notice'] = 'La sesión del formulario expiró. Intenta de nuevo.';
            Redirect::to('auth/forgot-password');
        }

        $email = trim((string) ($_POST['email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 254) {
            try {
                $this->sendPasswordResetEmail($email);
            } catch (Exception $exception) {
                error_log('No se pudo procesar la solicitud de recuperación CEPTRI: ' . $exception->getMessage());
            }
        }

        $_SESSION['password_reset_notice'] =
            'Si el correo corresponde a una cuenta activa, recibirás instrucciones para recuperar la contraseña.';
        Redirect::to('auth/forgot-password');
    }

    public function reset_password()
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $csrfToken = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
            if (!Csrf::validate($csrfToken, true)) {
                http_response_code(400);
                $this->renderResetPage('', 'La sesión del formulario expiró. Solicita un enlace nuevo.');
                return;
            }

            $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $confirmation = is_string($_POST['password_confirmation'] ?? null)
                ? $_POST['password_confirmation']
                : '';

            if (strlen($password) < 12 || strlen($password . AUTH_SALT) > 72 || $password !== $confirmation) {
                http_response_code(422);
                $this->renderResetPage($token, 'La contraseña debe tener al menos 12 caracteres, ser compatible con el límite de seguridad y coincidir en ambos campos.');
                return;
            }

            $tokenHash = hash('sha256', $token);
            $pdo = Db::connect(true);
            try {
                $pdo->beginTransaction();
                $query = $pdo->prepare(
                    'SELECT id, user_id FROM ceptri_password_resets
                     WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()
                     LIMIT 1 FOR UPDATE'
                );
                $query->execute(['token_hash' => $tokenHash]);
                $reset = $query->fetch(PDO::FETCH_ASSOC);

                if (!$reset) {
                    $pdo->rollBack();
                    http_response_code(400);
                    $this->renderResetPage('', 'El enlace no es válido o ya venció. Solicita uno nuevo.');
                    return;
                }

                $updatePassword = $pdo->prepare('UPDATE bee_users SET password = :password WHERE id = :user_id');
                $updatePassword->execute([
                    'password' => password_hash($password . AUTH_SALT, PASSWORD_BCRYPT),
                    'user_id' => (int) $reset['user_id'],
                ]);
                $consumeToken = $pdo->prepare(
                    'UPDATE ceptri_password_resets SET used_at = NOW() WHERE id = :id AND used_at IS NULL'
                );
                $consumeToken->execute(['id' => (int) $reset['id']]);
                $invalidateSessions = $pdo->prepare(
                    'DELETE FROM ceptri_user_sessions WHERE user_id = :user_id'
                );
                $invalidateSessions->execute(['user_id' => (int) $reset['user_id']]);
                $pdo->commit();

                $this->setTitle('Contraseña actualizada · CEPTRI');
                $this->setView('reset');
                $this->setData([
                    'csrfToken' => CSRF_TOKEN,
                    'token' => '',
                    'error' => '',
                    'success' => true,
                ]);
                $this->render();
                return;
            } catch (Exception $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('No se pudo completar la recuperación de contraseña: ' . $exception->getMessage());
                http_response_code(500);
                $this->renderResetPage($token, 'No se pudo actualizar la contraseña. Intenta de nuevo más tarde.');
                return;
            }
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            header('Allow: GET, POST');
            echo 'Método no permitido.';
            return;
        }

        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        $tokenHash = hash('sha256', $token);
        $query = Db::connect(true)->prepare(
            'SELECT id FROM ceptri_password_resets
             WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()
             LIMIT 1'
        );
        $query->execute(['token_hash' => $tokenHash]);
        $valid = $query->fetchColumn() !== false && preg_match('/^[a-f0-9]{64}$/', $token) === 1;

        $this->setTitle('Crear contraseña nueva · CEPTRI');
        $this->setView('reset');
        $this->setData([
            'csrfToken' => CSRF_TOKEN,
            'token' => $valid ? $token : '',
            'error' => $valid ? '' : 'El enlace no es válido o ya venció. Solicita uno nuevo.',
            'success' => false,
        ]);
        $this->render();
    }

    public function expired()
    {
        $reason = (string) ($_GET['reason'] ?? '');
        $userId = $_SESSION['user_session']['id'] ?? null;
        if (is_numeric($userId) && Auth::validate()) {
            $sessionHash = hash('sha256', session_id());
            $statement = Db::connect(true)->prepare(
                'SELECT session_hash, last_activity
                 FROM ceptri_user_sessions
                 WHERE user_id = :user_id
                 LIMIT 1'
            );
            $statement->execute(['user_id' => (int) $userId]);
            $activeSession = $statement->fetch(PDO::FETCH_ASSOC);
            if ($activeSession && hash_equals((string) $activeSession['session_hash'], $sessionHash)) {
                if (time() - (int) $activeSession['last_activity'] < CeptriAccess::SESSION_IDLE_TIMEOUT) {
                    Redirect::to('auth');
                }
                $reason = 'inactive';
                CeptriAccess::terminateCurrentSession(true);
            } else {
                $reason = 'other';
                Auth::logout();
            }
        } elseif (!in_array($reason, ['inactive', 'other'], true)) {
            $reason = 'inactive';
        }

        $this->setTitle('Sesión finalizada · CEPTRI');
        $this->setView('expired');
        $this->setData([
            'reason' => $reason,
        ]);
        $this->render();
    }

    public function login()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        $csrfToken = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!Csrf::validate($csrfToken, true)) {
            unset($_SESSION['csrf_token']);
            $_SESSION['auth_error'] = 'La sesión del formulario expiró. Intenta de nuevo.';
            Redirect::to('auth');
        }

        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($identifier === '' || $password === '') {
            $_SESSION['auth_error'] = 'Escribe tu usuario o correo y tu contraseña.';
            Redirect::to('auth');
        }

        $statement = Db::connect(true)->prepare(
            'SELECT u.id, u.username, u.password, u.email, u.nombre_completo, u.activo, r.slug AS role_slug
             FROM bee_users u
             INNER JOIN ceptri_user_roles ur ON ur.user_id = u.id
             INNER JOIN bee_roles r ON r.id = ur.role_id
             WHERE (u.username = :username OR u.email = :email)
             LIMIT 1'
        );
        $statement->execute([
            'username' => $identifier,
            'email' => $identifier,
        ]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || (int) $user['activo'] !== 1 ||
            !password_verify($password . AUTH_SALT, $user['password'])) {
            $_SESSION['auth_error'] = 'No se pudo iniciar sesión con esos datos.';
            Redirect::to('auth');
        }

        if (password_needs_rehash($user['password'], PASSWORD_BCRYPT)) {
            $rehash = Db::connect(true)->prepare('UPDATE bee_users SET password = :password WHERE id = :user_id');
            $rehash->execute([
                'password' => password_hash($password . AUTH_SALT, PASSWORD_BCRYPT),
                'user_id' => (int) $user['id'],
            ]);
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo renovar el identificador de sesión.');
        }

        if (!CeptriAccess::activateSession((int) $user['id'])) {
            $_SESSION['auth_error'] =
                'Esta cuenta ya está abierta o activa, debe esperar 20 minutos si dejó la sesión activa en otro lado';
            Redirect::to('auth');
        }
        unset($user['password'], $user['activo']);
        unset($_SESSION['csrf_token']);
        Auth::login((int) $user['id'], $user);
        $this->redirectToWorkspace($user);
    }

    public function logout()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return;
        }

        $csrfToken = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!Csrf::validate($csrfToken, true)) {
            http_response_code(400);
            echo 'El token de seguridad no es válido o expiró.';
            return;
        }

        $userId = $_SESSION['user_session']['id'] ?? null;
        if (is_numeric($userId)) {
            $statement = Db::connect(true)->prepare(
                'DELETE FROM ceptri_user_sessions
                 WHERE user_id = :user_id AND session_hash = :session_hash'
            );
            $statement->execute([
                'user_id' => (int) $userId,
                'session_hash' => hash('sha256', session_id()),
            ]);
        }

        Auth::logout();
        Redirect::to('auth');
    }

    private function redirectToWorkspace(array $user): void
    {
        if (CeptriAccess::can($user, 'admin-access')) {
            Redirect::to('admin');
        }
        if (CeptriAccess::can($user, 'academic.assign')) {
            Redirect::to('academic');
        }
        if (CeptriAccess::can($user, 'records.review')) {
            Redirect::to('records');
        }
        if (CeptriAccess::can($user, 'finance.view')) {
            Redirect::to('finance');
        }
        if (CeptriAccess::can($user, 'teacher.grades.manage') ||
            CeptriAccess::can($user, 'teacher.attendance.manage')) {
            Redirect::to('teacher');
        }
        if (CeptriAccess::can($user, 'student.portal.view')) {
            Redirect::to('portal');
        }
        if (CeptriAccess::can($user, 'students.manage')) {
            Redirect::to('students');
        }
        Redirect::to('admin');
    }

    private function renderResetPage(string $token, string $error): void
    {
        $tokenHash = hash('sha256', $token);
        $query = Db::connect(true)->prepare(
            'SELECT id FROM ceptri_password_resets
             WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()
             LIMIT 1'
        );
        $query->execute(['token_hash' => $tokenHash]);
        $valid = preg_match('/^[a-f0-9]{64}$/', $token) === 1 && $query->fetchColumn() !== false;
        $this->setTitle('Crear contraseña nueva · CEPTRI');
        $this->setView('reset');
        $this->setData([
            'csrfToken' => CSRF_TOKEN,
            'token' => $valid ? $token : '',
            'error' => $error,
            'success' => false,
        ]);
        $this->render();
    }

    private function sendPasswordResetEmail(string $email): void
    {
        $pdo = Db::connect(true);
        $userQuery = $pdo->prepare(
            'SELECT id, email FROM bee_users WHERE email = :email AND activo = 1 LIMIT 1'
        );
        $userQuery->execute(['email' => $email]);
        $user = $userQuery->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return;
        }

        $recentQuery = $pdo->prepare(
            'SELECT id FROM ceptri_password_resets
             WHERE user_id = :user_id AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
             LIMIT 1'
        );
        $recentQuery->execute(['user_id' => (int) $user['id']]);
        if ($recentQuery->fetchColumn() !== false) {
            return;
        }

        $resetUrlBase = filter_var(APP_BASE_URL, FILTER_VALIDATE_URL);
        $validBaseUrl = is_string($resetUrlBase) &&
            in_array(strtolower((string) parse_url($resetUrlBase, PHP_URL_SCHEME)), ['http', 'https'], true);
        if (!$validBaseUrl || !PHPMAILER_SMTP ||
            !filter_var(PHPMAILER_USERNAME, FILTER_VALIDATE_EMAIL) ||
            PHPMAILER_PASSWORD === '') {
            error_log('Recuperación de contraseña no disponible: configura APP_URL y el SMTP Gmail en backend/.env.');
            return;
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        try {
            $pdo->beginTransaction();
            $delete = $pdo->prepare('DELETE FROM ceptri_password_resets WHERE user_id = :user_id');
            $delete->execute(['user_id' => (int) $user['id']]);
            $insert = $pdo->prepare(
                'INSERT INTO ceptri_password_resets (user_id, token_hash, expires_at)
                 VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
            );
            $insert->execute([
                'user_id' => (int) $user['id'],
                'token_hash' => $tokenHash,
            ]);
            $pdo->commit();

            $resetUrl = rtrim($resetUrlBase, '/') . '/auth/reset-password?token=' . rawurlencode($token);
            $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
            $subject = 'Recuperación de contraseña · CEPTRI';
            $body = '<p>Recibimos una solicitud para cambiar la contraseña de tu cuenta CEPTRI.</p>' .
                '<p><a href="' . $safeUrl . '">Crear una contraseña nueva</a></p>' .
                '<p>El enlace vence en 30 minutos y solo puede utilizarse una vez. Si no solicitaste este cambio, ignora este correo.</p>';
            send_email(
                PHPMAILER_USERNAME,
                (string) $user['email'],
                $subject,
                $body,
                'Abre este enlace para cambiar tu contraseña: ' . $resetUrl
            );
        } catch (Exception $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('No se pudo enviar correo de recuperación CEPTRI: ' . $exception->getMessage());
            try {
                $deleteFailedToken = $pdo->prepare(
                    'DELETE FROM ceptri_password_resets WHERE token_hash = :token_hash'
                );
                $deleteFailedToken->execute(['token_hash' => $tokenHash]);
            } catch (Exception $cleanupException) {
                error_log('No se pudo invalidar el token de recuperación no enviado: ' . $cleanupException->getMessage());
            }
        }
    }
}
