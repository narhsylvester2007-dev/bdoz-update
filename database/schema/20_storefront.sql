-- Storefront applications, orders, wallets, and operations.

CREATE TABLE IF NOT EXISTS storefront_applications (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner_id INTEGER NOT NULL,
    shop_name VARCHAR(120) NOT NULL,
    requested_subdomain VARCHAR(63) NOT NULL,
    custom_domain VARCHAR(253),
    business_name VARCHAR(160) NOT NULL,
    business_description TEXT,
    contact_name VARCHAR(120) NOT NULL,
    contact_email VARCHAR(120) NOT NULL,
    contact_phone VARCHAR(30) NOT NULL,
    payment_mode VARCHAR(20) NOT NULL,
    paystack_account_name VARCHAR(120),
    paystack_account_email VARCHAR(120),
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    review_reason VARCHAR(500),
    reviewed_by INTEGER,
    reviewed_at DATETIME,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (owner_id) REFERENCES users(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_applications_owner_id ON storefront_applications(owner_id);
CREATE INDEX IF NOT EXISTS ix_storefront_applications_status ON storefront_applications(status);
CREATE INDEX IF NOT EXISTS ix_storefront_app_subdomain_status ON storefront_applications(requested_subdomain, status);
CREATE INDEX IF NOT EXISTS ix_storefront_app_custom_domain_status ON storefront_applications(custom_domain, status);

CREATE TABLE IF NOT EXISTS storefronts (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INTEGER NOT NULL,
    owner_id INTEGER NOT NULL,
    name VARCHAR(120) NOT NULL,
    subdomain VARCHAR(63) NOT NULL,
    custom_domain VARCHAR(253),
    payment_mode VARCHAR(20) NOT NULL,
    paystack_account_name VARCHAR(120),
    paystack_account_email VARCHAR(120),
    tagline VARCHAR(160),
    description TEXT,
    landing_title VARCHAR(160),
    landing_subtitle VARCHAR(240),
    logo_data MEDIUMTEXT,
    logo_mime VARCHAR(40),
    theme_style VARCHAR(12) NOT NULL DEFAULT 'dark',
    primary_color VARCHAR(7) NOT NULL DEFAULT '#2563eb',
    accent_color VARCHAR(7) NOT NULL DEFAULT '#0f172a',
    background_color VARCHAR(7),
    sidebar_color VARCHAR(7),
    sidebar_text_color VARCHAR(7),
    sidebar_brand_color VARCHAR(7),
    sidebar_contact_color VARCHAR(7),
    landing_design VARCHAR(20) NOT NULL DEFAULT 'aurora',
    dashboard_design VARCHAR(20) NOT NULL DEFAULT 'aurora',
    contact_email VARCHAR(254),
    whatsapp_number VARCHAR(20),
    mtn_available BOOLEAN NOT NULL DEFAULT TRUE,
    at_available BOOLEAN NOT NULL DEFAULT TRUE,
    tel_available BOOLEAN NOT NULL DEFAULT TRUE,
    agent_payout_handler VARCHAR(12) NOT NULL DEFAULT 'owner',
    custom_domain_status VARCHAR(20) NOT NULL DEFAULT 'not_configured',
    status VARCHAR(20) NOT NULL DEFAULT 'pending_setup',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (application_id) REFERENCES storefront_applications(id),
    FOREIGN KEY (owner_id) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefronts_application_id ON storefronts(application_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefronts_owner_id ON storefronts(owner_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefronts_subdomain ON storefronts(subdomain);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefronts_custom_domain ON storefronts(custom_domain);
CREATE INDEX IF NOT EXISTS ix_storefronts_status ON storefronts(status);

CREATE TABLE IF NOT EXISTS storefront_agents (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL,
    phone VARCHAR(30),
    path_slug VARCHAR(40) NOT NULL,
    password_hash VARCHAR(256) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    landing_design VARCHAR(20) NOT NULL DEFAULT 'classic',
    review_reason VARCHAR(500),
    approved_by INTEGER,
    approved_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (approved_by) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_agents_storefront_id ON storefront_agents(storefront_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agents_email ON storefront_agents(email);
CREATE INDEX IF NOT EXISTS ix_storefront_agents_status ON storefront_agents(status);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_path ON storefront_agents(storefront_id, path_slug);

CREATE TABLE IF NOT EXISTS storefront_advertisements (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    note VARCHAR(240) NOT NULL,
    social_url VARCHAR(500) NOT NULL,
    image_data MEDIUMTEXT NOT NULL,
    image_mime VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_advertisements_storefront_id ON storefront_advertisements(storefront_id);

CREATE TABLE IF NOT EXISTS storefront_bundles (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    owner_margin DECIMAL(12,2) NOT NULL DEFAULT 0,
    agent_price DECIMAL(12,2),
    customer_price DECIMAL(12,2),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_bundles_storefront_id ON storefront_bundles(storefront_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_bundle ON storefront_bundles(storefront_id, network, volume);

CREATE TABLE IF NOT EXISTS storefront_audit_events (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    actor_type VARCHAR(12) NOT NULL,
    actor_id INTEGER,
    action VARCHAR(64) NOT NULL,
    details VARCHAR(500),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_audit_events_storefront_id ON storefront_audit_events(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_audit_events_created_at ON storefront_audit_events(created_at);

CREATE TABLE IF NOT EXISTS storefront_announcements (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    owner_id INTEGER NOT NULL,
    title VARCHAR(160) NOT NULL,
    body TEXT NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (owner_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_announcements_storefront_id ON storefront_announcements(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_announcements_created_at ON storefront_announcements(created_at);

CREATE TABLE IF NOT EXISTS storefront_wallet_adjustments (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    storefront_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    entry_type VARCHAR(24) NOT NULL,
    details VARCHAR(300),
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_wallet_adjustments_reference ON storefront_wallet_adjustments(reference);
CREATE INDEX IF NOT EXISTS ix_storefront_wallet_adjustments_storefront_id ON storefront_wallet_adjustments(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_wallet_adjustments_created_at ON storefront_wallet_adjustments(created_at);

CREATE TABLE IF NOT EXISTS storefront_promo_codes (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    code VARCHAR(32) NOT NULL,
    description VARCHAR(200),
    bonus_amount DECIMAL(12,2) NOT NULL,
    max_claims INTEGER,
    claimed_count INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    expires_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_promo_codes_storefront_id ON storefront_promo_codes(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_promo_codes_created_at ON storefront_promo_codes(created_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_promo_code ON storefront_promo_codes(storefront_id, code);

CREATE TABLE IF NOT EXISTS storefront_bundle_promo_codes (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    created_by INTEGER NOT NULL,
    code VARCHAR(32) NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    max_uses INTEGER NOT NULL DEFAULT 1,
    uses INTEGER NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    expires_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_codes_storefront_id ON storefront_bundle_promo_codes(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_codes_created_at ON storefront_bundle_promo_codes(created_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_bundle_promo_code ON storefront_bundle_promo_codes(storefront_id, code);

CREATE TABLE IF NOT EXISTS storefront_wallets (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_wallets_storefront_id ON storefront_wallets(storefront_id);

CREATE TABLE IF NOT EXISTS storefront_payout_requests (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    storefront_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    momo_number VARCHAR(20) NOT NULL,
    momo_network VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    payment_reference VARCHAR(100),
    review_note VARCHAR(500),
    reviewed_by INTEGER,
    reviewed_at DATETIME,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_payout_requests_reference ON storefront_payout_requests(reference);
CREATE INDEX IF NOT EXISTS ix_storefront_payout_requests_storefront_id ON storefront_payout_requests(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_payout_requests_status ON storefront_payout_requests(status);
CREATE INDEX IF NOT EXISTS ix_storefront_payout_requests_created_at ON storefront_payout_requests(created_at);

CREATE TABLE IF NOT EXISTS storefront_agent_prices (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_agent_id INTEGER NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_prices_storefront_agent_id ON storefront_agent_prices(storefront_agent_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_bundle_price ON storefront_agent_prices(storefront_agent_id, network, volume);

CREATE TABLE IF NOT EXISTS storefront_agent_wallets (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_agent_id INTEGER NOT NULL,
    prepaid_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
    earnings_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_wallets_storefront_agent_id ON storefront_agent_wallets(storefront_agent_id);

CREATE TABLE IF NOT EXISTS storefront_agent_topups (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    paystack_ref VARCHAR(40) NOT NULL,
    storefront_agent_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    charge_amount DECIMAL(12,2) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'awaiting_payment',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_topups_reference ON storefront_agent_topups(reference);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_topups_paystack_ref ON storefront_agent_topups(paystack_ref);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_topups_storefront_agent_id ON storefront_agent_topups(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_topups_status ON storefront_agent_topups(status);

CREATE TABLE IF NOT EXISTS storefront_agent_wallet_entries (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_agent_id INTEGER NOT NULL,
    source_reference VARCHAR(40) NOT NULL,
    balance_type VARCHAR(12) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    entry_type VARCHAR(24) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_wallet_entries_storefront_agent_id ON storefront_agent_wallet_entries(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_wallet_entries_created_at ON storefront_agent_wallet_entries(created_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_wallet_source ON storefront_agent_wallet_entries(source_reference, balance_type, entry_type);

CREATE TABLE IF NOT EXISTS storefront_agent_payout_requests (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    storefront_id INTEGER NOT NULL,
    storefront_agent_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    momo_number VARCHAR(20) NOT NULL,
    momo_network VARCHAR(20) NOT NULL,
    handler VARCHAR(12) NOT NULL DEFAULT 'owner',
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    payment_reference VARCHAR(100),
    review_note VARCHAR(500),
    reviewed_by INTEGER,
    reviewed_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_agent_payout_requests_reference ON storefront_agent_payout_requests(reference);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_payout_requests_storefront_id ON storefront_agent_payout_requests(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_payout_requests_storefront_agent_id ON storefront_agent_payout_requests(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_payout_requests_status ON storefront_agent_payout_requests(status);
CREATE INDEX IF NOT EXISTS ix_storefront_agent_payout_requests_created_at ON storefront_agent_payout_requests(created_at);

CREATE TABLE IF NOT EXISTS storefront_support_tickets (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    storefront_agent_id INTEGER NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    owner_response TEXT,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_support_tickets_storefront_id ON storefront_support_tickets(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_support_tickets_storefront_agent_id ON storefront_support_tickets(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_support_tickets_status ON storefront_support_tickets(status);
CREATE INDEX IF NOT EXISTS ix_storefront_support_tickets_created_at ON storefront_support_tickets(created_at);

CREATE TABLE IF NOT EXISTS storefront_promo_claims (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    promo_code_id INTEGER NOT NULL,
    storefront_agent_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (promo_code_id) REFERENCES storefront_promo_codes(id),
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_promo_claims_promo_code_id ON storefront_promo_claims(promo_code_id);
CREATE INDEX IF NOT EXISTS ix_storefront_promo_claims_storefront_agent_id ON storefront_promo_claims(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_promo_claims_created_at ON storefront_promo_claims(created_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_promo_agent_claim ON storefront_promo_claims(promo_code_id, storefront_agent_id);

CREATE TABLE IF NOT EXISTS storefront_orders (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(40) NOT NULL,
    paystack_ref VARCHAR(40) NOT NULL,
    storefront_id INTEGER NOT NULL,
    storefront_agent_id INTEGER,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    recipient VARCHAR(20) NOT NULL,
    customer_email VARCHAR(120),
    amount DECIMAL(12,2) NOT NULL,
    charge_amount DECIMAL(12,2) NOT NULL,
    cost DECIMAL(12,2) NOT NULL,
    shop_earning DECIMAL(12,2) NOT NULL,
    owner_earning DECIMAL(12,2),
    agent_earning DECIMAL(12,2),
    payment_mode VARCHAR(20) NOT NULL DEFAULT 'bdoz',
    payment_status VARCHAR(24) NOT NULL DEFAULT 'awaiting_payment',
    status VARCHAR(20) NOT NULL DEFAULT 'awaiting_payment',
    provider VARCHAR(20),
    provider_ref VARCHAR(100),
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_orders_reference ON storefront_orders(reference);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_orders_paystack_ref ON storefront_orders(paystack_ref);
CREATE INDEX IF NOT EXISTS ix_storefront_orders_storefront_id ON storefront_orders(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_orders_storefront_agent_id ON storefront_orders(storefront_agent_id);
CREATE INDEX IF NOT EXISTS ix_storefront_orders_status ON storefront_orders(status);
CREATE INDEX IF NOT EXISTS ix_storefront_orders_created_at ON storefront_orders(created_at);

CREATE TABLE IF NOT EXISTS storefront_payout_ledger (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payout_request_id INTEGER NOT NULL,
    storefront_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    entry_type VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (payout_request_id) REFERENCES storefront_payout_requests(id),
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_payout_ledger_payout_request_id ON storefront_payout_ledger(payout_request_id);
CREATE INDEX IF NOT EXISTS ix_storefront_payout_ledger_storefront_id ON storefront_payout_ledger(storefront_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_payout_ledger_entry ON storefront_payout_ledger(payout_request_id, entry_type);

CREATE TABLE IF NOT EXISTS storefront_bundle_promo_claims (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    promo_code_id INTEGER NOT NULL,
    storefront_agent_id INTEGER NOT NULL,
    storefront_order_id INTEGER NOT NULL,
    phone VARCHAR(20) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'processing',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (promo_code_id) REFERENCES storefront_bundle_promo_codes(id),
    FOREIGN KEY (storefront_agent_id) REFERENCES storefront_agents(id),
    FOREIGN KEY (storefront_order_id) REFERENCES storefront_orders(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_claims_promo_code_id ON storefront_bundle_promo_claims(promo_code_id);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_claims_storefront_agent_id ON storefront_bundle_promo_claims(storefront_agent_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_bundle_promo_claims_storefront_order_id ON storefront_bundle_promo_claims(storefront_order_id);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_claims_status ON storefront_bundle_promo_claims(status);
CREATE INDEX IF NOT EXISTS ix_storefront_bundle_promo_claims_created_at ON storefront_bundle_promo_claims(created_at);

CREATE TABLE IF NOT EXISTS delivery_status_events (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    transaction_id INTEGER,
    storefront_order_id INTEGER,
    status VARCHAR(20) NOT NULL,
    message VARCHAR(240) NOT NULL,
    source VARCHAR(24) NOT NULL DEFAULT 'system',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id),
    FOREIGN KEY (storefront_order_id) REFERENCES storefront_orders(id)
);
CREATE INDEX IF NOT EXISTS ix_delivery_status_events_transaction_id ON delivery_status_events(transaction_id);
CREATE INDEX IF NOT EXISTS ix_delivery_status_events_storefront_order_id ON delivery_status_events(storefront_order_id);
CREATE INDEX IF NOT EXISTS ix_delivery_status_events_created_at ON delivery_status_events(created_at);

CREATE TABLE IF NOT EXISTS storefront_wallet_entries (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    storefront_id INTEGER NOT NULL,
    order_id INTEGER NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    entry_type VARCHAR(20) NOT NULL DEFAULT 'sale_margin',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (order_id) REFERENCES storefront_orders(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_wallet_entries_storefront_id ON storefront_wallet_entries(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_wallet_entries_order_id ON storefront_wallet_entries(order_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_wallet_order_entry ON storefront_wallet_entries(order_id, entry_type);

CREATE TABLE IF NOT EXISTS storefront_refund_requests (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INTEGER NOT NULL,
    storefront_id INTEGER NOT NULL,
    momo_number VARCHAR(20) NOT NULL,
    momo_network VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'requested',
    refund_reference VARCHAR(100),
    reviewed_by INTEGER,
    reviewed_at DATETIME,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (order_id) REFERENCES storefront_orders(id),
    FOREIGN KEY (storefront_id) REFERENCES storefronts(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_refund_requests_order_id ON storefront_refund_requests(order_id);
CREATE INDEX IF NOT EXISTS ix_storefront_refund_requests_storefront_id ON storefront_refund_requests(storefront_id);
CREATE INDEX IF NOT EXISTS ix_storefront_refund_requests_status ON storefront_refund_requests(status);
CREATE INDEX IF NOT EXISTS ix_storefront_refund_requests_created_at ON storefront_refund_requests(created_at);

CREATE TABLE IF NOT EXISTS storefront_order_emails (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id INTEGER NOT NULL,
    recipient VARCHAR(120) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INTEGER NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    sent_at DATETIME,
    last_error VARCHAR(500),
    FOREIGN KEY (event_id) REFERENCES delivery_status_events(id)
);
CREATE INDEX IF NOT EXISTS ix_storefront_order_emails_event_id ON storefront_order_emails(event_id);
CREATE INDEX IF NOT EXISTS ix_storefront_order_emails_status ON storefront_order_emails(status);
CREATE INDEX IF NOT EXISTS ix_storefront_order_emails_next_attempt_at ON storefront_order_emails(next_attempt_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_storefront_order_email_recipient ON storefront_order_emails(event_id, recipient);
