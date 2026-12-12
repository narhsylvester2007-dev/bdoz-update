-- Orders, pricing, earnings, withdrawals, and checkers.

CREATE TABLE IF NOT EXISTS bundle_prices (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner_id INTEGER NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    price_type VARCHAR(20) NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (owner_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_owner_bundle_type ON bundle_prices(owner_id, network, volume, price_type);
CREATE INDEX IF NOT EXISTS ix_bp_owner_type_active ON bundle_prices(owner_id, price_type, is_active);

CREATE TABLE IF NOT EXISTS transactions (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    reference VARCHAR(100) NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    recipient VARCHAR(20) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    cost DECIMAL(12,2),
    profit DECIMAL(12,2),
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(20) DEFAULT 'wallet',
    price_type VARCHAR(20),
    sold_by INTEGER,
    paystack_ref VARCHAR(100),
    datawax_order VARCHAR(100),
    provider_ref VARCHAR(100),
    provider VARCHAR(20) DEFAULT 'elsbee',
    skip_provider BOOLEAN DEFAULT FALSE,
    wallet_refunded BOOLEAN NOT NULL DEFAULT FALSE,
    retry_count INTEGER NOT NULL DEFAULT 0,
    original_reference VARCHAR(100),
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (sold_by) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_transactions_reference ON transactions(reference);
CREATE INDEX IF NOT EXISTS ix_tx_user_status ON transactions(user_id, status, network);
CREATE INDEX IF NOT EXISTS ix_tx_sold_by_status ON transactions(sold_by, status, network);
CREATE INDEX IF NOT EXISTS ix_tx_status_network ON transactions(status, network);
CREATE INDEX IF NOT EXISTS ix_tx_created_at ON transactions(created_at);
CREATE INDEX IF NOT EXISTS ix_tx_paystack_ref ON transactions(paystack_ref);
CREATE INDEX IF NOT EXISTS ix_tx_datawax_order ON transactions(datawax_order);
CREATE INDEX IF NOT EXISTS ix_tx_provider_ref ON transactions(provider_ref);

CREATE TABLE IF NOT EXISTS beneficiaries (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    network VARCHAR(20),
    is_favorite BOOLEAN DEFAULT FALSE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_beneficiary_user ON beneficiaries(user_id);
CREATE INDEX IF NOT EXISTS ix_beneficiary_user_favorite ON beneficiaries(user_id, is_favorite);
CREATE UNIQUE INDEX IF NOT EXISTS unique_beneficiary_per_user ON beneficiaries(user_id, phone);

CREATE TABLE IF NOT EXISTS withdrawal_requests (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    momo_number VARCHAR(20) NOT NULL,
    momo_network VARCHAR(20) NOT NULL,
    status VARCHAR(20) DEFAULT 'pending',
    note VARCHAR(200),
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_wr_user_status ON withdrawal_requests(user_id, status);
CREATE INDEX IF NOT EXISTS ix_wr_status_created ON withdrawal_requests(status, created_at);

CREATE TABLE IF NOT EXISTS checker_prices (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    checker_type VARCHAR(20) NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    updated_at DATETIME NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_checker_prices_checker_type ON checker_prices(checker_type);

CREATE TABLE IF NOT EXISTS checker_transactions (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    reference VARCHAR(100) NOT NULL,
    checker_type VARCHAR(20) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    serial_number VARCHAR(100),
    pin VARCHAR(100),
    datamart_ref VARCHAR(100),
    payment_method VARCHAR(20) DEFAULT 'wallet',
    paystack_ref VARCHAR(100),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_checker_transactions_reference ON checker_transactions(reference);

CREATE TABLE IF NOT EXISTS earnings (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    transaction_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (transaction_id) REFERENCES transactions(id)
);
