<?php
declare(strict_types=1);
namespace NikCms\Catalog;

/** Validates only the controlled source envelope, preserves all technical values exactly.
 * Rendering, media accept/import and schema-definition management are separate concerns.
 */
final readonly class EntryEnvelope
{
    public const MAX_BYTES=8*1024*1024;
    public const MAX_STREAM_BYTES=56*1024*1024;
    /** @param array<string,mixed> $metadata @param list<array<string,mixed>>|EntryProductSpool $products */
    private function __construct(public string $digest, public int $revision, public int $configRevision,
        public array $metadata, public array|EntryProductSpool $products, public int $unapproved) {}

    public static function parse(string $json): self
    {
        if (strlen($json)>self::MAX_BYTES) throw new \DomainException('فایل از حد مجاز نسخه آزمایشی بزرگتر است.');
        try {
            $document=json_decode($json,false,128,JSON_THROW_ON_ERROR);
            $schema=json_decode((string)file_get_contents(__DIR__.'/entry-envelope.schema.json'),false,128,JSON_THROW_ON_ERROR);
            if (!(new \Opis\JsonSchema\Validator())->validate($document,$schema)->isValid()) throw new \DomainException('ساختار فایل Entry نسخه 2.0 معتبر نیست.');
            unset($document,$schema);
            $data=json_decode($json,true,128,JSON_THROW_ON_ERROR);
        }
        catch (\JsonException) { throw new \DomainException('فایل JSON معتبر نیست.'); }
        return self::normalize($data,$data['products']??[],hash('sha256',$json));
    }

    /** Bounded parser for larger files; HTTP transport has a separate tested cap. */
    public static function parseFile(string $path):self
    {
        $file=fopen($path,'rb');
        if($file===false)throw new \RuntimeException('Entry file unavailable');
        try{
            if(!flock($file,LOCK_SH))throw new \RuntimeException('Entry file lock failed');
            $stat=fstat($file);
            $size=$stat['size']??0;
            if($size<1||$size>self::MAX_STREAM_BYTES)throw new \DomainException('اندازه فایل از سقف پردازش بیشتر است.');
            // Native validation checks all lexical syntax, UTF-8, trailing data and
            // depth before SAX. Reserve headroom for the validation buffer.
            $limit=ini_parse_quantity((string)ini_get('memory_limit'));
            if($limit>0&&$limit-memory_get_usage(true)<2*$size+12*1024*1024)throw new \DomainException('حافظه میزبان برای بررسی امن این فایل کافی نیست.');
            $json=stream_get_contents($file,self::MAX_STREAM_BYTES+1);
            if(!is_string($json)||strlen($json)!==$size||!json_validate($json,128))throw new \DomainException('فایل JSON معتبر نیست.');
            $digest=hash('sha256',$json);unset($json);
            if(!rewind($file))throw new \RuntimeException('Entry rewind failed');
            $raw=new EntryProductSpool(false);
            $listener=new EntryStreamListener($raw);
            try{(new \JsonStreamingParser\Parser($file,$listener))->parse();}
            catch(\JsonStreamingParser\Exception\ParsingException){throw new \DomainException('فایل JSON معتبر نیست.');}
            $root=$listener->document();
            $schema=json_decode((string)file_get_contents(__DIR__.'/entry-envelope.schema.json'),false,128,JSON_THROW_ON_ERROR);
            $validator=new \Opis\JsonSchema\Validator();
            if(!$validator->validate($root,$schema)->isValid())throw new \DomainException('ساختار فایل Entry نسخه 2.0 معتبر نیست.');
            $metadata=json_decode(json_encode($root,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),true,128,JSON_THROW_ON_ERROR);
            $products=(static function()use($raw,$validator,$schema):\Generator{
                foreach($raw as $record){
                    if(!$validator->validate($record,$schema->properties->products->items)->isValid())throw new \DomainException('ساختار محصول Entry معتبر نیست.');
                    yield json_decode(json_encode($record,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),true,128,JSON_THROW_ON_ERROR);
                }
            })();
            if(!rewind($file))throw new \RuntimeException('Entry rewind failed');
            $ctx=hash_init('sha256');$read=hash_update_stream($ctx,$file);
            if($read!==$size||!hash_equals($digest,hash_final($ctx)))throw new \DomainException('فایل در زمان پردازش تغییر کرده است.');
            return self::normalize($metadata,$products,$digest,new EntryProductSpool(true));
        }catch(\JsonException){throw new \DomainException('فایل JSON معتبر نیست.');}
        finally{flock($file,LOCK_UN);fclose($file);}
    }

    /** Reconstitute only server-normalized records after ImportStage verifies the
     * authenticated session manifest and complete stage digest.
     * @param array<string,mixed> $header
     */
    public static function restoreVerifiedStage(array $header,EntryProductSpool $products):self
    {
        if(!is_string($header['source_digest']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$header['source_digest'])||
            !is_int($header['revision']??null)||$header['revision']<0||!is_int($header['config_revision']??null)||$header['config_revision']<0||
            !is_array($header['metadata']??null)||!is_array($header['metadata']['groups']??null)||!is_array($header['metadata']['fields']??null)||!is_array($header['metadata']['lists']??null)||
            !is_int($header['approved']??null)||count($products)!==$header['approved']||!is_int($header['unapproved']??null)||$header['unapproved']<0||
            count($products)+$header['unapproved']>1000)throw new \DomainException('پیش نمایش ذخیره شده معتبر نیست.');
        return new self($header['source_digest'],$header['revision'],$header['config_revision'],$header['metadata'],$products,$header['unapproved']);
    }

    /** @param array<string,mixed> $data @param iterable<mixed> $products */
    private static function normalize(array $data,iterable $products,string $digest,?EntryProductSpool $spool=null):self
    {
        if (!is_array($data)||($data['schema_version']??null)!=='2.0'||!is_int($data['revision']??null)||$data['revision']<0||
            !is_int($data['config_revision']??null)||$data['config_revision']<0||
            !is_array($data['groups']??null)||!is_array($data['fields']??null)||!is_array($data['lists']??null)||
            !is_array($data['products']??null)||!array_is_list($data['products'])) {
            throw new \DomainException('ساختار فایل Entry نسخه 2.0 معتبر نیست.');
        }
        if ($spool===null&&count($data['products'])>1000) throw new \DomainException('تعداد محصولات فایل بیش از حد مجاز است.');
        $fields=[];
        foreach ($data['fields'] as $field) {
            if (!is_array($field)||!is_string($field['key']??null)||!preg_match('/\A[a-z][a-z0-9_]{0,59}\z/',$field['key'])||isset($fields[$field['key']])) {
                throw new \DomainException('تعریف فیلد تکراری یا نامعتبر است.');
            }
            $fields[$field['key']]=true;
        }
        foreach (['name_fa','slug','category','short_description','packaging'] as $required) {
            if (!isset($fields[$required])) throw new \DomainException('فیلدهای اصلی Entry ناقص هستند.');
        }
        $containers=[];
        foreach (($data['lists']['package_containers']??[]) as $container) {
            if (!is_array($container)||!is_string($container['id']??null)||!is_string($container['label']??null)) throw new \DomainException('تعریف ظرف نامعتبر است.');
            $containers[$container['id']]=true;
        }
        $ids=[];$codes=[];$accepted=[];$unapproved=0;
        foreach ($products as $product) {
            if (!is_array($product)||!is_string($product['id']??null)||!self::uuid($product['id'])||
                !is_int($product['version']??null)||$product['version']<1||!is_array($product['values']??null)||
                !in_array($product['status']??null,['draft','submitted','approved','returned'],true)||
                !is_string($product['created_at']??null)||!is_string($product['updated_at']??null)) {
                throw new \DomainException('شناسه یا نسخه محصول نامعتبر است.');
            }
            $id=strtolower($product['id']);
            if (isset($ids[$id])) throw new \DomainException('شناسه محصول تکراری است.');
            $ids[$id]=true;
            if ($product['status']!=='approved') { $unapproved++;continue; }
            $v=$product['values'];
            foreach (['name_fa','slug','category','short_description'] as $field) {
                if (!is_string($v[$field]??null)||trim($v[$field])==='') throw new \DomainException('یک محصول تایید شده دارای فیلد الزامی خالی است.');
            }
            if (mb_strlen($v['name_fa'])>250) throw new \DomainException('نام محصول بیش از حد مجاز است.');
            $code=$v['code']??null;
            if ($code!==null && (!is_string($code)||mb_strlen($code)>120)) throw new \DomainException('کد محصول نامعتبر است.');
            $code=is_string($code)&&trim($code)!==''?trim($code):null;
            if ($code!==null) {
                $normalized=mb_strtolower($code);
                if (isset($codes[$normalized])) throw new \DomainException('کد محصول تکراری است.');
                $codes[$normalized]=true;
            }
            $packaging=$v['packaging']??[];
            if (!is_array($packaging)||!array_is_list($packaging)||count($packaging)>100) throw new \DomainException('ساختار بسته بندی نامعتبر است.');
            $pairs=[];$rowIds=[];
            foreach ($packaging as $row) {
                if (!is_array($row)||!is_string($row['id']??null)||!self::uuid($row['id'])||
                    !is_string($row['container_id']??null)||!isset($containers[$row['container_id']])||
                    !(is_int($row['quantity']??null)||is_float($row['quantity']??null))||
                    $row['quantity']<=0||$row['quantity']>1000000||!in_array($row['unit']??null,['l','ml','kg','g'],true)) {
                    throw new \DomainException('ظرف، مقدار یا واحد یک ردیف بسته بندی نامعتبر است.');
                }
                $rid=strtolower($row['id']);
                $unit=$row['unit'];$base=in_array($unit,['l','ml'],true)?'ml':'g';
                $quantity=$row['quantity']*(in_array($unit,['l','kg'],true)?1000:1);
                $pair=$row['container_id'].'|'.$base.'|'.sprintf('%.12g',$quantity);
                if (isset($pairs[$pair])||isset($rowIds[$rid])) throw new \DomainException('ردیف یا ترکیب ظرف و مقدار تکراری است.');
                $pairs[$pair]=true;$rowIds[$rid]=true;
            }
            // Owner names and review notes are not needed in the website catalog.
            $encoded=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
            $record=['id'=>$id,'version'=>$product['version'],'name_fa'=>$v['name_fa'],'code'=>$code,
                'hash'=>hash('sha256',$encoded),'values'=>$v];
            if($spool!==null)$spool->append($record);else $accepted[]=$record;
        }
        return new self($digest,$data['revision'],$data['config_revision'],
            ['groups'=>$data['groups'],'fields'=>$data['fields'],'lists'=>$data['lists']],$spool??$accepted,$unapproved);
    }

    private static function uuid(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$id)===1;
    }
}
