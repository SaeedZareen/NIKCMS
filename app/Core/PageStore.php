<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class PageStore{
    private ContentStore $base;
    private string $locale;
    public function __construct(private PDO $db,private Audit $audit,?string $locale=null){$this->base=new ContentStore($db,$audit);$this->locale=$locale??Locale::content();if(!isset(Locale::languages()[$this->locale]))throw new HttpError(404,'زبان معتبر نیست.');}
    public function list():array{
        if($this->locale==='fa')return $this->base->list();
        return Database::query($this->db,'SELECT e.id,e.type_key,l.*,r.title FROM cms_entries e JOIN cms_page_locales l ON l.entry_id=e.id JOIN cms_page_locale_revisions r ON r.entry_id=e.id AND r.locale=l.locale AND r.revision=l.current_revision WHERE e.type_key=? AND l.locale=? ORDER BY l.updated_at DESC,e.id DESC',['page',$this->locale])->fetchAll();
    }
    public function get(string $id):array{
        if($this->locale==='fa')return $this->base->get($id);
        if(!valid_uuid($id))throw new HttpError(404,'صفحه پیدا نشد.');
        $r=Database::query($this->db,'SELECT e.id,l.*,r.title,r.payload_json FROM cms_entries e JOIN cms_page_locales l ON l.entry_id=e.id JOIN cms_page_locale_revisions r ON r.entry_id=e.id AND r.locale=l.locale AND r.revision=l.current_revision WHERE e.type_key=? AND e.id=? AND l.locale=?',['page',$id,$this->locale])->fetch();
        if(!$r)throw new HttpError(404,'صفحه پیدا نشد.');$r['payload']=json_decode($r['payload_json'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public function translationDraft(string $id):array{
        if(!valid_uuid($id)||!Database::query($this->db,'SELECT id FROM cms_entries WHERE id=? AND type_key=?',[$id,'page'])->fetch())throw new HttpError(404,'صفحه پیدا نشد.');
        try{return $this->get($id);}catch(HttpError $e){if($e->status!==404)throw $e;}
        return ['id'=>$id,'title'=>'','current_revision'=>0,'published_revision'=>null,'published_slug'=>null,'payload'=>['slug'=>'','body'=>'','seo_title'=>'','seo_description'=>'']];
    }
    public function history(string $id):array{
        if($this->locale==='fa')return $this->base->history($id);
        return Database::query($this->db,'SELECT r.revision,r.title,r.created_at,u.display_name FROM cms_page_locale_revisions r LEFT JOIN cms_users u ON u.id=r.author_id WHERE r.entry_id=? AND r.locale=? ORDER BY r.revision DESC LIMIT 100',[$id,$this->locale])->fetchAll();
    }
    private function lock(string $id,int $expected):?array{
        if(!valid_uuid($id)||!Database::query($this->db,'SELECT id FROM cms_entries WHERE id=? AND type_key=? FOR UPDATE',[$id,'page'])->fetch())throw new HttpError(404,'صفحه پیدا نشد.');
        $r=Database::query($this->db,'SELECT * FROM cms_page_locales WHERE entry_id=? AND locale=? FOR UPDATE',[$id,$this->locale])->fetch();
        if((int)($r['current_revision']??0)!==$expected)throw new HttpError(409,'این صفحه در نشست دیگری تغییر کرده است. قبل از ادامه صفحه را تازه کنید.');
        return $r?:null;
    }
    private function available(string $slug,string $id):void{
        if(Database::query($this->db,'SELECT entry_id FROM cms_page_locales WHERE locale=? AND (slug=? OR published_slug=?) AND entry_id<>? LIMIT 1',[$this->locale,$slug,$slug,$id])->fetch())throw new HttpError(409,'نام مسیر صفحه قبلا استفاده شده است.');
    }
    private function insertRevision(string $id,int $rev,string $title,array $payload,string $actor):void{
        Database::query($this->db,'INSERT INTO cms_page_locale_revisions(entry_id,locale,revision,title,payload_json,author_id) VALUES(?,?,?,?,?,?)',[$id,$this->locale,$rev,$title,json_value($payload),$actor]);
    }
    public function save(?string $id,int $expected,string $title,array $payload,string $actor):string{
        if($this->locale==='fa')return $this->base->save($id,$expected,$title,$payload,$actor);
        try{return Database::tx($this->db,function()use($id,$expected,$title,$payload,$actor){
            if($id===null){$id=uuid();Database::query($this->db,'INSERT INTO cms_entries(id,type_key,slug,current_revision,created_by) VALUES(?,?,?,?,?)',[$id,'page','loc-'.$id,0,$actor]);}
            $row=$this->lock($id,$expected);$rev=$expected+1;$this->available($payload['slug'],$id);
            if(!$row)Database::query($this->db,'INSERT INTO cms_page_locales(entry_id,locale,slug,current_revision) VALUES(?,?,?,?)',[$id,$this->locale,$payload['slug'],$rev]);
            else Database::query($this->db,'UPDATE cms_page_locales SET slug=?,current_revision=?,updated_at=UTC_TIMESTAMP() WHERE entry_id=? AND locale=?',[$payload['slug'],$rev,$id,$this->locale]);
            $this->insertRevision($id,$rev,$title,$payload,$actor);$this->audit->event($actor,'content.save',$id,['revision'=>$rev,'locale'=>$this->locale]);return $id;
        });}catch(\PDOException $x){if($x->getCode()==='23000')throw new HttpError(409,'نام مسیر صفحه تکراری است.');throw $x;}
    }
    public function publish(string $id,int $expected,string $actor,bool $on):void{
        if($this->locale==='fa'){$this->base->publish($id,$expected,$actor,$on);return;}
        try{Database::tx($this->db,function()use($id,$expected,$actor,$on){
            $r=$this->lock($id,$expected);if(!$r||$expected<1)throw new HttpError(422,'ابتدا پیش نویس را ذخیره کنید.');
            if($on){$this->available($r['slug'],$id);Database::query($this->db,'UPDATE cms_page_locales SET published_revision=current_revision,published_slug=slug,published_at=UTC_TIMESTAMP() WHERE entry_id=? AND locale=?',[$id,$this->locale]);}
            else Database::query($this->db,'UPDATE cms_page_locales SET published_revision=NULL,published_slug=NULL,published_at=NULL WHERE entry_id=? AND locale=?',[$id,$this->locale]);
            $this->audit->event($actor,$on?'content.publish':'content.unpublish',$id,['revision'=>$expected,'locale'=>$this->locale]);
        });}catch(\PDOException $x){if($x->getCode()==='23000')throw new HttpError(409,'مسیر انتشار تکراری است.');throw $x;}
    }
    public function restore(string $id,int $expected,int $from,string $actor):void{
        if($this->locale==='fa'){$this->base->restore($id,$expected,$from,$actor);return;}
        Database::tx($this->db,function()use($id,$expected,$from,$actor){
            $r=$this->lock($id,$expected);if(!$r)throw new HttpError(404,'صفحه پیدا نشد.');
            $old=Database::query($this->db,'SELECT title,payload_json FROM cms_page_locale_revisions WHERE entry_id=? AND locale=? AND revision=?',[$id,$this->locale,$from])->fetch();if(!$old)throw new HttpError(404,'نسخه پیدا نشد.');
            $p=json_decode($old['payload_json'],true,512,JSON_THROW_ON_ERROR);$this->available($p['slug'],$id);$rev=$expected+1;
            Database::query($this->db,'UPDATE cms_page_locales SET slug=?,current_revision=?,updated_at=UTC_TIMESTAMP() WHERE entry_id=? AND locale=?',[$p['slug'],$rev,$id,$this->locale]);$this->insertRevision($id,$rev,$old['title'],$p,$actor);$this->audit->event($actor,'content.restore',$id,['locale'=>$this->locale,'from'=>$from,'revision'=>$rev]);
        });
    }
    public function published(string $slug):?array{
        if($this->locale==='fa')return $this->base->published($slug);
        $r=Database::query($this->db,'SELECT e.id,l.published_slug,r.title,r.payload_json FROM cms_entries e JOIN cms_page_locales l ON l.entry_id=e.id JOIN cms_page_locale_revisions r ON r.entry_id=e.id AND r.locale=l.locale AND r.revision=l.published_revision WHERE e.type_key=? AND l.locale=? AND l.published_slug=?',['page',$this->locale,$slug])->fetch();
        if(!$r)return null;$r['payload']=json_decode($r['payload_json'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public function publicList():array{
        if($this->locale==='fa')return $this->base->publicList();
        return Database::query($this->db,"SELECT e.id,l.published_slug,r.title FROM cms_entries e JOIN cms_page_locales l ON l.entry_id=e.id JOIN cms_page_locale_revisions r ON r.entry_id=e.id AND r.locale=l.locale AND r.revision=l.published_revision WHERE e.type_key='page' AND l.locale=? ORDER BY l.published_at DESC LIMIT 100",[$this->locale])->fetchAll();
    }
    public function variants(string $id):array{
        if(!valid_uuid($id))return [];
        $out=[];$base=Database::query($this->db,"SELECT current_revision,published_slug FROM cms_entries WHERE id=? AND type_key='page'",[$id])->fetch();if(!$base)return [];
        if((int)$base['current_revision']>0)$out['fa']=$base;
        foreach(Database::query($this->db,'SELECT locale,current_revision,published_slug FROM cms_page_locales WHERE entry_id=?',[$id]) as $r)$out[$r['locale']]=$r;return $out;
    }
    public function targets():array{
        $out=['home'=>url('', ['lang'=>$this->locale])];
        $rows=$this->locale==='fa'?$this->db->query("SELECT id,published_slug FROM cms_entries WHERE type_key='page' AND published_revision IS NOT NULL"):Database::query($this->db,'SELECT entry_id AS id,published_slug FROM cms_page_locales WHERE locale=? AND published_revision IS NOT NULL',[$this->locale]);
        foreach($rows as $r)$out['page:'.$r['id']]=url('page',['slug'=>$r['published_slug'],'lang'=>$this->locale]);return $out;
    }
}
