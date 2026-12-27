<?php
namespace Core\Modules;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
use Core\Core\{Auth,Audit,LayoutStore,Router,Settings,View,HttpError};
final class Layout{
    private LayoutStore $store;
    public function __construct(PDO $db,private Settings $settings,private Auth $auth,Audit $audit){$this->store=new LayoutStore($db,$audit);}
    private function actor():string{return $this->auth->user()['id'];}
    private function edit(?string $error=null,?array $attempt=null,?int $expected=null):void{
        View::show('layout-editor',['state'=>$this->store->state(),'pages'=>$this->store->pages(),'history'=>$this->store->history(),'preset'=>LayoutStore::preset(),'formError'=>$error,'attempt'=>$attempt,'expected'=>$expected],'چیدمان و منوها',$this->settings,$this->auth,true);
    }
    private function revision(string $key='revision'):int{$s=param($key);if(!ctype_digit($s)||strlen($s)>9)throw new HttpError(422,'نسخه نامعتبر است.');return (int)$s;}
    public function register(Router $r):void{
        $r->add('GET','admin/layout',fn()=>$this->edit(),'layout.view');
        $r->add('POST','admin/layout/save',function(){
            $attempt=null;$expected=null;
            try{
                $expected=$this->revision();$json=param('payload');
                if(strlen($json)>300000)throw new HttpError(422,'حجم چیدمان بیش از ظرفیت مجاز است.');
                try{$attempt=json_decode($json,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new HttpError(422,'ساختار چیدمان نامعتبر است.');}
                if(!is_array($attempt))throw new HttpError(422,'ساختار چیدمان نامعتبر است.');
                $this->store->save($expected,$attempt,$this->actor(),$_FILES['logo']??[]);
                flash('پیش نویس چیدمان ذخیره شد.');redirect('admin/layout');
            }catch(HttpError $e){http_response_code($e->status);$this->edit($e->getMessage(),is_array($attempt)?$attempt:null,$expected);}
        },'layout.edit');
        foreach(['publish'=>true,'unpublish'=>false] as $action=>$on)$r->add('POST','admin/layout/'.$action,function()use($on){try{$this->store->publish($this->revision(),$this->actor(),$on);flash($on?'چیدمان منتشر شد.':'انتشار چیدمان لغو شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/layout');},'layout.publish');
        $r->add('POST','admin/layout/restore',function(){try{$this->store->restore($this->revision(),$this->revision('from'),$this->actor());flash('نسخه قبلی به عنوان پیش نویس جدید بازیابی شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/layout');},'layout.edit');
        $r->add('GET','admin/layout/preview',function(){
            $p=$this->store->state()['payload'];$mode=qparam('mode','desktop');$mode=in_array($mode,['desktop','tablet','mobile'],true)?$mode:'desktop';
            View::show('layout-preview',['siteLayout'=>$p,'layoutTargets'=>$this->store->publicTargets(),'layoutPreview'=>true,'previewMode'=>$mode,'layoutPage'=>true],'پیش نمایش چیدمان',$this->settings,$this->auth,false,true);
        },'layout.view');
        $r->add('GET','layout/logo',function(){
            $mode=qparam('preview');$preview=$mode==='1';$pagePreview=$mode==='published';
            if($preview&&!$this->auth->can('layout.view'))throw new HttpError(403,'دسترسی لازم را ندارید.');
            if($pagePreview&&!$this->auth->can('content.view'))throw new HttpError(403,'دسترسی لازم را ندارید.');
            if(!$preview&&!$pagePreview&&$this->settings->get('public_status')!=='public')throw new HttpError(404,'تصویر در دسترس نیست.');
            $row=$this->store->logo(qparam('id'),$preview);
            header('Content-Type: '.$row['mime']);header('X-Robots-Tag: noindex');header('Content-Length: '.strlen($row['bytes']));echo $row['bytes'];
        });
    }
}
