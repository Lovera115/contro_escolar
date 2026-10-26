<?php
$statusLabels = ['borrador' => 'Borrador', 'enviada' => 'En revisión', 'aprobada' => 'Aprobada', 'rechazada' => 'Devuelta'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Revisión de actas · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="app-layout">
<?php require INCLUDES . 'moduleSidebar.php'; ?>
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <span class="eyebrow">CONTROL ESCOLAR</span>
            <h1>Recepción y revisión de actas</h1>
            <p>Valida las calificaciones firmadas por los docentes y cierra el periodo académico.</p>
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
            <div><span class="eyebrow">ACTAS DOCENTES</span><h2>Envíos y cierres</h2></div>
            <span class="count-badge"><?= count($d->acts) ?> actas</span>
        </div>
        <form class="finance-filter" method="get" action="<?= htmlspecialchars(URL . 'acts', ENT_QUOTES, 'UTF-8') ?>">
            <label>Estado
                <select name="status">
                    <?php foreach (['todos' => 'Todos', 'enviada' => 'En revisión', 'aprobada' => 'Aprobada', 'rechazada' => 'Devuelta'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $d->status === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Cuatrimestre
                <select name="period">
                    <option value="todos">Todos</option>
                    <?php foreach ($d->periods as $period): ?>
                        <option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?>" <?= $d->period === $period ? 'selected' : '' ?>><?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="button button-secondary" type="submit">Filtrar</button>
            <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'acts', ENT_QUOTES, 'UTF-8') ?>">Limpiar</a>
        </form>
        <div class="table-scroll">
            <table class="admin-table">
                <thead><tr><th>Materia / grupo</th><th>Docente</th><th>Cuatrimestre</th><th>Alumnos con 3 parciales</th><th>Estado</th><th>Enviada</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($d->acts as $acta): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($acta->subject_name, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($acta->career, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($acta->group_name, ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td><?= htmlspecialchars($acta->teacher_name ?? 'Docente no disponible', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($acta->period_key, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int) $acta->complete_grades ?>/<?= (int) $acta->student_count ?></td>
                        <td><span class="status-badge <?= $acta->status === 'aprobada' ? 'status-active' : ($acta->status === 'rechazada' ? 'status-inactive' : 'status-review') ?>"><?= htmlspecialchars($statusLabels[$acta->status] ?? $acta->status, ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><?= htmlspecialchars($acta->signed_at ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><a class="button button-small button-secondary" href="<?= htmlspecialchars(URL . 'acts?acta_id=' . (int) $acta->group_subject_id, ENT_QUOTES, 'UTF-8') ?>">Revisar</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (count($d->acts) === 0): ?><tr><td colspan="7" class="empty-state">No hay actas con estos filtros. Los envíos docentes aparecerán aquí para revisión.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($d->selectedActa): ?>
        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">ACTA · <?= htmlspecialchars($d->selectedActa->period_key, ENT_QUOTES, 'UTF-8') ?></span>
                    <h2><?= htmlspecialchars($d->selectedActa->subject_name, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($d->selectedActa->group_name, ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="muted"><?= htmlspecialchars($d->selectedActa->career, ENT_QUOTES, 'UTF-8') ?> · Docente: <?= htmlspecialchars($d->selectedActa->teacher_name ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <span class="status-badge <?= $d->selectedActa->status === 'aprobada' ? 'status-active' : ($d->selectedActa->status === 'rechazada' ? 'status-inactive' : 'status-review') ?>"><?= htmlspecialchars($statusLabels[$d->selectedActa->status] ?? $d->selectedActa->status, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <?php if ($d->selectedActa->status === 'aprobada'): ?>
                <a class="button button-primary" href="<?= htmlspecialchars(URL . 'acts/pdf?assignment_id=' . (int) $d->selectedActa->group_subject_id, ENT_QUOTES, 'UTF-8') ?>">Descargar acta oficial PDF</a>
            <?php endif; ?>
            <div class="table-scroll">
                <table class="admin-table">
                    <thead><tr><th>No.</th><th>Matrícula</th><th>Alumno</th><th>Parcial 1</th><th>Parcial 2</th><th>Parcial 3</th><th>Promedio final</th></tr></thead>
                    <tbody>
                    <?php foreach ($d->students as $index => $student): ?>
                        <?php
                        $complete = $student->partial_1 !== null && $student->partial_2 !== null && $student->partial_3 !== null;
                        $average = $complete ? ((float) $student->partial_1 + (float) $student->partial_2 + (float) $student->partial_3) / 3 : null;
                        ?>
                        <tr>
                            <td><?= $index + 1 ?></td><td><?= htmlspecialchars($student->matricula, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><strong><?= htmlspecialchars($student->nombre_completo, ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= $student->partial_1 === null ? 'Pendiente' : number_format((float) $student->partial_1, 2) ?></td>
                            <td><?= $student->partial_2 === null ? 'Pendiente' : number_format((float) $student->partial_2, 2) ?></td>
                            <td><?= $student->partial_3 === null ? 'Pendiente' : number_format((float) $student->partial_3, 2) ?></td>
                            <td><?= $average === null ? '—' : number_format($average, 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($d->students) === 0): ?><tr><td colspan="7" class="empty-state">El acta no tiene alumnos.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($d->selectedActa->status === 'enviada'): ?>
                <div class="acta-review-actions">
                    <form method="post" action="<?= htmlspecialchars(URL . 'acts/decide', ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="assignment_id" value="<?= (int) $d->selectedActa->group_subject_id ?>">
                        <input type="hidden" name="decision" value="aprobada">
                        <button class="button button-primary" type="submit">Aprobar y cerrar acta</button>
                    </form>
                    <form class="acta-return-form" method="post" action="<?= htmlspecialchars(URL . 'acts/decide', ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="assignment_id" value="<?= (int) $d->selectedActa->group_subject_id ?>">
                        <input type="hidden" name="decision" value="rechazada">
                        <label>Motivo para devolver al docente
                            <input name="observation" maxlength="500" required placeholder="Describe qué se debe corregir">
                        </label>
                        <button class="button button-secondary" type="submit">Devolver para corrección</button>
                    </form>
                </div>
            <?php elseif ($d->selectedActa->observation): ?>
                <p class="flash flash-error">Motivo de devolución: <?= htmlspecialchars($d->selectedActa->observation, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if (count($d->events) > 0): ?>
                <details class="acta-history"><summary>Historial de cambios</summary>
                    <div class="table-scroll"><table class="admin-table"><thead><tr><th>Fecha</th><th>Estado</th><th>Usuario</th><th>Observación</th></tr></thead><tbody>
                    <?php foreach ($d->events as $event): ?>
                        <tr><td><?= htmlspecialchars($event->created_at, ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(($statusLabels[$event->old_status ?? ''] ?? 'Inicio') . ' → ' . ($statusLabels[$event->new_status] ?? $event->new_status), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($event->changed_by_name ?? 'Cuenta eliminada', ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($event->observation ?? '—', ENT_QUOTES, 'UTF-8') ?></td></tr>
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
