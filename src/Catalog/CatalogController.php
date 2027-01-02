<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\{View,SeoLinks};
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse,JsonResponse,File\UploadedFile};
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManager};

final readonly class CatalogController
{
    public function __construct(private CatalogStore $store,private ProductLocales $locales,private ImportStage $stage,
        private View $view,private CsrfTokenManager $csrf,private ?\NikCms\Site\SiteController $site=null,private ?ChunkedEntryUpload $upload=null) {}

    /** @param array{id:int,username:string,role:string} $user @param array<string,mixed> $common */
    public function handle(string $route,Request $request,array $user,array $common): Response
    {
        $owner=$user['role']==='owner';
        $actor=$user['id'];
        $id=$request->query->getString('id');
        $locale=$request->query->getString('locale','fa');
        if(str_starts_with($route,'catalog_upload_'))return $this->chunk($route,$request,$owner,$actor);
        try {
            if ($route==='products') {
                $message=(string)($_SESSION['catalog_flash']??'');unset($_SESSION['catalog_flash']);
                $listing=$this->store->products($request->query->getString('q'),$request->query->getInt('batch',1));
                return $this->view->render('products.twig',$common+['title'=>'محصولات','products'=>$listing['rows'],'listing'=>$listing,'message'=>$message]);
            }
            if ($route==='catalog_import') {
                if (!$owner) return $this->error($common,403,'دسترسی لازم را ندارید.');
                if ($request->isMethod('POST')) {
                    if($this->postTooLarge($request))return $this->error($common,413,'اندازه درخواست از سقف میزبان بیشتر است؛ از انتقال قطعه ای استفاده کنید.');
                    if (!$this->valid($request,'catalog-import')) return $this->error($common,403,'درخواست معتبر نیست.');
                    $upload=$request->files->get('catalog');
                    if($upload instanceof UploadedFile&&in_array($upload->getError(),[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))return $this->error($common,413,'اندازه فایل از سقف بارگذاری میزبان بیشتر است؛ از انتقال قطعه ای استفاده کنید.');
                    if ($upload instanceof UploadedFile&&$upload->isValid()&&$upload->getSize()>EntryEnvelope::MAX_BYTES)return $this->error($common,413,'سقف بررسی مستقیم 8 مگابایت است؛ از انتقال قطعه ای استفاده کنید.');
                    if (!$upload instanceof UploadedFile||!$upload->isValid()) throw new \DomainException('فایل JSON معتبر انتخاب کنید.');
                    $json=$upload->getContent();
                    $source=EntryEnvelope::parse($json);
                    $plan=$this->store->preview($source);
                    $this->stage->create($json,$plan,$actor);
                    return $this->redirect('/admin/products/import');
                }
                $pending=$this->stage->read($actor);
                $plan=$pending===null?null:$this->store->preview($pending['source']);
                $stale=$pending!==null&&!hash_equals($plan['fingerprint'],$pending['fingerprint']);
                return $this->view->render('product-import.twig',$common+['title'=>'ورود اطلاعات محصولات','plan'=>$plan,'stale'=>$stale,'upload_limit'=>ChunkedEntryUpload::MAX_BYTES]);
            }
            if ($route==='catalog_commit') {
                if (!$owner||!$this->valid($request,'catalog-commit'))return $this->error($common,403,'درخواست مجاز نیست.');
                $pending=$this->stage->read($actor);
                if ($pending===null||!hash_equals($pending['fingerprint'],$request->request->getString('fingerprint'))) throw new \DomainException('پیش نمایش تغییر کرده یا منقضی شده است. دوباره فایل را بررسی کنید.');
                $selection=$request->request->has('selected')?$request->request->all('selected'):null;
                $inputLimit=(int)ini_get('max_input_vars');
                if($selection!==null&&$inputLimit>0&&count($selection)+2>=$inputLimit)throw new \DomainException('تعداد موارد انتخاب شده به سقف فرم میزبان رسیده است؛ موارد کمتری انتخاب کنید.');
                $count=$this->store->commit($pending['source'],$pending['fingerprint'],$actor,$selection);
                $this->stage->clear();
                $_SESSION['catalog_flash']=$count['new'].' محصول جدید، '.$count['updated'].' نسخه فنی جدید ثبت شد.';
                if($count['conflicts']>0||$count['unselected']>0)$_SESSION['catalog_flash'].=' '.$count['conflicts'].' تعارض و '.$count['unselected'].' مورد انتخاب نشده بدون تغییر ماند.';
                return $this->redirect('/admin/products');
            }
            $product=$this->store->product($id);
            $language=$this->locales->language($locale);
            if ($product===null||$language===null) return $this->error($common,404,'محصول یا زبان یافت نشد.');
            $draft=$this->locales->draft($id,$locale);
            if ($route==='product_edit') {
                if ($request->isMethod('POST')) {
                    if (!$this->valid($request,'product-edit:'.$id.':'.$locale))return $this->error($common,403,'درخواست معتبر نیست.');
                    $input=[];foreach(['title','slug','description','seo_title','seo_description'] as $field)$input[$field]=trim($request->request->getString($field));
                    $version=$request->request->getInt('version',-1);
                    $this->locales->save($id,$locale,$version,$request->request->getInt('source_version',-1),$input,$actor,$request->request->all('media'),$request->request->all('media_alt'));
                    return $this->redirect('/admin/products/edit',['id'=>$id,'locale'=>$locale]);
                }
                return $this->view->render('product-edit.twig',$common+['title'=>'مدیریت محصول','product'=>$product,'language'=>$language,'languages'=>$this->store->languages(),'draft'=>$draft,'history'=>$this->locales->history($id,$locale),'source_history'=>$this->store->sourceHistory($id),'media_options'=>$this->locales->mediaOptions()]);
            }
            if ($route==='product_preview') {
                if ($draft['draft_id']===null) return $this->error($common,404,'پیش نویس ذخیره نشده است.');
                return $this->view->render('product-preview.twig',$common+['title'=>'پیش نمایش محصول','product'=>$product,'language'=>$language,'draft'=>$draft]);
            }
            if ($route==='product_publish') {
                if (!$owner||!$this->valid($request,'product-publish:'.$id.':'.$locale))return $this->error($common,403,'درخواست مجاز نیست.');
                $historical=$request->request->getInt('revision_id',0);
                $this->locales->publish($id,$locale,$request->request->getInt('draft',0),$request->request->getInt('published',-1),$actor,$historical>0?$historical:null);
                return $this->redirect('/admin/products/edit',['id'=>$id,'locale'=>$locale]);
            }
            return $this->error($common,404,'صفحه یافت نشد.');
        } catch(\DomainException $e) {return $this->error($common,409,$e->getMessage());}
    }

    public function publicPage(string $locale,string $slug,array $common): Response
    {
        $record=$this->locales->published($locale,$slug);
        if ($record===null) return $this->error($common,404,'محصول منتشر نشده یا یافت نشد.');
        if($record['slug']!==$slug)return new RedirectResponse($this->view->url('/product',['locale'=>$locale,'slug'=>$record['slug']]),301);
        $variants=$this->locales->publishedLocales((string)$record['product_id']);
        $seo=SeoLinks::build($this->view,(string)($common['seo_origin']??''),'/product',$locale,$variants);
        $response=$this->view->render('public-product.twig',$common+['title'=>$record['title'],'record'=>$record,'technical'=>ProductPresentation::from($record),'shared'=>$this->site?->publicLayout($locale,null,'/product',$variants),'seo'=>$seo]);
        if($seo['noindex'])$response->headers->set('X-Robots-Tag','noindex, nofollow');
        return $response;
    }

    private function chunk(string $route,Request $request,bool $owner,int $actor):Response
    {
        if(!$owner||$this->upload===null)return $this->json(['error'=>'دسترسی لازم را ندارید.'],403);
        if($this->postTooLarge($request))return $this->json(['error'=>'اندازه قطعه از سقف درخواست میزبان بیشتر است.'],413);
        if(!$this->valid($request,'catalog-upload'))return $this->json(['error'=>'درخواست معتبر نیست.'],403);
        try{
            if($route==='catalog_upload_start')return $this->json($this->upload->begin($actor,$request->request->getInt('size',-1),$request->request->getString('digest')));
            $id=$request->request->getString('id');
            if($route==='catalog_upload_chunk'){
                $file=$request->files->get('chunk');
                if(!$file instanceof UploadedFile||!$file->isValid()||$file->getSize()>ChunkedEntryUpload::CHUNK_BYTES)return $this->json(['error'=>'قطعه فایل ناقص یا بزرگتر از سقف مجاز است.'],413);
                return $this->json($this->upload->append($actor,$id,$request->request->getInt('offset',-1),$request->request->getString('digest'),$file->getContent()));
            }
            if($route==='catalog_upload_finish'){
                $file=$this->upload->completeFile($actor,$id);
                try{
                    if($file['size']<=EntryEnvelope::MAX_BYTES){
                        $raw=file_get_contents($file['path']);
                        if(!is_string($raw))throw new \RuntimeException('Verified upload unavailable');
                        $source=EntryEnvelope::parse($raw);
                    }else $source=EntryEnvelope::parseFile($file['path']);
                    if(!hash_equals($file['digest'],$source->digest))throw new \DomainException('فایل پس از انتقال تغییر کرده است.');
                    $plan=$this->store->preview($source);
                    if(isset($raw))$this->stage->create($raw,$plan,$actor);
                    else $this->stage->createNormalized($source,$plan,$actor);
                }catch(\DomainException $e){$this->upload->clear();throw $e;}
                $this->upload->clear();
                return $this->json(['redirect'=>$this->view->url('/admin/products/import')]);
            }
            return $this->json(['error'=>'مسیر یافت نشد.'],404);
        }catch(\DomainException $e){return $this->json(['error'=>$e->getMessage()],409);}
        catch(\RuntimeException $e){error_log('NIKCMS catalog upload failed: '.get_class($e));return $this->json(['error'=>'انتقال کامل نشد؛ دوباره تلاش کنید.'],503);}
    }
    private function postTooLarge(Request $request):bool
    {
        $limit=ini_parse_quantity((string)ini_get('post_max_size'));
        return $limit>0&&(int)$request->server->get('CONTENT_LENGTH',0)>$limit;
    }
    /** @param array<string,mixed> $data */
    private function json(array $data,int $status=200):Response
    {
        return new JsonResponse($data,$status,['Cache-Control'=>'private, no-store']);
    }
    private function valid(Request $request,string $name): bool {return $this->csrf->isTokenValid(new CsrfToken($name,$request->request->getString('_csrf')));}
    /** @param array<string,string> $params */
    private function redirect(string $route,array $params=[]): Response {return new RedirectResponse($this->view->url($route,$params),303);}
    /** @param array<string,mixed> $common */
    private function error(array $common,int $status,string $message): Response {return $this->view->render('error.twig',$common+['title'=>'درخواست انجام نشد','message'=>$message],$status);}
}
