CREATE TABLE IF NOT EXISTS api_idempotency_keys (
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
