<?php
namespace Core\Modules;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
use Core\Core\{Auth,Audit,Database,HttpError,Registry,Router,Settings,View,Migrations,Theme,Locale};
final class Admin {
    public function __construct(private PDO $db,private Settings $settings,private Auth $auth,private Audit $audit){}
    private function view(string $template,array $data=[],string $title=''):void{View::show($template,$data,$title,$this->settings,$this->auth,true);}
    private function actor():string{return $this->auth->user()['id'];}
    public function register(Router $r):void{
        $r->add('GET','login',function(){if($this->auth->user())redirect('admin');View::show('login',[],'ورود',$this->settings,$this->auth);});
        $r->add('POST','login',function(){try{$this->auth->attempt(param('username'),param('password'));redirect('admin');}catch(HttpError $e){http_response_code($e->status);View::show('login',['loginError'=>$e->getMessage()],'ورود',$this->settings,$this->auth);}});
        $r->add('POST','logout',function(){$this->auth->logout();redirect('login');},'profile.manage');
        $r->add('GET','admin',fn()=>$this->dashboard(),'dashboard.view');
        $r->add('GET','admin/settings',fn()=>$this->view('settings',['values'=>$this->settings->all()],'تنظیمات سایت'),'settings.view');
        $r->add('POST','admin/settings',function(){try{$values=Settings::fromForm();Database::tx($this->db,function()use($values){$this->settings->update($values);$this->audit->event($this->actor(),'settings.update',null,['keys'=>array_keys($values)]);});flash('تنظیمات ذخیره شد.');redirect('admin/settings');}catch(HttpError $e){flash($e->getMessage(),'danger');redirect('admin/settings');}},'settings.manage');
        $r->add('GET','admin/theme',fn()=>$this->view('theme',['theme'=>Theme::settings($this->settings)],'ظاهر و تایپوگرافی'),'settings.view');
        $r->add('POST','admin/theme',function(){
            try{$v=Theme::fromForm();Database::tx($this->db,function()use($v){$this->settings->update($v);$this->audit->event($this->actor(),'theme.update',null,['keys'=>array_keys($v)]);});flash('تنظیمات ظاهر ذخیره شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/theme');
        },'settings.manage');
        $r->add('GET','admin/languages',fn()=>$this->view('languages',['enabled'=>Locale::enabled(),'defaultLocale'=>Locale::default(),'locales'=>Locale::languages()],'زبان ها'),'settings.view');
        $r->add('POST','admin/languages',function(){
            try{
                $enabled=$_POST['enabled']??[];$default=param('default_locale');
                if(!is_array($enabled)||!array_is_list($enabled)||count($enabled)>count(Locale::languages())||!$enabled||count(array_filter($enabled,fn($v)=>is_string($v)&&isset(Locale::languages()[$v])))!==count($enabled)||!in_array($default,$enabled,true))throw new HttpError(422,'زبان پیش فرض باید در زبان های فعال باشد.');
                $enabled=array_values(array_unique($enabled));Database::tx($this->db,function()use($enabled,$default){$this->settings->update(['enabled_locales'=>$enabled,'default_locale'=>$default]);$this->audit->event($this->actor(),'languages.update',null,['enabled'=>$enabled,'default'=>$default]);});flash('تنظیمات زبان ذخیره شد.');
            }catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/languages');
        },'settings.manage');
        $r->add('GET','admin/users',fn()=>$this->users(),'users.view');
        $r->add('POST','admin/users/create',fn()=>$this->createUser(),'users.manage');
        $r->add('POST','admin/users/update',fn()=>$this->updateUser(),'users.manage');
        $r->add('GET','admin/profile',fn()=>$this->view('profile',[],'حساب من'),'profile.manage');
        $r->add('POST','admin/profile',function(){try{$new=param('password');if($new!==param('password_confirm'))throw new HttpError(422,'تکرار رمز مطابقت ندارد.');$this->auth->changePassword(param('old_password'),$new);flash('رمز عبور تغییر کرد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/profile');},'profile.manage');
        $r->add('GET','admin/audit',fn()=>$this->view('audit',['rows'=>$this->audit->recent()],'رویدادها'),'audit.view');
        $r->add('GET','admin/system',fn()=>$this->view('system',['dbVersion'=>(string)$this->db->query('SELECT VERSION()')->fetchColumn(),'migration'=>Migrations::installedVersion($this->db),'modules'=>Registry::MODULES],'وضعیت سیستم'),'system.view');
    }
    private function dashboard():void{
        $total=(int)$this->db->query('SELECT COUNT(*) FROM cms_entries')->fetchColumn();
        $published=(int)$this->db->query('SELECT COUNT(*) FROM cms_entries e WHERE e.published_revision IS NOT NULL OR EXISTS (SELECT 1 FROM cms_page_locales l WHERE l.entry_id=e.id AND l.published_revision IS NOT NULL)')->fetchColumn();
        $users=$this->auth->can('users.view')?(int)$this->db->query('SELECT COUNT(*) FROM cms_users WHERE active=1')->fetchColumn():null;
        $this->view('dashboard',['total'=>$total,'published'=>$published,'usersCount'=>$users,'modules'=>Registry::MODULES],'داشبورد');
    }
    private function users():void{
        $rows=$this->db->query('SELECT id,username,email,display_name,role_key,active,created_at,last_login_at FROM cms_users ORDER BY created_at,id')->fetchAll();
        $this->view('users',['rows'=>$rows,'roles'=>Registry::ROLES],'کاربران و نقش ها');
    }
    private function createUser():void{
        try{
            $name=validate_text(param('display_name'),1,120,'نام نمایشی');
            $username=strtolower(normalize(param('username')));if(!preg_match('/^[a-z0-9][a-z0-9_.-]{2,63}$/D',$username))throw new HttpError(422,'نام کاربری انگلیسی معتبر وارد کنید.');
            $email=strtolower(trim(param('email')));if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new HttpError(422,'ایمیل معتبر نیست.');
            $role=param('role');if(!in_array($role,['admin','editor','viewer'],true))throw new HttpError(422,'نقش مجاز نیست.');
            $pw=validate_password(param('password'));$id=uuid();
            Database::tx($this->db,function()use($id,$name,$username,$email,$role,$pw){Database::query($this->db,'INSERT INTO cms_users(id,username,email,display_name,password_hash,role_key) VALUES(?,?,?,?,?,?)',[$id,$username,$email,$name,password_hash($pw,PASSWORD_DEFAULT),$role]);$this->audit->event($this->actor(),'user.create',$id,['role'=>$role]);});
            flash('حساب کاربر ایجاد شد.');
        }catch(HttpError $e){flash($e->getMessage(),'danger');}catch(\PDOException $e){if($e->getCode()==='23000')flash('نام کاربری یا ایمیل تکراری است.','danger');else throw $e;}
        redirect('admin/users');
    }
    private function updateUser():void{
        try{
            $id=param('id');$role=param('role');$active=param('active')==='1';$pw=param('password');
            if(!valid_uuid($id)||!in_array($role,['admin','editor','viewer'],true))throw new HttpError(422,'کاربر یا نقش نامعتبر است.');
            if($pw!=='')validate_password($pw);
            Database::tx($this->db,function()use($id,$role,$active,$pw){
                $row=Database::query($this->db,'SELECT id,role_key FROM cms_users WHERE id=? FOR UPDATE',[$id])->fetch();
                if(!$row||$row['role_key']==='owner')throw new HttpError(403,'حساب مالک قابل تغییر یا غیرفعال سازی از این بخش نیست.');
                $sql='UPDATE cms_users SET role_key=?,active=?,auth_version=auth_version+1';$args=[$role,(int)$active];
                if($pw!==''){$sql.=',password_hash=?';$args[]=password_hash($pw,PASSWORD_DEFAULT);}
                $args[]=$id;Database::query($this->db,$sql.' WHERE id=?',$args);
                $this->audit->event($this->actor(),'user.update',$id,['role'=>$role,'active'=>$active,'password_reset'=>$pw!=='']);
            });
            flash('حساب کاربر ذخیره شد.');
        }catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/users');
    }
}
