ALTER TABLE User ADD COLUMN email_verified_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS EmailVerification (
    user_id BIGINT NOT NULL PRIMARY KEY,
    target_email VARCHAR(254) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    sent_at DATETIME NOT NULL,
    INDEX idx_email_verification_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;