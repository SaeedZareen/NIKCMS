<?php
declare(strict_types=1);

use NikCms\Catalog\EntryEnvelope;
require dirname(__DIR__).'/vendor/autoload.php';

function ensure(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$path=$argv[1]??'';
ensure(is_file($path),'Fixture unavailable');
$start=hrtime(true);
$entry=EntryEnvelope::parseFile($path);
$ids=[];$count=0;
foreach($entry->products as $product){
    ensure(!isset($ids[$product['id']]),'Duplicate ID');
    $ids[$product['id']]=true;
    ensure(count($product['values']['packaging'])===4,'Packaging changed');
    ensure(hash_equals($product['hash'],hash('sha256',json_encode($product['values'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION))),'Record hash changed');
    $count++;
}
ensure($count===1000&&count($entry->products)===1000,'Count changed');
ensure(iterator_count($entry->products)===1000,'Cannot rewind spool');
ensure($entry->digest===hash_file('sha256',$path),'Exact digest changed');
ensure($entry->unapproved===0,'Unexpected unapproved products');
ensure(memory_get_peak_usage(true)<128*1024*1024,'Peak exceeds host baseline');
echo json_encode(['scenario'=>'53MiB','bytes'=>filesize($path),'products'=>$count,'peak_allocated_bytes'=>memory_get_peak_usage(true),'wall_ms'=>round((hrtime(true)-$start)/1e6,3),'php'=>PHP_VERSION,'memory_limit'=>ini_get('memory_limit')],JSON_THROW_ON_ERROR).PHP_EOL;
