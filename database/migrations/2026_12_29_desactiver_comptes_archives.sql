-- Désactive les comptes déjà liés à un dossier archivé avant l'ajout de la règle (EF-11).
-- Un compte ADMIN n'est touché que s'il reste un autre administrateur actif non archivé.
UPDATE users u
INNER JOIN staff s ON s.staff_id = u.staff_id
CROSS JOIN (
    SELECT COUNT(*) AS total
    FROM users a
    LEFT JOIN staff sa ON sa.staff_id = a.staff_id
    WHERE a.role = 'ADMIN' AND a.status = 'actif' AND (sa.staff_id IS NULL OR sa.status = 'actif')
) admins
SET u.status = 'inactif'
WHERE s.status = 'inactif' AND u.status = 'actif' AND (u.role <> 'ADMIN' OR admins.total > 0);
