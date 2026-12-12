CREATE TABLE IF NOT EXISTS phone_lookup_hits (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_phone_lookup_hits_ip ON phone_lookup_hits(ip_address, created_at);
CREATE TABLE IF NOT EXISTS phone_lookup_cache (
    cache_key VARCHAR(40) NOT NULL PRIMARY KEY,
    payload TEXT NOT NULL,
    expires_at DATETIME NOT NULL
);