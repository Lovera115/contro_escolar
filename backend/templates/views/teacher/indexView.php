<?php
$dayNames = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$actaLabels = ['borrador' => 'Borrador', 'enviada' => 'En revisión', 'aprobada' => 'Aprobada', 'rechazada' => 'Devuelta'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Portal docente · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="app-layout">
<?php require INCLUDES . 'moduleSidebar.php'; ?>
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <span class="eyebrow">DOCENCIA</span>
            <h1>Portal docente</h1>
            <p><?= htmlspecialchars($d->user->nombre_completo, ENT_QUOTES, 'UTF-8') ?> · grupos, asistencia y actas.</p>
        </div>
        <form method="post" action="<?= htmlspecialchars(URL . 'auth/logout', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button class="button button-secondary" type="submit">Cerrar sesión</button>
        </form>
    </header>
    <?php if (!empty($d->flash->message)): ?>
        <div class="flash flash-<?= htmlspecialchars($d->flash->type ?? 'info', ENT_QUOTES, 'UTF-8') ?>" role="status">
            <?= htmlspecialchars($d->flash->message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-heading">
            <div><span class="eyebrow">MIS GRUPOS</span><h2>Materias asignadas y horario</h2></div>
            <form class="period-filter" method="get" action="<?= htmlspecialchars(URL . 'teacher', ENT_QUOTES, 'UTF-8') ?>">
                <label>Cuatrimestre
                    <select name="period" onchange="this.form.submit()">
                        <?php foreach ($d->periods as $period): ?>
                            <option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?>" <?= $period === $d->period ? 'selected' : '' ?>><?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
        </div>
        <?php if (count($d->assignments) > 0): ?>
            <div class="teacher-assignment-grid">
                <?php foreach ($d->assignments as $assignment): ?>
                    <a class="teacher-assignment-card <?= $assignment->acta_status === 'aprobada' ? 'teacher-assignment-approved' : ($assignment->acta_status === 'rechazada' ? 'teacher-assignment-rejected' : 'teacher-assignment-review') ?>" href="<?= htmlspecialchars(URL . 'teacher?period=' . rawurlencode($d->period) . '&assignment_id=' . (int) $assignment->group_subject_id, ENT_QUOTES, 'UTF-8') ?>">
                        <span class="eyebrow"><?= htmlspecialchars($assignment->period_key, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($assignment->group_name, ENT_QUOTES, 'UTF-8') ?></span>
                        <strong><?= htmlspecialchars($assignment->subject_name, ENT_QUOTES, 'UTF-8') ?></strong>
                        <small><?= htmlspecialchars($assignment->career, ENT_QUOTES, 'UTF-8') ?> · <?= (int) $assignment->student_count ?> alumnos</small>
                        <span class="status-badge <?= $assignment->acta_status === 'aprobada' ? 'status-active' : ($assignment->acta_status === 'rechazada' ? 'status-inactive' : 'status-review') ?>">
                            Acta: <?= htmlspecialchars($actaLabels[$assignment->acta_status] ?? $assignment->acta_status, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="table-scroll">
                <table class="admin-table">
                    <thead><tr><th>Día</th><th>Hora</th><th>Materia</th><th>Grupo</th><th>Aula</th></tr></thead>
                    <tbody>
                    <?php
                    $scheduleRows = [];
                    foreach ($d->assignments as $assignment) {
                        foreach ($assignment->schedules as $schedule) {
                            $scheduleRows[] = [
                                'day' => (int) $schedule->day_of_week,
                                'start' => $schedule->start_time,
                                'end' => $schedule->end_time,
                                'subject' => $assignment->subject_name,
                                'group' => $assignment->group_name,
                                'room' => $schedule->room,
                            ];
                        }
                    }
                    usort($scheduleRows, static fn($a, $b) => [$a['day'], $a['start']] <=> [$b['day'], $b['start']]);
                    ?>
                    <?php foreach ($scheduleRows as $row): ?>
                        <tr><td><?= htmlspecialchars($dayNames[$row['day']] ?? '', ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(substr($row['start'], 0, 5) . '–' . substr($row['end'], 0, 5), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($row['group'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($row['room'] ?? 'Sin aula', ENT_QUOTES, 'UTF-8') ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$scheduleRows): ?><tr><td colspan="5" class="empty-state">Todavía no hay horarios capturados para este cuatrimestre. Control Escolar puede agregarlos desde la asignación académica.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty-state">No tienes materias asignadas para <?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>.</p>
        <?php endif; ?>
    </section>

    <?php if ($d->assignment): ?>
        <section class="panel" id="attendance">
            <div class="panel-heading">
                <div><span class="eyebrow">PASE DE LISTA</span><h2><?= htmlspecialchars($d->assignment->subject_name, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($d->assignment->group_name, ENT_QUOTES, 'UTF-8') ?></h2></div>
            </div>
            <?php if ($d->canAttendance): ?>
                <form method="get" action="<?= htmlspecialchars(URL . 'teacher', ENT_QUOTES, 'UTF-8') ?>" class="teacher-toolbar-form">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="assignment_id" value="<?= (int) $d->assignment->group_subject_id ?>">
                    <label>Fecha <input type="date" name="date" value="<?= htmlspecialchars($d->attendanceDate, ENT_QUOTES, 'UTF-8') ?>" required></label>
                    <button class="button button-secondary" type="submit">Consultar fecha</button>
                    <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'teacher/attendance-csv?assignment_id=' . (int) $d->assignment->group_subject_id . '&date=' . rawurlencode($d->attendanceDate), ENT_QUOTES, 'UTF-8') ?>">Lista CSV</a>
                    <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'teacher/attendance-pdf?assignment_id=' . (int) $d->assignment->group_subject_id . '&date=' . rawurlencode($d->attendanceDate), ENT_QUOTES, 'UTF-8') ?>">Reporte PDF</a>
                </form>
                <form method="post" action="<?= htmlspecialchars(URL . 'teacher/save-attendance', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="assignment_id" value="<?= (int) $d->assignment->group_subject_id ?>">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($d->attendanceDate, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="table-scroll">
                        <table class="admin-table">
                            <thead><tr><th>No.</th><th>Matrícula / alumno</th><th>Estatus</th><th>Asistencia del periodo</th><th>Observaciones</th></tr></thead>
                            <tbody>
                            <?php foreach ($d->students as $index => $student): ?>
                                <?php
                                $attendancePercent = (int) $student->attendance_total > 0
                                    ? round((int) $student->attendance_present / (int) $student->attendance_total * 100)
                                    : 0;
                                ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><strong><?= htmlspecialchars($student->matricula, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($student->nombre_completo, ENT_QUOTES, 'UTF-8') ?></small></td>
                                    <td><select name="status[<?= (int) $student->enrollment_id ?>]" required>
                                        <?php foreach (['presente' => 'Presente', 'retardo' => 'Retardo', 'justificada' => 'Falta justificada', 'falta' => 'Falta'] as $value => $label): ?>
                                            <option value="<?= $value ?>" <?= ($student->attendance_status ?? 'presente') === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select></td>
                                    <td><?= $attendancePercent ?>% <small><?= (int) $student->attendance_present ?>/<?= (int) $student->attendance_total ?> presentes · <?= (int) $student->attendance_late ?> retardos · <?= (int) $student->attendance_absent ?> faltas</small></td>
                                    <td><input name="observation[<?= (int) $student->enrollment_id ?>]" maxlength="180" value="<?= htmlspecialchars($student->attendance_observation ?? '', ENT_QUOTES, 'UTF-8') ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (count($d->students) === 0): ?><tr><td colspan="5" class="empty-state">No hay alumnos inscritos en esta materia.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($d->students) > 0): ?><button class="button button-primary" type="submit">Guardar asistencia del día</button><?php endif; ?>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel" id="grades">
            <div class="panel-heading">
                <div><span class="eyebrow">PARCIALES Y ACTA</span><h2>Calificaciones del cuatrimestre</h2><p class="muted">Escala de 0 a 10. El promedio se calcula con los parciales capturados.</p></div>
                <span class="status-badge <?= $d->assignment->acta_status === 'aprobada' ? 'status-active' : ($d->assignment->acta_status === 'rechazada' ? 'status-inactive' : 'status-review') ?>">Acta: <?= htmlspecialchars($actaLabels[$d->assignment->acta_status] ?? $d->assignment->acta_status, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <?php if ($d->assignment->acta_observation): ?><p class="flash flash-error">Observación de Control Escolar: <?= htmlspecialchars($d->assignment->acta_observation, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            <?php if ($d->canGrades && !in_array($d->assignment->acta_status, ['enviada', 'aprobada'], true)): ?>
                <form class="teacher-csv-import" method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(URL . 'teacher/import-grades', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="assignment_id" value="<?= (int) $d->assignment->group_subject_id ?>">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>">
                    <label>Importar CSV · matrícula,parcial1,parcial2,parcial3
                        <input type="file" name="grades_csv" accept=".csv,text/csv" required>
                    </label>
                    <button class="button button-secondary" type="submit">Importar calificaciones</button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= htmlspecialchars(URL . 'teacher/save-grades', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="assignment_id" value="<?= (int) $d->assignment->group_subject_id ?>">
                <input type="hidden" name="period" value="<?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>">
                <div class="table-scroll">
                    <table class="admin-table">
                        <thead><tr><th>No.</th><th>Matrícula / alumno</th><th>Parcial 1</th><th>Parcial 2</th><th>Parcial 3</th><th>Promedio</th><th>Estatus</th></tr></thead>
                        <tbody>
                        <?php foreach ($d->students as $index => $student): ?>
                            <?php
                            $grades = array_filter([$student->partial_1, $student->partial_2, $student->partial_3], static fn($grade) => $grade !== null);
                            $average = $grades ? array_sum(array_map('floatval', $grades)) / count($grades) : null;
                            $gradeStatus = $average === null ? 'Pendiente' : ($average >= 8 ? 'Aprobado' : ($average >= 6 ? 'A extraordinario' : 'Reprobado'));
                            ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><strong><?= htmlspecialchars($student->matricula, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($student->nombre_completo, ENT_QUOTES, 'UTF-8') ?></small></td>
                                <?php foreach (['partial_1', 'partial_2', 'partial_3'] as $partial): ?>
                                    <td><input class="grade-input" name="grades[<?= (int) $student->enrollment_id ?>][<?= $partial ?>]" type="number" min="0" max="10" step="0.01" value="<?= $student->$partial !== null ? htmlspecialchars((string) $student->$partial, ENT_QUOTES, 'UTF-8') : '' ?>" <?= !$d->canGrades || in_array($d->assignment->acta_status, ['enviada', 'aprobada'], true) ? 'readonly' : '' ?>></td>
                                <?php endforeach; ?>
                                <td><?= $average === null ? '—' : number_format($average, 2) ?></td>
                                <td><?= htmlspecialchars($gradeStatus, ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($d->students) === 0): ?><tr><td colspan="7" class="empty-state">No hay alumnos inscritos en esta materia.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($d->canGrades && !in_array($d->assignment->acta_status, ['enviada', 'aprobada'], true) && count($d->students) > 0): ?>
                    <div class="teacher-form-actions">
                        <button class="button button-secondary" type="submit">Guardar borrador</button>
                    </div>
                <?php endif; ?>
            </form>
            <?php if ($d->canGrades && in_array($d->assignment->acta_status, ['borrador', 'rechazada'], true) && count($d->students) > 0): ?>
                <form class="teacher-signature-form" method="post" action="<?= htmlspecialchars(URL . 'teacher/submit-acta', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="assignment_id" value="<?= (int) $d->assignment->group_subject_id ?>">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($d->period, ENT_QUOTES, 'UTF-8') ?>">
                    <label>Contraseña para firmar y enviar el acta
                        <input type="password" name="signature_password" autocomplete="current-password" required>
                    </label>
                    <button class="button button-primary" type="submit">Firmar digitalmente y enviar a Control Escolar</button>
                    <small>Para enviarla deben estar capturados los tres parciales de todos los alumnos. Al enviarse, la captura queda bloqueada hasta que Control Escolar la devuelva.</small>
                </form>
            <?php endif; ?>
            <?php if (count($d->actaEvents) > 0): ?>
                <details class="acta-history"><summary>Historial de revisión del acta</summary>
                    <div class="table-scroll"><table class="admin-table"><thead><tr><th>Fecha</th><th>Cambio</th><th>Usuario</th><th>Observación</th></tr></thead><tbody>
                    <?php foreach ($d->actaEvents as $event): ?>
                        <tr><td><?= htmlspecialchars($event->created_at, ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(($actaLabels[$event->old_status ?? ''] ?? 'Inicio') . ' → ' . ($actaLabels[$event->new_status] ?? $event->new_status), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($event->changed_by_name ?? 'Cuenta eliminada', ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($event->observation ?? '—', ENT_QUOTES, 'UTF-8') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                </details>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</div>
</body>
</html>
