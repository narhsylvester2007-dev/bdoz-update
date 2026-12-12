CREATE TABLE IF NOT EXISTS api_order_hits (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS ix_api_order_hits_user_created ON api_order_hits(user_id, created_at);
