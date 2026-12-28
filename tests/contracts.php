<?php
declare(strict_types=1);
define('CORE_BOOT',true);
define('CORE_ROOT',dirname(__DIR__));
define('CORE_VERSION',trim(file_get_contents(CORE_ROOT.'/VERSION')));
define('CORE_ASSET_RELEASE',require CORE_ROOT.'/app/asset-release.php');
require CORE_ROOT.'/app/bootstrap.php';
use Core\Http\{Input, Request};
use Core\Core\{HttpError, Router, Theme, Locale};
use Core\Ui\Tabs;
function expect(bool $condition,string $message):void{
    if(!$condition)throw new RuntimeException($message);
}
function fails(callable $fn,int $status):void{
    try{$fn();}catch(HttpError $e){expect($e->status===$status,'Unexpected status');return;}
    throw new RuntimeException('Unexpected acceptance');
}
expect(Input::revisionValue('0')===0&&Input::revisionValue('123')===123,'Revision parsing');
foreach(['','-1','1x','1.2','001','1000000000'] as $x)fails(fn()=>Input::revisionValue($x),422);
fails(fn()=>Input::text(['title'=>['invalid']],'title'),400);
fails(fn()=>Input::boolean('not-bool'),422);
expect(!Input::boolean('0')&&Input::boolean('1'),'Boolean contract');
expect(Request::normalizeRoute('/admin/pages/')==='admin/pages','Route normalization');
fails(fn()=>Request::normalizeRoute('../secret'),404);
$r=new Router();$called=false;
$r->add('GET','page',function()use(&$called){$called=true;});
$r->add('POST','admin/pages/save',fn()=>null,'content.edit');
expect($r->manifest()===['GET page'=>null,'POST admin/pages/save'=>'content.edit'],'Permission manifest');
$r->run('GET','page/paint',null);expect($called&&$_GET['slug']==='paint','Pretty route');
fails(fn()=> $r->run('GET','admin/pages/save',null),405);
try{$r->add('GET','page',fn()=>null);throw new RuntimeException('duplicate accepted');}catch(LogicException){}
try{$r->add('GET','invalid',fn()=>null,'typo.permission');throw new RuntimeException('permission accepted');}catch(LogicException){}
$tabs=Tabs::render([['id'=>'tab-a','pane'=>'pane-a','icon'=>'grid','label'=>'<script>']], 'tab-a');
expect(str_contains($tabs,'&lt;script&gt;')&&!str_contains($tabs,'<script>')&&str_contains($tabs,'aria-selected="true"'),'Safe Basecoat tab');
expect(str_contains(asset('admin.css'),'/assets/releases/'.CORE_ASSET_RELEASE.'/admin.css')&&is_file(CORE_ROOT.'/assets/releases/'.CORE_ASSET_RELEASE.'/admin.css'),'Physical asset release');
expect(Theme::ratio('#FFFFFF','#000000')===21.0,'WCAG ratio');
expect(Theme::fg('#C9A227')==='#000000','Gold foreground');
expect(count(Locale::languages())===4,'Locale registry');
foreach([Core\Modules\Content::class,Core\Modules\Layout::class,Core\Modules\Admin\AuthModule::class,Core\Modules\Admin\DashboardModule::class,Core\Modules\Admin\SettingsModule::class,Core\Modules\Admin\AccountsModule::class] as $module)expect(is_subclass_of($module,Core\Modules\Module::class),'Module contract: '.$module);
echo "PASS: input, route, permission manifest, UI escaping, theme contrast, locale registry contracts.\n";

// Register the actual module graph without opening a DB. The module constructors
// must remain side-effect-free; database reads happen in route handlers only.
if(class_exists(PDO::class)) {
    $stub=new class extends PDO { public function __construct(){} };
    $settings=(new ReflectionClass(Core\Core\Settings::class))->newInstanceWithoutConstructor();
    $auth=(new ReflectionClass(Core\Core\Auth::class))->newInstanceWithoutConstructor();
    $audit=(new ReflectionClass(Core\Core\Audit::class))->newInstanceWithoutConstructor();
    $context=new Core\Application\Context($stub,$settings,$auth,$audit,'fixture');
    $router=new Router();
    Core\Core\Registry::register($router,$context);
    $expected=[
        'GET login'=>null,'POST login'=>null,'POST logout'=>'profile.manage',
        'GET admin/profile'=>'profile.manage','POST admin/profile'=>'profile.manage',
        'GET admin'=>'dashboard.view','GET admin/audit'=>'audit.view','GET admin/system'=>'system.view',
        'GET admin/settings'=>'settings.view','POST admin/settings'=>'settings.manage',
        'GET admin/theme'=>'settings.view','POST admin/theme'=>'settings.manage',
        'GET admin/languages'=>'settings.view','POST admin/languages'=>'settings.manage',
        'GET admin/users'=>'users.view','POST admin/users/create'=>'users.manage','POST admin/users/update'=>'users.manage',
        'GET '=>null,'GET page'=>null,'GET admin/pages'=>'content.view','GET admin/pages/new'=>'content.edit',
        'GET admin/pages/edit'=>'content.view','GET admin/pages/translate'=>'content.edit','POST admin/pages/save'=>'content.edit',
        'POST admin/pages/publish'=>'content.publish','POST admin/pages/unpublish'=>'content.publish','POST admin/pages/restore'=>'content.edit',
        'GET admin/pages/preview'=>'content.view',
        'GET admin/layout'=>'layout.view','POST admin/layout/save'=>'layout.edit','POST admin/layout/publish'=>'layout.publish',
        'POST admin/layout/unpublish'=>'layout.publish','POST admin/layout/restore'=>'layout.edit','GET admin/layout/preview'=>'layout.view',
        'GET layout/logo'=>null,
        'GET admin/media'=>'content.view','POST admin/media/upload'=>'content.edit','POST admin/media/archive'=>'content.edit','GET admin/media/options'=>'content.view','GET admin/media/view'=>'content.view','GET media'=>null,
        'GET admin/catalog'=>'catalog.view','GET admin/catalog/schema'=>'catalog.view','GET admin/catalog/import'=>'catalog.import','POST admin/catalog/preview'=>'catalog.import','POST admin/catalog/apply'=>'catalog.import','POST admin/catalog/cancel'=>'catalog.import','GET admin/catalog/new'=>'catalog.edit','GET admin/catalog/edit'=>'catalog.view','POST admin/catalog/save'=>'catalog.edit','POST admin/catalog/restore'=>'catalog.edit','POST admin/catalog/archive'=>'catalog.edit',
    ];
    $actual=$router->manifest();ksort($actual);ksort($expected);
    expect($actual===$expected,'Route/permission manifest changed without an explicit contract update');
    echo "PASS: actual module graph registers ".count($actual)." routes, preserving the authorization contract.\n";
} else {
    throw new RuntimeException('PDO must be loaded for module contract test');
}

// The block contract rejects HTML/executable fields, missing media, invalid pairs and URL schemes.
$blockId='11111111-2222-4333-8444-555555555555';
$valid=static fn($type,$data)=>json_value([['id'=>$blockId,'type'=>$type,'data'=>$data]]);
$mediaKind=static fn($id)=>$id===$blockId?'image':null;
$rows=Core\Services\Blocks::validate($valid('text',['text'=>'<script>no</script>']),$mediaKind);
expect($rows[0]['data']['text']==='<script>no</script>','Content remains text; renderer escapes');
foreach(['javascript:alert(1)','//evil.example','https://user:pw@example.com','/\\evil.example'] as $url)expect(!Core\Services\Blocks::safeUrl($url),'Unsafe link rejected');
expect(Core\Services\Blocks::safeUrl('/contact')&&Core\Services\Blocks::safeUrl('https://example.com/contact'),'Safe link accepted');
fails(fn()=>Core\Services\Blocks::validate($valid('raw',['html'=>'<script>']),$mediaKind),422);
fails(fn()=>Core\Services\Blocks::validate($valid('text',['text'=>'text','html'=>'bad']),$mediaKind),422);
fails(fn()=>Core\Services\Blocks::validate($valid('image',['media'=>$blockId,'alt'=>'']),$mediaKind),422);
fails(fn()=>Core\Services\Blocks::validate($valid('document',['heading'=>'doc','media'=>$blockId]),$mediaKind),422);
fails(fn()=>Core\Services\Blocks::validate($valid('cta',['heading'=>'cta','button'=>'go','href'=>'javascript:alert(1)']),$mediaKind),422);
fails(fn()=>Core\Services\MediaStore::inspect('<svg xmlns="http://www.w3.org/2000/svg"></svg>'),422);
echo "PASS: typed blocks, media kinds, required fields and safe URL validation.\n";

// Actual Entry 4.1 metadata fixture and the paired packaging invariant.
$cfg=Core\Services\CatalogSchema::seed();
$container=$cfg['lists']['package_containers'][0]['id'];$cat=$cfg['lists']['category'][0]['id'];
$pid='11111111-2222-4333-8444-555555555555';
$values=['name_fa'=>'محصول آزمون','slug'=>'qa-paint','code'=>'QA-۰۰۱','category'=>$cat,'short_description'=>'آزمون','packaging'=>[
 ['id'=>'11111111-2222-4333-8444-555555555551','container_id'=>$container,'quantity'=>1,'unit'=>'l'],
 ['id'=>'11111111-2222-4333-8444-555555555552','container_id'=>$container,'quantity'=>4,'unit'=>'l'],
 ['id'=>'11111111-2222-4333-8444-555555555553','container_id'=>$container,'quantity'=>1,'unit'=>'kg'],
 ['id'=>'11111111-2222-4333-8444-555555555554','container_id'=>$cfg['lists']['package_containers'][1]['id'],'quantity'=>1,'unit'=>'l']]];
$doc=['schema_version'=>'2.0','revision'=>1]+$cfg+['products'=>[['id'=>$pid,'version'=>1,'status'=>'approved','values'=>$values]]];
$parsed=Core\Services\CatalogSchema::document(json_value($doc));
expect(count($parsed['rows'][0]['values']['packaging'])===4,'Four packaging combinations retained');
expect($parsed['rows'][0]['values']['code']==='QA-001','Normalized digit identity');
$bad=$doc;$bad['products'][0]['values']['packaging'][1]['quantity']=1000;$bad['products'][0]['values']['packaging'][1]['unit']='ml';
fails(fn()=>Core\Services\CatalogSchema::document(json_value($bad)),422);
$bad=$doc;$bad['schema_version']='1.0';fails(fn()=>Core\Services\CatalogSchema::document(json_value($bad)),422);
$bad=$doc;$bad['products'][0]['values']['consultation_url']='javascript:alert(1)';fails(fn()=>Core\Services\CatalogSchema::document(json_value($bad)),422);
$bad=$doc;$bad['products'][0]['values']['tds']=['kind'=>'inline','name'=>'x','mime'=>'application/pdf','data'=>'data:application/pdf;base64,'.base64_encode('<svg/>')];fails(fn()=>Core\Services\CatalogSchema::document(json_value($bad)),422);
$bad=$doc;$bad['products'][0]['status']='submitted';expect(Core\Services\CatalogSchema::document(json_value($bad))['skipped']===1,'Unapproved products excluded');
echo "PASS: source schema 2.0, four independent packages, equivalent-unit rejection, strict URL/MIME and approved-only import.\n";
