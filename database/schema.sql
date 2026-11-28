CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    wiki_user_id VARCHAR(64) NOT NULL UNIQUE,
    username VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    log JSON NOT NULL,
    INDEX users_role_idx (role),
    INDEX users_username_idx (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS authorized_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL UNIQUE,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    added_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT authorized_users_added_by_fk FOREIGN KEY (added_by) REFERENCES users (id),
    INDEX authorized_users_role_idx (role)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    lta VARCHAR(255) NOT NULL,
    summary TEXT NOT NULL,
    pattern TEXT NOT NULL,
    status ENUM('active', 'watch', 'closed') NOT NULL DEFAULT 'active',
    severity ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    first_seen DATE NULL,
    ip_addresses TEXT NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT cases_created_by_fk FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT cases_updated_by_fk FOREIGN KEY (updated_by) REFERENCES users (id),
    INDEX cases_status_updated_idx (status, updated_at),
    INDEX cases_subject_idx (lta),
    FULLTEXT INDEX cases_search_idx (lta, summary, pattern)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS case_activity (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    case_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    action ENUM('created', 'updated') NOT NULL,
    changed_fields JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT case_activity_case_fk FOREIGN KEY (case_id) REFERENCES cases (id),
    CONSTRAINT case_activity_user_fk FOREIGN KEY (user_id) REFERENCES users (id),
    INDEX case_activity_recent_idx (created_at, id),
    INDEX case_activity_case_idx (case_id, created_at)
) ENGINE=InnoDB;