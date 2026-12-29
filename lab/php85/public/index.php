<?php
declare(strict_types=1);
// STACK LAB ONLY: do not deploy over NIKCMS or use real data.
require __DIR__.'/vendor/autoload.php';
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\{Route,RouteCollection,RequestContext};
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\Exception\{ResourceNotFoundException,MethodNotAllowedException};
use Symfony\Component\Security\Csrf\{CsrfTokenManager,CsrfToken};
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\HtmlSanitizer\{HtmlSanitizer,HtmlSanitizerConfig};
use Twig\Environment;
use Twig\Loader\ArrayLoader;

ini_set('session.use_strict_mode','1');
session_name('NIKCMS_STACK_LAB');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off']);
session_start();
$request=Request::createFromGlobals();
$csrf=new CsrfTokenManager();
$validator=Validation::createValidator();
$twig=new Environment(new ArrayLoader(['site'=>'<!doctype html><html lang="{{locale}}" dir="{{direction}}"><meta charset="utf-8"><title>{{title}}</title><h1>{{title}}</h1><p>{{description}}</p></html>']),['autoescape'=>'html']);
function json_response(array $payload,int $status=200): Response {
    return new Response(json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$status,['Content-Type'=>'application/json; charset=utf-8','Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff']);
}
function database(): PDO {
    // All credentials are injected as isolated CI fixtures, not included in ZIP.
    $dsn='mysql:host='.getenv('LAB_DB_HOST').';dbname='.getenv('LAB_DB_NAME').';charset=utf8mb4';
    return new PDO($dsn,(string)getenv('LAB_DB_USER'),(string)getenv('LAB_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function version(PDO $db): int {
    try {return (int)$db->query('SELECT version FROM lab_meta WHERE id=1')->fetchColumn();}
    catch(PDOException $e){if($e->getCode()==='42S02')return 0;throw $e;}
}
function token_ok(CsrfTokenManager $csrf,Request $r):bool {
    return $csrf->isTokenValid(new CsrfToken('stack-lab',(string)$r->request->get('csrf','')));
}
function authenticated():bool{return ($_SESSION['owner']??false)===true;}

$routes=new RouteCollection();
foreach([
    'status'=>['/',['GET']],
    'install'=>['/install',['POST']],
    'login'=>['/login',['POST']],
    'upgrade'=>['/upgrade',['POST']],
    'write'=>['/admin/page',['POST']],
    'read'=>['/site/{locale}/{slug}',['GET']]
] as $name=>[$path,$methods]){
    $route=new Route($path,[],['locale'=>'fa|en|ar|ru','slug'=>'[a-z0-9-]+']);
    $route->setMethods($methods);
    $routes->add($name,$route);
}
try {
    $context=(new RequestContext())->fromRequest($request);
    $matched=(new UrlMatcher($routes,$context))->match($request->getPathInfo());
    $action=$matched['_route'];
    $db=database();$current=version($db);$target=(int)trim(file_get_contents(__DIR__.'/VERSION'));
    if($action==='status'){
        $response=json_response(['lab'=>true,'php'=>PHP_VERSION,'database'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION),'schema'=>$current,'target'=>$target,'csrf'=>$csrf->getToken('stack-lab')->getValue()]);
    } elseif($action==='read'){
        if($current===0){$response=json_response(['error'=>'not installed'],409);}
        else {
            $stmt=$db->prepare('SELECT title,description FROM lab_pages WHERE locale=? AND slug=?');
            $stmt->execute([$matched['locale'],$matched['slug']]);$page=$stmt->fetch(PDO::FETCH_ASSOC);
            $response=$page?new Response($twig->render('site',$page+['locale'=>$matched['locale'],'direction'=>in_array($matched['locale'],['fa','ar'],true)?'rtl':'ltr']),200,['Content-Type'=>'text/html; charset=utf-8','Content-Security-Policy'=>"default-src 'none'; base-uri 'none'"]):json_response(['error'=>'not found'],404);
        }
    } elseif(!token_ok($csrf,$request)) {$response=json_response(['error'=>'invalid csrf'],403);}
    elseif($action==='install'){
        $setup=(string)getenv('LAB_SETUP_TOKEN');
        $password=(string)$request->request->get('password','');
        if($current!==0){$response=json_response(['error'=>'already installed'],409);}
        elseif(strlen($setup)<24||!hash_equals($setup,(string)$request->request->get('setup',''))||strlen($password)<12){$response=json_response(['error'=>'invalid setup'],403);}
        else {
            $db->exec("CREATE TABLE lab_meta (id TINYINT PRIMARY KEY, version INT NOT NULL, owner_hash VARCHAR(255) NOT NULL)");
            $db->exec("CREATE TABLE lab_pages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, locale VARCHAR(16) NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(200) NOT NULL, description TEXT NOT NULL, UNIQUE KEY uq_locale_slug(locale,slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $stmt=$db->prepare('INSERT INTO lab_meta(id,version,owner_hash) VALUES(1,1,?)');
            $stmt->execute([password_hash($password,PASSWORD_DEFAULT)]);
            session_regenerate_id(true);$_SESSION['owner']=true;
            $response=json_response(['installed'=>true,'schema'=>1]);
        }
    } elseif($action==='login'){
        $hash=$current?(string)$db->query('SELECT owner_hash FROM lab_meta WHERE id=1')->fetchColumn():'';
        if($hash!==''&&password_verify((string)$request->request->get('password',''),$hash)){
            session_regenerate_id(true);$_SESSION['owner']=true;$response=json_response(['login'=>true]);
        } else {$response=json_response(['error'=>'invalid login'],403);}
    } elseif(!authenticated()) {$response=json_response(['error'=>'owner required'],403);}
    elseif($action==='upgrade'){
        if($current===1&&$target===2){
            // Idempotent DDL for the isolated migration test; no user schema changes.
            $db->exec("ALTER TABLE lab_pages ADD COLUMN IF NOT EXISTS seo_title VARCHAR(200) NULL");
            $db->exec("UPDATE lab_meta SET version=2 WHERE id=1 AND version=1");
            $response=json_response(['upgraded'=>true,'schema'=>2]);
        }elseif($current===$target){$response=json_response(['upgraded'=>false,'schema'=>$current]);}
        else {$response=json_response(['error'=>'unsupported version'],409);}
    } elseif($action==='write'){
        $data=['locale'=>(string)$request->request->get('locale',''),'slug'=>(string)$request->request->get('slug',''),'title'=>(string)$request->request->get('title',''),'description'=>(string)$request->request->get('description','')];
        $violations=$validator->validate($data,new Assert\Collection(['locale'=>new Assert\Choice(['fa','en','ar','ru']),'slug'=>new Assert\Regex('/^[a-z0-9-]{1,100}$/D'),'title'=>[new Assert\NotBlank(),new Assert\Length(max:200)],'description'=>new Assert\Length(max:1000)]));
        if(count($violations)>0){$response=json_response(['error'=>'validation failed'],422);}
        else {
            $stmt=$db->prepare('INSERT INTO lab_pages(locale,slug,title,description) VALUES(?,?,?,?)');
            $stmt->execute(array_values($data));
            // Exercise the selected official sanitizer separately from Twig escaping.
            $sanitizer=new HtmlSanitizer((new HtmlSanitizerConfig())->allowSafeElements());
            $safe=$sanitizer->sanitize('<p>ok</p><script>alert(1)</script>');
            $response=json_response(['saved'=>true,'sanitized'=>$safe],201);
        }
    } else {$response=json_response(['error'=>'invalid action'],400);}
} catch(ResourceNotFoundException){$response=json_response(['error'=>'not found'],404);}
catch(MethodNotAllowedException){$response=json_response(['error'=>'method not allowed'],405);}
catch(Throwable $e){error_log('stack lab '.get_class($e).': '.$e->getMessage());$response=json_response(['error'=>'lab error'],500);}
$response->send();
