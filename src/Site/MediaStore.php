<?php
declare(strict_types=1);
namespace NikCms\Site;

use NikCms\Core\Database;
use PDO;

final readonly class MediaStore
{
    public const MAX_BYTES=6291456;
    private const SITE_IMAGE_ID="CASE r.template_key WHEN 'layout' THEN JSON_UNQUOTE(JSON_EXTRACT(r.document,'$.logo_id')) WHEN 'home' THEN JSON_UNQUOTE(JSON_EXTRACT(r.document,'$.hero_id')) ELSE NULL END";
    public function __construct(private PDO $db,private string $storage){}
    /** @return list<array<string,mixed>> */
    public function list():array
    {
        return $this->db->query("SELECT m.id,m.label,m.mime,m.bytes,m.width,m.height,m.created_at,m.description,m.alt_hint,
          (SELECT COUNT(*) FROM nk_product_revision_media p WHERE p.media_id=m.id)
          +(SELECT COUNT(*) FROM nk_site_revisions r WHERE BINARY (".self::SITE_IMAGE_ID.")=BINARY CAST(m.id AS CHAR)) AS reference_count
          FROM nk_site_media m ORDER BY m.id DESC LIMIT 200")->fetchAll();
    }
    /** @return array<string,mixed>|null */
    public function find(int $id):?array
    {
        $q=$this->db->prepare('SELECT * FROM nk_site_media WHERE id=?');$q->execute([$id]);$row=$q->fetch();return is_array($row)?$row:null;
    }
    public function exists(int $id):bool{$row=$this->find($id);return $row!==null&&in_array($row['mime'],['image/png','image/jpeg','image/webp'],true);}
    public function add(string $content,string $label,int $actor):int
    {
        if(strlen($content)>self::MAX_BYTES||$content===''||trim($label)===''||mb_strlen($label)>120)throw new \DomainException('نام یا اندازه فایل معتبر نیست.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        $width=0;$height=0;
        if($mime==='application/pdf'){
            if(!str_starts_with($content,'%PDF-')||!str_ends_with(rtrim($content),"%%EOF"))throw new \DomainException('سند PDF معتبر نیست.');
        }else{
            $info=@getimagesizefromstring($content);
            if(!is_array($info)||!in_array($mime,['image/png','image/jpeg','image/webp'],true)||($info['mime']??'')!==$mime||
               $info[0]<1||$info[1]<1||$info[0]>5000||$info[1]>5000||$info[0]*$info[1]>16000000)throw new \DomainException('تنها تصویر معتبر PNG، JPG، WebP یا سند PDF پذیرفته می شود.');
            $width=$info[0];$height=$info[1];
        }
        $digest=hash('sha256',$content);
        $folder=$this->storage.'/media';
        if(!is_dir($folder)&&!@mkdir($folder,0700)&&!is_dir($folder))throw new \RuntimeException('Media storage unavailable');
        $file=$folder.'/'.$digest;
        if(is_link($file))throw new \RuntimeException('Invalid media path');
        if(!is_file($file)){
            $temp=tempnam($folder,'tmp-');
            if($temp===false)throw new \RuntimeException('Media storage unavailable');
            try{
                if(file_put_contents($temp,$content,LOCK_EX)!==strlen($content)||!chmod($temp,0600)||!rename($temp,$file))throw new \RuntimeException('Media write failed');
            }finally{if(is_file($temp))unlink($temp);}
        }
        if(is_link($file)||!hash_equals($digest,(string)hash_file('sha256',$file)))throw new \RuntimeException('Media checksum mismatch');
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('INSERT INTO nk_site_media(digest,label,mime,bytes,width,height,actor_id) VALUES(?,?,?,?,?,?,?)');
            $q->execute([$digest,trim($label),$mime,strlen($content),$width,$height,$actor]);
            $id=(int)$this->db->lastInsertId();
            Database::audit($this->db,$actor,'site.media.added',['id'=>$id,'digest'=>$digest]);$this->db->commit();return $id;
        }catch(\PDOException $e){if($this->db->inTransaction())$this->db->rollBack();if($e->getCode()==='23000')throw new \DomainException('این تصویر قبلا ثبت شده است.');throw $e;}
        catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    /** @param array<string,mixed> $record */
    public static function metadataFingerprint(array $record):string
    {
        return hash('sha256',json_encode([(int)$record['id'],(string)$record['label'],(string)$record['description'],(string)$record['alt_hint']],JSON_THROW_ON_ERROR));
    }
    public function configureMetadata(int $id,string $label,string $description,string $altHint,string $expected,int $actor):void
    {
        $label=trim($label);$description=trim($description);$altHint=trim($altHint);
        if($label===''||mb_strlen($label)>120||mb_strlen($description)>500||mb_strlen($altHint)>250||
           (!mb_check_encoding($label,'UTF-8')||!mb_check_encoding($description,'UTF-8')||!mb_check_encoding($altHint,'UTF-8'))||!preg_match('/\A[a-f0-9]{64}\z/',$expected))throw new \DomainException('فراداده فایل معتبر نیست.');
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT id,label,description,alt_hint,mime FROM nk_site_media WHERE id=? FOR UPDATE');
            $q->execute([$id]);$old=$q->fetch();
            if(!is_array($old))throw new \DomainException('فایل یافت نشد.');
            if($old['mime']==='application/pdf'&&$altHint!=='')throw new \DomainException('متن جایگزین تنها برای تصویر است.');
            if(!hash_equals(self::metadataFingerprint($old),$expected))throw new \DomainException('فراداده فایل تغییر کرده است. صفحه را دوباره باز کنید.');
            $next=['id'=>$id,'label'=>$label,'description'=>$description,'alt_hint'=>$altHint];
            if(!hash_equals(self::metadataFingerprint($old),self::metadataFingerprint($next))){
                $q=$this->db->prepare('UPDATE nk_site_media SET label=?,description=?,alt_hint=? WHERE id=?');$q->execute([$label,$description,$altHint,$id]);
                Database::audit($this->db,$actor,'site.media.metadata_changed',['id'=>$id,'before'=>$old,'after'=>$next]);
            }
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** Historical references are informational, never alter publication pointers.
     * @return array{products:list<array<string,mixed>>,layouts:list<array<string,mixed>>,count:int}
     */
    public function usage(int $id):array
    {
        $count=$this->db->prepare('SELECT COUNT(*) FROM nk_product_revision_media WHERE media_id=?');
        $count->execute([$id]);$total=(int)$count->fetchColumn();
        $q=$this->db->prepare("SELECT r.product_id,r.locale,r.revision,r.title,m.role,m.position,
          CASE WHEN r.id=p.published_id THEN 'published' WHEN r.id=p.draft_id THEN 'draft' ELSE 'history' END AS status,l.enabled
          FROM nk_product_revision_media m JOIN nk_product_revisions r ON r.id=m.revision_id
          JOIN nk_product_locales p ON p.product_id=r.product_id AND p.locale=r.locale
          JOIN nk_languages l ON l.code=r.locale WHERE m.media_id=? ORDER BY r.id DESC,m.role,m.position LIMIT 100");
        $q->execute([$id]);$products=$q->fetchAll();
        $count=$this->db->prepare("SELECT COUNT(*) FROM nk_site_revisions r WHERE BINARY (".self::SITE_IMAGE_ID.")=BINARY ?");
        $count->execute([(string)$id]);$total+=(int)$count->fetchColumn();
        $q=$this->db->prepare("SELECT r.template_key,r.locale,r.revision,CASE r.template_key WHEN 'layout' THEN JSON_UNQUOTE(JSON_EXTRACT(r.document,'$.brand')) ELSE JSON_UNQUOTE(JSON_EXTRACT(r.document,'$.title')) END AS title,
          CASE WHEN r.id=d.published_id THEN 'published' WHEN r.id=d.draft_id THEN 'draft' ELSE 'history' END AS status,l.enabled
          FROM nk_site_revisions r JOIN nk_site_documents d ON d.template_key=r.template_key AND d.locale=r.locale
          JOIN nk_languages l ON l.code=r.locale WHERE BINARY (".self::SITE_IMAGE_ID.")=BINARY ? ORDER BY r.id DESC LIMIT 100");
        $q->execute([(string)$id]);$layouts=$q->fetchAll();
        return ['products'=>$products,'layouts'=>$layouts,'count'=>$total];
    }

    /** Drop only an unreferenced library record. The immutable private blob
     * remains recoverable by re-upload; physical GC is a separate maintenance task.
     * All writers lock the referenced media row before saving a revision.
     */
    public function removeUnused(int $id,int $actor):void
    {
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT digest FROM nk_site_media WHERE id=? FOR UPDATE');
            $q->execute([$id]);$digest=$q->fetchColumn();
            if(!is_string($digest))throw new \DomainException('فایل یافت نشد.');
            $q=$this->db->prepare('SELECT 1 FROM nk_product_revision_media WHERE media_id=? LIMIT 1');
            $q->execute([$id]);$used=$q->fetchColumn()!==false;
            $q=$this->db->prepare("SELECT 1 FROM nk_site_revisions r WHERE BINARY (".self::SITE_IMAGE_ID.")=BINARY ? LIMIT 1");
            $q->execute([(string)$id]);$used=$used||$q->fetchColumn()!==false;
            if($used)throw new \DomainException('فایل در یک نسخه یا تاریخچه استفاده شده و قابل خروج از کتابخانه نیست.');
            $q=$this->db->prepare('DELETE FROM nk_site_media WHERE id=?');$q->execute([$id]);
            Database::audit($this->db,$actor,'site.media.removed',['id'=>$id,'digest'=>$digest]);
            $this->db->commit();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    public function publicReference(int $id):bool
    {
        $q=$this->db->prepare("SELECT 1 FROM nk_site_documents d JOIN nk_site_revisions r ON r.id=d.published_id JOIN nk_languages l ON l.code=d.locale AND l.enabled=1 WHERE BINARY (".self::SITE_IMAGE_ID.")=BINARY ? LIMIT 1");
        $q->execute([(string)$id]);if($q->fetchColumn()!==false)return true;
        $q=$this->db->prepare('SELECT 1 FROM nk_product_revision_media m JOIN nk_product_locales p ON p.published_id=m.revision_id JOIN nk_languages l ON l.code=p.locale AND l.enabled=1 WHERE m.media_id=? LIMIT 1');
        $q->execute([$id]);return $q->fetchColumn()!==false;
    }
    /** @param array<string,mixed> $record
     * @return array{content:string,mime:string,digest:string,derived:bool}
     */
    public function thumbnail(array $record):array
    {
        return (new MediaThumbnail($this->storage))->variant($record,$this->content($record));
    }

    /** @param array<string,mixed> $record */
    public function content(array $record):string
    {
        $digest=(string)$record['digest'];
        if(!preg_match('/\A[a-f0-9]{64}\z/',$digest))throw new \RuntimeException('Invalid media checksum');
        $path=$this->storage.'/media/'.$digest;
        $size=(int)$record['bytes'];
        $content=is_file($path)&&!is_link($path)&&$size>0&&$size<=self::MAX_BYTES&&filesize($path)===$size?file_get_contents($path,false,null,0,self::MAX_BYTES+1):false;
        if($content===false||strlen($content)!==$size||!hash_equals($digest,hash('sha256',$content)))throw new \RuntimeException('Missing or corrupted media');
        return $content;
    }
}
