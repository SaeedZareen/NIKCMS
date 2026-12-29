<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\Database;
use PDO;

final readonly class CatalogStore
{
    public function __construct(private PDO $db) {}

    /** @return list<array<string,mixed>> */
    public function products(): array
    {
        return $this->db->query('SELECT p.id,p.name_fa,p.source_code,p.source_version,
          (SELECT COUNT(*) FROM nk_product_locales l WHERE l.product_id=p.id AND l.published_id IS NOT NULL) AS published
          FROM nk_products p ORDER BY p.name_fa,p.id LIMIT 1000')->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function product(string $id): ?array
    {
        $q=$this->db->prepare('SELECT p.*, i.metadata_json FROM nk_products p JOIN nk_catalog_imports i ON i.id=p.import_id WHERE p.id=?');
        $q->execute([$id]);$p=$q->fetch();
        if (!is_array($p)) return null;
        $p['values']=json_decode((string)$p['source_values'],true,flags:JSON_THROW_ON_ERROR);
        $p['metadata']=json_decode((string)$p['metadata_json'],true,flags:JSON_THROW_ON_ERROR);
        unset($p['source_values'],$p['metadata_json']);
        return $p;
    }

    /** @return array{rows:list<array<string,mixed>>,fingerprint:string,conflicts:int,new:int,same:int,unapproved:int} */
    public function preview(EntryEnvelope $source): array
    {
        $rows=[];$conflicts=0;$new=0;$same=0;
        $q=$this->db->prepare('SELECT id,source_version,source_hash FROM nk_products WHERE id=?');
        $code=$this->db->prepare('SELECT id FROM nk_products WHERE source_code=?');
        foreach($source->products as $p) {
            $q->execute([$p['id']]);$current=$q->fetch();
            $collision=false;
            if ($p['code']!==null) {
                $code->execute([$p['code']]);$other=$code->fetchColumn();
                $collision=is_string($other)&&$other!==$p['id'];
            }
            if ($collision) {$state='conflict';$conflicts++;}
            elseif (!is_array($current)) {$state='new';$new++;}
            elseif ((int)$current['source_version']===$p['version']&&hash_equals((string)$current['source_hash'],$p['hash'])) {$state='same';$same++;}
            else {$state='conflict';$conflicts++;}
            $rows[]=['id'=>$p['id'],'name'=>$p['name_fa'],'code'=>$p['code'],'version'=>$p['version'],'state'=>$state,
             'stored_version'=>is_array($current)?(int)$current['source_version']:null,'stored_hash'=>is_array($current)?$current['source_hash']:null];
        }
        $fingerprint=hash('sha256',$source->digest.json_encode($rows,JSON_THROW_ON_ERROR));
        return compact('rows','fingerprint','conflicts','new','same')+['unapproved'=>$source->unapproved];
    }

    public function commit(EntryEnvelope $source,string $fingerprint,int $actor): int
    {
        $lock='nk-catalog-'.substr(hash('sha256',(string)$this->db->query('SELECT DATABASE()')->fetchColumn()),0,40);
        $q=$this->db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new \DomainException('ورود دیگری در حال انجام است.');
        try {
            $this->db->beginTransaction();
            $plan=$this->preview($source);
            if (!hash_equals($plan['fingerprint'],$fingerprint)||$plan['conflicts']>0) throw new \DomainException('پیش نمایش منقضی شده یا دارای تعارض است.');
            if ($plan['new']===0) {$this->db->commit();return 0;}
            $import=$this->db->prepare('INSERT INTO nk_catalog_imports(digest,source_revision,config_revision,metadata_json,actor_id) VALUES(?,?,?,?,?)');
            $import->execute([$source->digest,$source->revision,$source->configRevision,json_encode($source->metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
            $importId=(int)$this->db->lastInsertId();
            $insert=$this->db->prepare('INSERT INTO nk_products(id,name_fa,source_code,source_version,source_hash,source_values,import_id) VALUES(?,?,?,?,?,?,?)');
            foreach($source->products as $index=>$p) if ($plan['rows'][$index]['state']==='new') {
                $insert->execute([$p['id'],$p['name_fa'],$p['code'],$p['version'],$p['hash'],
                  json_encode($p['values'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION),$importId]);
            }
            Database::audit($this->db,$actor,'catalog.imported',['import_id'=>$importId,'new'=>$plan['new']]);
            $this->db->commit();
            return $plan['new'];
        } catch(\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        } finally {
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
        }
    }

    /** @return list<array<string,mixed>> */
    public function languages(): array
    {
        return $this->db->query('SELECT code,label,direction FROM nk_languages WHERE enabled=1 ORDER BY sort_order,code')->fetchAll();
    }
}
