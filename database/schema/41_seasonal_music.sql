CREATE TABLE IF NOT EXISTS seasonal_music_tracks (
    id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY,
    season VARCHAR(20) NOT NULL,
    title VARCHAR(120) NOT NULL,
    filename VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_seasonal_music_filename ON seasonal_music_tracks(filename);
CREATE INDEX IF NOT EXISTS ix_seasonal_music_season ON seasonal_music_tracks(season, id);
