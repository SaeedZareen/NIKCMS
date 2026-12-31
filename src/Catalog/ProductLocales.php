<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\{Database,LanguagePolicy};
use PDO;

final readonly class ProductLocales
{
    public function __construct(private PDO $db) {}

    /** @return array<string,mixed>|null */
    public function language(string $locale): ?array
    {
        $q=$this->db->prepare('SELECT code,label,direction FROM nk_languages WHERE enabled=1 AND code=?');
        $q->execute([$locale]);$row=$q->fetch();
        return is_array($row)?$row:null;
    }

    /** @return array<string,mixed> */
    public function draft(string $product,string $locale): array
    {
        $q=$this->db->prepare('SELECT l.revision,l.draft_id,l.published_id,r.title,r.slug,r.description,r.seo_title,r.seo_description,r.source_version
          FROM nk_product_locales l LEFT JOIN nk_product_revisions r ON r.id=l.draft_id
          WHERE l.product_id=? AND l.locale=?');
        $q->execute([$product,$locale]);$row=$q->fetch();
        if(is_array($row)){$row['media']=$this->revisionMedia((int)$row['draft_id']);return $row;}
        return ['media'=>[],'revision'=>0,'draft_id'=>null,'published_id'=>null,'title'=>'','slug'=>'','description'=>'','seo_title'=>'','seo_description'=>'','source_version'=>null];
    }

    /** @param array{title:string,slug:string,description:string,seo_title:string,seo_description:string} $input @param array<string,mixed> $media @param array<string,mixed> $mediaAlt */
    public function save(string $product,string $locale,int $expected,int $expectedSource,array $input,int $actor,array $media=[],array $mediaAlt=[]): int
    {
        $this->validate($input);
        $this->db->beginTransaction();
        try {
            LanguagePolicy::lockActive($this->db,$locale);
            $source=$this->lockProduct($product);
            if ($expectedSource<1||$source!==$expectedSource) throw new \DomainException('نسخه فنی تغییر کرده است. صفحه را دوباره باز کنید و اطلاعات منبع را بررسی کنید.');
            $q=$this->db->prepare('INSERT IGNORE INTO nk_product_locales(product_id,locale) VALUES(?,?)');
            $q->execute([$product,$locale]);
            $state=$this->lockLocale($product,$locale);
            if ((int)$state['revision']!==$expected) throw new \DomainException('نسخه تغییر کرده است. صفحه را دوباره باز کنید.');
            $revision=$expected+1;
            $q=$this->db->prepare('INSERT INTO nk_product_revisions(product_id,locale,revision,source_version,title,slug,description,seo_title,seo_description,actor_id) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$product,$locale,$revision,$source,$input['title'],$input['slug'],$input['description'],$input['seo_title'],$input['seo_description'],$actor]);
            $id=(int)$this->db->lastInsertId();
            $this->saveMedia($id,$media,$mediaAlt);
            $q=$this->db->prepare('UPDATE nk_product_locales SET revision=?,draft_id=? WHERE product_id=? AND locale=?');
            $q->execute([$revision,$id,$product,$locale]);
            Database::audit($this->db,$actor,'product.translation.saved',['product'=>$product,'locale'=>$locale,'revision'=>$revision]);
            $this->db->commit();
            return $id;
        } catch(\Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function publish(string $product,string $locale,int $expectedDraft,int $expectedPublished,int $actor,?int $historical=null): void
    {
        $this->db->beginTransaction();
        try {
            LanguagePolicy::lockActive($this->db,$locale);
            $source=$this->lockProduct($product);
            $state=$this->lockLocale($product,$locale);
            if ((int)$state['draft_id']!==$expectedDraft||$expectedDraft<1) throw new \DomainException('پیش نویس تغییر کرده است.');
            if ($expectedPublished<0||(int)$state['published_id']!==$expectedPublished) throw new \DomainException('نسخه منتشر شده تغییر کرده است. صفحه را دوباره باز کنید.');
            $publishId=$historical??$expectedDraft;
            $q=$this->db->prepare('SELECT slug,source_version FROM nk_product_revisions WHERE id=? AND product_id=? AND locale=?');
            $q->execute([$publishId,$product,$locale]);$revision=$q->fetch();
            if (!is_array($revision)||(int)$revision['source_version']!==$source) throw new \DomainException('نسخه فنی تغییر کرده است. ترجمه را دوباره بررسی کنید.');
            $q=$this->db->prepare('INSERT IGNORE INTO nk_product_aliases(locale,slug,product_id) VALUES(?,?,?)');
            $q->execute([$locale,$revision['slug'],$product]);
            $q=$this->db->prepare('SELECT product_id FROM nk_product_aliases WHERE locale=? AND slug=? FOR UPDATE');
            $q->execute([$locale,$revision['slug']]);if($q->fetchColumn()!==$product)throw new \DomainException('آدرس در این زبان قبلا استفاده شده است.');
            $q=$this->db->prepare('DELETE FROM nk_product_routes WHERE product_id=? AND locale=?');
            $q->execute([$product,$locale]);
            $q=$this->db->prepare('INSERT INTO nk_product_routes(locale,slug,product_id) VALUES(?,?,?)');
            $q->execute([$locale,$revision['slug'],$product]);
            $q=$this->db->prepare('UPDATE nk_product_locales SET published_id=? WHERE product_id=? AND locale=?');
            $q->execute([$publishId,$product,$locale]);
            Database::audit($this->db,$actor,'product.translation.published',['product'=>$product,'locale'=>$locale,'revision_id'=>$publishId]);
            $this->db->commit();
        } catch(\PDOException $e) {
            if($this->db->inTransaction())$this->db->rollBack();
            if ($e->getCode()==='23000') throw new \DomainException('آدرس در این زبان قبلا استفاده شده است.');
            throw $e;
        } catch(\Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** @return array<string,mixed>|null */
    public function published(string $locale,string $slug): ?array
    {
        $q=$this->db->prepare('SELECT r.*,s.name_fa,s.source_values,i.metadata_json,l.direction,l.label
          FROM nk_product_aliases t
          JOIN nk_product_locales pl ON pl.product_id=t.product_id AND pl.locale=t.locale
          JOIN nk_product_revisions r ON r.id=pl.published_id AND r.product_id=pl.product_id AND r.locale=pl.locale
          JOIN nk_product_sources s ON s.product_id=pl.product_id AND s.source_version=r.source_version
          JOIN nk_catalog_imports i ON i.id=s.import_id JOIN nk_languages l ON l.code=t.locale AND l.enabled=1
          WHERE t.locale=? AND t.slug=?');
        $q->execute([$locale,$slug]);$row=$q->fetch();
        if(!is_array($row))return null;
        $row['media']=$this->revisionMedia((int)$row['id']);
        $row['values']=json_decode((string)$row['source_values'],true,flags:JSON_THROW_ON_ERROR);
        $row['metadata']=json_decode((string)$row['metadata_json'],true,flags:JSON_THROW_ON_ERROR);
        unset($row['source_values'],$row['metadata_json']);return $row;
    }

    /** @return list<array{locale:string,slug:string}> */
    public function publishedLocales(string $product):array
    {
        $q=$this->db->prepare('SELECT p.locale,r.slug FROM nk_product_locales p
            JOIN nk_product_revisions r ON r.id=p.published_id AND r.product_id=p.product_id AND r.locale=p.locale
            JOIN nk_product_sources s ON s.product_id=p.product_id AND s.source_version=r.source_version
            JOIN nk_product_aliases a ON a.locale=p.locale AND a.product_id=p.product_id AND a.slug=r.slug
            JOIN nk_languages l ON l.code=p.locale AND l.enabled=1 WHERE p.product_id=? ORDER BY l.sort_order,l.code');
        $q->execute([$product]);$result=[];
        foreach($q->fetchAll() as $row)$result[]=['locale'=>(string)$row['locale'],'slug'=>(string)$row['slug']];
        return $result;
    }

    /** @return list<array<string,mixed>> */
    public function history(string $product,string $locale):array
    {
        $q=$this->db->prepare('SELECT id,revision,source_version,title,slug,created_at FROM nk_product_revisions WHERE product_id=? AND locale=? ORDER BY revision DESC LIMIT 50');
        $q->execute([$product,$locale]);return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function mediaOptions():array
    {
        return $this->db->query('SELECT id,label,mime,alt_hint FROM nk_site_media ORDER BY id DESC LIMIT 200')->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    private function revisionMedia(int $revision):array
    {
        $q=$this->db->prepare('SELECT r.media_id,r.role,r.position,r.alt_text,m.label,m.mime FROM nk_product_revision_media r JOIN nk_site_media m ON m.id=r.media_id WHERE r.revision_id=? ORDER BY r.role,r.position');
        $q->execute([$revision]);return $q->fetchAll();
    }
    /** @param array<string,mixed> $input @param array<string,mixed> $altInput */
    private function saveMedia(int $revision,array $input,array $altInput):void
    {
        $insert=$this->db->prepare('INSERT INTO nk_product_revision_media(revision_id,role,position,media_id,alt_text) VALUES(?,?,?,?,?)');
        $find=$this->db->prepare('SELECT mime FROM nk_site_media WHERE id=? FOR UPDATE');
        foreach($altInput as $role=>$alts){
            $limit=['hero'=>1,'gallery'=>4][$role]??0;
            if($limit===0||!is_array($alts)||!array_is_list($alts)||count($alts)>$limit)throw new \DomainException('متن جایگزین تصویر معتبر نیست.');
            foreach($alts as $alt)if(!is_string($alt)||!mb_check_encoding($alt,'UTF-8')||mb_strlen($alt)>250)throw new \DomainException('متن جایگزین تصویر معتبر نیست.');
        }
        foreach(['hero'=>1,'gallery'=>4,'tds'=>1,'sds'=>1] as $role=>$limit){
            $values=$input[$role]??[];
            if(!is_array($values)||count($values)>$limit)throw new \DomainException('تعداد فایل های انتخاب شده معتبر نیست.');
            $used=[];
            foreach(array_values($values) as $position=>$value){
                if($value==='')continue;
                if(!is_string($value)||!preg_match('/\A[1-9][0-9]{0,17}\z/',$value)||isset($used[$value]))throw new \DomainException('شناسه یا انتخاب تکراری فایل معتبر نیست.');
                $used[$value]=true;
                $find->execute([$value]);$mime=$find->fetchColumn();
                $valid=in_array($role,['tds','sds'],true)?$mime==='application/pdf':in_array($mime,['image/png','image/jpeg','image/webp'],true);
                if(!$valid)throw new \DomainException('نوع فایل برای این فیلد معتبر نیست.');
                $alt=trim((string)($altInput[$role][$position]??''));
                $insert->execute([$revision,$role,$position,$value,$alt===''?null:$alt]);
            }
        }
    }

    /** @param array{title:string,slug:string,description:string,seo_title:string,seo_description:string} $input */
    private function validate(array $input): void
    {
        if (trim($input['title'])===''||mb_strlen($input['title'])>250||
            trim($input['description'])===''||mb_strlen($input['description'])>15000||
            mb_strlen($input['seo_title'])>250||mb_strlen($input['seo_description'])>500||
            !preg_match('/\A[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*\z/u',$input['slug'])||mb_strlen($input['slug'])>180) {
            throw new \DomainException('عنوان، توضیح یا آدرس نامعتبر است.');
        }
    }

    private function lockProduct(string $product): int
    {
        $q=$this->db->prepare('SELECT source_version FROM nk_products WHERE id=? FOR UPDATE');
        $q->execute([$product]);$value=$q->fetchColumn();
        if ($value===false) throw new \DomainException('محصول یافت نشد.');
        return (int)$value;
    }

    /** @return array<string,mixed> */
    private function lockLocale(string $product,string $locale): array
    {
        $q=$this->db->prepare('SELECT revision,draft_id,published_id FROM nk_product_locales WHERE product_id=? AND locale=? FOR UPDATE');
        $q->execute([$product,$locale]);$row=$q->fetch();
        if (!is_array($row)) throw new \DomainException('پیش نویس یافت نشد.');
        return $row;
    }
}
