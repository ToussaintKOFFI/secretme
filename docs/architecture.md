# Architecture et modèles de données

## Architecture applicative

```text
public/                          Seul dossier destiné au document root HTTP
  index.php                      Front controller, sessions et routes
  api/v1.php                     Point d’entrée public de l’API
  assets/                        CSS, JavaScript, images et manifeste PWA
controllers/                     Actions web : authentification, profils, social…
models/                          Un modèle par contrôleur, accès aux données PDO
views/                           Gabarit partagé et vues rangées par fonctionnalité
services/                        Logique métier partagée par le site et l’API
core/                            Connexion PDO, contrôleur commun et routeur
api/                             Modules de traitement de l’API versionnée
config/                          Configuration locale de l’application
database/                        Schéma MySQL et migrations
scripts/                         Commandes CLI d’administration
storage/                         Médias privés et secrets locaux
mobile/                          Client React Native/Expo
realtime/                        Service Socket.IO
bootstrap.php                    Chargement Composer, aides et configuration
```

Les dossiers MVC reprennent le principe de séparation de Microfinance, avec des noms lisibles à la racine du projet. Chaque fonctionnalité web a son contrôleur, son modèle et son dossier de vues. Composer charge automatiquement les espaces de noms `SecretMe\Controllers`, `SecretMe\Models`, `SecretMe\Services`, `SecretMe\Core` et `SecretMe\Api`. Le routage web reste déclaré explicitement dans `public/index.php` ; chaque entrée associe une route, une méthode HTTP et une action de contrôleur. Les classes serveur restent bloquées en accès HTTP par `.htaccess`.

| Contrôleur | Modèle | Vues |
| --- | --- | --- |
| `ActivitiesController` | `ActivitiesModel` | `views/activities/` |
| `AdminController` | `AdminModel` | `views/admin/` |
| `AlbumsController` | `AlbumsModel` | `views/albums/` |
| `AuthController` | `AuthModel` | `views/auth/` |
| `ChatController` | `ChatModel` | `views/chat/` |
| `GameQuestionsController` | `GameQuestionsModel` | `views/game-questions/` |
| `GamesController` | `GamesModel` | `views/games/` |
| `HomeController` | `HomeModel` | `views/home/` |
| `IdentificationController` | `IdentificationModel` | `views/identifications/` |
| `MessageController` | `MessageModel` | `views/messages/` |
| `MomentsController` | `MomentsModel` | `views/moments/` |
| `ProfileController` | `ProfileModel` | `views/profiles/` |
| `RealtimeController` | `RealtimeModel` | Réponses JSON, sans vue HTML |
| `RevealController` | `RevealModel` | `views/reveals/` |
| `SettingsController` | `SettingsModel` | `views/settings/` |
| `SocialController` | `SocialModel` | `views/social/` |
| `StoriesController` | `StoriesModel` | `views/stories/` |
| `SurpriseController` | `SurpriseModel` | `views/surprises/` |

`BaseModel` fournit les opérations PDO préparées communes (`fetchAll`, `fetchOne`, `execute`). `MessageModel` contient déjà les lectures de boîte et de détail utilisées par le site web et l’API. Les fichiers de modèles spécifiques sont le point de rangement des futures requêtes de chaque fonctionnalité ; les règles métier propres aux requêtes HTTP restent dans les contrôleurs.

Le modèle reste en PHP/PDO/MySQL. Les vues sont séparées des contrôleurs, les requêtes utilisent des paramètres PDO et le document root conseillé est `public/`. Les sessions sont régénérées à la connexion ; les formulaires authentifiés vérifient un jeton CSRF.

## Ajouter ou modifier une page web

1. Place l’action HTTP dans `controllers/<Feature>Controller.php`, avec l’espace de noms `SecretMe\Controllers`.
2. Ajoute son modèle `models/<Feature>Model.php`, avec l’espace de noms `SecretMe\Models`. Mets les requêtes PDO de la fonctionnalité dans ce modèle ; mets les règles métier communes au site et à l’API dans `services/`.
3. Crée le gabarit dans `views/<feature>/`, puis appelle `$this->render('<feature>/<nom>')` depuis le contrôleur. Les erreurs communes se trouvent dans `views/shared/`; `views/layout.php` et `views/helpers.php` restent partagés.
4. Déclare la route dans `public/index.php` : ajoute le contrôleur autorisé à `$controllers`, puis associe le chemin à une méthode dans `$routes`.
5. Pour une route mobile/API, garde le point d’entrée dans `public/api/v1.php` et ajoute le traitement dans `api/`.

Composer charge les classes selon leur espace de noms; aucune liste manuelle de fichiers PHP n’est à maintenir. Les entrées HTTP restent limitées par les routes déclarées et les dossiers de code restent inaccessibles directement depuis le navigateur.

## MCD

```mermaid
erDiagram
    UTILISATEURS ||--|| PROFILS : possede
    UTILISATEURS ||--o{ LIENS_PERSONNELS : partage
    UTILISATEURS ||--o{ MESSAGES_ANONYMES : recoit
    UTILISATEURS o|--o{ MESSAGES_ANONYMES : expedie_si_connecte
    TYPES_VERITE ||--o{ MESSAGES_ANONYMES : classe
    MESSAGES_ANONYMES ||--o{ REPONSES : recoit
    MESSAGES_ANONYMES ||--o{ REACTIONS : recoit
    UTILISATEURS ||--o{ REACTIONS : emet
    UTILISATEURS ||--o{ SIGNALEMENTS : depose
    MESSAGES_ANONYMES ||--o{ SIGNALEMENTS : concerne
    UTILISATEURS ||--o{ BLOCAGES : bloque
    UTILISATEURS ||--o{ PUBLICATIONS : publie
    UTILISATEURS ||--o{ STORIES : publie
    UTILISATEURS ||--o{ IDENTIFICATIONS : recoit
    PUBLICATIONS ||--o{ IDENTIFICATIONS : concerne
    STORIES ||--o{ IDENTIFICATIONS : concerne
    UTILISATEURS ||--o{ CONVERSATIONS_EPINGLEES : epingle
    CONVERSATIONS ||--o{ CONVERSATIONS_EPINGLEES : concerne
    STORIES ||--o{ VUES_STORIES : recoit
    UTILISATEURS ||--o{ SONDAGES : cree
    SONDAGES ||--|{ OPTIONS_SONDAGES : propose
    SONDAGES ||--o{ REPONSES_SONDAGES : recoit
    QUESTIONS_JOURNALIERES ||--o{ PARTICIPATIONS_QUESTIONS : recoit
    DEFIS ||--o{ PARTICIPATIONS_DEFIS : accueille
    UTILISATEURS ||--o{ NOTIFICATIONS : recoit
    UTILISATEURS ||--o{ ABONNEMENTS : souscrit
    FORMULES_ABONNEMENT ||--o{ ABONNEMENTS : definit
    ABONNEMENTS ||--o{ TRANSACTIONS : regle
    TRANSACTIONS ||--o| FACTURES : justifie
    MESSAGES_ANONYMES ||--o{ DEMANDES_REVELATION : concerne
    DEMANDES_REVELATION ||--o| CONSENTEMENTS_REVELATION : autorise
    UTILISATEURS ||--o{ UTILISATEURS_ROLES : recoit
    ROLES ||--o{ UTILISATEURS_ROLES : attribue
    ROLES ||--o{ ROLES_PERMISSIONS : regroupe
    PERMISSIONS ||--o{ ROLES_PERMISSIONS : autorise
    UTILISATEURS ||--o{ CALENDRIERS : cree
    CALENDRIERS ||--o{ MEMBRES_CALENDRIERS : rassemble
    CALENDRIERS ||--o{ EVENEMENTS : planifie
    EVENEMENTS ||--o{ PARTICIPATIONS_EVENEMENTS : accueille
    EVENEMENTS ||--o{ DISCUSSIONS_EVENEMENTS : organise
    CALENDRIERS ||--o{ ALBUMS : conserve
    ALBUMS ||--o{ SOUVENIRS_ALBUMS : contient
    UTILISATEURS ||--o{ SURPRISES_QUOTIDIENNES : recoit
    PARTIES_JEUX ||--o{ PARTICIPANTS_JEUX : rassemble
    PARTIES_JEUX ||--o{ TOURS_JEUX : enregistre
```

`MESSAGES_ANONYMES.expediteur_id` est nullable. Le destinataire ne reçoit jamais d’identité technique. La signature choisie est stockée séparément. Une révélation nécessite une demande liée au message, puis un consentement daté ; aucune identité n’est dérivée d’une IP, de la géolocalisation ou du navigateur.

Les empreintes HMAC utiles à la limitation des abus sont dans `evenements_securite`, séparées des messages et non affichées dans l’interface.

## MLD — clés et relations principales

- `utilisateurs(id PK)` — comptes, date de naissance, mot de passe haché, rôle de base et état.
- `profils(utilisateur_id PK/FK → utilisateurs.id)` — relation 1:1.
- `liens_personnels(id PK, utilisateur_id FK)` — codes de partage uniques.
- `types_verite(id PK)` — référentiel des trois catégories.
- `messages_anonymes(id PK, destinataire_id FK, expediteur_id FK nullable, type_verite_id FK)`.
- `reponses(id PK, message_id FK, utilisateur_id FK)` ; `reactions(id PK, message_id FK, utilisateur_id FK, UNIQUE(message_id, utilisateur_id))`.
- `signalements(id PK, message_id FK, signaleur_id FK)` ; `blocages(id PK, utilisateur_id FK, utilisateur_bloque_id FK, UNIQUE(...))`.
- `publications(id PK, utilisateur_id FK)` ; `stories(id PK, utilisateur_id FK)` ; `vues_stories(PK(story_id, utilisateur_id))`.
- `sondages(id PK, utilisateur_id FK)` ; `options_sondages(id PK, sondage_id FK)` ; `reponses_sondages(id PK, sondage_id FK, option_id FK, utilisateur_id FK, UNIQUE(sondage_id, utilisateur_id))`.
- `questions_journalieres(id PK)` ; `participations_questions(id PK, question_id FK, utilisateur_id FK, UNIQUE(question_id, utilisateur_id))`.
- `defis(id PK)` ; `participations_defis(id PK, defi_id FK, utilisateur_id FK, UNIQUE(defi_id, utilisateur_id))`.
- `notifications(id PK, utilisateur_id FK, reference_id nullable)` ; `preferences_notifications(PK(utilisateur_id, categorie))` ; `abonnements_notifications` et `abonnements_push` contiennent les points d’abonnement Push.
- `formules_abonnement(id PK)` ; `abonnements(id PK, utilisateur_id FK, formule_id FK)` ; `transactions(id PK, utilisateur_id FK, abonnement_id FK nullable)` ; `factures(id PK, transaction_id FK UNIQUE)`.
- `demandes_revelation(id PK, message_id FK, demandeur_id FK)` ; `consentements_revelation(id PK, demande_id FK UNIQUE, utilisateur_id FK)`.
- `roles(id PK)` ; `permissions(id PK)` ; `utilisateurs_roles(PK(utilisateur_id, role_id))` ; `roles_permissions(PK(role_id, permission_id))`.
- `sessions_utilisateur(id PK, utilisateur_id FK)` ; `jetons_compte(id PK, utilisateur_id FK)` ; `evenements_securite(id PK, utilisateur_id FK nullable)` ; `historiques_moderation(id PK, administrateur_id FK, signalement_id FK nullable)` ; `parametres_application(cle PK)`.

Les types, les montants, les dates, les statuts, les contraintes et les index complets sont dans `database/schema.sql`.

## Parcours fonctionnels

1. Inscription → validation côté serveur → mot de passe haché → jeton de vérification conservé sous forme d’empreinte → e-mail de confirmation.
2. Profil public → choix de catégorie → message anonyme → limites par session, adresse empreintée et boîte destinataire → insertion PDO.
3. Réception → lecture → réponse, réaction, archivage, favori, signalement ou blocage d’un compte expéditeur.
4. Demande de révélation → formule Plus vérifiée côté serveur → demande unique avec expiration de sept jours → décision explicite par l’expéditeur → consentement auditable.
5. Modération → examen d’un signalement → retrait doux éventuel → journal de décision.

## Moments, surprises et jeux

Les calendriers de groupe utilisent `calendriers` et `membres_calendriers`, avec un code d’invitation aléatoire. Un anniversaire conserve uniquement son jour et son mois ; aucune année n’est demandée pour cette entrée. Les sorties ont une date, un lieu, un budget indicatif, une limite de participants facultative, des réponses et un fil de discussion.

Les douze cases du jour sont créées par compte et par date dans `surprises_quotidiennes`. L’ouverture est enregistrée côté serveur et les réactions sont attachées à la case. Les parties de jeu ont un code, une liste de joueurs, un tour actif et un historique de réponses ou de passes. Les albums sont rattachés à un calendrier et gardent des souvenirs datés et localisés ; les photos JPEG, PNG et WebP sont stockées hors du dossier public et servies après vérification de l’appartenance au calendrier.

La migration réexécutable `database/migrations/001_moments.sql` ajoute les tables aux bases existantes ; la connexion PDO vérifie aussi la colonne d’heure des événements avant de marquer la mise à jour comme prête.

La migration réexécutable `database/migrations/004_identifications_epinglages.sql` ajoute les identifications, les préférences et signalements, les conversations épinglées et les quotas par formule. La connexion PDO l’applique automatiquement. Les limites sont configurées depuis le panel admin et vérifiées côté serveur par `FeatureQuotaService`; la formule Plus existante fournit les quotas Premium. Les notifications d’identification réutilisent `NotificationService`, la persistance MySQL, Socket.IO et le Push disponible.

Les pseudonymes sont recherchés côté serveur sans exposer les identifiants techniques dans la saisie. Les identifications respectent les blocages, les préférences de confidentialité et l’audience des Stories. Une Story reste accessible depuis la notification uniquement tant qu’elle existe, n’a pas expiré et demeure visible pour la personne identifiée.

## Périmètre des intégrations externes

Le shell PWA et son cache statique fonctionnent. Les services Push VAPID sont reliés aux notifications de l’application ; leur activation sur un appareil demande HTTPS et l’autorisation de la personne. Aucun prestataire de paiement n’est configuré. Les détails sont décrits dans `docs/notifications-paiements.md`.
