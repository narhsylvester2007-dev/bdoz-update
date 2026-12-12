CREATE TABLE IF NOT EXISTS seasonal_bundle_prices (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    price_id INTEGER NOT NULL,
    season VARCHAR(20) NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (price_id) REFERENCES bundle_prices(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_seasonal_bundle_price ON seasonal_bundle_prices(price_id, season);

CREATE TABLE IF NOT EXISTS ussd_order_quotes (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    session_hash VARCHAR(64) NOT NULL,
    buyer_id INTEGER NOT NULL,
    vendor_id INTEGER NOT NULL,
    network VARCHAR(20) NOT NULL,
    volume VARCHAR(20) NOT NULL,
    recipient VARCHAR(20) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    cost DECIMAL(12,2) NOT NULL,
    created_at DATETIME NOT NULL,
    consumed BOOLEAN NOT NULL DEFAULT FALSE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_ussd_quote_session ON ussd_order_quotes(session_hash);
CREATE INDEX IF NOT EXISTS ix_ussd_quote_created ON ussd_order_quotes(created_at);
