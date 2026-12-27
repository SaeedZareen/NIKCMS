<?php
declare(strict_types=1);

namespace Core\Ui;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

/** Bootstrap's own tab plugin remains the behavioral implementation. */
final class Tabs
{
    /** @param list<array{id:string,pane:string,icon:string,label:string}> $tabs */
    public static function render(array $tabs,string $active,string $classes='editor-tabs',?string $listId=null): string
    {
        $ids=[];$panes=[];$found=false;
        $output='<ul class="nav nav-tabs '.e($classes).'" role="tablist"'.($listId?' id="'.e($listId).'"':'').'>';
        foreach($tabs as $tab) {
            foreach(['id','pane','icon'] as $key){
                if(!preg_match('/^[a-z][a-z0-9-]*$/D',$tab[$key]))throw new \LogicException('Invalid tab component token');
            }
            if(isset($ids[$tab['id']])||isset($panes[$tab['pane']]))throw new \LogicException('Duplicate tab component');
            $ids[$tab['id']]=true;$panes[$tab['pane']]=true;
            $selected=$active===$tab['id'];$found=$found||$selected;
            $output.='<li class="nav-item" role="presentation"><button type="button" class="nav-link'.($selected?' active':'').'" id="'.e($tab['id']).'" role="tab" data-bs-toggle="tab" data-bs-target="#'.e($tab['pane']).'" aria-controls="'.e($tab['pane']).'" aria-selected="'.($selected?'true':'false').'"><i class="ti ti-'.e($tab['icon']).'" aria-hidden="true"></i><span>'.e($tab['label']).'</span></button></li>';
        }
        if(!$found)throw new \LogicException('Tab set has no active tab');
        return $output.'</ul>';
    }
}
