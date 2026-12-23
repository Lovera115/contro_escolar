-- Refuerza que las calificaciones y asistencias correspondan a una materia
-- realmente asignada al alumno, y que cargos/pagos/eventos permanezcan dentro
-- de la misma cuenta financiera.

ALTER TABLE ceptri_academic_grades
    ADD INDEX ix_grades_enrollment_subject (enrollment_id, group_subject_id),
    ADD CONSTRAINT fk_grades_student_subject
        FOREIGN KEY (enrollment_id, group_subject_id)
        REFERENCES ceptri_academic_student_subjects (enrollment_id, group_subject_id)
        ON DELETE CASCADE;

ALTER TABLE ceptri_academic_attendance
    ADD INDEX ix_attendance_enrollment_subject (enrollment_id, group_subject_id),
    ADD CONSTRAINT fk_attendance_student_subject
        FOREIGN KEY (enrollment_id, group_subject_id)
        REFERENCES ceptri_academic_student_subjects (enrollment_id, group_subject_id)
        ON DELETE CASCADE;

ALTER TABLE ceptri_financial_charges
    ADD UNIQUE KEY uq_financial_charges_account_id (account_id, id);

ALTER TABLE ceptri_financial_payments
    ADD UNIQUE KEY uq_financial_payments_account_id (account_id, id),
    DROP FOREIGN KEY fk_ceptri_financial_payments_charge,
    ADD CONSTRAINT fk_payment_charge_same_account
        FOREIGN KEY (account_id, charge_id)
        REFERENCES ceptri_financial_charges (account_id, id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT;

ALTER TABLE ceptri_financial_events
    DROP FOREIGN KEY fk_ceptri_financial_events_payment,
    ADD CONSTRAINT fk_financial_event_payment_same_account
        FOREIGN KEY (account_id, payment_id)
        REFERENCES ceptri_financial_payments (account_id, id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT;

ALTER TABLE ceptri_financial_payments
    ADD CONSTRAINT chk_financial_payment_amount_positive
        CHECK (amount > 0),
    ADD CONSTRAINT chk_financial_payment_month
        CHECK (payment_month BETWEEN 1 AND 12);

ALTER TABLE ceptri_financial_charges
    ADD CONSTRAINT chk_financial_charge_month
        CHECK (charge_month BETWEEN 1 AND 12);
