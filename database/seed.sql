-- =============================================================================
-- Données fictives de développement local — NE JAMAIS IMPORTER EN PRODUCTION
-- À charger en local après php bin/migrate.php, avec : php bin/seed.php
-- Mot de passe local des comptes de démonstration : EtabDemo2026!
-- (hachage bcrypt généré à titre d'exemple pour le test local uniquement ;
--  must_change_password = 1 est conservé pour tester le flux EF-05.)
-- =============================================================================

SET NAMES utf8mb4;

-- Barrière : un import direct s'arrête ici avec l'erreur 1242. Utilisez php bin/seed.php, qui contrôle le mode local.
SET @barriere = (SELECT CASE WHEN @donnees_demo_locales = 1 THEN 1 ELSE (SELECT 1 UNION ALL SELECT 2) END);

-- -----------------------------------------------------------------------------
-- Paramètres de l'établissement (EF-33)
-- -----------------------------------------------------------------------------
INSERT INTO settings (setting_key, setting_value) VALUES
    ('institution_name', 'Centre de Formation Horizon (Démo locale)'),
    ('institution_address', 'Quartier Bonapriso, Douala'),
    ('institution_phone', '+237 6 00 00 00 00'),
    ('institution_email', 'contact@horizon-demo.local'),
    ('academic_year', '2026-2027')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- -----------------------------------------------------------------------------
-- Départements
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO departments (department_id, department_name) VALUES
    (1, 'Administration générale'),
    (2, 'Informatique et Réseaux'),
    (3, 'Gestion et Comptabilité'),
    (4, 'Langues et Communication');

-- -----------------------------------------------------------------------------
-- Personnel fictif
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO staff (staff_id, name, phone, email, address, position, department_id, status) VALUES
    (1, 'Claire Mbarga', '+237 6 70 10 10 01', 'claire.mbarga@horizon-demo.local', 'Rue Joss, Douala', 'Directrice', 1, 'actif'),
    (2, 'Samuel Nkeng', '+237 6 70 10 10 02', 'samuel.nkeng@horizon-demo.local', 'Akwa, Douala', 'Secrétaire administratif', 1, 'actif'),
    (3, 'Aline Fotso', '+237 6 70 10 10 03', 'aline.fotso@horizon-demo.local', 'Deido, Douala', 'Coordinatrice pédagogique', 2, 'actif'),
    (4, 'Pauline Ndongo', '+237 6 70 10 10 04', 'pauline.ndongo@horizon-demo.local', 'Makepe, Douala', 'Formatrice développement web', 2, 'actif'),
    (5, 'Eric Talla', '+237 6 70 10 10 05', 'eric.talla@horizon-demo.local', 'Logpom, Douala', 'Formateur comptabilité', 3, 'actif'),
    (6, 'Nadine Biya', '+237 6 70 10 10 06', 'nadine.biya@horizon-demo.local', 'Bonamoussadi, Douala', 'Formatrice communication', 4, 'inactif');

-- -----------------------------------------------------------------------------
-- Comptes de démonstration locale
-- À charger sur une base sans compte : si ADMIN_USERNAME a déjà créé le compte n° 1,
-- INSERT IGNORE conserve ce compte et n'ajoute pas admin.demo.
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO users (user_id, staff_id, username, email, password_hash, role, is_coordinator, status, must_change_password) VALUES
    (1, 1, 'admin.demo', 'claire.mbarga@horizon-demo.local', '$2y$10$LHNkmDncxuxhWSQseIn9ZeqHOaXyfJr2BvBuSwUBQbEBMATO9zHGC', 'ADMIN', 0, 'actif', 1),
    (2, 2, 'secr.demo', 'samuel.nkeng@horizon-demo.local', '$2y$10$LHNkmDncxuxhWSQseIn9ZeqHOaXyfJr2BvBuSwUBQbEBMATO9zHGC', 'ADMINISTRATIF', 0, 'actif', 1),
    (3, 3, 'coord.demo', 'aline.fotso@horizon-demo.local', '$2y$10$LHNkmDncxuxhWSQseIn9ZeqHOaXyfJr2BvBuSwUBQbEBMATO9zHGC', 'PEDAGOGIQUE', 1, 'actif', 1),
    (4, 4, 'form.demo', 'pauline.ndongo@horizon-demo.local', '$2y$10$LHNkmDncxuxhWSQseIn9ZeqHOaXyfJr2BvBuSwUBQbEBMATO9zHGC', 'PEDAGOGIQUE', 0, 'actif', 1);

-- -----------------------------------------------------------------------------
-- Présences récentes
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO attendance (staff_id, date, status, note, recorded_by) VALUES
    (1, '2026-12-26', 'present', NULL, 2),
    (2, '2026-12-26', 'present', NULL, 2),
    (3, '2026-12-26', 'retard', 'Arrivée à 08:20 (embouteillage)', 2),
    (4, '2026-12-26', 'present', NULL, 2),
    (5, '2026-12-26', 'excuse', 'Mission externe validée', 2);

-- -----------------------------------------------------------------------------
-- Demandes de congé
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO leave_requests (leave_id, staff_id, start_date, end_date, reason, status, decided_by, decided_at) VALUES
    (1, 5, '2027-01-12', '2027-01-16', 'Congé annuel planifié', 'approuve', 1, '2026-12-20 10:15:00'),
    (2, 4, '2027-02-03', '2027-02-05', 'Formation continue externe', 'en_attente', NULL, NULL);

-- -----------------------------------------------------------------------------
-- Tâches et historique
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO tasks (task_id, title, description, department_id, assigned_to, created_by, priority, due_date, status, progress, created_at) VALUES
    (1, 'Préparer les dossiers de rentrée de janvier', 'Vérifier les pièces administratives des nouveaux formateurs.', 1, 2, 1, 'haute', '2027-01-05', 'en_cours', 60, '2026-12-22 09:00:00'),
    (2, 'Publier le planning de la semaine 2', 'Valider l’occupation des salles B1 et B2 sans chevauchement.', 2, 3, 1, 'urgente', '2026-12-27', 'a_faire', 0, '2026-12-23 11:30:00'),
    (3, 'Actualiser le plan de cours Bases de données', 'Ajouter les exercices pratiques MySQL InnoDB.', 2, 4, 3, 'normale', '2027-01-10', 'terminee', 100, '2026-12-19 14:00:00');

INSERT IGNORE INTO task_updates (update_id, task_id, user_id, old_status, new_status, progress, comment, created_at) VALUES
    (1, 1, 2, 'a_faire', 'en_cours', 60, 'Trois dossiers sur cinq contrôlés.', '2026-12-24 16:00:00'),
    (2, 3, 4, 'en_cours', 'terminee', 100, 'Plan mis à jour et prêt pour validation.', '2026-12-25 15:20:00');

-- -----------------------------------------------------------------------------
-- Matières et affectations
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO subjects (subject_id, subject_name, department_id) VALUES
    (1, 'Bases de données MySQL', 2),
    (2, 'Développement Web PHP', 2),
    (3, 'Comptabilité générale', 3),
    (4, 'Communication professionnelle', 4);

INSERT IGNORE INTO teaching_assignments (assignment_id, staff_id, subject_id, class_label) VALUES
    (1, 4, 1, 'DEV-1A'),
    (2, 4, 2, 'DEV-1A'),
    (3, 5, 3, 'COMPTA-1B'),
    (4, 3, 1, 'RES-2A');

-- -----------------------------------------------------------------------------
-- Emplois du temps (aucun conflit)
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO timetables (timetable_id, staff_id, subject_id, class_label, day, start_time, end_time, room) VALUES
    (1, 4, 1, 'DEV-1A', 'lundi', '08:00:00', '10:00:00', 'Salle B1'),
    (2, 4, 2, 'DEV-1A', 'lundi', '10:00:00', '12:00:00', 'Salle B1'),
    (3, 5, 3, 'COMPTA-1B', 'mardi', '08:30:00', '10:30:00', 'Salle A2'),
    (4, 3, 1, 'RES-2A', 'mercredi', '14:00:00', '16:00:00', 'Labo 1');

-- -----------------------------------------------------------------------------
-- Plans de cours
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO lesson_plans (plan_id, staff_id, subject_id, topic, date, content, status, reviewed_by, review_comment) VALUES
    (1, 4, 1, 'Modélisation relationnelle et clés étrangères', '2027-01-04', 'Objectifs : comprendre 3NF, InnoDB, ON DELETE RESTRICT et écrire schema.sql.', 'soumis', NULL, NULL),
    (2, 5, 3, 'Introduction au bilan comptable', '2027-01-05', 'Actif, passif et équilibre des écritures de base.', 'valide', 3, 'Contenu clair et conforme au programme.');

-- -----------------------------------------------------------------------------
-- Notifications et journal d’audit
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO notifications (notification_id, user_id, message, link, date, read_status) VALUES
    (1, 3, 'Nouveau plan de cours soumis par Pauline Ndongo.', '/lesson-plans', '2026-12-25 15:25:00', 0),
    (2, 2, 'La tâche « Préparer les dossiers de rentrée de janvier » est à 60 %.', '/tasks/show?id=1', '2026-12-24 16:05:00', 1);

INSERT IGNORE INTO audit_log (log_id, user_id, action, entity, entity_id, details, ip, created_at) VALUES
    (1, 1, 'SEED_LOCAL', 'system', NULL, 'Chargement des données fictives pour le développement local.', '127.0.0.1', '2026-12-26 08:00:00');
