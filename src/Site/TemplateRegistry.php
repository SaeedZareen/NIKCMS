<?php
declare(strict_types=1);
namespace NikCms\Site;

/** Code-owned document types; no executable user content. */
final class TemplateRegistry
{
    public const PAGES=['home'=>'خانه','about'=>'درباره ما','contact'=>'تماس با ما','privacy'=>'حریم خصوصی','terms'=>'شرایط استفاده'];
    public const SHARED='layout';
    public static function valid(string $key): bool {return $key===self::SHARED||isset(self::PAGES[$key]);}
    /** @return array<string,mixed> */
    public static function empty(string $key): array
    {
        if ($key===self::SHARED) return ['brand'=>'','tagline'=>'','phone'=>'','email'=>'','address'=>'','copyright'=>'','logo_id'=>'','header'=>[],'footer'=>[],'external'=>[],'social_instagram'=>'','social_linkedin'=>'','social_aparat'=>'','social_whatsapp'=>'','collections'=>[]];
        $page=['title'=>'','slug'=>$key,'lead'=>'','body'=>'','seo_title'=>'','seo_description'=>''];
        return $key==='home'?$page+['hero_id'=>'','hero_alt'=>'','why_title'=>'','why_1_title'=>'','why_1_body'=>'','why_2_title'=>'','why_2_body'=>'','why_3_title'=>'','why_3_body'=>'']:$page;
    }
    public static function slug(string $value): bool
    {
        return mb_strlen($value)<=180 && preg_match('/\A[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*\z/u',$value)===1;
    }
    /** @param array<string,mixed> $input @return array<string,mixed> */
    public static function validate(string $key,array $input): array
    {
        if (!self::valid($key)) throw new \DomainException('قالب معتبر نیست.');
        $fields=$key===self::SHARED?['brand'=>120,'tagline'=>160,'phone'=>40,'email'=>254,'address'=>400,'copyright'=>160,'social_instagram'=>512,'social_linkedin'=>512,'social_aparat'=>512,'social_whatsapp'=>512]:
            ['title'=>250,'slug'=>180,'lead'=>500,'body'=>18000,'seo_title'=>250,'seo_description'=>500];
        if($key==='home')$fields+=['hero_id'=>18,'hero_alt'=>250,'why_title'=>160,'why_1_title'=>120,'why_1_body'=>500,'why_2_title'=>120,'why_2_body'=>500,'why_3_title'=>120,'why_3_body'=>500];
        $document=[];
        foreach($fields as $field=>$limit) {
            $value=$input[$field]??'';
            if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$limit) throw new \DomainException('مقدار فیلد معتبر نیست.');
            $document[$field]=trim($value);
        }
        if ($key!==self::SHARED) {
            if ($document['title']===''||$document['body']===''||!self::slug($document['slug'])) throw new \DomainException('عنوان، آدرس و متن الزامی هستند.');
            if($key==='home'){
                if(($document['hero_id']!==''&&!preg_match('/\A[1-9][0-9]{0,17}\z/',$document['hero_id']))||
                    ($document['hero_id']===''&&$document['hero_alt']!==''))throw new \DomainException('تصویر یا متن جایگزین خانه معتبر نیست.');
                for($i=1;$i<=3;$i++)if(($document['why_'.$i.'_title']==='')!==($document['why_'.$i.'_body']===''))
                    throw new \DomainException('عنوان و توضیح هر ویژگی را کامل کنید.');
            }
            return $document;
        }
        $logo=$input['logo_id']??'';
        if(!is_string($logo)||($logo!==''&&!preg_match('/\A[1-9][0-9]{0,17}\z/',$logo)))throw new \DomainException('شناسه لوگو معتبر نیست.');
        $document['logo_id']=$logo;
        if($document['brand']===''||($document['email']!==''&&!filter_var($document['email'],FILTER_VALIDATE_EMAIL))||
           ($document['phone']!==''&&!preg_match('/\A[+0-9 ()-]{3,40}\z/',$document['phone']))) throw new \DomainException('نام برند یا اطلاعات تماس معتبر نیست.');
        foreach(['instagram'=>['instagram.com'],'linkedin'=>['linkedin.com'],'aparat'=>['aparat.com'],'whatsapp'=>['whatsapp.com','wa.me']] as $platform=>$domains){
            $url=$document['social_'.$platform];if($url==='')continue;
            $parts=parse_url($url);
            $host=is_array($parts)?strtolower((string)($parts['host']??'')):'';
            $allowed=false;foreach($domains as $domain)if($host===$domain||str_ends_with($host,'.'.$domain))$allowed=true;
            if(!$allowed||!filter_var($url,FILTER_VALIDATE_URL)||!is_array($parts)||($parts['scheme']??'')!=='https'||isset($parts['user'])||isset($parts['pass']))
                throw new \DomainException('نشانی HTTPS شبکه اجتماعی با دامنه همان شبکه وارد شود.');
        }
        $collections=$input['collections']??[];
        if(!is_array($collections))throw new \DomainException('ساختار دسته ها معتبر نیست.');
        $document['collections']=CatalogCollections::normalize($collections);
        foreach(['header'=>[4,8,5],'footer'=>[8]] as $zone=>$limits){
            $rows=$input[$zone]??[];
            if(!is_array($rows))throw new \DomainException('تعداد لینک ها معتبر نیست.');
            $used=[];$document[$zone]=self::menuRows($rows,$limits,$used);
        }
        foreach(['header','footer'] as $zone)foreach(self::menuTargets($document[$zone]) as $target){
            $collection=CatalogCollections::targetKey($target);
            if($collection!==null&&!isset($document['collections'][$collection]))throw new \DomainException('ابتدا نگاشت دسته مقصد را مشخص کنید.');
        }
        // External brand-group links are explicitly limited to HTTPS.
        $external=$input['external']??[];
        if(!is_array($external)||count($external)>2)throw new \DomainException('تعداد لینک های بیرونی معتبر نیست.');
        $document['external']=[];
        foreach(self::orderedRows($external,2) as $row){
            if(!is_array($row)||!is_string($row['label']??null)||!is_string($row['url']??null))throw new \DomainException('لینک بیرونی معتبر نیست.');
            $label=trim($row['label']);$url=trim($row['url']);
            if($label===''&&$url==='')continue;
            $parts=parse_url($url);
            if($label===''||mb_strlen($label)>80||strlen($url)>512||!filter_var($url,FILTER_VALIDATE_URL)||!is_array($parts)||($parts['scheme']??'')!=='https'||isset($parts['user'])||isset($parts['pass']))throw new \DomainException('فقط آدرس معتبر HTTPS پذیرفته می شود.');
            $document['external'][]=['label'=>$label,'url'=>$url];
        }
        return $document;
    }
    /** Bounded three-level tree, unique stable targets within a zone.
     * @param array<array-key,mixed> $rows @param list<int> $limits @param list<string> $used
     * @return list<array<string,mixed>>
     */
    private static function menuRows(array $rows,array $limits,array &$used):array
    {
        if($limits===[])throw new \DomainException('عمق زیرمنو از سقف مجاز بیشتر است.');
        $limit=array_shift($limits);$result=[];
        foreach(self::orderedRows($rows,$limit) as $row){
            $label=$row['label']??'';$target=$row['target']??'';
            if(!is_string($label)||!is_string($target))throw new \DomainException('لینک معتبر نیست.');
            $label=trim($label);$target=trim($target);
            $items=$row['children']??[];
            if(!is_array($items))throw new \DomainException('زیرمنو معتبر نیست.');
            $children=$items===[]?[]:self::menuRows($items,$limits,$used);
            if($label===''&&$target===''&&$children===[])continue;
            if($label===''||mb_strlen($label)>80)throw new \DomainException('عنوان لینک الزامی است.');
            if($target!==''||$children===[])self::validateLink($label,$target,$used);
            $result[]=['label'=>$label,'target'=>$target,'children'=>$children];
        }
        return $result;
    }

    /** @param list<array<string,mixed>> $nodes @return \Generator<int,string> */
    public static function menuTargets(array $nodes):\Generator
    {
        foreach($nodes as $node){
            if($node['target']!=='')yield $node['target'];
            if(($node['children']??[])!==[])yield from self::menuTargets($node['children']);
        }
    }

    /** Explicit sortable form positions are a permutation of fixed slots.
     * Legacy revision documents have no position field; their stored list order is retained.
     * @param array<array-key,mixed> $rows
     * @return list<array<string,mixed>>
     */
    private static function orderedRows(array $rows,int $limit):array
    {
        if(count($rows)>$limit)throw new \DomainException('تعداد پیوندها معتبر نیست.');
        $positions=[];$ordered=[];$hasPositions=false;$hasLegacy=false;
        foreach($rows as $row){
            if(!is_array($row))throw new \DomainException('پیوند معتبر نیست.');
            if(!array_key_exists('position',$row)){$hasLegacy=true;$ordered[]=$row;continue;}
            $hasPositions=true;$raw=$row['position'];
            if(!(is_int($raw)||(is_string($raw)&&preg_match('/\A[0-9]{1,2}\z/',$raw))))throw new \DomainException('ترتیب پیوندها معتبر نیست.');
            $position=(int)$raw;
            if($position<0||$position>=$limit||isset($positions[$position]))throw new \DomainException('ترتیب پیوندها تکراری یا نامعتبر است.');
            $positions[$position]=$row;
        }
        if($hasPositions&&$hasLegacy)throw new \DomainException('ترتیب پیوندها ناقص است.');
        if(!$hasPositions)return $ordered;
        ksort($positions,SORT_NUMERIC);
        return array_values($positions);
    }

    /** @param list<string> $used */
    private static function validateLink(string $label,string $target,array &$used):void
    {
        if($label===''||mb_strlen($label)>80||($target!=='catalog'&&CatalogCollections::targetKey($target)===null&&!isset(self::PAGES[$target])&&!preg_match('/\Aproduct:[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$target)))throw new \DomainException('عنوان و مقصد معتبر را انتخاب کنید.');
        if(in_array($target,$used,true))throw new \DomainException('مقصد تکراری است.');
        $used[]=$target;
    }
}
