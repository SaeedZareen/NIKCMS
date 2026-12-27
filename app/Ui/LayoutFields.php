<?php
declare(strict_types=1);
namespace Core\Ui;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

/** Single reusable markup contract for bindings and standard Bootstrap inputs. */
final class LayoutFields
{
    private static function id(string $path): string{
        if(!preg_match('/^[a-zA-Z0-9]+(?:\.[a-zA-Z0-9]+)*$/D',$path))throw new \LogicException('Invalid field binding');
        return e(str_replace('.','-',$path));
    }
    public static function toggle(string $path,string $label): void{
        $id=self::id($path);
        echo '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="'.$id.'" data-bind="'.e($path).'"><label class="form-check-label" for="'.$id.'">'.e($label).'</label></div>';
    }
    public static function field(string $path,string $label,string $type='text',string $help=''):void{
        if(!in_array($type,['text','textarea','tel','email'],true))throw new \LogicException('Invalid field type');
        $id=self::id($path);
        echo '<div><label class="form-label" for="'.$id.'">'.e($label).'</label>';
        if($type==='textarea')echo '<textarea class="form-control" rows="3" id="'.$id.'" data-bind="'.e($path).'"></textarea>';
        else echo '<input type="'.e($type).'" class="form-control" id="'.$id.'" data-bind="'.e($path).'">';
        if($help!=='')echo '<div class="form-text">'.e($help).'</div>';echo '</div>';
    }
    public static function links(string $path,string $title,int $limit,bool $nested=false):void{
        self::id($path);
        echo '<div class="link-section" data-list="'.e($path).'" data-limit="'.e($limit).'" data-nested="'.($nested?'1':'0').'"><div class="section-head"><h3>'.e($title).'</h3><button type="button" class="btn btn-outline-primary btn-sm add-link"><i aria-hidden="true" class="bi bi-plus-lg"></i> '.e(t('افزودن پیوند')).'</button></div><div class="link-list"></div><p class="form-text mb-0">'.e(t('پیوند بدون مقصد فقط در پیش نمایش نمایش داده می شود.')).'</p></div>';
    }
}
