<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use PDO;

/** New-generation schema 002, not a legacy 0.x schema converter. */
final class CatalogSchema
{
    public const VERSION = 2;

    public static function apply(PDO $db): void
    {
        $statements = [
            'CREATE TABLE IF NOT EXISTS nk_languages (
              code VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
              label VARCHAR(100) NOT NULL, direction ENUM("ltr","rtl") NOT NULL,
              enabled BOOLEAN NOT NULL DEFAULT TRUE, sort_order INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS nk_catalog_imports (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
              source_revision BIGINT UNSIGNED NOT NULL, config_revision BIGINT UNSIGNED NOT NULL,
              metadata_json JSON NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY(actor_id) REFERENCES nk_users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS nk_products (
              id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
              name_fa VARCHAR(250) NOT NULL, source_code VARCHAR(120) NULL UNIQUE,
              source_version BIGINT UNSIGNED NOT NULL, source_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              source_values JSON NOT NULL, import_id BIGINT UNSIGNED NOT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              FOREIGN KEY(import_id) REFERENCES nk_catalog_imports(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS nk_product_revisions (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              product_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              revision BIGINT UNSIGNED NOT NULL, source_version BIGINT UNSIGNED NOT NULL,
              title VARCHAR(250) NOT NULL, slug VARCHAR(180) NOT NULL,
              description TEXT NOT NULL, seo_title VARCHAR(250) NOT NULL, seo_description VARCHAR(500) NOT NULL,
              actor_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              UNIQUE(product_id,locale,revision), UNIQUE(product_id,locale,id),
              FOREIGN KEY(product_id) REFERENCES nk_products(id), FOREIGN KEY(locale) REFERENCES nk_languages(code),
              FOREIGN KEY(actor_id) REFERENCES nk_users(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS nk_product_locales (
              product_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              revision BIGINT UNSIGNED NOT NULL DEFAULT 0, draft_id BIGINT UNSIGNED NULL, published_id BIGINT UNSIGNED NULL,
              PRIMARY KEY(product_id,locale),
              FOREIGN KEY(product_id) REFERENCES nk_products(id),
              FOREIGN KEY(locale) REFERENCES nk_languages(code),
              FOREIGN KEY(product_id,locale,draft_id) REFERENCES nk_product_revisions(product_id,locale,id),
              FOREIGN KEY(product_id,locale,published_id) REFERENCES nk_product_revisions(product_id,locale,id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS nk_product_routes (
              locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              slug VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
              product_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              PRIMARY KEY(locale,slug), UNIQUE(product_id,locale),
              FOREIGN KEY(product_id,locale) REFERENCES nk_product_locales(product_id,locale)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        ];
        foreach ($statements as $statement) $db->exec($statement);
        $q=$db->prepare('INSERT IGNORE INTO nk_languages(code,label,direction,enabled,sort_order) VALUES(?,?,?,?,?)');
        foreach ([['fa','فارسی','rtl',1,0],['en','English','ltr',1,10],['ar','العربية','rtl',1,20],['ru','Русский','ltr',1,30]] as $lang) $q->execute($lang);
    }
}
