<?php
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
return [
"CREATE TABLE IF NOT EXISTS cms_layout_state (id TINYINT UNSIGNED PRIMARY KEY, current_revision INT UNSIGNED NOT NULL DEFAULT 0, published_revision INT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS cms_layout_revisions (revision INT UNSIGNED PRIMARY KEY, payload_json LONGTEXT NOT NULL, author_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS cms_layout_assets (id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, mime VARCHAR(32) NOT NULL, bytes MEDIUMBLOB NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"INSERT IGNORE INTO cms_layout_state(id,current_revision) VALUES(1,0)",
"INSERT IGNORE INTO cms_permissions(permission_key,label) SELECT 'layout.view','مشاهده چیدمان سایت' FROM cms_roles WHERE role_key='owner'",
"INSERT IGNORE INTO cms_permissions(permission_key,label) SELECT 'layout.edit','ویرایش پیش نویس چیدمان' FROM cms_roles WHERE role_key='owner'",
"INSERT IGNORE INTO cms_permissions(permission_key,label) SELECT 'layout.publish','انتشار چیدمان سایت' FROM cms_roles WHERE role_key='owner'",
"INSERT IGNORE INTO cms_role_permissions(role_key,permission_key) SELECT r.role_key,p.permission_key FROM cms_roles r CROSS JOIN cms_permissions p WHERE r.role_key IN ('owner','admin') AND p.permission_key IN ('layout.view','layout.edit','layout.publish')"
];
