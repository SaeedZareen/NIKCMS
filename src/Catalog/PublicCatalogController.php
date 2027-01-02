<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use NikCms\Core\{View,SeoLinks};
use NikCms\Site\{SiteController,CatalogCollections};
use Symfony\Component\HttpFoundation\{Request,Response};

final readonly class PublicCatalogController
{
    public function __construct(private PublicCatalog $catalog,private ProductLocales $locales,private SiteController $site,private View $view){}

    /** @param array<string,mixed> $common */
    public function browse(Request $request,array $common):Response
    {
        $locale=$request->query->getString('locale','fa');
        $language=$this->locales->language($locale);
        if($language===null)return $this->view->render('error.twig',$common+['title'=>'یافت نشد','message'=>'زبان یافت نشد.'],404);
        $collectionKey=$request->query->getString('collection');
        if($collectionKey!==''&&!isset(CatalogCollections::KEYS[$collectionKey]))
            return $this->view->render('error.twig',$common+['title'=>'یافت نشد','message'=>'دسته یافت نشد.'],404);
        $shared=$this->site->publicLayout($locale,null,'/products',[],false,$collectionKey);
        $collection=$collectionKey===''?null:($shared['collections'][$collectionKey]??null);
        if($collectionKey!==''&&$collection===null)return $this->view->render('error.twig',$common+['title'=>'یافت نشد','message'=>'دسته منتشر شده یافت نشد.'],404);
        $query=trim($request->query->getString('q'));
        $sort=$request->query->getString('sort','name');$mode=$request->query->getString('view','grid');
        try{
            if(!in_array($mode,['grid','list'],true))throw new \DomainException('نمایش معتبر نیست.');
            $selected=[];foreach(array_keys(PublicCatalogFacets::FIELDS) as $field){
                $value=$request->query->getString($field);
                if($value!=='')$selected[$field]=$value;
            }
            $data=$this->catalog->browse($locale,$query,$sort,$request->query->getInt('page',1),$selected,$collection['filters']??[]);
        }catch(\DomainException $e){return $this->view->render('error.twig',$common+['title'=>'درخواست نامعتبر','message'=>$e->getMessage()],400);}
        $baseArgs=['locale'=>$locale];if($collectionKey!=='')$baseArgs['collection']=$collectionKey;
        $args=$baseArgs+['q'=>$query,'sort'=>$sort,'view'=>$mode]+$selected;
        $links=[];
        for($i=max(1,$data['page']-2);$i<=min($data['pages'],$data['page']+2);$i++)
            $links[]=['number'=>$i,'url'=>$this->view->url('/products',$args+['page'=>(string)$i])];
        $response=$this->view->render('public-catalog.twig',$common+[
            'language'=>$language,'shared'=>$shared,'listing'=>$data,'collection'=>$collection,'collection_key'=>$collectionKey,'reset_url'=>$this->view->url('/products',$baseArgs),
            'labels'=>self::labels($locale),'selected'=>$selected,'query'=>$query,'sort'=>$sort,'mode'=>$mode,'pages'=>$links,
            'previous'=>$data['page']>1?$this->view->url('/products',$args+['page'=>(string)($data['page']-1)]):null,
            'next'=>$data['page']<$data['pages']?$this->view->url('/products',$args+['page'=>(string)($data['page']+1)]):null,
            'seo'=>SeoLinks::nonIndexable(),
        ]);
        $response->headers->set('X-Robots-Tag','noindex, nofollow');
        return $response;
    }

    /** @return array<string,string> */
    private static function labels(string $locale):array
    {
        $en=['title'=>'Products','search'=>'Product name or code','submit'=>'Apply','reset'=>'Clear filters','sort'=>'Sort','name'=>'Name','recent'=>'Recently revised','view'=>'View','grid'=>'Grid','list'=>'List','total'=>'Products','empty'=>'No published products match.','detail'=>'View product','packaging'=>'Pack sizes','classifications'=>'Published source classifications (Persian)','previous'=>'Previous','next'=>'Next','pages'=>'Pagination','language'=>'en','dir'=>'ltr','category'=>'Product category','chemistry'=>'Coating type','gloss'=>'Gloss','location'=>'Application location','base'=>'Base','all'=>'All','limited'=>'Some options are unavailable until their source labels can be reconciled.'];
        $fa=['title'=>'محصولات','search'=>'نام یا کد محصول','submit'=>'اعمال','reset'=>'پاک کردن فیلترها','sort'=>'مرتب سازی','name'=>'نام محصول','recent'=>'آخرین بازبینی','view'=>'نمایش','grid'=>'شبکه ای','list'=>'لیستی','total'=>'محصول','empty'=>'محصول منتشر شده ای مطابق جستجو یافت نشد.','detail'=>'مشاهده محصول','packaging'=>'بسته بندی','classifications'=>'دسته بندی منبع منتشر شده','previous'=>'قبلی','next'=>'بعدی','pages'=>'صفحه بندی','language'=>'fa','dir'=>'rtl','category'=>'دسته محصول','chemistry'=>'نوع پوشش','gloss'=>'براقیت','location'=>'محل کاربرد','base'=>'پایه','all'=>'همه','limited'=>'برخی گزینه ها تا بررسی برچسب های منبع در دسترس نیستند.'];
        return $locale==='fa'?$fa:$en;
    }
}
