-- Ajoute les calendriers, souvenirs, surprises, sorties et jeux à une base SecretMe existante.
-- Compatible avec une réexécution : les tables sont créées sans suppression de données.

CREATE TABLE IF NOT EXISTS calendriers (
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

CREATE TABLE IF NOT EXISTS membres_calendriers (
  calendrier_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  role ENUM('createur','administrateur','editeur','lecteur') NOT NULL DEFAULT 'lecteur',
  rejoint_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (calendrier_id, utilisateur_id),
  CONSTRAINT fk_membres_calendriers_calendrier FOREIGN KEY (calendrier_id) REFERENCES calendriers(id) ON DELETE CASCADE,
  CONSTRAINT fk_membres_calendriers_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_membres_calendriers_user (utilisateur_id, rejoint_le)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS evenements (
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

CREATE TABLE IF NOT EXISTS participations_evenements (
  evenement_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  reponse ENUM('oui','peut_etre','non') NOT NULL DEFAULT 'oui',
  repondu_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (evenement_id, utilisateur_id),
  CONSTRAINT fk_participations_evenement FOREIGN KEY (evenement_id) REFERENCES evenements(id) ON DELETE CASCADE,
  CONSTRAINT fk_participations_event_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_participations_event_reponse (evenement_id, reponse)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discussions_evenements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  evenement_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  contenu VARCHAR(800) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_discussions_evenement FOREIGN KEY (evenement_id) REFERENCES evenements(id) ON DELETE CASCADE,
  CONSTRAINT fk_discussions_event_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_discussions_event_date (evenement_id, cree_le)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS albums (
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

CREATE TABLE IF NOT EXISTS souvenirs_albums (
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

CREATE TABLE IF NOT EXISTS surprises_quotidiennes (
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

CREATE TABLE IF NOT EXISTS parties_jeux (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  createur_id BIGINT UNSIGNED NOT NULL,
  titre VARCHAR(100) NOT NULL,
  mode ENUM('action_verite','connais_mieux','deux_verites','devine_qui') NOT NULL DEFAULT 'action_verite',
  code_invitation CHAR(10) NOT NULL UNIQUE,
  statut ENUM('ouverte','en_cours','terminee') NOT NULL DEFAULT 'ouverte',
  participant_actuel_id BIGINT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_parties_jeux_createur FOREIGN KEY (createur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_parties_jeux_tour FOREIGN KEY (participant_actuel_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  INDEX idx_parties_jeux_createur (createur_id, statut, cree_le)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS participants_jeux (
  partie_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  ordre SMALLINT UNSIGNED NOT NULL,
  score SMALLINT NOT NULL DEFAULT 0,
  rejoint_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (partie_id, utilisateur_id),
  UNIQUE KEY uq_partie_ordre (partie_id, ordre),
  CONSTRAINT fk_participants_jeux_partie FOREIGN KEY (partie_id) REFERENCES parties_jeux(id) ON DELETE CASCADE,
  CONSTRAINT fk_participants_jeux_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tours_jeux (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  partie_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type_tour ENUM('action','verite','question','affirmations','indice') NOT NULL,
  question VARCHAR(500) NOT NULL,
  reponse VARCHAR(800) NULL,
  statut ENUM('en_cours','termine','passe') NOT NULL DEFAULT 'en_cours',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  termine_le DATETIME NULL,
  CONSTRAINT fk_tours_jeux_partie FOREIGN KEY (partie_id) REFERENCES parties_jeux(id) ON DELETE CASCADE,
  CONSTRAINT fk_tours_jeux_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_tours_jeux_historique (partie_id, cree_le)
) ENGINE=InnoDB;

