# Audit et plan de migration mobile — SecretMe

État initial audité le 14 décembre 2026. Ce document décrit le projet présent avant toute modification de migration.

## 1. Audit de l’existant

### Architecture et dépendances

- Application web PHP 8.2, PDO et MySQL, structurée autour d’un routeur frontal (`public/index.php`), de contrôleurs, de vues PHP, de services et d’un modèle.
- Le serveur Node.js 20+ utilise Socket.IO et `mysql2` pour le temps réel. PHP reste propriétaire des règles métier et des écritures en base.
- Le client web est du HTML/CSS/JavaScript sans framework ; les ressources sont dans `public/assets/`.
- Le projet inclut une PWA. Son service worker met en cache les ressources statiques et sert un écran hors ligne ; il ne met pas les données métier en cache et ne met pas les actions en attente.
- Le manifeste décrit `SecretMe`, l’orientation portrait et le logo `public/assets/images/secretme-mark.svg`.
- Aucun projet React Native/Expo, aucune API REST générale et aucun répertoire de tests n’ont été trouvés. Le seul JSON natif réutilisable concerne des flux ciblés (chat, stories, identifications, notifications et jeton temps réel).
- Les dossiers Android SDK/Gradle/ADB et Xcode ne sont pas disponibles dans l’environnement courant. Le dépôt n’a pas de métadonnées Git détectables (`git status` échoue) ; les changements de migration doivent donc rester additifs et isolés.

### Authentification et sécurité

- Inscription avec pseudonyme, e-mail, nom affiché, date de naissance (16 ans minimum), mot de passe haché par `password_hash` et acceptation des conditions ; connexion par e-mail ou pseudonyme avec limitation des tentatives.
- Les pages web utilisent une session PHP HttpOnly/SameSite et un jeton CSRF ; la session est régénérée après connexion. La fermeture de session invalide aussi la présence temps réel.
- Les routes de vérification d’e-mail, de renvoi et de réinitialisation existent. Le gestionnaire d’inscription actuel ouvre la session directement et ne crée pas de jeton de vérification ; la migration devra conserver le comportement réellement en place.
- Le schéma contient `sessions_utilisateur`, mais le flux web actuel repose sur les sessions PHP. Un client natif ne doit jamais recevoir les secrets serveur ni conserver le mot de passe.
- Les fichiers de médias sont conservés hors du webroot et servis après contrôle d’accès. Les routes existantes incluent notamment avatar, média de story, média de chat, média à vue unique, avatar de groupe et photo d’album.
- Les notifications web utilisent VAPID/Web Push. Aucun flux natif APNs/FCM/Expo Push n’est configuré.

### Identité visuelle relevée

- Palette sombre prune/nocturne, texte lavande, accent violet, rose secondaire et états vert/danger ; thème clair également prévu.
- Typographies CSS `Space Grotesk` pour les titres et `DM Sans` pour le texte courant.
- Logo existant : `public/assets/images/secretme-mark.svg`. Les illustrations de villes, jeux, calendrier et surprises sont dans `public/assets/images/`.
- La migration doit reprendre ces repères et le vocabulaire de l’interface. Elle adaptera la composition aux écrans tactiles sans remplacer la marque ni introduire de contenu de démonstration.

### Correspondance fonctionnalité web → application native

| Domaine actuel | Pages/routes et comportement vérifiés | Cible mobile native | Données et services communs |
|---|---|---|---|
| Accueil et pages publiques | `home`, `about`, `help`, `terms`, `privacy`, `public-profile` ; envoi de secrets anonymes et catégories | Accueil, aide, pages légales, profil public et formulaire tactile d’envoi | `utilisateurs`, `profils`, `types_verite`, `messages_anonymes` |
| Compte et sécurité | `login`, `register`, `forgot-password`, `reset-password`, `verify-email`, `resend-verification`, `logout`, `profile`, `security`, `settings` | Écrans natifs d’inscription/connexion, liens profonds de vérification/réinitialisation, édition de profil et paramètres | mêmes comptes MySQL, `jetons_compte`, `profils`, `sessions_utilisateur` pour les jetons natifs révocables |
| Boîte de secrets anonymes | `inbox`, `message`, `message-action`, `sent-message` ; lecture, réponse, réaction, archive, favori, signalement, blocage et suppression logique | Liste, détail et actions accessibles au toucher, avec états de chargement/erreur | `messages_anonymes`, `reponses`, `reactions`, `signalements`, `blocages` |
| Révélations | `reveals`, `reveal-request`, `reveal-decision` ; demande Plus et consentement explicite de l’expéditeur | Parcours de demande/décision et affichage des seuls champs consentis | `demandes_revelation`, `consentements_revelation`, abonnement existant |
| Profils | `public-profile`, `profile`, `profile-avatar` ; bio, pays, avatar, ouverture des messages, présence et confidentialité des identifications | Profil public/privé, sélection caméra/galerie et édition | `utilisateurs`, `profils`, `preferences_identifications`, `MediaStorage` |
| Publications | `posts`, `post-action` ; texte public/privé, suppression, identifications contrôlées par préférences et quotas | Fil et composer natifs, sélection d’identifications, suppression | `publications`, `identifications`, `FeatureQuotaService`, `IdentificationService`. Le code actuel ne fournit pas de médias, commentaires, réactions ni abonnements de suivi aux publications. |
| Stories | `stories`, `story-view`, `story-media`, `story-action` ; texte/photo/vidéo, audience, identifications, vues, réactions, réponses et expiration 24 h | Rail et lecteur plein écran avec balayage, média natif, sélecteur d’audience, vues/réactions/réponse | `stories`, `story_audience_users`, `vues_stories`, `reactions_stories`, `identifications`, `StoryService`, `MediaStorage` |
| Chat | `chat`, `chat-action`, `chat-poll`, `chat-receipt`, `chat-unread`, `chat-media`, `chat-open-once`, `chat-group-avatar` ; directs/groupes, médias, réponses, édition/suppression, réactions, épingles, rôles, présence, distribution/lecture | Liste et conversation natives, galerie/caméra, clavier ajusté, gestes, état réseau et reprise temps réel | `conversations`, `conversation_participants`, `chat_messages`, reçus/réactions/vue unique, `ChatService`, Socket.IO |
| Notifications | `notifications`, `notifications-settings`, `notifications-poll`, `notifications-preview`, `push-subscription`, `push-test` ; préférences par catégorie, VAPID web et polling en premier plan | Centre de notifications et préférences ; jeton push natif et liens vers l’écran concerné | `notifications`, `preferences_notifications`, `NotificationService`; intégration native à ajouter, clés de fournisseur absentes |
| Questions et défis | `truths`, `answer-question`, `challenges`, `join-challenge` | Question du jour, réponse avec consentement de publication, liste et participation aux défis | `questions_journalieres`, `participations_questions`, `defis`, `participations_defis` |
| Sondages | `polls`, `poll-action` ; création (2–4 options), vote unique et résultats | Composer, vote tactile, résultats et erreurs de vote | `sondages`, `options_sondages`, `reponses_sondages` |
| Identifications | `identifications`, `identification-search`, `identification-action` ; suggestions, approbation/refus/retrait/signalement | Écran de mentions reçues, recherche et actions de modération/confidentialité | `identifications`, `preferences_identifications`, `signalements_identifications`, service et quotas existants |
| Calendriers et activités | `moments`, `calendar-create`, `calendar-join`, `calendar`, `calendar-rename`, `activities`, `activity`, `activity-action` ; espaces partagés, invitations, événements, réponses et discussions | Calendriers de groupe, détail d’événement, invitations, RSVP et fil associé | `calendriers`, `membres_calendriers`, `evenements`, `participations_evenements`, `discussions_evenements` |
| Albums | `albums`, `album`, `album-photo`, `album-action` ; souvenirs et photos privées accessibles aux membres du calendrier | Albums partagés, ajout depuis galerie/caméra, consultation sécurisée | `albums`, `souvenirs_albums`, `MediaStorage` |
| Jeux et surprises | `games`, `game-action` pour Action ou Vérité multi-joueur ; `surprises`, `surprise-open`, `surprise`, `surprise-react` ; `game-questions`, `game-question-action`, `game-question-import`, `game-question-renew` pour l’administration | Salons de jeu synchronisés, tours et questions ; surprises quotidiennes ; fonctions d’administration selon le rôle | `parties_jeux`, `participants_jeux`, `tours_jeux`, banque et grilles Action ou Vérité, `surprises_quotidiennes` |
| Administration et abonnement | `admin`, `admin-moderate`, `admin-feature-quotas`, `admin-identification-moderate`, `pricing`, `subscription` | Écrans d’administration réservés aux administrateurs ; page Plus avec état réel | rôles, signalements, quotas et tables d’abonnement existantes. Aucun paiement n’est configuré et aucun prix Plus n’est défini. |

### Fonctions absentes à ne pas simuler

- Le schéma et les contrôleurs ne montrent pas de graphe d’abonnés/suivis, de commentaires/réactions de publications, de partage de publications avec compteur, ni de publication photo/vidéo. Les réactions documentées concernent le chat et les stories.
- La base contient les tables d’abonnement Plus, mais aucun prestataire de paiement n’est branché et les prix sont `NULL`.
- Les notifications Push natives nécessitent encore l’enregistrement des appareils et la configuration des identifiants de distribution Android/iOS.

## 2. Direction et architecture de migration

### Choix technique

- Créer un client **React Native avec Expo** dans un répertoire `mobile/`, avec écrans et composants réellement natifs ; aucun WebView.
- Conserver le backend PHP/PDO, Node/Socket.IO, le schéma et la base MySQL actuels. La version web continuera à fonctionner sur ses routes actuelles.
- Ajouter une API JSON versionnée à côté des routes web. Les opérations natives passeront par cette API ; la logique métier existante sera appelée ou extraite au besoin au lieu d’être réimplémentée avec des règles divergentes.
- Émettre des jetons natifs opaques, révocables et expirables, conserver uniquement leur empreinte côté serveur, et stocker le jeton sur appareil dans SecureStore/Keychain. L’auth web continuera d’utiliser ses cookies et son CSRF.
- Réutiliser le relais Socket.IO pour chat/présence/notifications et ne considérer un envoi comme confirmé qu’après écriture serveur. Les actions hors ligne seront limitées aux opérations dont l’idempotence peut être garantie ; aucun succès optimiste non confirmé.

### Composition mobile

- Navigation inférieure pour les destinations fréquentes (accueil, secrets, stories, chat, profil) ; pile native pour création, détail, paramètres et fonctions secondaires.
- Reprendre palette, logo et typographies existants. Utiliser les zones de sécurité, le retour Android, le clavier natif, le partage système, la caméra et la galerie seulement dans les parcours où l’application actuelle accepte déjà ces médias.
- Respecter le réglage système de mouvement réduit, les lecteurs d’écran, le focus clavier matériel, les contrastes, la taille de texte et les états de chargement, vide, erreur et hors ligne.
- Le mode vue unique aura une protection de capture best effort propre à Android/iOS, avec indication honnête de ses limites. Aucun écran ne peut empêcher une photo prise par un autre appareil.

## 3. Étapes d’implémentation et validation

1. **Contrat API et auth native** — documenter routes, schémas d’erreur, pagination et uploads ; ajouter un point d’entrée JSON, sessions mobiles révocables, validation serveur, contrôles de rôle/permissions et tests sur une base de développement. Ne jamais exposer de secret serveur.
2. **Socle Expo** — créer les configurations Android/iOS, navigation, thème SecretMe, gestion réseau, SecureStore, client HTTP et gestion des liens profonds ; livrer d’abord l’authentification réelle et le profil.
3. **Parité métier par lots** — secrets et révélations ; publications/questions/sondages/défis/identifications ; stories ; chat et vue unique ; notifications ; calendriers/activités/albums ; jeux/surprises ; administration et abonnement. Chaque écran doit appeler une route réelle et préserver les règles serveur existantes.
4. **Capacités natives et mode dégradé** — appareils photo/galerie, partage, autorisations, push natif, Socket.IO, reconnexion, cache non sensible, outbox idempotente avec accusé de synchronisation.
5. **Validation et livraison** — tests API/web de non-régression, parcours sur petits/grands écrans, accessibilité, tests Android/iOS physiques, mesure démarrage/performance, documentation de configuration et compilation, puis générations APK/AAB et archive iOS via un environnement de build compatible.

## 4. Limites de validation dans cet environnement

Le poste actuel dispose de PHP, Node/npm, Composer et Java, mais pas d’Android SDK/ADB/Gradle ni de Xcode. Aucun appareil physique, identifiant Expo/EAS, clé FCM, certificat APNs ou compte de distribution n’est disponible dans le projet. Le code source et les configurations peuvent être préparés ici ; la compilation Android locale, les essais sur téléphone et la signature App Store ne peuvent pas être attestés sans ces outils et identifiants. Il faudra aussi un serveur HTTPS joignable par les téléphones pour valider le backend mobile.

## 5. Skills consultés

- `redesign-existing-projects` : audit du style existant, changements ciblés, continuité de fonctionnalité et respect de la pile.
- `frontend-design` : direction visuelle spécifique au produit, accessibilité, motion réduit et revue critique.
- Aucun Skill React Native/Expo n’est présent dans le catalogue fourni ; aucune capacité de ce type n’est revendiquée.

## 6. État du code de migration

La première tranche est additive : `public/api/v1.php` sert le contrat JSON versionné et les routes web continuent de fonctionner. L’application native dispose de l’authentification, du profil, de l’accueil et de sa navigation complète, de la boîte de secrets et de l’envoi public, plus le chat natif (privé/groupe, texte et média, réactions, reçus, vue unique, recherche et temps réel), les stories (création texte/photo/vidéo, audiences publique/contacts, vues, réactions et réponses), la communauté (publications texte, question du jour, défis et sondages), les surprises quotidiennes, les paramètres et identifications, les calendriers et invitations, les sorties avec réponses RSVP, les salles Action ou Vérité et les albums/souvenirs avec photos privées. Ces domaines réutilisent les tables/services existants. La migration `006_mobile_api.sql` ajoute seulement une clé d’idempotence pour éviter les doublons lorsqu’un envoi ou une création a été enregistré mais que la réponse réseau a été perdue. Les notifications système APNs/FCM/Expo restent à connecter.

L’objectif de parité complète n’est donc pas atteint : les modes de jeu supplémentaires, l’administration, l’abonnement, les thèmes/traductions supplémentaires et les notifications push natives restent à faire. Le poste n’a pas de serveur MySQL disponible : les appels réels aux données et les scénarios de bout en bout ne sont pas vérifiés. Le bundle JavaScript Android est exporté, mais aucun APK/AAB n’a été compilé et aucune installation iOS ne peut être testée dans cet environnement.
