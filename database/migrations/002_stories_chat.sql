-- Safe rerunnable table migration; existing Stories columns are extended by Database::ensureSocialSchema.

CREATE TABLE IF NOT EXISTS story_audience_users (
  story_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  regle ENUM('autorise','masque') NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (story_id, utilisateur_id),
  INDEX idx_story_audience_utilisateur (utilisateur_id, regle),
  CONSTRAINT fk_story_audience_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
  CONSTRAINT fk_story_audience_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reactions_stories (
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

CREATE TABLE IF NOT EXISTS conversations (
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

CREATE TABLE IF NOT EXISTS conversation_participants (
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

CREATE TABLE IF NOT EXISTS chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  expediteur_id BIGINT UNSIGNED NULL,
  type_contenu ENUM('texte','image','video','audio','fichier','reponse_story') NOT NULL DEFAULT 'texte',
  contenu TEXT NULL,
  media_key CHAR(48) NULL,
  media_mime VARCHAR(100) NULL,
  media_name VARCHAR(180) NULL,
  media_octets INT UNSIGNED NULL,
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

CREATE TABLE IF NOT EXISTS chat_message_reads (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  distribue_le DATETIME NULL,
  lu_le DATETIME NULL,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_reads_utilisateur (utilisateur_id, lu_le, message_id),
  CONSTRAINT fk_chat_read_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_read_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_message_reactions (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  emoji VARCHAR(16) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_reactions_message (message_id, cree_le),
  CONSTRAINT fk_chat_reaction_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_reaction_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;
