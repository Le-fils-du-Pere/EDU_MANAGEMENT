# 4. Dossier de déploiement

Version 1.1 · 29 décembre 2026 · GitHub et Railway

## 1. Environnements

| Environnement | Rôle | Composants |
| --- | --- | --- |
| Local | Développement et tests | VS Code, XAMPP ou PHP et MySQL installés, phpMyAdmin |
| GitHub | Code source et contrôles automatiques | Dépôt privé, GitHub Actions |
| Railway | Production | Service PHP et service MySQL dans le même projet |

XAMPP fournit MariaDB et non MySQL, et sa version de PHP peut différer de la production (8.5 au lieu de 8.4 sur le poste actuel). Pour éviter les surprises, installez de préférence MySQL Community et PHP 8.4 en local.

**Lancement local** : `php -S localhost:8000 -t public`. L’application ne fonctionne pas sous `http://localhost/gestion-etablissement/public/`. Pour passer par Apache, créez un hôte virtuel dont la racine est `public/` : si tout le projet est placé dans `htdocs`, Apache peut rendre `.env` téléchargeable.

Flux : branche de travail → pull request → tests → fusion dans main → déploiement automatique sur Railway.

## 2. Prérequis

- Un compte GitHub et Git installé.
- Un compte Railway avec un moyen de paiement pour une offre payante.
- VS Code, PHP, MySQL.
- Les outils clients officiels MySQL 8.4 (mysql, mysqldump) pour les sauvegardes. Ceux de XAMPP ne peuvent pas se connecter à MySQL 8.4.

## 3. Fichiers à prévoir

### composer.json

```json
{
  "require": {
    "php": "^8.4",
    "ext-pdo": "*",
    "ext-pdo_mysql": "*",
    "ext-mbstring": "*"
  }
}
```

Railway construit l’application avec Railpack, qui détecte PHP et la sert avec FrankenPHP. Aucune bibliothèque externe n’est requise. Après chaque construction, vérifiez dans le journal que la version est au moins **PHP 8.4.27**, qui corrige des failles critiques publiées en octobre 2026.

### .env.example

```
APP_ENV=local
APP_TIMEZONE=Africa/Douala
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=gestion
DB_USER=gestion_app
DB_PASSWORD=
TRUST_PROXY=0
```

Le compte MySQL ne doit pas être root. Créez-en un, limité à la base :

```sql
CREATE USER 'gestion_app'@'localhost' IDENTIFIED BY 'un-mot-de-passe-long-et-unique';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON gestion.* TO 'gestion_app'@'localhost';
```

Les données fictives se chargent avec `php bin/seed.php`, qui refuse de s’exécuter hors du mode local.

DB\_NAME est libre en local ; il doit seulement correspondre à la base créée. Le fichier .env réel figure dans .gitignore et n’est jamais envoyé sur GitHub.

### .github/workflows/ci.yml

```yaml
name: CI
on: [push, pull_request]
permissions:
  contents: read
jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@11d5960a326750d5838078e36cf38b85af677262 # v4.4.0
        with:
          persist-credentials: false
      - name: Vérifier l'absence de fichier .env versionné
        run: |
          if git ls-files --error-unmatch .env >/dev/null 2>&1; then
            echo "ERREUR : le fichier .env ne doit jamais être versionné."
            exit 1
          fi
      - name: Configurer PHP 8.4
        uses: shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a # 2.41.0
        with:
          php-version: '8.4'
          extensions: pdo, pdo_mysql, mbstring
          coverage: none
      - name: Syntaxe PHP
        run: find . -name '*.php' -print0 | xargs -0 -n1 -P4 php -l
      - name: Tests
        run: php tests/run.php
```

## 4. Publier sur GitHub

Créez un dépôt **privé** et vide, puis :

```bash
git init
git add .
git commit -m "Initialisation du projet"
git branch -M main
git remote add origin https://github.com/VOTRE_COMPTE/gestion-etablissement.git
git push -u origin main
```

Protégez la branche main (pull request et contrôles réussis obligatoires) si votre offre GitHub le permet pour un dépôt privé.

## 5. Déployer sur Railway

1. Créer un projet Railway, puis **Deploy from GitHub repo** et choisir le dépôt.
2. Dans le même projet, ajouter une base **MySQL** (bouton New). Vérifier qu’un volume est attaché.
3. Choisir pour les deux services la même région, de préférence en Europe (Amsterdam).
4. Dans le service PHP, onglet Variables, saisir les valeurs ci-dessous.
5. Dans Settings, définir la commande de pré-déploiement : `php bin/migrate.php`.
6. Définir le chemin de contrôle de santé : `/health`.
7. Activer l’attente de la CI avant déploiement (Wait for CI).
8. Dans Networking, générer un domaine public (HTTPS), puis déployer.

Le déploiement lancé à l’étape 1 échoue tant que la base, les variables et le compte MySQL ne sont pas prêts : c’est normal.

| Variable | Valeur |
| --- | --- |
| APP\_ENV | production (seule la valeur local allège les protections) |
| APP\_TIMEZONE | Africa/Douala (à adapter) |
| TRUST\_PROXY | 1, obligatoire : sans lui, tous les utilisateurs partagent l’adresse du proxy et ses limites de connexion |
| RAILPACK\_PHP\_ROOT\_DIR | /app/public |
| DB\_HOST | ${{MySQL.MYSQLHOST}} |
| DB\_PORT | ${{MySQL.MYSQLPORT}} |
| DB\_NAME | ${{MySQL.MYSQLDATABASE}} |
| DB\_USER | gestion\_app (voir ci-dessous) |
| DB\_PASSWORD | mot de passe de gestion\_app |
| ADMIN\_USERNAME | identifiant du premier administrateur |
| ADMIN\_PASSWORD | mot de passe temporaire long |

Remplacez MySQL par le nom exact du service de base s’il diffère.

**Compte MySQL limité** : avant le déploiement final, ajoutez **Public Access** au service MySQL (Settings, Networking), car la base est privée par défaut. Connectez-vous avec `mysql -h HOTE_PROXY -P PORT_PROXY -u root -p --ssl-mode=REQUIRED`, exécutez ces deux instructions (remplacez railway si la base porte un autre nom), puis retirez **Public Access**. L’application n’utilise jamais root.

```sql
CREATE USER 'gestion_app'@'%' IDENTIFIED BY 'un-mot-de-passe-long-et-unique';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON railway.* TO 'gestion_app'@'%';
```

**Premier administrateur** : bin/migrate.php applique schema.sql puis les migrations, et crée l’administrateur seulement si aucun compte n’existe. Après la première connexion et le changement de mot de passe, supprimez ADMIN\_USERNAME et ADMIN\_PASSWORD. ADMIN\_PASSWORD suit les mêmes règles que les autres mots de passe : un mot trop courant est refusé. seed.sql (données fictives) ne peut pas être importé en production par erreur : son import direct s’arrête et bin/seed.php exige le mode local.

## 6. Vérifications après déploiement

Faites ces contrôles dans l’ordre, juste après le premier déploiement.

| N° | Contrôle | Comment faire | Résultat attendu | Fait |
| --- | --- | --- | --- | --- |
| 1 | Version de PHP | Lire le journal de construction | PHP 8.4.27 ou plus récent | |
| 2 | Migrations | Lire le journal de pré-déploiement | « Migrations terminées sans erreur » et « Premier compte administrateur créé » | |
| 3 | État du site | Ouvrir `https://VOTRE_DOMAINE/health` | `{"status":"ok"}`, sans autre détail | |
| 4 | HTTPS | Ouvrir `http://VOTRE_DOMAINE/login` | Retour automatique sur `https://` | |
| 5 | Première connexion | Se connecter avec ADMIN\_USERNAME et ADMIN\_PASSWORD | Le changement de mot de passe est exigé avant tout accès | |
| 6 | Secrets de départ | Supprimer ADMIN\_USERNAME et ADMIN\_PASSWORD, puis redéployer | La connexion fonctionne avec le nouveau mot de passe | |
| 7 | Adresse IP | « Journal d’audit », ligne de votre connexion | Votre adresse IP publique, pas celle du proxy | |
| 8 | Droits | Créer un compte pédagogique, se connecter avec, ouvrir `/users` | « Accès refusé » (403) | |
| 9 | Dates | Enregistrer une présence et une tâche, puis lire le journal | Date du jour et heure locale exactes | |
| 10 | Fichiers protégés | Ouvrir `/.env` et `/composer.json` | Page introuvable (404) | |
| 11 | Téléphone | Ouvrir le tableau de bord, les présences et l’emploi du temps | Aucune page ne déborde | |
| 12 | Journaux | Lire les journaux des deux services Railway | Aucune erreur | |
| 13 | Sauvegarde | Suivre la section 7 | Un export existe et sa restauration a été essayée | |

Ne saisissez les données réelles qu’une fois les 13 contrôles réussis.

## 7. Sauvegarde et restauration

Deux sauvegardes se complètent : celle de Railway, automatique mais liée au projet, et un export conservé ailleurs.

### Sauvegarde automatique de Railway

Dans le service MySQL, onglet **Backups**, activez les trois fréquences : quotidienne (conservée 6 jours), hebdomadaire (27 jours) et mensuelle (89 jours). Vérifiez-le dans tous les cas : l’activation automatique ne concerne que les bases créées avec une offre Pro ou Enterprise. Effacer le volume (Wipe) supprime aussi ses sauvegardes.

### Export hebdomadaire conservé hors de Railway

Utilisez les outils officiels MySQL 8.4 : le `mysqldump` de XAMPP ne peut pas se connecter à MySQL 8.4.

1. Service MySQL, **Settings**, **Networking** : ajouter **Public Access**. Notez l’hôte et le port affichés.
2. Lancer la commande, sur une seule ligne :

```bash
mysqldump -h HOTE_PROXY -P PORT_PROXY -u root -p --ssl-mode=REQUIRED --single-transaction --set-gtid-purged=OFF --result-file=sauvegarde.sql railway
```

3. Ouvrir la fin du fichier : la dernière ligne doit commencer par `-- Dump completed`. Sinon, l’export est incomplet.
4. Retirer **Public Access** : la base ne doit pas rester joignable depuis Internet.
5. Chiffrer le fichier (par exemple 7-Zip avec un mot de passe), le ranger hors de l’ordinateur, puis supprimer la version non chiffrée. Il contient des données personnelles.

### Essayer la restauration en local

À faire avant la mise en service, puis chaque trimestre. Ces commandes fonctionnent aussi dans PowerShell, où `mysql < fichier.sql` est refusé.

```bash
mysql -u root -p -e "CREATE DATABASE essai_restauration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p --default-character-set=utf8mb4 essai_restauration -e "source sauvegarde.sql"
mysql -u root -p -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON essai_restauration.* TO 'gestion_app'@'localhost'"
```

Mettez ensuite `DB_NAME=essai_restauration` dans `.env` et vérifiez :

1. `php bin/migrate.php` se termine sans erreur ;
2. la connexion fonctionne avec un compte réel ;
3. le nombre de dossiers du personnel et la dernière ligne du journal d’audit correspondent à la production ;
4. les accents sont corrects.

Notez la date et la durée de l’essai, remettez l’ancienne valeur de `DB_NAME`, puis supprimez la base `essai_restauration`.

### Restaurer en production

Prévenez les utilisateurs. Tout ce qui a été saisi après la sauvegarde choisie sera perdu : faites d’abord une sauvegarde manuelle de l’état actuel.

| Situation | Méthode |
| --- | --- |
| Données effacées ou abîmées, Railway accessible | Service MySQL, **Backups** : **Restore** sur la date choisie, vérifier avec **Details**, puis **Deploy**. L’ancien volume est conservé. |
| Vérifier une sauvegarde sans toucher à la production | Menu ⋮ de la sauvegarde, **Restore into new service**. Supprimer la copie ensuite, car elle est facturée. |
| Repartir d’un export | Voir ci-dessous |

Pour repartir d’un export, avec **Public Access** activé le temps de l’opération, ajoutez `-h HOTE_PROXY -P PORT_PROXY --ssl-mode=REQUIRED` aux commandes et :

1. créer une base vide `restauration` et y charger l’export avec `source` ;
2. donner à `'gestion_app'@'%'` les droits sur `restauration.*`. Un export ne contient pas les comptes MySQL : dans un nouveau service, créez d’abord ce compte (section 5) ;
3. donner à DB\_NAME la valeur `restauration`, puis redéployer ;
4. refaire les contrôles 3, 5 (avec un compte réel), 9 et 12 de la section 6.

L’ancienne base reste intacte jusqu’à ce que vous la supprimiez.

## 8. Mises à jour et retour arrière

1. Développer sur une branche et tester en local.
2. Sauvegarder la base avant tout changement de schéma.
3. Fusionner la pull request ; Railway redéploie.
4. En cas de problème, redéployer la version précédente depuis l’historique des déploiements, ou annuler le commit avec git revert.

Un retour arrière du code ne restaure pas la base : les migrations doivent rester compatibles avec la version précédente. Les sessions PHP étant stockées dans le conteneur, un redéploiement déconnecte les utilisateurs ; déployez en dehors des heures d’activité.

## 9. Dépannage

| Symptôme | À vérifier |
| --- | --- |
| « Application failed to respond » | Journaux, port du domaine, commande de démarrage (laisser celle par défaut) |
| Erreur 404 ou fichiers exposés | RAILPACK\_PHP\_ROOT\_DIR=/app/public |
| Connexion à la base impossible | Références de variables, nom du service MySQL |
| « could not find driver » | ext-pdo\_mysql dans composer.json |
| Déconnexion immédiate ou adresse IP fausse dans le journal | TRUST\_PROXY=1 sur Railway |
| Feuille de style absente | Chemin /assets/css/style.css dans public |

## 10. Coûts, formation et mise en service

L’offre Hobby demande au moins 5 $ par mois, usage inclus, et Pro au moins 20 $. La consommation au-delà est facturée : une application et sa base actives en permanence peuvent dépasser 10 $ par mois. Fixez une alerte de dépenses, relevez l’estimation après une semaine et vérifiez les tarifs sur railway.com avant de vous engager.

| Public | Formation | Durée indicative |
| --- | --- | --- |
| Administrateur | Comptes, paramètres, sauvegardes | 3 h |
| Administratif | Personnel, présences, congés, tâches | 2 h |
| Pédagogique | Emploi du temps, plans de cours, tâches | 1 h 30 |

Mise en service : site pilote avec un département pendant deux semaines, corrections, puis généralisation.
