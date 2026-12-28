<?php
declare(strict_types=1);
namespace Core\Modules;
use Core\Application\Context;
use Core\Core\{Router,View,PageStore,HttpError};
use Core\Services\{MediaStore,Blocks};
use Core\Http\Input;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Media implements Module {
    private MediaStore $store;
    public function __construct(private Context $ctx){$this->store=new MediaStore($ctx->db,$ctx->audit);}
    public function register(Router $r):void{
        $r->add('GET','admin/media',fn()=>View::show('media',['rows'=>$this->store->list()],'کتابخانه رسانه',$this->ctx->settings,$this->ctx->auth,true),'content.view');
        $r->add('POST','admin/media/upload',function(){
            try{$this->store->upload($_FILES['upload']??[],param('label'),$this->ctx->auth->user()['id']);flash('رسانه ثبت شد.');}catch(HttpError $e){flash($e->getMessage(),'danger');}
            redirect('admin/media');
        },'content.edit');
        $r->add('POST','admin/media/archive',function(){
            $this->store->archive(param('id'),Input::boolean(param('archived')),$this->ctx->auth->user()['id']);flash('وضعیت رسانه تغییر کرد.');redirect('admin/media');
        },'content.edit');
        $r->add('GET','admin/media/options',function(){header('Content-Type: application/json; charset=utf-8');header('X-Robots-Tag: noindex, nofollow');echo json_value($this->store->options());},'content.view');
        $r->add('GET','admin/media/view',fn()=>$this->store->send(qparam('id')),'content.view');
        $r->add('GET','media',function(){
            if($this->ctx->settings->get('public_status')!=='public')throw new HttpError(404,'رسانه پیدا نشد.');
            $slug=qparam('slug');$id=qparam('id');
            if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))throw new HttpError(404,'رسانه پیدا نشد.');
            $entry=(new PageStore($this->ctx->db,$this->ctx->audit))->published($slug);
            if(!$entry||!Blocks::references($entry['payload'],$id))throw new HttpError(404,'رسانه پیدا نشد.');
            $this->store->send($id);
        });
    }
}
