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
        if ($key===self::SHARED) return ['brand'=>'','tagline'=>'','phone'=>'','email'=>'','address'=>'','copyright'=>'','logo_id'=>'','header'=>[],'footer'=>[]];
        return ['title'=>'','slug'=>$key,'lead'=>'','body'=>'','seo_title'=>'','seo_description'=>''];
    }
    public static function slug(string $value): bool
    {
        return mb_strlen($value)<=180 && preg_match('/\A[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*\z/u',$value)===1;
    }
    /** @param array<string,mixed> $input @return array<string,mixed> */
    public static function validate(string $key,array $input): array
    {
        if (!self::valid($key)) throw new \DomainException('قالب معتبر نیست.');
        $fields=$key===self::SHARED?['brand'=>120,'tagline'=>160,'phone'=>40,'email'=>254,'address'=>400,'copyright'=>160]:
            ['title'=>250,'slug'=>180,'lead'=>500,'body'=>18000,'seo_title'=>250,'seo_description'=>500];
        $document=[];
        foreach($fields as $field=>$limit) {
            $value=$input[$field]??'';
            if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$limit) throw new \DomainException('مقدار فیلد معتبر نیست.');
            $document[$field]=trim($value);
        }
        if ($key!==self::SHARED) {
            if ($document['title']===''||$document['body']===''||!self::slug($document['slug'])) throw new \DomainException('عنوان، آدرس و متن الزامی هستند.');
            return $document;
        }
        $logo=$input['logo_id']??'';
        if(!is_string($logo)||($logo!==''&&!preg_match('/\A[1-9][0-9]{0,17}\z/',$logo)))throw new \DomainException('شناسه لوگو معتبر نیست.');
        $document['logo_id']=$logo;
        if($document['brand']===''||($document['email']!==''&&!filter_var($document['email'],FILTER_VALIDATE_EMAIL))||
           ($document['phone']!==''&&!preg_match('/\A[+0-9 ()-]{3,40}\z/',$document['phone']))) throw new \DomainException('نام برند یا اطلاعات تماس معتبر نیست.');
        foreach(['header'=>4,'footer'=>8] as $zone=>$limit) {
            $rows=$input[$zone]??[];
            if(!is_array($rows)||count($rows)>$limit) throw new \DomainException('تعداد لینک ها معتبر نیست.');
            $document[$zone]=[];
            foreach($rows as $row) {
                if(!is_array($row))throw new \DomainException('لینک معتبر نیست.');
                $label=$row['label']??'';$target=$row['target']??'';
                if(!is_string($label)||!is_string($target))throw new \DomainException('لینک معتبر نیست.');
                $label=trim($label);$target=trim($target);
                if($label===''&&$target==='')continue;
                if($label===''||mb_strlen($label)>80||!isset(self::PAGES[$target]))throw new \DomainException('عنوان و مقصد صفحه را انتخاب کنید.');
                if(in_array($target,array_column($document[$zone],'target'),true))throw new \DomainException('مقصد تکراری است.');
                $document[$zone][]=['label'=>$label,'target'=>$target];
            }
        }
        return $document;
    }
}
