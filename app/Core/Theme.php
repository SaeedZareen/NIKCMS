<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
final class Theme{
    public const FONTS=['auto'=>'Auto (Vazirmatn / Noto Sans)','vazirmatn'=>'Vazirmatn','noto'=>'Noto Sans / Noto Sans Arabic','system'=>'System'];
    public const COLORS=['primary_color'=>'#003087','accent_color'=>'#C9A227','surface_color'=>'#FFFFFF','background_color'=>'#F8FAFC','text_color'=>'#0F172A','muted_color'=>'#475569','border_color'=>'#E2E8F0','footer_color'=>'#FFFFFF'];
    public static function luminance(string $c):float{
        $v=array_map(fn($i)=>hexdec(substr($c,$i,2))/255,[1,3,5]);$v=array_map(fn($x)=>$x<=0.04045?$x/12.92:pow(($x+0.055)/1.055,2.4),$v);return .2126*$v[0]+.7152*$v[1]+.0722*$v[2];
    }
    public static function ratio(string $a,string $b):float{$l=self::luminance($a);$r=self::luminance($b);return (max($l,$r)+.05)/(min($l,$r)+.05);}
    public static function fg(string $bg):string{return self::ratio('#FFFFFF',$bg)>=4.5?'#FFFFFF':'#000000';}
    public static function settings(?Settings $s):array{
        $out=[];foreach(self::COLORS as $k=>$d){$v=$s?->get($k,$d)??$d;$out[$k]=is_string($v)&&preg_match('/^#[a-fA-F0-9]{6}$/D',$v)?strtoupper($v):$d;}
        // Preserve old brand choices but repair unreadable public text if legacy values are bad.
        foreach(['text_color','muted_color'] as $key){if(self::ratio($out[$key],$out['surface_color'])<4.5||self::ratio($out[$key],$out['background_color'])<4.5)$out[$key]=self::fg($out['surface_color']);}
        $out['primary_fg']=self::fg($out['primary_color']);$out['accent_fg']=self::fg($out['accent_color']);$out['footer_fg']=self::ratio($out['text_color'],$out['footer_color'])>=4.5?$out['text_color']:self::fg($out['footer_color']);
        $out['link_color']=self::ratio($out['primary_color'],$out['surface_color'])>=4.5&&self::ratio($out['primary_color'],$out['background_color'])>=4.5?$out['primary_color']:$out['text_color'];
        foreach(['public_font','admin_font'] as $key){$f=$s?->get($key,'auto')??'auto';$out[$key]=isset(self::FONTS[$f])?$f:'auto';}
        $out['type_scale']=in_array($s?->get('type_scale','standard'),['compact','standard','large'],true)?($s?->get('type_scale','standard')??'standard'):'standard';
        return $out;
    }
    public static function fromForm():array{
        $out=[];foreach(self::COLORS as $k=>$d){$v=param($k,$d);if(!preg_match('/^#[a-fA-F0-9]{6}$/D',$v))throw new HttpError(422,'رنگ معتبر نیست.');$out[$k]=strtoupper($v);}
        // Text and secondary text must be readable on both backgrounds.
        foreach(['text_color','muted_color'] as $k)foreach(['surface_color','background_color'] as $bg)if(self::ratio($out[$k],$out[$bg])<4.5)throw new HttpError(422,'ترکیب رنگ متن و پس زمینه کنتراست کافی ندارد.');
        foreach(['public_font','admin_font'] as $k){$v=param($k,'auto');if(!isset(self::FONTS[$v]))throw new HttpError(422,'فونت معتبر نیست.');$out[$k]=$v;}
        $scale=param('type_scale','standard');if(!in_array($scale,['compact','standard','large'],true))throw new HttpError(422,'مقیاس تایپوگرافی معتبر نیست.');$out['type_scale']=$scale;
        return $out;
    }
}
