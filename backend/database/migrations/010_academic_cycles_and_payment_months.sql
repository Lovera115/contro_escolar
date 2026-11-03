ALTER TABLE ceptri_students
    MODIFY COLUMN generation_year SMALLINT UNSIGNED NOT NULL;

UPDATE ceptri_students student
LEFT JOIN (
    SELECT student_id, MIN(period_key) AS first_period
    FROM ceptri_student_enrollments
    GROUP BY student_id
) cohort ON cohort.student_id = student.id
SET student.generation_year = CASE
    WHEN cohort.first_period IS NOT NULL THEN
        CAST(LEFT(cohort.first_period, 4) AS UNSIGNED) -
        (CAST(SUBSTRING_INDEX(cohort.first_period, '-', -1) AS UNSIGNED) < 3)
    ELSE YEAR(student.created_at) - (MONTH(student.created_at) < 9)
END;

ALTER TABLE ceptri_financial_charges
    ADD COLUMN charge_month TINYINT UNSIGNED NULL AFTER concept;

UPDATE ceptri_financial_charges
SET charge_month = MONTH(due_on)
WHERE charge_month IS NULL AND due_on IS NOT NULL;

ALTER TABLE ceptri_financial_charges
    ADD INDEX ix_ceptri_financial_charges_account_month (account_id, charge_month);

ALTER TABLE ceptri_financial_payments
    ADD COLUMN payment_month TINYINT UNSIGNED NULL AFTER paid_on;

UPDATE ceptri_financial_payments
SET payment_month = MONTH(paid_on)
WHERE payment_month IS NULL;

ALTER TABLE ceptri_financial_payments
    MODIFY COLUMN payment_month TINYINT UNSIGNED NOT NULL,
    ADD INDEX ix_ceptri_financial_payments_account_month (account_id, payment_month, status);
