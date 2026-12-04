-- Speedtest database schema (MySQL 5.7+ / MariaDB 10.3+)
-- Import with:  mysql -u USER -p DBNAME < install/schema.sql

SET NAMES utf8mb4;

-- Key/value settings edited from the admin page.
CREATE TABLE IF NOT EXISTS settings (
  name        VARCHAR(64)  NOT NULL PRIMARY KEY,
  value       TEXT         NOT NULL,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Test servers. The main site is always available as the built-in "local"
-- server; rows here are extra (remote) servers running only the /backend files.
CREATE TABLE IF NOT EXISTS servers (
  id          INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100)  NOT NULL,
  base_url    VARCHAR(255)  NOT NULL,          -- e.g. https://zrh.example.com/backend/
  city        VARCHAR(100)  NULL,
  country     CHAR(2)       NULL,              -- ISO 3166-1 alpha-2
  latitude    DECIMAL(9,6)  NULL,
  longitude   DECIMAL(9,6)  NULL,
  sponsor     VARCHAR(100)  NULL,
  enabled     TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order  INT           NOT NULL DEFAULT 0,
  created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_enabled (enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recorded test results. Optional fields are NULL when not recorded.
CREATE TABLE IF NOT EXISTS results (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id     CHAR(12)        NOT NULL,       -- used in permalinks
  created_at    DATETIME        NOT NULL,       -- UTC
  server_id     INT UNSIGNED    NULL,           -- NULL = local server
  server_name   VARCHAR(100)    NULL,
  download_mbps DECIMAL(10,2)   NULL,
  upload_mbps   DECIMAL(10,2)   NULL,
  ping_ms       DECIMAL(8,2)    NULL,
  jitter_ms     DECIMAL(8,2)    NULL,
  ip            VARCHAR(45)     NULL,
  asn           VARCHAR(16)     NULL,
  isp           VARCHAR(150)    NULL,
  country       CHAR(2)         NULL,
  city          VARCHAR(100)    NULL,
  latitude      DECIMAL(9,6)    NULL,
  longitude     DECIMAL(9,6)    NULL,
  browser       VARCHAR(60)     NULL,
  os            VARCHAR(60)     NULL,
  user_agent    VARCHAR(512)    NULL,
  UNIQUE KEY uq_public_id (public_id),
  KEY idx_created (created_at),
  KEY idx_server (server_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cache of IP lookups (ASN, ISP, location) to keep API calls low.
CREATE TABLE IF NOT EXISTS ip_cache (
  ip          VARCHAR(45)   NOT NULL PRIMARY KEY,
  data        TEXT          NOT NULL,          -- JSON
  fetched_at  DATETIME      NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
