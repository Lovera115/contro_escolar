ALTER TABLE ceptri_students
    ADD COLUMN generation_year SMALLINT UNSIGNED NULL AFTER estado;

UPDATE ceptri_students student
LEFT JOIN (
    SELECT student_id, MIN(period_key) AS first_period
    FROM ceptri_student_enrollments
    GROUP BY student_id
) cohort ON cohort.student_id = student.id
SET student.generation_year = COALESCE(
    CAST(LEFT(cohort.first_period, 4) AS UNSIGNED),
    YEAR(student.created_at)
)
WHERE student.generation_year IS NULL;

ALTER TABLE ceptri_students
    MODIFY COLUMN generation_year SMALLINT UNSIGNED NOT NULL;

CREATE INDEX ix_ceptri_students_generation
    ON ceptri_students (generation_year);
