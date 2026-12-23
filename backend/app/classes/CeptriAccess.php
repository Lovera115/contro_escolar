<?php

final class CeptriAccess
{
    public const SESSION_IDLE_TIMEOUT = 1200;

    public static function currentUser(): ?array
    {
        if (!Auth::validate()) {
            return null;
        }

        $sessionUserId = $_SESSION['user_session']['id'] ?? null;
        if (!is_numeric($sessionUserId)) {
            return null;
        }

        $sessionHash = hash('sha256', session_id());
        $sessionStatement = Db::connect(true)->prepare(
            'SELECT session_hash, last_activity
             FROM ceptri_user_sessions
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $sessionStatement->execute(['user_id' => (int) $sessionUserId]);
        $activeSession = $sessionStatement->fetch(PDO::FETCH_ASSOC);
        if (!$activeSession || !hash_equals((string) $activeSession['session_hash'], $sessionHash)) {
            self::terminateCurrentSession(false);
            Redirect::to('auth/expired?reason=other');
        }

        $now = time();
        if ($now - (int) $activeSession['last_activity'] >= self::SESSION_IDLE_TIMEOUT) {
            self::terminateCurrentSession(true);
            Redirect::to('auth/expired?reason=inactive');
        }

        $touchSession = Db::connect(true)->prepare(
            'UPDATE ceptri_user_sessions
             SET last_activity = :last_activity
             WHERE user_id = :user_id AND session_hash = :session_hash'
        );
        $touchSession->execute([
            'last_activity' => $now,
            'user_id' => (int) $sessionUserId,
            'session_hash' => $sessionHash,
        ]);
        $_SESSION['ceptri_last_activity'] = $now;

        $statement = Db::connect(true)->prepare(
            'SELECT u.id, u.username, u.email, u.nombre_completo, u.activo, r.slug AS role_slug
             FROM bee_users u
             INNER JOIN ceptri_user_roles ur ON ur.user_id = u.id
             INNER JOIN bee_roles r ON r.id = ur.role_id
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => (int) $sessionUserId]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || (int) $user['activo'] !== 1) {
            self::terminateCurrentSession(true);
            return null;
        }

        $override = Db::connect(true)->prepare(
            'SELECT up.allowed
             FROM ceptri_user_permissions up
             INNER JOIN bee_permisos p ON p.id = up.permission_id
             WHERE up.user_id = :user_id AND p.slug = :permission
             LIMIT 1'
        );
        $override->execute([
            'user_id' => (int) $user['id'],
            'permission' => 'admin-access',
        ]);
        $adminOverride = $override->fetchColumn();
        if ($adminOverride !== false && (int) $adminOverride !== 1) {
            self::terminateCurrentSession(true);
            return null;
        }

        return $user;
    }

    public static function can(array $user, string $permission): bool
    {
        $statement = Db::connect(true)->prepare(
            'SELECT allowed
             FROM ceptri_user_permissions up
             INNER JOIN bee_permisos p ON p.id = up.permission_id
             WHERE up.user_id = :user_id AND p.slug = :permission
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => (int) $user['id'],
            'permission' => $permission,
        ]);
        $override = $statement->fetchColumn();
        if ($override !== false) {
            return (int) $override === 1;
        }

        return (new BeeRoleManager($user['role_slug']))->can($permission);
    }

    public static function moduleAccess(array $user): array
    {
        return [
            'admin' => self::can($user, 'admin-access'),
            'users' => self::can($user, 'admin-access'),
            'roles' => self::can($user, 'admin-access'),
            'students' => self::can($user, 'students.manage'),
            'academic' => self::can($user, 'academic.assign'),
            'records' => self::can($user, 'records.review'),
            'finance' => self::can($user, 'finance.view'),
            'financeReports' => self::can($user, 'finance.reports.export'),
            'teacher' => self::can($user, 'teacher.grades.manage') || self::can($user, 'teacher.attendance.manage'),
            'portal' => self::can($user, 'student.portal.view'),
            'acts' => self::can($user, 'academic.acts.review'),
        ];
    }

    public static function requirePermission(string $permission): array
    {
        $user = self::currentUser();
        if ($user === null) {
            Redirect::to('auth');
        }

        if (!self::can($user, $permission)) {
            http_response_code(403);
            View::render('forbidden', [
                'title' => 'Acceso denegado',
                'user' => $user,
                'permission' => $permission,
            ]);
            exit;
        }

        return $user;
    }

    public static function activateSession(int $userId): bool
    {
        $sessionHash = hash('sha256', session_id());
        $now = time();
        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $userLock = $pdo->prepare('SELECT id FROM bee_users WHERE id = :user_id FOR UPDATE');
            $userLock->execute(['user_id' => $userId]);
            if ($userLock->fetchColumn() === false) {
                throw new RuntimeException('No se encontró la cuenta que intenta iniciar sesión.');
            }

            $activeSessionQuery = $pdo->prepare(
                'SELECT session_hash, last_activity
                 FROM ceptri_user_sessions
                 WHERE user_id = :user_id
                 FOR UPDATE'
            );
            $activeSessionQuery->execute(['user_id' => $userId]);
            $activeSession = $activeSessionQuery->fetch(PDO::FETCH_ASSOC);
            if ($activeSession &&
                $now - (int) $activeSession['last_activity'] < self::SESSION_IDLE_TIMEOUT) {
                $pdo->commit();
                return false;
            }

            $saveSession = $pdo->prepare(
                'INSERT INTO ceptri_user_sessions (user_id, session_hash, last_activity)
                 VALUES (:user_id, :session_hash, :last_activity)
                 ON DUPLICATE KEY UPDATE session_hash = VALUES(session_hash), last_activity = VALUES(last_activity)'
            );
            $saveSession->execute([
                'user_id' => $userId,
                'session_hash' => $sessionHash,
                'last_activity' => $now,
            ]);
            $pdo->commit();
            $_SESSION['ceptri_last_activity'] = $now;
            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function terminateCurrentSession(bool $revokeActiveRecord): void
    {
        $userId = $_SESSION['user_session']['id'] ?? null;
        if ($revokeActiveRecord && is_numeric($userId) && session_id() !== '') {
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
    }
}
