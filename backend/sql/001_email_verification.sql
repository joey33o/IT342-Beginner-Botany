-- Run in the existing begginer_botany schema. No users columns are changed.
-- Draft registrations and code hashes live in PHP sessions.
-- Only successful code verification inserts an account into users.
CREATE TABLE IF NOT EXISTS email_verification_limits (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket, window_start)
) ENGINE=InnoDB;
