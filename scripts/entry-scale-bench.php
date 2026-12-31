<?php
declare(strict_types=1);

use NikCms\Catalog\EntryEnvelope;
use NikCms\Catalog\CatalogStore;
use NikCms\Core\{Config,Database,Installer};

require dirname(__DIR__).'/vendor/autoload.php';

function ensure(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function measured(callable $operation):array {
    memory_reset_peak_usage();
    $start=hrtime(true);
    $value=$operation();
    return [$value,['wall_ms'=>round((hrtime(true)-$start)/1e6,3),'peak_used_bytes'=>memory_get_peak_usage(false),'peak_allocated_bytes'=>memory_get_peak_usage(true)]];
}
function report(array $data):void {echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;}

$mode=$argv[1]??'';$path=$argv[2]??'';
ensure(in_array($mode,['parse','db'],true)&&is_file($path),'Usage: entry-scale-bench.php parse <fixture> <count|reject> | db <fixture> <empty local storage directory>');
$bytes=filesize($path);ensure(is_int($bytes),'Fixture size unavailable');
$base=['scenario'=>basename($path),'bytes'=>$bytes,'php'=>PHP_VERSION,'memory_limit'=>ini_get('memory_limit')];
if($mode==='parse'){
    $expected=$argv[3]??'';
    ensure($expected==='reject'||ctype_digit($expected),'Missing expected disposition');
    [$result,$metrics]=measured(static function()use($path):array{
        $json=file_get_contents($path);ensure(is_string($json),'Fixture read failed');
        try{
            $entry=EntryEnvelope::parse($json);
            ensure(hash_equals(hash('sha256',$json),$entry->digest),'Source digest changed');
            ensure(count(array_unique(array_column($entry->products,'id')))===count($entry->products),'Identity count mismatch');
            ensure(count($entry->products[0]['values']['packaging']??[])===4,'First packaging lost');
            ensure(count($entry->products[array_key_last($entry->products)]['values']['packaging']??[])===4,'Last packaging lost');
            return ['outcome'=>'accepted','products'=>count($entry->products),'unapproved'=>$entry->unapproved];
        }catch(DomainException $e){return ['outcome'=>'rejected','reason'=>$e->getMessage()];}
    });
    report($base+$metrics+$result);
    ensure($expected==='reject'?$result['outcome']==='rejected':$result['outcome']==='accepted'&&$result['products']===(int)$expected&&$result['unapproved']===0,'Unexpected parse result');
    exit(0);
}
// Deliberately hard-coded dedicated local disposable benchmark database. Never target a real installation.
$storage=$argv[3]??'';ensure(is_dir($storage)&&count(scandir($storage)?:[])===2,'Benchmark storage must be empty');
$cfg=new Config($storage);$token=bin2hex(random_bytes(32));
ensure(file_put_contents($storage.'/setup-token.txt',$token)!==false,'Cannot initialize isolated token');
$connection=['host'=>'127.0.0.1','port'=>3306,'name'=>'nikcms_scale','user'=>'nikcms_scale','password'=>'ci-scale-fixture-only-password'];
(new Installer($cfg))->install($connection,$token,'scale-fixture-owner',bin2hex(random_bytes(24)),'Synthetic scale benchmark');
$db=Database::connect($cfg->db());$store=new CatalogStore($db);
$actor=(int)$db->query('SELECT id FROM nk_users')->fetchColumn();ensure($actor>0,'Fixture owner unavailable');
[$source,$parse]=measured(static fn()=>EntryEnvelope::parse((string)file_get_contents($path)));
ensure(count($source->products)===1000,'Database benchmark requires 1000 products');
[$plan,$preview]=measured(static fn()=>$store->preview($source));
ensure($plan['new']===1000&&$plan['updated']===0&&$plan['conflicts']===0,'Initial preview incorrect');
[$result,$commit]=measured(static fn()=>$store->commit($source,$plan['fingerprint'],$actor));
ensure($result['new']===1000&&$result['updated']===0,'Commit count mismatch');
[$retryPlan,$retryPreview]=measured(static fn()=>$store->preview($source));
ensure($retryPlan['same']===1000&&$retryPlan['new']===0&&$retryPlan['conflicts']===0,'Identical preview changed');
[$retry,$retryCommit]=measured(static fn()=>$store->commit($source,$retryPlan['fingerprint'],$actor));
ensure($retry['new']===0&&$retry['updated']===0,'Identical import is not idempotent');
$counts=[];
foreach(['nk_products','nk_product_sources','nk_catalog_imports','nk_product_locales'] as $table)$counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
ensure($counts===['nk_products'=>1000,'nk_product_sources'=>1000,'nk_catalog_imports'=>1,'nk_product_locales'=>0],'Imported data/history/publication counts diverged');
$audit=(int)$db->query("SELECT COUNT(*) FROM nk_audit WHERE event='catalog.imported'")->fetchColumn();ensure($audit===1,'Retry wrote import history');
$last=$source->products[array_key_last($source->products)];$saved=$store->product($last['id']);
ensure($saved!==null&&hash_equals($last['hash'],(string)$saved['source_hash'])&&$saved['values']['packaging']===$last['values']['packaging'],'Last product mismatch');
report($base+['outcome'=>'accepted','db_version'=>$db->query('SELECT VERSION()')->fetchColumn(),'parse'=>$parse,'preview'=>$preview,'commit'=>$commit,'retry_preview'=>$retryPreview,'retry_commit'=>$retryCommit,'counts'=>$counts,'actual_import_audit_rows'=>$audit]);
