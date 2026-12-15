CREATE TABLE IF NOT EXISTS AuditLog (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    occurred_at DATETIME NOT NULL,
    action_key VARCHAR(64) NOT NULL,
    actor_user_id BIGINT NULL,
    subject_user_id BIGINT NULL,
    entity_type VARCHAR(40) NULL,
    entity_id BIGINT NULL,
    details_json TEXT NULL,
    INDEX idx_audit_log_action_date (action_key, occurred_at),
    INDEX idx_audit_log_actor_date (actor_user_id, occurred_at),
    INDEX idx_audit_log_subject_date (subject_user_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;