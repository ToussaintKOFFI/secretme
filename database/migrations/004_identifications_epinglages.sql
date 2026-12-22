CREATE TABLE IF NOT EXISTS feature_quotas (
  formule_code VARCHAR(32) NOT NULL,
  fonctionnalite ENUM('mentions_publication','mentions_story','conversations_epinglees') NOT NULL,
  limite INT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (formule_code, fonctionnalite),
  CONSTRAINT fk_feature_quota_formule FOREIGN KEY (formule_code) REFERENCES formules_abonnement(code) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO feature_quotas (formule_code, fonctionnalite, limite, active) VALUES
('gratuit','mentions_publication',2,1),
('gratuit','mentions_story',2,1),
('gratuit','conversations_epinglees',2,1),
('plus','mentions_publication',10,1),
('plus','mentions_story',10,1),
('plus','conversations_epinglees',20,1)
ON DUPLICATE KEY UPDATE fonctionnalite=VALUES(fonctionnalite);

CREATE TABLE IF NOT EXISTS identifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auteur_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  publication_id BIGINT UNSIGNED NULL,
  story_id BIGINT UNSIGNED NULL,
  statut ENUM('en_attente','approuvee','refusee','retiree') NOT NULL DEFAULT 'approuvee',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_identification_publication (publication_id, utilisateur_id),
  UNIQUE KEY uq_identification_story (story_id, utilisateur_id),
  INDEX idx_identification_utilisateur (utilisateur_id, statut, cree_le),
  INDEX idx_identification_auteur (auteur_id, cree_le),
  CONSTRAINT fk_identification_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_identification_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_identification_publication FOREIGN KEY (publication_id) REFERENCES publications(id) ON DELETE CASCADE,
  CONSTRAINT fk_identification_story FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
  CONSTRAINT chk_identification_contenu CHECK (
    (publication_id IS NOT NULL AND story_id IS NULL) OR
    (publication_id IS NULL AND story_id IS NOT NULL)
  )
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS preferences_identifications (
  utilisateur_id BIGINT UNSIGNED PRIMARY KEY,
  qui_peut_identifier ENUM('tout_le_monde','contacts','personne') NOT NULL DEFAULT 'tout_le_monde',
  validation_requise TINYINT(1) NOT NULL DEFAULT 0,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_preferences_identifications_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS signalements_identifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  identification_id BIGINT UNSIGNED NOT NULL,
  signaleur_id BIGINT UNSIGNED NOT NULL,
  motif VARCHAR(500) NOT NULL,
  statut ENUM('a_traiter','traite','rejete') NOT NULL DEFAULT 'a_traiter',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_signalement_identification (identification_id, signaleur_id),
  INDEX idx_signalements_identification_statut (statut, cree_le),
  CONSTRAINT fk_signalement_identification FOREIGN KEY (identification_id) REFERENCES identifications(id) ON DELETE CASCADE,
  CONSTRAINT fk_signalement_identification_auteur FOREIGN KEY (signaleur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS conversations_epinglees (
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  epingle_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (utilisateur_id, conversation_id),
  INDEX idx_conversations_epinglees_position (utilisateur_id, position, epingle_le),
  CONSTRAINT fk_conversation_epinglee_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_conversation_epinglee_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB;
