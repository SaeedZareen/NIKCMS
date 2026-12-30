<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use PDO;

final class CatalogHistorySchema
{
    public const VERSION=4;
    public static function apply(PDO $db):void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS nk_product_sources (
          product_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          source_version BIGINT UNSIGNED NOT NULL,
          source_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          name_fa VARCHAR(250) NOT NULL, source_code VARCHAR(120) NULL, source_values JSON NOT NULL,
          import_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY(product_id,source_version),
          FOREIGN KEY(product_id) REFERENCES nk_products(id), FOREIGN KEY(import_id) REFERENCES nk_catalog_imports(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('INSERT IGNORE INTO nk_product_sources(product_id,source_version,source_hash,name_fa,source_code,source_values,import_id)
          SELECT id,source_version,source_hash,name_fa,source_code,source_values,import_id FROM nk_products');
        $db->exec('CREATE TABLE IF NOT EXISTS nk_product_aliases (
          locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          slug VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
          product_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          PRIMARY KEY(locale,slug), FOREIGN KEY(product_id,locale) REFERENCES nk_product_locales(product_id,locale)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('INSERT IGNORE INTO nk_product_aliases(locale,slug,product_id) SELECT locale,slug,product_id FROM nk_product_routes');
        $db->exec('CREATE TABLE IF NOT EXISTS nk_product_revision_media (
          revision_id BIGINT UNSIGNED NOT NULL,
          role ENUM("hero","gallery","tds","sds") NOT NULL,
          position INT UNSIGNED NOT NULL,
          media_id BIGINT UNSIGNED NOT NULL,
          PRIMARY KEY(revision_id,role,position),
          UNIQUE(revision_id,media_id,role),
          FOREIGN KEY(revision_id) REFERENCES nk_product_revisions(id),
          FOREIGN KEY(media_id) REFERENCES nk_site_media(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
}
