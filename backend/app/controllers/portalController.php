<?php

class portalController extends Controller implements ControllerInterface
{
    private const MAX_UPLOAD_BYTES = 5242880;

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $user = CeptriAccess::requirePermission('student.portal.view');
        $pdo = Db::connect(true);
        $student = $this->linkedStudent($pdo, (int) $user['id']);
        if (!$student) {
            http_response_code(403);
            View::render('forbidden', [
                'title' => 'Portal no vinculado',
                'user' => $user,
                'permission' => 'vincular la cuenta del alumno con su expediente',
            ]);
            exit;
        }

        $enrollmentQuery = $pdo->prepare(
            'SELECT id, period_key, estado FROM ceptri_student_enrollments
             WHERE student_id = :student_id ORDER BY period_key DESC'
        );
        $enrollmentQuery->execute(['student_id' => (int) $student['id']]);
        $enrollments = $enrollmentQuery->fetchAll(PDO::FETCH_ASSOC);
        $periods = array_column($enrollments, 'period_key');
        $period = trim((string) ($_GET['period'] ?? ($periods[0] ?? '')));
        if (!in_array($period, $periods, true)) {
            $period = $periods[0] ?? '';
        }
        $enrollmentId = null;
        foreach ($enrollments as $enrollment) {
            if ($enrollment['period_key'] === $period) {
                $enrollmentId = (int) $enrollment['id'];
                break;
            }
        }

        $profileQuery = $pdo->prepare(
            'SELECT s.id, s.matricula, s.nombre_completo, s.email, s.telefono, s.carrera, s.estado,
                    profile.birth_date, profile.curp, profile.id_number, profile.sex,
                    profile.marital_status, profile.home_phone, profile.work_phone,
                    profile.mobile_phone, profile.address_state, profile.address_municipality,
                    profile.address_neighborhood, profile.address_street, profile.address_exterior,
                    profile.address_interior, profile.address_between_1, profile.address_between_2,
                    profile.address_references
             FROM ceptri_students s
             LEFT JOIN ceptri_student_profiles profile ON profile.student_id = s.id
             WHERE s.id = :student_id'
        );
        $profileQuery->execute(['student_id' => (int) $student['id']]);
        $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);

        $subjects = [];
        $schedules = [];
        $average = null;
        $passedSubjects = 0;
        $attendanceTotal = 0;
        $attendancePresent = 0;
        if ($enrollmentId !== null) {
            $subjectQuery = $pdo->prepare(
                'SELECT ass.id AS student_subject_id, gs.id AS group_subject_id,
                        subj.subject_name, g.group_name,
                        teacher.nombre_completo AS teacher_name,
                        grades.partial_1, grades.partial_2, grades.partial_3,
                        acta.status AS acta_status,
                        ROUND(attendance.present_count / NULLIF(attendance.total_count, 0) * 100) AS attendance_percent,
                        COALESCE(attendance.total_count, 0) AS attendance_total,
                        COALESCE(attendance.present_count, 0) AS attendance_present
                 FROM ceptri_academic_student_subjects ass
                 INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ass.group_subject_id
                 INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
                 INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
                 LEFT JOIN ceptri_academic_teacher_assignments ta ON ta.group_subject_id = gs.id
                 LEFT JOIN bee_users teacher ON teacher.id = ta.teacher_user_id
                 LEFT JOIN ceptri_academic_grades grades
                    ON grades.group_subject_id = gs.id AND grades.enrollment_id = ass.enrollment_id
                 LEFT JOIN ceptri_academic_actas acta ON acta.group_subject_id = gs.id
                 LEFT JOIN (
                    SELECT group_subject_id, enrollment_id, COUNT(*) AS total_count,
                           SUM(status IN ("presente", "retardo")) AS present_count
                    FROM ceptri_academic_attendance
                    WHERE enrollment_id = :attendance_enrollment_id
                    GROUP BY group_subject_id, enrollment_id
                 ) attendance ON attendance.group_subject_id = gs.id AND attendance.enrollment_id = ass.enrollment_id
                 WHERE ass.enrollment_id = :enrollment_id
                 ORDER BY subj.subject_name'
            );
            $subjectQuery->execute([
                'attendance_enrollment_id' => $enrollmentId,
                'enrollment_id' => $enrollmentId,
            ]);
            $subjects = $subjectQuery->fetchAll(PDO::FETCH_ASSOC);
            $averages = [];
            foreach ($subjects as &$subject) {
                $partialGrades = array_filter(
                    [$subject['partial_1'], $subject['partial_2'], $subject['partial_3']],
                    static fn($grade) => $grade !== null
                );
                $subject['average'] = $partialGrades
                    ? array_sum(array_map('floatval', $partialGrades)) / count($partialGrades)
                    : null;
                $subject['grade_status'] = $subject['average'] === null
                    ? 'En curso'
                    : ($subject['average'] >= 8 ? 'Aprobada' : ($subject['average'] >= 6 ? 'Extraordinario' : 'No aprobada'));
                if ($subject['average'] !== null) {
                    $averages[] = $subject['average'];
                }
                if ($subject['grade_status'] === 'Aprobada') {
                    $passedSubjects++;
                }
                $attendanceTotal += (int) $subject['attendance_total'];
                $attendancePresent += (int) $subject['attendance_present'];
            }
            unset($subject);
            $average = $averages ? array_sum($averages) / count($averages) : null;

            $scheduleQuery = $pdo->prepare(
                'SELECT subj.subject_name, g.group_name, schedule.day_of_week,
                        schedule.start_time, schedule.end_time, schedule.room,
                        teacher.nombre_completo AS teacher_name
                 FROM ceptri_academic_student_subjects ass
                 INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ass.group_subject_id
                 INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
                 INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
                 INNER JOIN ceptri_academic_group_schedules schedule ON schedule.group_subject_id = gs.id
                 LEFT JOIN ceptri_academic_teacher_assignments ta ON ta.group_subject_id = gs.id
                 LEFT JOIN bee_users teacher ON teacher.id = ta.teacher_user_id
                 WHERE ass.enrollment_id = :enrollment_id
                 ORDER BY schedule.day_of_week, schedule.start_time'
            );
            $scheduleQuery->execute(['enrollment_id' => $enrollmentId]);
            $schedules = $scheduleQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        $requirements = $pdo->query(
            'SELECT id, name FROM ceptri_document_requirements ORDER BY sort_order'
        )->fetchAll(PDO::FETCH_ASSOC);
        $documentsQuery = $pdo->prepare(
            'SELECT d.id, d.requirement_id, d.original_name, d.mime_type, d.file_size,
                    d.status, d.observation, d.created_at, d.reviewed_at,
                    reviewer.nombre_completo AS reviewer_name
             FROM ceptri_document_requirements requirement
             LEFT JOIN (
                SELECT documents.*
                FROM ceptri_student_documents documents
                INNER JOIN (
                    SELECT requirement_id, MAX(id) AS latest_id
                    FROM ceptri_student_documents
                    WHERE student_id = :student_id_inner
                    GROUP BY requirement_id
                ) latest ON latest.latest_id = documents.id
             ) d ON d.requirement_id = requirement.id
             LEFT JOIN bee_users reviewer ON reviewer.id = d.reviewed_by
             ORDER BY requirement.sort_order'
        );
        $documentsQuery->execute(['student_id_inner' => (int) $student['id']]);
        $documents = $documentsQuery->fetchAll(PDO::FETCH_ASSOC);
        $approvedDocuments = count(array_filter($documents, static fn(array $document) => $document['status'] === 'aprobado'));
        $attendancePercent = $attendanceTotal > 0 ? round($attendancePresent / $attendanceTotal * 100) : null;

        $this->setTitle('Mi portal · CEPTRI');
        $this->setView('index');
        $this->setData([
            'user' => $user,
            'moduleAccess' => CeptriAccess::moduleAccess($user),
            'csrfToken' => CSRF_TOKEN,
            'student' => $student,
            'profile' => $profile,
            'enrollments' => $enrollments,
            'periods' => $periods,
            'period' => $period,
            'enrollmentId' => $enrollmentId,
            'subjects' => $subjects,
            'schedules' => $schedules,
            'average' => $average,
            'passedSubjects' => $passedSubjects,
            'attendancePercent' => $attendancePercent,
            'requirements' => $requirements,
            'documents' => $documents,
            'approvedDocuments' => $approvedDocuments,
            'maxUploadBytes' => $this->effectiveUploadLimit(),
            'flash' => $this->consumeFlash(),
        ]);
        $this->render();
    }

    public function save_profile()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('student.profile.manage');
        $pdo = Db::connect(true);
        $student = $this->linkedStudent($pdo, (int) $user['id']);
        if (!$student) {
            $this->fail('La cuenta todavía no está vinculada a un expediente de alumno.');
        }
        $email = trim((string) ($_POST['email'] ?? ''));
        $confirmEmail = trim((string) ($_POST['email_confirmation'] ?? ''));
        $mobile = trim((string) ($_POST['mobile_phone'] ?? ''));
        $homePhone = trim((string) ($_POST['home_phone'] ?? ''));
        $workPhone = trim((string) ($_POST['work_phone'] ?? ''));
        $profileFields = [
            'address_state' => $this->profileValue('address_state', 80),
            'address_municipality' => $this->profileValue('address_municipality', 100),
            'address_neighborhood' => $this->profileValue('address_neighborhood', 120),
            'address_street' => $this->profileValue('address_street', 160),
            'address_exterior' => $this->profileValue('address_exterior', 20),
            'address_interior' => $this->profileValue('address_interior', 20),
            'address_between_1' => $this->profileValue('address_between_1', 160),
            'address_between_2' => $this->profileValue('address_between_2', 160),
            'address_references' => $this->profileValue('address_references', 500),
        ];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
            mb_strtolower($email) !== mb_strtolower($confirmEmail)) {
            $this->fail('Confirma el mismo correo electrónico con formato válido.');
        }
        foreach ([$mobile, $homePhone, $workPhone] as $phone) {
            if (mb_strlen($phone) > 20 || ($phone !== '' && !preg_match('/\A[0-9+(). -]+\z/', $phone))) {
                $this->fail('Los teléfonos solo pueden incluir números, espacios y los signos + ( ) . -.');
            }
        }
        $pdo->beginTransaction();
        try {
            $updateStudent = $pdo->prepare(
                'UPDATE ceptri_students SET email = :email, telefono = :telefono WHERE id = :student_id'
            );
            $updateStudent->execute([
                'email' => $email,
                'telefono' => $mobile !== '' ? $mobile : null,
                'student_id' => (int) $student['id'],
            ]);
            $profile = $pdo->prepare(
                'INSERT INTO ceptri_student_profiles
                    (student_id, home_phone, work_phone, mobile_phone, address_state, address_municipality,
                     address_neighborhood, address_street, address_exterior, address_interior,
                     address_between_1, address_between_2, address_references)
                 VALUES
                    (:student_id, :home_phone, :work_phone, :mobile_phone, :address_state, :address_municipality,
                     :address_neighborhood, :address_street, :address_exterior, :address_interior,
                     :address_between_1, :address_between_2, :address_references)
                 ON DUPLICATE KEY UPDATE home_phone = VALUES(home_phone), work_phone = VALUES(work_phone),
                     mobile_phone = VALUES(mobile_phone), address_state = VALUES(address_state),
                     address_municipality = VALUES(address_municipality), address_neighborhood = VALUES(address_neighborhood),
                     address_street = VALUES(address_street), address_exterior = VALUES(address_exterior),
                     address_interior = VALUES(address_interior), address_between_1 = VALUES(address_between_1),
                     address_between_2 = VALUES(address_between_2), address_references = VALUES(address_references)'
            );
            $profile->execute($profileFields + [
                'student_id' => (int) $student['id'],
                'home_phone' => $homePhone !== '' ? $homePhone : null,
                'work_phone' => $workPhone !== '' ? $workPhone : null,
                'mobile_phone' => $mobile !== '' ? $mobile : null,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        $this->setFlash('success', 'Tus datos de contacto y domicilio se actualizaron.');
        Redirect::to('portal?section=profile');
    }

    public function upload_document()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('student.portal.view');
        $pdo = Db::connect(true);
        $student = $this->linkedStudent($pdo, (int) $user['id']);
        $requirementId = trim((string) ($_POST['requirement_id'] ?? ''));
        $upload = $_FILES['document_file'] ?? null;
        if (!$student || $requirementId === '' || !is_array($upload)) {
            $this->fail('Selecciona un requisito y un archivo válidos.');
        }
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->fail($this->uploadErrorMessage((int) $upload['error']));
        }
        if (!isset($upload['tmp_name'], $upload['name'], $upload['size']) ||
            !is_uploaded_file($upload['tmp_name'])) {
            $this->fail('El archivo recibido no es una carga válida.');
        }
        if ((int) $upload['size'] < 1 || (int) $upload['size'] > $this->effectiveUploadLimit()) {
            $this->fail('El archivo debe medir entre 1 byte y ' . $this->formatBytes($this->effectiveUploadLimit()) . '.');
        }

        $extension = strtolower(pathinfo(str_replace('\\', '/', (string) $upload['name']), PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $mimeExtensions = [
            'application/pdf' => ['pdf'],
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
        ];
        if (!is_string($mime) || !isset($mimeExtensions[$mime]) ||
            !in_array($extension, $mimeExtensions[$mime], true)) {
            $this->fail('Formato no válido. El archivo debe ser PDF, JPG o PNG y coincidir con su extensión.');
        }
        $requirement = $pdo->prepare('SELECT id FROM ceptri_document_requirements WHERE id = :id');
        $requirement->execute(['id' => $requirementId]);
        if ($requirement->fetchColumn() === false) {
            $this->fail('El requisito documental seleccionado no es válido.');
        }
        $fileKey = bin2hex(random_bytes(32)) . '.' . $extension;
        $directory = $this->storageDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento privado de documentos.');
        }
        if (!chmod($directory, 0700)) {
            throw new RuntimeException('No se pudieron proteger los permisos del almacenamiento privado.');
        }
        $destination = $directory . DIRECTORY_SEPARATOR . $fileKey;
        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
            throw new RuntimeException('No se pudo guardar el archivo cargado.');
        }
        if (!chmod($destination, 0600)) {
            if (!unlink($destination)) {
                error_log('No se pudo retirar archivo sin permisos privados: ' . $fileKey);
            }
            throw new RuntimeException('No se pudieron proteger los permisos del documento.');
        }
        $fileSize = filesize($destination);
        $hash = hash_file('sha256', $destination);
        if ($fileSize === false || $hash === false) {
            if (!unlink($destination)) {
                error_log('No se pudo retirar archivo con metadatos incompletos: ' . $fileKey);
            }
            throw new RuntimeException('No se pudo verificar la integridad del archivo cargado.');
        }
        $originalName = basename(str_replace('\\', '/', (string) $upload['name']));
        $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName);
        $originalName = mb_substr(is_string($originalName) && $originalName !== '' ? $originalName : 'documento.' . $extension, 0, 255);
        try {
            $insert = $pdo->prepare(
                "INSERT INTO ceptri_student_documents
                    (student_id, requirement_id, file_key, original_name, mime_type, file_size, sha256, status, uploaded_by)
                 VALUES (:student_id, :requirement_id, :file_key, :original_name, :mime_type, :file_size, :sha256, 'en_revision', :uploaded_by)"
            );
            $insert->execute([
                'student_id' => (int) $student['id'],
                'requirement_id' => $requirementId,
                'file_key' => $fileKey,
                'original_name' => $originalName,
                'mime_type' => $mime,
                'file_size' => $fileSize,
                'sha256' => $hash,
                'uploaded_by' => (int) $user['id'],
            ]);
        } catch (Throwable $exception) {
            if (is_file($destination) && !unlink($destination)) {
                error_log('No se pudo eliminar archivo huérfano del portal: ' . $fileKey);
            }
            throw $exception;
        }
        $this->setFlash('success', 'El documento quedó cargado y se envió a Control Escolar para revisión.');
        Redirect::to('portal?section=documents');
    }

    public function document_file()
    {
        $user = CeptriAccess::requirePermission('student.portal.view');
        $documentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$documentId) {
            http_response_code(400);
            exit('Selecciona un documento válido.');
        }
        $pdo = Db::connect(true);
        $student = $this->linkedStudent($pdo, (int) $user['id']);
        if (!$student) {
            http_response_code(403);
            exit('La cuenta no está vinculada a un expediente.');
        }
        $query = $pdo->prepare(
            'SELECT file_key, mime_type FROM ceptri_student_documents
             WHERE id = :id AND student_id = :student_id'
        );
        $query->execute(['id' => $documentId, 'student_id' => (int) $student['id']]);
        $document = $query->fetch(PDO::FETCH_ASSOC);
        if (!$document) {
            http_response_code(404);
            exit('No se encontró el documento solicitado.');
        }
        $fileKey = (string) $document['file_key'];
        if (!preg_match('/\A[a-f0-9]{64}\.(pdf|jpg|jpeg|png)\z/', $fileKey)) {
            throw new RuntimeException('La referencia del documento no es válida.');
        }
        $directory = $this->storageDirectory();
        $realPath = realpath($directory . DIRECTORY_SEPARATOR . $fileKey);
        $realDirectory = realpath($directory);
        if ($realPath === false || $realDirectory === false ||
            !str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR) || !is_file($realPath)) {
            http_response_code(404);
            exit('El archivo no está disponible.');
        }
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . filesize($realPath));
        header('Content-Disposition: inline; filename="documento-' . $documentId . '.' . pathinfo($fileKey, PATHINFO_EXTENSION) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($realPath);
    }

    private function linkedStudent(PDO $pdo, int $userId): array|false
    {
        $query = $pdo->prepare(
            'SELECT s.id, s.matricula, s.nombre_completo, s.email, s.telefono, s.carrera, s.estado
             FROM ceptri_student_portal_accounts link
             INNER JOIN ceptri_students s ON s.id = link.student_id
             WHERE link.user_id = :user_id LIMIT 1'
        );
        $query->execute(['user_id' => $userId]);
        return $query->fetch(PDO::FETCH_ASSOC);
    }

    private function profileValue(string $key, int $maxLength): ?string
    {
        $value = trim((string) ($_POST[$key] ?? ''));
        if (mb_strlen($value) > $maxLength) {
            $this->fail('Uno de los datos del domicilio supera la longitud permitida.');
        }
        return $value !== '' ? $value : null;
    }

    private function storageDirectory(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'student-documents';
    }

    private function effectiveUploadLimit(): int
    {
        $limits = [self::MAX_UPLOAD_BYTES];
        foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
            $value = trim((string) ini_get($setting));
            if ($value === '' || $value === '0') {
                continue;
            }
            if (!preg_match('/\A(\d+)\s*([KMG]?)\z/i', $value, $matches)) {
                throw new RuntimeException('La configuración PHP ' . $setting . ' no tiene un formato válido.');
            }
            $multiplier = match (strtoupper($matches[2])) {
                'G' => 1024 ** 3,
                'M' => 1024 ** 2,
                'K' => 1024,
                default => 1,
            };
            $limit = (int) $matches[1] * $multiplier;
            if ($setting === 'post_max_size') {
                $limit = max(1, $limit - 65536);
            }
            $limits[] = $limit;
        }
        return min($limits);
    }

    private function formatBytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 1) . ' MB';
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite configurado de ' .
                $this->formatBytes($this->effectiveUploadLimit()) . '.',
            UPLOAD_ERR_PARTIAL => 'El archivo se recibió parcialmente; vuelve a cargarlo.',
            UPLOAD_ERR_NO_FILE => 'Selecciona un archivo para cargar.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'El servidor no pudo recibir el archivo.',
            default => 'La carga falló con un error desconocido.',
        };
    }

    private function requirePostAndCsrf(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit('Método no permitido.');
        }
        $csrf = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!Csrf::validate($csrf, true)) {
            http_response_code(400);
            exit('El token de seguridad no es válido o expiró. Recarga el formulario e inténtalo de nuevo.');
        }
    }

    private function setFlash(string $type, string $message): void
    {
        $_SESSION['portal_flash'] = ['type' => $type, 'message' => $message];
    }

    private function consumeFlash(): array
    {
        $flash = $_SESSION['portal_flash'] ?? [];
        unset($_SESSION['portal_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function fail(string $message): void
    {
        $this->setFlash('error', $message);
        Redirect::to('portal');
    }
}
