<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Migrations {
    public const LATEST='005';
    public static function apply(PDO $db):void{
        // DDL in MySQL is not transactional; statements are idempotent and
        // a migration is recorded only after its complete list succeeds.
        $db->exec("CREATE TABLE IF NOT EXISTS cms_migrations (version VARCHAR(32) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $files=glob(CORE_ROOT.'/app/Migrations/*.php');sort($files);
        foreach($files as $file){
            $ver=basename($file,'.php');if(!preg_match('/^[0-9]{3}$/D',$ver))throw new \RuntimeException('Bad migration name');
            $statements=require $file;
            if(Database::query($db,'SELECT version FROM cms_migrations WHERE version=?',[$ver])->fetch())continue;
            foreach($statements as $sql)$db->exec($sql);
            Database::query($db,'INSERT INTO cms_migrations(version) VALUES(?)',[$ver]);
        }
    }
    public static function upgrade(PDO $db,string $dbName):void{
        $lock=hash('sha256','corecms:'.$dbName);
        if((int)Database::query($db,'SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)throw new HttpError(409,'ارتقای دیگری در جریان است.');
        try{
            $version=self::installedVersion($db);
            if($version===self::LATEST)return;
            if(!in_array($version,['001','002','003','004'],true))throw new HttpError(409,'نسخه دیتابیس برای این ارتقا معتبر نیست.');
            self::apply($db);
            if(self::installedVersion($db)!==self::LATEST)throw new HttpError(503,'ارتقا کامل نشد. مجددا تلاش کنید.');
        }finally{Database::query($db,'SELECT RELEASE_LOCK(?)',[$lock]);}
    }
    public static function installedVersion(PDO $db):string{return (string)$db->query('SELECT MAX(version) FROM cms_migrations')->fetchColumn();}
}
