<?php
declare(strict_types=1);
namespace NikCms\Site;

use PDO;

/** Additive Next schema 5. Existing file bytes, IDs and revision references remain intact. */
final class MediaMetadataSchema
{
    public const VERSION=5;
    public static function apply(PDO $db):void
    {
        $db->exec("ALTER TABLE nk_site_media ADD COLUMN IF NOT EXISTS description VARCHAR(500) NOT NULL DEFAULT '',
          ADD COLUMN IF NOT EXISTS alt_hint VARCHAR(250) NOT NULL DEFAULT ''");
        $db->exec('ALTER TABLE nk_product_revision_media ADD COLUMN IF NOT EXISTS alt_text VARCHAR(250) NULL DEFAULT NULL');
    }
}
