-- ANVAYO migration 002: profile photos. Safe to run more than once.
USE anvayo_attendance;
ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar_path VARCHAR(255) NULL AFTER email;
