CREATE TABLE IF NOT EXISTS ceptri_student_portal_accounts (
    user_id INT NOT NULL,
    student_id INT NOT NULL,
    linked_by INT NULL,
    linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_ceptri_student_portal_student (student_id),
    CONSTRAINT fk_ceptri_student_portal_user
        FOREIGN KEY (user_id) REFERENCES bee_users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_student_portal_student
        FOREIGN KEY (student_id) REFERENCES ceptri_students (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_student_portal_linked_by
        FOREIGN KEY (linked_by) REFERENCES bee_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_student_profiles (
    student_id INT NOT NULL,
    birth_date DATE NULL,
    curp VARCHAR(18) NULL,
    id_number VARCHAR(32) NULL,
    sex VARCHAR(24) NULL,
    marital_status VARCHAR(32) NULL,
    home_phone VARCHAR(20) NULL,
    work_phone VARCHAR(20) NULL,
    mobile_phone VARCHAR(20) NULL,
    address_state VARCHAR(80) NULL,
    address_municipality VARCHAR(100) NULL,
    address_neighborhood VARCHAR(120) NULL,
    address_street VARCHAR(160) NULL,
    address_exterior VARCHAR(20) NULL,
    address_interior VARCHAR(20) NULL,
    address_between_1 VARCHAR(160) NULL,
    address_between_2 VARCHAR(160) NULL,
    address_references VARCHAR(500) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id),
    CONSTRAINT fk_ceptri_student_profiles_student
        FOREIGN KEY (student_id) REFERENCES ceptri_students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_academic_grades (
    group_subject_id INT NOT NULL,
    enrollment_id INT NOT NULL,
    partial_1 DECIMAL(4,2) NULL,
    partial_2 DECIMAL(4,2) NULL,
    partial_3 DECIMAL(4,2) NULL,
    updated_by INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (group_subject_id, enrollment_id),
    CONSTRAINT fk_ceptri_academic_grades_group_subject
        FOREIGN KEY (group_subject_id) REFERENCES ceptri_academic_group_subjects (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_grades_enrollment
        FOREIGN KEY (enrollment_id) REFERENCES ceptri_student_enrollments (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_grades_updated_by
        FOREIGN KEY (updated_by) REFERENCES bee_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_academic_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_subject_id INT NOT NULL,
    enrollment_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('presente', 'retardo', 'justificada', 'falta') NOT NULL,
    observation VARCHAR(180) NULL,
    recorded_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ceptri_academic_attendance (group_subject_id, enrollment_id, attendance_date),
    KEY ix_ceptri_academic_attendance_enrollment (enrollment_id, attendance_date),
    CONSTRAINT fk_ceptri_academic_attendance_group_subject
        FOREIGN KEY (group_subject_id) REFERENCES ceptri_academic_group_subjects (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_attendance_enrollment
        FOREIGN KEY (enrollment_id) REFERENCES ceptri_student_enrollments (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_attendance_recorded_by
        FOREIGN KEY (recorded_by) REFERENCES bee_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_ceptri_academic_attendance_updated_by
        FOREIGN KEY (updated_by) REFERENCES bee_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_academic_actas (
    group_subject_id INT NOT NULL,
    status ENUM('borrador', 'enviada', 'aprobada', 'rechazada') NOT NULL DEFAULT 'borrador',
    signed_by INT NULL,
    signed_at DATETIME NULL,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    observation VARCHAR(500) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (group_subject_id),
    CONSTRAINT fk_ceptri_academic_actas_group_subject
        FOREIGN KEY (group_subject_id) REFERENCES ceptri_academic_group_subjects (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_actas_signed_by
        FOREIGN KEY (signed_by) REFERENCES bee_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_ceptri_academic_actas_reviewed_by
        FOREIGN KEY (reviewed_by) REFERENCES bee_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_academic_acta_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_subject_id INT NOT NULL,
    old_status VARCHAR(24) NULL,
    new_status VARCHAR(24) NOT NULL,
    observation VARCHAR(500) NULL,
    changed_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_ceptri_academic_acta_events_subject (group_subject_id, created_at),
    CONSTRAINT fk_ceptri_academic_acta_events_subject
        FOREIGN KEY (group_subject_id) REFERENCES ceptri_academic_group_subjects (id) ON DELETE CASCADE,
    CONSTRAINT fk_ceptri_academic_acta_events_changed_by
        FOREIGN KEY (changed_by) REFERENCES bee_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ceptri_academic_group_schedules (
    group_subject_id INT NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    room VARCHAR(80) NULL,
    PRIMARY KEY (group_subject_id, day_of_week, start_time),
    KEY ix_ceptri_academic_group_schedules_day_time (day_of_week, start_time, end_time),
    CONSTRAINT fk_ceptri_academic_group_schedules_subject
        FOREIGN KEY (group_subject_id) REFERENCES ceptri_academic_group_subjects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
