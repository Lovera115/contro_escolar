<?php

class financeController extends Controller implements ControllerInterface
{
    private const STATUSES = ['adeudo', 'al_corriente', 'convenio', 'baja'];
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
        $search = mb_substr($this->queryString('q', ''), 0, 120);
        $generation = $this->queryString('generation', 'todos');
        $period = $this->queryString('period', 'todos');
        $career = $this->queryString('career', 'todos');
        $month = $this->queryString('month', 'todos');
        $academicStatus = $this->queryString('academic_status', 'todos');
        $statusFilter = $this->queryString('status', 'todos');
        $generationOptions = array_map('strval', $pdo->query(
            'SELECT DISTINCT generation_year FROM ceptri_students ORDER BY generation_year DESC'
        )->fetchAll(PDO::FETCH_COLUMN));
        $generationStartYear = $generation === 'todos'
            ? null
            : CeptriAcademicCycle::startYearFromLabel($generation);
        if ($generation !== 'todos' &&
            ($generationStartYear === null || !in_array((string) $generationStartYear, $generationOptions, true))) {
            $this->invalidQueryParameter('generation');
        }
        if ($period !== 'todos' && !$this->validPeriod($period)) {
            $this->invalidQueryParameter('period');
        }
        if ($month !== 'todos' && !preg_match('/\A(?:[1-9]|1[0-2])\z/', $month)) {
            $this->invalidQueryParameter('month');
        }
        if (!in_array($academicStatus, ['todos', 'activo', 'baja', 'egresado'], true)) {
            $this->invalidQueryParameter('academic_status');
        }
        if (!in_array($statusFilter, ['todos', 'al_corriente', 'adeudo', 'pendiente', 'vencido', 'baja'], true)) {
            $this->invalidQueryParameter('status');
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
        $selectedId = $this->queryPositiveInt('account_id');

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
                $editChargeId = $this->queryPositiveInt('edit_charge');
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

                $editPaymentId = $this->queryPositiveInt('edit_payment');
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

    public function reports()
    {
        $user = CeptriAccess::requirePermission('finance.reports.export');
        $pdo = Db::connect(true);
        $filters = $this->reportFilters();
        $filterParameters = $this->reportFilterParameters($filters);

        $paymentConditions = ["payment.status = 'registrado'"];
        $paymentParameters = $filterParameters;
        if ($filters['search'] !== '') {
            $paymentConditions[] = '(student.nombre_completo LIKE :payment_name
                OR student.matricula LIKE :payment_matricula
                OR payment.folio LIKE :payment_folio
                OR payment.movement_number LIKE :payment_movement
                OR payment.payment_reference LIKE :payment_reference)';
            $searchTerm = '%' . $filters['search'] . '%';
            $paymentParameters += [
                'payment_name' => $searchTerm,
                'payment_matricula' => $searchTerm,
                'payment_folio' => $searchTerm,
                'payment_movement' => $searchTerm,
                'payment_reference' => $searchTerm,
            ];
        }
        if ($filters['month'] !== 'todos') {
            $paymentConditions[] = 'payment.payment_month = :payment_month';
            $paymentParameters['payment_month'] = (int) $filters['month'];
        }
        $paymentWhere = implode(' AND ', $paymentConditions);
        $paymentQuery = $pdo->prepare(
            "SELECT payment.id AS payment_id, payment.account_id, payment.folio, payment.concept,
                    payment.amount, payment.paid_on, payment.payment_month, payment.payment_method,
                    payment.payment_reference, student.id AS student_id, student.matricula,
                    student.nombre_completo, student.carrera, student.generation_year,
                    enrollment.period_key, academic_group.group_name
             FROM ceptri_financial_payments payment
             INNER JOIN ceptri_financial_accounts account ON account.id = payment.account_id
             INNER JOIN ceptri_student_enrollments enrollment ON enrollment.id = account.enrollment_id
             INNER JOIN ceptri_students student ON student.id = enrollment.student_id
             LEFT JOIN (
                SELECT assignment.enrollment_id, GROUP_CONCAT(DISTINCT grp.group_name ORDER BY grp.group_name SEPARATOR ', ') AS group_name
                FROM ceptri_academic_student_subjects assignment
                INNER JOIN ceptri_academic_group_subjects group_subject ON group_subject.id = assignment.group_subject_id
                INNER JOIN ceptri_academic_groups grp ON grp.id = group_subject.group_id
                GROUP BY assignment.enrollment_id
             ) academic_group ON academic_group.enrollment_id = enrollment.id
             WHERE {$paymentWhere}
                AND (:period_enabled = 0 OR enrollment.period_key = :period_value)
                AND (:generation_enabled = 0 OR student.generation_year = :generation_value)
                AND (:career_enabled = 0 OR student.carrera = :career_value)
                AND (:group_enabled = 0 OR EXISTS (
                    SELECT 1 FROM ceptri_academic_student_subjects group_assignment
                    INNER JOIN ceptri_academic_group_subjects selected_subject
                        ON selected_subject.id = group_assignment.group_subject_id
                    WHERE group_assignment.enrollment_id = enrollment.id
                        AND selected_subject.group_id = :group_value
                ))
             ORDER BY payment.paid_on DESC, payment.id DESC
             LIMIT 1000"
        );
        $paymentQuery->execute($paymentParameters);
        $payments = $paymentQuery->fetchAll(PDO::FETCH_ASSOC);

        $periods = $pdo->query(
            'SELECT DISTINCT period_key FROM ceptri_student_enrollments ORDER BY period_key DESC'
        )->fetchAll(PDO::FETCH_COLUMN);
        $generations = $pdo->query(
            'SELECT DISTINCT generation_year FROM ceptri_students ORDER BY generation_year DESC'
        )->fetchAll(PDO::FETCH_COLUMN);
        $careers = $pdo->query(
            'SELECT DISTINCT carrera FROM ceptri_students ORDER BY carrera'
        )->fetchAll(PDO::FETCH_COLUMN);
        $groups = $pdo->query(
            "SELECT DISTINCT grp.id, grp.group_name, grp.period_key, grp.career
             FROM ceptri_academic_groups grp
             INNER JOIN ceptri_academic_group_subjects group_subject ON group_subject.group_id = grp.id
             INNER JOIN ceptri_academic_student_subjects assignment ON assignment.group_subject_id = group_subject.id
             ORDER BY grp.period_key DESC, grp.career, grp.group_name"
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->setTitle('Reportes PDF · CEPTRI');
        $this->setView('reports');
        $this->setData([
            'user' => $user,
            'moduleAccess' => CeptriAccess::moduleAccess($user),
            'csrfToken' => CSRF_TOKEN,
            'filters' => $filters,
            'payments' => $payments,
            'periods' => $periods,
            'generations' => $generations,
            'careers' => $careers,
            'groups' => $groups,
            'months' => self::MONTHS,
            'flash' => $this->consumeFlash(),
        ]);
        $this->render();
    }

    public function payment_receipt_pdf()
    {
        CeptriAccess::requirePermission('finance.reports.export');
        $paymentId = $this->queryPositiveInt('payment_id');
        if ($paymentId === null) {
            http_response_code(400);
            exit('Selecciona un pago válido para generar el comprobante.');
        }
        $pdo = Db::connect(true);
        $filters = $this->reportFilters();
        $query = $pdo->prepare(
            "SELECT payment.id, payment.folio, payment.concept, payment.amount, payment.paid_on,
                    payment.payment_month, payment.payment_method, payment.movement_number,
                    payment.payment_reference, payment.notes, student.matricula,
                    student.nombre_completo, student.carrera, student.generation_year,
                    enrollment.period_key, account.id AS account_id
             FROM ceptri_financial_payments payment
             INNER JOIN ceptri_financial_accounts account ON account.id = payment.account_id
             INNER JOIN ceptri_student_enrollments enrollment ON enrollment.id = account.enrollment_id
             INNER JOIN ceptri_students student ON student.id = enrollment.student_id
             WHERE payment.id = :payment_id AND payment.status = 'registrado'
                AND (:period_enabled = 0 OR enrollment.period_key = :period_value)
                AND (:generation_enabled = 0 OR student.generation_year = :generation_value)
                AND (:career_enabled = 0 OR student.carrera = :career_value)
                AND (:month_enabled = 0 OR payment.payment_month = :month_value)
                AND (:group_enabled = 0 OR EXISTS (
                    SELECT 1 FROM ceptri_academic_student_subjects group_assignment
                    INNER JOIN ceptri_academic_group_subjects selected_subject
                        ON selected_subject.id = group_assignment.group_subject_id
                    WHERE group_assignment.enrollment_id = enrollment.id
                        AND selected_subject.group_id = :group_value
                ))
                AND (:search_enabled = 0 OR student.nombre_completo LIKE :search_name)
                AND (:search_enabled_matricula = 0 OR student.matricula LIKE :search_matricula)
                AND (:search_enabled_folio = 0 OR payment.folio LIKE :search_folio)
                AND (:search_enabled_reference = 0 OR payment.payment_reference LIKE :search_reference)
                AND (:search_enabled_movement = 0 OR payment.movement_number LIKE :search_movement)
             LIMIT 1"
        );
        $searchTerm = $filters['search'] === '' ? null : '%' . $filters['search'] . '%';
        $query->execute([
            'payment_id' => $paymentId,
            'period_enabled' => $filters['period'] === 'todos' ? 0 : 1,
            'period_value' => $filters['period'] === 'todos' ? null : $filters['period'],
            'generation_enabled' => $filters['generation'] === 'todos' ? 0 : 1,
            'generation_value' => $filters['generation'] === 'todos' ? null : (int) $filters['generation'],
            'career_enabled' => $filters['career'] === 'todos' ? 0 : 1,
            'career_value' => $filters['career'] === 'todos' ? null : $filters['career'],
            'group_enabled' => $filters['group'] === 'todos' ? 0 : 1,
            'group_value' => $filters['group'] === 'todos' ? null : (int) $filters['group'],
            'search_enabled' => $searchTerm === null ? 0 : 1,
            'search_enabled_matricula' => $searchTerm === null ? 0 : 1,
            'search_enabled_folio' => $searchTerm === null ? 0 : 1,
            'search_enabled_reference' => $searchTerm === null ? 0 : 1,
            'search_enabled_movement' => $searchTerm === null ? 0 : 1,
            'search_name' => $searchTerm,
            'search_matricula' => $searchTerm,
            'search_folio' => $searchTerm,
            'search_reference' => $searchTerm,
            'search_movement' => $searchTerm,
        ]);
        $payment = $query->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            http_response_code(404);
            exit('El pago no existe o no corresponde a los filtros seleccionados.');
        }
        $this->streamFinancePdf(
            $this->paymentReceiptHtml($payment),
            'comprobante-' . (int) $payment['id'] . '.pdf',
            'portrait'
        );
    }

    public function report_list_pdf()
    {
        CeptriAccess::requirePermission('finance.reports.export');
        $pdo = Db::connect(true);
        $filters = $this->reportFilters();
        $parameters = $this->reportFilterParameters($filters);
        $conditions = [];
        if ($filters['search'] !== '') {
            $conditions[] = '(student.nombre_completo LIKE :list_name OR student.matricula LIKE :list_matricula
                OR EXISTS (
                    SELECT 1 FROM ceptri_financial_payments search_payment
                    WHERE search_payment.account_id = account.id
                        AND (search_payment.folio LIKE :list_folio
                            OR search_payment.payment_reference LIKE :list_reference)
                ))';
            $searchTerm = '%' . $filters['search'] . '%';
            $parameters['list_name'] = $searchTerm;
            $parameters['list_matricula'] = $searchTerm;
            $parameters['list_folio'] = $searchTerm;
            $parameters['list_reference'] = $searchTerm;
        }
        if ($filters['month'] !== 'todos') {
            $conditions[] = '(
                EXISTS (SELECT 1 FROM ceptri_financial_charges month_charge
                    WHERE month_charge.account_id = account.id
                        AND COALESCE(month_charge.charge_month, MONTH(month_charge.due_on)) = :list_charge_month)
                OR EXISTS (SELECT 1 FROM ceptri_financial_payments month_payment
                    WHERE month_payment.account_id = account.id AND month_payment.status = \'registrado\'
                        AND month_payment.payment_month = :list_payment_month)
            )';
            $parameters['list_charge_month'] = (int) $filters['month'];
            $parameters['list_payment_month'] = (int) $filters['month'];
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : 'WHERE 1 = 1';
        $listQuery = $pdo->prepare(
            "SELECT student.matricula, student.nombre_completo, student.carrera,
                    student.estado AS academic_status, student.generation_year,
                    enrollment.period_key, account.id AS account_id, account.status AS account_status,
                    account.amount_due, COALESCE(pay.total_paid, 0) AS total_paid,
                    COALESCE(pay.payment_count, 0) AS payment_count,
                    GREATEST(account.amount_due - COALESCE(pay.total_paid, 0), 0) AS balance,
                    COALESCE(academic_group.group_name, 'Sin grupo asignado') AS group_name,
                    EXISTS (
                        SELECT 1 FROM ceptri_financial_charges activity_charge
                        WHERE activity_charge.account_id = account.id
                    ) AS has_financial_charges,
                    EXISTS (
                        SELECT 1 FROM ceptri_financial_charges overdue
                        LEFT JOIN (
                            SELECT charge_id, SUM(amount) AS paid FROM ceptri_financial_payments
                            WHERE status = 'registrado' AND charge_id IS NOT NULL GROUP BY charge_id
                        ) charge_pay ON charge_pay.charge_id = overdue.id
                        WHERE overdue.account_id = account.id AND overdue.due_on < CURRENT_DATE
                            AND overdue.base_amount - overdue.discount_amount > COALESCE(charge_pay.paid, 0)
                    ) AS has_overdue_charge
             FROM ceptri_student_enrollments enrollment
             INNER JOIN ceptri_students student ON student.id = enrollment.student_id
             LEFT JOIN ceptri_financial_accounts account ON account.enrollment_id = enrollment.id
             LEFT JOIN (
                SELECT account_id, SUM(amount) AS total_paid, COUNT(*) AS payment_count
                FROM ceptri_financial_payments WHERE status = 'registrado' GROUP BY account_id
             ) pay ON pay.account_id = account.id
             LEFT JOIN (
                SELECT assignment.enrollment_id,
                    GROUP_CONCAT(DISTINCT grp.group_name ORDER BY grp.group_name SEPARATOR ', ') AS group_name
                FROM ceptri_academic_student_subjects assignment
                INNER JOIN ceptri_academic_group_subjects group_subject ON group_subject.id = assignment.group_subject_id
                INNER JOIN ceptri_academic_groups grp ON grp.id = group_subject.group_id
                GROUP BY assignment.enrollment_id
             ) academic_group ON academic_group.enrollment_id = enrollment.id
             {$where}
                AND (:period_enabled = 0 OR enrollment.period_key = :period_value)
                AND (:generation_enabled = 0 OR student.generation_year = :generation_value)
                AND (:career_enabled = 0 OR student.carrera = :career_value)
                AND (:group_enabled = 0 OR EXISTS (
                    SELECT 1 FROM ceptri_academic_student_subjects group_assignment
                    INNER JOIN ceptri_academic_group_subjects selected_subject
                        ON selected_subject.id = group_assignment.group_subject_id
                    WHERE group_assignment.enrollment_id = enrollment.id
                        AND selected_subject.group_id = :group_value
                ))
             ORDER BY enrollment.period_key DESC, student.carrera, student.nombre_completo
                "
        );
        $listQuery->execute($parameters);
        $rows = $listQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['display_status'] = $row['account_id'] === null
                ? 'sin_cuenta'
                : $this->displayStatus([
                    'status' => $row['account_status'],
                    'amount_due' => $row['amount_due'],
                    'balance' => $row['balance'],
                    'payment_count' => $row['payment_count'],
                    'has_financial_charges' => $row['has_financial_charges'],
                    'has_overdue_charge' => $row['has_overdue_charge'],
                ]);
        }
        unset($row);
        $groupLabel = null;
        if ($filters['group'] !== 'todos') {
            $groupQuery = $pdo->prepare('SELECT group_name FROM ceptri_academic_groups WHERE id = :id');
            $groupQuery->execute(['id' => (int) $filters['group']]);
            $groupLabel = $groupQuery->fetchColumn() ?: null;
        }
        $this->streamFinancePdf(
            $this->reportListHtml($rows, $filters, $groupLabel),
            'listado-academico-financiero-' . date('Ymd-His') . '.pdf',
            'landscape'
        );
    }

    public function save_account()
    {
        $this->requirePostAndCsrf();
        $user = CeptriAccess::requirePermission('finance.payments.edit');
        $accountId = $this->postPositiveInt('account_id');
        $amountInput = $this->postString('amount_due');
        $amountDue = $amountInput === null ? null : $this->moneyToCents($amountInput);
        $status = $this->postString('status');
        $statusNote = $this->postString('status_note', '');
        if ($accountId === null || $amountDue === null || $status === null ||
            $statusNote === null || !in_array($status, self::STATUSES, true) ||
            mb_strlen($statusNote) > 500 ||
            ($status === 'convenio' && $statusNote === '')) {
            $this->fail('Revisa el saldo, el estado y la nota del estado de cuenta.', $accountId);
        }

        $pdo = Db::connect(true);
        try {
            $pdo->beginTransaction();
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
            $this->executeTyped($update, [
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
            if ($exception instanceof PDOException) {
                $this->handleFinancePersistenceFailure($exception, 'No se pudo actualizar el estado de cuenta.', $accountId);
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
        $accountId = $this->postPositiveInt('account_id');
        $chargeIdInput = $this->postString('charge_id', '');
        $chargeId = $chargeIdInput === '' ? null : $this->positiveInt($chargeIdInput);
        $concept = $this->postString('charge_concept');
        $baseInput = $this->postString('base_amount');
        $discountInput = $this->postString('discount_amount', '0');
        $dueOn = $this->postString('due_on', '');
        $baseCents = $baseInput === null ? null : $this->moneyToCents($baseInput);
        $discountCents = $discountInput === null ? null : $this->moneyToCents($discountInput);
        $chargeMonth = $this->postPositiveInt('charge_month');
        if ($accountId === null ||
            ($chargeIdInput !== '' && $chargeId === null) ||
            $concept === null || $concept === '' || mb_strlen($concept) > 120 ||
            !is_int($baseCents) || !is_int($discountCents) || $baseCents <= 0 ||
            $discountCents > $baseCents || $chargeMonth === null || !isset(self::MONTHS[$chargeMonth]) ||
            $dueOn === null ||
            ($dueOn !== '' && !$this->validDate($dueOn))) {
            $this->fail('Revisa concepto, mes, monto base, descuento y fecha de vencimiento.', $accountId);
        }

        $pdo = Db::connect(true);
        try {
            $pdo->beginTransaction();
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
                $this->executeTyped($save, $values + ['id' => $chargeId, 'account_id' => $accountId]);
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO ceptri_financial_charges
                        (account_id, concept, charge_month, base_amount, discount_amount, due_on, created_by, updated_by)
                     VALUES (:account_id, :concept, :charge_month, :base_amount, :discount_amount, :due_on, :created_by, :updated_by)'
                );
                $this->executeTyped($save, $values + ['account_id' => $accountId, 'created_by' => (int) $user['id']]);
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
            if ($exception instanceof PDOException) {
                $this->handleFinancePersistenceFailure($exception, 'No se pudo guardar el concepto de cobro.', $accountId);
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
        $accountId = $this->postPositiveInt('account_id');
        $data = $this->paymentDataFromPost();
        if ($accountId === null || !$this->validPaymentData($data)) {
            $this->fail('Completa correctamente folio, concepto, importe, fecha, método y referencia.', $accountId);
        }
        if ($this->paymentDateIsInFuture($data['paid_on'])) {
            $this->fail('No se puede registrar un pago con fecha posterior al día actual.', $accountId);
        }
        $receipt = $this->storeReceiptUpload();

        $pdo = Db::connect(true);
        try {
            $pdo->beginTransaction();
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
            $this->executeTyped($insert, $this->paymentParameters($data) + [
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
            if ($exception instanceof PDOException && $this->isDuplicateKey($exception)) {
                $this->fail('Ese folio de pago ya está registrado. Verifica el folio antes de continuar.', $accountId);
            }
            if ($exception instanceof PDOException) {
                $this->handleFinancePersistenceFailure($exception, 'No se pudo registrar el pago.', $accountId);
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
        $accountId = $this->postPositiveInt('account_id');
        $paymentId = $this->postPositiveInt('payment_id');
        $data = $this->paymentDataFromPost();
        if ($accountId === null || $paymentId === null || !$this->validPaymentData($data)) {
            $this->fail('Revisa los datos del pago que intentas corregir.', $accountId);
        }
        if ($this->paymentDateIsInFuture($data['paid_on'])) {
            $this->fail('No se puede registrar un pago con fecha posterior al día actual.', $accountId);
        }

        $pdo = Db::connect(true);
        $receipt = null;
        try {
            $pdo->beginTransaction();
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
            $this->executeTyped($update, $this->paymentParameters($data) + [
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
            if ($exception instanceof PDOException && $this->isDuplicateKey($exception)) {
                $this->fail('Ese folio de pago ya está asignado a otro registro.', $accountId);
            }
            if ($exception instanceof PDOException) {
                $this->handleFinancePersistenceFailure($exception, 'No se pudo actualizar el pago.', $accountId);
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
        $paymentId = $this->queryPositiveInt('id');
        if ($paymentId === null) {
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
        $accountId = $this->postPositiveInt('account_id');
        $paymentId = $this->postPositiveInt('payment_id');
        $reason = $this->postString('void_reason');
        if ($accountId === null || $paymentId === null ||
            $reason === null || $reason === '' || mb_strlen($reason) > 500) {
            $this->fail('Escribe un motivo de anulación de hasta 500 caracteres.', $accountId);
        }

        $pdo = Db::connect(true);
        try {
            $pdo->beginTransaction();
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
            $this->executeTyped($void, [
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
            if ($exception instanceof PDOException) {
                $this->handleFinancePersistenceFailure($exception, 'No se pudo anular el pago.', $accountId);
            }
            throw $exception;
        }

        $this->setFlash('success', 'El pago se anuló sin eliminar el registro y quedó auditado.');
        Redirect::to('finance?account_id=' . $accountId);
    }

    public function history_pdf()
    {
        $user = CeptriAccess::requirePermission('finance.reports.export');
        $studentId = $this->queryPositiveInt('student_id');
        if ($studentId === null) {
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
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerY = $canvas->get_height() - 24;
        $canvas->page_text(
            30,
            $footerY,
            'CEPTRI · TRIJAEM | Emitido: ' . date('d/m/Y H:i'),
            $font,
            7,
            [0.28, 0.34, 0.42]
        );
        $canvas->page_text(
            $canvas->get_width() - 120,
            $footerY,
            'Página {PAGE_NUM} de {PAGE_COUNT}',
            $font,
            7,
            [0.28, 0.34, 0.42]
        );
        header('Content-Type: application/pdf');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="historial-pagos-' . (int) $studentId . '.pdf"');
        echo $pdf->output();
    }

    private function reportFilters(): array
    {
        $filters = [
            'search' => mb_substr($this->queryString('q', ''), 0, 120),
            'period' => $this->queryString('period', 'todos'),
            'generation' => $this->queryString('generation', 'todos'),
            'career' => $this->queryString('career', 'todos'),
            'group' => $this->queryString('group', 'todos'),
            'month' => $this->queryString('month', 'todos'),
        ];
        if ($filters['period'] !== 'todos' && !$this->validPeriod($filters['period'])) {
            $this->invalidQueryParameter('period');
        }
        if ($filters['generation'] !== 'todos' &&
            preg_match('/\A20[0-9]{2}\z/', $filters['generation']) !== 1) {
            $this->invalidQueryParameter('generation');
        }
        if ($filters['month'] !== 'todos' &&
            preg_match('/\A(?:[1-9]|1[0-2])\z/', $filters['month']) !== 1) {
            $this->invalidQueryParameter('month');
        }
        if ($filters['group'] !== 'todos' &&
            $this->positiveInt($filters['group']) === null) {
            $this->invalidQueryParameter('group');
        }
        if (mb_strlen($filters['career']) > 200) {
            $this->invalidQueryParameter('career');
        }
        return $filters;
    }

    private function reportFilterParameters(array $filters): array
    {
        return [
            'period_enabled' => $filters['period'] === 'todos' ? 0 : 1,
            'period_value' => $filters['period'] === 'todos' ? null : $filters['period'],
            'generation_enabled' => $filters['generation'] === 'todos' ? 0 : 1,
            'generation_value' => $filters['generation'] === 'todos' ? null : (int) $filters['generation'],
            'career_enabled' => $filters['career'] === 'todos' ? 0 : 1,
            'career_value' => $filters['career'] === 'todos' ? null : $filters['career'],
            'group_enabled' => $filters['group'] === 'todos' ? 0 : 1,
            'group_value' => $filters['group'] === 'todos' ? null : (int) $filters['group'],
        ];
    }

    private function streamFinancePdf(string $html, string $filename, string $orientation): never
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException('Dompdf no está disponible; ejecuta composer install en backend/app.');
        }
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter', $orientation);
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf->output();
        exit;
    }

    private function pdfHeader(string $title, string $subtitle): string
    {
        $logoPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' .
            DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'ceptri-isotipo.jpg';
        $logo = '';
        if (is_file($logoPath)) {
            $logoContents = file_get_contents($logoPath);
            if ($logoContents === false) {
                throw new RuntimeException('No se pudo leer el logotipo institucional para el reporte PDF.');
            }
            $logo = '<img class="logo" src="data:image/jpeg;base64,' . base64_encode($logoContents) . '">';
        }
        return '<header>' . $logo . '<div><strong>CEPTRI</strong><span>Centro de Formación y Profesionalización · TRIJAEEM</span>' .
            '<h1>' . $this->escape($title) . '</h1><p>' . $this->escape($subtitle) . '</p></div></header>';
    }

    private function paymentReceiptHtml(array $payment): string
    {
        $month = self::MONTHS[(int) $payment['payment_month']] ?? '—';
        $fields = [
            'Folio' => $payment['folio'],
            'Alumno' => $payment['nombre_completo'],
            'Matrícula' => $payment['matricula'],
            'Carrera' => $payment['carrera'],
            'Generación' => CeptriAcademicCycle::label((int) $payment['generation_year']),
            'Cuatrimestre' => $payment['period_key'],
            'Concepto' => $payment['concept'],
            'Mes del pago' => $month,
            'Fecha de pago' => date('d/m/Y', strtotime((string) $payment['paid_on'])),
            'Método' => ucfirst((string) $payment['payment_method']),
            'Número de movimiento' => $payment['movement_number'],
            'Referencia' => $payment['payment_reference'],
        ];
        $rows = '';
        foreach ($fields as $label => $value) {
            $rows .= '<tr><th>' . $this->escape($label) . '</th><td>' .
                $this->escape((string) $value) . '</td></tr>';
        }
        $notes = trim((string) ($payment['notes'] ?? ''));
        if ($notes !== '') {
            $rows .= '<tr><th>Notas</th><td>' . $this->escape($notes) . '</td></tr>';
        }
        return '<!doctype html><html lang="es"><meta charset="utf-8"><style>' . $this->pdfStyles() .
            '</style><body>' . $this->pdfHeader('Comprobante de pago', 'Documento informativo · Emitido ' . date('d/m/Y H:i')) .
            '<div class="amount">Importe recibido: $' . number_format((float) $payment['amount'], 2) . ' MXN</div>' .
            '<table class="receipt">' . $rows . '</table><footer>CEPTRI · Conserva este comprobante para cualquier aclaración.</footer></body></html>';
    }

    private function reportListHtml(array $rows, array $filters, ?string $groupLabel): string
    {
        $statusLabels = [
            'al_corriente' => 'Al corriente', 'adeudo' => 'Adeudo',
            'pendiente' => 'Pendiente', 'vencido' => 'Vencido', 'baja' => 'Baja',
            'sin_cuenta' => 'Sin cuenta',
        ];
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr><td>' . $this->escape((string) $row['matricula']) . '</td><td>' .
                $this->escape((string) $row['nombre_completo']) . '</td><td>' .
                $this->escape((string) $row['carrera']) . '</td><td>' .
                $this->escape((string) $row['group_name']) . '</td><td>' .
                $this->escape((string) $row['period_key']) . '</td><td>' .
                $this->escape(ucfirst((string) $row['academic_status'])) . '</td><td>' .
                $this->escape($statusLabels[$row['display_status']] ?? 'Adeudo') . '</td><td>' .
                ($row['account_id'] === null ? '—' : '$' . number_format((float) ($row['total_paid'] ?? 0), 2)) . '</td><td>' .
                ($row['account_id'] === null ? '—' : '$' . number_format((float) ($row['balance'] ?? 0), 2)) . '</td></tr>';
        }
        if ($body === '') {
            $body = '<tr><td colspan="9" class="empty">No se encontraron alumnos con los filtros seleccionados.</td></tr>';
        }
        $filterSummary = [];
        if ($filters['period'] !== 'todos') {
            $filterSummary[] = 'Cuatrimestre: ' . $filters['period'];
        }
        if ($filters['generation'] !== 'todos') {
            $filterSummary[] = 'Generación: ' . CeptriAcademicCycle::label((int) $filters['generation']);
        }
        if ($filters['career'] !== 'todos') {
            $filterSummary[] = 'Carrera: ' . $filters['career'];
        }
        if ($filters['group'] !== 'todos') {
            $filterSummary[] = 'Grupo: ' . ($groupLabel ?? $filters['group']);
        }
        if ($filters['month'] !== 'todos') {
            $filterSummary[] = 'Mes: ' . (self::MONTHS[(int) $filters['month']] ?? $filters['month']);
        }
        if ($filters['search'] !== '') {
            $filterSummary[] = 'Búsqueda: ' . $filters['search'];
        }
        return '<!doctype html><html lang="es"><meta charset="utf-8"><style>' . $this->pdfStyles() .
            '</style><body>' . $this->pdfHeader('Listado académico y financiero', $filterSummary ? implode(' · ', $filterSummary) : 'Todos los registros') .
            '<p class="issued">Fecha de emisión: ' . date('d/m/Y H:i') . ' · Registros: ' . count($rows) . '</p>' .
            '<table><thead><tr><th>Matrícula</th><th>Alumno</th><th>Carrera</th><th>Grupo</th><th>Cuatrimestre</th><th>Estado académico</th><th>Estado de cuenta</th><th>Total pagado</th><th>Saldo</th></tr></thead><tbody>' .
            $body . '</tbody></table></body></html>';
    }

    private function pdfStyles(): string
    {
        return ' @page{margin:28px}body{font-family:DejaVu Sans,sans-serif;color:#0f172a;font-size:10px}' .
            'header{display:flex;align-items:center;gap:14px;padding-bottom:12px;border-bottom:3px solid #1e40af}' .
            '.logo{width:74px;height:62px;object-fit:contain}header strong{display:block;color:#172554;font-size:15px;letter-spacing:2px}' .
            'header span{color:#475569;font-size:8px}h1{margin:8px 0 3px;color:#0f172a;font-size:18px}' .
            'header p,.issued{margin:0;color:#475569;font-size:9px}.amount{margin:22px 0;padding:14px;border:1px solid #bfdbfe;' .
            'border-radius:6px;background:#eff6ff;color:#1e3a8a;font-size:16px;font-weight:bold;text-align:center}' .
            'table{width:100%;border-collapse:collapse;margin-top:12px}th,td{padding:7px;border:1px solid #cbd5e1;text-align:left;vertical-align:top}' .
            'thead th{background:#172554;color:#fff;font-size:8px}tbody tr:nth-child(even){background:#f8fafc}' .
            '.receipt th{width:29%;background:#f1f5f9;color:#334155}.empty{text-align:center;color:#64748b}' .
            'footer{margin-top:24px;padding-top:8px;border-top:1px solid #cbd5e1;color:#475569;font-size:8px;text-align:center}' .
            '.issued{margin-top:10px}';
    }

    private function paymentDataFromPost(): array
    {
        $amountText = $this->postString('amount');
        $amountCents = $amountText === null ? null : $this->moneyToCents($amountText);
        $chargeIdText = $this->postString('charge_id', '');
        $chargeId = $chargeIdText === '' ? null : $this->positiveInt($chargeIdText);
        return [
            'charge_id' => $chargeId,
            'charge_id_valid' => $chargeIdText !== null && ($chargeIdText === '' || $chargeId !== null),
            'folio' => $this->postString('folio'),
            'concept' => $this->postString('concept'),
            'movement_number' => $this->postString('movement_number'),
            'amount_cents' => $amountCents,
            'paid_on' => $this->postString('paid_on'),
            'payment_month' => $this->postPositiveInt('payment_month'),
            'payment_method' => $this->postString('payment_method'),
            'payment_reference' => $this->postString('payment_reference'),
            'notes' => $this->postString('notes', ''),
        ];
    }

    private function validPaymentData(array $data): bool
    {
        return is_bool($data['charge_id_valid']) && $data['charge_id_valid'] &&
            is_string($data['folio']) &&
            preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{2,63}\z/', $data['folio']) === 1 &&
            is_string($data['concept']) && $data['concept'] !== '' && mb_strlen($data['concept']) <= 120 &&
            is_string($data['movement_number']) && $data['movement_number'] !== '' && mb_strlen($data['movement_number']) <= 120 &&
            is_int($data['amount_cents']) && $data['amount_cents'] > 0 &&
            is_string($data['paid_on']) && $this->validDate($data['paid_on']) &&
            is_int($data['payment_month']) && isset(self::MONTHS[$data['payment_month']]) &&
            is_string($data['payment_method']) && in_array($data['payment_method'], self::METHODS, true) &&
            is_string($data['payment_reference']) && $data['payment_reference'] !== '' &&
            mb_strlen($data['payment_reference']) <= 120 &&
            is_string($data['notes']) && mb_strlen($data['notes']) <= 500;
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) &&
            $parsed->format('Y-m-d') === $date;
    }

    private function paymentDateIsInFuture(string $date): bool
    {
        return $date > date('Y-m-d');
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
        $this->executeTyped($update, [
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
        if ($upload === null) {
            return null;
        }
        if (!is_array($upload) ||
            !is_int($upload['error'] ?? null) ||
            !is_string($upload['tmp_name'] ?? null) ||
            !is_string($upload['name'] ?? null) ||
            !is_int($upload['size'] ?? null)) {
            $this->fail('Los datos recibidos para el comprobante PDF no son válidos.');
        }
        if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($upload['error'] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($upload['tmp_name'])) {
            $this->fail('No se pudo recibir el comprobante PDF; vuelve a seleccionarlo.');
        }
        $size = $upload['size'];
        if ($size < 1 || $size > self::MAX_RECEIPT_BYTES) {
            $this->fail('El comprobante PDF debe medir entre 1 byte y 5 MB.');
        }
        $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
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
            'original_name' => mb_substr(basename($upload['name']), 0, 255),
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
            $this->executeTyped($update, ['status' => $nextStatus, 'updated_by' => $userId, 'id' => $accountId]);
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
        $this->executeTyped($event, [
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
        $issuedAt = date('d/m/Y H:i');
        $logoPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' .
            DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'ceptri-isotipo.jpg';
        if (!is_file($logoPath)) {
            throw new RuntimeException('No se encontró el logotipo institucional usado en el inicio de sesión.');
        }
        $logoContents = file_get_contents($logoPath);
        if ($logoContents === false) {
            throw new RuntimeException('No se pudo leer el logotipo institucional para el historial de pagos.');
        }
        $logo = 'data:image/jpeg;base64,' . base64_encode($logoContents);
        $rows = '';
        foreach ($history as $entry) {
            $periodKey = (string) $entry['period_key'];
            $periodNumber = (int) substr($periodKey, -1);
            $periodName = $periodNames[$periodNumber] ?? 'Periodo académico';
            $concept = (string) ($entry['charge_concept'] ?? $entry['concept'] ?? '—');
            $month = self::MONTHS[(int) ($entry['finance_month'] ?? 0)] ?? null;
            $paymentStatus = $entry['payment_status'] ?? null;
            $statusLabel = $paymentStatus === 'anulado'
                ? 'Anulado'
                : ($paymentStatus === null ? 'Pendiente' : 'Registrado');
            $statusClass = $paymentStatus === 'anulado'
                ? 'badge-cancelled'
                : ($paymentStatus === null ? 'badge-pending' : 'badge-registered');
            $rows .= '<tr>' .
                '<td class="period"><strong>' . $this->escape($periodKey) . '</strong><span>' .
                $this->escape($periodName) . '</span></td>' .
                '<td class="concept">' . ($month !== null
                    ? '<span class="month">' . $this->escape($month) . '</span>'
                    : '') . $this->escape($concept) . '</td>' .
                '<td class="amounts"><strong>Base: ' . $this->formatPdfMoney($entry['base_amount'] ?? null) .
                '</strong><span>Descuento: ' . $this->formatPdfMoney($entry['discount_amount'] ?? null) .
                '</span><strong>Total del cargo: ' . $this->formatPdfMoney($entry['charge_amount'] ?? null) .
                '</strong></td>' .
                '<td class="date">' . $this->formatPdfDate($entry['due_on'] ?? null) . '</td>' .
                '<td class="payment"><span class="badge ' . $statusClass . '">' . $statusLabel . '</span>' .
                '<span>Fecha: ' . $this->formatPdfDate($entry['paid_on'] ?? null) . '</span>' .
                '<strong>Pago: ' . $this->formatPdfMoney($entry['amount'] ?? null) . '</strong></td>' .
                '<td class="references"><span>Folio: ' . $this->escape((string) ($entry['folio'] ?: '—')) .
                '</span><span>Movimiento: ' .
                $this->escape((string) ($entry['movement_number'] ?: '—')) .
                '</span><span>Referencia: ' .
                $this->escape((string) ($entry['payment_reference'] ?: '—')) . '</span></td>' .
                '<td class="method"><span>' .
                $this->escape((string) ($entry['payment_method'] ?: '—')) .
                '</span><span>' . (!empty($entry['receipt_file_key']) ? 'Comprobante adjunto' : 'Sin comprobante') .
                '</span></td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="7" class="empty">Sin inscripciones financieras registradas.</td></tr>';
        }

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
            @page{size:letter landscape;margin:28px 30px 42px}
            body{font-family:"DejaVu Sans",Helvetica,sans-serif;color:#1f2937;font-size:8px;line-height:1.4}
            .institution{width:100%;border-collapse:collapse;border-bottom:2px solid #1e3a5f;margin-bottom:14px}
            .institution td{padding:0 0 10px;vertical-align:middle}
            .institution .brand{width:62%;text-align:left}
            .institution .document-title{width:38%;text-align:right}
            .logo{width:58px;height:49px;vertical-align:middle;margin-right:10px}
            .brand-name{display:inline-block;vertical-align:middle}
            .brand-name strong{display:block;color:#17365d;font-size:13px;letter-spacing:.7px}
            .brand-name span{display:block;color:#526174;font-size:7px}
            .document-title strong{display:block;color:#17365d;font-size:11px;letter-spacing:.5px}
            .document-title span{display:block;margin-top:3px;color:#526174;font-size:7px}
            .section-title{margin:13px 0 7px;color:#17365d;font-size:9px;font-weight:bold;text-transform:uppercase;letter-spacing:.5px}
            .student{width:100%;border-collapse:separate;border-spacing:5px 0;margin:0 -5px 9px}
            .student td{width:33.33%;padding:8px 9px;border:1px solid #d5dde7;background:#f8fafc;vertical-align:top}
            .label{display:block;margin-bottom:3px;color:#64748b;font-size:7px;font-weight:bold;text-transform:uppercase}
            .value{color:#172033;font-size:9px;font-weight:bold;word-wrap:break-word}
            .summary{width:100%;border-collapse:separate;border-spacing:5px 0;margin:0 -5px 10px}
            .summary td{width:50%;padding:9px 11px;border:1px solid #cbd5e1;background:#f1f5f9}
            .summary .total{border-left:3px solid #1d4ed8}
            .summary .issued{border-left:3px solid #64748b}
            .summary .amount{display:block;color:#17365d;font-size:14px;font-weight:bold}
            .summary .date-value{display:block;color:#334155;font-size:10px;font-weight:bold}
            .summary .label{margin-bottom:4px}
            .history{width:100%;border-collapse:collapse;table-layout:fixed;margin-top:8px}
            .history thead{display:table-header-group}
            .history tr{page-break-inside:avoid}
            .history th,.history td{padding:6px 5px;border-bottom:1px solid #cbd5e1;text-align:left;vertical-align:top;word-wrap:break-word;overflow-wrap:break-word}
            .history th{background:#e8edf3;color:#26364b;font-size:7px;font-weight:bold;text-transform:uppercase}
            .history tbody tr:nth-child(even){background:#f8fafc}
            .history .period{width:13%}
            .history .concept{width:19%}
            .history .amounts{width:17%;text-align:right}
            .history .date{width:10%;text-align:center}
            .history .payment{width:15%}
            .history .references{width:16%}
            .history .method{width:10%}
            .history td span,.history td strong{display:block}
            .history td strong{color:#1e293b;font-size:7px}
            .history .period span,.history .amounts span,.history .payment span,.history .references span,.history .method span{margin-top:2px;color:#526174;font-size:7px}
            .history .concept .month{margin:0 0 3px;color:#526174;font-size:7px;font-weight:bold}
            .badge{display:inline-block!important;width:auto;padding:2px 6px;border:1px solid #cbd5e1;border-radius:8px;font-size:6px!important;font-weight:bold;text-transform:uppercase}
            .badge-registered{border-color:#86c99b;background:#edf8f0;color:#176b35!important}
            .badge-pending{border-color:#e5c773;background:#fff8e6;color:#805b00!important}
            .badge-cancelled{border-color:#e4a4aa;background:#fff0f1;color:#9f2532!important}
            .empty{text-align:center;color:#64748b;padding:16px!important}
            </style></head><body>' .
            '<table class="institution"><tr><td class="brand"><img class="logo" src="' . $logo .
            '" alt="CEPTRI"><span class="brand-name"><strong>TRIJAEM · CEPTRI</strong>' .
            '<span>Instituto de Justicia Administrativa · Centro de Formación y Profesionalización</span></span></td>' .
            '<td class="document-title"><strong>HISTORIAL DE PAGOS</strong>' .
            '<span>ESTADO FINANCIERO POR CUATRIMESTRE</span></td></tr></table>' .
            '<div class="section-title">Ficha del alumno</div>' .
            '<table class="student"><tr><td><span class="label">Alumno</span><span class="value">' .
            $this->escape((string) $student['nombre_completo']) .
            '</span></td><td><span class="label">Matrícula</span><span class="value">' .
            $this->escape((string) $student['matricula']) .
            '</span></td><td><span class="label">Carrera</span><span class="value">' .
            $this->escape((string) $student['carrera']) . '</span></td></tr></table>' .
            '<table class="summary"><tr><td class="total"><span class="label">Total de pagos vigentes registrados</span>' .
            '<span class="amount">$' . number_format($totalPaid, 2) .
            '</span></td><td class="issued"><span class="label">Fecha de emisión</span><span class="date-value">' .
            $this->escape($issuedAt) . '</span></td></tr></table>' .
            '<div class="section-title">Detalle financiero por cuatrimestre</div>' .
            '<table class="history"><thead><tr><th>Cuatrimestre</th><th>Mes / concepto</th>' .
            '<th>Cargo: base, descuento y total</th><th>Vencimiento</th><th>Pago registrado</th>' .
            '<th>Folio / movimiento / referencia</th><th>Método / comprobante</th></tr></thead><tbody>' .
            $rows . '</tbody></table></body></html>';
    }

    private function formatPdfMoney(mixed $amount): string
    {
        return $amount === null ? '—' : '$' . number_format((float) $amount, 2);
    }

    private function formatPdfDate(mixed $date): string
    {
        if (!is_string($date) || $date === '') {
            return '—';
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed === false ? $this->escape($date) : $parsed->format('d/m/Y');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function postString(string $name, ?string $default = null): ?string
    {
        if (!array_key_exists($name, $_POST)) {
            return $default;
        }
        $value = $_POST[$name];
        return is_string($value) ? trim($value) : null;
    }

    private function postPositiveInt(string $name): ?int
    {
        return $this->positiveInt($_POST[$name] ?? null);
    }

    private function queryString(string $name, string $default): string
    {
        if (!array_key_exists($name, $_GET)) {
            return $default;
        }
        if (!is_string($_GET[$name])) {
            $this->invalidQueryParameter($name);
        }
        return trim($_GET[$name]);
    }

    private function queryPositiveInt(string $name): ?int
    {
        if (!array_key_exists($name, $_GET)) {
            return null;
        }
        $value = $this->positiveInt($_GET[$name]);
        if ($value === null) {
            $this->invalidQueryParameter($name);
        }
        return $value;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
            return null;
        }
        $validated = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        return $validated === false ? null : $validated;
    }

    private function invalidQueryParameter(string $name): never
    {
        http_response_code(400);
        exit('El parámetro de consulta "' . $this->escape($name) . '" no es válido.');
    }

    private function executeTyped(PDOStatement $statement, array $parameters): bool
    {
        foreach ($parameters as $name => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                default => PDO::PARAM_STR,
            };
            $placeholder = is_int($name) ? $name + 1 : ':' . ltrim((string) $name, ':');
            $statement->bindValue($placeholder, $value, $type);
        }
        return $statement->execute();
    }

    private function isDuplicateKey(PDOException $exception): bool
    {
        return isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062;
    }

    private function handleFinancePersistenceFailure(
        PDOException $exception,
        string $userMessage,
        ?int $accountId
    ): void {
        error_log(sprintf(
            'SISCOL finance persistence failure (account_id=%s, SQLSTATE=%s): %s',
            $accountId === null ? 'none' : (string) $accountId,
            (string) $exception->getCode(),
            $exception->getMessage()
        ));
        $this->fail($userMessage, $accountId);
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
