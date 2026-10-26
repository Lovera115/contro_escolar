<?php

class actsController extends Controller implements ControllerInterface
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $user = CeptriAccess::requirePermission('academic.acts.review');
        $pdo = Db::connect(true);
        $status = (string) ($_GET['status'] ?? 'todos');
        if (!in_array($status, ['todos', 'enviada', 'aprobada', 'rechazada'], true)) {
            $status = 'todos';
        }
        $period = trim((string) ($_GET['period'] ?? 'todos'));
        if ($period !== 'todos' && !$this->validPeriod($period)) {
            $period = 'todos';
        }
        $conditions = [];
        $parameters = [];
        if ($status !== 'todos') {
            $conditions[] = 'a.status = :status';
            $parameters['status'] = $status;
        }
        if ($period !== 'todos') {
            $conditions[] = 'g.period_key = :period';
            $parameters['period'] = $period;
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $query = $pdo->prepare(
            "SELECT a.group_subject_id, a.status, a.signed_at, a.reviewed_at, a.observation,
                    g.id AS group_id, g.period_key, g.group_name, g.career,
                    subj.subject_name, teacher.nombre_completo AS teacher_name,
                    COUNT(DISTINCT ass.enrollment_id) AS student_count,
                    COUNT(DISTINCT CASE WHEN grades.partial_1 IS NOT NULL
                        AND grades.partial_2 IS NOT NULL AND grades.partial_3 IS NOT NULL
                        THEN ass.enrollment_id END) AS complete_grades
             FROM ceptri_academic_actas a
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = a.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
             LEFT JOIN ceptri_academic_teacher_assignments ta ON ta.group_subject_id = gs.id
             LEFT JOIN bee_users teacher ON teacher.id = ta.teacher_user_id
             LEFT JOIN ceptri_academic_student_subjects ass ON ass.group_subject_id = gs.id
             LEFT JOIN ceptri_academic_grades grades
                ON grades.group_subject_id = gs.id AND grades.enrollment_id = ass.enrollment_id
             {$where}
             GROUP BY a.group_subject_id, a.status, a.signed_at, a.reviewed_at, a.observation,
                      g.id, g.period_key, g.group_name, g.career, subj.subject_name, teacher.nombre_completo
             ORDER BY FIELD(a.status, 'enviada', 'rechazada', 'aprobada', 'borrador'),
                      g.period_key DESC, g.group_name, subj.subject_name"
        );
        $query->execute($parameters);
        $acts = $query->fetchAll(PDO::FETCH_ASSOC);
        $selectedId = filter_input(INPUT_GET, 'acta_id', FILTER_VALIDATE_INT);
        $selectedActa = null;
        $students = [];
        $events = [];
        foreach ($acts as $acta) {
            if ((int) $acta['group_subject_id'] === (int) $selectedId) {
                $selectedActa = $acta;
                break;
            }
        }
        if ($selectedActa) {
            $studentQuery = $pdo->prepare(
                'SELECT s.matricula, s.nombre_completo, grades.partial_1, grades.partial_2,
                        grades.partial_3, grades.updated_at
                 FROM ceptri_academic_student_subjects ass
                 INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
                 INNER JOIN ceptri_students s ON s.id = e.student_id
                 LEFT JOIN ceptri_academic_grades grades
                    ON grades.group_subject_id = ass.group_subject_id AND grades.enrollment_id = ass.enrollment_id
                 WHERE ass.group_subject_id = :group_subject_id
                 ORDER BY s.nombre_completo'
            );
            $studentQuery->execute(['group_subject_id' => (int) $selectedActa['group_subject_id']]);
            $students = $studentQuery->fetchAll(PDO::FETCH_ASSOC);
            $eventQuery = $pdo->prepare(
                'SELECT acta_event.old_status, acta_event.new_status, acta_event.observation,
                        acta_event.created_at, acta_user.nombre_completo AS changed_by_name
                 FROM ceptri_academic_acta_events acta_event
                 LEFT JOIN bee_users acta_user ON acta_user.id = acta_event.changed_by
                 WHERE acta_event.group_subject_id = :group_subject_id
                 ORDER BY acta_event.id DESC'
            );
            $eventQuery->execute(['group_subject_id' => (int) $selectedActa['group_subject_id']]);
            $events = $eventQuery->fetchAll(PDO::FETCH_ASSOC);
        }
        $periods = $pdo->query(
            'SELECT DISTINCT g.period_key FROM ceptri_academic_actas a
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = a.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             ORDER BY g.period_key DESC'
        )->fetchAll(PDO::FETCH_COLUMN);

        $this->setTitle('Revisión de actas · CEPTRI');
        $this->setView('index');
        $this->setData([
            'user' => $user,
            'moduleAccess' => CeptriAccess::moduleAccess($user),
            'csrfToken' => CSRF_TOKEN,
            'acts' => $acts,
            'selectedActa' => $selectedActa,
            'students' => $students,
            'events' => $events,
            'periods' => $periods,
            'status' => $status,
            'period' => $period,
            'flash' => $this->consumeFlash(),
        ]);
        $this->render();
    }

    public function decide()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('academic.acts.review');
        $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
        $decision = (string) ($_POST['decision'] ?? '');
        $observation = trim((string) ($_POST['observation'] ?? ''));
        if (!$assignmentId || !in_array($decision, ['aprobada', 'rechazada'], true) ||
            ($decision === 'rechazada' && ($observation === '' || mb_strlen($observation) > 500)) ||
            ($decision === 'aprobada' && $observation !== '')) {
            $this->fail('Escribe un motivo de devolución (máximo 500 caracteres) o aprueba sin observación.', $assignmentId ?: null);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare(
                'SELECT status FROM ceptri_academic_actas WHERE group_subject_id = :id FOR UPDATE'
            );
            $lock->execute(['id' => $assignmentId]);
            $oldStatus = $lock->fetchColumn();
            if ($oldStatus !== 'enviada') {
                throw new DomainException('Solo se pueden aprobar o devolver actas que estén en revisión.');
            }
            if ($decision === 'aprobada') {
                $students = $pdo->prepare(
                    'SELECT COUNT(*) FROM ceptri_academic_student_subjects ass
                     LEFT JOIN ceptri_academic_grades grades
                        ON grades.group_subject_id = ass.group_subject_id
                        AND grades.enrollment_id = ass.enrollment_id
                     WHERE ass.group_subject_id = :group_subject_id
                        AND (grades.partial_1 IS NULL OR grades.partial_2 IS NULL OR grades.partial_3 IS NULL)'
                );
                $students->execute(['group_subject_id' => $assignmentId]);
                if ((int) $students->fetchColumn() > 0) {
                    throw new DomainException('No se puede aprobar: faltan calificaciones de uno o más alumnos.');
                }
            }
            $update = $pdo->prepare(
                'UPDATE ceptri_academic_actas
                 SET status = :status, reviewed_by = :reviewed_by,
                     reviewed_at = CURRENT_TIMESTAMP, observation = :observation
                 WHERE group_subject_id = :group_subject_id'
            );
            $update->execute([
                'status' => $decision,
                'reviewed_by' => (int) $user['id'],
                'observation' => $decision === 'rechazada' ? $observation : null,
                'group_subject_id' => $assignmentId,
            ]);
            $event = $pdo->prepare(
                'INSERT INTO ceptri_academic_acta_events
                    (group_subject_id, old_status, new_status, observation, changed_by)
                 VALUES (:group_subject_id, :old_status, :new_status, :observation, :changed_by)'
            );
            $event->execute([
                'group_subject_id' => $assignmentId,
                'old_status' => $oldStatus,
                'new_status' => $decision,
                'observation' => $decision === 'rechazada' ? $observation : null,
                'changed_by' => (int) $user['id'],
            ]);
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
        $this->setFlash('success', $decision === 'aprobada'
            ? 'El acta fue aprobada y cerrada; las calificaciones quedaron bloqueadas.'
            : 'El acta fue devuelta al docente con la observación indicada.');
        Redirect::to('acts?acta_id=' . $assignmentId);
    }

    public function pdf()
    {
        CeptriAccess::requirePermission('academic.acts.review');
        $assignmentId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);
        if (!$assignmentId) {
            http_response_code(400);
            exit('Selecciona un acta válida.');
        }
        $pdo = Db::connect(true);
        $actaQuery = $pdo->prepare(
            'SELECT a.status, a.signed_at, a.reviewed_at, a.observation,
                    g.period_key, g.group_name, g.career, subj.subject_name,
                    teacher.nombre_completo AS teacher_name, reviewer.nombre_completo AS reviewer_name
             FROM ceptri_academic_actas a
             INNER JOIN ceptri_academic_group_subjects gs ON gs.id = a.group_subject_id
             INNER JOIN ceptri_academic_groups g ON g.id = gs.group_id
             INNER JOIN ceptri_academic_subjects subj ON subj.id = gs.subject_id
             LEFT JOIN ceptri_academic_teacher_assignments ta ON ta.group_subject_id = gs.id
             LEFT JOIN bee_users teacher ON teacher.id = ta.teacher_user_id
             LEFT JOIN bee_users reviewer ON reviewer.id = a.reviewed_by
             WHERE a.group_subject_id = :id'
        );
        $actaQuery->execute(['id' => $assignmentId]);
        $acta = $actaQuery->fetch(PDO::FETCH_ASSOC);
        if (!$acta) {
            http_response_code(404);
            exit('No se encontró el acta solicitada.');
        }
        if ($acta['status'] !== 'aprobada') {
            http_response_code(409);
            exit('Solo se puede descargar el PDF oficial de un acta aprobada.');
        }
        $studentsQuery = $pdo->prepare(
            'SELECT s.matricula, s.nombre_completo, grades.partial_1, grades.partial_2,
                    grades.partial_3, ROUND((grades.partial_1 + grades.partial_2 + grades.partial_3) / 3, 2) AS average
             FROM ceptri_academic_student_subjects ass
             INNER JOIN ceptri_student_enrollments e ON e.id = ass.enrollment_id
             INNER JOIN ceptri_students s ON s.id = e.student_id
             INNER JOIN ceptri_academic_grades grades
                ON grades.group_subject_id = ass.group_subject_id AND grades.enrollment_id = ass.enrollment_id
             WHERE ass.group_subject_id = :id ORDER BY s.nombre_completo'
        );
        $studentsQuery->execute(['id' => $assignmentId]);
        $rows = '';
        foreach ($studentsQuery->fetchAll(PDO::FETCH_ASSOC) as $index => $student) {
            $rows .= '<tr><td>' . ($index + 1) . '</td><td>' . $this->escape($student['matricula']) .
                '</td><td>' . $this->escape($student['nombre_completo']) . '</td><td>' .
                number_format((float) $student['partial_1'], 2) . '</td><td>' .
                number_format((float) $student['partial_2'], 2) . '</td><td>' .
                number_format((float) $student['partial_3'], 2) . '</td><td><strong>' .
                number_format((float) $student['average'], 2) . '</strong></td></tr>';
        }
        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException('Dompdf no está disponible; ejecuta composer install en backend/app.');
        }
        $html = '<meta charset="utf-8"><style>body{font:10px DejaVu Sans;color:#172033}h1{color:#1e3a8a}table{border-collapse:collapse;width:100%;margin-top:20px}th,td{border:1px solid #cbd5e1;padding:7px;text-align:left}th{background:#eff6ff}.signature{margin-top:48px;display:flex;justify-content:space-around}</style>' .
            '<h1>Acta de calificaciones</h1><p>CEPTRI · Control Escolar</p><p><strong>Materia:</strong> ' .
            $this->escape($acta['subject_name']) . ' · <strong>Grupo:</strong> ' . $this->escape($acta['group_name']) .
            ' · <strong>Cuatrimestre:</strong> ' . $this->escape($acta['period_key']) .
            '</p><p><strong>Carrera:</strong> ' . $this->escape($acta['career']) .
            ' · <strong>Docente:</strong> ' . $this->escape($acta['teacher_name'] ?? '') .
            '</p><p><strong>Firmada:</strong> ' . $this->escape($acta['signed_at'] ?? '') .
            ' · <strong>Revisada:</strong> ' . $this->escape($acta['reviewed_at'] ?? '') .
            ' · <strong>Control Escolar:</strong> ' . $this->escape($acta['reviewer_name'] ?? '') .
            '</p><table><thead><tr><th>No.</th><th>Matrícula</th><th>Alumno</th><th>Parcial 1</th><th>Parcial 2</th><th>Parcial 3</th><th>Promedio</th></tr></thead><tbody>' .
            $rows . '</tbody></table><div class="signature"><p>____________________________<br>Firma docente</p><p>____________________________<br>Control Escolar</p></div>';
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', 'landscape');
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Disposition: attachment; filename="acta-' . $assignmentId . '.pdf"');
        echo $pdf->output();
    }

    private function validPeriod(string $period): bool
    {
        return preg_match('/\A20[0-9]{2}-[1-3]\z/', $period) === 1;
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
        $_SESSION['acts_flash'] = ['type' => $type, 'message' => $message];
    }

    private function consumeFlash(): array
    {
        $flash = $_SESSION['acts_flash'] ?? [];
        unset($_SESSION['acts_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function fail(string $message, ?int $assignmentId = null): void
    {
        $this->setFlash('error', $message);
        Redirect::to($assignmentId ? 'acts?acta_id=' . $assignmentId : 'acts');
    }
}
