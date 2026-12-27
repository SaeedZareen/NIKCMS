<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Installer {
    private static function localSetupKey():?string{
        $file=CORE_ROOT.'/storage/setup-key.php';
        if(!is_file($file))return null;
        $value=require $file;
        return is_string($value)&&strlen($value)>=24&&strlen($value)<=128&&!str_starts_with($value,'REPLACE_WITH_')?$value:null;
    }
    public static function requirements():array{return [
        'PHP 8.2 یا بالاتر'=>version_compare(PHP_VERSION,'8.2.0','>='),
        'PDO MySQL'=>extension_loaded('pdo_mysql'),
        'mbstring'=>extension_loaded('mbstring'),
        'session'=>extension_loaded('session'),
        'فایل و JSON'=>extension_loaded('fileinfo')&&extension_loaded('json'),
        'کد نصب محلی'=>self::localSetupKey()!==null,
        'پوشه storage قابل نوشتن'=>is_dir(CORE_ROOT.'/storage')&&is_writable(CORE_ROOT.'/storage')
    ];}
    public static function create():void{
        if(Config::installed())throw new HttpError(409,'سامانه قبلا نصب شده است.');
        if(in_array(false,self::requirements(),true))throw new HttpError(503,'پیش نیازهای نصب کامل نیست.');
        $attempts=$_SESSION['_setup_attempts']??['time'=>time(),'n'=>0];
        if(time()-$attempts['time']>300)$attempts=['time'=>time(),'n'=>0];
        if($attempts['n']>=12)throw new HttpError(429,'چند دقیقه دیگر تلاش کنید.');
        $attempts['n']++;$_SESSION['_setup_attempts']=$attempts;
        $expected=self::localSetupKey();$code=param('setup_code');
        if($expected===null||!hash_equals($expected,$code))throw new HttpError(403,'کد نصب اولیه صحیح نیست.');
        $name=validate_text(param('site_name'),1,120,'نام سایت');$display=validate_text(param('display_name'),1,120,'نام مدیر');
        $username=strtolower(normalize(param('username')));if(!preg_match('/^[a-z0-9][a-z0-9_.-]{2,63}$/D',$username))throw new HttpError(422,'نام کاربری باید انگلیسی و حداقل 3 کاراکتر باشد.');
        $email=strtolower(trim(param('email')));if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new HttpError(422,'ایمیل معتبر نیست.');
        $pw=validate_password(param('password'));if($pw!==param('password_confirm'))throw new HttpError(422,'تکرار رمز مطابقت ندارد.');
        $port=normalize(param('db_port','3306'));if(!ctype_digit($port))throw new HttpError(422,'پورت دیتابیس معتبر نیست.');
        $config=['host'=>normalize(param('db_host','localhost')),'port'=>(int)$port,'database'=>normalize(param('db_name')),'username'=>param('db_user'),'password'=>param('db_password')];
        if(!$config['username']||strlen($config['username'])>128||strlen($config['password'])>500)throw new HttpError(422,'مشخصات کاربر دیتابیس معتبر نیست.');
        // File lock serializes setup on the same deployment.
        $lock=fopen(CORE_ROOT.'/storage/install.lock.php','c+');
        if(!$lock||!flock($lock,LOCK_EX))throw new HttpError(503,'قفل نصب در دسترس نیست.');
        try{
            if(Config::installed())throw new HttpError(409,'سامانه قبلا نصب شده است.');
            $db=Database::connect($config);$lockKey=hash('sha256','corecms:'.$config['database']);
            if((int)Database::query($db,'SELECT GET_LOCK(?,5)',[$lockKey])->fetchColumn()!==1)throw new HttpError(409,'نصب دیگری در جریان است.');
            try{
                if(count($db->query('SHOW FULL TABLES')->fetchAll())!==0)throw new HttpError(409,'دیتابیس نصب باید خالی و اختصاصی باشد. دیتابیس جدید بسازید؛ هیچ داده موجودی حذف نمی شود.');
                Migrations::apply($db);
                $owner=uuid();
                Database::tx($db,function()use($db,$name,$username,$email,$display,$pw,$owner){
                    foreach(Registry::ROLES as $k=>$label)Database::query($db,'INSERT INTO cms_roles(role_key,label) VALUES(?,?)',[$k,$label]);
                    foreach(Registry::PERMISSIONS as $k=>$label)Database::query($db,'INSERT INTO cms_permissions(permission_key,label) VALUES(?,?)',[$k,$label]);
                    foreach(Registry::rolePermissions() as $role=>$perms)foreach($perms as $p)Database::query($db,'INSERT INTO cms_role_permissions(role_key,permission_key) VALUES(?,?)',[$role,$p]);
                    $settings=new Settings($db);$settings->update(Settings::defaults($name));
                    Database::query($db,'INSERT INTO cms_users(id,username,email,display_name,password_hash,role_key) VALUES(?,?,?,?,?,?)',[$owner,$username,$email,$display,password_hash($pw,PASSWORD_DEFAULT),'owner']);
                    Database::query($db,'INSERT INTO cms_content_types(type_key,label,schema_json) VALUES(?,?,?)',['page','صفحه پایه',json_value(['version'=>1,'fields'=>['title'=>'text','slug'=>'slug','body'=>'textarea','seo_title'=>'text','seo_description'=>'textarea']])]);
                    (new Audit($db))->event($owner,'core.install',null,['version'=>CORE_VERSION]);
                });
                Config::write(['db'=>$config,'secret'=>bin2hex(random_bytes(32)),'installed_at'=>gmdate('c')]);
                @unlink(CORE_ROOT.'/storage/setup-key.php');
                session_regenerate_id(true);$_SESSION=[];flash('نصب با موفقیت انجام شد. با حساب مالک وارد شوید.');
            }finally{Database::query($db,'SELECT RELEASE_LOCK(?)',[$lockKey]);}
        }catch(\PDOException $x){error_log('Core installation database error: '.$x->getCode());throw new HttpError(503,'راه اندازی دیتابیس کامل نشد. سطح دسترسی دیتابیس را بررسی کنید؛ برای تلاش مجدد از دیتابیس خالی جدید استفاده کنید.');}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
}
