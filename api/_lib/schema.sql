-- Tables for the preview's daily limits and monthly spending cap.
-- Run once in hPanel > Databases > phpMyAdmin (SQL tab) on the database
-- named in the settings file. Holds no photos and no personal details:
-- visitors are counted by a hashed key, and old counts are cleared out.
CREATE TABLE IF NOT EXISTS vis_daily (
  visitor  CHAR(64) NOT NULL,
  day      DATE NOT NULL,
  previews INT NOT NULL DEFAULT 0,
  checks   INT NOT NULL DEFAULT 0,
  PRIMARY KEY (visitor, day)
);
CREATE TABLE IF NOT EXISTS vis_month (
  month       CHAR(7) NOT NULL PRIMARY KEY,
  cost_micros BIGINT NOT NULL DEFAULT 0,
  previews    INT NOT NULL DEFAULT 0
);
