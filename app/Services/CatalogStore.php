<?php
declare(strict_types=1);
namespace Core\Services;
use PDO;
use Core\Core\{Audit,Database,HttpError};
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
/** Catalog revisions never rewrite an old record. Inbound conflicts are not overwritten. */
final class CatalogStore {
    private MediaStore $media;
    public function __construct(private PDO $db,private Audit $audit){$this->media=new MediaStore($db,$audit);}
    private function q(string $sql,array $args=[]):\PDOStatement{return Database::query($this->db,$sql,$args);}
    private function lock():void{$this->q('SELECT id FROM cms_catalog_lock WHERE id=1 FOR UPDATE')->fetchColumn();}
    public function list():array{
        return $this->q('SELECT id,name_fa,name_en,code,slug,revision,source_version,archived,local_edited,updated_at FROM cms_catalog_products ORDER BY archived,updated_at DESC,id')->fetchAll();
    }
    public function config():array{
        $x=$this->q('SELECT payload_json FROM cms_catalog_configs ORDER BY source_revision DESC,created_at DESC,digest LIMIT 1')->fetchColumn();
        return is_string($x)?json_decode($x,true,48,JSON_THROW_ON_ERROR):CatalogSchema::seed();
    }
    private function saveConfig(array $c):string{
        $hash=CatalogSchema::digest($c);
        $this->q('INSERT IGNORE INTO cms_catalog_configs(digest,source_revision,payload_json) VALUES(?,?,?)',[$hash,$c['config_revision'],json_value($c)]);
        return $hash;
    }
    public function get(string $id,?int $revision=null):array{
        if(!valid_uuid($id))throw new HttpError(404,'محصول پیدا نشد.');
        $p=$this->q('SELECT * FROM cms_catalog_products WHERE id=?',[$id])->fetch();if(!$p)throw new HttpError(404,'محصول پیدا نشد.');
        $r=$this->q('SELECT r.*,c.payload_json FROM cms_catalog_revisions r JOIN cms_catalog_configs c ON c.digest=r.config_hash WHERE r.product_id=? AND r.revision=?',[$id,$revision??$p['revision']])->fetch();
        if(!$r)throw new HttpError(404,'محصول پیدا نشد.');
        $p['values']=json_decode($r['values_json'],true,48,JSON_THROW_ON_ERROR);$p['config']=json_decode($r['payload_json'],true,48,JSON_THROW_ON_ERROR);
        $p['shown_revision']=(int)$r['revision'];return $p;
    }
    public function history(string $id):array{
        return $this->q('SELECT revision,source_version,created_at FROM cms_catalog_revisions WHERE product_id=? ORDER BY revision DESC',[$id])->fetchAll();
    }
    private function meta(array $v):array{
        return [$v['name_fa'],(string)($v['name_en']??''),(string)($v['code']??''),$v['slug'],CatalogSchema::key((string)($v['code']??'')),CatalogSchema::key($v['slug'])];
    }
    public function plan(array $document):array{
        $known=$this->q('SELECT digest,source_revision FROM cms_catalog_configs ORDER BY source_revision DESC')->fetchAll();
        $configAction='new';$latest=(int)($known[0]['source_revision']??-1);
        if(in_array($document['config_hash'],array_column($known,'digest'),true))$configAction='same';
        elseif($document['config']['config_revision']<=$latest)$configAction='conflict';
        $db=$this->q('SELECT p.id,p.code_key,p.slug_key,p.revision,p.source_version,p.source_hash,p.local_edited,p.archived,p.config_hash,c.source_revision AS config_revision FROM cms_catalog_products p JOIN cms_catalog_configs c ON c.digest=p.config_hash')->fetchAll();
        $existing=array_column($db,null,'id');$codes=[];$slugs=[];
        foreach($db as $x){if($x['code_key']!==null)$codes[$x['code_key']]=$x['id'];$slugs[$x['slug_key']]=$x['id'];}
        $rows=[];$conflicts=$configAction==='conflict'?1:0;
        foreach($document['rows'] as $r){
            $id=$r['id'];$v=$r['values'];$p=$existing[$id]??null;
            $code=CatalogSchema::key((string)($v['code']??''));$slug=CatalogSchema::key($v['slug']);
            $action='new';$reason='';
            if($p){
                $same=$p['source_hash']===$r['source_hash']&&(int)$p['source_version']===$r['version'];
                $newConfig=$document['config']['config_revision']>(int)$p['config_revision'];
                if($same){
                    // Option/field metadata has its own version lifecycle. A newer
                    // config can bind a fresh revision without rewriting local edits.
                    $action=$newConfig&&!$p['archived']&&!$p['local_edited']?'update':'same';
                }elseif($p['archived']||$p['local_edited']){$action='conflict';$reason='local';}
                elseif($r['version']<=(int)$p['source_version']||$document['config']['config_revision']<(int)$p['config_revision']){$action='conflict';$reason='version';}
                else $action='update';
            }
            if(($code!==null&&isset($codes[$code])&&$codes[$code]!==$id)||isset($slugs[$slug])&&$slugs[$slug]!==$id){$action='conflict';$reason='identity';}
            if($code!==null)$codes[$code]=$id;$slugs[$slug]=$id;
            if($action==='conflict')$conflicts++;
            $rows[]=['id'=>$id,'name'=>$v['name_fa'],'code'=>$v['code']??'','slug'=>$v['slug'],'action'=>$action,'reason'=>$reason,'expected'=>(int)($p['revision']??0),'source_version'=>$r['version'],'source_hash'=>$r['source_hash']];
        }
        $counts=array_count_values(array_column($rows,'action'));return ['rows'=>$rows,'counts'=>$counts,'conflicts'=>$conflicts,'config_action'=>$configAction,'config_revision'=>$document['config']['config_revision'],'skipped'=>$document['skipped'],'fingerprint'=>CatalogSchema::digest([$document['config_hash'],$configAction,$rows,$document['skipped']])];
    }
    private function write(string $id,array $v,array $config,string $actor,int $expected,?int $sourceVersion,?string $sourceHash,bool $local):void{
        $hash=$this->saveConfig($config);$data=$this->meta($v);$revision=$expected+1;
        if($expected===0){
            $this->q('INSERT INTO cms_catalog_products(id,name_fa,name_en,code,slug,code_key,slug_key,revision,source_version,source_hash,config_hash,local_edited) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$id,...$data,$revision,$sourceVersion,$sourceHash,$hash,(int)$local]);
        }else{
            $result=$this->q('UPDATE cms_catalog_products SET name_fa=?,name_en=?,code=?,slug=?,code_key=?,slug_key=?,revision=?,source_version=?,source_hash=?,config_hash=?,local_edited=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND revision=?',[...$data,$revision,$sourceVersion,$sourceHash,$hash,(int)$local,$id,$expected]);
            if($result->rowCount()!==1)throw new HttpError(409,'نسخه محصول تغییر کرده است.');
        }
        $this->q('INSERT INTO cms_catalog_revisions(product_id,revision,config_hash,values_json,actor_id,source_version) VALUES(?,?,?,?,?,?)',[$id,$revision,$hash,json_value($v),$actor,$sourceVersion]);
    }
    private function importAssets(mixed $v,string $actor):mixed{
        if(!is_array($v))return $v;
        if(($v['kind']??null)==='inline'){
            $mime=$v['mime'];$bytes=base64_decode(substr($v['data'],strlen('data:'.$mime.';base64,')),true);
            if($bytes===false)throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');
            $id=$this->media->importBytes($v['name'],$bytes,$mime,$actor);
            return ['kind'=>'media','id'=>$id,'name'=>$v['name']];
        }
        foreach($v as &$x)$x=$this->importAssets($x,$actor);unset($x);return $v;
    }
    public function apply(array $document,string $fingerprint,string $actor):array{
        return Database::tx($this->db,function()use($document,$fingerprint,$actor){
            $this->lock();$plan=$this->plan($document);
            if(!hash_equals($fingerprint,$plan['fingerprint'])||$plan['conflicts'])throw new HttpError(409,'پیش نمایش ایمپورت تغییر کرده است.');
            $this->saveConfig($document['config']);$byId=array_column($document['rows'],null,'id');
            foreach($plan['rows'] as $r){
                if($r['action']==='same')continue;
                $p=$byId[$r['id']];$values=$this->importAssets($p['values'],$actor);
                $this->write($r['id'],$values,$document['config'],$actor,$r['expected'],$p['version'],$p['source_hash'],false);
            }
            $this->audit->event($actor,'catalog.import',null,['counts'=>$plan['counts'],'skipped'=>$plan['skipped'],'config'=>$document['config_hash']]);return $plan['counts'];
        });
    }
    private function checkIdentity(string $id,array $v):void{
        $m=$this->meta($v);
        if($this->q('SELECT id FROM cms_catalog_products WHERE id<>? AND (slug_key=? OR (code_key IS NOT NULL AND code_key=?))',[$id,$m[5],$m[4]])->fetch())throw new HttpError(409,'کد یا شناسه محصول تکراری است.');
    }
    public function save(string $id,int $expected,array $incoming,string $actor):string{
        return Database::tx($this->db,function()use($id,$expected,$incoming,$actor){
            $this->lock();$p=$id===''?null:$this->get($id);$id=$id===''?uuid():$id;
            if(($p&&(int)$p['revision']!==$expected)||(!$p&&$expected!==0))throw new HttpError(409,'نسخه محصول تغییر کرده است.');
            if($p&&$p['archived'])throw new HttpError(409,'محصول بایگانی شده است.');
            $config=$p['config']??$this->config();
            $old=$p['values']??[];$archived=[];
            $walk=function(mixed $x)use(&$walk,&$archived):void{if(!is_array($x))return;if(($x['kind']??null)==='media'&&is_string($x['id']??null))$archived[$x['id']]=true;else foreach($x as $v)$walk($v);};$walk($old);
            $values=CatalogSchema::values($config,$incoming+$old,$id,false,fn($mid)=>$this->media->kind($mid,isset($archived[$mid])));
            $this->checkIdentity($id,$values);
            // The product changed locally; later Entry imports cannot overwrite it.
            $this->write($id,$values,$config,$actor,$expected,$p&&$p['source_version']!==null?(int)$p['source_version']:null,$p['source_hash']??null,true);
            $this->audit->event($actor,'catalog.save',$id,['revision'=>$expected+1]);return $id;
        });
    }
    public function restore(string $id,int $expected,int $from,string $actor):void{
        Database::tx($this->db,function()use($id,$expected,$from,$actor){
            $this->lock();$current=$this->get($id);
            if((int)$current['revision']!==$expected||$from<1||$from>=$expected||$current['archived'])throw new HttpError(409,'نسخه محصول تغییر کرده است.');
            $old=$this->get($id,$from);$this->checkIdentity($id,$old['values']);
            // Historical data and media were already validated. Restore creates
            // a new immutable local revision, never rewrites source history.
            $this->write($id,$old['values'],$old['config'],$actor,$expected,$current['source_version']!==null?(int)$current['source_version']:null,$current['source_hash'],true);
            $this->audit->event($actor,'catalog.restore_revision',$id,['from'=>$from,'revision'=>$expected+1]);
        });
    }
    public function archive(string $id,int $expected,bool $value,string $actor):void{
        Database::tx($this->db,function()use($id,$expected,$value,$actor){
            $this->lock();$p=$this->get($id);if((int)$p['revision']!==$expected)throw new HttpError(409,'نسخه محصول تغییر کرده است.');
            $this->q('UPDATE cms_catalog_products SET archived=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[(int)$value,$id]);$this->audit->event($actor,$value?'catalog.archive':'catalog.restore',$id);
        });
    }
}
