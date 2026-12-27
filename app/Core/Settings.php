<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Settings {
    private array $data=[];
    public function __construct(private PDO $db){foreach($db->query('SELECT setting_key,value_json FROM cms_settings') as $r)$this->data[$r['setting_key']]=json_decode($r['value_json'],true,512,JSON_THROW_ON_ERROR);}
    public function get(string $key,mixed $fallback=''):mixed{return $this->data[$key]??$fallback;}
    public function all():array{return $this->data;}
    public static function defaults(string $name):array{return ['site_name'=>$name,'panel_name'=>'مدیریت '.$name,'site_tagline'=>'','site_description'=>'','primary_color'=>'#003087','accent_color'=>'#C9A227','timezone'=>'Asia/Tehran','public_status'=>'private','enabled_locales'=>['fa'],'default_locale'=>'fa','public_font'=>'auto','admin_font'=>'auto','type_scale'=>'standard']+Theme::COLORS;}
    public function update(array $values):void{
        foreach($values as $k=>$v){Database::query($this->db,'INSERT INTO cms_settings(setting_key,value_json) VALUES(?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)',[$k,json_value($v)]);$this->data[$k]=$v;}
    }
    public static function fromForm():array{
        $v=['site_name'=>validate_text(param('site_name'),1,120,'نام سایت'),'panel_name'=>validate_text(param('panel_name'),1,120,'نام پنل'),'site_tagline'=>validate_text(param('site_tagline'),0,200,'شعار'),'site_description'=>validate_text(param('site_description'),0,500,'توضیحات')];
        // Appearance is edited only through Theme::fromForm().
        $tz=param('timezone');if(!in_array($tz,\DateTimeZone::listIdentifiers(),true))throw new HttpError(422,'منطقه زمانی معتبر نیست.');$v['timezone']=$tz;
        $status=param('public_status');if(!in_array($status,['private','public'],true))throw new HttpError(422,'وضعیت سایت معتبر نیست.');$v['public_status']=$status;
        return $v;
    }
}
