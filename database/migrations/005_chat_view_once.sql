CREATE TABLE IF NOT EXISTS chat_message_view_once (
  message_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  ouvert_le DATETIME NULL,
  PRIMARY KEY (message_id, utilisateur_id),
  INDEX idx_chat_view_once_recipient (utilisateur_id, ouvert_le, message_id),
  CONSTRAINT fk_chat_view_once_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_view_once_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
