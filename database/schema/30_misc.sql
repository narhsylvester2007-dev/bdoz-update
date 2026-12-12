-- SMS, MoMo, PMU, subscriptions, knowledge, and webhook tables.

CREATE TABLE IF NOT EXISTS sms_broadcasts (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id INTEGER NOT NULL,
    target VARCHAR(30) NOT NULL,
    provider VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (admin_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_sms_broadcasts_admin_id ON sms_broadcasts(admin_id);

CREATE TABLE IF NOT EXISTS momo_reminder_payers (
    phone VARCHAR(20) NOT NULL PRIMARY KEY,
    last_reminder_at DATETIME
);

CREATE TABLE IF NOT EXISTS pmu_purchases (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    transaction_id INTEGER NOT NULL,
    member_id VARCHAR(24) NOT NULL,
    charge_pesewas INTEGER NOT NULL,
    payment_state VARCHAR(24) NOT NULL DEFAULT 'awaiting_payment',
    request_id VARCHAR(36) NOT NULL,
    method VARCHAR(16) NOT NULL,
    access_code VARCHAR(255),
    gateway_status VARCHAR(32),
    refund_reference VARCHAR(100),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_pmu_purchases_transaction_id ON pmu_purchases(transaction_id);
CREATE INDEX IF NOT EXISTS ix_pmu_purchases_member_id ON pmu_purchases(member_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_pmu_purchases_request_id ON pmu_purchases(request_id);

CREATE TABLE IF NOT EXISTS subscription_orders (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(100) NOT NULL,
    service_id VARCHAR(20) NOT NULL,
    service_name VARCHAR(100) NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    link VARCHAR(300),
    amount DECIMAL(12,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'awaiting_payment',
    payment_method VARCHAR(20) DEFAULT 'paystack',
    paystack_ref VARCHAR(100),
    yoyomedia_order VARCHAR(50),
    customer_email VARCHAR(120),
    customer_phone VARCHAR(20),
    error_message VARCHAR(300),
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_subscription_orders_reference ON subscription_orders(reference);
CREATE INDEX IF NOT EXISTS ix_so_status ON subscription_orders(status);
CREATE INDEX IF NOT EXISTS ix_so_paystack_ref ON subscription_orders(paystack_ref);

CREATE TABLE IF NOT EXISTS assistant_feedback (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token_hash VARCHAR(64) NOT NULL,
    rating VARCHAR(10) NOT NULL,
    unanswered BOOLEAN NOT NULL DEFAULT FALSE,
    question TEXT,
    created_at DATETIME NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_assistant_feedback_token_hash ON assistant_feedback(token_hash);
CREATE INDEX IF NOT EXISTS ix_assistant_feedback_created_at ON assistant_feedback(created_at);

CREATE TABLE IF NOT EXISTS knowledge_base (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(50) NOT NULL DEFAULT 'general',
    title VARCHAR(200) NOT NULL,
    content TEXT NOT NULL,
    keywords VARCHAR(300),
    is_active BOOLEAN DEFAULT TRUE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_kb_category_active ON knowledge_base(category, is_active);

CREATE TABLE IF NOT EXISTS webhook_logs (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    event VARCHAR(50),
    payload TEXT,
    status VARCHAR(20) DEFAULT 'received',
    note VARCHAR(200),
    created_at DATETIME NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_wl_source_created ON webhook_logs(source, created_at);

CREATE TABLE IF NOT EXISTS sms_broadcast_recipients (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    broadcast_id INTEGER NOT NULL,
    phone VARCHAR(30) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    started_at DATETIME,
    finished_at DATETIME,
    FOREIGN KEY (broadcast_id) REFERENCES sms_broadcasts(id)
);
CREATE INDEX IF NOT EXISTS ix_sms_broadcast_recipients_broadcast_id ON sms_broadcast_recipients(broadcast_id);
CREATE INDEX IF NOT EXISTS ix_sms_broadcast_recipients_status ON sms_broadcast_recipients(status);

CREATE TABLE IF NOT EXISTS momo_reminder_orders (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payer_phone VARCHAR(20) NOT NULL,
    transaction_id INTEGER,
    storefront_order_id INTEGER,
    FOREIGN KEY (payer_phone) REFERENCES momo_reminder_payers(phone),
    FOREIGN KEY (transaction_id) REFERENCES transactions(id),
    FOREIGN KEY (storefront_order_id) REFERENCES storefront_orders(id)
);
CREATE INDEX IF NOT EXISTS ix_momo_reminder_orders_payer_phone ON momo_reminder_orders(payer_phone);
CREATE UNIQUE INDEX IF NOT EXISTS uq_momo_reminder_orders_transaction_id ON momo_reminder_orders(transaction_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_momo_reminder_orders_storefront_order_id ON momo_reminder_orders(storefront_order_id);
