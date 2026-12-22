CREATE TABLE IF NOT EXISTS questions_action_verite (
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

CREATE TABLE IF NOT EXISTS organisations_action_verite (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categorie ENUM('couple','amitie','mixte') NOT NULL,
  revision INT UNSIGNED NOT NULL,
  cree_par BIGINT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_organisation_av_revision (categorie,revision),
  INDEX idx_organisation_av_date (categorie,cree_le),
  CONSTRAINT fk_organisation_av_admin FOREIGN KEY (cree_par) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions_organisations_action_verite (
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

CREATE TABLE IF NOT EXISTS parametres_action_verite (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  heure_renouvellement TIME NOT NULL DEFAULT '04:00:00',
  dernier_renouvellement DATE NULL,
  modifie_par BIGINT UNSIGNED NULL,
  modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_parametres_av_admin FOREIGN KEY (modifie_par) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO parametres_action_verite (id,heure_renouvellement) VALUES (1,'04:00:00');
