<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class ContentStore {
    public function __construct(private PDO $db,private Audit $audit){}
    public function list(string $type='page'):array{
        return Database::query($this->db,'SELECT e.*,r.title FROM cms_entries e JOIN cms_revisions r ON r.entry_id=e.id AND r.revision=e.current_revision WHERE e.type_key=? ORDER BY e.updated_at DESC,e.id DESC',[$type])->fetchAll();
    }
    public function get(string $id):array{
        if(!valid_uuid($id))throw new HttpError(404,'صفحه پیدا نشد.');
        $r=Database::query($this->db,'SELECT e.*,r.title,r.payload_json FROM cms_entries e JOIN cms_revisions r ON r.entry_id=e.id AND r.revision=e.current_revision WHERE e.id=?',[$id])->fetch();
        if(!$r)throw new HttpError(404,'صفحه پیدا نشد.');$r['payload']=json_decode($r['payload_json'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public function history(string $id):array{
        return Database::query($this->db,'SELECT r.revision,r.title,r.created_at,u.display_name FROM cms_revisions r LEFT JOIN cms_users u ON u.id=r.author_id WHERE r.entry_id=? ORDER BY r.revision DESC LIMIT 100',[$id])->fetchAll();
    }
    private function lock(string $id,int $expected):array{
        $r=Database::query($this->db,'SELECT * FROM cms_entries WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$r)throw new HttpError(404,'صفحه پیدا نشد.');
        if((int)$r['current_revision']!==$expected)throw new HttpError(409,'این صفحه در نشست دیگری تغییر کرده است. قبل از ادامه صفحه را تازه کنید.');
        return $r;
    }
    private function availableSlug(string $type,string $slug,string $id):void{
        if(Database::query($this->db,'SELECT id FROM cms_entries WHERE type_key=? AND (slug=? OR published_slug=?) AND id<>? LIMIT 1',[$type,$slug,$slug,$id])->fetch())throw new HttpError(409,'نام مسیر صفحه قبلا استفاده شده است.');
    }
    public static function formPayload():array{
        $title=validate_text(param('title'),1,240,'عنوان');
        $slug=strtolower(normalize(param('slug')));
        if(strlen($slug)>160||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))throw new HttpError(422,'مسیر باید فقط حروف انگلیسی، ارقام و خط تیره داشته باشد.');
        $payload=['slug'=>$slug,'body'=>validate_text(param('body'),0,100000,'متن صفحه'),'seo_title'=>validate_text(param('seo_title'),0,160,'عنوان SEO'),'seo_description'=>validate_text(param('seo_description'),0,320,'توضیحات SEO')];
        return [$title,$payload];
    }
    public function save(?string $id,int $expected,string $title,array $payload,string $actor):string{
        if($id!==null&&!valid_uuid($id))throw new HttpError(422,'شناسه معتبر نیست.');
        try{return Database::tx($this->db,function()use($id,$expected,$title,$payload,$actor){
            if($id===null){$id=uuid();$rev=1;$this->availableSlug('page',$payload['slug'],$id);Database::query($this->db,'INSERT INTO cms_entries(id,type_key,slug,current_revision,created_by) VALUES(?,?,?,?,?)',[$id,'page',$payload['slug'],$rev,$actor]);}
            else{$row=$this->lock($id,$expected);$rev=$expected+1;$this->availableSlug($row['type_key'],$payload['slug'],$id);Database::query($this->db,'UPDATE cms_entries SET slug=?,current_revision=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$payload['slug'],$rev,$id]);}
            Database::query($this->db,'INSERT INTO cms_revisions(entry_id,revision,title,payload_json,author_id) VALUES(?,?,?,?,?)',[$id,$rev,$title,json_value($payload),$actor]);
            $this->audit->event($actor,'content.save',$id,['revision'=>$rev,'type'=>'page']);return $id;
        });}catch(\PDOException $x){if($x->getCode()==='23000')throw new HttpError(409,'نام مسیر صفحه تکراری است.');throw $x;}
    }
    public function publish(string $id,int $expected,string $actor,bool $publish):void{
        try{Database::tx($this->db,function()use($id,$expected,$actor,$publish){
            $r=$this->lock($id,$expected);if($expected<1)throw new HttpError(422,'ابتدا پیش نویس را ذخیره کنید.');
            if($publish){$this->availableSlug($r['type_key'],$r['slug'],$id);Database::query($this->db,'UPDATE cms_entries SET published_revision=current_revision,published_slug=slug,published_at=UTC_TIMESTAMP() WHERE id=?',[$id]);}
            else Database::query($this->db,'UPDATE cms_entries SET published_revision=NULL,published_slug=NULL,published_at=NULL WHERE id=?',[$id]);
            $this->audit->event($actor,$publish?'content.publish':'content.unpublish',$id,['revision'=>$expected]);
        });}catch(\PDOException $x){if($x->getCode()==='23000')throw new HttpError(409,'مسیر انتشار تکراری است.');throw $x;}
    }
    public function restore(string $id,int $expected,int $from,string $actor):void{
        Database::tx($this->db,function()use($id,$expected,$from,$actor){
            $r=$this->lock($id,$expected);$old=Database::query($this->db,'SELECT title,payload_json FROM cms_revisions WHERE entry_id=? AND revision=?',[$id,$from])->fetch();
            if(!$old)throw new HttpError(404,'نسخه پیدا نشد.');
            $payload=json_decode($old['payload_json'],true,512,JSON_THROW_ON_ERROR);$this->availableSlug($r['type_key'],$payload['slug'],$id);$rev=$expected+1;
            Database::query($this->db,'UPDATE cms_entries SET slug=?,current_revision=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$payload['slug'],$rev,$id]);
            Database::query($this->db,'INSERT INTO cms_revisions(entry_id,revision,title,payload_json,author_id) VALUES(?,?,?,?,?)',[$id,$rev,$old['title'],$old['payload_json'],$actor]);
            $this->audit->event($actor,'content.restore',$id,['from'=>$from,'revision'=>$rev]);
        });
    }
    public function published(string $slug):?array{
        $r=Database::query($this->db,'SELECT e.id,e.published_slug,r.title,r.payload_json FROM cms_entries e JOIN cms_revisions r ON r.entry_id=e.id AND r.revision=e.published_revision WHERE e.type_key=? AND e.published_slug=?',['page',$slug])->fetch();
        if(!$r)return null;$r['payload']=json_decode($r['payload_json'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public function publicList():array{return $this->db->query("SELECT e.id,e.published_slug,r.title FROM cms_entries e JOIN cms_revisions r ON r.entry_id=e.id AND r.revision=e.published_revision WHERE e.type_key='page' ORDER BY e.published_at DESC LIMIT 100")->fetchAll();}
}
