-- =============================================================================
-- Schéma relationnel — Application de pilotage d’établissement
-- Conforme à la section 4 du dossier de conception technique (v1.0)
-- Moteur : InnoDB | Encodage : utf8mb4 / utf8mb4_unicode_ci
-- Intégrité : ON DELETE RESTRICT (archivage logique privilégié)
-- =============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- -----------------------------------------------------------------------------
-- 1. Départements
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS departments (
    department_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_name VARCHAR(120) NOT NULL,
    PRIMARY KEY (department_id),
    UNIQUE KEY uq_departments_name (department_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Dossiers du personnel
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS staff (
    staff_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    email VARCHAR(190) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    position VARCHAR(120) NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    status ENUM('actif', 'inactif') NOT NULL DEFAULT 'actif',
    PRIMARY KEY (staff_id),
    UNIQUE KEY uq_staff_email (email),
    KEY idx_staff_department_status (department_id, status),
    CONSTRAINT fk_staff_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Comptes utilisateurs et droits (RBAC)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED DEFAULT NULL,
    username VARCHAR(80) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('ADMIN', 'ADMINISTRATIF', 'PEDAGOGIQUE') NOT NULL,
    is_coordinator TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('actif', 'inactif') NOT NULL DEFAULT 'actif',
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME DEFAULT NULL,
    last_login_at DATETIME DEFAULT NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_staff_id (staff_id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    CONSTRAINT fk_users_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Présences quotidiennes
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS attendance (
    attendance_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    status ENUM('present', 'absent', 'retard', 'excuse') NOT NULL,
    note VARCHAR(255) DEFAULT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    PRIMARY KEY (attendance_id),
    UNIQUE KEY uq_attendance_staff_date (staff_id, date),
    KEY idx_attendance_date (date),
    CONSTRAINT fk_attendance_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_attendance_recorded_by
        FOREIGN KEY (recorded_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. Demandes de congé
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS leave_requests (
    leave_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('en_attente', 'approuve', 'refuse', 'annule') NOT NULL DEFAULT 'en_attente',
    decided_by INT UNSIGNED DEFAULT NULL,
    decided_at DATETIME DEFAULT NULL,
    PRIMARY KEY (leave_id),
    KEY idx_leave_staff_dates (staff_id, start_date, end_date),
    KEY idx_leave_status (status),
    CONSTRAINT chk_leave_dates CHECK (end_date >= start_date),
    CONSTRAINT fk_leave_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_leave_decided_by
        FOREIGN KEY (decided_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. Tâches administratives et pédagogiques
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tasks (
    task_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    description TEXT DEFAULT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    assigned_to INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    priority ENUM('basse', 'normale', 'haute', 'urgente') NOT NULL DEFAULT 'normale',
    due_date DATE NOT NULL,
    status ENUM('a_faire', 'en_cours', 'terminee', 'validee', 'annulee') NOT NULL DEFAULT 'a_faire',
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (task_id),
    KEY idx_tasks_assigned_status (assigned_to, status),
    KEY idx_tasks_due_date (due_date),
    KEY idx_tasks_department (department_id),
    CONSTRAINT chk_tasks_progress CHECK (progress <= 100),
    CONSTRAINT fk_tasks_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tasks_assigned_to
        FOREIGN KEY (assigned_to) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tasks_created_by
        FOREIGN KEY (created_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. Historique et commentaires des tâches
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS task_updates (
    update_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    old_status ENUM('a_faire', 'en_cours', 'terminee', 'validee', 'annulee') NOT NULL,
    new_status ENUM('a_faire', 'en_cours', 'terminee', 'validee', 'annulee') NOT NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    comment TEXT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (update_id),
    KEY idx_task_updates_task (task_id, created_at),
    CONSTRAINT chk_task_updates_progress CHECK (progress <= 100),
    CONSTRAINT fk_task_updates_task
        FOREIGN KEY (task_id) REFERENCES tasks (task_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_task_updates_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Matières par département
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS subjects (
    subject_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject_name VARCHAR(150) NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (subject_id),
    UNIQUE KEY uq_subjects_dept_name (department_id, subject_name),
    CONSTRAINT fk_subjects_department
        FOREIGN KEY (department_id) REFERENCES departments (department_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. Affectations d’enseignement
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS teaching_assignments (
    assignment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    class_label VARCHAR(80) NOT NULL,
    PRIMARY KEY (assignment_id),
    UNIQUE KEY uq_assignments_staff_subject_class (staff_id, subject_id, class_label),
    CONSTRAINT fk_assignments_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_subject
        FOREIGN KEY (subject_id) REFERENCES subjects (subject_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. Emplois du temps (créneaux sans conflit)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS timetables (
    timetable_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    class_label VARCHAR(80) NOT NULL,
    day ENUM('lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    room VARCHAR(80) NOT NULL,
    PRIMARY KEY (timetable_id),
    KEY idx_timetables_day_start (day, start_time),
    KEY idx_timetables_staff_day (staff_id, day),
    KEY idx_timetables_room_day (room, day),
    KEY idx_timetables_class_day (class_label, day),
    CONSTRAINT chk_timetables_hours CHECK (end_time > start_time),
    CONSTRAINT fk_timetables_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_timetables_subject
        FOREIGN KEY (subject_id) REFERENCES subjects (subject_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. Plans de cours
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS lesson_plans (
    plan_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    topic VARCHAR(200) NOT NULL,
    date DATE NOT NULL,
    content TEXT NOT NULL,
    status ENUM('brouillon', 'soumis', 'valide', 'a_corriger') NOT NULL DEFAULT 'brouillon',
    reviewed_by INT UNSIGNED DEFAULT NULL,
    review_comment TEXT DEFAULT NULL,
    PRIMARY KEY (plan_id),
    KEY idx_lesson_plans_staff_status (staff_id, status),
    KEY idx_lesson_plans_subject (subject_id),
    CONSTRAINT fk_lesson_plans_staff
        FOREIGN KEY (staff_id) REFERENCES staff (staff_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_lesson_plans_subject
        FOREIGN KEY (subject_id) REFERENCES subjects (subject_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_lesson_plans_reviewed_by
        FOREIGN KEY (reviewed_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 12. Notifications internes
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    message VARCHAR(255) NOT NULL,
    link VARCHAR(255) DEFAULT NULL,
    date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_status TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user_read (user_id, read_status),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 13. Journal des actions sensibles (lecture seule côté application)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_log (
    log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    entity VARCHAR(80) NOT NULL,
    entity_id INT UNSIGNED DEFAULT NULL,
    details TEXT DEFAULT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_audit_entity (entity, entity_id),
    KEY idx_audit_created_at (created_at),
    CONSTRAINT fk_audit_log_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 14. Paramètres de l’établissement
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT DEFAULT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 15. Limitation des tentatives de connexion (EF-02)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_throttle (
    throttle_key CHAR(64) NOT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (throttle_key),
    KEY idx_login_throttle_expires (expires_at),
    KEY idx_login_throttle_user (user_id),
    CONSTRAINT fk_login_throttle_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Table technique de suivi des migrations (idempotence bin/migrate.php)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS schema_migrations (
    filename VARCHAR(255) NOT NULL,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
