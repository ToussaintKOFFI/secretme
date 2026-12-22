-- SecretMe — MySQL 8.0+ / MariaDB 10.6+
-- Importer une fois dans phpMyAdmin. Les informations de connexion restent dans config/database.php.
USE secretme;

-- Le script ne supprime aucune donnée. L'import est prévu sur une base neuve.
CREATE TABLE utilisateurs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pseudonyme VARCHAR(32) NOT NULL UNIQUE,
  email VARCHAR(190) NOT NULL UNIQUE,
  date_naissance DATE NOT NULL,
  mot_de_passe VARCHAR(255) NOT NULL,
  role ENUM('utilisateur','moderateur','administrateur') NOT NULL DEFAULT 'utilisateur',
  statut ENUM('actif','suspendu','supprime') NOT NULL DEFAULT 'actif',
  email_verifie_le DATETIME NULL,
  derniere_connexion_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  supprime_le DATETIME NULL,
  INDEX idx_utilisateurs_statut (statut), INDEX idx_utilisateurs_cree (cree_le)
) ENGINE=InnoDB;

CREATE TABLE profils (
  utilisateur_id BIGINT UNSIGNED PRIMARY KEY,
  nom_affiche VARCHAR(80) NOT NULL,
  biographie VARCHAR(280) NULL,
  avatar VARCHAR(500) NULL,
    avatar_mime VARCHAR(100) NULL,
  pays VARCHAR(80) NULL,
  theme VARCHAR(32) NOT NULL DEFAULT 'nuit',
  messages_ouverts TINYINT(1) NOT NULL DEFAULT 1,
  presence_visible TINYINT(1) NOT NULL DEFAULT 1,
  derniere_activite_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_profils_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE liens_personnels (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  code CHAR(12) NOT NULL UNIQUE,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_liens_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_liens_utilisateur (utilisateur_id, actif)
) ENGINE=InnoDB;

CREATE TABLE types_verite (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  nom VARCHAR(60) NOT NULL,
  description VARCHAR(200) NOT NULL,
  couleur CHAR(7) NOT NULL DEFAULT '#A757FF',
  ordre TINYINT UNSIGNED NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE messages_anonymes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  destinataire_id BIGINT UNSIGNED NOT NULL,
  expediteur_id BIGINT UNSIGNED NULL COMMENT 'Compte de l’expéditeur seulement s’il est connecté au moment de l’envoi.',
  type_verite_id TINYINT UNSIGNED NOT NULL,
  contenu VARCHAR(1000) NOT NULL,
  statut_lecture ENUM('non_lu','lu') NOT NULL DEFAULT 'non_lu',
  est_signe TINYINT(1) NOT NULL DEFAULT 0,
  signature_expediteur VARCHAR(80) NULL COMMENT 'Affichée seulement si l’expéditeur a choisi de signer.',
  est_favori TINYINT(1) NOT NULL DEFAULT 0,
  est_archive TINYINT(1) NOT NULL DEFAULT 0,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  lu_le DATETIME NULL,
  supprime_le DATETIME NULL,
  CONSTRAINT fk_messages_destinataire FOREIGN KEY (destinataire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_expediteur FOREIGN KEY (expediteur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_messages_type FOREIGN KEY (type_verite_id) REFERENCES types_verite(id),
  INDEX idx_messages_boite (destinataire_id, est_archive, supprime_le, cree_le),
  INDEX idx_messages_nonlus (destinataire_id, statut_lecture, cree_le),
  INDEX idx_messages_expediteur (expediteur_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE reponses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  contenu VARCHAR(1000) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reponses_message FOREIGN KEY (message_id) REFERENCES messages_anonymes(id) ON DELETE CASCADE,
  CONSTRAINT fk_reponses_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_reponses_message (message_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE reactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL DEFAULT '💜',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reaction_utilisateur (message_id, utilisateur_id),
  CONSTRAINT fk_reactions_message FOREIGN KEY (message_id) REFERENCES messages_anonymes(id) ON DELETE CASCADE,
  CONSTRAINT fk_reactions_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE blocages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL COMMENT 'Personne qui bloque.',
  utilisateur_bloque_id BIGINT UNSIGNED NOT NULL,
  raison VARCHAR(200) NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_blocage (utilisateur_id, utilisateur_bloque_id),
  CONSTRAINT fk_blocage_auteur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_blocage_cible FOREIGN KEY (utilisateur_bloque_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE signalements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  signaleur_id BIGINT UNSIGNED NOT NULL,
  motif VARCHAR(500) NOT NULL,
  statut ENUM('a_traiter','traite','rejete') NOT NULL DEFAULT 'a_traiter',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_signalements_message FOREIGN KEY (message_id) REFERENCES messages_anonymes(id) ON DELETE CASCADE,
  CONSTRAINT fk_signalements_utilisateur FOREIGN KEY (signaleur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_signalements_statut (statut, cree_le)
) ENGINE=InnoDB;

CREATE TABLE publications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  contenu VARCHAR(2000) NOT NULL,
  visibilite ENUM('publique','abonnements','privee') NOT NULL DEFAULT 'publique',
  statut ENUM('publiee','masquee','supprimee') NOT NULL DEFAULT 'publiee',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_publications_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_publications_fil (statut, visibilite, cree_le)
) ENGINE=InnoDB;

CREATE TABLE stories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type_contenu ENUM('texte','image','video') NOT NULL DEFAULT 'texte',
  contenu VARCHAR(1000) NOT NULL,
  media_key CHAR(48) NULL,
  media_mime VARCHAR(100) NULL,
  media_name VARCHAR(180) NULL,
  legende VARCHAR(500) NULL,
  audience ENUM('tout_le_monde','contacts','selectionnes','masquer') NOT NULL DEFAULT 'tout_le_monde',
  couleur_fond CHAR(7) NOT NULL DEFAULT '#8B16FF',
  decoration VARCHAR(20) NOT NULL DEFAULT 'none',
  expire_le DATETIME NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_stories_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_stories_expiration (expire_le)
) ENGINE=InnoDB;

CREATE TABLE vues_stories (
  story_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  vue_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (story_id, utilisateur_id),
  CONSTRAINT fk_vues_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
  CONSTRAINT fk_vues_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE story_audience_users (
  story_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  regle ENUM('autorise','masque') NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (story_id, utilisateur_id),
  INDEX idx_story_audience_utilisateur (utilisateur_id, regle),
  CONSTRAINT fk_story_audience_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
  CONSTRAINT fk_story_audience_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reactions_stories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  story_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reaction_story_utilisateur (story_id, utilisateur_id),
  INDEX idx_reactions_stories (story_id, cree_le),
  CONSTRAINT fk_reaction_story_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
  CONSTRAINT fk_reaction_story_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('direct','groupe') NOT NULL,
  nom VARCHAR(100) NULL,
  description VARCHAR(500) NULL,
  avatar_key CHAR(48) NULL,
  avatar_mime VARCHAR(100) NULL,
  cree_par BIGINT UNSIGNED NULL,
  direct_user_min BIGINT UNSIGNED NULL,
  direct_user_max BIGINT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_activite_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_conversation_direct (type, direct_user_min, direct_user_max),
  INDEX idx_conversations_activite (derniere_activite_le),
  CONSTRAINT fk_conversation_createur FOREIGN KEY (cree_par) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_conversation_direct_min FOREIGN KEY (direct_user_min) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_conversation_direct_max FOREIGN KEY (direct_user_max) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE conversation_participants (
  conversation_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  role ENUM('createur','administrateur','membre') NOT NULL DEFAULT 'membre',
  notifications_actives TINYINT(1) NOT NULL DEFAULT 1,
  rejoint_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  quitte_le DATETIME NULL,
  masquee_le DATETIME NULL,
  messages_effaces_jusque BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (conversation_id, utilisateur_id),
  INDEX idx_participants_utilisateur (utilisateur_id, quitte_le, conversation_id),
  CONSTRAINT fk_participant_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_participant_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  expediteur_id BIGINT UNSIGNED NULL,
  type_contenu ENUM('texte','image','video','audio','fichier','reponse_story') NOT NULL DEFAULT 'texte',
  contenu TEXT NULL,
  media_key CHAR(48) NULL,
  media_mime VARCHAR(100) NULL,
  media_name VARCHAR(180) NULL,
  media_octets INT UNSIGNED NULL,
  vue_unique TINYINT(1) NOT NULL DEFAULT 0,
  repond_a_id BIGINT UNSIGNED NULL,
  story_id BIGINT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NULL,
  supprime_le DATETIME NULL,
  INDEX idx_chat_messages_conversation (conversation_id, id),
  INDEX idx_chat_messages_expediteur (expediteur_id, cree_le),
  CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_expediteur FOREIGN KEY (expediteur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_chat_message_reponse FOREIGN KEY (repond_a_id) REFERENCES chat_messages(id) ON DELETE SET NULL,
  CONSTRAINT fk_chat_message_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE chat_message_view_once (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  ouvert_le DATETIME NULL,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_view_once_recipient (utilisateur_id, ouvert_le, message_id),
  CONSTRAINT fk_chat_view_once_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_view_once_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chat_message_reads (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  distribue_le DATETIME NULL,
  lu_le DATETIME NULL,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_reads_utilisateur (utilisateur_id, lu_le, message_id),
  CONSTRAINT fk_chat_read_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_read_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE chat_message_reactions (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_reactions_message (message_id, cree_le),
  CONSTRAINT fk_chat_reaction_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_reaction_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE sondages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  question VARCHAR(240) NOT NULL,
  expire_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sondages_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE options_sondages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sondage_id BIGINT UNSIGNED NOT NULL,
  texte VARCHAR(120) NOT NULL,
  ordre TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_options_sondage FOREIGN KEY (sondage_id) REFERENCES sondages(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reponses_sondages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sondage_id BIGINT UNSIGNED NOT NULL,
  option_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sondage_vote (sondage_id, utilisateur_id),
  CONSTRAINT fk_votes_sondage FOREIGN KEY (sondage_id) REFERENCES sondages(id) ON DELETE CASCADE,
  CONSTRAINT fk_votes_option FOREIGN KEY (option_id) REFERENCES options_sondages(id) ON DELETE CASCADE,
  CONSTRAINT fk_votes_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE questions_journalieres (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(240) NOT NULL,
  date_debut DATE NOT NULL,
  date_fin DATE NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_questions_jour (actif, date_debut, date_fin)
) ENGINE=InnoDB;

CREATE TABLE participations_questions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  reponse VARCHAR(500) NOT NULL,
  publique TINYINT(1) NOT NULL DEFAULT 0,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_question_participant (question_id, utilisateur_id),
  CONSTRAINT fk_participation_question FOREIGN KEY (question_id) REFERENCES questions_journalieres(id) ON DELETE CASCADE,
  CONSTRAINT fk_participation_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE defis (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  titre VARCHAR(120) NOT NULL,
  description VARCHAR(500) NOT NULL,
  date_debut DATE NOT NULL,
  date_fin DATE NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_defis_dates (actif, date_debut, date_fin)
) ENGINE=InnoDB;

CREATE TABLE participations_defis (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  defi_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  statut ENUM('inscrit','termine','abandonne') NOT NULL DEFAULT 'inscrit',
  preuve VARCHAR(500) NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_defi_participant (defi_id, utilisateur_id),
  CONSTRAINT fk_part_defi FOREIGN KEY (defi_id) REFERENCES defis(id) ON DELETE CASCADE,
  CONSTRAINT fk_part_defi_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE calendriers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  createur_id BIGINT UNSIGNED NOT NULL,
  nom VARCHAR(100) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  type ENUM('famille','amis','couple','promotion','communaute','autre') NOT NULL DEFAULT 'amis',
  code_invitation CHAR(12) NOT NULL UNIQUE,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_calendriers_createur FOREIGN KEY (createur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_calendriers_createur (createur_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE membres_calendriers (
  calendrier_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  role ENUM('createur','administrateur','editeur','lecteur') NOT NULL DEFAULT 'lecteur',
  rejoint_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (calendrier_id, utilisateur_id),
  CONSTRAINT fk_membres_calendriers_calendrier FOREIGN KEY (calendrier_id) REFERENCES calendriers(id) ON DELETE CASCADE,
  CONSTRAINT fk_membres_calendriers_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_membres_calendriers_user (utilisateur_id, rejoint_le)
) ENGINE=InnoDB;

CREATE TABLE evenements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  createur_id BIGINT UNSIGNED NOT NULL,
  calendrier_id BIGINT UNSIGNED NULL,
  titre VARCHAR(120) NOT NULL,
  type ENUM('anniversaire','sortie','celebration','autre') NOT NULL DEFAULT 'autre',
  description VARCHAR(1000) NOT NULL DEFAULT '',
  date_evenement DATETIME NULL,
  heure TIME NULL,
  jour_anniversaire TINYINT UNSIGNED NULL,
  mois_anniversaire TINYINT UNSIGNED NULL,
  lieu VARCHAR(180) NULL,
  budget_estime DECIMAL(12,2) NULL,
  participants_max SMALLINT UNSIGNED NULL,
  visibilite ENUM('publique','calendrier') NOT NULL DEFAULT 'publique',
  statut ENUM('publie','annule') NOT NULL DEFAULT 'publie',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_evenements_createur FOREIGN KEY (createur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_evenements_calendrier FOREIGN KEY (calendrier_id) REFERENCES calendriers(id) ON DELETE CASCADE,
  INDEX idx_evenements_date (statut, date_evenement),
  INDEX idx_evenements_calendrier (calendrier_id, statut, date_evenement)
) ENGINE=InnoDB;

CREATE TABLE participations_evenements (
  evenement_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  reponse ENUM('oui','peut_etre','non') NOT NULL DEFAULT 'oui',
  repondu_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id, utilisateur_id),
  CONSTRAINT fk_participations_evenement FOREIGN KEY (evenement_id) REFERENCES evenements(id) ON DELETE CASCADE,
  CONSTRAINT fk_participations_event_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_participations_event_reponse (evenement_id, reponse)
) ENGINE=InnoDB;

CREATE TABLE discussions_evenements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  evenement_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  contenu VARCHAR(800) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_discussions_evenement FOREIGN KEY (evenement_id) REFERENCES evenements(id) ON DELETE CASCADE,
  CONSTRAINT fk_discussions_event_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_discussions_event_date (evenement_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE albums (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  calendrier_id BIGINT UNSIGNED NOT NULL,
  createur_id BIGINT UNSIGNED NOT NULL,
  titre VARCHAR(120) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_albums_calendrier FOREIGN KEY (calendrier_id) REFERENCES calendriers(id) ON DELETE CASCADE,
  CONSTRAINT fk_albums_createur FOREIGN KEY (createur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_albums_calendrier (calendrier_id, modifie_le)
) ENGINE=InnoDB;

CREATE TABLE souvenirs_albums (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  album_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  titre VARCHAR(120) NOT NULL,
  contenu VARCHAR(1000) NOT NULL DEFAULT '',
  date_souvenir DATE NULL,
  lieu VARCHAR(180) NULL,
  media_fichier CHAR(48) NULL,
  media_type VARCHAR(40) NULL,
  media_octets INT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_souvenirs_album FOREIGN KEY (album_id) REFERENCES albums(id) ON DELETE CASCADE,
  CONSTRAINT fk_souvenirs_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_souvenirs_album (album_id, date_souvenir, cree_le)
) ENGINE=InnoDB;

CREATE TABLE surprises_quotidiennes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  date_jour DATE NOT NULL,
  numero_case TINYINT UNSIGNED NOT NULL,
  categorie ENUM('verite','message','surprise') NOT NULL DEFAULT 'surprise',
  contenu VARCHAR(500) NOT NULL,
  ouverte_le DATETIME NULL,
  reaction ENUM('coeur','etoile') NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_surprise_jour_case (utilisateur_id, date_jour, numero_case),
  CONSTRAINT fk_surprises_quotidiennes_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_surprises_jour (utilisateur_id, date_jour, ouverte_le)
) ENGINE=InnoDB;

CREATE TABLE questions_action_verite (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categorie ENUM('couple','amitie','mixte') NOT NULL,
  type_prompt ENUM('action','verite') NOT NULL,
  contenu VARCHAR(1000) NOT NULL,
  empreinte CHAR(64) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_action_verite_empreinte (categorie,type_prompt,empreinte),
  INDEX idx_action_verite_admin (categorie,type_prompt,actif,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE organisations_action_verite (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categorie ENUM('couple','amitie','mixte') NOT NULL,
  revision INT UNSIGNED NOT NULL,
  cree_par BIGINT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_organisation_av_revision (categorie,revision),
  INDEX idx_organisation_av_date (categorie,cree_le),
  CONSTRAINT fk_organisation_av_admin FOREIGN KEY (cree_par) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE questions_organisations_action_verite (
  organisation_id BIGINT UNSIGNED NOT NULL,
  numero INT UNSIGNED NOT NULL,
  action_question_id BIGINT UNSIGNED NOT NULL,
  action_contenu VARCHAR(1000) NOT NULL,
  verite_question_id BIGINT UNSIGNED NOT NULL,
  verite_contenu VARCHAR(1000) NOT NULL,
  PRIMARY KEY (organisation_id,numero),
  UNIQUE KEY uq_organisation_av_action (organisation_id,action_question_id),
  UNIQUE KEY uq_organisation_av_verite (organisation_id,verite_question_id),
  CONSTRAINT fk_questions_org_av_org FOREIGN KEY (organisation_id) REFERENCES organisations_action_verite(id) ON DELETE CASCADE,
  CONSTRAINT fk_questions_org_av_action FOREIGN KEY (action_question_id) REFERENCES questions_action_verite(id) ON DELETE RESTRICT,
  CONSTRAINT fk_questions_org_av_verite FOREIGN KEY (verite_question_id) REFERENCES questions_action_verite(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parametres_action_verite (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  heure_renouvellement TIME NOT NULL DEFAULT '04:00:00',
  dernier_renouvellement DATE NULL,
  modifie_par BIGINT UNSIGNED NULL,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_parametres_av_admin FOREIGN KEY (modifie_par) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO parametres_action_verite (id,heure_renouvellement) VALUES (1,'04:00:00');

CREATE TABLE parties_jeux (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  createur_id BIGINT UNSIGNED NOT NULL,
  titre VARCHAR(100) NOT NULL,
  mode ENUM('action_verite','connais_mieux','deux_verites','devine_qui') NOT NULL DEFAULT 'action_verite',
  categorie ENUM('couple','amitie','mixte') NOT NULL DEFAULT 'mixte',
  format_partie ENUM('duel','groupe') NOT NULL DEFAULT 'duel',
  organisation_id BIGINT UNSIGNED NULL,
  code_invitation CHAR(10) NOT NULL UNIQUE,
  statut ENUM('ouverte','en_cours','terminee') NOT NULL DEFAULT 'ouverte',
  participant_actuel_id BIGINT UNSIGNED NULL,
  demarree_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_parties_jeux_createur FOREIGN KEY (createur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_parties_jeux_tour FOREIGN KEY (participant_actuel_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_parties_jeux_organisation FOREIGN KEY (organisation_id) REFERENCES organisations_action_verite(id) ON DELETE RESTRICT,
  INDEX idx_parties_jeux_createur (createur_id, statut, cree_le)
) ENGINE=InnoDB;

CREATE TABLE participants_jeux (
  partie_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  numero_selectionne INT UNSIGNED NULL,
  choisi_par_id BIGINT UNSIGNED NULL,
  question_id BIGINT UNSIGNED NULL,
  ordre SMALLINT UNSIGNED NOT NULL,
  score SMALLINT NOT NULL DEFAULT 0,
  rejoint_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (partie_id, utilisateur_id),
  UNIQUE KEY uq_partie_ordre (partie_id, ordre),
  CONSTRAINT fk_participants_jeux_partie FOREIGN KEY (partie_id) REFERENCES parties_jeux(id) ON DELETE CASCADE,
  CONSTRAINT fk_participants_jeux_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tours_jeux (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  partie_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type_tour ENUM('action','verite','question','affirmations','indice','choix_type') NOT NULL DEFAULT 'choix_type',
  question VARCHAR(1000) NOT NULL,
  reponse VARCHAR(800) NULL,
  action_accomplie TINYINT(1) NULL,
  decision ENUM('repondu','action_faite','passe','refuse') NULL,
  statut ENUM('en_cours','termine','passe') NOT NULL DEFAULT 'en_cours',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  termine_le DATETIME NULL,
  CONSTRAINT fk_tours_jeux_partie FOREIGN KEY (partie_id) REFERENCES parties_jeux(id) ON DELETE CASCADE,
  CONSTRAINT fk_tours_jeux_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_tours_jeux_question_av FOREIGN KEY (question_id) REFERENCES questions_action_verite(id) ON DELETE RESTRICT,
  CONSTRAINT fk_tours_jeux_choisi_par FOREIGN KEY (choisi_par_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  UNIQUE KEY uq_tour_numero_partie (partie_id,numero_selectionne),
  INDEX idx_tours_jeux_actifs (partie_id,statut,id),
  INDEX idx_tours_jeux_historique (partie_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  titre VARCHAR(120) NOT NULL,
  contenu VARCHAR(300) NOT NULL,
  url VARCHAR(300) NULL,
  reference_id BIGINT UNSIGNED NULL COMMENT 'Identifiant de la ressource liée, sans exposer de données techniques.',
  lu_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notifications_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_notifications_boite (utilisateur_id, lu_le, cree_le),
  INDEX idx_notifications_reference (type, reference_id)
) ENGINE=InnoDB;

CREATE TABLE preferences_notifications (
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  categorie VARCHAR(40) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (utilisateur_id, categorie),
  CONSTRAINT fk_pref_notif_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE abonnements_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  endpoint_hash CHAR(64) NOT NULL UNIQUE,
  endpoint TEXT NOT NULL,
  cle_publique VARCHAR(255) NOT NULL,
  cle_auth VARCHAR(255) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_abonnement_notif_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE abonnements_push (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  endpoint_hash CHAR(64) NOT NULL UNIQUE,
  endpoint TEXT NOT NULL,
  cle_publique VARCHAR(255) NOT NULL,
  cle_auth VARCHAR(255) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_push_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE formules_abonnement (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  nom VARCHAR(80) NOT NULL,
  description VARCHAR(240) NOT NULL,
  prix_mensuel DECIMAL(10,2) NULL DEFAULT NULL,
  prix_annuel DECIMAL(10,2) NULL DEFAULT NULL,
  devise CHAR(3) NOT NULL DEFAULT 'XOF',
  fonctionnalites JSON NOT NULL,
  ordre TINYINT UNSIGNED NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE abonnements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  formule_id SMALLINT UNSIGNED NOT NULL,
  statut ENUM('actif','en_attente','annule','expire','echec') NOT NULL DEFAULT 'en_attente',
  cycle ENUM('mensuel','annuel') NOT NULL DEFAULT 'mensuel',
  date_debut DATETIME NOT NULL,
  date_fin DATETIME NOT NULL,
  renouvellement_auto TINYINT(1) NOT NULL DEFAULT 0,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_abonnements_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_abonnements_plan FOREIGN KEY (formule_id) REFERENCES formules_abonnement(id),
  INDEX idx_abonnements_actifs (utilisateur_id, statut, date_fin)
) ENGINE=InnoDB;

CREATE TABLE transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  abonnement_id BIGINT UNSIGNED NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  prestataire VARCHAR(50) NOT NULL,
  reference_prestataire VARCHAR(190) NULL UNIQUE,
  montant DECIMAL(10,2) NOT NULL,
  devise CHAR(3) NOT NULL DEFAULT 'XOF',
  statut ENUM('en_attente','confirmee','refusee','remboursee') NOT NULL DEFAULT 'en_attente',
  confirmation_verifiee_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transactions_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnements(id) ON DELETE SET NULL,
  CONSTRAINT fk_transactions_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_transactions_statut (statut, cree_le)
) ENGINE=InnoDB;

CREATE TABLE factures (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id BIGINT UNSIGNED NOT NULL UNIQUE,
  numero VARCHAR(40) NOT NULL UNIQUE,
  url VARCHAR(500) NULL,
  emise_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_facture_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE demandes_revelation (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  demandeur_id BIGINT UNSIGNED NOT NULL,
  statut ENUM('en_attente','acceptee','refusee','expiree') NOT NULL DEFAULT 'en_attente',
  reponse_expediteur ENUM('acceptee','refusee') NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  repondu_le DATETIME NULL,
  expire_le DATETIME NOT NULL,
  CONSTRAINT fk_revelation_message FOREIGN KEY (message_id) REFERENCES messages_anonymes(id) ON DELETE CASCADE,
  CONSTRAINT fk_revelation_demandeur FOREIGN KEY (demandeur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  UNIQUE KEY uq_revelation_message_demandeur (message_id, demandeur_id),
  INDEX idx_revelation_demandeur (demandeur_id, cree_le),
  INDEX idx_revelation_expiration (statut, expire_le)
) ENGINE=InnoDB;

CREATE TABLE consentements_revelation (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  demande_id BIGINT UNSIGNED NOT NULL UNIQUE,
  utilisateur_id BIGINT UNSIGNED NOT NULL COMMENT 'Expéditeur ayant donné son accord.',
  identite_autorisee VARCHAR(240) NOT NULL,
  preuve_consentement CHAR(64) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_consentement_demande FOREIGN KEY (demande_id) REFERENCES demandes_revelation(id) ON DELETE CASCADE,
  CONSTRAINT fk_consentement_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE roles (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  nom VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(180) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE utilisateurs_roles (
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  role_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (utilisateur_id, role_id),
  CONSTRAINT fk_ur_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE roles_permissions (
  role_id SMALLINT UNSIGNED NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE sessions_utilisateur (
  id CHAR(64) PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  adresse_hash CHAR(64) NULL COMMENT 'Empreinte réservée à la sécurité, jamais affichée dans l’interface.',
  agent_hash CHAR(64) NULL,
  expire_le DATETIME NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sessions_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_sessions_expiration (expire_le)
) ENGINE=InnoDB;

CREATE TABLE api_idempotency_keys (
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  operation_code VARCHAR(40) NOT NULL,
  cle VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  reponse_json JSON NULL,
  expire_le DATETIME NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (utilisateur_id, operation_code, cle),
  INDEX idx_api_idempotency_expiration (expire_le),
  CONSTRAINT fk_api_idempotency_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE jetons_compte (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type ENUM('verification_email','reinitialisation_mot_de_passe') NOT NULL,
  jeton_hash CHAR(64) NOT NULL UNIQUE,
  expire_le DATETIME NOT NULL,
  utilise_le DATETIME NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_jetons_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_jetons_expiration (type, expire_le)
) ENGINE=InnoDB;

CREATE TABLE evenements_securite (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  empreinte_client CHAR(64) NULL COMMENT 'Empreinte non réversible, isolée des données de messages.',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_evt_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  INDEX idx_evt_action (action, cree_le),
  INDEX idx_evt_client (empreinte_client, action, cree_le)
) ENGINE=InnoDB;

CREATE TABLE historiques_moderation (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  administrateur_id BIGINT UNSIGNED NOT NULL,
  signalement_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  raison VARCHAR(500) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_admin FOREIGN KEY (administrateur_id) REFERENCES utilisateurs(id),
  CONSTRAINT fk_mod_signalement FOREIGN KEY (signalement_id) REFERENCES signalements(id) ON DELETE SET NULL,
  INDEX idx_mod_date (cree_le)
) ENGINE=InnoDB;

CREATE TABLE parametres_application (
  cle VARCHAR(80) PRIMARY KEY,
  valeur TEXT NOT NULL,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO types_verite (code,nom,description,couleur,ordre) VALUES
('douce','Vérité douce','Un compliment, un souvenir ou un mot qui fait du bien.','#CA83FF',1),
('cachee','Vérité cachée','Un secret que tu n’as jamais osé partager.','#9B59FF',2),
('piquante','Vérité piquante','Une question franche, toujours avec respect.','#F078CB',3);

INSERT INTO formules_abonnement (code,nom,description,prix_mensuel,prix_annuel,devise,fonctionnalites,ordre) VALUES
('gratuit','SecretMe Gratuit','Pour commencer à partager en toute liberté.',0,0,'XOF',JSON_ARRAY('Profil public','Réception de secrets','Les 3 vérités','Réponses et réactions','Notifications essentielles'),1),
('plus','SecretMe Plus','Des outils en plus, dans le respect du consentement.',NULL,NULL,'XOF',JSON_ARRAY('Tout le plan Gratuit','Thèmes et profil personnalisés','Statistiques détaillées','Cartes de partage','Demandes de révélation avec accord'),2);

INSERT INTO roles (code,nom) VALUES ('utilisateur','Utilisateur'),('moderateur','Modérateur'),('administrateur','Administrateur');
INSERT INTO permissions (code,description) VALUES ('moderation.signaler','Traiter les signalements'),('admin.utilisateurs','Gérer les comptes'),('admin.parametres','Modifier les paramètres');
INSERT INTO questions_journalieres (question,date_debut,date_fin) VALUES ('Quel petit geste t’a redonné le sourire récemment?',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 DAY));
INSERT INTO defis (titre,description,date_debut,date_fin) VALUES ('Un mot qui compte','Envoie un message sincère à une personne qui a compté pour toi.',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 7 DAY));
