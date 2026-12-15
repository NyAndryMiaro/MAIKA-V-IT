CREATE TABLE IF NOT EXISTS AuditLog (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    occurred_at TEXT NOT NULL,
    action_key TEXT NOT NULL,
    actor_user_id INTEGER,
    subject_user_id INTEGER,
    entity_type TEXT,
    entity_id INTEGER,
    details_json TEXT
);

CREATE INDEX IF NOT EXISTS idx_audit_log_action_date ON AuditLog(action_key, occurred_at);
CREATE INDEX IF NOT EXISTS idx_audit_log_actor_date ON AuditLog(actor_user_id, occurred_at);
CREATE INDEX IF NOT EXISTS idx_audit_log_subject_date ON AuditLog(subject_user_id, occurred_at);