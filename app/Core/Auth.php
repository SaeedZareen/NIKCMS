<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Auth {
    private ?array $cached=null;
    private bool $loaded=false;
    private array $permissions=[];
    public function __construct(private PDO $db,private Audit $audit,private string $secret){}
    public function user():?array{
        if($this->loaded)return $this->cached;$this->loaded=true;
        $uid=$_SESSION['uid']??null;
        if(!is_string($uid)||!valid_uuid($uid))return null;
        if(time()-(int)($_SESSION['last_seen']??0)>3600||time()-(int)($_SESSION['started']??0)>43200){$this->clear();return null;}
        $row=Database::query($this->db,'SELECT id,username,email,display_name,role_key,active,auth_version,last_login_at FROM cms_users WHERE id=?',[$uid])->fetch();
        if(!$row||!$row['active']||(int)$row['auth_version']!==(int)($_SESSION['auth_version']??-1)){$this->clear();return null;}
        $_SESSION['last_seen']=time();$this->cached=$row;
        $this->permissions=Database::query($this->db,'SELECT permission_key FROM cms_role_permissions WHERE role_key=?',[$row['role_key']])->fetchAll(PDO::FETCH_COLUMN);
        return $this->cached;
    }
    public function can(string $permission):bool{return $this->user()!==null&&in_array($permission,$this->permissions,true);}
    private function limit(string $key):void{
        Database::tx($this->db,function()use($key){
            Database::query($this->db,'INSERT INTO cms_auth_limits(key_hash,attempts,expires_at) VALUES(?,0,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE)) ON DUPLICATE KEY UPDATE key_hash=key_hash',[$key]);
            $r=Database::query($this->db,'SELECT attempts,expires_at FROM cms_auth_limits WHERE key_hash=? FOR UPDATE',[$key])->fetch();
            if(strtotime($r['expires_at'].' UTC')<=time()){Database::query($this->db,'UPDATE cms_auth_limits SET attempts=1,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE) WHERE key_hash=?',[$key]);return;}
            if((int)$r['attempts']>=12)throw new HttpError(429,'تعداد تلاش زیاد است؛ 5 دقیقه دیگر تلاش کنید.');
            Database::query($this->db,'UPDATE cms_auth_limits SET attempts=attempts+1 WHERE key_hash=?',[$key]);
        });
    }
    public function attempt(string $username,string $password):void{
        $username=strtolower(normalize($username));$ip=$_SERVER['REMOTE_ADDR']??'unknown';$key=hash_hmac('sha256','ip:'.$ip,$this->secret);
        $this->limit($key);
        // Keep the rate-limit table bounded without storing raw IPs.
        $this->db->exec('DELETE FROM cms_auth_limits WHERE expires_at<UTC_TIMESTAMP() LIMIT 1000');
        $r=Database::query($this->db,'SELECT * FROM cms_users WHERE username=?',[$username])->fetch();
        $hash=$r['password_hash']??'$2y$10$Y.CuSU5sQiVVWdzuWx3O2eFzw5m3MrU4OOlDUvzLTBPeDUA5hFdfK';
        $ok=strlen($password)<=72&&!str_contains($password,"\0")&&password_verify($password,$hash);
        if(!$r||!$r['active']||!$ok)throw new HttpError(401,'نام کاربری یا رمز عبور صحیح نیست.');
        if(password_needs_rehash($r['password_hash'],PASSWORD_DEFAULT))Database::query($this->db,'UPDATE cms_users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$r['id']]);
        Database::query($this->db,'UPDATE cms_users SET last_login_at=UTC_TIMESTAMP() WHERE id=?',[$r['id']]);
        Database::query($this->db,'DELETE FROM cms_auth_limits WHERE key_hash=?',[$key]);
        $this->audit->event($r['id'],'auth.login');
        session_regenerate_id(true);$_SESSION=['uid'=>$r['id'],'auth_version'=>(int)$r['auth_version'],'started'=>time(),'last_seen'=>time(),'_csrf'=>bin2hex(random_bytes(32)),'ui_locale'=>Locale::ui()];
        $this->loaded=false;
    }
    public function changePassword(string $old,string $new):void{
        $u=$this->user();if(!$u)throw new HttpError(401,'ابتدا وارد شوید.');
        $r=Database::query($this->db,'SELECT password_hash FROM cms_users WHERE id=?',[$u['id']])->fetch();
        if(strlen($old)>72||str_contains($old,"\0")||!password_verify($old,$r['password_hash']))throw new HttpError(422,'رمز فعلی درست نیست.');
        validate_password($new);
        Database::tx($this->db,function()use($u,$new){Database::query($this->db,'UPDATE cms_users SET password_hash=?,auth_version=auth_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$u['id']]);$this->audit->event($u['id'],'auth.password_change',$u['id']);});
        $_SESSION['auth_version']=(int)$u['auth_version']+1;session_regenerate_id(true);$_SESSION['_csrf']=bin2hex(random_bytes(32));
    }
    public function clear():void{$_SESSION=['ui_locale'=>Locale::ui()];$this->cached=null;$this->permissions=[];$this->loaded=true;session_regenerate_id(true);}
    public function logout():void{if($u=$this->user())$this->audit->event($u['id'],'auth.logout');$this->clear();}
}
