<?php
declare(strict_types=1);
namespace Core\Modules;
use Core\Application\Context;
use Core\Core\{HttpError,Router,View};
use Core\Http\Input;
use Core\Services\{CatalogSchema,CatalogStage,CatalogStore,MediaStore};
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Catalog implements Module {
    private CatalogStore $store;private MediaStore $media;
    public function __construct(private Context $ctx){$this->store=new CatalogStore($ctx->db,$ctx->audit);$this->media=new MediaStore($ctx->db,$ctx->audit);}
    private function actor():string{return $this->ctx->auth->user()['id'];}
    private function show(string $template,array $data,string $title):void{View::show($template,$data,$title,$this->ctx->settings,$this->ctx->auth,true);}
    public function register(Router $r):void{
        $r->add('GET','admin/catalog',fn()=>$this->show('catalog',['rows'=>$this->store->list()],'محصولات'),'catalog.view');
        $r->add('GET','admin/catalog/schema',fn()=>$this->show('catalog-schema',['config'=>$this->store->config()],'ساختار کاتالوگ'),'catalog.view');
        $r->add('GET','admin/catalog/import',fn()=>$this->show('catalog-import',['limit'=>CatalogStage::limit()],'ایمپورت کاتالوگ'),'catalog.import');
        $r->add('POST','admin/catalog/preview',fn()=>$this->preview(),'catalog.import');
        $r->add('POST','admin/catalog/apply',fn()=>$this->apply(),'catalog.import');
        $r->add('POST','admin/catalog/cancel',function(){CatalogStage::clear();redirect('admin/catalog/import');},'catalog.import');
        $r->add('GET','admin/catalog/new',fn()=>$this->edit(null),'catalog.edit');
        $r->add('GET','admin/catalog/edit',function(){$id=qparam('id');$from=qparam('from');$this->edit($this->store->get($id,$from!==''?Input::revisionValue($from):null));},'catalog.view');
        $r->add('POST','admin/catalog/save',fn()=>$this->save(),'catalog.edit');
        $r->add('POST','admin/catalog/restore',function(){$id=param('id');$this->store->restore($id,Input::revision(),Input::revision('from'),$this->actor());flash('نسخه محصول بازیابی شد.');redirect('admin/catalog/edit',['id'=>$id]);},'catalog.edit');
        $r->add('POST','admin/catalog/archive',function(){$id=param('id');$this->store->archive($id,Input::revision(),Input::boolean(param('archived')),$this->actor());redirect('admin/catalog/edit',['id'=>$id]);},'catalog.edit');
    }
    private function edit(?array $product,?array $attempt=null,?string $error=null):void{
        $this->show('catalog-edit',['product'=>$product,'config'=>$product['config']??$this->store->config(),'values'=>$attempt??$product['values']??[],'history'=>$product?$this->store->history($product['id']):[],'related'=>$this->store->list(),'media'=>$this->media->options(),'formError'=>$error],$product?'ویرایش محصول':'محصول جدید');
    }
    private function save():void{
        $id=param('id');$expected=Input::revision();$raw=param('values_json');
        if(strlen($raw)>2*1024*1024)throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');
        try{$v=json_decode($raw,true,48,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');}
        if(!is_array($v)||array_is_list($v))throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');
        try{$id=$this->store->save($id,$expected,$v,$this->actor());flash('محصول ذخیره شد.');redirect('admin/catalog/edit',['id'=>$id]);}
        catch(HttpError $e){http_response_code($e->status);$p=$id!==''?$this->store->get($id):null;if($p)$p['revision']=$expected;$this->edit($p,$v,$e->getMessage());}
    }
    private function preview():void{
        CatalogStage::clear();
        try{
            $raw=CatalogStage::upload($_FILES['catalog']??[]);$doc=CatalogSchema::document($raw);$plan=$this->store->plan($doc);
            // Store only the reviewed upload, never write products or media at preview time.
            $token=(!$plan['conflicts']&&($plan['config_action']==='new'||(($plan['counts']['new']??0)+($plan['counts']['update']??0))>0))?CatalogStage::create($raw,$this->actor(),$plan['fingerprint']):null;
            $this->show('catalog-import',['plan'=>$plan,'token'=>$token,'limit'=>CatalogStage::limit()],'ایمپورت کاتالوگ');
        }catch(HttpError $e){http_response_code($e->status);$this->show('catalog-import',['formError'=>$e->getMessage(),'limit'=>CatalogStage::limit()],'ایمپورت کاتالوگ');}
    }
    private function apply():void{
        try{[$raw,$fingerprint]=CatalogStage::read(param('token'),$this->actor());$doc=CatalogSchema::document($raw);$this->store->apply($doc,$fingerprint,$this->actor());CatalogStage::clear();flash('ایمپورت کاتالوگ انجام شد.');redirect('admin/catalog');}
        catch(HttpError $e){CatalogStage::clear();http_response_code($e->status);$this->show('catalog-import',['formError'=>$e->getMessage(),'limit'=>CatalogStage::limit()],'ایمپورت کاتالوگ');}
    }
}
