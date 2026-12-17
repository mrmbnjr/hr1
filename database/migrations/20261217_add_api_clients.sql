-- API keys for other HR subsystems that call the HR1 API.
-- Store only SHA-256 hashes; expose plaintext keys only to the calling team.

CREATE TABLE IF NOT EXISTS api_clients (
    client_id INT AUTO_INCREMENT PRIMARY KEY,
    team_code VARCHAR(30) NOT NULL UNIQUE,
    key_hash CHAR(64) NOT NULL UNIQUE,
    scopes VARCHAR(255) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
