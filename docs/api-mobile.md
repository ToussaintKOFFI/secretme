# API mobile SecretMe — v1

Base URL locale exemple : `http://localhost/secretme/public/api/v1`. Le téléphone doit utiliser l’adresse joignable de l’ordinateur ou du serveur. La production exige HTTPS.

Les succès utilisent `{ "ok": true, "data": ... }`. Les erreurs utilisent `{ "ok": false, "error": { "code": "...", "message": "..." } }`. Les appels privés portent `Authorization: Bearer <jeton>` ; aucune session cookie web ni jeton CSRF n’est partagé avec le client natif.

## Routes actuellement implémentées

| Méthode | Route | Accès | Fonction |
|---|---|---|---|
| GET | `/health` | public | Version du point d’entrée API, sans accès aux données. |
| POST | `/auth/register` | public | Inscription avec les mêmes validations de compte que le site. Retourne le jeton natif et le compte créé. |
| POST | `/auth/login` | public | Connexion par adresse ou pseudonyme ; réutilise le contrôle anti-tentatives. |
| POST | `/auth/logout` | jeton | Révoque la session de cet appareil. |
| POST | `/auth/forgot-password` | public | Demande de lien de réinitialisation, réponse uniforme pour protéger l’existence du compte. |
| POST | `/auth/reset-password` | public | Réinitialisation par jeton e-mail ; révoque les sessions natives actives du compte. |
| POST | `/auth/resend-verification` | public | Renvoi de la confirmation selon le flux existant. |
| GET | `/auth/verify-email?token=…` | public | Consomme un jeton de vérification existant. |
| GET | `/me` | jeton | Compte actif et profil public de l’utilisateur connecté. |
| GET | `/me/profile` | jeton | Profil et préférences d’identification. |
| PATCH / POST | `/me/profile` | jeton | Mise à jour du profil ; `POST` accepte aussi l’avatar multipart. |
| GET | `/profiles/{pseudonyme}` | public | Profil public et catégories de secrets disponibles. |
| GET | `/home` | jeton | Compteurs et contenus du tableau de bord provenant de MySQL. |
| GET | `/inbox?filter=&q=` | jeton | Liste de secrets reçus ; filtres conservés depuis le site. |
| GET | `/inbox/{id}` | jeton | Détail d’un secret et actions disponibles. |
| POST | `/inbox/{id}/actions` | jeton | Réponse, réaction, favori, archive, suppression, signalement et blocage. |
| GET | `/sent-secrets/{id}` | jeton | Détail d’un secret envoyé par l’utilisateur. |
| POST | `/profiles/{pseudonyme}/secrets` | public ou jeton | Envoi anonyme avec catégorie, règles anti-abus et signature facultative. |
| GET | `/chat/conversations?filter=&q=` | jeton | Liste de conversations, messages récents, épingles et non-lus. |
| GET | `/chat/users?q=` | jeton | Recherche des comptes actifs sans blocage mutuel. Deux caractères minimum. |
| POST | `/chat/direct` | jeton | Création ou réouverture d’une conversation privée existante. Corps : `userId`. |
| POST | `/chat/groups` | jeton | Création d’un groupe avec `name`, `description`, `memberIds`. |
| GET | `/chat/conversations/{id}` | jeton | En-tête et membres visibles d’une conversation. |
| GET | `/chat/conversations/{id}/messages?after=` | jeton | 50 messages synchronisés ; l’ouverture marque les messages reçus comme lus. |
| POST | `/chat/conversations/{id}/messages` | jeton | Envoi confirmé de texte ou d’un média. Corps JSON ou multipart (`media`, `content`, `replyTo`, `viewOnce`, `clientRequestId`). |
| POST | `/chat/conversations/{id}/read` | jeton | Marquage serveur des messages jusqu’à `before`. |
| POST | `/chat/conversations/{id}/actions` | jeton | `pin`, `unpin`, `clear`, `hide` (direct seulement), `notifications`. |
| POST | `/chat/messages/{id}/reactions` | jeton | Réaction à un message parmi les six réactions du site. |
| GET | `/chat/media/{id}` | jeton | Média de conversation après contrôle de l’appartenance. |
| GET | `/chat/messages/{id}/open-once` | jeton | Réclamation atomique puis flux média à vue unique, une fois par destinataire. |
| GET | `/chat/realtime-token` | jeton | Jeton Socket.IO court, émis uniquement pour le compte connecté. |
| GET | `/stories` | jeton | Stories visibles selon l’audience, les contacts, les blocages et l’expiration. Renvoie les groupes et états vus. |
| GET | `/stories/{id}` | jeton | Story autorisée ; enregistre une vue pour les stories d’autrui. |
| POST | `/stories` | jeton | Publication texte/photo/vidéo de 24 h avec audience publique ou contacts. Multipart accepte `media`, `content`, `caption`, `audience`. |
| POST | `/stories/{id}/reactions` | jeton | Réaction existante de la story. Corps : `emoji`. |
| POST | `/stories/{id}/replies` | jeton | Réponse privée, enregistrée comme message lié à la story. Corps : `content`. |
| DELETE | `/stories/{id}` | jeton | Suppression par son auteur et suppression du fichier associé. |
| GET | `/stories/{id}/media` | jeton | Flux image/vidéo après validation de l’audience ; prend en charge `Range` pour les vidéos. |
| GET | `/truths` | jeton | Question du jour et réponse enregistrée de l’utilisateur. |
| POST | `/truths/answer` | jeton | Enregistre ou met à jour `questionId`, `answer`, `public`. |
| GET | `/challenges` | jeton | Défis actifs et état de participation. |
| POST | `/challenges/{id}/join` | jeton | Inscription idempotente au défi, sans création d’une seconde participation. |
| GET | `/posts` | jeton | Publications visibles (propres et publiques), avec identifications autorisées. |
| POST | `/posts` | jeton | Publication texte publique ou privée ; accepte `content`, `visibility`, `clientRequestId`. |
| DELETE | `/posts/{id}` | jeton | Suppression logique de sa publication. |
| GET | `/polls` | jeton | Sondages actifs, choix, résultats et vote de l’utilisateur. |
| POST | `/polls` | jeton | Création d’un sondage à 2–4 choix pour 7 jours, avec `clientRequestId`. |
| POST | `/polls/{id}/vote` | jeton | Vote unique sur un choix appartenant au sondage. |
| GET | `/notifications` | jeton | 50 notifications récentes ; renvoie le compte non lu puis les marque comme lues, comme le site. |
| GET | `/notification-preferences` | jeton | Préférences par catégorie, avec la valeur active par défaut. |
| PUT / PATCH / POST | `/notification-preferences` | jeton | Enregistre les catégories fournies dans `preferences`. |
| POST | `/notifications/read-all` | jeton | Marque toutes les notifications comme lues. |
| POST | `/notifications/{id}/read` | jeton | Marque une notification de ce compte comme lue. |
| GET | `/reveals` | jeton | Demandes reçues/envoyées ; les identités ne sont révélées qu’après consentement. |
| POST | `/reveals` | jeton | Demande d’accord pour un secret anonyme ; vérifie l’abonnement Plus, l’expéditeur, le plafond et les doublons. Corps : `messageId`. |
| POST | `/reveals/{id}/decision` | jeton | Accepte ou refuse une demande adressée à l’expéditeur du secret. Corps : `decision: acceptee` ou `refusee`. |
| GET | `/surprises` | jeton | Cases quotidiennes du compte ; le contenu reste masqué tant que la case est fermée. |
| POST | `/surprises/{id}/open` | jeton | Ouvre une case du jour et renvoie son contenu. |
| POST | `/surprises/{id}/reaction` | jeton | Enregistre `reaction: coeur` ou `etoile` sur une case ouverte. |
| GET | `/calendars` | jeton | Calendriers rejoints, code d’invitation et compteurs de membres/événements. |
| POST | `/calendars` | jeton | Crée un calendrier avec `name`, `type` et `description`; le créateur en devient membre. |
| POST | `/calendars/join` | jeton | Rejoint un calendrier avec `code`. |
| GET | `/calendars/{id}` | jeton | Détail réservé aux membres : dates, membres et code d’invitation. |
| POST | `/calendars/{id}/events` | jeton | Ajoute une sortie au calendrier si le rôle du membre le permet. Accepte `title`, `type`, `date`, `time`, `place`, `description`. |
| GET | `/activities` | jeton | Sorties publiques futures et réponse actuelle du compte. |
| POST | `/activities/{id}/rsvp` | jeton | Réponse publique `oui`, `peut_etre` ou `non`. |
| GET | `/games` | jeton | Nombre de questions actives par catégorie et parties ouvertes/en cours du compte. |
| POST | `/games` | jeton | Crée une partie Action ou Vérité avec `category` (`couple`, `amitie`, `mixte`) et `format` (`duel`, `groupe`). |
| POST | `/games/join` | jeton | Rejoint une salle ouverte avec `code`. |
| GET | `/games/{id}` | jeton | État de la salle accessible au membre : joueurs, grille et tours. |
| POST | `/games/{id}/actions` | jeton | Actions protégées par rôle/tour : `start`, `select_number`, `choose_type`, `repondre`, `action_faite`, `passer`, `refuser`, `terminer`. |
| GET | `/identifications` | jeton | Identifications approuvées/en attente concernant le compte, ou approbations en attente qu’il a créées. |
| POST | `/identifications/{id}/actions` | jeton | `approve`, `reject`, `remove` ou `report` selon le rôle du compte. |
| GET | `/albums` | jeton | Albums visibles par les membres et calendriers où le compte peut créer un album. |
| POST | `/albums` | jeton | Crée un album partagé avec `calendarId`, `title` et `description`. |
| GET | `/albums/{id}` | jeton | Album et souvenirs accessibles aux membres de son calendrier. |
| POST | `/albums/{id}/memories` | jeton | Ajoute `title`, `content`, `date`, `place` et une photo multipart facultative (`photo`, JPEG/PNG/WebP, 6 Mo max). |
| GET | `/albums/memories/{id}/media` | jeton | Photo privée d’un souvenir après contrôle d’appartenance au calendrier. |

Les opérations de chat et la création de stories/publications/sondages réutilisent les tables et règles web, dont les blocages, rôles, effacements locaux, réactions, reçus, identifications et notifications. Les créations natives qui acceptent `clientRequestId` enregistrent la réponse sept jours dans `api_idempotency_keys` pour qu’une reprise réseau ne crée pas de doublon. Les actions ne sont affichées comme réussies qu’après la réponse du serveur.

Pour une base web déjà créée, appliquer une fois `database/migrations/006_mobile_api.sql` avant d’activer les créations natives idempotentes (messages, stories, publications et sondages). Cette migration ne modifie pas les tables existantes.

## Sessions mobiles

Le serveur génère un jeton aléatoire de 256 bits. Il enregistre uniquement `SHA-256(jeton)` dans la table `sessions_utilisateur` existante, avec une expiration de 30 jours et des empreintes HMAC client/agent. Le jeton est conservé par l’application dans Expo SecureStore (Keychain sur iOS et stockage chiffré Android). L’expiration est glissante à l’usage ; une réinitialisation de mot de passe supprime les sessions natives existantes. Le client doit effacer son jeton sur réponse 401 et à la déconnexion.

Le centre de notifications, les révélations, les surprises quotidiennes, les calendriers/invitations/sorties, Action ou Vérité, les identifications et les albums/souvenirs sont reliés à l’API. Les notifications push natives, les autres modes de jeu, l’administration et certaines fonctions avancées de gestion restent à développer. Les autres fonctionnalités ne sont pas remplacées par des données locales ou fictives.
