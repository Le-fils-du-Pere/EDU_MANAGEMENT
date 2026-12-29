# Cahier de recette

Ce document sert à vérifier que l'application répond à chaque exigence de la spécification (SRS) : 34 exigences fonctionnelles (EF) et 10 non fonctionnelles (ENF).

| Date | Version testée | Testeur | Navigateur |
| --- | --- | --- | --- |
| | | | |

## Avant de commencer

1. Travaillez en local, sur une base neuve, jamais sur les données réelles : `php bin/migrate.php`, puis `php bin/seed.php`, puis `php -S localhost:8000 -t public`.
2. Ouvrez `http://localhost:8000`. Les quatre comptes ont le mot de passe `EtabDemo2026!`. À la première connexion de chacun, choisissez un mot de passe personnel et notez-le.
3. Suivez les tests **dans l'ordre** : certains réutilisent ce que les précédents ont créé.
4. Quand un test demande deux personnes en même temps, ouvrez une fenêtre de navigation privée pour la seconde.

| Dans ce document | Compte | Rôle |
| --- | --- | --- |
| Directrice | `admin.demo` | Administrateur |
| Secrétaire | `secr.demo` | Personnel administratif |
| Coordinatrice | `coord.demo` | Coordinateur pédagogique |
| Formatrice | `form.demo` (Pauline Ndongo) | Personnel pédagogique |

Dans la colonne « Résultat obtenu », écrivez **Conforme**, ou décrivez ce que vous avez vu. Les tests marqués **(technique)** demandent un accès au code ou au serveur.

## 1. Authentification et comptes

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-01 | Connexion par nom d'utilisateur ou e-mail | 1. Se connecter avec `admin.demo` et un mauvais mot de passe.<br>2. Se connecter avec `inconnu` et un mot de passe quelconque.<br>3. Se connecter avec `admin.demo` et le bon mot de passe, puis se déconnecter.<br>4. Recommencer avec `claire.mbarga@horizon-demo.local`. | 1 et 2 : même message, « Identifiants invalides ou compte indisponible », sans indiquer si le compte existe.<br>3 et 4 : connexion réussie. | |
| EF-02 | Blocage après 5 échecs consécutifs | 1. Saisir 5 fois un mauvais mot de passe pour `form.demo`.<br>2. Saisir ensuite le bon.<br>3. Directrice : ouvrir « Comptes et rôles ».<br>4. Attendre 15 minutes, puis se connecter avec `form.demo`. | 2 : refusé, avec le même message.<br>3 : la Directrice se connecte normalement et voit « Bloqué sur 1 adresse(s) IP » sur la ligne `form.demo`.<br>4 : connexion réussie. | |
| EF-03 | Déconnexion et expiration de session | 1. Se connecter, copier l'adresse d'une page, cliquer sur « Déconnexion », puis coller l'adresse.<br>2. Se connecter, ne rien faire pendant 31 minutes, puis cliquer sur un menu. | 1 : retour à la page de connexion.<br>2 : retour à la connexion avec « Votre session a expiré après 30 minutes d'inactivité ».<br>La limite de 12 heures est vérifiée par `tests/run.php`. | |
| EF-04 | Gestion des comptes par l'administrateur | 1. Directrice : « Comptes et rôles », « Nouveau compte » : `test.recette`, `test.recette@horizon-demo.local`, Personnel pédagogique, mot de passe temporaire `tulipe-camion-vert`.<br>2. En navigation privée, se connecter avec ce compte.<br>3. Directrice : « Désactiver » ce compte.<br>4. En navigation privée, actualiser la page.<br>5. Directrice : « Activer » le compte. | 1 : « Compte créé ».<br>4 : retour à la connexion avec « Votre compte n'est plus actif ».<br>5 : « Compte réactivé ». | |
| EF-05 | Changement de mot de passe obligatoire à la première connexion | 1. Se connecter avec `test.recette`.<br>2. Taper l'adresse `/tasks`.<br>3. Choisir le nouveau mot de passe `1234567890`.<br>4. Choisir `girafe-ruban-8`. | 1 et 2 : seule la page de changement s'affiche.<br>3 : refusé, « trop courant ou trop prévisible ».<br>4 : accès à l'application. | |
| EF-06 | Réinitialisation par l'administrateur | 1. Directrice : « Réinit. MDP » sur `form.demo`, mot de passe `camion-tulipe-rouge`.<br>2. Formatrice : se connecter avec ce mot de passe. | 1 : le message indique que le mot de passe est valable 72 heures.<br>2 : un nouveau mot de passe est exigé avant tout accès. | |
| EF-07 | Mise à jour de son profil | 1. Formatrice : « Mon profil », changer le téléphone et l'adresse, « Enregistrer mes coordonnées ».<br>2. « Changer mon mot de passe » : choisir un autre mot de passe. | 1 : « Vos coordonnées ont été mises à jour ». Le rôle est affiché, mais aucun champ ne permet de le modifier.<br>2 : « Votre mot de passe a été mis à jour ». | |

## 2. Personnel et départements

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-08 | Gérer les départements | Directrice, « Départements » :<br>1. Créer « Recette ».<br>2. Créer « Recette » une seconde fois.<br>3. Supprimer « Informatique et Réseaux ».<br>4. Supprimer « Recette ». | 1 : « Département créé ».<br>2 : refusé, « Un département portant ce nom existe déjà ».<br>3 : refusé, le message compte le personnel, les matières et les tâches liés.<br>4 : « Département supprimé ». | |
| EF-09 | Gérer les dossiers du personnel | Secrétaire, « Dossiers du personnel », « Nouveau dossier » :<br>1. Laisser le nom vide et enregistrer.<br>2. Saisir Jean Recette, `pauline.ndongo@horizon-demo.local`, fonction Agent, département Administration générale.<br>3. Remplacer l'e-mail par `jean.recette@horizon-demo.local`. | 1 : le formulaire n'est pas envoyé.<br>2 : refusé, « Cette adresse e-mail est déjà utilisée par un autre dossier ».<br>3 : « Dossier du personnel enregistré ». | |
| EF-10 | Rechercher et filtrer le personnel | Secrétaire :<br>1. Rechercher « ndongo ».<br>2. Réinitialiser, puis filtrer sur le département Informatique et Réseaux.<br>3. Réinitialiser, puis filtrer sur le statut inactif. | 1 : Pauline Ndongo seulement.<br>2 : Aline Fotso et Pauline Ndongo.<br>3 : Nadine Biya seulement.<br>Au-delà de 25 dossiers, la liste se divise en pages. | |
| EF-11 | Archiver un dossier sans le supprimer | 1. Secrétaire : « Présences », Administration générale, enregistrer Jean Recette présent.<br>2. Directrice : modifier le dossier de Jean Recette et lui lier le compte `test.recette`.<br>3. Secrétaire : « Archiver » ce dossier.<br>4. Directrice : ouvrir « Comptes et rôles ».<br>5. Secrétaire : « Présences », « Historique complet ». | 3 : « Dossier archivé et compte lié désactivé ».<br>4 : `test.recette` est inactif, et « Activer » est refusé tant que le dossier est archivé.<br>5 : la présence de Jean Recette est toujours là. | |

## 3. Présences et congés

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-12 | Saisir la présence | Secrétaire, « Présences » :<br>1. Aujourd'hui, Informatique et Réseaux : Aline Fotso présente, Pauline Ndongo absente, enregistrer.<br>2. Enregistrer une seconde fois sans rien changer.<br>3. Choisir la date de demain.<br>4. Charger Administration générale et chercher Samuel Nkeng (sa propre ligne).<br>5. Directrice : charger la même feuille. | 1 : 2 créations.<br>2 : 0 création, 0 correction, 2 inchangées.<br>3 : date refusée.<br>4 : ligne en lecture seule.<br>5 : la Directrice peut saisir toutes les lignes, y compris la sienne. | |
| EF-13 | Saisie groupée et correction | 1. Secrétaire : même feuille, passer Pauline Ndongo en Retard avec l'observation « Bus en panne », enregistrer.<br>2. Directrice : « Journal d'audit ». | 1 : 0 création, 1 correction, 1 inchangée.<br>2 : une ligne indique l'ancien et le nouveau statut, l'auteur, la date et l'heure. | |
| EF-14 | Déposer une demande de congé | Formatrice, « Mes congés », « Nouvelle demande » :<br>1. Du 12 au 10 mars 2027.<br>2. Du 10 au 12 mars 2027, motif « Repos ».<br>3. Du 12 au 14 mars 2027. | 1 : refusé, la fin doit suivre le début.<br>2 : demande enregistrée, « En attente ».<br>3 : refusé, la période chevauche une autre demande. | |
| EF-15 | Approuver ou refuser | 1. Secrétaire : « Congés », approuver la demande de Pauline Ndongo du 3 au 5 février 2027.<br>2. Secrétaire : déposer une demande pour soi-même et chercher « Approuver » sur cette ligne.<br>3. Formatrice : ouvrir « Notifications », puis « Mes congés ». | 1 : « Demande approuvée et notification enregistrée ».<br>2 : personne ne peut décider de sa propre demande.<br>3 : une notification annonce la décision ; la demande est « Approuvé », avec la date et le nom du décideur. | |
| EF-16 | Annuler sa demande en attente | Formatrice, « Mes congés » :<br>1. « Annuler » la demande de mars.<br>2. Chercher « Annuler » sur celle de février. | 1 : la demande passe à « Annulé ».<br>2 : pas de bouton, car la décision est prise. | |

## 4. Suivi des tâches

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-17 | Créer et attribuer une tâche | Directrice, « Tâches », « Nouvelle tâche » :<br>1. Envoyer sans titre, puis sans responsable, puis sans échéance.<br>2. Titre « Tâche de recette », responsable Pauline Ndongo, Informatique et Réseaux, priorité Haute, échéance dans 7 jours. | 1 : le formulaire n'est pas envoyé.<br>2 : « Tâche créée et attribuée avec succès », statut « À faire ». | |
| EF-18 | Cycle d'une tâche | Formatrice : ouvrir la tâche.<br>1. Lire les choix de « Transition de statut ».<br>2. Passer à « En cours ». | 1 : seul « En cours » est proposé en plus du statut actuel, ni « Validée » ni « Annulée ».<br>2 : statut « En cours ». | |
| EF-19 | Avancement et commentaires | Formatrice : avancement 50, commentaire « Moitié faite », enregistrer. | L'historique de la tâche montre 50 %, le commentaire, l'auteur, la date et l'heure. | |
| EF-20 | Validation ou renvoi | 1. Formatrice : passer la tâche à « Terminée ».<br>2. Directrice : la renvoyer en cours sans commentaire.<br>3. Recommencer avec le commentaire « À compléter ».<br>4. Formatrice : passer de nouveau à « Terminée ».<br>5. Directrice : passer à « Validée ». | 1 : avancement 100 %.<br>2 : refusé, commentaire obligatoire.<br>3 : statut « En cours ».<br>5 : statut « Validée », plus aucun changement de statut n'est proposé. | |
| EF-21 | Signaler les retards | Directrice, « Tâches » : cocher « En retard uniquement », filtrer. | « Publier le planning de la semaine 2 » apparaît avec la mention « En retard ». « Tâche de recette », validée, n'apparaît pas. | |
| EF-22 | Filtrer les tâches | 1. Directrice : filtrer tour à tour par statut, priorité, département, responsable et échéance.<br>2. Formatrice : ouvrir « Mes tâches ». | 1 : chaque liste ne contient que des tâches qui correspondent au filtre.<br>2 : seulement ses propres tâches. | |

## 5. Pédagogie

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-23 | Gérer les matières | Coordinatrice, « Matières » :<br>1. Créer « Réseaux » dans Informatique et Réseaux.<br>2. La créer une seconde fois.<br>3. Créer « Réseaux » dans Gestion et Comptabilité. | 1 et 3 : « Matière ajoutée ».<br>2 : refusé, « Cette matière existe déjà dans ce département ». | |
| EF-24 | Affecter un enseignant | Coordinatrice, « Affectations » :<br>1. Pauline Ndongo, Réseaux (Informatique et Réseaux), classe DEV-2A.<br>2. Recommencer à l'identique. | 1 : « Affectation enregistrée ».<br>2 : refusé, « Cette affectation existe déjà ». | |
| EF-25 | Planifier un créneau sans conflit | Coordinatrice, « Emplois du temps », « Planifier un créneau », lundi 09:00-11:00 :<br>1. Pauline Ndongo, Réseaux, classe DEV-2A, Salle C3.<br>2. Eric Talla, Comptabilité générale, COMPTA-1B, Salle B1.<br>3. Pauline Ndongo, Bases de données MySQL, DEV-1A, Salle B1, lundi 12:00-13:00.<br>4. Eric Talla, Bases de données MySQL, DEV-2A, Salle C3, vendredi 09:00-11:00.<br>Directrice :<br>5. Eric Talla, Bases de données MySQL, DEV-1A, Salle C3, lundi 09:00-11:00.<br>6. Refaire l'étape 4. | 1 : refusé, enseignante occupée.<br>2 : refusé, salle occupée.<br>3 : accepté, car il commence quand le précédent finit.<br>4 : refusé, « Cet enseignant n’est pas affecté à cette matière dans cette classe ».<br>5 : refusé, classe occupée. Même la Directrice ne peut pas créer de conflit.<br>6 : accepté, avec un avertissement sur l'affectation manquante.<br>Les refus 1, 2 et 5 citent le cours en conflit. | |
| EF-26 | Consulter et imprimer un emploi du temps | Coordinatrice :<br>1. « Par enseignant », cible 4 (Pauline Ndongo).<br>2. « Par classe », cible COMPTA-1B.<br>3. « Par salle », cible Labo 1.<br>4. « Version imprimable », puis aperçu avant impression. | 1 à 3 : seulement les cours demandés, rangés par jour.<br>4 : même emploi du temps, sans menu ni bouton sur la feuille. | |
| EF-27 | Créer et soumettre un plan de cours | Formatrice, « Mes plans de cours », « Nouveau plan de cours » :<br>1. Thème « Plan de recette », contenu d'au moins 10 caractères, « Enregistrer en brouillon ».<br>2. Ouvrir le plan et « Soumettre pour validation ». | 1 : statut « Brouillon ».<br>2 : statut « Soumis » ; le plan n'est plus modifiable. | |
| EF-28 | Valider ou renvoyer un plan | 1. Coordinatrice : ouvrir le plan et le « Renvoyer à corriger » sans commentaire.<br>2. Recommencer avec « Ajouter les objectifs ».<br>3. Formatrice : modifier le plan, « Enregistrer et soumettre ».<br>4. Coordinatrice : « Valider le plan ». | 1 : refusé, commentaire obligatoire.<br>2 : statut « À corriger », le commentaire est visible par la Formatrice.<br>3 : statut « Soumis ».<br>4 : statut « Validé ». | |

## 6. Notifications, rapports et administration

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| EF-29 | Notifications | 1. Formatrice : noter le compteur du menu, puis ouvrir « Notifications ».<br>2. Ouvrir une notification non lue.<br>3. « Tout marquer comme lu ». | 1 : on retrouve la tâche attribuée, la décision de congé et le plan traité.<br>2 : l'élément s'ouvre et le compteur baisse de 1.<br>3 : le compteur disparaît. | |
| EF-30 | Tableau de bord selon le rôle | Ouvrir « Tableau de bord » avec chaque compte. | Directrice et Secrétaire : effectif, départements, présences du jour, congés en attente, tâches en retard.<br>Coordinatrice et Formatrice : cours du jour, affectations, plans de cours, tâches.<br>Chaque chiffre est égal au total de la liste qu'il ouvre. | |
| EF-31 | Rapports | Directrice, « Rapports » : afficher les quatre rapports, puis changer la période et le département. | Présences, congés, tâches et charge d'enseignement s'affichent ; les lignes suivent les filtres.<br>La Secrétaire n'a pas la charge d'enseignement ; la Coordinatrice n'a ni présences ni congés. | |
| EF-32 | Export CSV et version imprimable | Directrice : afficher le rapport des présences, puis « Exporter en CSV » et « Version imprimable ». | Mêmes lignes et mêmes totaux à l'écran, dans Excel et sur la version imprimable. Les accents sont corrects. | |
| EF-33 | Nom et coordonnées de l'établissement | Directrice, « Paramètres » : changer le nom et le téléphone, enregistrer. Ouvrir une autre page, la page de connexion et un rapport imprimable. | Le nouveau nom apparaît partout ; le téléphone apparaît en pied de page et sur le rapport. | |
| EF-34 | Journal des actions sensibles | 1. Directrice, « Journal d'audit » : retrouver les actions de cette recette.<br>2. Chercher un moyen de modifier ou de supprimer une ligne.<br>3. Secrétaire : taper l'adresse `/audit`. | 1 : auteur, action, objet et date de chaque action.<br>2 : aucun.<br>3 : « Accès refusé ». | |

## 7. Exigences non fonctionnelles

| ID | Exigence | Étapes de test | Résultat attendu | Résultat obtenu |
| --- | --- | --- | --- | --- |
| ENF-01 | Mots de passe protégés | 1. « Changer mon mot de passe » : essayer `court9`, `MotDePasse1!`, puis un mot de passe contenant son nom d'utilisateur.<br>2. **(technique)** Dans la base, lire la colonne `password_hash` de la table `users`. | 1 : trois refus, chacun avec sa raison.<br>2 : des empreintes commençant par `$2y$`, aucun mot de passe lisible. | |
| ENF-02 | Requêtes préparées | 1. Secrétaire : rechercher `' OR 1=1 --` dans les dossiers du personnel.<br>2. Créer un dossier au nom de `Marie O'Neil`. | 1 : aucun dossier trouvé, aucune erreur.<br>2 : le nom est enregistré et affiché tel quel. | |
| ENF-03 | Jeton CSRF et échappement | 1. Directrice : créer une tâche intitulée `<b>Gras</b>`.<br>2. **(technique)** Avec les outils du navigateur, effacer la valeur du champ caché `csrf_token` d'un formulaire, puis l'envoyer. | 1 : le titre s'affiche avec ses balises, sans mise en gras.<br>2 : « Requête refusée », rien n'est enregistré. | |
| ENF-04 | Cookies et HTTPS **(technique)** | Sur le site en ligne :<br>1. Outils du navigateur, cookies : lire `GESTION_ETAB_SID`.<br>2. Ouvrir l'adresse en `http://`. | 1 : `Secure`, `HttpOnly` et `SameSite=Lax`.<br>2 : le site passe en `https://`. | |
| ENF-05 | Droits vérifiés par le serveur | Formatrice, taper dans la barre d'adresse : `/users`, `/audit`, `/settings`, `/reports`, `/staff/show?id=1`, `/tasks/show?id=1`. | « Accès refusé » à chaque fois. | |
| ENF-06 | Moins de 3 s pour 50 utilisateurs **(technique)** | 1. Sur un serveur de test avec les données fictives, lancer `php tests/charge.php ADRESSE form.demo`.<br>2. Ouvrir une liste de plus de 25 lignes. | 1 : les pages demandées par 50 sessions en même temps répondent toutes en moins de 3 s.<br>2 : 25 lignes par page. | |
| ENF-07 | Sauvegarde et restauration **(technique)** | Suivre la section 7 du dossier de déploiement :<br>1. Vérifier que la sauvegarde quotidienne du volume est active.<br>2. Exporter la base, l'importer dans une base vide, puis s'y connecter avec l'application. | 1 : une sauvegarde de moins de 24 h existe.<br>2 : mêmes nombres de comptes, de dossiers et de présences ; la connexion fonctionne. | |
| ENF-08 | Utilisable dès 360 px | Sur un téléphone, ou dans un navigateur réduit à 360 px : ouvrir la connexion, le tableau de bord, une liste et un formulaire. | Textes lisibles et boutons accessibles. Seuls les tableaux larges défilent de côté. Chaque champ a un libellé. | |
| ENF-09 | Code organisé et versionné **(technique)** | 1. Ouvrir le dépôt GitHub.<br>2. Ouvrir l'onglet Actions. | 1 : dossiers `src/Controllers`, `src/Models`, `views`, et aucun fichier `.env`.<br>2 : le dernier contrôle est réussi. | |
| ENF-10 | Compatibilité, sans JavaScript | 1. Dans Chrome, Firefox, Edge et Safari récents : se connecter, enregistrer une présence, ouvrir un rapport.<br>2. Désactiver JavaScript et recommencer dans l'un d'eux. | Même résultat dans chaque navigateur, avec ou sans JavaScript. | |

## Bilan

| | Nombre |
| --- | --- |
| Conformes | |
| Non conformes | |
| Non testés | |

**Décision** (acceptée, acceptée avec réserves ou refusée) :

**Date et signature** :
