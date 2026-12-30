<?php
declare(strict_types=1);
namespace NikCms\Site;

use PDO;

final class SiteSchema
{
    public const VERSION=3;
    public static function apply(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS nk_site_media (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
          label VARCHAR(120) NOT NULL, mime VARCHAR(32) NOT NULL, bytes INT UNSIGNED NOT NULL,
          width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY(actor_id) REFERENCES nk_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('CREATE TABLE IF NOT EXISTS nk_site_revisions (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          template_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          revision BIGINT UNSIGNED NOT NULL,
          document JSON NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE(template_key,locale,revision), UNIQUE(template_key,locale,id),
          FOREIGN KEY(locale) REFERENCES nk_languages(code), FOREIGN KEY(actor_id) REFERENCES nk_users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('CREATE TABLE IF NOT EXISTS nk_site_documents (
          template_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
          draft_id BIGINT UNSIGNED NULL, published_id BIGINT UNSIGNED NULL,
          PRIMARY KEY(template_key,locale), FOREIGN KEY(locale) REFERENCES nk_languages(code),
          FOREIGN KEY(template_key,locale,draft_id) REFERENCES nk_site_revisions(template_key,locale,id),
          FOREIGN KEY(template_key,locale,published_id) REFERENCES nk_site_revisions(template_key,locale,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('CREATE TABLE IF NOT EXISTS nk_site_routes (
          locale VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          slug VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
          template_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          PRIMARY KEY(locale,slug),
          FOREIGN KEY(template_key,locale) REFERENCES nk_site_documents(template_key,locale)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
}
