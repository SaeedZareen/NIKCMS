<?php
declare(strict_types=1);
namespace Core\Services;
use Core\Core\HttpError;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
/** Strict adapter for the actual Entry 4.1 schema 2.0. IDs and option values are opaque. */
final class CatalogSchema {
    public const TYPES=['text','textarea','number','url','select','multi','images','colors','faq','file','related','packaging'];
    public const MAX_ASSET=3145728;
    private static function invalid(string $detail=''):never {throw new HttpError(422,t('اطلاعات کاتالوگ نامعتبر است.').($detail!==''?' | '.$detail:''));}
    private static function items(mixed $v,int $max,string $label):array {
        if(!is_array($v)||!array_is_list($v)||count($v)>$max)self::invalid($label);return $v;
    }
    private static function object(mixed $v,string $label):array {
        if(!is_array($v)||($v!==[]&&array_is_list($v)))self::invalid($label);return $v;
    }
    public static function text(mixed $v,int $max,string $label,bool $required=false):string{
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||str_contains($v,"\0")||mb_strlen($v)>$max)self::invalid($label);
        $v=normalize($v);if($required&&$v==='')self::invalid($label);return $v;
    }
    private static function ident(mixed $v,string $label):string{
        if(!is_string($v)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,79}$/D',$v))self::invalid($label);return $v;
    }
    private static function number(mixed $v,string $label):int|float{
        if(!is_int($v)&&!is_float($v))self::invalid($label);
        if(!is_finite((float)$v))self::invalid($label);return $v;
    }
    public static function key(string $v):?string{
        $v=mb_strtolower(normalize(strtr($v,['ي'=>'ی','ك'=>'ک'])));
        return $v===''?null:hash('sha256',$v);
    }
    public static function digest(mixed $value):string{
        $walk=function(mixed $v)use(&$walk):mixed{
            if(!is_array($v))return $v;
            if(!array_is_list($v))ksort($v,SORT_STRING);
            foreach($v as &$x)$x=$walk($x);unset($x);return $v;
        };return hash('sha256',json_value($walk($value)));
    }
    public static function seed():array{
        return self::config(json_decode(file_get_contents(CORE_ROOT.'/app/Catalog/entry-seed.json'),true,32,JSON_THROW_ON_ERROR));
    }
    public static function config(array $d):array{
        $rev=$d['config_revision']??null;if(!is_int($rev)||$rev<0)self::invalid('config_revision');
        $groups=[];foreach(self::items($d['groups']??null,40,'groups') as $row){
            $r=self::object($row,'groups');$id=self::ident($r['id']??null,'group');
            if(isset($groups[$id]))self::invalid($id);$groups[$id]=['id'=>$id,'label'=>self::text($r['label']??null,160,$id,true)];
        }
        $lists=[];foreach(self::object($d['lists']??null,'lists') as $id=>$list){
            if(count($lists)>=100)self::invalid('lists');$id=self::ident($id,'list');$opts=[];
            foreach(self::items($list,500,$id) as $row){
                $r=self::object($row,$id);$oid=self::ident($r['id']??null,$id);
                if(isset($opts[$oid])||!is_bool($r['active']??null))self::invalid($id);
                $opts[$oid]=['id'=>$oid,'label'=>self::text($r['label']??null,200,$id,true),'active'=>$r['active']];
            }$lists[$id]=array_values($opts);
        }
        $fields=[];foreach(self::items($d['fields']??null,150,'fields') as $row){
            $r=self::object($row,'fields');$k=$r['key']??null;$ty=$r['type']??null;$group=$r['group']??null;
            if(!is_string($k)||!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$k)||isset($fields[$k])||!is_string($ty)||!in_array($ty,self::TYPES,true)||!is_string($group)||!isset($groups[$group]))self::invalid('fields');
            foreach(['active','required','system'] as $b)if(!is_bool($r[$b]??null))self::invalid($k);
            if($k==='volumes'&&$r['active'])self::invalid('volumes: packaging');
            $f=['key'=>$k,'label'=>self::text($r['label']??null,160,$k,true),'group'=>$group,'type'=>$ty,'required'=>$r['required'],'active'=>$r['active'],'system'=>$r['system']];
            if(in_array($ty,['select','multi','packaging'],true)){
                $lid=$r['list']??null;if(!is_string($lid)||!isset($lists[$lid]))self::invalid($k);
                if($ty==='packaging'&&($k!=='packaging'||$lid!=='package_containers'))self::invalid($k);
                $f['list']=$lid;
            }$fields[$k]=$f;
        }
        foreach(['name_fa'=>'text','name_en'=>'text','slug'=>'text','code'=>'text','category'=>'select','short_description'=>'textarea','packaging'=>'packaging'] as $k=>$ty){
            if(!isset($fields[$k])||$fields[$k]['type']!==$ty||(!$fields[$k]['active']&&in_array($k,['name_fa','slug','packaging'],true)))self::invalid($k);
        }
        return ['config_revision'=>$rev,'groups'=>array_values($groups),'fields'=>array_values($fields),'lists'=>$lists];
    }
    /** Source file is never executed; approved records are validated, other states ignored. */
    public static function document(string $json):array{
        try{$d=json_decode($json,true,48,JSON_THROW_ON_ERROR);}catch(\JsonException){self::invalid('JSON');}
        if(!is_array($d)||($d['schema_version']??null)!=='2.0'||!is_int($d['revision']??null)||$d['revision']<0)self::invalid('schema_version 2.0');
        $config=self::config($d);$digest=self::digest($config);$rows=[];$seen=[];$skipped=0;
        foreach(self::items($d['products']??null,1500,'products') as $p){
            $p=self::object($p,'products');$id=$p['id']??null;$status=$p['status']??null;$version=$p['version']??null;
            if(!is_string($id)||!valid_uuid($id)||isset($seen[$id])||!in_array($status,['draft','submitted','approved','returned'],true)||!is_int($version)||$version<1)self::invalid('product id/version/status');
            $seen[$id]=true;if($status!=='approved'){$skipped++;continue;}
            $v=self::values($config,self::object($p['values']??null,$id),$id,true);
            $rows[]=['id'=>$id,'version'=>$version,'values'=>$v,'source_hash'=>self::digest([$digest,$v])];
        }return ['config'=>$config,'config_hash'=>$digest,'rows'=>$rows,'skipped'=>$skipped,'source_revision'=>$d['revision']];
    }
    private static function option(array $config,string $list,mixed $v,string $k):string{
        if(!is_string($v)||!in_array($v,array_column($config['lists'][$list],'id'),true))self::invalid($k);return $v;
    }
    public static function values(array $config,array $incoming,string $pid,bool $fromEntry,?callable $mediaKind=null):array{
        $fields=array_column($config['fields'],null,'key');$values=[];
        foreach($incoming as $k=>$v)if(!isset($fields[$k])&&$v!==null&&$v!==''&&$v!==[])self::invalid((string)$k);
        foreach($fields as $k=>$f){
            $x=$incoming[$k]??null;$label=$f['label'];$ty=$f['type'];
            if($x===null||$x===''||$x===[]){
                if(($f['active']&&$f['required'])||in_array($k,['name_fa','slug'],true))self::invalid($label);
                $values[$k]=null;continue;
            }
            $values[$k]=match($ty){
                'text'=>self::text($x,500,$label,$f['active']&&$f['required']),
                'textarea'=>self::text($x,20000,$label,$f['active']&&$f['required']),
                'number'=>self::number($x,$label),
                'url'=>self::link($x,$label),
                'select'=>self::option($config,$f['list'],$x,$label),
                'multi'=>array_values(array_unique(array_map(fn($v)=>self::option($config,$f['list'],$v,$label),self::items($x,100,$label)))),
                'packaging'=>self::packages($config,$x,$fromEntry),
                'images'=>array_map(fn($a)=>self::asset($a,'image',$fromEntry,$mediaKind),self::items($x,12,$label)),
                'file'=>self::asset($x,'pdf',$fromEntry,$mediaKind),
                'colors'=>array_map(function($v)use($label){$v=self::object($v,$label);if(!is_string($v['hex']??null)||!preg_match('/^#[a-fA-F0-9]{6}$/D',$v['hex']))self::invalid($label);return ['name'=>self::text($v['name']??null,100,$label,true),'code'=>self::text($v['code']??'',80,$label),'hex'=>strtoupper($v['hex'])];},self::items($x,100,$label)),
                'faq'=>array_map(function($v)use($label){$v=self::object($v,$label);return ['question'=>self::text($v['question']??null,500,$label,true),'answer'=>self::text($v['answer']??null,10000,$label,true)];},self::items($x,50,$label)),
                'related'=>array_values(array_unique(array_map(function($v)use($pid,$label){if(!is_string($v)||!valid_uuid($v)||$v===$pid)self::invalid($label);return $v;},self::items($x,50,$label)))),
                default=>self::invalid($label)
            };
        }
        $values['slug']=mb_strtolower($values['slug']);
        if(!preg_match('/^[\pL\pN]+(?:-[\pL\pN]+)*$/uD',$values['slug'])||mb_strlen($values['slug'])>160)self::invalid('slug');
        if($values['name_fa']==='')self::invalid('name_fa');
        return $values;
    }
    private static function link(mixed $v,string $label):string{
        $v=self::text($v,2048,$label,true);
        $parts=parse_url($v);if(!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||!filter_var($v,FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\x7f\\\\]/',$v))self::invalid($label);
        return $v;
    }
    private static function packages(array $conf,mixed $v,bool $fromEntry):array{
        $rows=[];$seen=[];$ids=[];
        foreach(self::items($v,100,'packaging') as $x){
            $r=self::object($x,'packaging');$id=$r['id']??null;
            if(!is_string($id)||!valid_uuid($id)||isset($ids[$id]))self::invalid('packaging id');
            $ids[$id]=true;$c=self::option($conf,'package_containers',$r['container_id']??null,'container_id');$q=self::number($r['quantity']??null,'quantity');$u=$r['unit']??null;
            if($q<=0||$q>1000000||abs($q*1000-round($q*1000))>0.00001||!in_array($u,['l','ml','kg','g'],true))self::invalid('packaging quantity/unit');
            $key=$c.'|'.(in_array($u,['l','ml'],true)?'volume':'mass').'|'.(string)(int)round($q*(in_array($u,['l','kg'],true)?1000000:1000));
            if(isset($seen[$key]))self::invalid('packaging duplicate');$seen[$key]=true;
            $rows[]=['id'=>$id,'container_id'=>$c,'quantity'=>$q,'unit'=>$u];
        }return $rows;
    }
    public static function asset(mixed $v,string $kind,bool $fromEntry,?callable $mediaKind):array{
        $r=self::object($v,'asset');$name=self::text($r['name']??null,200,'asset name',true);$type=$r['kind']??null;
        if($type==='url')return ['kind'=>'url','name'=>$name,'url'=>self::link($r['url']??null,'asset url')];
        if(!$fromEntry&&$type==='media'){
            $id=$r['id']??null;if(!is_string($id)||!valid_uuid($id)||!$mediaKind||$mediaKind($id)!==$kind)self::invalid('media');
            return ['kind'=>'media','id'=>$id,'name'=>$name];
        }
        if(!$fromEntry||$type!=='inline')self::invalid('asset kind');
        $mime=$r['mime']??null;$data=$r['data']??null;
        if(!is_string($mime)||!isset(MediaStore::MIME[$mime])||($kind==='pdf')!==($mime==='application/pdf')||!is_string($data)||strlen($data)>4*self::MAX_ASSET/3+80||!str_starts_with($data,'data:'.$mime.';base64,'))self::invalid('asset MIME/size');
        $bytes=base64_decode(substr($data,strlen('data:'.$mime.';base64,')),true);
        if($bytes===false||strlen($bytes)<1||strlen($bytes)>self::MAX_ASSET||MediaStore::inspect($bytes)[0]!==$mime)self::invalid('asset content');
        return ['kind'=>'inline','name'=>$name,'mime'=>$mime,'data'=>$data];
    }
}
