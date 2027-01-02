<?php
declare(strict_types=1);
namespace NikCms\Site;

use NikCms\Core\{Database,LanguagePolicy};
use NikCms\Catalog\PublicCatalogFacets;
use PDO;

final readonly class SiteStore
{
    public function __construct(private PDO $db){}
    /** @return array<string,array{options:array<string,string>,limited:bool}> */
    public function catalogFacets(string $locale):array{return (new PublicCatalogFacets($this->db))->choices($locale);}

    /** @param array<string,array{label:string,filters:array<string,string>}> $collections
     * @return array<string,array{label:string,filters:array<string,string>}>
     */
    public function availableCollections(string $locale,array $collections):array
    {
        return $collections===[]?[]:CatalogCollections::available($collections,$this->catalogFacets($locale));
    }

    /** @return list<array<string,mixed>> */
    public function languages(bool $enabled=true):array
    {
        return $this->db->query('SELECT code,label,direction,enabled,sort_order FROM nk_languages'.($enabled?' WHERE enabled=1':'').' ORDER BY sort_order,code')->fetchAll();
    }
    /** @return array<string,mixed>|null */
    public function language(string $locale):?array
    {
        $q=$this->db->prepare('SELECT code,label,direction FROM nk_languages WHERE enabled=1 AND code=?');
        $q->execute([$locale]);$v=$q->fetch();return is_array($v)?$v:null;
    }
    public function addLanguage(string $code,string $label,string $direction,int $actor,int $order=100):void
    {
        // Canonical lower-case BCP47 subset: language, optional script/region/variants.
        $code=strtolower(trim($code));$label=trim($label);
        if(strlen($code)>35||!preg_match('/\A[a-z]{2,3}(?:-[a-z]{4})?(?:-[a-z]{2}|-[0-9]{3})?(?:-[a-z0-9]{5,8}|-[0-9][a-z0-9]{3})*\z/',$code)||
            $label===''||!mb_check_encoding($label,'UTF-8')||mb_strlen($label)>100||!in_array($direction,['rtl','ltr'],true)||$order<0||$order>10000)throw new \DomainException('کد زبان یا جهت نامعتبر است.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('INSERT INTO nk_languages(code,label,direction,enabled,sort_order) VALUES(?,?,?,1,?)');
            $q->execute([$code,$label,$direction,$order]);Database::audit($this->db,$actor,'site.language.added',['locale'=>$code]);$this->db->commit();
        }catch(\PDOException $e){if($this->db->inTransaction())$this->db->rollBack();if($e->getCode()==='23000')throw new \DomainException('این زبان قبلا تعریف شده است.');throw $e;}
        catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    /** @param array<string,mixed> $row */
    public static function languageFingerprint(array $row):string
    {
        return hash('sha256',json_encode([(string)$row['code'],(string)$row['label'],(string)$row['direction'],(int)$row['enabled'],(int)$row['sort_order']],JSON_THROW_ON_ERROR));
    }

    public function configureLanguage(string $code,string $label,string $direction,int $enabled,int $order,string $expected,int $actor):void
    {
        $label=trim($label);
        if($label===''||!mb_check_encoding($label,'UTF-8')||mb_strlen($label)>100||!in_array($direction,['rtl','ltr'],true)||
            !in_array($enabled,[0,1],true)||$order<0||$order>10000||!preg_match('/\A[a-f0-9]{64}\z/',$expected))throw new \DomainException('نام، جهت، وضعیت یا ترتیب زبان معتبر نیست.');
        if($code==='fa'&&($enabled!==1||$direction!=='rtl'))throw new \DomainException('زبان منبع فارسی باید فعال و راست به چپ بماند.');
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT code,label,direction,enabled,sort_order FROM nk_languages WHERE code=? FOR UPDATE');
            $q->execute([$code]);$old=$q->fetch();
            if(!is_array($old))throw new \DomainException('زبان یافت نشد.');
            if(!hash_equals(self::languageFingerprint($old),$expected))throw new \DomainException('تنظیمات زبان تغییر کرده است. صفحه را دوباره باز کنید.');
            $new=['code'=>$code,'label'=>$label,'direction'=>$direction,'enabled'=>$enabled,'sort_order'=>$order];
            if(!hash_equals(self::languageFingerprint($old),self::languageFingerprint($new))){
                $q=$this->db->prepare('UPDATE nk_languages SET label=?,direction=?,enabled=?,sort_order=? WHERE code=?');
                $q->execute([$label,$direction,$enabled,$order,$code]);
                Database::audit($this->db,$actor,'site.language.configured',['locale'=>$code,'before'=>$old,'after'=>$new]);
            }
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** @return array<string,mixed> */
    public function draft(string $key,string $locale):array
    {
        $q=$this->db->prepare('SELECT d.revision,d.draft_id,d.published_id,r.document FROM nk_site_documents d LEFT JOIN nk_site_revisions r ON r.id=d.draft_id WHERE d.template_key=? AND d.locale=?');
        $q->execute([$key,$locale]);$v=$q->fetch();
        if(!is_array($v))return ['revision'=>0,'draft_id'=>null,'published_id'=>null,'data'=>TemplateRegistry::empty($key)];
        $v['data']=json_decode((string)$v['document'],true,flags:JSON_THROW_ON_ERROR);unset($v['document']);return $v;
    }
    /** @return list<array<string,mixed>> */
    public function history(string $key,string $locale):array
    {
        $q=$this->db->prepare('SELECT id,revision,created_at FROM nk_site_revisions WHERE template_key=? AND locale=? ORDER BY revision DESC LIMIT 50');
        $q->execute([$key,$locale]);return $q->fetchAll();
    }
    /** @param array<string,mixed> $input */
    public function save(string $key,string $locale,int $expected,array $input,int $actor):void
    {
        $content=TemplateRegistry::validate($key,$input);
        $this->db->beginTransaction();
        try{
            LanguagePolicy::lockActive($this->db,$locale);
            if($key===TemplateRegistry::SHARED){
                if($content['collections']!==[])CatalogCollections::validateSources($content['collections'],$this->catalogFacets($locale));
                // Save only stable, existing product IDs. Unpublished products
                // remain selectable for drafts, but never appear in public navigation.
                $find=$this->db->prepare('SELECT id FROM nk_products WHERE id=?');
                foreach(['header','footer'] as $zone)foreach(TemplateRegistry::menuTargets($content[$zone]) as $target){
                    if(str_starts_with($target,'product:')){
                        $find->execute([substr($target,8)]);
                        if($find->fetchColumn()===false)throw new \DomainException('محصول مقصد یافت نشد.');
                    }
                }
            }
            $mediaId=match($key){TemplateRegistry::SHARED=>$content['logo_id'],'home'=>$content['hero_id'],default=>''};
            if($mediaId!==''){
                // Serialize a new historical reference against removal of an unused media row.
                $q=$this->db->prepare('SELECT mime FROM nk_site_media WHERE id=? FOR UPDATE');
                $q->execute([$mediaId]);
                if(!in_array($q->fetchColumn(),['image/png','image/jpeg','image/webp'],true))throw new \DomainException('تصویر انتخاب شده یافت نشد.');
            }
            $q=$this->db->prepare('INSERT IGNORE INTO nk_site_documents(template_key,locale) VALUES(?,?)');$q->execute([$key,$locale]);
            $state=$this->lock($key,$locale);
            if((int)$state['revision']!==$expected)throw new \DomainException('نسخه تغییر کرده است. صفحه را دوباره باز کنید.');
            $revision=$expected+1;
            $q=$this->db->prepare('INSERT INTO nk_site_revisions(template_key,locale,revision,document,actor_id) VALUES(?,?,?,?,?)');
            $q->execute([$key,$locale,$revision,json_encode($content,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);$id=(int)$this->db->lastInsertId();
            $q=$this->db->prepare('UPDATE nk_site_documents SET revision=?,draft_id=? WHERE template_key=? AND locale=?');$q->execute([$revision,$id,$key,$locale]);
            Database::audit($this->db,$actor,'site.document.saved',['template'=>$key,'locale'=>$locale,'revision'=>$revision]);$this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function publish(string $key,string $locale,int $expected,int $revision,int $actor):void
    {
        if(!TemplateRegistry::valid($key))throw new \DomainException('قالب معتبر نیست.');
        $this->db->beginTransaction();
        try{
            LanguagePolicy::lockActive($this->db,$locale);
            $state=$this->lock($key,$locale);
            if((int)$state['revision']!==$expected)throw new \DomainException('پیش نویس تغییر کرده است.');
            $q=$this->db->prepare('SELECT document FROM nk_site_revisions WHERE id=? AND template_key=? AND locale=?');$q->execute([$revision,$key,$locale]);$raw=$q->fetchColumn();
            if($raw===false)throw new \DomainException('نسخه یافت نشد.');
            $doc=TemplateRegistry::validate($key,json_decode((string)$raw,true,flags:JSON_THROW_ON_ERROR));
            if($key===TemplateRegistry::SHARED&&$doc['collections']!==[])CatalogCollections::validateSources($doc['collections'],$this->catalogFacets($locale));
            if($key!==TemplateRegistry::SHARED){
                // Old slugs remain assigned to the same stable key, including after rollback.
                $q=$this->db->prepare('INSERT IGNORE INTO nk_site_routes(locale,slug,template_key) VALUES(?,?,?)');$q->execute([$locale,$doc['slug'],$key]);
                $q=$this->db->prepare('SELECT template_key FROM nk_site_routes WHERE locale=? AND slug=? FOR UPDATE');$q->execute([$locale,$doc['slug']]);
                if($q->fetchColumn()!==$key)throw new \DomainException('آدرس در این زبان قبلا استفاده شده است.');
            }
            $q=$this->db->prepare('UPDATE nk_site_documents SET published_id=? WHERE template_key=? AND locale=?');$q->execute([$revision,$key,$locale]);
            Database::audit($this->db,$actor,'site.document.published',['template'=>$key,'locale'=>$locale,'id'=>$revision]);$this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    /** @return array<string,mixed>|null */
    public function published(string $key,string $locale):?array
    {
        $q=$this->db->prepare('SELECT r.document FROM nk_site_documents d JOIN nk_site_revisions r ON r.id=d.published_id JOIN nk_languages l ON l.code=d.locale AND l.enabled=1 WHERE d.template_key=? AND d.locale=?');
        $q->execute([$key,$locale]);$v=$q->fetchColumn();return $v===false?null:json_decode((string)$v,true,flags:JSON_THROW_ON_ERROR);
    }
    /** @return list<array{locale:string,slug:string}> */
    public function publishedLocales(string $key):array
    {
        if(!isset(TemplateRegistry::PAGES[$key]))return [];
        $q=$this->db->prepare('SELECT d.locale,r.document FROM nk_site_documents d JOIN nk_site_revisions r ON r.id=d.published_id
            JOIN nk_languages l ON l.code=d.locale AND l.enabled=1 WHERE d.template_key=? ORDER BY l.sort_order,l.code');
        $q->execute([$key]);$result=[];
        foreach($q->fetchAll() as $row){
            $doc=json_decode((string)$row['document'],true,flags:JSON_THROW_ON_ERROR);
            if(is_string($doc['slug']??null)&&$this->keyForSlug((string)$row['locale'],$doc['slug'])===$key)$result[]=['locale'=>(string)$row['locale'],'slug'=>$doc['slug']];
        }
        return $result;
    }

    public const PRODUCT_TARGET_LIMIT=30;

    /** @return array{rows:list<array<string,mixed>>,more:bool} */
    public function productTargets(string $query=''):array
    {
        $query=trim($query);
        if(!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>120)throw new \DomainException('عبارت جستجو نامعتبر است.');
        $where='';$params=[];
        if($query!==''){
            $pattern='%'.strtr($query,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where=" WHERE (name_fa LIKE ? ESCAPE '!' OR source_code LIKE ? ESCAPE '!')";
            $params=[$pattern,$pattern];
        }
        $q=$this->db->prepare('SELECT id,name_fa,source_code FROM nk_products'.$where.' ORDER BY name_fa,id LIMIT '.(self::PRODUCT_TARGET_LIMIT+1));
        $q->execute($params);$rows=$q->fetchAll();
        $more=count($rows)>self::PRODUCT_TARGET_LIMIT;
        if($more)array_pop($rows);
        return ['rows'=>$rows,'more'=>$more];
    }

    /** Fetch only the exact stable destinations already in this saved layout.
     * @param array<string,mixed> $document @return array<string,string>
     */
    public function selectedProductTargets(array $document):array
    {
        $ids=[];
        foreach(['header','footer'] as $zone)foreach(TemplateRegistry::menuTargets($document[$zone]??[]) as $target){
            if(str_starts_with($target,'product:'))$ids[substr($target,8)]=true;
        }
        if($ids===[])return [];
        $keys=array_keys($ids);
        $q=$this->db->prepare('SELECT id,name_fa,source_code FROM nk_products WHERE id IN ('.implode(',',array_fill(0,count($keys),'?')).')');
        $q->execute($keys);$result=[];
        foreach($q->fetchAll() as $row)$result['product:'.$row['id']]=(string)$row['name_fa'].($row['source_code']===null?'':' · '.$row['source_code']);
        return $result;
    }
    public function productSlug(string $id,string $locale):?string
    {
        $q=$this->db->prepare('SELECT t.slug FROM nk_product_routes t JOIN nk_product_locales p ON p.product_id=t.product_id AND p.locale=t.locale AND p.published_id IS NOT NULL JOIN nk_languages l ON l.code=t.locale AND l.enabled=1 WHERE t.product_id=? AND t.locale=?');
        $q->execute([$id,$locale]);$v=$q->fetchColumn();return is_string($v)?$v:null;
    }
    public function keyForSlug(string $locale,string $slug):?string
    {
        $q=$this->db->prepare('SELECT template_key FROM nk_site_routes WHERE locale=? AND slug=?');$q->execute([$locale,$slug]);$v=$q->fetchColumn();return is_string($v)?$v:null;
    }
    /** @return array<string,mixed> */
    private function lock(string $key,string $locale):array
    {
        $q=$this->db->prepare('SELECT revision,draft_id,published_id FROM nk_site_documents WHERE template_key=? AND locale=? FOR UPDATE');
        $q->execute([$key,$locale]);$v=$q->fetch();if(!is_array($v))throw new \DomainException('پیش نویس یافت نشد.');return $v;
    }
}
