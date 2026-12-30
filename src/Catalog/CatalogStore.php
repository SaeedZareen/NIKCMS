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

    /** @return array{rows:list<array<string,mixed>>,fingerprint:string,conflicts:int,new:int,updated:int,same:int,unapproved:int} */
    public function preview(EntryEnvelope $source): array
    {
        $labels=[];foreach($source->metadata['fields'] as $field)if(is_array($field)&&is_string($field['key']??null)&&is_string($field['label']??null))$labels[$field['key']]=$field['label'];
        $rows=[];$conflicts=0;$new=0;$same=0;$updated=0;
        $q=$this->db->prepare('SELECT id,source_version,source_hash,source_values FROM nk_products WHERE id=?');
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
            elseif ($p['version']>(int)$current['source_version']) {$state='update';$updated++;}
            else {$state='conflict';$conflicts++;}
            $changes=[];
            if($state==='update'&&is_array($current)){
                $old=json_decode((string)$current['source_values'],true,flags:JSON_THROW_ON_ERROR);
                foreach(array_unique(array_merge(array_keys($old),array_keys($p['values']))) as $field)
                    if(!array_key_exists($field,$old)||!array_key_exists($field,$p['values'])||$old[$field]!==$p['values'][$field])$changes[]=$field;
            }
            $changedLabels=array_map(static fn(string $field):string=>$labels[$field]??$field,$changes);
            $rows[]=['id'=>$p['id'],'name'=>$p['name_fa'],'code'=>$p['code'],'version'=>$p['version'],'state'=>$state,'changes'=>$changes,'change_labels'=>$changedLabels,
             'stored_version'=>is_array($current)?(int)$current['source_version']:null,'stored_hash'=>is_array($current)?$current['source_hash']:null];
        }
        $fingerprint=hash('sha256',$source->digest.json_encode($rows,JSON_THROW_ON_ERROR));
        return compact('rows','fingerprint','conflicts','new','updated','same')+['unapproved'=>$source->unapproved];
    }

    /** @return array{new:int,updated:int} */
    public function commit(EntryEnvelope $source,string $fingerprint,int $actor): array
    {
        $lock='nk-catalog-'.substr(hash('sha256',(string)$this->db->query('SELECT DATABASE()')->fetchColumn()),0,40);
        $q=$this->db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new \DomainException('ورود دیگری در حال انجام است.');
        try {
            $this->db->beginTransaction();
            $plan=$this->preview($source);
            if (!hash_equals($plan['fingerprint'],$fingerprint)||$plan['conflicts']>0) throw new \DomainException('پیش نمایش منقضی شده یا دارای تعارض است.');
            if ($plan['new']===0&&$plan['updated']===0) {$this->db->commit();return ['new'=>0,'updated'=>0];}
            $import=$this->db->prepare('INSERT INTO nk_catalog_imports(digest,source_revision,config_revision,metadata_json,actor_id) VALUES(?,?,?,?,?)');
            $import->execute([$source->digest,$source->revision,$source->configRevision,json_encode($source->metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
            $importId=(int)$this->db->lastInsertId();
            $insert=$this->db->prepare('INSERT INTO nk_products(id,name_fa,source_code,source_version,source_hash,source_values,import_id) VALUES(?,?,?,?,?,?,?)');
            $update=$this->db->prepare('UPDATE nk_products SET name_fa=?,source_code=?,source_version=?,source_hash=?,source_values=?,import_id=? WHERE id=? AND source_version=?');
            $history=$this->db->prepare('INSERT INTO nk_product_sources(product_id,source_version,source_hash,name_fa,source_code,source_values,import_id) VALUES(?,?,?,?,?,?,?)');
            foreach($source->products as $index=>$p) {
                $row=$plan['rows'][$index];if(!in_array($row['state'],['new','update'],true))continue;
                $json=json_encode($p['values'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
                if($row['state']==='new')$insert->execute([$p['id'],$p['name_fa'],$p['code'],$p['version'],$p['hash'],$json,$importId]);
                else{
                    $update->execute([$p['name_fa'],$p['code'],$p['version'],$p['hash'],$json,$importId,$p['id'],$row['stored_version']]);
                    if($update->rowCount()!==1)throw new \DomainException('نسخه محصول همزمان تغییر کرده است.');
                }
                $history->execute([$p['id'],$p['version'],$p['hash'],$p['name_fa'],$p['code'],$json,$importId]);
            }
            Database::audit($this->db,$actor,'catalog.imported',['import_id'=>$importId,'new'=>$plan['new'],'updated'=>$plan['updated']]);
            $this->db->commit();
            return ['new'=>$plan['new'],'updated'=>$plan['updated']];
        } catch(\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        } finally {
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
        }
    }

    /** @return list<array<string,mixed>> */
    public function sourceHistory(string $product):array
    {
        $q=$this->db->prepare('SELECT source_version,name_fa,source_code,created_at FROM nk_product_sources WHERE product_id=? ORDER BY source_version DESC LIMIT 50');
        $q->execute([$product]);return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function languages(): array
    {
        return $this->db->query('SELECT code,label,direction FROM nk_languages WHERE enabled=1 ORDER BY sort_order,code')->fetchAll();
    }
}
