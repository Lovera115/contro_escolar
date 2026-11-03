<?php

class financeController extends Controller implements ControllerInterface
{
    private const STATUSES = ['adeudo', 'al_corriente', 'pendiente', 'convenio', 'baja'];
    private const METHODS = ['efectivo', 'transferencia', 'tarjeta', 'deposito', 'otro'];
    private const MAX_RECEIPT_BYTES = 5242880;
    private const MONTHS = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $user = CeptriAccess::requirePermission('finance.view');
        $pdo = Db::connect(true);
        $search = trim((string) ($_GET['q'] ?? ''));
        $generation = trim((string) ($_GET['generation'] ?? 'todos'));
        $period = trim((string) ($_GET['period'] ?? 'todos'));
        $career = trim((string) ($_GET['career'] ?? 'todos'));
        $month = trim((string) ($_GET['month'] ?? 'todos'));
        $academicStatus = trim((string) ($_GET['academic_status'] ?? 'todos'));
        $statusFilter = trim((string) ($_GET['status'] ?? 'todos'));
        $generationOptions = array_map('strval', $pdo->query(
            'SELECT DISTINCT generation_year FROM ceptri_students ORDER BY generation_year DESC'
        )->fetchAll(PDO::FETCH_COLUMN));
        $generationStartYear = $generation === 'todos'
            ? null
            : CeptriAcademicCycle::startYearFromLabel($generation);
        if ($generation !== 'todos' &&
            ($generationStartYear === null || !in_array((string) $generationStartYear, $generationOptions, true))) {
            $generation = 'todos';
            $generationStartYear = null;
        }
        if ($period !== 'todos' && !$this->validPeriod($period)) {
            $period = 'todos';
        }
        if ($month !== 'todos' && !preg_match('/\A(?:[1-9]|1[0-2])\z/', $month)) {
            $month = 'todos';
        }
        if (!in_array($academicStatus, ['todos', 'activo', 'baja', 'egresado'], true)) {
            $academicStatus = 'todos';
        }
        if (!in_array($statusFilter, ['todos', 'al_corriente', 'adeudo', 'pendiente', 'vencido', 'baja'], true)) {
            $statusFilter = 'todos';
        }

        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(s.matricula LIKE :matricula OR s.nombre_completo LIKE :nombre OR EXISTS (
                SELECT 1 FROM ceptri_financial_payments fp
                WHERE fp.account_id = a.id AND (
                    fp.folio LIKE :folio OR fp.movement_number LIKE :movement_number
                    OR fp.payment_reference LIKE :reference OR fp.concept LIKE :payment_concept
                )
            ) OR EXISTS (
                SELECT 1 FROM ceptri_financial_charges search_charge
                WHERE search_charge.account_id = a.id AND search_charge.concept LIKE :charge_concept
            ))';
            $parameters['matricula'] = '%' . $search . '%';
            $parameters['nombre'] = '%' . $search . '%';
            $parameters['folio'] = '%' . $search . '%';
            $parameters['movement_number'] = '%' . $search . '%';
            $parameters['reference'] = '%' . $search . '%';
            $parameters['payment_concept'] = '%' . $search . '%';
            $parameters['charge_concept'] = '%' . $search . '%';
        }
        if ($generation !== 'todos') {
            $conditions[] = 's.generation_year = :generation_year';
            $parameters['generation_year'] = $generationStartYear;
        }
        if ($period !== 'todos') {
            $conditions[] = 'e.period_key = :period_key';
            $parameters['period_key'] = $period;
        }
        if ($career !== '' && $career !== 'todos') {
            $conditions[] = 's.carrera = :career';
            $parameters['career'] = $career;
        }
        if ($academicStatus !== 'todos') {
            $conditions[] = 's.estado = :academic_status';
            $parameters['academic_status'] = $academicStatus;
        }
        if ($month !== 'todos') {
            $conditions[] = '(EXISTS (
                SELECT 1 FROM ceptri_financial_charges month_charge
                WHERE month_charge.account_id = a.id
                    AND COALESCE(month_charge.charge_month, MONTH(month_charge.due_on)) = :due_month_charge
            ) OR EXISTS (
                SELECT 1 FROM ceptri_financial_payments month_payment
                WHERE month_payment.account_id = a.id
                    AND month_payment.status = \'registrado\'
                    AND month_payment.payment_month = :due_month_payment
            ))';
            $parameters['due_month_charge'] = (int) $month;
            $parameters['due_month_payment'] = (int) $month;
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $accountsQuery = $pdo->prepare(
            "SELECT a.id, e.id AS enrollment_id, e.period_key, s.id AS student_id,
                    s.matricula, s.nombre_completo, s.carrera, s.estado AS academic_status,
                    a.amount_due, a.status,
                    a.status_note, COALESCE(pay.total_paid, 0) AS total_paid,
                    COALESCE(pay.payment_count, 0) AS payment_count,
                    GREATEST(a.amount_due - COALESCE(pay.total_paid, 0), 0) AS balance,
                    EXISTS (
                        SELECT 1 FROM ceptri_financial_charges activity_charge
                        WHERE activity_charge.account_id = a.id
                    ) AS has_financial_charges,
                    EXISTS (
                        SELECT 1
                        FROM ceptri_financial_charges due_charge
                        LEFT JOIN (
                            SELECT charge_id, SUM(amount) AS paid
                            FROM ceptri_financial_payments
                            WHERE status = 'registrado' AND charge_id IS NOT NULL
                            GROUP BY charge_id
                        ) charge_pay ON charge_pay.charge_id = due_charge.id
                        WHERE due_charge.account_id = a.id
                            AND due_charge.due_on < CURRENT_DATE
                            AND due_charge.base_amount - due_charge.discount_amount > COALESCE(charge_pay.paid, 0)
                    ) AS has_overdue_charge
             FROM ceptri_financial_accounts a
             INNER JOIN ceptri_student_enrollments e ON e.id = a.enrollment_id
             INNER JOIN ceptri_students s ON s.id = e.student_id
             LEFT JOIN (
                 SELECT account_id, SUM(amount) AS total_paid, COUNT(*) AS payment_count
                 FROM ceptri_financial_payments
                 WHERE status = 'registrado'
                 GROUP BY account_id
             ) pay ON pay.account_id = a.id
             {$where}
             ORDER BY e.period_key DESC, s.nombre_completo"
        );
        $accountsQuery->execute($parameters);
        $allAccounts = $accountsQuery->fetchAll(PDO::FETCH_ASSOC);
        $statusCounts = ['todos' => count($allAccounts), 'al_corriente' => 0, 'adeudo' => 0, 'pendiente' => 0, 'vencido' => 0, 'baja' => 0];
        $totalBalance = 0.0;
        foreach ($allAccounts as &$account) {
            $account['display_status'] = $this->displayStatus($account);
            $statusCounts[$account['display_status']]++;
            $totalBalance += (float) $account['balance'];
        }
        unset($account);
        $accounts = $statusFilter === 'todos'
            ? $allAccounts
            : array_values(array_filter($allAccounts, static fn(array $account): bool => $account['display_status'] === $statusFilter));
        $selectedId = filter_var($_GET['account_id'] ?? null, FILTER_VALIDATE_INT);

        $selectedAccount = null;
        $charges = [];
        $selectedCharge = null;
        $payments = [];
        $selectedPayment = null;
        $studentHistory = [];
        if ($selectedId) {
            $selectedQuery = $pdo->prepare(
                "SELECT a.id, a.enrollment_id, a.amount_due, a.status, a.status_note,
                        e.period_key, s.id AS student_id, s.matricula, s.nombre_completo,
                        s.carrera, s.estado AS academic_status, COALESCE(pay.total_paid, 0) AS total_paid,
                        COALESCE(pay.payment_count, 0) AS payment_count,
                        GREATEST(a.amount_due - COALESCE(pay.total_paid, 0), 0) AS balance,
                        EXISTS (
                            SELECT 1 FROM ceptri_financial_charges activity_charge
                            WHERE activity_charge.account_id = a.id
                        ) AS has_financial_charges,
                        EXISTS (
                            SELECT 1
                            FROM ceptri_financial_charges due_charge
                            LEFT JOIN (
                                SELECT charge_id, SUM(amount) AS paid
                                FROM ceptri_financial_payments
                                WHERE status = 'registrado' AND charge_id IS NOT NULL
                                GROUP BY charge_id
                            ) charge_pay ON charge_pay.charge_id = due_charge.id
                            WHERE due_charge.account_id = a.id
                                AND due_charge.due_on < CURRENT_DATE
                                AND due_charge.base_amount - due_charge.discount_amount > COALESCE(charge_pay.paid, 0)
                        ) AS has_overdue_charge
                 FROM ceptri_financial_accounts a
                 INNER JOIN ceptri_student_enrollments e ON e.id = a.enrollment_id
                 INNER JOIN ceptri_students s ON s.id = e.student_id
                 LEFT JOIN (
                     SELECT account_id, SUM(amount) AS total_paid, COUNT(*) AS payment_count
                     FROM ceptri_financial_payments
                     WHERE status = 'registrado'
                     GROUP BY account_id
                 ) pay ON pay.account_id = a.id
                 WHERE a.id = :id"
            );
            $selectedQuery->execute(['id' => $selectedId]);
            $selectedAccount = $selectedQuery->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($selectedAccount) {
                $selectedAccount['display_status'] = $this->displayStatus($selectedAccount);
                $chargesQuery = $pdo->prepare(
                    "SELECT charge.id, charge.concept, charge.charge_month, charge.base_amount, charge.discount_amount,
                            charge.base_amount - charge.discount_amount AS amount_due, charge.due_on,
                            COALESCE(paid.total_paid, 0) AS total_paid,
                            GREATEST(charge.base_amount - charge.discount_amount - COALESCE(paid.total_paid, 0), 0) AS balance
                     FROM ceptri_financial_charges charge
                     LEFT JOIN (
                        SELECT charge_id, SUM(amount) AS total_paid
                        FROM ceptri_financial_payments
                        WHERE status = 'registrado' AND charge_id IS NOT NULL
                        GROUP BY charge_id
                     ) paid ON paid.charge_id = charge.id
                     WHERE charge.account_id = :account_id
                     ORDER BY charge.due_on IS NULL, charge.due_on, charge.id"
                );
                $chargesQuery->execute(['account_id' => $selectedId]);
                $charges = $chargesQuery->fetchAll(PDO::FETCH_ASSOC);
                $editChargeId = filter_var($_GET['edit_charge'] ?? null, FILTER_VALIDATE_INT);
                if ($editChargeId) {
                    $editCharge = $pdo->prepare(
                        'SELECT id, concept, charge_month, base_amount, discount_amount, due_on
                         FROM ceptri_financial_charges WHERE id = :id AND account_id = :account_id'
                    );
                    $editCharge->execute(['id' => $editChargeId, 'account_id' => $selectedId]);
                    $selectedCharge = $editCharge->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                $paymentsQuery = $pdo->prepare(
                    'SELECT p.id, p.charge_id, p.folio, p.concept, p.amount, p.paid_on, p.payment_month, p.payment_method,
                            p.movement_number, p.payment_reference, p.notes, p.status, p.void_reason,
                            p.receipt_file_key, p.receipt_original_name, p.receipt_file_size,
                            charge.concept AS charge_concept,
                            p.created_at, creator.nombre_completo AS created_by_name,
                            editor.nombre_completo AS updated_by_name
                     FROM ceptri_financial_payments p
                     LEFT JOIN ceptri_financial_charges charge ON charge.id = p.charge_id
                     LEFT JOIN bee_users creator ON creator.id = p.created_by
                     LEFT JOIN bee_users editor ON editor.id = p.updated_by
                     WHERE p.account_id = :account_id
                     ORDER BY p.paid_on DESC, p.id DESC'
                );
                $paymentsQuery->execute(['account_id' => $selectedId]);
                $payments = $paymentsQuery->fetchAll(PDO::FETCH_ASSOC);
                $studentHistoryQuery = $pdo->prepare(
                    "SELECT enrollment.period_key, account.id AS account_id, charge.id AS charge_id,
                            COALESCE(payment.payment_month, charge.charge_month, MONTH(charge.due_on)) AS finance_month,
                            COALESCE(charge.concept, payment.concept) AS concept,
                            CASE WHEN charge.id IS NULL THEN payment.amount ELSE charge.base_amount END AS base_amount,
                            COALESCE(charge.discount_amount, 0) AS discount_amount,
                            CASE WHEN charge.id IS NULL THEN payment.amount
                                 ELSE charge.base_amount - charge.discount_amount END AS charge_amount,
                            charge.due_on, payment.id AS payment_id, payment.folio, payment.amount AS payment_amount,
                            payment.paid_on, payment.payment_month, payment.movement_number, payment.payment_reference,
                            payment.payment_method, payment.status AS payment_status,
                            payment.receipt_file_key, payment.void_reason
                     FROM ceptri_student_enrollments enrollment
                     LEFT JOIN ceptri_financial_accounts account ON account.enrollment_id = enrollment.id
                     LEFT JOIN ceptri_financial_charges charge ON charge.account_id = account.id
                     LEFT JOIN ceptri_financial_payments payment
                        ON payment.account_id = account.id AND (
                            (charge.id IS NOT NULL AND payment.charge_id = charge.id) OR
                            (charge.id IS NULL AND payment.charge_id IS NULL)
                        )
                     WHERE enrollment.student_id = :student_id
                     ORDER BY enrollment.period_key DESC, charge.due_on, charge.id, payment.paid_on DESC, payment.id DESC"
                );
                $studentHistoryQuery->execute(['student_id' => (int) $selectedAccount['student_id']]);
                $studentHistory = $studentHistoryQuery->fetchAll(PDO::FETCH_ASSOC);

                $editPaymentId = filter_var($_GET['edit_payment'] ?? null, FILTER_VALIDATE_INT);
                if ($editPaymentId) {
                    $editQuery = $pdo->prepare(
                        "                        SELECT id, charge_id, folio, concept, amount, paid_on, payment_month, payment_method,
                                movement_number, payment_reference, notes, receipt_file_key, receipt_original_name
                         FROM ceptri_financial_payments
                         WHERE id = :id AND account_id = :account_id AND status = 'registrado'"
                    );
                    $editQuery->execute(['id' => $editPaymentId, 'account_id' => $selectedId]);
                    $selectedPayment = $editQuery->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            }
        }

        $periodOptions = $pdo->query(
            'SELECT DISTINCT period_key FROM ceptri_student_enrollments ORDER BY period_key DESC'
        )->fetchAll(PDO::FETCH_COLUMN);
        $careers = $pdo->query(
            'SELECT DISTINCT carrera FROM ceptri_students WHERE carrera <> "" ORDER BY carrera'
        )->fetchAll(PDO::FETCH_COLUMN);

        $this->setTitle('Finanzas · CEPTRI');
        $this->setView('index');
        $this->setData([
            'user' => $user,
            'moduleAccess' => CeptriAccess::moduleAccess($user),
            'csrfToken' => CSRF_TOKEN,
            'accounts' => $accounts,
            'statusCounts' => $statusCounts,
            'totalBalance' => $totalBalance,
            'selectedAccount' => $selectedAccount,
            'charges' => $charges,
            'selectedCharge' => $selectedCharge,
            'payments' => $payments,
            'studentHistory' => $studentHistory,
            'selectedPayment' => $selectedPayment,
            'paymentModalOpen' => filter_var($_GET['payment'] ?? false, FILTER_VALIDATE_BOOLEAN) ||
                $selectedPayment !== null,
            'periodOptions' => $periodOptions,
            'generationOptions' => $generationOptions,
            'generation' => $generation,
            'period' => $period,
            'career' => $career,
            'month' => $month,
            'academicStatus' => $academicStatus,
            'statusFilter' => $statusFilter,
            'careers' => $careers,
            'months' => self::MONTHS,
            'paymentMonths' => self::MONTHS,
            'search' => $search,
            'canRegisterPayments' => CeptriAccess::can($user, 'finance.payments.register'),
            'canEditPayments' => CeptriAccess::can($user, 'finance.payments.edit'),
            'canVoidPayments' => CeptriAccess::can($user, 'finance.payments.void'),
            'canExport' => CeptriAccess::can($user, 'finance.reports.export'),
            'canManageStudents' => CeptriAccess::can($user, 'students.manage'),
            'flash' => $this->consumeFlash(),
        ]);
        $this->render();
    }

    public function save_account()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.edit');
        $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
        $amountDue = $this->moneyToCents((string) ($_POST['amount_due'] ?? ''));
        $status = (string) ($_POST['status'] ?? '');
        $statusNote = trim((string) ($_POST['status_note'] ?? ''));
        if (!$accountId || $amountDue === null || !in_array($status, self::STATUSES, true) ||
            mb_strlen($statusNote) > 500 ||
            ($status === 'convenio' && $statusNote === '')) {
            $this->fail('Revisa el saldo, el estado y la nota del estado de cuenta.', $accountId ?: null);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $account = $this->lockAccount($pdo, $accountId);
            if (!$account) {
                throw new DomainException('No se encontró la cuenta del cuatrimestre seleccionado.');
            }
            $chargeCount = $pdo->prepare('SELECT COUNT(*) FROM ceptri_financial_charges WHERE account_id = :account_id');
            $chargeCount->execute(['account_id' => $accountId]);
            if ((int) $chargeCount->fetchColumn() > 0 &&
                $amountDue !== ($this->moneyToCents((string) $account['amount_due']) ?? 0)) {
                throw new DomainException('Esta cuenta ya tiene conceptos detallados; modifica los conceptos para cambiar el total.');
            }
            if ($amountDue < $this->totalPaidCents($pdo, $accountId)) {
                throw new DomainException('Los cargos no pueden quedar por debajo de los pagos vigentes ya registrados.');
            }
            $oldData = [
                'amount_due' => $account['amount_due'],
                'status' => $account['status'],
                'status_note' => $account['status_note'],
            ];
            $update = $pdo->prepare(
                'UPDATE ceptri_financial_accounts
                 SET amount_due = :amount_due, status = :status, status_note = :status_note, updated_by = :updated_by
                 WHERE id = :id'
            );
            $update->execute([
                'amount_due' => $this->centsToMoney($amountDue),
                'status' => $status,
                'status_note' => $statusNote !== '' ? $statusNote : null,
                'updated_by' => (int) $user['id'],
                'id' => $accountId,
            ]);
            $this->recordEvent($pdo, $accountId, null, 'account_updated', $oldData, [
                'amount_due' => $this->centsToMoney($amountDue),
                'status' => $status,
                'status_note' => $statusNote !== '' ? $statusNote : null,
            ], (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $accountId);
            }
            throw $exception;
        }

        $this->setFlash('success', 'El estado de cuenta del cuatrimestre se actualizó.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function save_charge()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.edit');
        $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
        $chargeId = filter_input(INPUT_POST, 'charge_id', FILTER_VALIDATE_INT) ?: null;
        $concept = trim((string) ($_POST['charge_concept'] ?? ''));
        $baseCents = $this->moneyToCents(trim((string) ($_POST['base_amount'] ?? '')));
        $discountCents = $this->moneyToCents(trim((string) ($_POST['discount_amount'] ?? '0')));
        $dueOn = trim((string) ($_POST['due_on'] ?? ''));
        $chargeMonth = filter_var($_POST['charge_month'] ?? null, FILTER_VALIDATE_INT);
        if (!$accountId || $concept === '' || mb_strlen($concept) > 120 ||
            !is_int($baseCents) || !is_int($discountCents) || $baseCents <= 0 ||
            $discountCents > $baseCents || !is_int($chargeMonth) || !isset(self::MONTHS[$chargeMonth]) ||
            ($dueOn !== '' && !$this->validDate($dueOn))) {
            $this->fail('Revisa concepto, mes, monto base, descuento y fecha de vencimiento.', $accountId ?: null);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $account = $this->lockAccount($pdo, $accountId);
            if (!$account) {
                throw new DomainException('No se encontró la cuenta del cuatrimestre seleccionado.');
            }
            $oldCharge = null;
            if ($chargeId !== null) {
                $lockCharge = $pdo->prepare(
                    'SELECT id, concept, charge_month, base_amount, discount_amount, due_on
                     FROM ceptri_financial_charges WHERE id = :id AND account_id = :account_id FOR UPDATE'
                );
                $lockCharge->execute(['id' => $chargeId, 'account_id' => $accountId]);
                $oldCharge = $lockCharge->fetch(PDO::FETCH_ASSOC);
                if (!$oldCharge) {
                    throw new DomainException('No se encontró el concepto de cobro seleccionado.');
                }
                $paidQuery = $pdo->prepare(
                    "SELECT COALESCE(SUM(amount), 0) FROM ceptri_financial_payments
                     WHERE charge_id = :charge_id AND status = 'registrado'"
                );
                $paidQuery->execute(['charge_id' => $chargeId]);
                $paidCents = $this->moneyToCents((string) $paidQuery->fetchColumn()) ?? 0;
                if ($baseCents - $discountCents < $paidCents) {
                    throw new DomainException('El monto neto del concepto no puede quedar por debajo de los pagos aplicados.');
                }
            }

            $values = [
                'concept' => $concept,
                'charge_month' => $chargeMonth,
                'base_amount' => $this->centsToMoney($baseCents),
                'discount_amount' => $this->centsToMoney($discountCents),
                'due_on' => $dueOn !== '' ? $dueOn : null,
                'updated_by' => (int) $user['id'],
            ];
            if ($chargeId !== null) {
                $save = $pdo->prepare(
                    'UPDATE ceptri_financial_charges
                     SET concept = :concept, charge_month = :charge_month,
                         base_amount = :base_amount, discount_amount = :discount_amount,
                         due_on = :due_on, updated_by = :updated_by
                     WHERE id = :id AND account_id = :account_id'
                );
                $save->execute($values + ['id' => $chargeId, 'account_id' => $accountId]);
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO ceptri_financial_charges
                        (account_id, concept, charge_month, base_amount, discount_amount, due_on, created_by, updated_by)
                     VALUES (:account_id, :concept, :charge_month, :base_amount, :discount_amount, :due_on, :created_by, :updated_by)'
                );
                $save->execute($values + ['account_id' => $accountId, 'created_by' => (int) $user['id']]);
                $chargeId = (int) $pdo->lastInsertId();
            }

            $newTotal = $this->syncAccountAmountDue($pdo, $accountId);
            if ($newTotal < $this->totalPaidCents($pdo, $accountId)) {
                throw new DomainException('El total de los conceptos no puede quedar por debajo de los pagos registrados.');
            }
            $this->recordEvent(
                $pdo,
                $accountId,
                null,
                'account_updated',
                ['charge' => $oldCharge],
                ['charge' => $values, 'amount_due' => $this->centsToMoney($newTotal)],
                (int) $user['id']
            );
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $accountId);
            }
            throw $exception;
        }

        $this->setFlash('success', 'El concepto del cuatrimestre quedó guardado con su mes, descuento y vencimiento.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function register_payment()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.register');
        $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
        $data = $this->paymentDataFromPost();
        if (!$accountId || !$this->validPaymentData($data)) {
            $this->fail('Completa correctamente folio, concepto, importe, fecha, método y referencia.', $accountId ?: null);
        }
        $receipt = $this->storeReceiptUpload();

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $account = $this->lockAccount($pdo, $accountId);
            if (!$account) {
                throw new DomainException('No se encontró la cuenta del cuatrimestre seleccionado.');
            }
            $this->assertPaymentFitsBalance($pdo, $accountId, (int) $data['amount_cents'], null, $account['amount_due']);
            $this->assertPaymentFitsCharge($pdo, $accountId, $data['charge_id'], (int) $data['amount_cents'], null);
            $insert = $pdo->prepare(
                "INSERT INTO ceptri_financial_payments
                    (account_id, charge_id, folio, concept, amount, paid_on, payment_month, payment_method, movement_number, payment_reference, notes,
                     receipt_file_key, receipt_original_name, receipt_file_size, created_by, updated_by)
                 VALUES
                    (:account_id, :charge_id, :folio, :concept, :amount, :paid_on, :payment_month, :payment_method, :movement_number, :payment_reference,
                     :notes, :receipt_file_key, :receipt_original_name, :receipt_file_size, :created_by, :updated_by)"
            );
            $insert->execute($this->paymentParameters($data) + [
                'account_id' => $accountId,
                'receipt_file_key' => $receipt['file_key'] ?? null,
                'receipt_original_name' => $receipt['original_name'] ?? null,
                'receipt_file_size' => $receipt['file_size'] ?? null,
                'created_by' => (int) $user['id'],
                'updated_by' => (int) $user['id'],
            ]);
            $paymentId = (int) $pdo->lastInsertId();
            $this->recordEvent($pdo, $accountId, $paymentId, 'payment_registered', null, $this->eventPaymentData($data), (int) $user['id']);
            $this->syncAccountStatus($pdo, $accountId, (string) $account['status'], (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->removeReceiptFile($receipt['file_key'] ?? null);
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $accountId);
            }
            if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                $this->fail('Ese folio de pago ya está registrado. Verifica el folio antes de continuar.', $accountId);
            }
            throw $exception;
        }

        if ($this->wantsJson()) {
            $this->paymentJsonResponse($paymentId, $accountId, $data, $receipt);
        }
        $this->setFlash('success', 'El pago quedó registrado con su folio y referencia.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function edit_payment()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.edit');
        $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
        $data = $this->paymentDataFromPost();
        if (!$accountId || !$paymentId || !$this->validPaymentData($data)) {
            $this->fail('Revisa los datos del pago que intentas corregir.', $accountId ?: null);
        }

        $pdo = Db::connect(true);
        $receipt = null;
        $pdo->beginTransaction();
        try {
            $account = $this->lockAccount($pdo, $accountId);
            $lockPayment = $pdo->prepare(
                "SELECT id, charge_id, folio, concept, amount, paid_on, payment_month, payment_method, movement_number,
                        payment_reference, notes,
                        receipt_file_key
                 FROM ceptri_financial_payments
                 WHERE id = :id AND account_id = :account_id AND status = 'registrado'
                 FOR UPDATE"
            );
            $lockPayment->execute(['id' => $paymentId, 'account_id' => $accountId]);
            $oldPayment = $lockPayment->fetch(PDO::FETCH_ASSOC);
            if (!$account || !$oldPayment) {
                throw new DomainException('No se encontró un pago vigente de la cuenta seleccionada.');
            }
            $this->assertPaymentFitsCharge(
                $pdo,
                $accountId,
                $data['charge_id'],
                (int) $data['amount_cents'],
                $paymentId
            );
            $this->assertPaymentFitsBalance(
                $pdo,
                $accountId,
                (int) $data['amount_cents'],
                $paymentId,
                $account['amount_due']
            );
            $receipt = $this->storeReceiptUpload();
            $receiptUpdate = $receipt === null ? '' :
                ', receipt_file_key = :receipt_file_key, receipt_original_name = :receipt_original_name, receipt_file_size = :receipt_file_size';
            $update = $pdo->prepare(
                'UPDATE ceptri_financial_payments
                 SET charge_id = :charge_id, folio = :folio, concept = :concept, amount = :amount, paid_on = :paid_on,
                     payment_month = :payment_month, payment_method = :payment_method, movement_number = :movement_number,
                     payment_reference = :payment_reference,
                     notes = :notes' . $receiptUpdate . ', updated_by = :updated_by
                 WHERE id = :id AND account_id = :account_id'
            );
            $receiptParameters = $receipt === null ? [] : [
                'receipt_file_key' => $receipt['file_key'],
                'receipt_original_name' => $receipt['original_name'],
                'receipt_file_size' => $receipt['file_size'],
            ];
            $update->execute($this->paymentParameters($data) + [
                'charge_id' => $data['charge_id'],
            ] + $receiptParameters + [
                'updated_by' => (int) $user['id'],
                'id' => $paymentId,
                'account_id' => $accountId,
            ]);
            $this->recordEvent(
                $pdo,
                $accountId,
                $paymentId,
                'payment_edited',
                $oldPayment,
                $this->eventPaymentData($data),
                (int) $user['id']
            );
            $this->syncAccountStatus($pdo, $accountId, (string) $account['status'], (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->removeReceiptFile($receipt['file_key'] ?? null);
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $accountId);
            }
            if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                $this->fail('Ese folio de pago ya está asignado a otro registro.', $accountId);
            }
            throw $exception;
        }

        if ($this->wantsJson()) {
            $this->paymentJsonResponse($paymentId, $accountId, $data, $receipt);
        }
        if ($receipt !== null && !empty($oldPayment['receipt_file_key'])) {
            $this->removeReceiptFile((string) $oldPayment['receipt_file_key']);
        }
        $this->setFlash('success', 'La corrección del pago quedó guardada en la auditoría.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function receipt_file()
    {
        CeptriAccess::requirePermission('finance.view');
        $paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$paymentId) {
            http_response_code(400);
            exit('Selecciona un comprobante válido.');
        }
        $query = Db::connect(true)->prepare(
            'SELECT receipt_file_key FROM ceptri_financial_payments WHERE id = :id'
        );
        $query->execute(['id' => $paymentId]);
        $fileKey = $query->fetchColumn();
        if (!is_string($fileKey) || !preg_match('/\A[a-f0-9]{64}\.pdf\z/', $fileKey)) {
            http_response_code(404);
            exit('El comprobante PDF no está disponible.');
        }
        $directory = $this->receiptDirectory();
        $realDirectory = realpath($directory);
        $realPath = realpath($directory . DIRECTORY_SEPARATOR . $fileKey);
        if ($realDirectory === false || $realPath === false ||
            !str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR) || !is_file($realPath)) {
            http_response_code(404);
            exit('El archivo del comprobante no está disponible.');
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($realPath));
        header('Content-Disposition: inline; filename="comprobante-' . $paymentId . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($realPath);
    }

    public function void_payment()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.void');
        $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
        $reason = trim((string) ($_POST['void_reason'] ?? ''));
        if (!$accountId || !$paymentId || $reason === '' || mb_strlen($reason) > 500) {
            $this->fail('Escribe un motivo de anulación de hasta 500 caracteres.', $accountId ?: null);
        }

        $pdo = Db::connect(true);
        $pdo->beginTransaction();
        try {
            $account = $this->lockAccount($pdo, $accountId);
            $lockPayment = $pdo->prepare(
                "SELECT id, folio, concept, amount, paid_on, payment_month, payment_method, payment_reference, notes
                 FROM ceptri_financial_payments
                 WHERE id = :id AND account_id = :account_id AND status = 'registrado'
                 FOR UPDATE"
            );
            $lockPayment->execute(['id' => $paymentId, 'account_id' => $accountId]);
            $oldPayment = $lockPayment->fetch(PDO::FETCH_ASSOC);
            if (!$account || !$oldPayment) {
                throw new DomainException('El pago ya fue anulado o no pertenece a la cuenta seleccionada.');
            }
            $void = $pdo->prepare(
                "UPDATE ceptri_financial_payments
                 SET status = 'anulado', void_reason = :reason, voided_by = :voided_by,
                     voided_at = CURRENT_TIMESTAMP, updated_by = :updated_by
                 WHERE id = :id AND account_id = :account_id"
            );
            $void->execute([
                'reason' => $reason,
                'voided_by' => (int) $user['id'],
                'updated_by' => (int) $user['id'],
                'id' => $paymentId,
                'account_id' => $accountId,
            ]);
            $this->recordEvent(
                $pdo,
                $accountId,
                $paymentId,
                'payment_voided',
                $oldPayment,
                ['void_reason' => $reason, 'status' => 'anulado'],
                (int) $user['id']
            );
            $this->syncAccountStatus($pdo, $accountId, (string) $account['status'], (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof DomainException) {
                $this->fail($exception->getMessage(), $accountId);
            }
            throw $exception;
        }

        $this->setFlash('success', 'El pago se anuló sin eliminar el registro y quedó auditado.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function history_pdf()
    {
        $user = CeptriAccess::requirePermission('finance.reports.export');
        $studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
        if (!$studentId) {
            http_response_code(400);
            exit('Selecciona un alumno válido para descargar su historial.');
        }

        $pdo = Db::connect(true);
        $studentQuery = $pdo->prepare(
            'SELECT id, matricula, nombre_completo, carrera FROM ceptri_students WHERE id = :id'
        );
        $studentQuery->execute(['id' => $studentId]);
        $student = $studentQuery->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            http_response_code(404);
            exit('No se encontró el alumno solicitado.');
        }
        $historyQuery = $pdo->prepare(
            "SELECT e.period_key, a.id AS account_id, charge.concept AS charge_concept,
                    COALESCE(p.payment_month, charge.charge_month, MONTH(charge.due_on)) AS finance_month,
                    charge.base_amount, charge.discount_amount, charge.base_amount - charge.discount_amount AS charge_amount,
                    charge.due_on, p.folio, p.concept, p.amount, p.paid_on, p.payment_month, p.payment_method,
                    p.movement_number, p.payment_reference, p.receipt_file_key,
                    p.status AS payment_status, p.void_reason
             FROM ceptri_student_enrollments e
             LEFT JOIN ceptri_financial_accounts a ON a.enrollment_id = e.id
             LEFT JOIN ceptri_financial_charges charge ON charge.account_id = a.id
             LEFT JOIN ceptri_financial_payments p ON p.account_id = a.id AND p.charge_id = charge.id
             WHERE e.student_id = :student_id
                AND (charge.id IS NOT NULL OR NOT EXISTS (
                    SELECT 1 FROM ceptri_financial_payments legacy_payment
                    WHERE legacy_payment.account_id = a.id AND legacy_payment.charge_id IS NULL
                ))
             ORDER BY e.period_key DESC, charge.due_on, p.paid_on DESC, p.id DESC"
        );
        $historyQuery->execute(['student_id' => $studentId]);
        $history = $historyQuery->fetchAll(PDO::FETCH_ASSOC);
        $legacyHistoryQuery = $pdo->prepare(
            "SELECT e.period_key, a.id AS account_id, p.concept AS charge_concept,
                    p.payment_month AS finance_month,
                    p.amount AS base_amount, 0 AS discount_amount, p.amount AS charge_amount,
                    NULL AS due_on, p.folio, p.concept, p.amount, p.paid_on, p.payment_month, p.payment_method,
                    p.movement_number, p.payment_reference, p.receipt_file_key,
                    p.status AS payment_status, p.void_reason
             FROM ceptri_student_enrollments e
             INNER JOIN ceptri_financial_accounts a ON a.enrollment_id = e.id
             INNER JOIN ceptri_financial_payments p ON p.account_id = a.id AND p.charge_id IS NULL
             WHERE e.student_id = :student_id
             ORDER BY e.period_key DESC, p.paid_on DESC, p.id DESC"
        );
        $legacyHistoryQuery->execute(['student_id' => $studentId]);
        $history = array_merge($history, $legacyHistoryQuery->fetchAll(PDO::FETCH_ASSOC));
        $totalPaidQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(p.amount), 0)
             FROM ceptri_financial_payments p
             INNER JOIN ceptri_financial_accounts a ON a.id = p.account_id
             INNER JOIN ceptri_student_enrollments e ON e.id = a.enrollment_id
             WHERE e.student_id = :student_id AND p.status = 'registrado'"
        );
        $totalPaidQuery->execute(['student_id' => $studentId]);
        $totalPaid = (float) $totalPaidQuery->fetchColumn();

        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException('Dompdf no está disponible; ejecuta composer install en backend/app.');
        }
        $html = $this->historyHtml($student, $history, $totalPaid);
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', 'landscape');
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="historial-pagos-' . (int) $studentId . '.pdf"');
        echo $pdf->output();
    }

    private function paymentDataFromPost(): array
    {
        $amountText = trim((string) ($_POST['amount'] ?? ''));
        $amountCents = $this->moneyToCents($amountText);
        $chargeIdText = trim((string) ($_POST['charge_id'] ?? ''));
        $chargeId = $chargeIdText === '' ? null : filter_var($chargeIdText, FILTER_VALIDATE_INT);
        return [
            'charge_id' => $chargeId === false ? null : $chargeId,
            'charge_id_valid' => $chargeId !== false,
            'folio' => mb_strtoupper(trim((string) ($_POST['folio'] ?? ''))),
            'concept' => trim((string) ($_POST['concept'] ?? '')),
            'movement_number' => trim((string) ($_POST['movement_number'] ?? '')),
            'amount_cents' => $amountCents,
            'paid_on' => trim((string) ($_POST['paid_on'] ?? '')),
            'payment_month' => filter_var($_POST['payment_month'] ?? null, FILTER_VALIDATE_INT),
            'payment_method' => (string) ($_POST['payment_method'] ?? ''),
            'payment_reference' => trim((string) ($_POST['payment_reference'] ?? '')),
            'notes' => trim((string) ($_POST['notes'] ?? '')),
        ];
    }

    private function validPaymentData(array $data): bool
    {
        return $data['charge_id_valid'] &&
            preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{2,63}\z/', $data['folio']) === 1 &&
            $data['concept'] !== '' && mb_strlen($data['concept']) <= 120 &&
            $data['movement_number'] !== '' && mb_strlen($data['movement_number']) <= 120 &&
            is_int($data['amount_cents']) && $data['amount_cents'] > 0 &&
            $this->validDate($data['paid_on']) &&
            is_int($data['payment_month']) && isset(self::MONTHS[$data['payment_month']]) &&
            in_array($data['payment_method'], self::METHODS, true) &&
            $data['payment_reference'] !== '' && mb_strlen($data['payment_reference']) <= 120 &&
            mb_strlen($data['notes']) <= 500;
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) &&
            $parsed->format('Y-m-d') === $date;
    }

    private function validPeriod(string $period): bool
    {
        return preg_match('/\A20[0-9]{2}-[1-3]\z/', $period) === 1;
    }

    private function displayStatus(array $account): string
    {
        if ($account['status'] === 'baja') {
            return 'baja';
        }
        $hasFinancialActivity = (float) $account['amount_due'] > 0 ||
            (int) ($account['payment_count'] ?? 0) > 0 ||
            (int) ($account['has_financial_charges'] ?? 0) === 1;
        if ((float) $account['balance'] <= 0 &&
            ($hasFinancialActivity || $account['status'] === 'al_corriente')) {
            return 'al_corriente';
        }
        if ((int) ($account['has_overdue_charge'] ?? 0) === 1) {
            return 'vencido';
        }
        return in_array($account['status'], ['pendiente', 'convenio'], true) ? 'pendiente' : 'adeudo';
    }

    private function moneyToCents(string $amount): ?int
    {
        if (preg_match('/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/', $amount) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function centsToMoney(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function paymentParameters(array $data): array
    {
        return [
            'charge_id' => $data['charge_id'],
            'folio' => $data['folio'],
            'concept' => $data['concept'],
            'movement_number' => $data['movement_number'],
            'amount' => $this->centsToMoney((int) $data['amount_cents']),
            'paid_on' => $data['paid_on'],
            'payment_month' => $data['payment_month'],
            'payment_method' => $data['payment_method'],
            'payment_reference' => $data['payment_reference'],
            'notes' => $data['notes'] !== '' ? $data['notes'] : null,
        ];
    }

    private function eventPaymentData(array $data): array
    {
        $data['amount'] = $this->centsToMoney((int) $data['amount_cents']);
        unset($data['amount_cents']);
        return $data;
    }

    private function wantsJson(): bool
    {
        return str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
    }

    private function paymentJsonResponse(int $paymentId, int $accountId, array $data, ?array $receipt): never
    {
        $existingReceipt = null;
        if ($receipt === null) {
            $query = Db::connect(true)->prepare(
                'SELECT receipt_file_key FROM ceptri_financial_payments WHERE id = :id'
            );
            $query->execute(['id' => $paymentId]);
            $existingReceipt = $query->fetchColumn();
        }
        $receiptKey = $receipt['file_key'] ?? (is_string($existingReceipt) ? $existingReceipt : null);
        $response = [
            'success' => true,
            'payment_id' => $paymentId,
            'account_id' => $accountId,
            'folio' => $data['folio'],
            'movement_number' => $data['movement_number'],
            'payment_reference' => $data['payment_reference'],
            'receipt_url' => $receiptKey !== null
                ? URL . 'finance/receipt-file?id=' . $paymentId
                : null,
            'history_pdf_url' => URL . 'finance/history-pdf?student_id=' .
                (int) $this->studentIdForAccount($accountId),
        ];
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function studentIdForAccount(int $accountId): int
    {
        $query = Db::connect(true)->prepare(
            'SELECT enrollment.student_id
             FROM ceptri_financial_accounts account
             INNER JOIN ceptri_student_enrollments enrollment ON enrollment.id = account.enrollment_id
             WHERE account.id = :account_id'
        );
        $query->execute(['account_id' => $accountId]);
        return (int) $query->fetchColumn();
    }

    private function lockAccount(PDO $pdo, int $accountId): array|false
    {
        $query = $pdo->prepare(
            'SELECT id, amount_due, status, status_note FROM ceptri_financial_accounts WHERE id = :id FOR UPDATE'
        );
        $query->execute(['id' => $accountId]);
        return $query->fetch(PDO::FETCH_ASSOC);
    }

    private function assertPaymentFitsBalance(
        PDO $pdo,
        int $accountId,
        int $newAmountCents,
        ?int $excludedPaymentId,
        string $amountDue
    ): void {
        $paidCents = $this->totalPaidCents($pdo, $accountId, $excludedPaymentId);
        $dueCents = $this->moneyToCents($amountDue) ?? 0;
        if ($newAmountCents > $dueCents - $paidCents) {
            throw new DomainException('El importe del pago supera el saldo pendiente del cuatrimestre.');
        }
    }

    private function assertPaymentFitsCharge(
        PDO $pdo,
        int $accountId,
        ?int $chargeId,
        int $newAmountCents,
        ?int $excludedPaymentId
    ): void {
        $chargeCount = $pdo->prepare('SELECT COUNT(*) FROM ceptri_financial_charges WHERE account_id = :account_id');
        $chargeCount->execute(['account_id' => $accountId]);
        if ($chargeId === null) {
            if ((int) $chargeCount->fetchColumn() > 0) {
                throw new DomainException('Selecciona el concepto del cuatrimestre al que corresponde el pago.');
            }
            return;
        }
        $chargeQuery = $pdo->prepare(
            'SELECT base_amount - discount_amount
             FROM ceptri_financial_charges WHERE id = :charge_id AND account_id = :account_id'
        );
        $chargeQuery->execute(['charge_id' => $chargeId, 'account_id' => $accountId]);
        $chargeAmount = $chargeQuery->fetchColumn();
        if ($chargeAmount === false) {
            throw new DomainException('El concepto seleccionado no pertenece a la cuenta del cuatrimestre.');
        }

        $sql = "SELECT COALESCE(SUM(amount), 0) FROM ceptri_financial_payments
                WHERE charge_id = :charge_id AND status = 'registrado'";
        $parameters = ['charge_id' => $chargeId];
        if ($excludedPaymentId !== null) {
            $sql .= ' AND id <> :excluded_payment_id';
            $parameters['excluded_payment_id'] = $excludedPaymentId;
        }
        $paidQuery = $pdo->prepare($sql);
        $paidQuery->execute($parameters);
        $paidCents = $this->moneyToCents((string) $paidQuery->fetchColumn()) ?? 0;
        $dueCents = $this->moneyToCents((string) $chargeAmount) ?? 0;
        if ($newAmountCents > $dueCents - $paidCents) {
            throw new DomainException('El pago supera el saldo pendiente del concepto seleccionado.');
        }
    }

    private function syncAccountAmountDue(PDO $pdo, int $accountId): int
    {
        $sum = $pdo->prepare(
            'SELECT COALESCE(SUM(base_amount - discount_amount), 0)
             FROM ceptri_financial_charges WHERE account_id = :account_id'
        );
        $sum->execute(['account_id' => $accountId]);
        $amountDueCents = $this->moneyToCents((string) $sum->fetchColumn()) ?? 0;
        $update = $pdo->prepare(
            'UPDATE ceptri_financial_accounts SET amount_due = :amount_due WHERE id = :account_id'
        );
        $update->execute([
            'amount_due' => $this->centsToMoney($amountDueCents),
            'account_id' => $accountId,
        ]);
        return $amountDueCents;
    }

    private function receiptDirectory(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'finance-receipts';
    }

    private function storeReceiptUpload(): ?array
    {
        $upload = $_FILES['receipt_pdf'] ?? null;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !isset($upload['tmp_name'], $upload['name'], $upload['size']) ||
            !is_uploaded_file($upload['tmp_name'])) {
            $this->fail('No se pudo recibir el comprobante PDF; vuelve a seleccionarlo.');
        }
        $size = (int) $upload['size'];
        if ($size < 1 || $size > self::MAX_RECEIPT_BYTES) {
            $this->fail('El comprobante PDF debe medir entre 1 byte y 5 MB.');
        }
        $extension = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $signature = file_get_contents($upload['tmp_name'], false, null, 0, 5);
        if ($extension !== 'pdf' || $mime !== 'application/pdf' || $signature !== '%PDF-') {
            $this->fail('El comprobante debe ser un archivo PDF válido.');
        }

        $directory = $this->receiptDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el almacenamiento privado de comprobantes.');
        }
        $fileKey = bin2hex(random_bytes(32)) . '.pdf';
        $destination = $directory . DIRECTORY_SEPARATOR . $fileKey;
        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
            throw new RuntimeException('No se pudo guardar el comprobante PDF en almacenamiento privado.');
        }
        return [
            'file_key' => $fileKey,
            'original_name' => mb_substr(basename((string) $upload['name']), 0, 255),
            'file_size' => $size,
        ];
    }

    private function removeReceiptFile(?string $fileKey): void
    {
        if ($fileKey === null || !preg_match('/\A[a-f0-9]{64}\.pdf\z/', $fileKey)) {
            return;
        }
        $path = $this->receiptDirectory() . DIRECTORY_SEPARATOR . $fileKey;
        if (is_file($path) && !unlink($path)) {
            error_log('No se pudo eliminar el comprobante PDF reemplazado: ' . $fileKey);
        }
    }

    private function totalPaidCents(PDO $pdo, int $accountId, ?int $excludedPaymentId = null): int
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) FROM ceptri_financial_payments
                WHERE account_id = :account_id AND status = 'registrado'";
        $parameters = ['account_id' => $accountId];
        if ($excludedPaymentId !== null) {
            $sql .= ' AND id <> :excluded_payment_id';
            $parameters['excluded_payment_id'] = $excludedPaymentId;
        }
        $paidQuery = $pdo->prepare($sql);
        $paidQuery->execute($parameters);
        return $this->moneyToCents((string) $paidQuery->fetchColumn()) ?? 0;
    }

    private function syncAccountStatus(PDO $pdo, int $accountId, string $currentStatus, int $userId): void
    {
        $balance = $pdo->prepare(
            "SELECT a.amount_due - COALESCE(SUM(CASE WHEN p.status = 'registrado' THEN p.amount ELSE 0 END), 0)
             FROM ceptri_financial_accounts a
             LEFT JOIN ceptri_financial_payments p ON p.account_id = a.id
             WHERE a.id = :id
             GROUP BY a.id, a.amount_due"
        );
        $balance->execute(['id' => $accountId]);
        $remaining = $this->moneyToCents((string) $balance->fetchColumn());
        if ($remaining === null) {
            throw new RuntimeException('No se pudo calcular el saldo actualizado de la cuenta.');
        }
        $nextStatus = $currentStatus;
        if ($remaining <= 0) {
            $nextStatus = 'al_corriente';
        } elseif ($currentStatus === 'al_corriente') {
            $nextStatus = 'adeudo';
        }
        if ($nextStatus !== $currentStatus) {
            $update = $pdo->prepare(
                'UPDATE ceptri_financial_accounts SET status = :status, updated_by = :updated_by WHERE id = :id'
            );
            $update->execute(['status' => $nextStatus, 'updated_by' => $userId, 'id' => $accountId]);
        }
    }

    private function recordEvent(
        PDO $pdo,
        int $accountId,
        ?int $paymentId,
        string $eventType,
        ?array $oldData,
        ?array $newData,
        int $changedBy
    ): void {
        $event = $pdo->prepare(
            'INSERT INTO ceptri_financial_events
                (account_id, payment_id, event_type, old_data, new_data, changed_by)
             VALUES
                (:account_id, :payment_id, :event_type, :old_data, :new_data, :changed_by)'
        );
        $event->execute([
            'account_id' => $accountId,
            'payment_id' => $paymentId,
            'event_type' => $eventType,
            'old_data' => $oldData === null ? null : json_encode($oldData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_data' => $newData === null ? null : json_encode($newData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'changed_by' => $changedBy,
        ]);
    }

    private function historyHtml(array $student, array $history, float $totalPaid): string
    {
        $periodNames = [1 => 'Enero-Abril', 2 => 'Mayo-Agosto', 3 => 'Septiembre-Diciembre'];
        $rows = '';
        foreach ($history as $entry) {
            $periodKey = (string) $entry['period_key'];
            $periodNumber = (int) substr($periodKey, -1);
            $periodLabel = $periodKey . (isset($periodNames[$periodNumber]) ? ' · ' . $periodNames[$periodNumber] : '');
            $concept = (string) ($entry['charge_concept'] ?? $entry['concept'] ?? '—');
            $rows .= '<tr><td>' . $this->escape($periodLabel) . '</td><td>' .
                $this->escape(isset(self::MONTHS[(int) ($entry['finance_month'] ?? 0)])
                    ? self::MONTHS[(int) $entry['finance_month']] . ' · ' . $concept
                    : $concept) . '</td><td>' .
                $this->formatPdfMoney($entry['base_amount'] ?? null) . '</td><td>' .
                $this->formatPdfMoney($entry['discount_amount'] ?? null) . '</td><td>' .
                $this->formatPdfMoney($entry['charge_amount'] ?? null) . '</td><td>' .
                $this->escape((string) ($entry['due_on'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['paid_on'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['folio'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['movement_number'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['payment_reference'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['payment_method'] ?? '—')) . '</td><td>' .
                $this->escape((string) ($entry['payment_status'] === 'anulado' ? 'Anulado' : ($entry['payment_status'] === null ? 'Pendiente' : 'Registrado'))) .
                '</td><td>' . (!empty($entry['receipt_file_key']) ? 'PDF adjunto' : '—') . '</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="13">Sin inscripciones financieras.</td></tr>';
        }

        return '<!doctype html><html lang="es"><meta charset="utf-8"><style>
            @page{size:letter landscape;margin:24px}
            body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:8px}
            h1{color:#1e3a8a;font-size:18px;margin-bottom:4px}
            p{margin:3px 0;color:#475569}
            .summary{margin:16px 0;padding:10px;background:#eff6ff;border:1px solid #bfdbfe}
            table{width:100%;border-collapse:collapse;margin-top:14px;table-layout:fixed}
            th,td{border-bottom:1px solid #cbd5e1;padding:5px 3px;text-align:left;overflow-wrap:anywhere}
            th{background:#f1f5f9;color:#334155}
            </style><body><h1>Historial de pagos</h1><p>CEPTRI · Estado financiero por cuatrimestre</p>' .
            '<p><strong>Alumno:</strong> ' . $this->escape((string) $student['nombre_completo']) .
            ' · <strong>Matrícula:</strong> ' . $this->escape((string) $student['matricula']) . '</p>' .
            '<p><strong>Carrera:</strong> ' . $this->escape((string) $student['carrera']) . '</p>' .
            '<div class="summary"><strong>Total de pagos vigentes registrados:</strong> $' .
            number_format($totalPaid, 2) . ' · <strong>Fecha de emisión:</strong> ' .
            date('Y-m-d H:i') . '</div><table><thead><tr><th>Cuatrimestre</th><th>Concepto</th>' .
            '<th>Monto base</th><th>Descuento / beca</th><th>Monto cobrado real</th><th>Vencimiento</th>' .
            '<th>Fecha de pago</th><th>Folio / transacción</th><th>Número de movimiento</th>' .
            '<th>Comprobante / referencia</th><th>Método de pago</th><th>Estatus</th><th>Comprobante</th></tr></thead><tbody>' .
            $rows . '</tbody></table></body></html>';
    }

    private function formatPdfMoney(mixed $amount): string
    {
        return $amount === null ? '—' : '$' . number_format((float) $amount, 2);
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
            if ($this->wantsJson()) {
                http_response_code(400);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => 'El token de seguridad no es válido o expiró.']);
                exit;
            }
            http_response_code(400);
            exit('El token de seguridad no es válido o expiró. Recarga el formulario e inténtalo de nuevo.');
        }
    }

    private function setFlash(string $type, string $message): void
    {
        $_SESSION['finance_flash'] = ['type' => $type, 'message' => $message];
    }

    private function consumeFlash(): array
    {
        $flash = $_SESSION['finance_flash'] ?? [];
        unset($_SESSION['finance_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function fail(string $message, ?int $accountId = null): void
    {
        if ($this->wantsJson()) {
            http_response_code(422);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $this->setFlash('error', $message);
        Redirect::to($accountId ? 'finance?account_id=' . $accountId : 'finance');
    }
}
