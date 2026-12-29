# Gestion d’établissement

Application web centralisée de pilotage d’un établissement ou centre de formation (personnel, présences, congés, tâches, matières, affectations, emplois du temps, plans de cours, notifications et rapports).

## Technologies

- HTML et CSS (sans JavaScript)
- PHP 8.4 (code compatible PHP 8.2)
- MySQL (InnoDB, `utf8mb4_unicode_ci`)
- Gestion du code : GitHub
- Hébergement cible : Railway (`RAILPACK_PHP_ROOT_DIR=/app/public`)

## Structure du projet

```text
gestion-etablissement/
  public/           Point d'entrée web (index.php) et médias (assets/css, images, videos)
  src/Core/         Configuration, PDO, routeur, vues et utilitaires
  src/Controllers/  Contrôleurs par module
  src/Models/       Modèles PDO par table
  views/            Gabarits HTML (layout.php et dossiers par module)
  database/         schema.sql, seed.sql et migrations/
  bin/              Scripts CLI (migrate.php)
  tests/            Tests en PHP pur (run.php)
  .github/workflows/ Intégration continue
```

Seul le dossier `public/` est exposé sur le web.

## État actuel — Prompt 16

- Socle PHP 8.4 MVC (Prompt 1) avec route `/health`.
- Base de données MySQL `InnoDB` `utf8mb4_unicode_ci` (Prompt 2) : `database/schema.sql`, `database/seed.sql` et `bin/migrate.php`.
- Gabarit sans JavaScript (Prompt 3) : `views/layout.php` et `public/assets/css/style.css` (menu checkbox CSS, latéral dès 900 px, impression).
- Intégration continue et tests (Prompt 4) : `.github/workflows/ci.yml` et `tests/run.php`.
- Comptes, rôles, blocage et journal d’audit (Prompt 5).
- Départements, personnel, présences et congés (Prompts 6 et 7).
- Tâches, matières, affectations, emplois du temps et plans de cours (Prompts 8 à 11).
- Notifications avec compteur et tableaux de bord par rôle (Prompt 12).
- Rapports filtrables, export CSV, version imprimable et paramètres de l’établissement (Prompt 13).
- Corrections des 17 points de l’audit de sécurité (Prompt 14).
- Cahier de recette `docs/recette.md`, essai de charge `tests/charge.php` et tests des règles métier (Prompt 15).

- Dossier de déploiement `docs/deploiement.md` et guide utilisateur `docs/guide-utilisateur.md` (Prompt 16).

**Reste à faire** : dérouler `docs/recette.md`, publier sur GitHub et Railway, puis suivre les sections 6 et 7 de `docs/deploiement.md`.

## Images et vidéo

| Fichier dans `public/assets/` | Utilisation | Source |
| --- | --- | --- |
| `images/connexion.webp` | Page de connexion, écrans larges | Photo Stan Photography, Pexels (34131094) |
| `images/equipe.webp` | Bandeau du tableau de bord | Affiche EduManager+, recadrée |
| `images/rapports.webp` | Bandeau des rapports | Photo RDNE, Pexels (7948070) |
| `images/presentation.webp` | Image d’attente de la vidéo | Extrait du spot |
| `videos/presentation.mp4` | Page « Présentation » (`/presentation`) | Spot EDU Management, réduit en 1280 × 670, sans la bande des numéros |

Pour remplacer un média, gardez le même nom, le même format et des proportions proches.

## Test en local

1. Créer la base et un compte MySQL limité à cette base (une seule fois, avec un compte administrateur de MySQL) :
   ```sql
   CREATE DATABASE gestion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'gestion_app'@'localhost' IDENTIFIED BY 'un-mot-de-passe-long-et-unique';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON gestion.* TO 'gestion_app'@'localhost';
   ```
   Puis copier `.env.example` vers `.env` et y inscrire ce compte.
2. Vérifier la syntaxe PHP et exécuter la suite de tests :
   ```bash
   find . -name '*.php' -print0 | xargs -0 -n1 php -l
   php tests/run.php
   ```
3. Appliquer le schéma deux fois pour vérifier l’idempotence :
   ```bash
   php bin/migrate.php
   php bin/migrate.php
   ```
4. (Optionnel, local uniquement) Charger les données fictives :
   ```bash
   php bin/seed.php
   ```
   Comptes : `admin.demo`, `secr.demo`, `coord.demo`, `form.demo` ; mot de passe `EtabDemo2026!`, à changer à la première connexion.
5. Démarrer le serveur intégré PHP et ouvrir `http://localhost:8000/health` :
   ```bash
   php -S localhost:8000 -t public
   ```

Les adresses de l’application commencent à la racine (`/login`) : elle ne fonctionne pas dans un sous-dossier comme `http://localhost/edu_management/public/`. Avec Apache, créez un hôte virtuel dont la racine est `public/`.

## Production

Le compte MySQL de l’application ne doit pas être `root` : créez un compte limité à la base, comme ci-dessus.

Définir `APP_ENV=production` et `TRUST_PROXY=1` sur Railway. Seule la valeur `local` active le mode local ; toute autre valeur, absente ou mal écrite, vaut production.

`TRUST_PROXY=1` est indispensable derrière Railway : sans lui, tous les utilisateurs partagent l’adresse du proxy, donc les mêmes limites de connexion.

Déploiement, contrôles, sauvegarde et restauration : `docs/deploiement.md`.
