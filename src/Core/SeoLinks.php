<?php
declare(strict_types=1);
namespace NikCms\Core;

/** Never derive an indexing origin from a request Host or forwarding header. */
final class SeoLinks
{
    public static function normalizeOrigin(string $raw):string
    {
        $raw=trim($raw);
        if($raw==='')return '';
        if(strlen($raw)>270||!preg_match('~\Ahttps://([a-z0-9-]+(?:\.[a-z0-9-]+)+)(?::443)?/?\z~i',$raw,$match)||
            !filter_var($match[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||filter_var($match[1],FILTER_VALIDATE_IP))throw new \DomainException('فقط مبدا معتبر HTTPS بدون مسیر، کاربر، پارامتر یا IP مجاز است.');
        return 'https://'.strtolower($match[1]);
    }

    /** @param list<array{locale:string,slug:string}> $variants
     * @return array{canonical:?string,alternates:list<array{locale:string,url:string}>,noindex:bool}
     */
    public static function build(View $view,string $origin,string $route,string $current,array $variants):array
    {
        if($origin==='')return self::nonIndexable();
        $origin=self::normalizeOrigin($origin);
        if(!in_array($route,['/page','/product'],true))return self::nonIndexable();
        $canonical=null;$alternates=[];
        foreach($variants as $variant){
            $locale=$variant['locale'];$url=$origin.$view->url($route,['locale'=>$locale,'slug'=>$variant['slug']]);
            if($locale===$current)$canonical=$url;
            $alternates[]=['locale'=>$locale,'url'=>$url];
        }
        if($canonical===null)return self::nonIndexable();
        return ['canonical'=>$canonical,'alternates'=>$alternates,'noindex'=>false];
    }

    /** Clean catalog or collection URL, including its genuine pagination.
     * Different languages can have different membership/counts and page order,
     * so hreflang is limited to equivalent root destinations, not page N.
     * @param list<string> $variants
     * @return array{canonical:?string,alternates:list<array{locale:string,url:string}>,noindex:bool}
     */
    public static function catalog(View $view,string $origin,string $current,string $collection,int $page,array $variants):array
    {
        if($origin===''||$page<1||!in_array($current,$variants,true))return self::nonIndexable();
        $origin=self::normalizeOrigin($origin);
        $args=$collection===''?[]:['collection'=>$collection];
        $canonical=$origin.$view->url('/products',['locale'=>$current]+$args+($page>1?['page'=>(string)$page]:[]));
        $alternates=[];
        if($page===1)foreach($variants as $locale)$alternates[]=['locale'=>$locale,'url'=>$origin.$view->url('/products',['locale'=>$locale]+$args)];
        return ['canonical'=>$canonical,'alternates'=>$alternates,'noindex'=>false];
    }

    /** @return array{canonical:null,alternates:array{},noindex:true} */
    public static function nonIndexable():array{return ['canonical'=>null,'alternates'=>[],'noindex'=>true];}
}
