<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class LayoutStore{
    private string $locale;
    public function __construct(private PDO $db,private Audit $audit,?string $locale=null){$this->locale=$locale??Locale::content();}
    public static function defaults():array{
        return ['schema'=>1,'topbar'=>['enabled'=>false,'phone'=>'','links'=>[],'language'=>['enabled'=>false,'target'=>'']],
            'header'=>['enabled'=>true,'sticky'=>false,'logo'=>'','label'=>'','menu'=>[],'cta'=>['label'=>'','target'=>''],'search'=>['enabled'=>false,'target'=>'']],
            'footer'=>['enabled'=>true,'tagline'=>'','address'=>'','phone'=>'','email'=>'','quick'=>[],'social'=>[],'legal'=>[],'copyright'=>''],
            'sidebar'=>['position'=>'none','title'=>'','text'=>'','links'=>[],'mobile'=>false],
            'main'=>['width'=>'wide']];
    }
    public static function preset():array{
        $p=self::defaults();$p['topbar']['enabled']=true;$p['header']['sticky']=true;$p['header']['search']['enabled']=true;$p['topbar']['language']['enabled']=true;
        $groups=['محصولات'=>['همه محصولات','رنگ های داخلی','رنگ های خارجی و نما','رنگ های پلاستیک','رنگ های اکریلیک','رنگ های روغنی','پرایمرها','پوشش های تخصصی کف','محصولات نانو'],
            'راهنمای انتخاب'=>['انتخاب بر اساس فضا','انتخاب بر اساس سطح','انتخاب بر اساس کاربرد','انتخاب بر اساس ویژگی','مشاور انتخاب محصول'],
            'درباره نیکسا'=>['داستان برند','فلسفه برند','کیفیت','تحقیق و توسعه','پشتوانه تولید','پروژه ها','مجله نیکسا'],
            'نمایندگی و خرید'=>['نمایندگی ها','درخواست نمایندگی','تماس با ما','سوالات متداول']];
        $sections=[
            'محصولات'=>['فهرست','دسته ها','دسته ها','دسته ها','دسته ها','دسته ها','تخصصی','تخصصی','تخصصی'],
            'درباره نیکسا'=>['برند','برند','برند','توانمندی','توانمندی','محتوا','محتوا']
        ];
        foreach($groups as $label=>$children){
            $rows=[];
            foreach($children as $i=>$child)$rows[]=['id'=>uuid(),'label'=>Locale::forContent($child),'target'=>'','group'=>isset($sections[$label][$i])?Locale::forContent($sections[$label][$i]):''];
            $p['header']['menu'][]=['id'=>uuid(),'label'=>Locale::forContent($label),'target'=>'','children'=>$rows];
        }
        foreach(['همه محصولات','راهنمای انتخاب','پروژه ها','درباره نیکسا','نمایندگی و خرید','سوالات متداول','مجله نیکسا','تماس با ما'] as $s)$p['footer']['quick'][]=['id'=>uuid(),'label'=>Locale::forContent($s),'target'=>''];
        foreach(['اینستاگرام','لینکدین','آپارات','واتساپ'] as $s)$p['footer']['social'][]=['id'=>uuid(),'label'=>Locale::forContent($s),'target'=>''];
        foreach(['حریم خصوصی','شرایط استفاده','نقشه سایت'] as $s)$p['footer']['legal'][]=['id'=>uuid(),'label'=>Locale::forContent($s),'target'=>''];
        foreach(['NIKSA Thinner','NIKSA Coating'] as $s)$p['topbar']['links'][]=['id'=>uuid(),'label'=>Locale::forContent($s),'target'=>''];
        $p['header']['cta']['label']=Locale::forContent('درخواست مشاوره');$p['footer']['tagline']=Locale::forContent('پوشش های ساختمانی با کیفیت ماندگار.');return $p;
    }
    private static function obj(mixed $v):array{if(!is_array($v)||array_is_list($v))throw new HttpError(422,'ساختار چیدمان نامعتبر است.');return $v;}
    private static function txt(mixed $v,int $n,string $label,int $min=0):string{if(!is_string($v))throw new HttpError(422,'ورودی نامعتبر است.');return validate_text($v,$min,$n,$label);}
    private static function bool(mixed $v):bool{if(!is_bool($v))throw new HttpError(422,'وضعیت نمایش نامعتبر است.');return $v;}
    private static function phone(mixed $v):string{$s=self::txt($v,35,'تلفن');if($s!==''&&!preg_match('/^[+0-9() .-]{3,35}$/D',$s))throw new HttpError(422,'تلفن معتبر نیست.');return $s;}
    public static function target(mixed $s):string{
        if(!is_string($s)||strlen($s)>1500)throw new HttpError(422,'مقصد پیوند نامعتبر است.');
        $s=trim($s);if($s===''||$s==='home')return $s;
        if(str_starts_with($s,'page:')&&valid_uuid(substr($s,5)))return $s;
        if(!preg_match('~^https://[^\s\\\\]+$~iD',$s)||!filter_var($s,FILTER_VALIDATE_URL))throw new HttpError(422,'پیوند بیرونی باید آدرس کامل HTTPS باشد.');
        $u=parse_url($s);if(empty($u['host'])||isset($u['user'])||isset($u['pass']))throw new HttpError(422,'مقصد پیوند نامعتبر است.');return 'https://'.substr($s,8);
    }
    private function links(mixed $list,int $limit,bool $nested,array &$seen,bool $child=false):array{
        if(!is_array($list)||!array_is_list($list)||count($list)>$limit)throw new HttpError(422,'تعداد پیوندها بیش از ظرفیت مجاز است.');
        $out=[];foreach($list as $v){
            $v=self::obj($v);$id=$v['id']??'';if(!is_string($id)||!valid_uuid($id)||isset($seen[$id]))throw new HttpError(422,'شناسه پیوند نامعتبر یا تکراری است.');$seen[$id]=true;
            $target=self::target($v['target']??'');
            if(str_starts_with($target,'page:')&&!Database::query($this->db,'SELECT id FROM cms_entries WHERE type_key=? AND id=?',['page',substr($target,5)])->fetch())throw new HttpError(422,'صفحه انتخاب شده وجود ندارد.');
            $row=['id'=>$id,'label'=>self::txt($v['label']??null,80,'عنوان پیوند',1),'target'=>$target];
            if($child&&array_key_exists('group',$v))$row['group']=self::txt($v['group'],60,'عنوان گروه زیرمنو (اختیاری)');
            if($nested)$row['children']=$this->links($v['children']??[],20,false,$seen,true);
            $out[]=$row;
        }return $out;
    }
    private function action(mixed $v):array{
        $v=self::obj($v);$target=self::target($v['target']??'');
        if(str_starts_with($target,'page:')&&!Database::query($this->db,'SELECT id FROM cms_entries WHERE type_key=? AND id=?',['page',substr($target,5)])->fetch())throw new HttpError(422,'صفحه مقصد وجود ندارد.');
        return ['enabled'=>self::bool($v['enabled']??null),'target'=>$target];
    }
    private function normalize(array $p):array{
        if(($p['schema']??null)!==1)throw new HttpError(422,'نسخه چیدمان نامعتبر است.');
        $seen=[];$t=self::obj($p['topbar']??null);$h=self::obj($p['header']??null);$f=self::obj($p['footer']??null);$s=self::obj($p['sidebar']??null);$m=self::obj($p['main']??null);
        $cta=self::obj($h['cta']??null);
        $logo=self::txt($h['logo']??'',64,'لوگو');
        if($logo!==''&&(!preg_match('/^[a-f0-9]{64}$/D',$logo)||!Database::query($this->db,'SELECT id FROM cms_layout_assets WHERE id=?',[$logo])->fetch()))throw new HttpError(422,'لوگوی انتخاب شده معتبر نیست.');
        $email=self::txt($f['email']??'',190,'ایمیل');if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new HttpError(422,'ایمیل معتبر نیست.');
        $position=$s['position']??null;if(!in_array($position,['none','right','left'],true))throw new HttpError(422,'موقعیت سایدبار معتبر نیست.');
        $width=$m['width']??null;if(!in_array($width,['wide','normal','fluid'],true))throw new HttpError(422,'عرض محتوا معتبر نیست.');
        $ctarget=self::target($cta['target']??'');
        if(str_starts_with($ctarget,'page:')&&!Database::query($this->db,'SELECT id FROM cms_entries WHERE type_key=? AND id=?',['page',substr($ctarget,5)])->fetch())throw new HttpError(422,'صفحه مقصد مشاوره وجود ندارد.');
        return ['schema'=>1,'topbar'=>['enabled'=>self::bool($t['enabled']??null),'phone'=>self::phone($t['phone']??''),'links'=>$this->links($t['links']??[],8,false,$seen),'language'=>$this->action($t['language']??null)],
            'header'=>['enabled'=>self::bool($h['enabled']??null),'sticky'=>self::bool($h['sticky']??null),'label'=>self::txt($h['label']??'',120,'نام برند'),'logo'=>$logo,'menu'=>$this->links($h['menu']??[],12,true,$seen),'cta'=>['label'=>self::txt($cta['label']??'',80,'عنوان دکمه'),'target'=>$ctarget],'search'=>$this->action($h['search']??null)],
            'footer'=>['enabled'=>self::bool($f['enabled']??null),'tagline'=>self::txt($f['tagline']??'',240,'شعار'),'address'=>self::txt($f['address']??'',400,'نشانی'),'phone'=>self::phone($f['phone']??''),'email'=>$email,'quick'=>$this->links($f['quick']??[],24,false,$seen),'social'=>$this->links($f['social']??[],8,false,$seen),'legal'=>$this->links($f['legal']??[],8,false,$seen),'copyright'=>self::txt($f['copyright']??'',220,'حقوق نشر')],
            'sidebar'=>['position'=>$position,'title'=>self::txt($s['title']??'',80,'عنوان سایدبار'),'text'=>self::txt($s['text']??'',2000,'متن سایدبار'),'mobile'=>self::bool($s['mobile']??null),'links'=>$this->links($s['links']??[],12,false,$seen)],
            'main'=>['width'=>$width]];
    }
    private function lock(int $expected):array{
        if($this->locale!=='fa')Database::query($this->db,'INSERT IGNORE INTO cms_layout_locale_state(locale) VALUES(?)',[$this->locale]);
        $r=$this->locale==='fa'?Database::query($this->db,'SELECT * FROM cms_layout_state WHERE id=1 FOR UPDATE')->fetch():Database::query($this->db,'SELECT * FROM cms_layout_locale_state WHERE locale=? FOR UPDATE',[$this->locale])->fetch();
        if(!$r||(int)$r['current_revision']!==$expected)throw new HttpError(409,'چیدمان در نشست دیگری تغییر کرده است. صفحه را تازه کنید.');
        return $r;
    }
    public function state():array{
        $r=$this->locale==='fa'?$this->db->query('SELECT * FROM cms_layout_state WHERE id=1')->fetch():Database::query($this->db,'SELECT * FROM cms_layout_locale_state WHERE locale=?',[$this->locale])->fetch();
        if(!$r)$r=['current_revision'=>0,'published_revision'=>null];$r['payload']=$this->revision((int)$r['current_revision'])??self::defaults();return $r;
    }
    private function revision(int $rev):?array{if($rev<1)return null;$r=$this->locale==='fa'?Database::query($this->db,'SELECT payload_json FROM cms_layout_revisions WHERE revision=?',[$rev])->fetch():Database::query($this->db,'SELECT payload_json FROM cms_layout_locale_revisions WHERE locale=? AND revision=?',[$this->locale,$rev])->fetch();return $r?json_decode($r['payload_json'],true,512,JSON_THROW_ON_ERROR):null;}
    public function published():?array{$rev=(int)($this->locale==='fa'?$this->db->query('SELECT published_revision FROM cms_layout_state WHERE id=1')->fetchColumn():Database::query($this->db,'SELECT published_revision FROM cms_layout_locale_state WHERE locale=?',[$this->locale])->fetchColumn());return $this->revision($rev);}
    public function history():array{return $this->locale==='fa'?$this->db->query('SELECT r.revision,r.created_at,u.display_name FROM cms_layout_revisions r LEFT JOIN cms_users u ON u.id=r.author_id ORDER BY r.revision DESC LIMIT 100')->fetchAll():Database::query($this->db,'SELECT r.revision,r.created_at,u.display_name FROM cms_layout_locale_revisions r LEFT JOIN cms_users u ON u.id=r.author_id WHERE r.locale=? ORDER BY r.revision DESC LIMIT 100',[$this->locale])->fetchAll();}
    public function pages():array{return (new PageStore($this->db,$this->audit,$this->locale))->list();}
    public function publicTargets():array{return (new PageStore($this->db,$this->audit,$this->locale))->targets();}
    public static function resolve(string $target,array $map):?string{return $map[$target]??(str_starts_with($target,'https://')||str_starts_with($target,'HTTPS://')?$target:null);}
    private function image(array $file):?string{
        if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
        if(($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||$file['size']>2097152)throw new HttpError(422,'لوگو باید تصویر حداکثر 2 مگابایت باشد.');
        $info=@getimagesize($file['tmp_name']);$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if(!$info||$info[0]<16||$info[1]<16||$info[0]>3000||$info[1]>3000||($info['mime']??'')!==$mime||!in_array($mime,['image/png','image/jpeg','image/webp'],true))throw new HttpError(422,'فایل لوگو باید PNG، JPG یا WebP معتبر با ابعاد حداکثر 3000 پیکسل باشد.');
        $bytes=file_get_contents($file['tmp_name']);if($bytes===false||strlen($bytes)>2097152)throw new HttpError(422,'بارگذاری لوگو ناموفق بود.');
        $id=hash('sha256',$bytes);
        Database::query($this->db,'INSERT IGNORE INTO cms_layout_assets(id,mime,bytes) VALUES(?,?,?)',[$id,$mime,$bytes]);return $id;
    }
    private function insert(array $p,int $rev,string $actor):void{
        if($this->locale==='fa'){
            Database::query($this->db,'INSERT INTO cms_layout_revisions(revision,payload_json,author_id) VALUES(?,?,?)',[$rev,json_value($p),$actor]);
            Database::query($this->db,'UPDATE cms_layout_state SET current_revision=? WHERE id=1',[$rev]);
        }else{
            Database::query($this->db,'INSERT INTO cms_layout_locale_revisions(locale,revision,payload_json,author_id) VALUES(?,?,?,?)',[$this->locale,$rev,json_value($p),$actor]);
            Database::query($this->db,'UPDATE cms_layout_locale_state SET current_revision=? WHERE locale=?',[$rev,$this->locale]);
        }
    }
    public function save(int $expected,array $payload,string $actor,array $file):void{
        Database::tx($this->db,function()use($expected,$payload,$actor,$file){
            $this->lock($expected);$p=$this->normalize($payload);
            if($logo=$this->image($file))$p['header']['logo']=$logo;
            $this->insert($p,$expected+1,$actor);$this->audit->event($actor,'layout.save',null,['revision'=>$expected+1,'locale'=>$this->locale]);
        });
    }
    public function publish(int $expected,string $actor,bool $on):void{
        Database::tx($this->db,function()use($expected,$actor,$on){
            $this->lock($expected);if($expected<1)throw new HttpError(422,'ابتدا پیش نویس را ذخیره کنید.');
            if($this->locale==='fa')Database::query($this->db,'UPDATE cms_layout_state SET published_revision=? WHERE id=1',[$on?$expected:null]);else Database::query($this->db,'UPDATE cms_layout_locale_state SET published_revision=? WHERE locale=?',[$on?$expected:null,$this->locale]);$this->audit->event($actor,$on?'layout.publish':'layout.unpublish',null,['revision'=>$expected,'locale'=>$this->locale]);
        });
    }
    public function restore(int $expected,int $from,string $actor):void{
        Database::tx($this->db,function()use($expected,$from,$actor){$this->lock($expected);$p=$this->revision($from);if(!$p)throw new HttpError(404,'نسخه پیدا نشد.');$this->insert($p,$expected+1,$actor);$this->audit->event($actor,'layout.restore',null,['from'=>$from,'revision'=>$expected+1,'locale'=>$this->locale]);});
    }
    public function logo(string $id,bool $preview):array{
        if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new HttpError(404,'تصویر پیدا نشد.');
        $p=$preview?$this->state()['payload']:$this->published();
        if(!$p||$p['header']['logo']!==$id)throw new HttpError(404,'تصویر پیدا نشد.');
        $r=Database::query($this->db,'SELECT mime,bytes FROM cms_layout_assets WHERE id=?',[$id])->fetch();if(!$r)throw new HttpError(404,'تصویر پیدا نشد.');return $r;
    }
}
