<?php
namespace Core\Modules;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
use Core\Services\{Blocks,MediaStore};
use Core\Core\{Auth,Audit,ContentStore,PageStore,Locale,HttpError,Router,Settings,View,LayoutStore};
final class Content implements Module {
    private PageStore $store;private LayoutStore $layout;private MediaStore $media;
    public function __construct(PDO $db,private Settings $settings,private Auth $auth,Audit $audit){$this->store=new PageStore($db,$audit);$this->layout=new LayoutStore($db,$audit);$this->media=new MediaStore($db,$audit);}
    private function admin(string $template,array $data=[],string $title=''):void{View::show($template,$template==='page-edit'?$data+['mediaOptions'=>$this->media->options()]:$data,$title,$this->settings,$this->auth,true);}
    private function actor():string{return $this->auth->user()['id'];}
    public function register(Router $r):void{
        $r->add('GET','',fn()=>$this->home());
        $r->add('GET','page',fn()=>$this->publicPage());
        $r->add('GET','admin/pages',fn()=>$this->admin('pages',['rows'=>$this->store->list()],'صفحات پایه'),'content.view');
        $r->add('GET','admin/pages/new',fn()=>$this->admin('page-edit',['entry'=>null,'history'=>[]],'صفحه جدید'),'content.edit');
        $r->add('GET','admin/pages/edit',function(){$id=qparam('id');$entry=$this->store->get($id);$this->admin('page-edit',['entry'=>$entry,'history'=>$this->store->history($id),'variants'=>$this->store->variants($id)],'ویرایش صفحه');},'content.view');
        $r->add('GET','admin/pages/translate',function(){$id=qparam('id');$entry=$this->store->translationDraft($id);$this->admin('page-edit',['entry'=>$entry,'history'=>$this->store->history($id),'variants'=>$this->store->variants($id)],'ویرایش صفحه');},'content.edit');
        $r->add('POST','admin/pages/save',fn()=>$this->save(),'content.edit');
        $r->add('POST','admin/pages/publish',fn()=>$this->publish(true),'content.publish');
        $r->add('POST','admin/pages/unpublish',fn()=>$this->publish(false),'content.publish');
        $r->add('POST','admin/pages/restore',fn()=>$this->restore(),'content.edit');
        $r->add('GET','admin/pages/preview',function(){$entry=$this->store->get(qparam('id'));View::show('public-page',['entry'=>$entry,'preview'=>true,'logoPreviewPublished'=>true,'siteLayout'=>$this->layout->published(),'layoutTargets'=>$this->layout->publicTargets(),'layoutPage'=>true],Locale::forContent('پیش نمایش: ').$entry['title'],$this->settings,$this->auth,false,true);},'content.view');
    }
    private function save():void{
        $id=param('id');$revision=0;$target=$id!==''?'admin/pages/edit':'admin/pages/new';$params=$id!==''?['id'=>$id]:[];
        try{$revision=\Core\Http\Input::revision('revision','0');[$title,$payload]=ContentStore::formPayload();$raw=param('blocks','');$prior=$id!==''?$this->store->translationDraft($id):[];$old=$prior['payload']??[];if($raw===''){$payload['blocks']=$old['blocks']??[];}else{$payload['blocks']=Blocks::validate($raw,fn($mid)=>$this->media->kind($mid,Blocks::references($old,$mid)));}$id=$this->store->save($id!==''?$id:null,$revision,$title,$payload,$this->actor());flash('پیش نویس ذخیره شد.');redirect('admin/pages/edit',['id'=>$id]);}
        catch(HttpError $e){
            // Preserve submitted inputs on validation errors, do not discard work.
            $entry=$id!==''&&valid_uuid($id)?$this->store->translationDraft($id):null;
            $attempt=['title'=>param('title'),'slug'=>param('slug'),'body'=>param('body'),'seo_title'=>param('seo_title'),'seo_description'=>param('seo_description'),'blocks_json'=>param('blocks','')];
            http_response_code($e->status);$this->admin('page-edit',['entry'=>$entry,'history'=>$entry?$this->store->history($id):[],'variants'=>$entry?$this->store->variants($id):[],'attempt'=>$attempt,'expected'=>$revision,'formError'=>$e->getMessage()],'ویرایش صفحه');
        }
    }
    private function publish(bool $on):void{
        $id=param('id');try{$this->store->publish($id,\Core\Http\Input::revision(),$this->actor(),$on);flash($on?'صفحه منتشر شد.':'انتشار صفحه لغو شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/pages/edit',['id'=>$id]);
    }
    private function restore():void{
        $id=param('id');try{$this->store->restore($id,\Core\Http\Input::revision(),\Core\Http\Input::revision('from'),$this->actor());flash('نسخه قبلی به عنوان پیش نویس جدید بازیابی شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}redirect('admin/pages/edit',['id'=>$id]);
    }
    private function home():void{
        $online=$this->settings->get('public_status')==='public';
        if(!$online)http_response_code(503);
        View::show('public-home',['online'=>$online,'rows'=>$online?$this->store->publicList():[],'siteLayout'=>$online?$this->layout->published():null,'layoutTargets'=>$online?$this->layout->publicTargets():[],'layoutPage'=>false],$this->settings->get('site_name'),$this->settings,null,false,true);
    }
    private function publicPage():void{
        if($this->settings->get('public_status')!=='public')throw new HttpError(404,'صفحه در دسترس نیست.');
        $slug=qparam('slug');if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))throw new HttpError(404,'صفحه پیدا نشد.');
        $entry=$this->store->published($slug);if(!$entry)throw new HttpError(404,'صفحه پیدا نشد.');
        View::show('public-page',['entry'=>$entry,'preview'=>false,'siteLayout'=>$this->layout->published(),'layoutTargets'=>$this->layout->publicTargets(),'layoutPage'=>true,'languageVariants'=>$this->store->variants($entry['id']),'metaDescription'=>$entry['payload']['seo_description']??''],$entry['payload']['seo_title']?:$entry['title'],$this->settings,null,false,false);
    }
}
