<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class View {
    public static function show(string $template,array $data=[],string $title='',?Settings $settings=null,?Auth $auth=null,bool $admin=false,bool $noindex=true):void{
        $file=CORE_ROOT.'/app/Views/'.$template.'.php';
        if(!preg_match('/^[a-z0-9_-]+$/D',$template)||!is_file($file))throw new \RuntimeException('Missing view');
        $site=$settings?->get('site_name','Core CMS')??'Core CMS';$panel=$settings?->get('panel_name','مدیریت سایت')??'مدیریت سایت';
        $design=Theme::settings($settings);
        if(in_array($template,['public-home','public-page','layout-preview'],true))Locale::useContent();else Locale::useUi();
        $publicView=in_array($template,['public-home','public-page','layout-preview'],true);
        if($publicView&&!empty($data['siteLayout']['header']['label'])){$site=$data['siteLayout']['header']['label'];if($template==='public-home')$title=$site;}
        if(!$publicView||$template==='layout-preview')$title=t($title);
        $primary=$design['primary_color'];$accent=$design['accent_color'];$brandFg=$design['primary_fg'];$brandInk=$design['link_color'];$accentFg=$design['accent_fg'];
        $renderFont=$publicView?$design['public_font']:$design['admin_font'];
        $direction=Locale::direction();$language=Locale::active();
        $user=$auth?->user();$flash=pull_flash();$route=Router::requested();
        extract($data,EXTR_SKIP);
        ob_start();require $file;$body=ob_get_clean();
        if($noindex)header('X-Robots-Tag: noindex, nofollow');
        require CORE_ROOT.'/app/Views/layout.php';
    }
}
