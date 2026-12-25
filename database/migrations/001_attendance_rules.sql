-- ANVAYO migration 001: attendance rules (half-day, weekly off, holidays)
-- Safe to run more than once.
USE anvayo_attendance;

-- Company holidays (Sundays are weekly offs automatically and do not need rows here)
CREATE TABLE IF NOT EXISTS holidays (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 holiday_date DATE NOT NULL,
 name VARCHAR(120) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_holiday_date(holiday_date)
) ENGINE=InnoDB;

-- Half-day cutoff: check-in after this time, or check-out before it, is a Half Day
INSERT IGNORE INTO settings(setting_key,setting_value) VALUES ('half_day_cutoff','14:00:00');

-- Recalculate status for existing check-in records using the same rule
UPDATE attendance
SET status = CASE
  WHEN TIME(check_in) > '14:00:00' THEN 'half_day'
  WHEN check_out IS NOT NULL AND TIME(check_out) < '14:00:00' THEN 'half_day'
  ELSE 'present' END
WHERE check_in IS NOT NULL AND status IN ('present','half_day','late');
