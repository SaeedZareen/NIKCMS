<?php
declare(strict_types=1);
namespace Core\Services;
use Core\Core\HttpError;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}

/** Versioned, ordered typed content. Never accepts HTML, styles, or executable code. */
final class Blocks {
    public const MAX=24;
    private const DEFINITIONS=[
        'hero'=>['label'=>'بخش شاخص','icon'=>'panel-top','fields'=>[
            'heading'=>['عنوان','text',160,true],'text'=>['متن','textarea',1200,false],
            'media'=>['تصویر','image',36,false],'alt'=>['متن جایگزین تصویر','text',240,false],
            'button'=>['عنوان دکمه','text',80,false],'href'=>['مقصد پیوند','url',500,false]]],
        'text'=>['label'=>'متن و عنوان','icon'=>'file-text','fields'=>[
            'heading'=>['عنوان','text',160,false],'text'=>['متن','textarea',12000,true]]],
        'image'=>['label'=>'تصویر و توضیح','icon'=>'image','fields'=>[
            'media'=>['تصویر','image',36,true],'alt'=>['متن جایگزین تصویر','text',240,true],
            'caption'=>['زیرنویس تصویر','text',320,false]]],
        'split'=>['label'=>'تصویر در کنار متن','icon'=>'panels-top-left','fields'=>[
            'heading'=>['عنوان','text',160,true],'text'=>['متن','textarea',4000,true],
            'media'=>['تصویر','image',36,true],'alt'=>['متن جایگزین تصویر','text',240,true]]],
        'cards'=>['label'=>'سه کارت معرفی','icon'=>'grid-3x3','fields'=>[
            'heading'=>['عنوان بخش','text',160,true],
            'title1'=>['عنوان کارت 1','text',100,true],'text1'=>['متن کارت 1','textarea',550,true],
            'title2'=>['عنوان کارت 2','text',100,true],'text2'=>['متن کارت 2','textarea',550,true],
            'title3'=>['عنوان کارت 3','text',100,true],'text3'=>['متن کارت 3','textarea',550,true]]],
        'faq'=>['label'=>'پرسش های متداول','icon'=>'circle-help','fields'=>[
            'heading'=>['عنوان بخش','text',160,true],
            'question1'=>['پرسش 1','text',200,true],'answer1'=>['پاسخ 1','textarea',1500,true],
            'question2'=>['پرسش 2','text',200,false],'answer2'=>['پاسخ 2','textarea',1500,false],
            'question3'=>['پرسش 3','text',200,false],'answer3'=>['پاسخ 3','textarea',1500,false]]],
        'cta'=>['label'=>'دعوت به اقدام','icon'=>'external-link','fields'=>[
            'heading'=>['عنوان','text',160,true],'text'=>['متن','textarea',1200,false],
            'button'=>['عنوان دکمه','text',80,true],'href'=>['مقصد پیوند','url',500,true]]],
        'document'=>['label'=>'سند قابل دریافت','icon'=>'download','fields'=>[
            'heading'=>['عنوان','text',160,true],'text'=>['متن','textarea',1200,false],
            'media'=>['فایل PDF','pdf',36,true]]]
    ];
    public static function schema():array{return self::DEFINITIONS;}
    public static function editorSchema():array{
        $defs=self::DEFINITIONS;
        foreach($defs as &$def){$def['label']=t($def['label']);foreach($def['fields'] as &$field)$field[0]=t($field[0]);unset($field);}
        return $defs;
    }
    public static function validate(string $json, callable $mediaKind):array{
        if(strlen($json)>400000)throw new HttpError(422,'محتوای بلوک ها بیش از حد مجاز است.');
        try{$rows=json_decode($json,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new HttpError(422,'ساختار بلوک ها معتبر نیست.');}
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>self::MAX)throw new HttpError(422,'ساختار بلوک ها معتبر نیست.');
        $out=[];$ids=[];
        foreach($rows as $b){
            if(!is_array($b)||array_diff(array_keys($b),['id','type','data'])||!is_string($b['id']??null)||!valid_uuid($b['id'])||isset($ids[$b['id']])||!is_string($b['type']??null)||!isset(self::DEFINITIONS[$b['type']])||!is_array($b['data']??null))throw new HttpError(422,'ساختار بلوک ها معتبر نیست.');
            $ids[$b['id']]=true;$fields=self::DEFINITIONS[$b['type']]['fields'];$data=[];
            if(array_diff(array_keys($b['data']),array_keys($fields)))throw new HttpError(422,'ساختار بلوک ها معتبر نیست.');
            foreach($fields as $key=>[$label,$kind,$max,$required]){
                $v=$b['data'][$key]??'';
                if(!is_string($v))throw new HttpError(422,'ساختار بلوک ها معتبر نیست.');
                $v=validate_text($v,$required?1:0,$max,$label);
                if($v!==''&&in_array($kind,['image','pdf'],true)&&(!valid_uuid($v)||$mediaKind($v)!==$kind))throw new HttpError(422,'رسانه انتخاب شده معتبر نیست.');
                if($v!==''&&$kind==='url'&&!self::safeUrl($v))throw new HttpError(422,'مقصد پیوند معتبر نیست.');
                $data[$key]=$v;
            }
            if($b['type']==='hero'&&(($data['media']!=='')!==($data['alt']!=='')))throw new HttpError(422,'برای تصویر متن جایگزین تعیین کنید.');
            if(in_array($b['type'],['hero','cta'],true)&&(($data['button']!=='')!==($data['href']!=='')))throw new HttpError(422,'عنوان و مقصد دکمه باید با هم مشخص شوند.');
            if($b['type']==='faq')for($i=2;$i<=3;$i++)if(($data['question'.$i]!=='')!==($data['answer'.$i]!==''))throw new HttpError(422,'پرسش و پاسخ باید با هم مشخص شوند.');
            $out[]=['id'=>$b['id'],'type'=>$b['type'],'data'=>$data];
        }
        return $out;
    }
    public static function safeUrl(string $v):bool{
        if(preg_match('/[\x00-\x20\x7f\\\\]/',$v))return false;
        if(str_starts_with($v,'/')&&!str_starts_with($v,'//'))return true;
        $parts=parse_url($v);
        return is_array($parts)&&strtolower($parts['scheme']??'')==='https'&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&filter_var($v,FILTER_VALIDATE_URL)!==false;
    }
    public static function references(array $payload,string $id):bool{
        foreach($payload['blocks']??[] as $block)if(($block['data']['media']??null)===$id)return true;
        return false;
    }
}
