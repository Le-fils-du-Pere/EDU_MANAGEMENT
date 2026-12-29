-- Un mot de passe tapé par erreur dans le champ identifiant était écrit en clair dans le journal.
-- L'entrée, sa date et son adresse IP sont conservées ; seule la saisie est effacée.
UPDATE audit_log
SET details = 'Tentative sur un identifiant inconnu (saisie non conservée).'
WHERE action = 'login_failed' AND user_id IS NULL AND details LIKE 'Tentative sur identifiant inconnu : %';
