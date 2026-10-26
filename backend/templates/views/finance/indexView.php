<?php
$periodMonths = [1 => 'Enero-Abril', 2 => 'Mayo-Agosto', 3 => 'Septiembre-Diciembre'];
    $formatPeriod = static function (string $period) use ($periodMonths): string {
        [, $number] = array_pad(explode('-', $period, 2), 2, '');
        return $period . (isset($periodMonths[(int) $number]) ? ' · ' . $periodMonths[(int) $number] : '');
    };
    $statusLabels = ['al_corriente' => 'Al corriente', 'adeudo' => 'Adeudo', 'pendiente' => 'Pendiente', 'vencido' => 'Vencido', 'baja' => 'Baja'];
    $statusClasses = ['al_corriente' => 'status-active', 'adeudo' => 'status-review', 'pendiente' => 'status-review', 'vencido' => 'status-inactive', 'baja' => 'status-missing'];
    $filterQuery = ['q' => $d->search, 'period' => $d->period, 'career' => $d->career, 'month' => $d->month, 'status' => $d->statusFilter];
    $filterUrl = static fn(string $status): string => URL . 'finance?' . http_build_query(array_replace($filterQuery, ['status' => $status]));
    $currency = static fn($amount): string => '$' . number_format((float) $amount, 2);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($d->title ?? 'Finanzas · CEPTRI', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(CSS . 'admin.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="app-layout">
<?php require INCLUDES . 'moduleSidebar.php'; ?>
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <span class="eyebrow">FINANZAS</span>
            <h1>Administración de pagos y registro de alumnos</h1>
            <p>Consulta saldos por cuatrimestre, administra cargos y registra pagos con su soporte.</p>
        </div>
        <?php if ($d->canManageStudents): ?><a class="button button-primary" href="<?= htmlspecialchars(URL . 'students', ENT_QUOTES, 'UTF-8') ?>">＋ Registrar alumno</a><?php endif; ?>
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

    <section class="finance-dashboard">
        <div class="finance-metrics">
            <article class="finance-metric"><span class="finance-metric-icon finance-icon-students">▣</span><div><strong><?= (int) $d->statusCounts->todos ?></strong><small>CUENTAS CUATRIMESTRALES</small></div></article>
            <article class="finance-metric"><span class="finance-metric-icon finance-icon-current">✓</span><div><strong><?= (int) $d->statusCounts->al_corriente ?></strong><small>AL CORRIENTE</small></div></article>
            <article class="finance-metric"><span class="finance-metric-icon finance-icon-pending">◷</span><div><strong><?= (int) $d->statusCounts->pendiente ?></strong><small>PENDIENTES</small></div></article>
            <article class="finance-metric"><span class="finance-metric-icon finance-icon-overdue">!</span><div><strong><?= (int) $d->statusCounts->vencido ?></strong><small>VENCIDOS</small></div></article>
            <article class="finance-metric finance-metric-total"><span class="finance-metric-icon finance-icon-total">$</span><div><strong><?= $currency($d->totalBalance) ?></strong><small>SALDO TOTAL POR COBRAR</small></div></article>
        </div>
        <nav class="finance-status-tabs" aria-label="Filtrar por estado">
            <?php foreach (['todos' => 'Todos', 'al_corriente' => 'Al corriente', 'adeudo' => 'Adeudo', 'pendiente' => 'Pendiente', 'vencido' => 'Vencido', 'baja' => 'Baja'] as $key => $label): ?>
                <a class="<?= $d->statusFilter === $key ? 'finance-status-selected' : '' ?>" href="<?= htmlspecialchars($filterUrl($key), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?> <span><?= (int) $d->statusCounts->$key ?></span></a>
            <?php endforeach; ?>
        </nav>
        <form class="finance-filter" method="get" action="<?= htmlspecialchars(URL . 'finance', ENT_QUOTES, 'UTF-8') ?>">
            <label class="finance-search">Buscar alumno, matrícula, folio, referencia o concepto
                <input type="search" name="q" value="<?= htmlspecialchars($d->search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nombre, matrícula, folio o concepto">
            </label>
            <label>Cuatrimestre
                <select name="period">
                    <option value="todos" <?= $d->period === 'todos' ? 'selected' : '' ?>>Todos</option>
                    <?php foreach ($d->periodOptions as $period): ?>
                        <option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8') ?>" <?= $d->period === $period ? 'selected' : '' ?>>
                            <?= htmlspecialchars($formatPeriod($period), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Carrera
                <select name="career">
                    <option value="todos">Todas las carreras</option>
                    <?php foreach ($d->careers as $career): ?><option value="<?= htmlspecialchars($career, ENT_QUOTES, 'UTF-8') ?>" <?= $d->career === $career ? 'selected' : '' ?>><?= htmlspecialchars($career, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Mes de vencimiento
                <select name="month">
                    <option value="todos">Todos los meses</option>
                    <?php foreach ($d->months as $monthNumber => $monthName): ?><option value="<?= (int) $monthNumber ?>" <?= $d->month === (string) $monthNumber ? 'selected' : '' ?>><?= htmlspecialchars($monthName, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            </label>
            <input type="hidden" name="status" value="<?= htmlspecialchars($d->statusFilter, ENT_QUOTES, 'UTF-8') ?>">
            <div class="finance-filter-actions"><button class="button button-primary" type="submit">Buscar</button><a class="button button-secondary" href="<?= htmlspecialchars(URL . 'finance', ENT_QUOTES, 'UTF-8') ?>">Limpiar</a></div>
        </form>
        <div class="table-scroll">
            <table class="admin-table finance-accounts-table">
                <thead><tr><th>Matrícula</th><th>Alumno</th><th>Carrera</th><th>Cuatrimestre</th><th>Estado</th><th>Saldo pendiente</th><th>Pagos</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($d->accounts as $account): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($account->matricula, ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><strong><?= htmlspecialchars($account->nombre_completo, ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><?= htmlspecialchars($account->carrera, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($formatPeriod($account->period_key), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="status-badge <?= $statusClasses[$account->display_status] ?>"><?= htmlspecialchars($statusLabels[$account->display_status], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><strong class="<?= (float) $account->balance > 0 ? 'finance-balance-due' : 'finance-balance-paid' ?>"><?= $currency($account->balance) ?></strong></td>
                        <td><span class="finance-payment-count"><?= (int) $account->payment_count ?> reg.</span></td>
                        <td><div class="finance-row-actions"><a class="button button-small button-secondary" href="<?= htmlspecialchars(URL . 'finance?' . http_build_query($filterQuery + ['account_id' => (int) $account->id]), ENT_QUOTES, 'UTF-8') ?>">Ver</a><?php if ($d->canEditPayments): ?><a class="button button-small button-secondary" href="<?= htmlspecialchars(URL . 'finance?' . http_build_query($filterQuery + ['account_id' => (int) $account->id]) . '#finance-charge-form', ENT_QUOTES, 'UTF-8') ?>">Editar</a><?php endif; ?><?php if ($d->canRegisterPayments): ?><a class="button button-small button-primary" href="<?= htmlspecialchars(URL . 'finance?' . http_build_query($filterQuery + ['account_id' => (int) $account->id]) . '#finance-payment-form', ENT_QUOTES, 'UTF-8') ?>">＋ Pago</a><?php endif; ?></div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (count($d->accounts) === 0): ?>
                    <tr><td colspan="8" class="empty-state">No hay cuentas que coincidan con los filtros. Las cuentas se generan con cada inscripción cuatrimestral.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($d->selectedAccount): ?>
        <section class="panel">
            <div class="panel-heading finance-detail-heading">
                <div>
                    <span class="eyebrow">ESTADO DE CUENTA · <?= htmlspecialchars($formatPeriod($d->selectedAccount->period_key), ENT_QUOTES, 'UTF-8') ?></span>
                    <h2><?= htmlspecialchars($d->selectedAccount->nombre_completo, ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="muted"><?= htmlspecialchars($d->selectedAccount->matricula, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($d->selectedAccount->carrera, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <div class="finance-detail-actions">
                    <span class="status-badge <?= $statusClasses[$d->selectedAccount->display_status] ?>"><?= htmlspecialchars($statusLabels[$d->selectedAccount->display_status], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($d->canExport): ?><a class="button button-secondary" href="<?= htmlspecialchars(URL . 'finance/history-pdf?student_id=' . (int) $d->selectedAccount->student_id, ENT_QUOTES, 'UTF-8') ?>">Imprimir estado oficial (PDF)</a><?php endif; ?>
                </div>
            </div>

            <div class="finance-summary-grid">
                <article><span>Total cobrado</span><strong><?= $currency($d->selectedAccount->amount_due) ?></strong></article>
                <article><span>Total pagado</span><strong class="finance-balance-paid"><?= $currency($d->selectedAccount->total_paid) ?></strong></article>
                <article><span>Saldo pendiente</span><strong class="finance-balance-due"><?= $currency($d->selectedAccount->balance) ?></strong></article>
                <article><span>Movimientos registrados</span><strong><?= (int) $d->selectedAccount->payment_count ?></strong></article>
            </div>

            <?php if ($d->canEditPayments): ?>
                <form class="finance-account-form" method="post" action="<?= htmlspecialchars(URL . 'finance/save-account', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="account_id" value="<?= (int) $d->selectedAccount->id ?>">
                    <?php if (count($d->charges) > 0): ?>
                        <p class="finance-account-total"><strong>Total de conceptos del cuatrimestre:</strong> <?= $currency($d->selectedAccount->amount_due) ?></p>
                        <input type="hidden" name="amount_due" value="<?= htmlspecialchars((string) $d->selectedAccount->amount_due, ENT_QUOTES, 'UTF-8') ?>">
                    <?php else: ?>
                    <label>Cargos del cuatrimestre (MXN)
                        <input name="amount_due" type="number" min="0" max="9999999999.99" step="0.01" required value="<?= htmlspecialchars((string) $d->selectedAccount->amount_due, ENT_QUOTES, 'UTF-8') ?>">
                        <small>Configura aquí el importe individual del alumno para este periodo.</small>
                    </label>
                    <?php endif; ?>
                    <label>Estado de cuenta
                        <select name="status" required>
                            <?php foreach (['adeudo' => 'Adeudo', 'al_corriente' => 'Al corriente', 'pendiente' => 'Pendiente', 'convenio' => 'Convenio / prórroga', 'baja' => 'Baja financiera'] as $value => $label): ?>
                                <option value="<?= $value ?>" <?= $d->selectedAccount->status === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Nota / motivo del estado
                        <input name="status_note" maxlength="500" value="<?= htmlspecialchars($d->selectedAccount->status_note ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Obligatoria si se marca convenio">
                    </label>
                    <button class="button button-primary" type="submit">Actualizar estado de cuenta</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel" id="finance-charges">
            <div class="panel-heading finance-detail-heading">
                <div><span class="eyebrow">TRAYECTORIA FINANCIERA</span><h2>Cargos del cuatrimestre</h2><p class="muted">Inscripciones, colegiaturas u otros conceptos; el saldo refleja pagos y descuentos registrados.</p></div>
                <span class="count-badge"><?= count($d->charges) ?> conceptos</span>
            </div>
            <?php if ($d->canEditPayments): ?>
                <form class="finance-charge-form" id="finance-charge-form" method="post" action="<?= htmlspecialchars(URL . 'finance/save-charge', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="account_id" value="<?= (int) $d->selectedAccount->id ?>">
                    <?php if ($d->selectedCharge): ?><input type="hidden" name="charge_id" value="<?= (int) $d->selectedCharge->id ?>"><?php endif; ?>
                    <label>Concepto a cobrar
                        <input name="charge_concept" maxlength="120" required value="<?= htmlspecialchars($d->selectedCharge->concept ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Inscripción cuatrimestral, colegiatura de enero...">
                    </label>
                    <label>Monto base (MXN)
                        <input name="base_amount" type="number" min="0.01" max="9999999999.99" step="0.01" required value="<?= htmlspecialchars($d->selectedCharge->base_amount ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </label>
                    <label>Descuento / beca (MXN)
                        <input name="discount_amount" type="number" min="0" max="9999999999.99" step="0.01" required value="<?= htmlspecialchars($d->selectedCharge->discount_amount ?? '0.00', ENT_QUOTES, 'UTF-8') ?>">
                    </label>
                    <label>Fecha de vencimiento
                        <input name="due_on" type="date" value="<?= htmlspecialchars($d->selectedCharge->due_on ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </label>
                    <div class="finance-form-actions">
                        <?php if ($d->selectedCharge): ?><a class="button button-secondary" href="<?= htmlspecialchars(URL . 'finance?account_id=' . (int) $d->selectedAccount->id . '#finance-charges', ENT_QUOTES, 'UTF-8') ?>">Cancelar edición</a><?php endif; ?>
                        <button class="button button-primary" type="submit"><?= $d->selectedCharge ? 'Guardar cambios del concepto' : 'Agregar concepto' ?></button>
                    </div>
                </form>
            <?php endif; ?>
            <div class="table-scroll">
                <table class="admin-table finance-charges-table">
                    <thead><tr><th>Mes / concepto</th><th>Monto base</th><th>Descuento / beca</th><th>Monto neto</th><th>Vencimiento</th><th>Pagado</th><th>Saldo</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($d->charges as $charge): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($charge->concept, ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= $currency($charge->base_amount) ?></td>
                            <td><?= (float) $charge->discount_amount > 0 ? '−' . $currency($charge->discount_amount) : '—' ?></td>
                            <td><strong><?= $currency($charge->amount_due) ?></strong></td>
                            <td><?= $charge->due_on ? htmlspecialchars(date('d/m/Y', strtotime($charge->due_on)), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            <td class="finance-balance-paid"><?= $currency($charge->total_paid) ?></td>
                            <td><strong class="<?= (float) $charge->balance > 0 ? 'finance-balance-due' : 'finance-balance-paid' ?>"><?= $currency($charge->balance) ?></strong></td>
                            <td><?php if ($d->canEditPayments): ?><a class="button button-small button-secondary" href="<?= htmlspecialchars(URL . 'finance?account_id=' . (int) $d->selectedAccount->id . '&edit_charge=' . (int) $charge->id . '#finance-charge-form', ENT_QUOTES, 'UTF-8') ?>">Editar</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($d->charges) === 0): ?><tr><td colspan="8" class="empty-state">Aún no hay conceptos detallados. Agrega inscripción, colegiaturas y sus vencimientos para este cuatrimestre.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($d->canRegisterPayments || $d->selectedPayment): ?>
            <section class="panel">
                <div class="panel-heading">
                    <div><span class="eyebrow">REGISTRO</span><h2><?= $d->selectedPayment ? 'Corregir pago' : 'Registrar pago' ?></h2></div>
                </div>
                <?php if ($d->selectedPayment): ?>
                    <?php $paymentAction = 'finance/edit-payment'; ?>
                <?php else: ?>
                    <?php $paymentAction = 'finance/register-payment'; ?>
                <?php endif; ?>
                <form class="finance-payment-form" id="finance-payment-form" method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(URL . $paymentAction, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="account_id" value="<?= (int) $d->selectedAccount->id ?>">
                    <?php if ($d->selectedPayment): ?>
                        <input type="hidden" name="payment_id" value="<?= (int) $d->selectedPayment->id ?>">
                    <?php endif; ?>
                    <label>Folio de pago
                        <input name="folio" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._/-]{2,63}" required value="<?= htmlspecialchars($d->selectedPayment->folio ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej. FAC-2026-01452">
                    </label>
                    <label>Concepto
                        <?php if (count($d->charges) > 0): ?>
                            <select name="charge_id" id="finance-charge-select" required>
                                <?php foreach ($d->charges as $charge): ?>
                                    <option value="<?= (int) $charge->id ?>" data-concept="<?= htmlspecialchars($charge->concept, ENT_QUOTES, 'UTF-8') ?>" data-balance="<?= htmlspecialchars((string) $charge->balance, ENT_QUOTES, 'UTF-8') ?>" <?= (int) ($d->selectedPayment->charge_id ?? 0) === (int) $charge->id ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($charge->concept . ' · saldo ' . $currency($charge->balance), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="concept" id="finance-payment-concept" value="<?= htmlspecialchars($d->selectedPayment->concept ?? ($d->charges[0]->concept ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <small>El pago se aplicará al concepto seleccionado; el sistema valida su saldo.</small>
                        <?php else: ?>
                            <input name="concept" maxlength="120" required value="<?= htmlspecialchars($d->selectedPayment->concept ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Inscripción, mensualidad...">
                        <?php endif; ?>
                    </label>
                    <label>Importe (MXN)
                        <input name="amount" id="finance-payment-amount" type="number" min="0.01" max="9999999999.99" step="0.01" required value="<?= htmlspecialchars($d->selectedPayment->amount ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </label>
                    <label>Fecha de pago
                        <input name="paid_on" type="date" required value="<?= htmlspecialchars($d->selectedPayment->paid_on ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                    </label>
                    <label>Método
                        <select name="payment_method" required>
                            <?php foreach (['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta', 'deposito' => 'Depósito', 'otro' => 'Otro'] as $value => $label): ?>
                                <option value="<?= $value ?>" <?= ($d->selectedPayment->payment_method ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Número de movimiento / referencia
                        <input name="payment_reference" maxlength="120" required value="<?= htmlspecialchars($d->selectedPayment->payment_reference ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Referencia bancaria o recibo">
                    </label>
                    <label class="finance-notes-field">Notas
                        <input name="notes" maxlength="500" value="<?= htmlspecialchars($d->selectedPayment->notes ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Opcional">
                    </label>
                    <label class="finance-receipt-field">Comprobante PDF (opcional)
                        <input type="file" name="receipt_pdf" accept="application/pdf,.pdf">
                        <small><?= $d->selectedPayment && $d->selectedPayment->receipt_original_name ? 'Actual: ' . htmlspecialchars($d->selectedPayment->receipt_original_name, ENT_QUOTES, 'UTF-8') . ' · Selecciona otro PDF solo si deseas reemplazarlo.' : 'Adjunta un PDF de hasta 5 MB. Se almacenará de forma privada.' ?></small>
                    </label>
                    <div class="finance-form-actions">
                        <?php if ($d->selectedPayment): ?>
                            <a class="button button-secondary" href="<?= htmlspecialchars(URL . 'finance?account_id=' . (int) $d->selectedAccount->id, ENT_QUOTES, 'UTF-8') ?>">Cancelar edición</a>
                        <?php endif; ?>
                        <button class="button button-primary" type="submit"><?= $d->selectedPayment ? 'Guardar corrección' : 'Registrar pago' ?></button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">AUDITORÍA</span><h2>Movimientos de <?= htmlspecialchars($d->selectedAccount->period_key, ENT_QUOTES, 'UTF-8') ?></h2></div>
            </div>
            <div class="table-scroll">
                <table class="admin-table finance-payments-table">
                    <thead><tr><th>Fecha de pago / folio</th><th>Concepto</th><th>Número de movimiento / referencia</th><th>Método</th><th>Importe</th><th>Estado</th><th>Comprobante / acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($d->payments as $payment): ?>
                        <tr>
                            <td><?= htmlspecialchars($payment->paid_on, ENT_QUOTES, 'UTF-8') ?><small><?= htmlspecialchars($payment->folio, ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><?= htmlspecialchars($payment->charge_concept ?? $payment->concept, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($payment->payment_reference, ENT_QUOTES, 'UTF-8') ?><small><?= htmlspecialchars($payment->concept, ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><?= htmlspecialchars(ucfirst($payment->payment_method), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>$<?= number_format((float) $payment->amount, 2) ?></td>
                            <td><span class="status-badge <?= $payment->status === 'registrado' ? 'status-active' : 'status-inactive' ?>"><?= htmlspecialchars(ucfirst($payment->status), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if ($payment->void_reason): ?><small>Motivo: <?= htmlspecialchars($payment->void_reason, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                            </td>
                            <td class="finance-payment-actions">
                                <?php if ($payment->receipt_file_key): ?><a class="button button-small button-secondary" target="_blank" rel="noopener" href="<?= htmlspecialchars(URL . 'finance/receipt-file?id=' . (int) $payment->id, ENT_QUOTES, 'UTF-8') ?>">Ver PDF</a><?php else: ?><small>Sin comprobante</small><?php endif; ?>
                                <?php if ($payment->status === 'registrado' && $d->canEditPayments): ?>
                                    <a class="button button-small button-secondary" href="<?= htmlspecialchars(URL . 'finance?account_id=' . (int) $d->selectedAccount->id . '&edit_payment=' . (int) $payment->id, ENT_QUOTES, 'UTF-8') ?>">Editar</a>
                                <?php endif; ?>
                                <?php if ($payment->status === 'registrado' && $d->canVoidPayments): ?>
                                    <form method="post" action="<?= htmlspecialchars(URL . 'finance/void-payment', ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($d->csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="account_id" value="<?= (int) $d->selectedAccount->id ?>">
                                        <input type="hidden" name="payment_id" value="<?= (int) $payment->id ?>">
                                        <input name="void_reason" maxlength="500" required placeholder="Motivo para anular">
                                        <button class="button button-small button-secondary" type="submit">Anular</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($d->payments) === 0): ?>
                        <tr><td colspan="7" class="empty-state">Aún no hay pagos registrados para este cuatrimestre.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted finance-audit-note">Las correcciones y anulaciones se conservan en la auditoría; no se borran pagos del historial.</p>
        </section>
    <?php else: ?>
        <section class="panel finance-empty">
            <h2>Selecciona una cuenta</h2>
            <p class="muted">Las cuentas financieras se generan automáticamente cuando se registra una inscripción a un cuatrimestre.</p>
        </section>
    <?php endif; ?>
</main>
</div>
<?php if (!$d->selectedPayment && count($d->charges) > 0): ?>
<script>
const chargeSelect = document.getElementById('finance-charge-select');
const paymentConcept = document.getElementById('finance-payment-concept');
const paymentAmount = document.getElementById('finance-payment-amount');
chargeSelect?.addEventListener('change', () => {
    const option = chargeSelect.selectedOptions[0];
    paymentConcept.value = option.dataset.concept || '';
    paymentAmount.max = option.dataset.balance || '9999999999.99';
    if (Number(paymentAmount.value) > Number(paymentAmount.max)) paymentAmount.value = paymentAmount.max;
});
chargeSelect?.dispatchEvent(new Event('change'));
</script>
<?php endif; ?>
</body>
</html>
