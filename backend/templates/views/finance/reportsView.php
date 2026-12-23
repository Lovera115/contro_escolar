<?php
$filters = (array) $d->filters;
$months = (array) $d->months;
$filterQuery = [
    'q' => $filters['search'],
    'period' => $filters['period'],
    'generation' => $filters['generation'],
    'career' => $filters['career'],
    'group' => $filters['group'],
    'month' => $filters['month'],
];
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$periodMonths = [1 => 'Enero-Abril', 2 => 'Mayo-Agosto', 3 => 'Septiembre-Diciembre'];
$formatPeriod = static function (string $period) use ($periodMonths): string {
    [, $number] = array_pad(explode('-', $period, 2), 2, '');
    return $period . (isset($periodMonths[(int) $number]) ? ' · ' . $periodMonths[(int) $number] : '');
};
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($d->title ?? 'Reportes PDF · CEPTRI') ?></title>
    <link rel="stylesheet" href="<?= $escape(CSS . 'admin.css') ?>">
</head>
<body>
<div class="app-layout">
    <?php require INCLUDES . 'moduleSidebar.php'; ?>
    <main class="admin-shell">
        <header class="admin-header">
            <div>
                <a class="back-link" href="<?= $escape(URL . 'finance') ?>">← Finanzas</a>
                <span class="eyebrow">FINANZAS · DOCUMENTOS OFICIALES</span>
                <h1>Reportes PDF</h1>
                <p>Busca pagos o genera un listado académico y financiero con filtros.</p>
            </div>
            <form method="post" action="<?= $escape(URL . 'auth/logout') ?>">
                <input type="hidden" name="csrf" value="<?= $escape($d->csrfToken) ?>">
                <button class="button button-secondary" type="submit">Cerrar sesión</button>
            </form>
        </header>

        <section class="panel finance-reports-panel finance-report-filter-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">FILTROS</span><h2>Alcance del reporte</h2></div>
            </div>
            <form class="finance-filter finance-report-filter" method="get" action="<?= $escape(URL . 'finance/reports') ?>">
                <label class="finance-search">Buscar alumno, matrícula, folio o referencia
                    <input type="search" name="q" maxlength="120" value="<?= $escape($filters['search']) ?>" placeholder="Nombre, matrícula, folio o referencia">
                </label>
                <label>Cuatrimestre
                    <select name="period">
                        <option value="todos">Todos</option>
                        <?php foreach ($d->periods as $period): ?>
                            <option value="<?= $escape($period) ?>" <?= $filters['period'] === $period ? 'selected' : '' ?>><?= $escape($formatPeriod((string) $period)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Generación
                    <select name="generation">
                        <option value="todos">Todas las generaciones</option>
                        <?php foreach ($d->generations as $generation): ?>
                            <?php $cycle = CeptriAcademicCycle::label((int) $generation); ?>
                            <option value="<?= (int) $generation ?>" <?= $filters['generation'] === (string) $generation ? 'selected' : '' ?>><?= $escape($cycle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Carrera
                    <select name="career">
                        <option value="todos">Todas las carreras</option>
                        <?php foreach ($d->careers as $career): ?>
                            <option value="<?= $escape($career) ?>" <?= $filters['career'] === $career ? 'selected' : '' ?>><?= $escape($career) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Grupo
                    <select name="group">
                        <option value="todos">Todos los grupos</option>
                        <?php foreach ($d->groups as $group): ?>
                            <option value="<?= (int) $group->id ?>" <?= $filters['group'] === (string) $group->id ? 'selected' : '' ?>>
                                <?= $escape($group->group_name . ' · ' . $group->career . ' · ' . $group->period_key) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Mes de vencimiento / pago
                    <select name="month">
                        <option value="todos">Todos los meses</option>
                        <?php foreach ($months as $monthNumber => $monthName): ?>
                            <option value="<?= (int) $monthNumber ?>" <?= $filters['month'] === (string) $monthNumber ? 'selected' : '' ?>><?= $escape($monthName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="finance-filter-actions">
                    <button class="button button-primary" type="submit">Buscar</button>
                    <a class="button button-secondary" href="<?= $escape(URL . 'finance/reports') ?>">Limpiar</a>
                </div>
            </form>
        </section>

        <section class="panel finance-reports-panel">
            <div class="panel-heading finance-report-results-heading">
                <div><span class="eyebrow">LISTADO ACADÉMICO Y FINANCIERO</span><h2>Alumnos y estado de pagos</h2><p class="muted">El PDF aplica los filtros seleccionados en el panel superior.</p></div>
                <a class="button button-primary" href="<?= $escape(URL . 'finance/report-list-pdf?' . http_build_query($filterQuery)) ?>">Descargar listado PDF</a>
            </div>
            <div class="report-note">El reporte incluye matrícula, alumno, carrera, grupo, cuatrimestre, estado académico, estado de cuenta, pagos y saldo pendiente.</div>
        </section>

        <section class="panel finance-reports-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">COMPROBANTES INDIVIDUALES</span><h2>Pagos que coinciden con la búsqueda</h2><p class="muted">Selecciona un movimiento para generar su comprobante PDF institucional.</p></div>
                <span class="count-badge"><?= count($d->payments) ?> pagos</span>
            </div>
            <div class="table-scroll">
                <table class="admin-table finance-report-table">
                    <thead><tr><th>Fecha</th><th>Alumno / matrícula</th><th>Cuatrimestre</th><th>Mes</th><th>Folio</th><th>Concepto</th><th>Importe</th><th>Acción</th></tr></thead>
                    <tbody>
                    <?php foreach ($d->payments as $payment): ?>
                        <?php
                        $receiptQuery = $filterQuery + ['payment_id' => (int) $payment->payment_id];
                        $paymentMonth = (int) $payment->payment_month;
                        ?>
                        <tr>
                            <td><?= $escape(date('d/m/Y', strtotime((string) $payment->paid_on))) ?></td>
                            <td><strong><?= $escape($payment->nombre_completo) ?></strong><small><?= $escape($payment->matricula) ?></small></td>
                            <td><?= $escape($formatPeriod((string) $payment->period_key)) ?></td>
                            <td><?= $escape($months[$paymentMonth] ?? '—') ?></td>
                            <td><?= $escape($payment->folio) ?></td>
                            <td><?= $escape($payment->concept) ?></td>
                            <td><strong>$<?= number_format((float) $payment->amount, 2) ?></strong></td>
                            <td><a class="button button-small button-secondary" href="<?= $escape(URL . 'finance/payment-receipt-pdf?' . http_build_query($receiptQuery)) ?>">Comprobante PDF</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$d->payments): ?>
                        <tr><td class="empty-state" colspan="8">No se encontraron pagos registrados para estos filtros.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($d->payments) >= 1000): ?><p class="report-note">Se muestran hasta 1,000 pagos. Refina los filtros para consultar más resultados.</p><?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
