<?php
declare(strict_types=1);
namespace NikCms\Core;

use NikCms\Auth\Authentication;
use NikCms\Site\{SiteSchema,SiteStore,SiteController,MediaStore,MediaMetadataSchema};
use NikCms\Catalog\{CatalogSchema,CatalogHistorySchema,CatalogStore,ProductLocales,ImportStage,ChunkedEntryUpload,CatalogController,PublicCatalog,PublicCatalogController};
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\Routing\{Route,RouteCollection,RequestContext};
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\Exception\{MethodNotAllowedException,ResourceNotFoundException};
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManager};
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Constraints as Assert;

final class Kernel
{
    private View $view;
    private Config $config;
    private CsrfTokenManager $csrf;

    public function __construct(private readonly string $root, string $base)
    {
        $this->csrf = new CsrfTokenManager();
        $this->config = new Config($root.'/storage');
        $this->view = new View($root,$this->csrf,$base);
    }

    public static function routes(): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ([
            'home'=>['/',['GET']],
            'install'=>['/install',['GET','POST']],
            'login'=>['/login',['GET','POST']],
            'logout'=>['/logout',['POST']],
            'dashboard'=>['/admin',['GET']],
            'appearance'=>['/admin/appearance',['GET','POST']],
            'site_seo'=>['/admin/site/seo',['GET','POST']],
            'upgrade'=>['/admin/upgrade',['GET','POST']],
            'products'=>['/admin/products',['GET']],
            'catalog_import'=>['/admin/products/import',['GET','POST']],
            'catalog_commit'=>['/admin/products/import/commit',['POST']],
            'catalog_upload_start'=>['/admin/products/import/upload/start',['POST']],
            'catalog_upload_chunk'=>['/admin/products/import/upload/chunk',['POST']],
            'catalog_upload_finish'=>['/admin/products/import/upload/finish',['POST']],
            'product_edit'=>['/admin/products/edit',['GET','POST']],
            'product_preview'=>['/admin/products/preview',['GET']],
            'product_publish'=>['/admin/products/publish',['POST']],
            'public_product'=>['/product',['GET']],
            'public_catalog'=>['/products',['GET']],
            'public_page'=>['/page',['GET']],
            'public_media'=>['/media',['GET']],
            'site_media'=>['/admin/site/media',['GET','POST']],
            'site_media_remove'=>['/admin/site/media/remove',['POST']],
            'site_media_edit'=>['/admin/site/media/edit',['POST']],
            'site_edit'=>['/admin/site/edit',['GET','POST']],
            'site_product_targets'=>['/admin/site/product-targets',['GET']],
            'site_preview'=>['/admin/site/preview',['GET']],
            'site_publish'=>['/admin/site/publish',['POST']],
            'site_languages'=>['/admin/site/languages',['GET','POST']],
            'site_language_edit'=>['/admin/site/languages/edit',['POST']],
        ] as $name=>[$path,$methods]) {
            $routes->add($name,new Route($path, methods:$methods));
        }
        return $routes;
    }

    public function handle(Request $request): Response
    {
        $route = $request->query->getString('r','/');
        $context = new RequestContext();
        $context->setMethod($request->getMethod());
        try {
            $match = (new UrlMatcher(self::routes(),$context))->match($route);
        } catch (MethodNotAllowedException $e) {
            $r=$this->view->render('error.twig',['title'=>'روش نامعتبر','message'=>'روش درخواست مجاز نیست.'],405);
            $r->headers->set('Allow',implode(', ',$e->getAllowedMethods()));
            return $r;
        } catch (ResourceNotFoundException) {
            return $this->view->render('error.twig',['title'=>'یافت نشد','message'=>'صفحه مورد نظر یافت نشد.'],404);
        }
        $name = $match['_route'];
        if (!$this->config->exists()) {
            if ($name !== 'install') return $this->redirect('/install');
            return $this->install($request);
        }
        if ($name === 'install') return $this->view->render('error.twig',['title'=>'نصب انجام شده','message'=>'راه اندازی اولیه قبلا انجام شده است.'],409);
        $db=Database::connect($this->config->db());
        $schema=(int)$db->query('SELECT MAX(version) FROM nk_schema')->fetchColumn();
        if (!in_array($schema,[1,2,3,CatalogHistorySchema::VERSION,MediaMetadataSchema::VERSION],true)) {
            return $this->view->render('error.twig',['title'=>'نیاز به بررسی ساختار','message'=>'ساختار دیتابیس با این نسخه سازگار نیست.'],503);
        }
        $auth=new Authentication($db,$this->config->storage);
        $settings=new Settings($db);
        $user=$auth->user();
        $site=$settings->get('site_name');
        $theme=$settings->get('theme');
        $theme=Theme::valid($theme) ? $theme : Theme::DEFAULT;
        $common=['site'=>$site,'theme'=>$theme,'user'=>$user,'route'=>$name,'seo_origin'=>$settings->canonicalOrigin()];
        if ($name === 'public_catalog' && $schema===MediaMetadataSchema::VERSION) {
            $siteController=new SiteController(new SiteStore($db),$this->view,$this->csrf,new MediaStore($db,$this->config->storage));
            return (new PublicCatalogController(new PublicCatalog($db),new ProductLocales($db),$siteController,$this->view))->browse($request,$common);
        }
        if ($name === 'public_product' && $schema===MediaMetadataSchema::VERSION) {
            $catalog=new CatalogController(new CatalogStore($db),new ProductLocales($db),new ImportStage($this->config->storage),$this->view,$this->csrf,new SiteController(new SiteStore($db),$this->view,$this->csrf,new MediaStore($db,$this->config->storage)));
            return $catalog->publicPage($request->query->getString('locale'),$request->query->getString('slug'),$common);
        }
        if ($schema===MediaMetadataSchema::VERSION && in_array($name,['home','public_page','public_media'],true)){
            $public=new SiteController(new SiteStore($db),$this->view,$this->csrf,new MediaStore($db,$this->config->storage));
            if($name==='public_media')return $public->image($request->query->getInt('id'),$user,$request);
            $locale=$request->query->getString('locale','fa');
            return $name==='home'?$public->home($locale,$common):$public->publicPage($locale,$request->query->getString('slug'),$common);
        }
        if ($name === 'home') return $this->view->render('private.twig', $common);
        if ($name === 'public_page' || $name === 'public_product' || $name === 'public_catalog') return $this->error(503);
        if ($name === 'login') {
            if ($user!==null) return $this->redirect('/admin');
            if ($request->isMethod('POST')) {
                if (!$this->csrfValid($request,'login')) return $this->error(403);
                $username=$request->request->getString('username');
                $password=$request->request->getString('password');
                if (strlen($username)>80 || strlen($password)>1024 ||
                    !$auth->login($username,$password,(string)($request->server->get('REMOTE_ADDR')??'unknown'))) {
                    return $this->view->render('login.twig',$common+['title'=>'ورود','message'=>'ورود انجام نشد. اطلاعات را بررسی کنید یا کمی بعد دوباره تلاش کنید.'],401);
                }
                $this->csrf->refreshToken('logout');
                return $this->redirect('/admin');
            }
            return $this->view->render('login.twig',$common+['title'=>'ورود']);
        }
        if ($user===null) return $this->redirect('/login');
        if ($name === 'logout') {
            if (!$this->csrfValid($request,'logout')) return $this->error(403);
            $auth->logout();
            return $this->redirect('/login');
        }
        if ($schema<MediaMetadataSchema::VERSION) {
            if ($user['role']!=='owner') return $this->error(403);
            if ($name!=='upgrade') return $this->redirect('/admin/upgrade');
            if (!$request->isMethod('POST')) return $this->view->render('upgrade.twig',$common+['title'=>'ارتقای ساختار']);
            if (!$this->csrfValid($request,'upgrade')) return $this->error(403);
            $lock='nk-upgrade-'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,40);
            $q=$db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
            if ((int)$q->fetchColumn()!==1) return $this->error(409);
            try {
                $current=(int)$db->query('SELECT MAX(version) FROM nk_schema')->fetchColumn();
                if ($current<MediaMetadataSchema::VERSION) {
                    if ($current===1) CatalogSchema::apply($db);
                    if ($current<3) SiteSchema::apply($db);
                    if($current<CatalogHistorySchema::VERSION)CatalogHistorySchema::apply($db);
                    MediaMetadataSchema::apply($db);
                    $db->beginTransaction();
                    try {
                        if ($current===1) $db->exec('INSERT INTO nk_schema(version) VALUES(2)');
                        if ($current<3) $db->exec('INSERT INTO nk_schema(version) VALUES(3)');
                        if($current<4)$db->exec('INSERT INTO nk_schema(version) VALUES(4)');
                        $db->exec('INSERT INTO nk_schema(version) VALUES(5)');
                        Database::audit($db,$user['id'],'schema.upgraded',['version'=>5]);
                        $db->commit();
                    } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
                }
            } finally {$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
            return $this->redirect('/admin');
        }
        if ($name==='upgrade') return $this->redirect('/admin');
        if (in_array($name,['site_edit','site_preview','site_publish','site_product_targets','site_languages','site_language_edit','site_media','site_media_remove','site_media_edit'],true)){
            return (new SiteController(new SiteStore($db),$this->view,$this->csrf,new MediaStore($db,$this->config->storage)))->handle($name,$request,$user,$common);
        }
        if (in_array($name,['products','catalog_import','catalog_commit','catalog_upload_start','catalog_upload_chunk','catalog_upload_finish','product_edit','product_preview','product_publish'],true)) {
            $catalog=new CatalogController(new CatalogStore($db),new ProductLocales($db),new ImportStage($this->config->storage),$this->view,$this->csrf,upload:new ChunkedEntryUpload($this->config->storage));
            return $catalog->handle($name,$request,$user,$common);
        }
        if ($name === 'dashboard') {
            return $this->view->render('dashboard.twig',$common+['title'=>'داشبورد','home_live'=>(new SiteStore($db))->published('home','fa')!==null]);
        }
        if($name==='site_seo'){
            if($user['role']!=='owner')return $this->error(403);
            if($request->isMethod('POST')){
                if(!$this->csrfValid($request,'site-seo'))return $this->error(403);
                try{$settings->setCanonicalOrigin($request->request->getString('origin'),$request->request->getString('expected'),$user['id']);}
                catch(\DomainException $e){return $this->view->render('site-seo.twig',$common+['title'=>'تنظیمات سئو','origin'=>$settings->canonicalOrigin(),'message'=>$e->getMessage()],409);}
                $_SESSION['seo_flash']='تنظیمات سئو ذخیره شد.';
                return $this->redirect('/admin/site/seo');
            }
            $message=(string)($_SESSION['seo_flash']??'');unset($_SESSION['seo_flash']);
            return $this->view->render('site-seo.twig',$common+['title'=>'تنظیمات سئو','origin'=>$settings->canonicalOrigin(),'message'=>$message]);
        }
        if ($name === 'appearance') {
            if ($user['role']!=='owner') return $this->error(403);
            if ($request->isMethod('POST')) {
                if (!$this->csrfValid($request,'theme')) return $this->error(403);
                $style=$request->request->getString('theme');
                if (!Theme::valid($style)) return $this->error(422);
                $settings->theme($style,$user['id']);
                $_SESSION['flash']='استایل پنل ذخیره شد.';
                return $this->redirect('/admin/appearance');
            }
            $preview=$request->query->getString('preview',$theme);
            if (!Theme::valid($preview)) return $this->error(422);
            $message=(string)($_SESSION['flash']??'');
            unset($_SESSION['flash']);
            return $this->view->render('appearance.twig',array_replace($common,['theme'=>$preview,'current_theme'=>$theme,'title'=>'ظاهر پنل','message'=>$message]));
        }
        return $this->error(404);
    }

    private function install(Request $request): Response
    {
        $data=['title'=>'راه اندازی اولیه','token_ready'=>is_file($this->config->storage.'/setup-token.txt')];
        if (!$request->isMethod('POST')) return $this->view->render('install.twig',$data);
        if (!$this->csrfValid($request,'install')) return $this->error(403);
        if (!$this->config->tokenMatches($request->request->getString('token'))) {
            return $this->view->render('install.twig',$data+['message'=>'کلید راه اندازی معتبر نیست.'],403);
        }
        $input=$request->request;
        $site=trim($input->getString('site'));
        $username=trim($input->getString('username'));
        $password=$input->getString('password');
        $port=$input->getString('port','3306');
        $host=trim($input->getString('host','localhost'));
        $name=trim($input->getString('database'));
        $dbuser=trim($input->getString('dbuser'));
        $dbpass=$input->getString('dbpass');
        $validator=Validation::createValidator();
        $checks = [
            [$site,[new Assert\NotBlank(),new Assert\Length(max:120)]],
            [$username,[new Assert\Regex('/\A[a-zA-Z0-9._-]{3,80}\z/')]],
            [$password,[new Assert\Length(min:12,max:128)]],
            [$host,[new Assert\Regex('/\A[a-zA-Z0-9._-]{1,253}\z/')]],
            [$name,[new Assert\Regex('/\A[a-zA-Z0-9_]{1,64}\z/')]],
            [$dbuser,[new Assert\NotBlank(),new Assert\Length(max:128)]],
            [$dbpass,[new Assert\Length(max:512)]],
            [$port,[new Assert\Regex('/\A[0-9]{1,5}\z/'),new Assert\Range(min:1,max:65535)]],
        ];
        foreach ($checks as [$value,$constraints]) if (count($validator->validate($value,$constraints))!==0) {
            return $this->view->render('install.twig',$data+['message'=>'فیلدهای فرم را طبق راهنما تکمیل کنید.'],422);
        }
        if (strlen($password)>72 || $password!==$input->getString('confirm')) return $this->view->render('install.twig',$data+['message'=>'رمز عبور و تکرار آن معتبر نیستند.'],422);
        try {
            (new Installer($this->config))->install(
                ['host'=>$host,'port'=>(int)$port,'name'=>$name,'user'=>$dbuser,'password'=>$dbpass],
                $input->getString('token'),$username,$password,$site
            );
        } catch (\DomainException $e) {
            return $this->view->render('install.twig',$data+['message'=>$e->getMessage()],409);
        } catch (\Throwable $e) {
            error_log('NIKCMS install failed: '.get_class($e));
            return $this->view->render('install.twig',$data+['message'=>'نصب کامل نشد. تنظیمات دیتابیس و راهنمای بازیابی را بررسی کنید.'],503);
        }
        return $this->redirect('/login');
    }

    private function csrfValid(Request $request, string $id): bool
    {
        return $this->csrf->isTokenValid(new CsrfToken($id,$request->request->getString('_csrf')));
    }
    private function redirect(string $route): Response { return new RedirectResponse($this->view->url($route),303); }
    private function error(int $status): Response { return $this->view->render('error.twig',['title'=>'درخواست انجام نشد','message'=>'درخواست معتبر نیست یا دسترسی لازم را ندارید.'],$status); }
}
