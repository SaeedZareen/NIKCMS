<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use PDO;

/** Read surface over immutable, published locale revisions; never latest drafts. */
final readonly class PublicCatalog
{
    public const PAGE_SIZE=12;
    private const PUBLISHED=' FROM nk_product_locales p
          JOIN nk_languages l ON l.code=p.locale AND l.enabled=1
          JOIN nk_product_revisions r ON r.id=p.published_id AND r.product_id=p.product_id AND r.locale=p.locale
          JOIN nk_product_sources s ON s.product_id=p.product_id AND s.source_version=r.source_version
          JOIN nk_product_routes a ON a.product_id=p.product_id AND a.locale=p.locale AND a.slug=r.slug
          JOIN nk_catalog_imports i ON i.id=s.import_id
          LEFT JOIN nk_product_revision_media m ON m.revision_id=r.id AND m.role=\'hero\' AND m.position=0
          WHERE p.locale=?';
    public function __construct(private PDO $db){}

    /** @param array<string,string> $filters @param array<string,string> $scope
     * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int,facets:array<string,array{options:array<string,string>,limited:bool}>} */
    public function browse(string $locale,string $query,string $sort,int $page,array $filters=[],array $scope=[]):array
    {
        if(!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>120||!in_array($sort,['name','recent'],true)||$page<1||$page>1000000)
            throw new \DomainException('درخواست جستجو معتبر نیست.');
        $from=self::PUBLISHED;
        $params=[$locale];
        if($query!==''){
            $literal='%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%';
            $from.=" AND (r.title LIKE ? ESCAPE '!' OR s.source_code LIKE ? ESCAPE '!')";
            $params[]=$literal;$params[]=$literal;
        }
        // Keep the count and selected page within the same consistent read.
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->beginTransaction();
        try{
            $facets=(new PublicCatalogFacets($this->db))->choices($locale);
            $constraint=PublicCatalogFacets::predicate($scope,$facets);
            $predicate=PublicCatalogFacets::predicate($filters,$facets);
            $from.=$constraint['sql'].$predicate['sql'];$params=array_merge($params,$constraint['params'],$predicate['params']);
            $q=$this->db->prepare('SELECT COUNT(*)'.$from);$q->execute($params);
            $total=(int)$q->fetchColumn();
            $pages=max(1,(int)ceil($total/self::PAGE_SIZE));$page=min($page,$pages);
            $offset=($page-1)*self::PAGE_SIZE;
            $order=$sort==='recent'?'r.id DESC,p.product_id':'r.title ASC,p.product_id';
            // Select only the classification paths, not whole source records
            // (which may contain large Entry media/document values).
            $badgeProjection='';
            foreach(array_keys(ProductPresentation::BADGE_FIELDS) as $field)
                $badgeProjection.=", JSON_EXTRACT(s.source_values,'$.$field') AS badge_$field";
            $q=$this->db->prepare("SELECT r.title,r.slug,s.source_code,s.import_id,
              JSON_EXTRACT(s.source_values,'$.packaging') AS packaging,
              m.media_id AS hero_id,m.alt_text AS hero_alt".$badgeProjection."
              ".$from." ORDER BY ".$order.' LIMIT '.self::PAGE_SIZE.' OFFSET '.$offset);
            $q->execute($params);$rows=$q->fetchAll();
            $this->presentCards($rows);
            $this->db->commit();
            return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'facets'=>$facets];
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** Check whether an alternate actually has published matching products.
     * A valid combination of individually available facets may still be empty.
     * @param array<string,string> $scope
     */
    public function hasPublishedMatch(string $locale,array $scope):bool
    {
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->beginTransaction();
        try{
            $predicate=$scope===[]?['sql'=>'','params'=>[]]:PublicCatalogFacets::predicate($scope,(new PublicCatalogFacets($this->db))->choices($locale));
            $q=$this->db->prepare('SELECT 1'.self::PUBLISHED.$predicate['sql'].' LIMIT 1');
            $q->execute(array_merge([$locale],$predicate['params']));
            $exists=$q->fetchColumn()!==false;$this->db->commit();return $exists;
        }catch(\DomainException){$this->db->rollBack();return false;}
        catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** Project only the lists used by the shared product presentation resolver.
     * Each import's historical metadata is read once per displayed page and
     * released before processing the next one; no latest/draft labels are used.
     * @param list<array<string,mixed>> $rows
     */
    private function presentCards(array &$rows):void
    {
        $byImport=[];
        foreach($rows as $index=>$row)$byImport[(string)$row['import_id']][]=$index;
        $metadataProjection="JSON_EXTRACT(metadata_json,'$.fields') AS fields";
        foreach(array_keys(ProductPresentation::BADGE_FIELDS) as $field)
            $metadataProjection.=", JSON_EXTRACT(metadata_json,'$.lists.$field') AS list_$field";
        $query=$this->db->prepare('SELECT '.$metadataProjection.' FROM nk_catalog_imports WHERE id=?');
        foreach($byImport as $id=>$indices){
            $query->execute([$id]);$source=$query->fetch();
            if(!is_array($source))throw new \RuntimeException('Historical metadata unavailable');
            $metadata=['fields'=>json_decode((string)($source['fields']??'[]'),true,flags:JSON_THROW_ON_ERROR),'lists'=>[]];
            foreach(array_keys(ProductPresentation::BADGE_FIELDS) as $field)
                $metadata['lists'][$field]=json_decode((string)($source['list_'.$field]??'[]'),true,flags:JSON_THROW_ON_ERROR);
            foreach($indices as $index){
                $row=&$rows[$index];$values=[];
                $row['packaging']=json_decode((string)($row['packaging']??'[]'),true,flags:JSON_THROW_ON_ERROR);
                foreach(array_keys(ProductPresentation::BADGE_FIELDS) as $field){
                    $key='badge_'.$field;
                    $values[$field]=json_decode((string)($row[$key]??'null'),true,flags:JSON_THROW_ON_ERROR);
                    unset($row[$key]);
                }
                $row['badges']=ProductPresentation::from(['values'=>$values,'metadata'=>$metadata])['badges'];
                unset($row['import_id'],$row);
            }
            unset($source,$metadata);
        }
    }
}
