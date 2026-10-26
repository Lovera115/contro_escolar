<?php

class teacherController extends Controller implements ControllerInterface
{
    private const ATTENDANCE_STATUSES = ['presente', 'retardo', 'justificada', 'falta'];

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $user = CeptriAccess::currentUser();
        if ($user === null) {
            Redirect::to('auth');
        }
        $canGrades = CeptriAccess::can($user, 'teacher.grades.manage');
        $canAttendance = CeptriAccess::can($user, 'teacher.attendance.manage');
        if (!$canGrades && !$canAttendance) {
            http_response_code(403);
            View::render('forbidden', ['title' => 'Acceso denegado', 'user' => $user, 'permission' => 'teacher portal']);
            exit;
        }

        $pdo = Db::connect(true);
        $period = (string) ($_GET['period'] ?? $this->currentPeriod());
        if (!$this->validPeriod($period)) {
            $period = $this->currentPeriod();
        }
        $assignmentsQuery = $pdo->prepare(
            'SELECT gs.id AS group_subject_id, g.id AS group_id, g.period_key, g.group_name,
                    g.career, subj.subject_name, ta.teacher_user_id,
                    schedule.day_of_week, schedule.start_time, schedule.end_time, schedule.room,
                    COUNT(DISTINCT ass.enrollment_id) AS student_count,
                    COALESCE(acta.status, "borrador") AS acta_status,
                    acta.observation AS acta_observation, acta.signed_at
             FROM ceptri_academic_teacher_assignments ta
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ta.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
             LEFT JOIN ceptri_academic_group_schedules schedule ON schedule.group_subject_id = gs.id
             LEFT JOIN ceptri_academic_student_subjects ass ON ass.group_subject_id = gs.id
             LEFT JOIN ceptri_academic_actas acta ON acta.group_subject_id = gs.id
             WHERE ta.teacher_user_id = :teacher_id AND g.period_key = :period
             GROUP BY gs.id, g.id, g.period_key, g.group_name, g.career, subj.subject_name,
                      ta.teacher_user_id, schedule.day_of_week, schedule.start_time,
                      schedule.end_time, schedule.room, acta.status, acta.observation, acta.signed_at
             ORDER BY g.group_name, subj.subject_name, schedule.day_of_week, schedule.start_time'
        );
        $assignmentsQuery->execute(['teacher_id' => (int) $user['id'], 'period' => $period]);
        $assignmentRows = $assignmentsQuery->fetchAll(PDO::FETCH_ASSOC);
        $assignmentsById = [];
        foreach ($assignmentRows as $assignment) {
            $id = (int) $assignment['group_subject_id'];
            if (!isset($assignmentsById[$id])) {
                $assignment['schedules'] = [];
                $assignmentsById[$id] = $assignment;
            }
            if ($assignment['day_of_week'] !== null) {
                $assignmentsById[$id]['schedules'][] = [
                    'day_of_week' => (int) $assignment['day_of_week'],
                    'start_time' => $assignment['start_time'],
                    'end_time' => $assignment['end_time'],
                    'room' => $assignment['room'],
                ];
            }
        }
        $selectedId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);
        if (!$selectedId || !isset($assignmentsById[$selectedId])) {
            $selectedId = $assignmentRows ? (int) $assignmentRows[0]['group_subject_id'] : null;
        }

        $students = [];
        $actaEvents = [];
        $selectedAssignment = $selectedId ? $assignmentsById[$selectedId] : null;
        $attendanceDate = (string) ($_GET['date'] ?? date('Y-m-d'));
        if (!$this->validDate($attendanceDate)) {
            $attendanceDate = date('Y-m-d');
        }
        if ($selectedAssignment) {
            $studentsQuery = $pdo->prepare(
                'SELECT e.id AS enrollment_id, s.id AS student_id, s.matricula, s.nombre_completo,
                        grades.partial_1, grades.partial_2, grades.partial_3,
                        attendance.status AS attendance_status,
                        attendance.observation AS attendance_observation,
                        COALESCE(attendance_summary.total, 0) AS attendance_total,
                        COALESCE(attendance_summary.present, 0) AS attendance_present,
                        COALESCE(attendance_summary.late, 0) AS attendance_late,
                        COALESCE(attendance_summary.absent, 0) AS attendance_absent
                 FROM ceptri_academic_student_subjects ass
                 INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
                 INNER JOIN ceptri_students s ON s.id = e.student_id
                 LEFT JOIN ceptri_academic_grades grades
                    ON grades.group_subject_id = ass.group_subject_id AND grades.enrollment_id = e.id
                 LEFT JOIN ceptri_academic_attendance attendance
                    ON attendance.group_subject_id = ass.group_subject_id
                    AND attendance.enrollment_id = e.id AND attendance.attendance_date = :attendance_date
                 LEFT JOIN (
                    SELECT group_subject_id, enrollment_id, COUNT(*) AS total,
                           SUM(status IN ("presente", "retardo")) AS present,
                           SUM(status = "retardo") AS late,
                           SUM(status IN ("falta", "justificada")) AS absent
                    FROM ceptri_academic_attendance
                    GROUP BY group_subject_id, enrollment_id
                 ) attendance_summary
                    ON attendance_summary.group_subject_id = ass.group_subject_id
                    AND attendance_summary.enrollment_id = e.id
                 WHERE ass.group_subject_id = :group_subject_id
                 ORDER BY s.nombre_completo'
            );
            $studentsQuery->execute([
                'attendance_date' => $attendanceDate,
                'group_subject_id' => $selectedId,
            ]);
            $students = $studentsQuery->fetchAll(PDO::FETCH_ASSOC);
            $eventsQuery = $pdo->prepare(
                'SELECT acta_event.old_status, acta_event.new_status, acta_event.observation, acta_event.created_at,
                        acta_user.nombre_completo AS changed_by_name
                 FROM ceptri_academic_acta_events acta_event
                 LEFT JOIN bee_users acta_user ON acta_user.id = acta_event.changed_by
                 WHERE acta_event.group_subject_id = :group_subject_id
                 ORDER BY acta_event.id DESC'
            );
            $eventsQuery->execute(['group_subject_id' => $selectedId]);
            $actaEvents = $eventsQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        $periodQuery = $pdo->prepare(
            'SELECT DISTINCT g.period_key
             FROM ceptri_academic_teacher_assignments ta
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ta.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             WHERE ta.teacher_user_id = :teacher_id
             ORDER BY g.period_key DESC'
        );
        $periodQuery->execute(['teacher_id' => (int) $user['id']]);
        $periods = $periodQuery->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array($period, $periods, true)) {
            $periods[] = $period;
            rsort($periods);
        }

        $this->setTitle('Portal docente · CEPTRI');
        $this->setView('index');
        $this->setData([
            'user' => $user,
            'moduleAccess' => CeptriAccess::moduleAccess($user),
            'csrfToken' => CSRF_TOKEN,
            'period' => $period,
            'periods' => $periods,
            'assignments' => array_values($assignmentsById),
            'assignment' => $selectedAssignment,
            'students' => $students,
            'attendanceDate' => $attendanceDate,
            'actaEvents' => $actaEvents,
            'canGrades' => $canGrades,
            'canAttendance' => $canAttendance,
            'flash' => $this->consumeFlash(),
        ]);
        $this->render();
    }

    public function save_attendance()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('teacher.attendance.manage');
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $date = trim((string) ($_POST['attendance_date'] ?? ''));
        $statuses = $_POST['status'] ?? [];
        $observations = $_POST['observation'] ?? [];
        if (!$assignmentId || !$this->validDate($date) || !is_array($statuses) || !is_array($observations)) {
            $this->fail('La fecha o la lista de asistencia no es válida.', $assignmentId);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
            $enrollmentIds = $this->assignedEnrollmentIds($pdo, $assignmentId);
            if (!$enrollmentIds || count($statuses) !== count($enrollmentIds)) {
                throw new DomainException('La lista de asistencia debe incluir a todos los alumnos inscritos en la materia.');
            }
            $upsert = $pdo->prepare(
                'INSERT INTO ceptri_academic_attendance
                    (group_subject_id, enrollment_id, attendance_date, status, observation, recorded_by, updated_by)
                 VALUES
                    (:group_subject_id, :enrollment_id, :attendance_date, :status, :observation, :recorded_by, :updated_by)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), observation = VALUES(observation),
                    updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP'
            );
            foreach ($enrollmentIds as $enrollmentId) {
                $status = (string) ($statuses[$enrollmentId] ?? '');
                $observation = trim((string) ($observations[$enrollmentId] ?? ''));
                if (!in_array($status, self::ATTENDANCE_STATUSES, true) || mb_strlen($observation) > 180) {
                    throw new DomainException('Revisa el estatus y las observaciones de toda la lista.');
                }
                $upsert->execute([
                    'group_subject_id' => $assignmentId,
                    'enrollment_id' => $enrollmentId,
                    'attendance_date' => $date,
                    'status' => $status,
                    'observation' => $observation !== '' ? $observation : null,
                    'recorded_by' => (int) $user['id'],
                    'updated_by' => (int) $user['id'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $assignmentId);
            }
            throw $exception;
        }
        $this->setFlash('success', 'La asistencia quedó guardada para la fecha seleccionada.');
        Redirect::to('teacher?period=' . rawurlencode((string) ($_POST['period'] ?? '')) .
            '&assignment_id=' . $assignmentId . '&date=' . rawurlencode($date) . '#attendance');
    }

    public function save_grades()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('teacher.grades.manage');
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $grades = $_POST['grades'] ?? [];
        if (!$assignmentId || !is_array($grades)) {
            $this->fail('La matriz de calificaciones no es válida.', $assignmentId);
        }
        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $assignment = $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
            if (in_array($assignment['acta_status'], ['enviada', 'aprobada'], true)) {
                throw new DomainException('El acta está enviada o cerrada; solicita a Control Escolar que la devuelva antes de editar.');
            }
            $this->saveGradeRows($pdo, $assignmentId, (int) $user['id'], $grades);
            $this->ensureActaDraft($pdo, $assignmentId);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $assignmentId);
            }
            throw $exception;
        }
        $this->setFlash('success', 'El borrador de calificaciones quedó guardado en el sistema.');
        Redirect::to('teacher?period=' . rawurlencode((string) ($_POST['period'] ?? '')) .
            '&assignment_id=' . $assignmentId . '#grades');
    }

    public function import_grades()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('teacher.grades.manage');
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $upload = $_FILES['grades_csv'] ?? null;
        if (!$assignmentId || !is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !isset($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
            $this->fail('Selecciona un archivo CSV válido para importar calificaciones.', $assignmentId);
        }
        if ((int) ($upload['size'] ?? 0) > 1048576) {
            $this->fail('El archivo CSV no debe superar 1 MB.', $assignmentId);
        }

        $handle = fopen($upload['tmp_name'], 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo leer el archivo CSV de calificaciones.');
        }
        $rows = [];
        while (($row = fgetcsv($handle, 4096, ',', '"', '\\')) !== false) {
            if (count($row) === 1 && trim((string) $row[0]) === '') {
                continue;
            }
            $rows[] = $row;
        }
        fclose($handle);
        if ($rows && in_array(mb_strtolower(trim((string) $rows[0][0])), ['matricula', 'matrícula'], true)) {
            array_shift($rows);
        }
        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $assignment = $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
            if (in_array($assignment['acta_status'], ['enviada', 'aprobada'], true)) {
                throw new DomainException('No se puede importar porque el acta está enviada o cerrada.');
            }
            $studentsQuery = $pdo->prepare(
                'SELECT s.matricula, e.id AS enrollment_id
                 FROM ceptri_academic_student_subjects ass
                 INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
                 INNER JOIN ceptri_students s ON s.id = e.student_id
                 WHERE ass.group_subject_id = :group_subject_id'
            );
            $studentsQuery->execute(['group_subject_id' => $assignmentId]);
            $studentMap = [];
            foreach ($studentsQuery->fetchAll(PDO::FETCH_ASSOC) as $student) {
                $studentMap[$student['matricula']] = (int) $student['enrollment_id'];
            }
            if (!$rows || !$studentMap) {
                throw new DomainException('El CSV o la lista de alumnos de la materia está vacía.');
            }
            $normalizedGrades = [];
            foreach ($rows as $index => $row) {
                $registration = strtoupper(trim((string) ($row[0] ?? '')));
                if ($registration === '' || !isset($studentMap[$registration]) || count($row) < 4) {
                    throw new DomainException('Fila ' . ($index + 1) . ': matrícula no encontrada o faltan las tres columnas de parciales.');
                }
                $partials = [];
                foreach (array_slice($row, 1, 3) as $value) {
                    $value = trim((string) $value);
                    if ($value === '') {
                        $partials[] = null;
                        continue;
                    }
                    if (!is_numeric($value) || (float) $value < 0 || (float) $value > 10) {
                        throw new DomainException('Fila ' . ($index + 1) . ': las calificaciones deben estar entre 0 y 10.');
                    }
                    $partials[] = number_format((float) $value, 2, '.', '');
                }
                if (count(array_filter($partials, static fn($grade) => $grade !== null)) === 0) {
                    throw new DomainException('Fila ' . ($index + 1) . ': agrega al menos una calificación.');
                }
                $normalizedGrades[$studentMap[$registration]] = $partials;
            }
            $grades = [];
            foreach ($normalizedGrades as $enrollmentId => $partials) {
                $grades[$enrollmentId] = [
                    'partial_1' => $partials[0],
                    'partial_2' => $partials[1],
                    'partial_3' => $partials[2],
                ];
            }
            $this->saveGradeRows($pdo, $assignmentId, (int) $user['id'], $grades, true);
            $this->ensureActaDraft($pdo, $assignmentId);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $assignmentId);
            }
            throw $exception;
        }
        $this->setFlash('success', 'Las calificaciones del archivo CSV se importaron correctamente.');
        Redirect::to('teacher?period=' . rawurlencode((string) ($_POST['period'] ?? '')) .
            '&assignment_id=' . $assignmentId . '#grades');
    }

    public function submit_acta()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('teacher.grades.manage');
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $password = (string) ($_POST['signature_password'] ?? '');
        if (!$assignmentId || $password === '') {
            $this->fail('Confirma tu contraseña para firmar y enviar el acta.', $assignmentId);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $assignment = $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
            if (!in_array($assignment['acta_status'], ['borrador', 'rechazada'], true)) {
                throw new DomainException('El acta ya fue enviada o aprobada.');
            }
            $credentials = $pdo->prepare('SELECT password FROM bee_users WHERE id = :id AND activo = 1');
            $credentials->execute(['id' => (int) $user['id']]);
            $passwordHash = $credentials->fetchColumn();
            if ($passwordHash === false || !password_verify($password . AUTH_SALT, (string) $passwordHash)) {
                throw new DomainException('La contraseña no coincide; el acta no se firmó.');
            }
            $studentIds = $this->assignedEnrollmentIds($pdo, $assignmentId);
            if (!$studentIds) {
                throw new DomainException('No hay alumnos inscritos en esta materia para cerrar el acta.');
            }
            $complete = $pdo->prepare(
                'SELECT COUNT(*) FROM ceptri_academic_grades
                 WHERE group_subject_id = :group_subject_id AND enrollment_id = :enrollment_id
                     AND partial_1 IS NOT NULL AND partial_2 IS NOT NULL AND partial_3 IS NOT NULL'
            );
            $completeCount = 0;
            foreach ($studentIds as $enrollmentId) {
                $complete->execute(['group_subject_id' => $assignmentId, 'enrollment_id' => $enrollmentId]);
                $completeCount += (int) $complete->fetchColumn();
            }
            if ($completeCount !== count($studentIds)) {
                throw new DomainException('Completa los tres parciales de todos los alumnos antes de enviar el acta.');
            }
            $oldStatus = $assignment['acta_status'];
            $saveActa = $pdo->prepare(
                "INSERT INTO ceptri_academic_actas (group_subject_id, status, signed_by, signed_at, reviewed_by, reviewed_at, observation)
                 VALUES (:group_subject_id, 'enviada', :signed_by, CURRENT_TIMESTAMP, NULL, NULL, NULL)
                 ON DUPLICATE KEY UPDATE status = 'enviada', signed_by = VALUES(signed_by),
                    signed_at = CURRENT_TIMESTAMP, reviewed_by = NULL, reviewed_at = NULL, observation = NULL"
            );
            $saveActa->execute(['group_subject_id' => $assignmentId, 'signed_by' => (int) $user['id']]);
            $this->recordActaEvent($pdo, $assignmentId, $oldStatus, 'enviada', null, (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $assignmentId);
            }
            throw $exception;
        }
        $this->setFlash('success', 'El acta fue firmada y enviada a Control Escolar para revisión.');
        Redirect::to('teacher?period=' . rawurlencode((string) ($_POST['period'] ?? '')) .
            '&assignment_id=' . $assignmentId . '#grades');
    }

    public function attendance_csv()
    {
        $user = CeptriAccess::requirePermission('teacher.attendance.manage');
        $assignmentId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);
        $date = (string) ($_GET['date'] ?? '');
        if (!$assignmentId || !$this->validDate($date)) {
            http_response_code(400);
            exit('La materia y fecha para el reporte no son válidas.');
        }
        $pdo = Db::connect(true);
        $assignment = $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
        $query = $pdo->prepare(
            'SELECT s.matricula, s.nombre_completo, a.status, a.observation
             FROM ceptri_academic_student_subjects ass
             INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
             INNER JOIN ceptri_students s ON s.id = e.student_id
             LEFT JOIN ceptri_academic_attendance a ON a.group_subject_id = ass.group_subject_id
                AND a.enrollment_id = ass.enrollment_id AND a.attendance_date = :attendance_date
             WHERE ass.group_subject_id = :group_subject_id ORDER BY s.nombre_completo'
        );
        $query->execute(['attendance_date' => $date, 'group_subject_id' => $assignmentId]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="asistencia-' . $assignmentId . '-' . $date . '.csv"');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new RuntimeException('No se pudo generar el archivo CSV de asistencia.');
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Materia', $assignment['subject_name'], 'Grupo', $assignment['group_name'], 'Fecha', $date]);
        fputcsv($output, ['Matrícula', 'Nombre', 'Estatus', 'Observaciones']);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $student) {
            fputcsv($output, [
                $student['matricula'],
                $student['nombre_completo'],
                $student['status'] ?? 'sin registro',
                $student['observation'] ?? '',
            ]);
        }
        fclose($output);
    }

    public function attendance_pdf()
    {
        $user = CeptriAccess::requirePermission('teacher.attendance.manage');
        $assignmentId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);
        $date = (string) ($_GET['date'] ?? '');
        if (!$assignmentId || !$this->validDate($date)) {
            http_response_code(400);
            exit('La materia y fecha para el reporte no son válidas.');
        }
        $pdo = Db::connect(true);
        $assignment = $this->requireOwnedAssignment($pdo, $assignmentId, (int) $user['id']);
        $query = $pdo->prepare(
            'SELECT s.matricula, s.nombre_completo, a.status, a.observation
             FROM ceptri_academic_student_subjects ass
             INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
             INNER JOIN ceptri_students s ON s.id = e.student_id
             LEFT JOIN ceptri_academic_attendance a ON a.group_subject_id = ass.group_subject_id
                AND a.enrollment_id = ass.enrollment_id AND a.attendance_date = :attendance_date
             WHERE ass.group_subject_id = :group_subject_id ORDER BY s.nombre_completo'
        );
        $query->execute(['attendance_date' => $date, 'group_subject_id' => $assignmentId]);
        $rows = '';
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $index => $student) {
            $rows .= '<tr><td>' . ($index + 1) . '</td><td>' . $this->escape($student['matricula']) .
                '</td><td>' . $this->escape($student['nombre_completo']) . '</td><td>' .
                $this->escape($student['status'] ?? 'Sin registro') . '</td><td>' .
                $this->escape($student['observation'] ?? '') . '</td></tr>';
        }
        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException('Dompdf no está disponible; ejecuta composer install en backend/app.');
        }
        $html = '<meta charset="utf-8"><style>body{font:11px DejaVu Sans}h1{color:#1e3a8a}table{border-collapse:collapse;width:100%}th,td{border-bottom:1px solid #cbd5e1;padding:7px;text-align:left}</style>' .
            '<h1>Reporte de asistencia</h1><p>' . $this->escape($assignment['subject_name']) . ' · ' .
            $this->escape($assignment['group_name']) . ' · ' . $this->escape($assignment['period_key']) .
            ' · ' . $this->escape($date) . '</p><table><thead><tr><th>No.</th><th>Matrícula</th><th>Alumno</th><th>Estatus</th><th>Observación</th></tr></thead><tbody>' .
            $rows . '</tbody></table>';
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', 'portrait');
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="asistencia-' . $assignmentId . '-' . $date . '.pdf"');
        echo $pdf->output();
    }

    private function saveGradeRows(PDO $pdo, int $assignmentId, int $userId, array $grades, bool $merge = false): void
    {
        $enrollmentIds = $this->assignedEnrollmentIds($pdo, $assignmentId);
        if (!$enrollmentIds || (!$merge && count($grades) !== count($enrollmentIds))) {
            throw new DomainException('La matriz debe incluir exactamente a todos los alumnos inscritos en la materia.');
        }
        $validEnrollmentIds = array_fill_keys($enrollmentIds, true);
        $sql = $merge
            ? 'INSERT INTO ceptri_academic_grades (group_subject_id, enrollment_id, partial_1, partial_2, partial_3, updated_by)
               VALUES (:group_subject_id, :enrollment_id, :partial_1, :partial_2, :partial_3, :updated_by)
               ON DUPLICATE KEY UPDATE
                 partial_1 = COALESCE(VALUES(partial_1), partial_1),
                 partial_2 = COALESCE(VALUES(partial_2), partial_2),
                 partial_3 = COALESCE(VALUES(partial_3), partial_3),
                 updated_by = VALUES(updated_by)'
            : 'INSERT INTO ceptri_academic_grades (group_subject_id, enrollment_id, partial_1, partial_2, partial_3, updated_by)
               VALUES (:group_subject_id, :enrollment_id, :partial_1, :partial_2, :partial_3, :updated_by)
               ON DUPLICATE KEY UPDATE partial_1 = VALUES(partial_1), partial_2 = VALUES(partial_2),
                 partial_3 = VALUES(partial_3), updated_by = VALUES(updated_by)';
        $upsert = $pdo->prepare($sql);
        $gradeEnrollmentIds = $merge ? array_keys($grades) : $enrollmentIds;
        foreach ($gradeEnrollmentIds as $enrollmentId) {
            $enrollmentId = (int) $enrollmentId;
            if (!isset($validEnrollmentIds[$enrollmentId]) || !isset($grades[$enrollmentId]) ||
                !is_array($grades[$enrollmentId])) {
                throw new DomainException('La matriz contiene un alumno fuera de la materia seleccionada.');
            }
            $partials = [];
            foreach (['partial_1', 'partial_2', 'partial_3'] as $key) {
                $value = $grades[$enrollmentId][$key] ?? null;
                if ($value === '' || $value === null) {
                    $partials[$key] = null;
                    continue;
                }
                if (!is_numeric($value) || (float) $value < 0 || (float) $value > 10) {
                    throw new DomainException('Cada calificación debe estar entre 0 y 10.');
                }
                $partials[$key] = number_format((float) $value, 2, '.', '');
            }
            $upsert->execute($partials + [
                'group_subject_id' => $assignmentId,
                'enrollment_id' => $enrollmentId,
                'updated_by' => $userId,
            ]);
        }
    }

    private function requireOwnedAssignment(PDO $pdo, int $assignmentId, int $userId): array
    {
        $query = $pdo->prepare(
            'SELECT gs.id, g.id AS group_id, g.period_key, g.group_name, subj.subject_name,
                    COALESCE(acta.status, "borrador") AS acta_status
             FROM ceptri_academic_teacher_assignments ta
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = ta.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
             LEFT JOIN ceptri_academic_actas acta ON acta.group_subject_id = gs.id
             WHERE gs.id = :assignment_id AND ta.teacher_user_id = :user_id'
        );
        $query->execute(['assignment_id' => $assignmentId, 'user_id' => $userId]);
        $assignment = $query->fetch(PDO::FETCH_ASSOC);
        if (!$assignment) {
            throw new DomainException('No tienes asignada la materia seleccionada.');
        }
        return $assignment;
    }

    private function assignedEnrollmentIds(PDO $pdo, int $assignmentId): array
    {
        $query = $pdo->prepare(
            'SELECT enrollment_id FROM ceptri_academic_student_subjects
             WHERE group_subject_id = :group_subject_id ORDER BY enrollment_id'
        );
        $query->execute(['group_subject_id' => $assignmentId]);
        return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
    }

    private function ensureActaDraft(PDO $pdo, int $assignmentId): void
    {
        $acta = $pdo->prepare(
            "INSERT IGNORE INTO ceptri_academic_actas (group_subject_id, status) VALUES (:group_subject_id, 'borrador')"
        );
        $acta->execute(['group_subject_id' => $assignmentId]);
    }

    private function recordActaEvent(
        PDO $pdo,
        int $assignmentId,
        ?string $oldStatus,
        string $newStatus,
        ?string $observation,
        int $userId
    ): void {
        $event = $pdo->prepare(
            'INSERT INTO ceptri_academic_acta_events
                (group_subject_id, old_status, new_status, observation, changed_by)
             VALUES (:group_subject_id, :old_status, :new_status, :observation, :changed_by)'
        );
        $event->execute([
            'group_subject_id' => $assignmentId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'observation' => $observation,
            'changed_by' => $userId,
        ]);
    }

    private function currentPeriod(): string
    {
        $month = (int) date('n');
        return sprintf('%04d-%d', (int) date('Y'), $month <= 4 ? 1 : ($month <= 8 ? 2 : 3));
    }

    private function validPeriod(string $period): bool
    {
        return preg_match('/\A20[0-9]{2}-[1-3]\z/', $period) === 1;
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) &&
            $parsed->format('Y-m-d') === $date;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
        $_SESSION['teacher_flash'] = ['type' => $type, 'message' => $message];
    }

    private function consumeFlash(): array
    {
        $flash = $_SESSION['teacher_flash'] ?? [];
        unset($_SESSION['teacher_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function fail(string $message, ?int $assignmentId = null): void
    {
        $this->setFlash('error', $message);
        Redirect::to($assignmentId ? 'teacher?assignment_id=' . $assignmentId : 'teacher');
    }
}
