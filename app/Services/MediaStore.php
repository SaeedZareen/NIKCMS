<?php
declare(strict_types=1);
namespace Core\Services;
use PDO;
use Core\Core\{Audit,Database,HttpError};
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
/** Immutable bytes retained for historical revisions. Archive changes only picker visibility. */
final class MediaStore {
    public const MAX_BYTES=2097152;
    public const MIME=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
    public function __construct(private PDO $db,private Audit $audit){}
    public function list():array{
        return Database::query($this->db,'SELECT id,label,mime,size_bytes,width_px,height_px,archived,created_at FROM cms_media ORDER BY archived,created_at DESC,id')->fetchAll();
    }
    public function options():array{
        return array_map(fn($m)=>['id'=>$m['id'],'label'=>$m['label'],'kind'=>$m['mime']==='application/pdf'?'pdf':'image','archived'=>(bool)$m['archived'],'url'=>url('admin/media/view',['id'=>$m['id']])],$this->list());
    }
    public function kind(string $id,bool $allowArchived=false):?string{
        if(!valid_uuid($id))return null;
        $mime=Database::query($this->db,'SELECT mime FROM cms_media WHERE id=? AND (archived=0 OR ?=1)',[$id,(int)$allowArchived])->fetchColumn();
        return isset(self::MIME[$mime])?($mime==='application/pdf'?'pdf':'image'):null;
    }
    public function upload(array $f,string $label,string $actor):string{
        $label=validate_text($label,1,160,'نام رسانه');
        if(($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))throw new HttpError(422,'فایل معتبر انتخاب کنید.');
        $size=filesize($f['tmp_name']);
        if($size===false||$size<1||$size>self::MAX_BYTES)throw new HttpError(422,'حجم فایل باید حداکثر 2 مگابایت باشد.');
        $bytes=file_get_contents($f['tmp_name']);
        if($bytes===false||strlen($bytes)!==$size)throw new HttpError(422,'فایل معتبر انتخاب کنید.');
        [$mime,$w,$h]=self::inspect($bytes);
        $id=uuid();$hash=hash('sha256',$bytes);
        Database::tx($this->db,function()use($id,$label,$mime,$size,$w,$h,$hash,$bytes,$actor){
            Database::query($this->db,'INSERT INTO cms_media(id,label,mime,size_bytes,width_px,height_px,sha256,bytes,author_id) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$label,$mime,$size,$w,$h,$hash,$bytes,$actor]);
            $this->audit->event($actor,'media.upload',$id,['mime'=>$mime,'size'=>$size]);
        });
        return $id;
    }
    /** Entry final export permits 3 MB. Caller must hold the catalog transaction. */
    public function importBytes(string $label,string $bytes,string $expectedMime,string $actor):string{
        if(!$this->db->inTransaction()||strlen($bytes)<1||strlen($bytes)>CatalogSchema::MAX_ASSET)throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');
        [$mime,$w,$h]=self::inspect($bytes);if($mime!==$expectedMime)throw new HttpError(422,'اطلاعات کاتالوگ نامعتبر است.');
        $hash=hash('sha256',$bytes);$id=Database::query($this->db,'SELECT id FROM cms_media WHERE sha256=? AND mime=? AND archived=0 ORDER BY id LIMIT 1',[$hash,$mime])->fetchColumn();
        if(is_string($id))return $id;
        $id=uuid();$label=mb_substr($label,0,160);
        Database::query($this->db,'INSERT INTO cms_media(id,label,mime,size_bytes,width_px,height_px,sha256,bytes,author_id) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$label,$mime,strlen($bytes),$w,$h,$hash,$bytes,$actor]);
        $this->audit->event($actor,'media.upload',$id,['mime'=>$mime,'size'=>strlen($bytes),'source'=>'catalog']);return $id;
    }
    public static function inspect(string $bytes):array{
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!isset(self::MIME[$mime]))throw new HttpError(422,'فقط تصویر JPG، PNG، WebP یا PDF مجاز است.');
        if($mime==='application/pdf'){
            if(!str_starts_with($bytes,'%PDF-')||!str_contains(substr($bytes,-1024),'%%EOF'))throw new HttpError(422,'فایل معتبر انتخاب کنید.');
            return [$mime,null,null];
        }
        $info=@getimagesizefromstring($bytes);
        if(!$info||($info['mime']??'')!==$mime||$info[0]<1||$info[1]<1||$info[0]>6000||$info[1]>6000||$info[0]*$info[1]>24000000)throw new HttpError(422,'ابعاد تصویر معتبر نیست.');
        return [$mime,$info[0],$info[1]];
    }
    public function archive(string $id,bool $archived,string $actor):void{
        if(!valid_uuid($id))throw new HttpError(404,'رسانه پیدا نشد.');
        Database::tx($this->db,function()use($id,$archived,$actor){
            if(!Database::query($this->db,'SELECT id FROM cms_media WHERE id=? FOR UPDATE',[$id])->fetch())throw new HttpError(404,'رسانه پیدا نشد.');
            Database::query($this->db,'UPDATE cms_media SET archived=? WHERE id=?',[(int)$archived,$id]);
            $this->audit->event($actor,$archived?'media.archive':'media.restore',$id);
        });
    }
    public function send(string $id):void{
        if(!valid_uuid($id))throw new HttpError(404,'رسانه پیدا نشد.');
        $r=Database::query($this->db,'SELECT mime,size_bytes,bytes FROM cms_media WHERE id=?',[$id])->fetch();
        if(!$r||!isset(self::MIME[$r['mime']]))throw new HttpError(404,'رسانه پیدا نشد.');
        session_write_close();
        header('Content-Type: '.$r['mime']);
        header('Content-Length: '.(int)$r['size_bytes']);
        header('Content-Disposition: '.($r['mime']==='application/pdf'?'attachment':'inline').'; filename="media-'.$id.'.'.self::MIME[$r['mime']].'"');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Security-Policy: default-src \'none\'; sandbox');
        echo $r['bytes'];
    }
}
