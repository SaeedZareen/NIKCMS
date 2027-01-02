<?php
declare(strict_types=1);
namespace NikCms\Site;

use NikCms\Catalog\PublicCatalogFacets;

/** Stable, code-owned marketing destinations. No source mapping is pre-filled. */
final class CatalogCollections
{
    public const KEYS=['interior'=>'رنگ های داخلی','exterior'=>'رنگ های خارجی و نما','plastic'=>'رنگ های پلاستیک','acrylic'=>'رنگ های اکریلیک','alkyd'=>'رنگ های روغنی','primer'=>'پرایمرها','floor'=>'پوشش های تخصصی کف','nano'=>'محصولات نانو'];

    /** @param array<array-key,mixed> $input
     * @return array<string,array{label:string,filters:array<string,string>}>
     */
    public static function normalize(array $input):array
    {
        if(count($input)>count(self::KEYS))throw new \DomainException('تعداد دسته ها معتبر نیست.');
        $result=[];
        foreach($input as $key=>$row){
            if(!is_string($key)||!isset(self::KEYS[$key])||!is_array($row))throw new \DomainException('شناسه دسته معتبر نیست.');
            $label=$row['label']??'';$raw=$row['filters']??[];
            if(!is_string($label)||!mb_check_encoding($label,'UTF-8')||mb_strlen($label)>80||!is_array($raw))throw new \DomainException('عنوان یا نگاشت دسته معتبر نیست.');
            $filters=[];
            foreach($raw as $field=>$value){
                if(!is_string($field)||!array_key_exists($field,PublicCatalogFacets::FIELDS)||!is_string($value)||($value!==''&&!preg_match('/\A[A-Za-z0-9_-]{1,80}\z/',$value)))
                    throw new \DomainException('شرط دسته معتبر نیست.');
                if($value!=='')$filters[$field]=$value;
            }
            $label=trim($label);
            if($label===''&&$filters===[])continue;
            if($label===''||$filters===[])throw new \DomainException('عنوان و دست کم یک شرط واقعی برای دسته الزامی است.');
            $result[$key]=['label'=>$label,'filters'=>$filters];
        }
        // Code-owned order matches the approved category slots.
        $ordered=[];foreach(self::KEYS as $key=>$unused)if(isset($result[$key]))$ordered[$key]=$result[$key];
        return $ordered;
    }

    /** @param array<string,array{label:string,filters:array<string,string>}> $collections
     * @param array<string,array{options:array<string,string>,limited:bool}> $facets
     */
    public static function validateSources(array $collections,array $facets):void
    {
        foreach($collections as $collection)PublicCatalogFacets::predicate($collection['filters'],$facets);
    }
    /** @param array<string,array{label:string,filters:array<string,string>}> $collections
     * @param array<string,array{options:array<string,string>,limited:bool}> $facets
     * @return array<string,array{label:string,filters:array<string,string>}>
     */
    public static function available(array $collections,array $facets):array
    {
        $result=[];
        foreach($collections as $key=>$collection){
            try{PublicCatalogFacets::predicate($collection['filters'],$facets);$result[$key]=$collection;}
            catch(\DomainException){/* A stale or conflicting source is not a public route. */}
        }
        return $result;
    }
    public static function targetKey(string $target):?string
    {
        if(!str_starts_with($target,'collection:'))return null;
        $key=substr($target,11);
        return isset(self::KEYS[$key])?$key:null;
    }
}
