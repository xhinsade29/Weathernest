-- ============================================================
--  WeatherNest · MySQL Setup Script
--  Run this ONCE in phpMyAdmin or MySQL CLI
-- ============================================================

-- 1. Create the database
CREATE DATABASE IF NOT EXISTS weathernest
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE weathernest;

-- 2. Create the readings table
CREATE TABLE IF NOT EXISTS readings (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    temp        FLOAT(5,2)   NOT NULL                    COMMENT 'Temperature in Celsius',
    humidity    FLOAT(5,2)   NOT NULL                    COMMENT 'Relative humidity %',
    heat_index  FLOAT(5,2)   NOT NULL DEFAULT 0          COMMENT 'Feels-like temperature',
    dew_point   FLOAT(5,2)   NOT NULL DEFAULT 0          COMMENT 'Dew point temperature',
    rssi        SMALLINT     DEFAULT NULL                 COMMENT 'WiFi signal strength dBm',
    uptime_s    INT UNSIGNED DEFAULT NULL                 COMMENT 'ESP32 uptime in seconds',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Create a dedicated user (recommended — don't use root in production)
-- Change 'yourpassword' to something strong
CREATE USER IF NOT EXISTS 'weathernest_user'@'localhost' IDENTIFIED BY 'yourpassword';
GRANT SELECT, INSERT ON weathernest.readings TO 'weathernest_user'@'localhost';
FLUSH PRIVILEGES;

-- 4. Verify
SHOW TABLES;
DESCRIBE readings;

-- ============================================================
--  Useful queries for manual inspection:
-- ============================================================

-- Latest 10 readings:
-- SELECT * FROM readings ORDER BY created_at DESC LIMIT 10;

-- 24h stats:
-- SELECT
--   COUNT(*)       AS total,
--   MIN(temp)      AS temp_min,
--   MAX(temp)      AS temp_max,
--   AVG(temp)      AS temp_avg,
--   MIN(humidity)  AS hum_min,
--   MAX(humidity)  AS hum_max,
--   AVG(humidity)  AS hum_avg
-- FROM readings
-- WHERE created_at >= NOW() - INTERVAL 24 HOUR;

-- Readings per hour today:
-- SELECT HOUR(created_at) AS hr, COUNT(*) AS cnt, AVG(temp) AS avg_temp
-- FROM readings
-- WHERE DATE(created_at) = CURDATE()
-- GROUP BY HOUR(created_at)
-- ORDER BY hr;
