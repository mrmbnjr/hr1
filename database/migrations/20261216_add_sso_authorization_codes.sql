-- One-time, short-lived authorization codes for HR1-backed subsystem login.
-- Apply once to HR1. Passwords and OTPs are never sent to client subsystems.

CREATE TABLE sso_authorization_codes (
    code_hash CHAR(64) NOT NULL PRIMARY KEY,
    client_id VARCHAR(100) NOT NULL,
    redirect_uri VARCHAR(500) NOT NULL,
    code_challenge CHAR(43) NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    KEY idx_sso_authorization_codes_expiry (expires_at, consumed_at),
    CONSTRAINT fk_sso_authorization_codes_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
