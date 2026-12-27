<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Audit {
    public function __construct(private PDO $db){}
    public function event(?string $actor,string $key,?string $subject=null,array $detail=[]):void{
        Database::query($this->db,'INSERT INTO cms_audit(actor_id,event_key,subject_id,detail_json) VALUES(?,?,?,?)',[$actor,$key,$subject,json_value($detail)]);
    }
    public function recent():array{return $this->db->query('SELECT a.id,a.event_key,a.subject_id,a.detail_json,a.created_at,u.display_name FROM cms_audit a LEFT JOIN cms_users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 100')->fetchAll();}
}
