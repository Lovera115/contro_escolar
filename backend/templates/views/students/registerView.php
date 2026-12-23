<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Registrar alumno · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="app-layout">
<?php require INCLUDES . 'moduleSidebar.php'; ?>
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <a class="back-link" href="<?= htmlspecialchars(URL . 'students', ENT_QUOTES, 'UTF-8') ?>">← Volver al padrón</a>
            <span class="eyebrow">CONTROL ESCOLAR</span>
            <h1>Registrar alumno</h1>
            <p>Registra el expediente y su primera inscripción cuatrimestral.</p>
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

    <section class="panel student-registration-panel">
        <div class="panel-heading student-registration-heading">
            <div><span class="eyebrow">NUEVO EXPEDIENTE</span><h2>Datos del alumno</h2></div>
            <button class="button button-primary" type="submit" form="student-registration-form">Registrar e inscribir</button>
        </div>
        <form id="student-registration-form" class="stack-form" method="post" action="<?= htmlspecialchars(URL . 'students/save', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label>Matrícula
                <input name="matricula" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9-]{2,31}" required placeholder="Ej. 2024-0312">
            </label>
            <label>Nombre completo
                <input name="nombre_completo" maxlength="160" required>
            </label>
            <label>Correo electrónico
                <input type="email" name="email" maxlength="254" required>
            </label>
            <label>Teléfono (opcional)
                <input type="tel" name="telefono" maxlength="30">
            </label>
            <label>Carrera
                <select name="carrera" required>
                    <option value="">Selecciona una carrera...</option>
                    <?php foreach ($d->careers as $career): ?>
                        <option value="<?= htmlspecialchars($career, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($career, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Estado académico
                <select name="estado" required>
                    <option value="activo" selected>Activo</option>
                    <option value="baja">Baja</option>
                    <option value="egresado">Egresado</option>
                </select>
            </label>
            <label>Cuatrimestre de inscripción
                <select name="period_key" id="student-initial-period" required>
                    <?php foreach ($d->periodOptions as $period): ?>
                        <option value="<?= htmlspecialchars($period->key, ENT_QUOTES, 'UTF-8') ?>" <?= $period->key === $d->defaultPeriod ? 'selected' : '' ?>>
                            <?= htmlspecialchars($period->label, ENT_QUOTES, 'UTF-8') ?><?= $period->key === $d->defaultPeriod ? ' · periodo actual' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small>Selecciona el cuatrimestre en el que inicia el alumno. El expediente, la inscripción y su cuenta de adeudo se guardan en una sola operación.</small>
            </label>
            <label>Generación (ciclo)
                <input id="student-generation-preview" type="text" value="<?= htmlspecialchars(CeptriAcademicCycle::label(CeptriAcademicCycle::startYearFromPeriod($d->defaultPeriod)), ENT_QUOTES, 'UTF-8') ?>" readonly aria-describedby="student-generation-help">
                <small id="student-generation-help">Se asigna automáticamente según el año del cuatrimestre y queda disponible para Finanzas.</small>
            </label>
            <div class="form-actions">
                <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'students', ENT_QUOTES, 'UTF-8') ?>">Cancelar</a>
                <button class="button button-primary" type="submit">Registrar e inscribir</button>
            </div>
        </form>
    </section>
</main>
</div>
<script>
(() => {
    const period = document.getElementById('student-initial-period');
    const generation = document.getElementById('student-generation-preview');
    if (!period || !generation) {
        return;
    }
    const updateGeneration = () => {
        const [yearText, termText] = period.value.split('-');
        const startYear = Number(yearText) - (Number(termText) < 3 ? 1 : 0);
        generation.value = `${startYear}-${startYear + 1}`;
    };
    period.addEventListener('change', updateGeneration);
    updateGeneration();
})();
</script>
</body>
</html>
