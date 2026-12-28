<?php
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
return [
"CREATE TABLE IF NOT EXISTS cms_media (id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, label VARCHAR(160) NOT NULL, mime VARCHAR(32) NOT NULL, size_bytes INT UNSIGNED NOT NULL, width_px INT UNSIGNED NULL, height_px INT UNSIGNED NULL, sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, bytes MEDIUMBLOB NOT NULL, archived TINYINT(1) NOT NULL DEFAULT 0, author_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(archived,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
];
