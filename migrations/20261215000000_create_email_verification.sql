CREATE TABLE IF NOT EXISTS EmailVerification (
    user_id INTEGER PRIMARY KEY REFERENCES User(id) ON DELETE CASCADE,
    target_email TEXT NOT NULL,
    token_hash TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    sent_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_email_verification_token ON EmailVerification(token_hash);