<?php
declare(strict_types=1);
namespace NikCms\Catalog;

/** Code-owned display whitelist of the approved historical Entry snapshot.
 * Technical text is not an automatically translated or inferred claim.
 */
final class ProductPresentation
{
    /** Historical classifications shared by cards and detail. */
    public const BADGE_FIELDS=['category'=>'select','gloss'=>'select','chemistry'=>'select','location'=>'multi','base'=>'select'];
    /** @param array<string,mixed> $record
     * @return array{badges:list<string>,technical:list<array{label:string,value:string}>,application:string,storage:string}
     */
    public static function from(array $record):array
    {
        $values=$record['values']??[];$metadata=$record['metadata']??[];
        $fields=[];
        foreach($metadata['fields']??[] as $definition){
            if(is_array($definition)&&is_string($definition['key']??null))$fields[$definition['key']]=$definition;
        }
        $get=static function(string $key,string $type,int $max=4000)use($values,$metadata,$fields):string{
            $definition=$fields[$key]??null;
            if(!is_array($definition)||($definition['active']??null)!==true||($definition['type']??null)!==$type)return '';
            if($type==='text'||$type==='textarea')return self::text($values[$key]??null,$max);
            if(($definition['list']??null)!==$key)return '';
            $list=$metadata['lists'][$key]??null;
            if(!is_array($list))return '';
            $ids=$type==='multi'?($values[$key]??null):[$values[$key]??null];
            if(!is_array($ids)||!array_is_list($ids)||$ids===[]||count($ids)>100)return '';
            $labels=[];
            foreach($ids as $id){
                if(!is_string($id)||$id==='')return '';
                $label='';
                foreach($list as $item){
                    if(!is_array($item)||($item['id']??null)!==$id)continue;
                    $next=self::text($item['label']??null,250);
                    if($next===''||($label!==''&&$label!==$next))return '';
                    $label=$next;
                }
                if($label==='')return '';
                $labels[]=$label;
            }
            return implode('، ',array_unique($labels));
        };
        $badges=[];
        foreach(self::BADGE_FIELDS as $key=>$type){
            $label=$get($key,$type);
            if($label!==''&&!in_array($label,$badges,true))$badges[]=$label;
        }
        $rows=[];
        foreach([
            'resin'=>['نوع رزین','select'],'gloss'=>['براقیت','select'],
            'dry_touch'=>['زمان خشک شدن سطحی','text'],'dry_full'=>['زمان خشک شدن کامل','text'],
            'coverage'=>['پوشش دهی تقریبی','text'],'thinner'=>['رقیق کننده پیشنهادی','select'],
            'surfaces'=>['سطوح مورد استفاده','multi'],'tools'=>['ابزارهای اجرا','multi'],
            'voc'=>['VOC','text'],
        ] as $key=>[$label,$type]){
            $value=$get($key,$type);
            if($value!=='')$rows[]=['label'=>$label,'value'=>$value];
        }
        return ['badges'=>$badges,'technical'=>$rows,'application'=>$get('application','textarea',15000),'storage'=>$get('storage','textarea',15000)];
    }
    private static function text(mixed $value,int $max):string
    {
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$max)return '';
        return trim($value);
    }
}
