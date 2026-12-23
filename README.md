# SecretMe

Application sociale PHP 8.2, PDO et MySQL, réalisée à partir du dossier de projet vide et de l’interface de référence jointe.

## Lancer l’application

1. Démarrer Apache et MySQL dans WAMP.
2. Importer [`database/schema.sql`](database/schema.sql) dans phpMyAdmin.
3. Vérifier les identifiants dans [`config/database.php`](config/database.php).
4. Ouvrir `http://localhost/secretme/public/`.
5. Copier `config/mail.example.php` vers `config/mail.local.php` et renseigner le SMTP du fournisseur d’e-mail.

Le guide détaillé est dans [`docs/installation-wamp.md`](docs/installation-wamp.md).

## Fonctionnalités déjà reliées à la base

- Comptes avec pseudonyme, date de naissance, confirmation e-mail, connexion, réinitialisation du mot de passe et suppression du compte.
- Profils publics et liens personnels partageables.
- Envoi anonyme sans compte, catégories « Les 3 vérités », signature facultative et limites anti-spam.
- Boîte de réception, recherche, filtres, réponses, réactions, archivage, favoris, signalement et blocage des expéditeurs ayant un compte.
- Réponses consultables par l’expéditeur connecté qui a choisi de signer.
- Révélations soumises à SecretMe Plus et au consentement explicite de l’expéditeur.
- Questions du jour, défis, publications signées, stories de 24 heures et sondages.
- Notifications dans l’application et préférences par catégorie.
- Espace de modération avec journal des décisions.
- Interface responsive et shell PWA avec cache statique et écran hors ligne.
- Messagerie avec présence, indicateurs de saisie, accusés de réception et mises à jour temps réel par Socket.IO.
- Notifications instantanées dans l’application, avec synchronisation de reprise quand le service temps réel est coupé.
- Jeu « Action ou Vérité » en duo ou en groupe, avec catégories administrées, grilles versionnées, tours synchronisés et historique des réponses.
- Partage des profils vers WhatsApp, Facebook, Telegram et les outils natifs, avec création d’une carte verticale pour les stories.
- Stories, publications, sondages, vérités publiques, événements, calendriers, jeux et albums qui signalent leurs changements aux vues ouvertes par Socket.IO.

## Limites opérationnelles actuelles

L’initialisation et les mises à jour du schéma sont appliquées par l’application à la première requête authentifiée. Vérifie les migrations au démarrage si la base a été importée avant les dernières évolutions.

Les clés d’un prestataire de paiement et les clés VAPID ne sont pas fournies. Les prix Plus restent donc « à venir », aucun paiement n’est déclenché et les notifications Push ne sont pas envoyées. L’envoi d’e-mail dépend du serveur mail configuré dans PHP. La connexion Google et les reçus de paiement ne sont pas intégrés.

La conception et l’installation sont documentées dans [`docs/architecture.md`](docs/architecture.md), [`docs/dictionnaire-donnees.md`](docs/dictionnaire-donnees.md), le [guide WAMP](docs/installation-wamp.md) et le [guide du service temps réel](docs/temps-reel.md).

La gestion de la banque Action ou Vérité et son import CSV/XLSX sont décrits dans [`docs/action-ou-verite.md`](docs/action-ou-verite.md).
"# secretme" 














mysql://raffadmin:••••••••••••@vxw79dqg.public.db.raffusercloud.com:20480/defaultdb?ssl-mode=REQUIRED

vvdaXkfUI-boWQZ1P_3nDAiRpyeNHssv

Host
vxw79dqg.public.db.raffusercloud.com
Port
20480
Database
defaultdb
User
raffadmin