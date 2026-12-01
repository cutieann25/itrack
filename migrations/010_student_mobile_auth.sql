ALTER TABLE students
  ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL,
  ADD COLUMN activation_code_hash CHAR(64) DEFAULT NULL,
  ADD COLUMN activation_expires_at DATETIME DEFAULT NULL;

CREATE TABLE IF NOT EXISTS student_api_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_api_token_hash (token_hash),
  KEY idx_student_api_tokens_student (student_id),
  KEY idx_student_api_tokens_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
