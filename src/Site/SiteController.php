<?php
declare(strict_types=1);
namespace NikCms\Site;

use NikCms\Core\{View,SeoLinks};
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse,JsonResponse,File\UploadedFile};
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManager};

final readonly class SiteController
{
    public function __construct(private SiteStore $store,private View $view,private CsrfTokenManager $csrf,private MediaStore $media){}
    /** @param array{id:int,username:string,role:string} $user @param array<string,mixed> $common */
    public function handle(string $route,Request $request,array $user,array $common):Response
    {
        $owner=$user['role']==='owner';
        $locale=$request->query->getString('locale','fa');$key=$request->query->getString('key','home');
        try{
            if($route==='site_product_targets'){
                // Private read only: both signed-in roles may edit drafts.
                try{$results=$this->store->productTargets($request->query->getString('q'));}
                catch(\DomainException $e){return new JsonResponse(['error'=>$e->getMessage()],422,['Cache-Control'=>'private, no-store']);}
                return new JsonResponse($results,200,['Cache-Control'=>'private, no-store']);
            }
            if($route==='site_media_edit'){
                if(!$owner||!$this->valid($request,'site-media-edit'))return $this->error($common,403,'درخواست مجاز نیست.');
                $id=$request->request->getInt('id');
                $this->media->configureMetadata($id,$request->request->getString('label'),$request->request->getString('description'),$request->request->getString('alt_hint'),$request->request->getString('expected'),$user['id']);
                return $this->redirect('/admin/site/media',['edit'=>(string)$id]);
            }
            if($route==='site_media_remove'){
                if(!$owner||!$this->valid($request,'site-media-remove'))return $this->error($common,403,'درخواست مجاز نیست.');
                $this->media->removeUnused($request->request->getInt('id'),$user['id']);
                return $this->redirect('/admin/site/media');
            }
            if($route==='site_media'){
                if($request->isMethod('POST')){
                    if(!$owner||!$this->valid($request,'site-media'))return $this->error($common,403,'درخواست مجاز نیست.');
                    $file=$request->files->get('image');
                    if(!$file instanceof UploadedFile||!$file->isValid()||$file->getSize()>MediaStore::MAX_BYTES)throw new \DomainException('تصویر یا سند معتبر و حداکثر 6 مگابایت انتخاب کنید.');
                    $this->media->add($file->getContent(),$request->request->getString('label'),$user['id']);
                    return $this->redirect('/admin/site/media');
                }
                $selected=null;$usage=null;$edit=$request->query->getInt('edit',0);
                if($edit>0){
                    $selected=$this->media->find($edit);
                    if($selected===null)return $this->error($common,404,'فایل یافت نشد.');
                    $selected['expected']=MediaStore::metadataFingerprint($selected);
                    $usage=$this->media->usage($edit);
                }
                return $this->view->render('site-media.twig',$common+['title'=>'کتابخانه رسانه','media'=>$this->media->list(),'selected'=>$selected,'usage'=>$usage]);
            }
            if($route==='site_language_edit'){
                if(!$owner||!$this->valid($request,'site-language-edit'))return $this->error($common,403,'درخواست مجاز نیست.');
                $code=$request->request->getString('code');
                $this->store->configureLanguage($code,$request->request->getString('label'),$request->request->getString('direction'),$request->request->getInt('enabled',-1),$request->request->getInt('sort_order',-1),$request->request->getString('expected'),$user['id']);
                return $this->redirect('/admin/site/languages',['edit'=>$code]);
            }
            if($route==='site_languages'){
                if(!$owner)return $this->error($common,403,'دسترسی لازم را ندارید.');
                if($request->isMethod('POST')){
                    if(!$this->valid($request,'site-language'))return $this->error($common,403,'درخواست معتبر نیست.');
                    $this->store->addLanguage($request->request->getString('code'),$request->request->getString('label'),$request->request->getString('direction'),$user['id'],$request->request->getInt('sort_order',100));
                    return $this->redirect('/admin/site/languages');
                }
                $languages=$this->store->languages(false);$selected=null;$edit=$request->query->getString('edit');
                if($edit!==''){
                    foreach($languages as $lang)if($lang['code']===$edit){$selected=$lang+['expected'=>SiteStore::languageFingerprint($lang)];break;}
                    if($selected===null)return $this->error($common,404,'زبان یافت نشد.');
                }
                return $this->view->render('site-languages.twig',$common+['title'=>'زبان های سایت','languages'=>$languages,'selected'=>$selected]);
            }
            $language=$this->store->language($locale);
            if(!TemplateRegistry::valid($key)||$language===null)return $this->error($common,404,'قالب یا زبان یافت نشد.');
            $state=$this->store->draft($key,$locale);
            if($route==='site_edit'){
                if($request->isMethod('POST')){
                    if(!$this->valid($request,'site-edit:'.$key.':'.$locale))return $this->error($common,403,'درخواست معتبر نیست.');
                    if($key===TemplateRegistry::SHARED&&$request->request->getString('layout_complete')!=='1')throw new \DomainException('فرم کامل دریافت نشده است؛ محدودیت ورودی میزبان را بررسی کنید.');
                    $input=[];foreach(array_keys(TemplateRegistry::empty($key)) as $field){
                        $input[$field]=in_array($field,['header','footer','external','collections'],true)?$request->request->all($field):$request->request->getString($field);
                    }
                    if($key===TemplateRegistry::SHARED&&$input['logo_id']!==''&&!$this->media->exists((int)$input['logo_id']))throw new \DomainException('لوگو یافت نشد.');
                    $this->store->save($key,$locale,$request->request->getInt('version',-1),$input,$user['id']);
                    return $this->redirect('/admin/site/edit',['key'=>$key,'locale'=>$locale]);
                }
                $targets=$key===TemplateRegistry::SHARED?$this->store->productTargets():['rows'=>[],'more'=>false];
                return $this->view->render('site-edit.twig',$common+['title'=>'صفحات و ناوبری سایت','key'=>$key,'language'=>$language,'languages'=>$this->store->languages(),'pages'=>TemplateRegistry::PAGES,'state'=>$state,'history'=>$this->store->history($key,$locale),'media'=>in_array($key,[TemplateRegistry::SHARED,'home'],true)?$this->imageChoices($key,$state['data']):[],'targets'=>$targets['rows'],'target_more'=>$targets['more'],'collection_keys'=>CatalogCollections::KEYS,'collection_facets'=>$key===TemplateRegistry::SHARED?$this->store->catalogFacets($locale):[],'selected_targets'=>$key===TemplateRegistry::SHARED?$this->store->selectedProductTargets($state['data']):[]]);
            }
            if($route==='site_publish'){
                if(!$owner||!$this->valid($request,'site-publish:'.$key.':'.$locale))return $this->error($common,403,'درخواست مجاز نیست.');
                $this->store->publish($key,$locale,$request->request->getInt('version',-1),$request->request->getInt('revision_id',0),$user['id']);
                return $this->redirect('/admin/site/edit',['key'=>$key,'locale'=>$locale]);
            }
            if($route==='site_preview'){
                if($state['draft_id']===null)return $this->error($common,404,'پیش نویس ذخیره نشده است.');
                $page=$key===TemplateRegistry::SHARED?($this->store->published('home',$locale)??['title'=>$state['data']['brand'],'slug'=>'home','lead'=>'','body'=>$state['data']['tagline'],'seo_title'=>'','seo_description'=>'']):$state['data'];
                $layout=$key===TemplateRegistry::SHARED?$state['data']:$this->store->published(TemplateRegistry::SHARED,$locale);
                return $this->renderPage($page,$language,$layout,$common,true,$key);
            }
            return $this->error($common,404,'صفحه یافت نشد.');
        }catch(\DomainException $e){return $this->error($common,409,$e->getMessage());}
    }
    /** @param array<string,mixed> $common */
    public function publicPage(string $locale,string $slug,array $common):Response
    {
        $language=$this->store->language($locale);
        $key=$this->store->keyForSlug($locale,$slug);
        if($language===null||$key===null)return $this->error($common,404,'صفحه یافت نشد.');
        $page=$this->store->published($key,$locale);
        if($page===null)return $this->error($common,404,'صفحه یافت نشد.');
        if($page['slug']!==$slug)return new RedirectResponse($this->view->url('/page',['locale'=>$locale,'slug'=>$page['slug']]),301);
        return $this->renderPage($page,$language,$this->store->published(TemplateRegistry::SHARED,$locale),$common,false,$key);
    }
    /** @param array<string,mixed> $page @param array<string,mixed> $language @param array<string,mixed>|null $layout @param array<string,mixed> $common */
    private function renderPage(array $page,array $language,?array $layout,array $common,bool $preview,string $key):Response
    {
        $variants=$preview?[]:$this->store->publishedLocales($key);
        $shared=$this->publicLayout($language['code'],$layout,'/page',$variants,$preview&&$key===TemplateRegistry::SHARED);
        $seo=$preview?SeoLinks::nonIndexable():SeoLinks::build($this->view,(string)($common['seo_origin']??''),'/page',(string)$language['code'],$variants);
        $hero=null;
        if($key==='home'&&(int)($page['hero_id']??0)>0){
            $media=$this->media->find((int)$page['hero_id']);
            if($media!==null&&in_array($media['mime'],['image/png','image/jpeg','image/webp'],true))$hero=$media;
        }
        $response=$this->view->render($key==='home'?'public-home.twig':'public-page.twig',$common+['title'=>$page['title'],'record'=>$page,'language'=>$language,'shared'=>$shared,'preview'=>$preview,'key'=>$key,'seo'=>$seo,'hero'=>$hero]);
        if($seo['noindex'])$response->headers->set('X-Robots-Tag','noindex, nofollow');
        if($preview)$response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
    /** @param array<string,mixed>|null $layout @param list<array{locale:string,slug:string}> $variants @return array<string,mixed> */
    public function publicLayout(string $locale,?array $layout=null,string $route='',array $variants=[],bool $layoutPreview=false,string $collectionKey=''):array
    {
        $layout??=$this->store->published(TemplateRegistry::SHARED,$locale);
        $layout??=TemplateRegistry::empty(TemplateRegistry::SHARED);
        $home=$this->store->published('home',$locale);
        $logo=(int)($layout['logo_id']??0);
        $layout['logo_url']=$logo>0&&$this->media->exists($logo)?$this->view->url('/media',['id'=>(string)$logo]):null;
        $layout['home_url']=$home===null?null:$this->view->url('/page',['locale'=>$locale,'slug'=>$home['slug']]);
        $layout['external']=$layout['external']??[];
        $layout['social']=[];
        foreach(['instagram'=>'Instagram','linkedin'=>'LinkedIn','aparat'=>'Aparat','whatsapp'=>'WhatsApp'] as $platform=>$label){
            $url=$layout['social_'.$platform]??'';
            if($url!=='')$layout['social'][]=['label'=>$label,'url'=>$url];
        }
        $layout['catalog_url']=$this->view->url('/products',['locale'=>$locale]);
        $collectionSource=$layoutPreview?($this->store->published(TemplateRegistry::SHARED,$locale)['collections']??[]):($layout['collections']??[]);
        $layout['collections']=$this->store->availableCollections($locale,$collectionSource);
        foreach($layout['collections'] as $key=>&$collection)$collection['url']=$this->view->url('/products',['locale'=>$locale,'collection'=>$key]);
        unset($collection);
        $layout['contact_url']=$this->targetUrl('contact',$locale);
        $layout['legal']=[];
        foreach(['privacy','terms'] as $key){
            $url=$this->targetUrl($key,$locale);
            if($url!==null)$layout['legal'][$key]=$url;
        }
        $layout['phone_url']=null;
        $phone=str_replace([' ','(',')','-'],'',(string)$layout['phone']);
        if(preg_match('/\A\+?[0-9]{3,20}\z/',$phone))$layout['phone_url']='tel:'.$phone;
        $layout['language_links']=[];$layout['catalog_variant_scopes']=[];$layout['current_language']=$this->store->language($locale);
        $published=[];foreach($variants as $variant)$published[$variant['locale']]=$variant['slug'];
        foreach($this->store->languages() as $lang){
            $code=(string)$lang['code'];
            if($code===$locale)continue;
            if($route==='/products'){
                $scope=[];
                if($collectionKey!==''){
                    $other=$this->store->published(TemplateRegistry::SHARED,$code);
                    if(!isset($other['collections'][$collectionKey]))continue;
                    $available=$this->store->availableCollections($code,[$collectionKey=>$other['collections'][$collectionKey]]);
                    if(!isset($available[$collectionKey]))continue;
                    $scope=$available[$collectionKey]['filters'];
                }
                $layout['catalog_variant_scopes'][$code]=$scope;
                $url=$this->view->url('/products',['locale'=>$code]+($collectionKey!==''?['collection'=>$collectionKey]:[]));
            }
            elseif(in_array($route,['/page','/product'],true)&&isset($published[$code]))$url=$this->view->url($route,['locale'=>$code,'slug'=>$published[$code]]);
            else continue;
            $layout['language_links'][]=['code'=>$code,'label'=>$lang['label'],'direction'=>$lang['direction'],'url'=>$url];
        }
        $layout['ui']=$locale==='fa'
            ?['lang'=>'fa','navigation'=>'منوی اصلی','menu'=>'منو','search'=>'جستجوی محصولات','language'=>'زبان سایت','quick'=>'دسترسی سریع','contact'=>'تماس','contact_page'=>'تماس با ما','privacy'=>'حریم خصوصی','terms'=>'شرایط استفاده']
            :['lang'=>'en','navigation'=>'Main navigation','menu'=>'Menu','search'=>'Search products','language'=>'Site language','quick'=>'Quick links','contact'=>'Contact','contact_page'=>'Contact us','privacy'=>'Privacy','terms'=>'Terms of use'];

        foreach(['header','footer'] as $zone)$layout[$zone]=$this->publishedMenu($layout[$zone],$locale,$layout['collections']);
        foreach($layout['legal'] as $key=>$url)foreach($layout['footer'] as $link)if($link['url']===$url)unset($layout['legal'][$key]);
        return $layout;
    }
    /** @param array<string,mixed> $common */
    public function home(string $locale,array $common):Response
    {
        if($this->store->language($locale)===null)return $this->error($common,404,'زبان یافت نشد.');
        $page=$this->store->published('home',$locale);
        if($page===null)return $this->view->render('private.twig',$common);
        return $this->publicPage($locale,$page['slug'],$common);
    }
    /** @param list<array<string,mixed>> $nodes @param array<string,array<string,mixed>> $collections @return list<array<string,mixed>> */
    private function publishedMenu(array $nodes,string $locale,array $collections,int $depth=1):array
    {
        if($depth>3)return [];
        $links=[];
        foreach($nodes as $node){
            $url=$this->targetUrl($node['target'],$locale,$collections);
            $children=$this->publishedMenu($node['children']??[],$locale,$collections,$depth+1);
            if($url!==null||$children!==[])$links[]=['label'=>$node['label'],'url'=>$url,'children'=>$children];
        }
        return $links;
    }
    /** @param array<string,array<string,mixed>> $collections */
    private function targetUrl(string $target,string $locale,array $collections=[]):?string
    {
        $collection=CatalogCollections::targetKey($target);
        if($collection!==null)return isset($collections[$collection])?(string)$collections[$collection]['url']:null;
        if($target==='catalog')return $this->view->url('/products',['locale'=>$locale]);
        if(str_starts_with($target,'product:')){
            $slug=$this->store->productSlug(substr($target,8),$locale);
            return $slug===null?null:$this->view->url('/product',['locale'=>$locale,'slug'=>$slug]);
        }
        if(!isset(TemplateRegistry::PAGES[$target]))return null;
        $doc=$this->store->published($target,$locale);
        return $doc===null?null:$this->view->url('/page',['locale'=>$locale,'slug'=>$doc['slug']]);
    }
    /** @param array<string,mixed> $document @return list<array<string,mixed>> */
    private function imageChoices(string $key,array $document):array
    {
        $choices=array_values(array_filter($this->media->list(),static fn(array $m):bool=>$m['mime']!=='application/pdf'));
        $id=(int)($document[$key==='home'?'hero_id':'logo_id']??0);
        if($id>0&&!in_array($id,array_map(static fn(array $m):int=>(int)$m['id'],$choices),true)){
            $selected=$this->media->find($id);
            if($selected!==null&&$selected['mime']!=='application/pdf')$choices[]=$selected;
        }
        return $choices;
    }
    /** @param array<string,mixed>|null $user */
    public function image(int $id,?array $user,Request $request):Response
    {
        $record=$this->media->find($id);
        if($record===null)return new Response('',404);
        $public=$this->media->publicReference($id);
        if($user===null&&!$public)return new Response('',404);
        // Authorization and checksum are checked even when the client has an ETag.
        // In particular, an unpublished or revoked asset can never return 304 to a visitor.
        $variant=$request->query->getString('variant','');
        if(!in_array($variant,['','thumb'],true)||($variant==='thumb'&&$record['mime']==='application/pdf'))return new Response('',404);
        $asset=$variant==='thumb'?$this->media->thumbnail($record):['content'=>$this->media->content($record),'mime'=>$record['mime'],'digest'=>$record['digest'],'derived'=>false];
        $response=new Response($asset['content'],200,['Content-Type'=>$asset['mime'],'Content-Disposition'=>$asset['mime']==='application/pdf'?'attachment; filename="document-'.$id.'.pdf"':'inline','Cache-Control'=>'private, no-store','Vary'=>'Cookie','X-Robots-Tag'=>'noindex, nofollow','X-NIKCMS-Media-Variant'=>$asset['derived']?'thumbnail':'original']);
        if($public){$response->setEtag((string)$asset['digest']);$response->isNotModified($request);}
        return $response;
    }
    private function valid(Request $r,string $id):bool{return $this->csrf->isTokenValid(new CsrfToken($id,$r->request->getString('_csrf')));}
    /** @param array<string,string> $params */
    private function redirect(string $path,array $params=[]):Response{return new RedirectResponse($this->view->url($path,$params),303);}
    /** @param array<string,mixed> $common */
    private function error(array $common,int $status,string $message):Response{return $this->view->render('error.twig',$common+['title'=>'درخواست انجام نشد','message'=>$message],$status);}
}
