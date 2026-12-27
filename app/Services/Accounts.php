<?php
declare(strict_types=1);
namespace Core\Services;
use PDO;
use Core\Core\{Database, Audit, HttpError};
use Core\Http\Input;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final readonly class Accounts {
    public function __construct(private PDO $db,private Audit $audit) {}
    public function list(): array {
        return $this->db->query('SELECT id,username,email,display_name,role_key,active,created_at,last_login_at FROM cms_users ORDER BY created_at,id')->fetchAll();
    }
    public function create(array $data,string $actor): void {
        $name=validate_text(Input::text($data,'display_name'),1,120,'نام نمایشی');
        $username=strtolower(normalize(Input::text($data,'username')));
        if(!preg_match('/^[a-z0-9][a-z0-9_.-]{2,63}$/D',$username))throw new HttpError(422,'نام کاربری انگلیسی معتبر وارد کنید.');
        $email=strtolower(trim(Input::text($data,'email')));
        if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new HttpError(422,'ایمیل معتبر نیست.');
        $role=Input::text($data,'role');
        if(!in_array($role,['admin','editor','viewer'],true))throw new HttpError(422,'نقش مجاز نیست.');
        $pw=validate_password(Input::text($data,'password'));$id=uuid();
        Database::tx($this->db,function()use($id,$name,$username,$email,$role,$pw,$actor){
            Database::query($this->db,'INSERT INTO cms_users(id,username,email,display_name,password_hash,role_key) VALUES(?,?,?,?,?,?)',[$id,$username,$email,$name,password_hash($pw,PASSWORD_DEFAULT),$role]);
            $this->audit->event($actor,'user.create',$id,['role'=>$role]);
        });
    }
    public function update(array $data,string $actor): void {
        $id=Input::text($data,'id');$role=Input::text($data,'role');$active=Input::boolean(Input::text($data,'active'));$pw=Input::text($data,'password');
        if(!valid_uuid($id)||!in_array($role,['admin','editor','viewer'],true))throw new HttpError(422,'کاربر یا نقش نامعتبر است.');
        if($pw!=='')validate_password($pw);
        Database::tx($this->db,function()use($id,$role,$active,$pw,$actor){
            $row=Database::query($this->db,'SELECT id,role_key FROM cms_users WHERE id=? FOR UPDATE',[$id])->fetch();
            if(!$row||$row['role_key']==='owner')throw new HttpError(403,'حساب مالک قابل تغییر یا غیرفعال سازی از این بخش نیست.');
            $sql='UPDATE cms_users SET role_key=?,active=?,auth_version=auth_version+1';$args=[$role,(int)$active];
            if($pw!==''){$sql.=',password_hash=?';$args[]=password_hash($pw,PASSWORD_DEFAULT);}
            $args[]=$id;Database::query($this->db,$sql.' WHERE id=?',$args);
            $this->audit->event($actor,'user.update',$id,['role'=>$role,'active'=>$active,'password_reset'=>$pw!=='']);
        });
    }
}
