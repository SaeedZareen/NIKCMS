<?php
declare(strict_types=1);
namespace NikCms\Core;

use PDO;

final readonly class Settings
{
    public function __construct(private PDO $db) {}

    public function get(string $key): string
    {
        $stmt = $this->db->prepare('SELECT setting_value FROM nk_settings WHERE setting_key=?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        if (!is_string($value)) throw new \RuntimeException('Setting missing');
        return $value;
    }

    public function canonicalOrigin():string
    {
        $q=$this->db->prepare("SELECT setting_value FROM nk_settings WHERE setting_key='canonical_origin'");
        $q->execute();$value=$q->fetchColumn();
        try{return is_string($value)?SeoLinks::normalizeOrigin($value):'';}
        catch(\DomainException){return '';}
    }

    public function setCanonicalOrigin(string $value,string $expected,int $actor):void
    {
        $value=SeoLinks::normalizeOrigin($value);
        $expected=SeoLinks::normalizeOrigin($expected);
        $this->db->beginTransaction();
        try{
            $this->db->exec("INSERT IGNORE INTO nk_settings(setting_key,setting_value) VALUES('canonical_origin','')");
            $q=$this->db->prepare("SELECT setting_value FROM nk_settings WHERE setting_key='canonical_origin' FOR UPDATE");
            $q->execute();$raw=(string)$q->fetchColumn();
            try{$old=SeoLinks::normalizeOrigin($raw);}catch(\DomainException){$old='';}
            if(!hash_equals($old,$expected))throw new \DomainException('تنظیمات سئو تغییر کرده است. صفحه را دوباره باز کنید.');
            if($raw!==$value){
                $q=$this->db->prepare("UPDATE nk_settings SET setting_value=? WHERE setting_key='canonical_origin'");
                $q->execute([$value]);Database::audit($this->db,$actor,'settings.canonical_origin.changed',['before'=>$old,'after'=>$value]);
            }
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function theme(string $value, int $actor): void
    {
        if (!Theme::valid($value)) throw new \DomainException('استایل نامعتبر است.');
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("UPDATE nk_settings SET setting_value=? WHERE setting_key='theme'");
            $stmt->execute([$value]);
            Database::audit($this->db, $actor, 'settings.theme.changed', ['theme'=>$value]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
