<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\Database;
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
        return is_array($row)?$row:['revision'=>0,'draft_id'=>null,'published_id'=>null,'title'=>'','slug'=>'','description'=>'','seo_title'=>'','seo_description'=>'','source_version'=>null];
    }

    /** @param array{title:string,slug:string,description:string,seo_title:string,seo_description:string} $input */
    public function save(string $product,string $locale,int $expected,array $input,int $actor): int
    {
        if ($this->language($locale)===null) throw new \DomainException('زبان انتخاب شده فعال نیست.');
        $this->validate($input);
        $this->db->beginTransaction();
        try {
            $source=$this->lockProduct($product);
            $q=$this->db->prepare('INSERT IGNORE INTO nk_product_locales(product_id,locale) VALUES(?,?)');
            $q->execute([$product,$locale]);
            $state=$this->lockLocale($product,$locale);
            if ((int)$state['revision']!==$expected) throw new \DomainException('نسخه تغییر کرده است. صفحه را دوباره باز کنید.');
            $revision=$expected+1;
            $q=$this->db->prepare('INSERT INTO nk_product_revisions(product_id,locale,revision,source_version,title,slug,description,seo_title,seo_description,actor_id) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$product,$locale,$revision,$source,$input['title'],$input['slug'],$input['description'],$input['seo_title'],$input['seo_description'],$actor]);
            $id=(int)$this->db->lastInsertId();
            $q=$this->db->prepare('UPDATE nk_product_locales SET revision=?,draft_id=? WHERE product_id=? AND locale=?');
            $q->execute([$revision,$id,$product,$locale]);
            Database::audit($this->db,$actor,'product.translation.saved',['product'=>$product,'locale'=>$locale,'revision'=>$revision]);
            $this->db->commit();
            return $id;
        } catch(\Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function publish(string $product,string $locale,int $expectedDraft,int $actor): void
    {
        if ($this->language($locale)===null) throw new \DomainException('زبان انتخاب شده فعال نیست.');
        $this->db->beginTransaction();
        try {
            $source=$this->lockProduct($product);
            $state=$this->lockLocale($product,$locale);
            if ((int)$state['draft_id']!==$expectedDraft||$expectedDraft<1) throw new \DomainException('پیش نویس تغییر کرده است.');
            $q=$this->db->prepare('SELECT slug,source_version FROM nk_product_revisions WHERE id=? AND product_id=? AND locale=?');
            $q->execute([$expectedDraft,$product,$locale]);$revision=$q->fetch();
            if (!is_array($revision)||(int)$revision['source_version']!==$source) throw new \DomainException('نسخه فنی تغییر کرده است. ترجمه را دوباره بررسی کنید.');
            $q=$this->db->prepare('DELETE FROM nk_product_routes WHERE product_id=? AND locale=?');
            $q->execute([$product,$locale]);
            $q=$this->db->prepare('INSERT INTO nk_product_routes(locale,slug,product_id) VALUES(?,?,?)');
            $q->execute([$locale,$revision['slug'],$product]);
            $q=$this->db->prepare('UPDATE nk_product_locales SET published_id=? WHERE product_id=? AND locale=?');
            $q->execute([$expectedDraft,$product,$locale]);
            Database::audit($this->db,$actor,'product.translation.published',['product'=>$product,'locale'=>$locale,'revision_id'=>$expectedDraft]);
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
        $q=$this->db->prepare('SELECT r.*,p.name_fa,p.source_values,l.direction,l.label
          FROM nk_product_routes t
          JOIN nk_product_locales pl ON pl.product_id=t.product_id AND pl.locale=t.locale
          JOIN nk_product_revisions r ON r.id=pl.published_id AND r.product_id=pl.product_id AND r.locale=pl.locale
          JOIN nk_products p ON p.id=pl.product_id JOIN nk_languages l ON l.code=t.locale AND l.enabled=1
          WHERE t.locale=? AND t.slug=?');
        $q->execute([$locale,$slug]);$row=$q->fetch();
        return is_array($row)?$row:null;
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
