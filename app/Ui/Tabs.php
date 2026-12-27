<?php
declare(strict_types=1);
namespace Core\Ui;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }
/** Basecoat's documented tablist, with native hidden panels managed by Basecoat. */
final class Tabs {
    public static function render(array $tabs,string $active,string $classes='editor-tabs',?string $listId=null):string {
        $ids=[];$panes=[];$found=false;
        $output='<nav class="'.e($classes).'" role="tablist" aria-orientation="horizontal" data-variant="line"'.($listId?' id="'.e($listId).'"':'').'>';
        foreach($tabs as $tab){
            foreach(['id','pane','icon'] as $key){if(!preg_match('/^[a-z][a-z0-9-]*$/D',$tab[$key]))throw new \LogicException('Invalid tab component token');}
            if(isset($ids[$tab['id']])||isset($panes[$tab['pane']]))throw new \LogicException('Duplicate tab');
            $ids[$tab['id']]=true;$panes[$tab['pane']]=true;$selected=$active===$tab['id'];$found=$found||$selected;
            $output.='<button type="button" role="tab" id="'.e($tab['id']).'" aria-controls="'.e($tab['pane']).'" aria-selected="'.($selected?'true':'false').'" tabindex="'.($selected?'0':'-1').'">'.ui_icon($tab['icon']).'<span>'.e($tab['label']).'</span></button>';
        }
        if(!$found)throw new \LogicException('Tab set has no active tab');
        return $output.'</nav>';
    }
}
