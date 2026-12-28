<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use Core\Services\Blocks;
$blocks=$entry['payload']['blocks']??[];
$mediaLink=fn($id)=>!empty($preview)?url('admin/media/view',['id'=>$id]):url('media',['id'=>$id,'slug'=>$entry['published_slug']]);
$image=function(array $d)use($mediaLink){if(!empty($d['media']))echo '<img loading="lazy" decoding="async" src="'.e($mediaLink($d['media'])).'" alt="'.e($d['alt']??'').'">';};
$textBlock=function($v){if($v!=='')echo '<p class="block-copy">'.e($v).'</p>';};
$button=function(array $d){if(($d['button']??'')!==''&&Blocks::safeUrl($d['href']??''))echo '<a class="btn block-cta" href="'.e($d['href']).'">'.e($d['button']).'</a>';};
?>
<?php if($blocks):?><div class="published-blocks"><?php foreach($blocks as $block):$d=$block['data'];$type=$block['type'];?>
<?php if($type==='hero'||$type==='split'):?><section class="public-block block-feature <?=!empty($d['media'])?'has-image':''?>"><div><h2><?=e($d['heading'])?></h2><?php $textBlock($d['text']);$button($d);?></div><?php if(!empty($d['media'])):?><div class="block-image"><?php $image($d);?></div><?php endif;?></section>
<?php elseif($type==='text'):?><section class="public-block"><?php if($d['heading']!==''):?><h2><?=e($d['heading'])?></h2><?php endif;?><?php $textBlock($d['text']);?></section>
<?php elseif($type==='image'):?><figure class="public-block block-figure"><?php $image($d);if($d['caption']!==''):?><figcaption><?=e($d['caption'])?></figcaption><?php endif;?></figure>
<?php elseif($type==='cards'):?><section class="public-block"><h2><?=e($d['heading'])?></h2><div class="block-cards"><?php for($i=1;$i<=3;$i++):?><div class="card" data-size="sm"><div class="card-content"><h3><?=e($d['title'.$i])?></h3><?php $textBlock($d['text'.$i]);?></div></div><?php endfor;?></div></section>
<?php elseif($type==='faq'):?><section class="public-block"><h2><?=e($d['heading'])?></h2><div class="block-faq"><?php for($i=1;$i<=3;$i++):if($d['question'.$i]==='')continue;?><details class="collapsible"><summary><?=e($d['question'.$i])?><?=ui_icon('chevron-down')?></summary><?php $textBlock($d['answer'.$i]);?></details><?php endfor;?></div></section>
<?php elseif($type==='cta'||$type==='document'):?><section class="public-block block-banner"><div><h2><?=e($d['heading'])?></h2><?php $textBlock($d['text']);?></div><?php if($type==='cta'):$button($d);else:?><a class="btn block-cta" href="<?=e($mediaLink($d['media']))?>"><?=ui_icon('download')?><?=e(t('دریافت PDF'))?></a><?php endif;?></section>
<?php endif;endforeach;?></div><?php endif;?>
