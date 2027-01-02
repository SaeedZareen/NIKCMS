<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use PDO;

/** Only known dropdowns and their matching historical Entry metadata.
 * A label conflict is not silently reconciled into a single marketing category.
 */
final readonly class PublicCatalogFacets
{
    /** Five source-defined fields. Application prose and quality are not facets. */
    public const FIELDS=['category'=>false,'chemistry'=>false,'gloss'=>false,'location'=>true,'base'=>false];
    private const LIMIT=100;
    public function __construct(private PDO $db){}

    /** @return array<string,array{options:array<string,string>,limited:bool}> */
    public function choices(string $locale):array
    {
        $result=[];
        foreach(self::FIELDS as $field=>$multiple){
            $value=self::matchesValue($field,'f.option_id');$definition=self::definition($field);
            // JSON_TABLE returns only the named list, not the import envelope or
            // unrelated fields. Distinct binary IDs and labels avoid conflation.
            $sql="SELECT BINARY f.option_id AS option_id,MIN(f.option_label) AS option_label,
                COUNT(DISTINCT BINARY f.option_label) AS variants
              FROM nk_product_locales p
              JOIN nk_languages l ON l.code=p.locale AND l.enabled=1
              JOIN nk_product_revisions r ON r.id=p.published_id AND r.product_id=p.product_id AND r.locale=p.locale
              JOIN nk_product_sources s ON s.product_id=p.product_id AND s.source_version=r.source_version
              JOIN nk_product_routes a ON a.product_id=p.product_id AND a.locale=p.locale AND a.slug=r.slug
              JOIN nk_catalog_imports i ON i.id=s.import_id
              JOIN JSON_TABLE(i.metadata_json, '$.lists.{$field}[*]' COLUMNS(
                option_id VARCHAR(255) PATH '$.id' NULL ON EMPTY NULL ON ERROR,
                option_label VARCHAR(1024) PATH '$.label' NULL ON EMPTY NULL ON ERROR
              )) f ON $value
              WHERE p.locale=? AND $definition AND f.option_id REGEXP BINARY '^[A-Za-z0-9_-]{1,80}$'
                AND CHAR_LENGTH(f.option_label) BETWEEN 1 AND 250
                AND CHAR_LENGTH(TRIM(f.option_label))>0
                AND JSON_CONTAINS(JSON_EXTRACT(i.metadata_json,'$.lists.$field'),
                    JSON_OBJECT('id',f.option_id,'label',f.option_label))=1
              GROUP BY BINARY f.option_id ORDER BY BINARY f.option_id LIMIT ".(self::LIMIT+1);
            $q=$this->db->prepare($sql);$q->execute([$locale]);$rows=$q->fetchAll();
            $options=[];$limited=count($rows)>self::LIMIT;
            if(!$limited){
                foreach($rows as $row){
                    if((int)$row['variants']===1)$options[(string)$row['option_id']]=(string)$row['option_label'];
                    else $limited=true;
                }
            }
            $result[$field]=['options'=>$options,'limited'=>$limited];
        }
        return $result;
    }

    /** @param array<string,string> $selected
     * @param array<string,array{options:array<string,string>,limited:bool}> $facets
     * @return array{sql:string,params:list<string>}
     */
    public static function predicate(array $selected,array $facets):array
    {
        $sql='';$params=[];
        foreach($selected as $field=>$id){
            if($id==='')continue;
            if(!isset(self::FIELDS[$field])||!isset($facets[$field]['options'][$id]))
                throw new \DomainException('فیلتر معتبر نیست یا دیگر در فهرست منتشر شده وجود ندارد.');
            $sql.=' AND '.self::definition($field).' AND '.self::matchesValue($field,'?')." AND JSON_CONTAINS(JSON_EXTRACT(i.metadata_json,'$.lists.$field'), JSON_OBJECT('id',?,'label',?))=1";
            $params[]=$id;$params[]=$id;$params[]=$facets[$field]['options'][$id];
        }
        return ['sql'=>$sql,'params'=>$params];
    }

    /** Require the historical field definition, not an arbitrary extra value. */
    private static function definition(string $field):string
    {
        if(!array_key_exists($field,self::FIELDS))throw new \InvalidArgumentException('Invalid facet');
        $type=self::FIELDS[$field]?'multi':'select';
        $json=json_encode(['key'=>$field,'type'=>$type,'list'=>$field,'active'=>true],JSON_THROW_ON_ERROR);
        return "JSON_CONTAINS(JSON_EXTRACT(i.metadata_json,'$.fields'),'".$json."')=1";
    }

    /** The field and expression come from the code whitelist, never query text. */
    private static function matchesValue(string $field,string $expression):string
    {
        if(!array_key_exists($field,self::FIELDS))throw new \InvalidArgumentException('Invalid facet');
        $path="JSON_EXTRACT(s.source_values,'$.".$field."')";
        return self::FIELDS[$field]
            ? "(JSON_TYPE($path)='ARRAY' AND JSON_CONTAINS($path,JSON_QUOTE($expression))=1)"
            : "(JSON_TYPE($path)='STRING' AND BINARY JSON_UNQUOTE($path)=BINARY $expression)";
    }
}
