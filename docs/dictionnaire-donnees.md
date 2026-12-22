# Dictionnaire des données

Tous les identifiants sont des entiers non signés auto-incrémentés, sauf indication contraire. Les tables applicatives utilisent InnoDB et `utf8mb4`. Les colonnes de date sont en temps serveur UTC.

| Table | Clés / index majeurs | Rôle et champs principaux |
|---|---|---|
| `utilisateurs` | PK `id`, UNIQUE `pseudonyme`, UNIQUE `email` | Compte, `date_naissance`, `mot_de_passe`, `role`, `statut`, confirmation e-mail, dates de vie. |
| `profils` | PK/FK `utilisateur_id` | `nom_affiche`, bio, avatar, pays, thème, réception ouverte/fermée. |
| `liens_personnels` | PK `id`, UNIQUE `code`, FK utilisateur | Lien de partage révocable. Le MVP utilise aussi directement le pseudonyme public. |
| `types_verite` | PK `id`, UNIQUE `code` | Vérité douce, cachée, piquante, description, couleur, ordre et état actif. |
| `messages_anonymes` | PK `id`, index boîte, FK destinataire/expéditeur/type | Contenu, lecture, signature volontaire, favori, archive, suppression logique, dates. |
| `reponses` | PK `id`, FK message/utilisateur, index message/date | Réponses du destinataire, visibles à l’expéditeur seulement quand il dispose d’un compte lié. |
| `reactions` | PK `id`, UNIQUE message/utilisateur | Une réaction par compte et par message. |
| `blocages` | PK `id`, UNIQUE auteur/cible | Blocage d’un expéditeur disposant d’un compte. |
| `signalements` | PK `id`, FK message/signaleur, index statut/date | Motif et état de traitement. |
| `publications` | PK `id`, FK utilisateur, index fil | Publications sous le nom de l’auteur, visibilité publique ou privée et état. |
| `stories` | PK `id`, FK utilisateur, index expiration | Texte éphémère, date d’expiration. Le MVP fixe l’expiration à 24 h. |
| `identifications` | PK `id`, FK auteur/utilisateur/publication/Story, UNIQUE contenu/utilisateur | Identification par pseudonyme avec statut d’approbation ; une seule ressource (publication ou Story) par ligne. |
| `preferences_identifications` | PK/FK utilisateur | Qui peut identifier (`tout_le_monde`, `contacts`, `personne`) et validation préalable facultative. |
| `signalements_identifications` | PK `id`, UNIQUE identification/signaleur, index statut | Signalements d’identifications abusives et état de modération. |
| `conversations_epinglees` | PK utilisateur/conversation, index ordre, FK utilisateur/conversation | Épinglages persistants par utilisateur et position, synchronisés entre appareils. |
| `feature_quotas` | PK formule/fonctionnalité, FK formule | Activation et limite des identifications par publication/Story et des conversations épinglées, réglables par l’administration. |
| `vues_stories` | PK story/utilisateur | Comptabilise une vue par personne. |
| `sondages` | PK `id`, FK utilisateur | Question et expiration. |
| `options_sondages` | PK `id`, FK sondage | De 2 à 4 choix lors de la création depuis l’application. |
| `reponses_sondages` | PK `id`, UNIQUE sondage/utilisateur | Choix unique par compte et sondage. |
| `questions_journalieres` | PK `id`, index dates/état | Question et fenêtre d’activité. |
| `participations_questions` | PK `id`, UNIQUE question/utilisateur | Réponse et consentement de publication sous le nom du compte. |
| `defis` | PK `id`, index dates/état | Texte et fenêtre d’activité du défi. |
| `participations_defis` | PK `id`, UNIQUE défi/utilisateur | Inscription, état et preuve facultative. |
| `notifications` | PK `id`, index boîte et référence | Type, titre, corps, lien interne et référence métier facultative. |
| `preferences_notifications` | PK utilisateur/catégorie | Activation de chaque catégorie de notification. |
| `abonnements_notifications` | PK `id`, UNIQUE empreinte endpoint | Ancienne table d’abonnements ; non utilisée par le service Push actuel. |
| `abonnements_push` | PK `id`, UNIQUE empreinte SHA-256 endpoint | Abonnements multi-appareils VAPID. Endpoint, clé publique et clé d’authentification sont chiffrés AES-256-GCM au repos. |
| `formules_abonnement` | PK `id`, UNIQUE code | Prix mensuel/annuel administrables, devise, fonctionnalités JSON, activation. Les prix Plus restent NULL jusqu’à décision. |
| `abonnements` | PK `id`, FK utilisateur/formule, index état/expiration | Cycle, période, statut et renouvellement. |
| `transactions` | PK `id`, UNIQUE référence fournisseur, FK compte/abonnement | Montant, devise, statut et heure de confirmation serveur. |
| `factures` | PK `id`, UNIQUE numéro et transaction | Numéro et date d’émission, lien facultatif. |
| `demandes_revelation` | PK `id`, FK message/demandeur, index expiration | Statut, réponse, date de demande, date de réponse et échéance. |
| `consentements_revelation` | PK `id`, UNIQUE demande, FK expéditeur | Champs autorisés, empreinte de preuve et date. Aucun consentement automatique. |
| `roles` | PK `id`, UNIQUE code | Référentiel de rôles. |
| `permissions` | PK `id`, UNIQUE code | Référentiel de droits. |
| `utilisateurs_roles` | PK utilisateur/rôle | Attribution plusieurs-à-plusieurs. |
| `roles_permissions` | PK rôle/permission | Matrice des autorisations. Le contrôleur d’admin actuel vérifie aussi le rôle de base. |
| `sessions_utilisateur` | PK identifiant, FK utilisateur, index expiration | Registre disponible pour une persistance serveur future ; les sessions actives du MVP sont gérées par PHP. |
| `jetons_compte` | PK `id`, UNIQUE empreinte du jeton, FK utilisateur | Vérification e-mail et réinitialisation, date d’expiration et utilisation. |
| `evenements_securite` | PK `id`, index action/date et empreinte | Tentatives de connexion et de message. L’adresse est représentée par HMAC si `APP_KEY` est configurée. |
| `historiques_moderation` | PK `id`, FK modérateur/signalement | Action, raison et date d’audit. |
| `parametres_application` | PK `cle` | Paramètres globaux sans secret de fournisseur. |
| `calendriers` | PK `id`, UNIQUE `code_invitation`, FK créateur | Espace partagé de famille, amis, couple, promotion ou communauté. |
| `membres_calendriers` | PK calendrier/utilisateur | Rôle de membre et date d’adhésion à un calendrier partagé. |
| `evenements` | PK `id`, FK créateur/calendrier, index date/calendrier | Anniversaire, célébration ou sortie ; pour un anniversaire, jour et mois seulement, sans année. Les activités ont une date/heure, un lieu, un budget indicatif et une limite facultative. |
| `participations_evenements` | PK événement/utilisateur | Réponse oui, peut-être ou non à une activité. |
| `discussions_evenements` | PK `id`, FK événement/utilisateur | Messages du fil d’organisation d’une sortie. |
| `albums` | PK `id`, FK calendrier/créateur | Album partagé par les membres d’un calendrier. |
| `souvenirs_albums` | PK `id`, FK album/utilisateur | Souvenir avec titre, texte, date et lieu facultatifs ; photo JPEG/PNG/WebP privée référencée par une clé aléatoire et servie aux membres du calendrier. |
| `surprises_quotidiennes` | PK `id`, UNIQUE utilisateur/date/case | Douze cases quotidiennes par compte ; état d’ouverture et réaction conservés côté serveur. |
| `parties_jeux` | PK `id`, UNIQUE code d’invitation, FK créateur/tour courant | Salle de jeu et mode choisi. |
| `participants_jeux` | PK partie/utilisateur, UNIQUE partie/ordre | Joueurs et ordre des tours. |
| `tours_jeux` | PK `id`, FK partie/utilisateur | Consigne, réponse éventuelle, état terminé ou passé sans pénalité. |

## Règles de confidentialité

- Un `expediteur_id` nullable permet les envois sans compte et ne constitue pas une donnée visible.
- `est_signe` et `signature_expediteur` ne sont utilisés que si l’expéditeur a choisi la signature.
- Une demande de révélation n’expose pseudonyme et nom d’affichage que si la personne a accepté.
- Les adresses IP ne sont pas dans les messages. L’empreinte de limitation d’abus est stockée séparément dans `evenements_securite` et n’est jamais renvoyée au destinataire.
- Les suppressions dans la boîte sont logiques ; les comptes supprimés déclenchent les règles de clés étrangères décrites dans le schéma.
- Une identification requiert un compte actif, respecte les blocages et les préférences du destinataire. Une Story identifiée doit être visible par la personne; les Stories expirées et supprimées retirent les identifications par cascade.
- Les limites de fonctionnalités sont lues depuis `feature_quotas` côté serveur, selon la formule active (`gratuit` ou `plus`); l’interface ne constitue pas un contrôle d’accès.
