<?php
$section = (string) ($_GET['section'] ?? 'dashboard');
$sections = ['dashboard' => 'Mi portal', 'profile' => 'Mis datos', 'documents' => 'Expediente digital', 'grades' => 'Trayectoria académica'];
$dayNames = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$average = $d->average === null ? '—' : number_format((float) $d->average, 2);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Mi portal · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="app-layout">
<?php require INCLUDES . 'moduleSidebar.php'; ?>
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <span class="eyebrow">PORTAL DEL ALUMNO</span>
            <h1>Hola, <?= htmlspecialchars($d->student->nombre_completo, ENT_QUOTES, 'UTF-8') ?></h1>
            <p><?= htmlspecialchars($d->student->matricula, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($d->student->carrera, ENT_QUOTES, 'UTF-8') ?></p>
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

    <nav class="portal-section-nav" aria-label="Secciones del portal del alumno">
        <?php foreach ($sections as $key => $label): ?>
            <a class="button <?= $section === $key ? 'button-primary' : 'button-secondary' ?>" href="<?= htmlspecialchars(URL . 'portal?section=' . $key . ($d->period !== '' ? '&period=' . rawurlencode($d->period) : ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($section === 'profile'): ?>
        <form method="post" action="<?= htmlspecialchars(URL . 'portal/save-profile', ENT_QUOTES, 'UTF-8') ?>" class="portal-backend-profile">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <section class="panel">
                <div class="panel-heading"><div><span class="eyebrow">INFORMACIÓN PERSONAL</span><h2>Datos institucionales</h2><p class="muted">Los datos de identidad son de solo lectura. Para corregirlos, solicita apoyo a Control Escolar.</p></div><span class="status-badge status-review">Solo lectura</span></div>
                <div class="portal-profile-grid">
                    <label>Matrícula<input value="<?= htmlspecialchars($d->profile->matricula, ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>Nombre completo<input value="<?= htmlspecialchars($d->profile->nombre_completo, ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>Carrera<input value="<?= htmlspecialchars($d->profile->carrera, ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>Fecha de nacimiento<input value="<?= htmlspecialchars($d->profile->birth_date ?? 'No registrada', ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>CURP<input value="<?= htmlspecialchars($d->profile->curp ?? 'No registrada', ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>INE / identificación<input value="<?= htmlspecialchars($d->profile->id_number ?? 'No registrada', ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>Sexo<input value="<?= htmlspecialchars($d->profile->sex ?? 'No registrado', ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                    <label>Estado civil<input value="<?= htmlspecialchars($d->profile->marital_status ?? 'No registrado', ENT_QUOTES, 'UTF-8') ?>" readonly></label>
                </div>
            </section>
            <section class="panel">
                <div class="panel-heading"><div><span class="eyebrow">CONTACTO</span><h2>Datos de contacto y domicilio</h2><p class="muted">Mantén actualizados tus medios de contacto y residencia.</p></div></div>
                <div class="portal-profile-grid">
                    <label>Correo electrónico<input type="email" name="email" maxlength="254" required value="<?= htmlspecialchars($d->profile->email, ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Confirmar correo<input type="email" name="email_confirmation" maxlength="254" required value="<?= htmlspecialchars($d->profile->email, ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Teléfono local<input name="home_phone" maxlength="20" value="<?= htmlspecialchars($d->profile->home_phone ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Teléfono de trabajo<input name="work_phone" maxlength="20" value="<?= htmlspecialchars($d->profile->work_phone ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Celular<input name="mobile_phone" maxlength="20" value="<?= htmlspecialchars($d->profile->mobile_phone ?? $d->profile->telefono ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Estado<input name="address_state" maxlength="80" value="<?= htmlspecialchars($d->profile->address_state ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Municipio<input name="address_municipality" maxlength="100" value="<?= htmlspecialchars($d->profile->address_municipality ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Colonia<input name="address_neighborhood" maxlength="120" value="<?= htmlspecialchars($d->profile->address_neighborhood ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Calle<input name="address_street" maxlength="160" value="<?= htmlspecialchars($d->profile->address_street ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Número exterior<input name="address_exterior" maxlength="20" value="<?= htmlspecialchars($d->profile->address_exterior ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Número interior<input name="address_interior" maxlength="20" value="<?= htmlspecialchars($d->profile->address_interior ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Entre calle<input name="address_between_1" maxlength="160" value="<?= htmlspecialchars($d->profile->address_between_1 ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label>Y calle<input name="address_between_2" maxlength="160" value="<?= htmlspecialchars($d->profile->address_between_2 ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label class="portal-profile-wide">Referencias<textarea name="address_references" maxlength="500" rows="3"><?= htmlspecialchars($d->profile->address_references ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></label>
                </div>
                <div class="portal-form-actions"><button class="button button-primary" type="submit">Guardar datos de contacto</button></div>
            </section>
        </form>
    <?php elseif ($section === 'documents'): ?>
        <section class="panel">
            <div class="panel-heading"><div><span class="eyebrow">DOCUMENTACIÓN</span><h2>Expediente digital</h2><p class="muted">Sube PDF, JPG o PNG. Máximo <?= number_format((int) $d->maxUploadBytes / 1048576, 1) ?> MB por archivo.</p></div><span class="status-badge <?= $d->approvedDocuments === count($d->requirements) ? 'status-active' : 'status-review' ?>"><?= (int) $d->approvedDocuments ?>/<?= count($d->requirements) ?> aprobados</span></div>
            <div class="portal-document-list">
                <?php foreach ($d->documents as $document): ?>
                    <?php $statusClass = match ($document->status) { 'aprobado' => 'status-active', 'rechazado' => 'status-inactive', default => 'status-review' }; ?>
                    <article class="portal-document-card <?= $document->status === 'aprobado' ? 'portal-document-approved' : ($document->status === 'rechazado' ? 'portal-document-rejected' : ($document->status === 'en_revision' ? 'portal-document-review' : 'portal-document-missing')) ?>">
                        <div><strong><?= htmlspecialchars($document->name, ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if ($document->id): ?>
                                <small>
                                    <a href="<?= htmlspecialchars(URL . 'portal/document-file?id=' . (int) $document->id, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= htmlspecialchars($document->original_name, ENT_QUOTES, 'UTF-8') ?></a>
                                    · <?= htmlspecialchars($document->created_at, ENT_QUOTES, 'UTF-8') ?>
                                </small>
                                <?php if ($document->observation): ?><small class="portal-document-observation">Motivo de revisión: <?= htmlspecialchars($document->observation, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                <?php if ($document->reviewer_name): ?><small>Revisó: <?= htmlspecialchars($document->reviewer_name, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                            <?php else: ?>
                                <small>Aún no se ha cargado este requisito.</small>
                            <?php endif; ?>
                        </div>
                        <span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($document->status ? ucfirst(str_replace('_', ' ', $document->status)) : 'Pendiente', ENT_QUOTES, 'UTF-8') ?></span>
                        <form class="portal-document-upload" method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(URL . 'portal/upload-document', ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="requirement_id" value="<?= htmlspecialchars($document->requirement_id, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                            <button class="button button-small button-secondary" type="submit"><?= $document->id ? 'Reemplazar documento' : 'Subir documento' ?></button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="muted">Cada nueva carga conserva la versión anterior. Al cargar o reemplazar, el archivo regresa a revisión de Control Escolar.</p>
        </section>
    <?php elseif ($section === 'grades'): ?>
        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">TRAYECTORIA</span><h2>Calificaciones y asistencia</h2><p class="muted">Consulta tus resultados de materias inscritas por cuatrimestre.</p></div>
                <form method="get" action="<?= htmlspecialchars(URL . 'portal', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="section" value="grades">
                    <label>Cuatrimestre
                        <select name="period" onchange="this.form.submit()">
                            <?php foreach ($d->periods as $period): ?><option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?>" <?= $d->period === $period ? 'selected' : '' ?>><?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                        </select>
                    </label>
                </form>
            </div>
            <div class="portal-summary-grid">
                <article><span>Materias inscritas</span><strong><?= count($d->subjects) ?></strong></article>
                <article><span>Promedio del periodo</span><strong><?= $average ?></strong></article>
                <article><span>Materias aprobadas</span><strong><?= (int) $d->passedSubjects ?></strong></article>
                <article><span>Asistencia acumulada</span><strong><?= $d->attendancePercent === null ? '—' : (int) $d->attendancePercent . '%' ?></strong></article>
            </div>
            <div class="table-scroll">
                <table class="admin-table"><thead><tr><th>Materia / grupo</th><th>Docente</th><th>Parcial 1</th><th>Parcial 2</th><th>Parcial 3</th><th>Promedio</th><th>Estado</th><th>Asistencia</th></tr></thead>
                <tbody>
                <?php foreach ($d->subjects as $subject): ?>
                    <?php $gradeClass = $subject->grade_status === 'Aprobada' ? 'status-active' : ($subject->grade_status === 'No aprobada' ? 'status-inactive' : 'status-review'); ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($subject->subject_name, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($subject->group_name, ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td><?= htmlspecialchars($subject->teacher_name ?? 'Sin docente asignado', ENT_QUOTES, 'UTF-8') ?></td>
                        <?php foreach (['partial_1', 'partial_2', 'partial_3'] as $partial): ?><td><?= $subject->$partial === null ? 'Pendiente' : number_format((float) $subject->$partial, 1) ?></td><?php endforeach; ?>
                        <td><?= $subject->average === null ? '—' : number_format((float) $subject->average, 2) ?></td>
                        <td><span class="status-badge <?= $gradeClass ?>"><?= htmlspecialchars($subject->grade_status, ENT_QUOTES, 'UTF-8') ?><?= $subject->acta_status === 'aprobada' ? ' · Acta oficial' : '' ?></span></td>
                        <td><?= $subject->attendance_percent === null ? '—' : (int) $subject->attendance_percent . '%' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (count($d->subjects) === 0): ?><tr><td colspan="8" class="empty-state">No hay materias inscritas en este cuatrimestre.</td></tr><?php endif; ?>
                </tbody></table>
            </div>
        </section>
    <?php else: ?>
        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">RESUMEN DEL ALUMNO</span><h2>Mi cuatrimestre</h2></div>
                <?php if (count($d->periods) > 0): ?><form method="get" action="<?= htmlspecialchars(URL . 'portal', ENT_QUOTES, 'UTF-8') ?>"><label>Consultar cuatrimestre<select name="period" onchange="this.form.submit()"><?php foreach ($d->periods as $period): ?><option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?>" <?= $d->period === $period ? 'selected' : '' ?>><?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label></form><?php endif; ?>
            </div>
            <div class="portal-summary-grid">
                <article><span>Materias inscritas</span><strong><?= count($d->subjects) ?></strong></article>
                <article><span>Promedio del periodo</span><strong><?= $average ?></strong></article>
                <article><span>Materias aprobadas</span><strong><?= (int) $d->passedSubjects ?></strong></article>
                <article><span>Asistencia acumulada</span><strong><?= $d->attendancePercent === null ? '—' : (int) $d->attendancePercent . '%' ?></strong></article>
            </div>
            <h2>Mi horario semanal</h2>
            <div class="table-scroll">
                <table class="admin-table"><thead><tr><th>Día</th><th>Hora</th><th>Materia</th><th>Grupo</th><th>Docente</th><th>Aula</th></tr></thead><tbody>
                <?php foreach ($d->schedules as $schedule): ?><tr><td><?= htmlspecialchars($dayNames[(int) $schedule->day_of_week] ?? '', ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(substr($schedule->start_time, 0, 5) . '–' . substr($schedule->end_time, 0, 5), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($schedule->subject_name, ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($schedule->group_name, ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($schedule->teacher_name ?? '—', ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($schedule->room ?? '—', ENT_QUOTES, 'UTF-8') ?></td></tr><?php endforeach; ?>
                <?php if (count($d->schedules) === 0): ?><tr><td colspan="6" class="empty-state">No hay sesiones de horario registradas para este periodo.</td></tr><?php endif; ?>
                </tbody></table>
            </div>
            <p><a class="button button-secondary" href="<?= htmlspecialchars(URL . 'portal?section=grades' . ($d->period !== '' ? '&period=' . rawurlencode($d->period) : ''), ENT_QUOTES, 'UTF-8') ?>">Consultar trayectoria completa</a>
            <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'portal?section=documents', ENT_QUOTES, 'UTF-8') ?>">Revisar expediente digital</a></p>
        </section>
    <?php endif; ?>
</main>
</div>
</body>
</html>
