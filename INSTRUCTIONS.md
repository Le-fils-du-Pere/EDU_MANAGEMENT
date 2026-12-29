# INSTRUCTIONS.md — Contexte permanent du projet

Application web de pilotage d’un établissement ou centre de formation.

## Stack et contraintes techniques

- Technologies : **HTML**, **CSS**, **PHP 8.4** (code compatible **PHP 8.2**), **MySQL** (InnoDB, `utf8mb4_unicode_ci`), **GitHub**, **Railway**.
- **Aucun JavaScript**, **aucun framework**, **aucune bibliothèque externe** dans l’application PHP.
- Interface entièrement en **français**.
- Noms des tables et colonnes strictement conformes à la section 4 du dossier de conception.

## Architecture

- Architecture **MVC légère** en trois niveaux :
  - `public/` : seul dossier exposé sur le web (`index.php`, `assets/css/style.css`).
  - `src/Core/` : configuration, base de données, routeur, authentification, CSRF, vues, utilitaires.
  - `src/Controllers/` : contrôleurs par module.
  - `src/Models/` : une classe par table principale.
  - `views/` : gabarit (`layout.php`) et sous-dossiers par module.
  - `database/` : `schema.sql`, `seed.sql`, `migrations/`.
  - `bin/` : scripts CLI (`migrate.php`).
  - `tests/` : tests unitaires en PHP pur (`run.php`).
- Cycle de requête : `public/index.php` → session / CSRF / rôle → contrôleur → modèle (PDO) → MySQL → vue HTML.
- Après chaque `POST` réussi : redirection (`Post/Redirect/Get`) avec message flash.

## Règles de sécurité obligatoires

1. **PDO avec requêtes préparées natives** (`PDO::ATTR_EMULATE_PREPARES => false`, un seul nom par paramètre nommé).
2. **Échappement systématique** de toute sortie HTML avec `e()` (`htmlspecialchars` avec `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8).
3. **Protection CSRF** sur chaque formulaire `POST` (à partir du Prompt 5).
4. **Contrôle d’accès côté serveur (RBAC)** sur chaque route et chaque enregistrement (Admin, Administratif, Pédagogique, option Coordinateur).
5. **Mots de passe** : règles et hachage dans `PasswordPolicy` (10 caractères à 72 octets, ni courant ni proche de l’identifiant).
6. **Sessions sécurisées** : cookies `HttpOnly`, `SameSite=Lax`, `Secure` en production, régénération d’ID à la connexion, expiration après 30 minutes d’inactivité ou 12 heures au total, fermeture des autres sessions après un changement de mot de passe.
7. **Journalisation sans fuite** : erreurs détaillées masquées en production (tout `APP_ENV` autre que `local`) et écrites dans les journaux serveur.
8. **Neutralisation CSV** : préfixer les cellules commençant par `=`, `+`, `-` ou `@` (exports du Prompt 13).
9. **Contrôle puis écriture sous verrou** (congés, emplois du temps, statuts de tâche) : deux requêtes simultanées ne doivent pas contourner une règle.
10. **Connexions limitées** : 5 échecs par compte et adresse IP, 30 par adresse IP, puis 15 minutes de blocage.
11. **Aucun message SQL affiché** à l’utilisateur.
12. **Action et journal ensemble** : `Database::audited()` annule l’action si elle ne peut pas être journalisée.
13. **Aucun secret versionné** : `.env` reste local et figure dans `.gitignore`.

## Discipline de développement

- Avant chaque étape, annoncer les fichiers à créer ou modifier.
- Après chaque étape, expliquer clairement comment tester.
- Ne rien ajouter qui ne soit demandé dans le prompt courant.
- Vérifier en local avec `php -l` sur chaque fichier PHP et `php tests/run.php` dès le Prompt 4.
