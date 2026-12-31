<?php
declare(strict_types=1);
namespace NikCms\Core;

use PDO;

/** Writers share the language row lock with settings changes.
 * Disable never deletes revisions, routes, or source data.
 */
final class LanguagePolicy
{
    public static function lockActive(PDO $db,string $locale):void
    {
        $q=$db->prepare('SELECT enabled FROM nk_languages WHERE code=? FOR UPDATE');
        $q->execute([$locale]);
        if((int)$q->fetchColumn()!==1)throw new \DomainException('زبان انتخاب شده فعال نیست.');
    }
}
