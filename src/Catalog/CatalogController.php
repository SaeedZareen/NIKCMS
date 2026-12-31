<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\View;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse,File\UploadedFile};
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManager};

final readonly class CatalogController
{
    public function __construct(private CatalogStore $store,private ProductLocales $locales,private ImportStage $stage,
        private View $view,private CsrfTokenManager $csrf,private ?\NikCms\Site\SiteController $site=null) {}

    /** @param array{id:int,username:string,role:string} $user @param array<string,mixed> $common */
    public function handle(string $route,Request $request,array $user,array $common): Response
    {
        $owner=$user['role']==='owner';
        $actor=$user['id'];
        $id=$request->query->getString('id');
        $locale=$request->query->getString('locale','fa');
        try {
            if ($route==='products') {
                $message=(string)($_SESSION['catalog_flash']??'');unset($_SESSION['catalog_flash']);
                return $this->view->render('products.twig',$common+['title'=>'محصولات','products'=>$this->store->products(),'message'=>$message]);
            }
            if ($route==='catalog_import') {
                if (!$owner) return $this->error($common,403,'دسترسی لازم را ندارید.');
                if ($request->isMethod('POST')) {
                    if (!$this->valid($request,'catalog-import')) return $this->error($common,403,'درخواست معتبر نیست.');
                    $upload=$request->files->get('catalog');
                    if (!$upload instanceof UploadedFile||!$upload->isValid()||$upload->getSize()>8*1024*1024) throw new \DomainException('فایل JSON معتبر و حداکثر 8 مگابایت انتخاب کنید.');
                    $json=$upload->getContent();
                    $source=EntryEnvelope::parse($json);
                    $plan=$this->store->preview($source);
                    $this->stage->create($json,$plan,$actor);
                    return $this->redirect('/admin/products/import');
                }
                $pending=$this->stage->read($actor);
                $plan=$pending===null?null:$this->store->preview($pending['source']);
                $stale=$pending!==null&&!hash_equals($plan['fingerprint'],$pending['fingerprint']);
                return $this->view->render('product-import.twig',$common+['title'=>'ورود اطلاعات محصولات','plan'=>$plan,'stale'=>$stale]);
            }
            if ($route==='catalog_commit') {
                if (!$owner||!$this->valid($request,'catalog-commit'))return $this->error($common,403,'درخواست مجاز نیست.');
                $pending=$this->stage->read($actor);
                if ($pending===null||!hash_equals($pending['fingerprint'],$request->request->getString('fingerprint'))) throw new \DomainException('پیش نمایش تغییر کرده یا منقضی شده است. دوباره فایل را بررسی کنید.');
                $selection=$request->request->has('selected')?$request->request->all('selected'):null;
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
                    $this->locales->save($id,$locale,$version,$request->request->getInt('source_version',-1),$input,$actor,$request->request->all('media'));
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
        return $this->view->render('public-product.twig',$common+['title'=>$record['title'],'record'=>$record,'shared'=>$this->site?->publicLayout($locale)]);
    }

    private function valid(Request $request,string $name): bool {return $this->csrf->isTokenValid(new CsrfToken($name,$request->request->getString('_csrf')));}
    /** @param array<string,string> $params */
    private function redirect(string $route,array $params=[]): Response {return new RedirectResponse($this->view->url($route,$params),303);}
    /** @param array<string,mixed> $common */
    private function error(array $common,int $status,string $message): Response {return $this->view->render('error.twig',$common+['title'=>'درخواست انجام نشد','message'=>$message],$status);}
}
