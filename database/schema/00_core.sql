-- Core accounts, wallets, configuration, and support tables.

CREATE TABLE IF NOT EXISTS users (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL,
    password_hash VARCHAR(256) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'subagent',
    parent_id INTEGER,
    api_key VARCHAR(64),
    purchase_slug VARCHAR(32),
    ussd_code VARCHAR(4),
    link_active BOOLEAN DEFAULT TRUE,
    link_open_from VARCHAR(5),
    link_open_to VARCHAR(5),
    is_active BOOLEAN DEFAULT TRUE,
    is_approved BOOLEAN DEFAULT FALSE,
    phone VARCHAR(20),
    two_fa_enabled BOOLEAN DEFAULT FALSE,
    referral_bonus_paid BOOLEAN DEFAULT FALSE,
    webhook_url VARCHAR(300),
    webhook_secret VARCHAR(64),
    webhook_events VARCHAR(200) DEFAULT 'order.created,order.processing,order.completed,order.failed',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (parent_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_username ON users(username);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON users(email);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_api_key ON users(api_key);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_purchase_slug ON users(purchase_slug);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_ussd_code ON users(ussd_code);

CREATE TABLE IF NOT EXISTS site_config (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `key` VARCHAR(100) NOT NULL,
    value VARCHAR(200) NOT NULL DEFAULT ''
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_site_config_key ON site_config(`key`);

CREATE TABLE IF NOT EXISTS announcements (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    message VARCHAR(500) NOT NULL,
    type VARCHAR(20) DEFAULT 'info',
    is_active BOOLEAN DEFAULT TRUE,
    created_at DATETIME NOT NULL,
    expires_at DATETIME
);

CREATE TABLE IF NOT EXISTS wallets (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.0,
    commission_balance DECIMAL(12,2) DEFAULT 0.0,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_wallets_user_id ON wallets(user_id);

CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    message VARCHAR(500) NOT NULL,
    type VARCHAR(30) DEFAULT 'info',
    link VARCHAR(200),
    is_read BOOLEAN DEFAULT FALSE,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id INTEGER NOT NULL,
    action VARCHAR(100) NOT NULL,
    target VARCHAR(200),
    detail VARCHAR(500),
    ip_address VARCHAR(45),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (admin_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS login_history (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    ip_address VARCHAR(45),
    user_agent VARCHAR(300),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS otp_codes (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    code VARCHAR(6) NOT NULL,
    expires_at DATETIME NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS support_tickets (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    subject VARCHAR(200) NOT NULL,
    status VARCHAR(20) DEFAULT 'open',
    priority VARCHAR(20) DEFAULT 'medium',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_ticket_user ON support_tickets(user_id);
CREATE INDEX IF NOT EXISTS ix_ticket_status ON support_tickets(status);
CREATE INDEX IF NOT EXISTS ix_ticket_created ON support_tickets(created_at);

CREATE TABLE IF NOT EXISTS promo_codes (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    max_uses INTEGER NOT NULL DEFAULT 1,
    uses INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_by INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME,
    FOREIGN KEY (created_by) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_promo_codes_code ON promo_codes(code);

CREATE TABLE IF NOT EXISTS ticket_replies (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ticket_id INTEGER NOT NULL,
    sender_id INTEGER NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (ticket_id) REFERENCES support_tickets(id),
    FOREIGN KEY (sender_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS promo_code_claims (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    promo_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    phone VARCHAR(20),
    reference VARCHAR(100),
    is_reward BOOLEAN DEFAULT FALSE,
    claimed_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (promo_id) REFERENCES promo_codes(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_promo_user ON promo_code_claims(promo_id, user_id);
