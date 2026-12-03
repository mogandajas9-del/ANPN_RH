# ANPN — Gestion des Agents (version PHP + MySQL)

Application PHP dynamique de gestion des agents, utilisant MySQL 8.0.16+ ou MariaDB 10.4+ et le schéma normalisé sans vues `database/schema.sql`.

## 1. Installation de la base de données

Pour une nouvelle installation, importez le schéma complet :

```bash
mysql -u root -p < database/schema.sql
```

`schema.sql` regroupe les tables principales et les modules nécessaires à l’application. Les structures organisationnelles sont stockées dans une seule table hiérarchique. La table `agents_actuels` est un cache actualisé par des déclencheurs SQL; les procédures et déclencheurs du fichier nécessitent un import via le client MySQL/MariaDB. La table `revision_systeme` sert à signaler les modifications aux autres sessions connectées.

Le schéma initialise également le Secrétariat Exécutif, les 13 parcs nationaux référencés dans le code et les situations familiales `Marié(e)`, `Célibataire` et `Divorcé(e)`.

Pour une base existante, sauvegardez-la et vérifiez sa compatibilité avec `database/schema.sql` avant déploiement.

Après import, créez au minimum les rôles `Administrateur`, `Utilisateur` et `Lecteur`, puis le premier compte administrateur avec un mot de passe haché par `password_hash()` en PHP. Les comptes ne peuvent pas se connecter tant qu’un rôle et un compte actif n’existent pas.

## 2. Configuration de la connexion

Créez un fichier `.env` à la racine du projet et renseignez les paramètres de connexion :

```dotenv
ANPN_DB_HOST=localhost
ANPN_DB_NAME=gestion_agents
ANPN_DB_USER=root
ANPN_DB_PASS=
```

Sous PowerShell, créez le fichier avec `New-Item .env -ItemType File`, puis renseignez les valeurs ci-dessus. Le fichier `.env` local n’est pas suivi par Git et n’est pas accessible depuis le navigateur. Les variables d’environnement définies par le serveur prennent priorité sur les valeurs du fichier. Pour la production, utilisez un compte MySQL dédié plutôt que `root`.

## 3. Lancer le projet

Avec le serveur intégré de PHP (pratique pour tester) :

```bash
cd anpn
php -S localhost:8000
```

Puis ouvrez `http://localhost:8000/`.
Avec WAMP/XAMPP/MAMP : placez le dossier dans `www/`/`htdocs/` et ouvrez `http://localhost/anpn/`.

## 4. Structure du projet

```
anpn/
├── app/
│   ├── Controllers/             Contrôleurs des pages et des API
│   ├── Models/                  Accès aux données et opérations métier
│   ├── Core/                    Autoload et moteur de rendu des vues
│   └── bootstrap.php            Initialisation de l’application MVC
├── public/                      Racine exposée par Apache
│   ├── index.php                Contrôleur d’authentification
│   ├── app.php                  Point d’entrée et dispatch des pages
│   ├── logout.php               Contrôleur de déconnexion
│   ├── api/                     Adaptateurs des routes JSON historiques
│   ├── assets/                  CSS, JavaScript et bibliothèques frontend
│   ├── bootstrap/               Ressources Bootstrap publiques
│   ├── images/                  Images publiques
│   └── uploads/                 Documents téléversés par l’application
├── views/                       Vues PHP rendues par les contrôleurs
├── config/                      Connexion PDO et configuration interne
├── includes/                    Helpers partagés d’authentification et d’audit
├── database/                    Schéma SQL de l’application
└── .htaccess                    Routage Apache et règles de protection
```

L’application suit un MVC natif en PHP, sans framework : les contrôleurs reçoivent les requêtes et coordonnent les traitements, les modèles portent les accès aux données et les opérations métier, et les vues présentent les pages. Les scripts de `public/api/` conservent les chemins AJAX historiques et délèguent le traitement aux contrôleurs MVC.

Le fichier `.htaccess` conserve les URLs historiques (`/anpn/app.php`, `/anpn/api/...`, `/anpn/assets/...`) tout en servant physiquement les fichiers depuis `public/`. Les dossiers internes ne sont pas accessibles directement depuis le navigateur.

## 5. Fonctionnalités dynamisées (JS + AJAX + PHP)

- **Barre latérale rétractable** : bouton en haut ("Réduire le Menu") et poignée sur le bord de la sidebar ; l'état est mémorisé (localStorage) et repliée automatiquement sur petit écran.
- **Mon profil** : chaque utilisateur connecté peut consulter son nom, son adresse e-mail et son rôle, puis changer son mot de passe en confirmant le mot de passe actuel.
- **Structures organisationnelles** : espace dédié dans le menu, avec les directions et leurs services d’un côté, et des listes séparées pour les cellules, les parcs nationaux et les agences.
- **Synchronisation inter-utilisateurs** : les données de l’onglet ouvert sont vérifiées toutes les 5 secondes; après une modification, elles s’actualisent sans recharger toute la page. Les autres onglets sont actualisés lorsqu’ils sont ouverts, et les formulaires actifs ne sont pas remplacés.
- **Gestion des Agents** : liste complète chargée en AJAX dans un tableau à défilement interne, recherche instantanée, filtres (poste/affectation/statut), ajout d'un agent via formulaire modal (écrit en base + crée sa première période d'affectation), export CSV des lignes affichées, impression.
- **Dossier de l'Agent** : toutes les informations viennent des tables de la base, dont `agents_actuels`, table de cache tenue à jour par les déclencheurs de `schema.sql`. Les onglets (Contrats, Historique de carrière, Diplômes, Coordonnées, Équipement...) chargent leur contenu en AJAX depuis `api/agent_sections.php`. Le bouton "Modifier le Dossier" ouvre un formulaire modal qui met à jour l'agent en base. Les alertes et rappels sont calculés dynamiquement à partir des données réelles (statut, congés en cours, prochaine formation).
- **Affectations** : la carte interactive du Gabon (Leaflet / OpenStreetMap, sans clé API) utilise les coordonnées présentes dans `lieux_affectation`. Le récapitulatif liste les effectifs par zone à partir de la table `agents_actuels`, avec des cartouches de synthèse (total agents, nombre de sites, site le plus pourvu, agents sans affectation). Les sites sont gérés depuis les paramètres de l'application.
  Le bouton **"Ajouter un Site"** ouvre un formulaire qui détecte automatiquement les coordonnées à partir du nom saisi (13 parcs + principales villes du Gabon reconnus), ou permet de cliquer directement sur une mini-carte pour positionner le site manuellement. Une couleur de marqueur distincte est générée automatiquement côté serveur (`api/affectation_create.php`).
- **Ajout d'un agent** : le formulaire modal permet de renseigner les coordonnées, la photo, le poste, le lieu d'affectation, le type de contrat et les documents de recrutement (PDF/JPG/PNG, 5 Mo maximum chacun). Les documents sont stockés dans `documents_agent`, avec les colonnes complémentaires définies par `schema.sql`; le dossier `public/uploads/agents/` doit être accessible en écriture par le serveur web.

## 6. Limites connues

- Les évaluations ne disposent pas d'une table dédiée dans le schéma fourni : l'onglet affiche les documents de type « Évaluation » s'il y en a.
