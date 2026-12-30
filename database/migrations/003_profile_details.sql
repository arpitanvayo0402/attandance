-- ANVAYO migration 003: extra profile details users can edit themselves. Safe to run more than once.
USE anvayo_attendance;
ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER email;
ALTER TABLE users ADD COLUMN IF NOT EXISTS job_title VARCHAR(80) NULL AFTER phone;
