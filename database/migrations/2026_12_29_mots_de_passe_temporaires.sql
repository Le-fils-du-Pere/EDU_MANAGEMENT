-- Date limite des mots de passe temporaires (EF-05, EF-06). NULL : pas de limite.
ALTER TABLE users ADD COLUMN temp_password_expires_at DATETIME DEFAULT NULL AFTER must_change_password;

-- Les comptes déjà en attente reçoivent 72 heures, sauf les administrateurs, pour ne bloquer personne.
UPDATE users
SET temp_password_expires_at = NOW() + INTERVAL 72 HOUR
WHERE must_change_password = 1 AND role <> 'ADMIN';
