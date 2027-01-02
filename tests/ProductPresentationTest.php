<?php
declare(strict_types=1);

use NikCms\Catalog\ProductPresentation;
use PHPUnit\Framework\TestCase;

final class ProductPresentationTest extends TestCase
{
    public function testOnlyTypedHistoricalFieldsAndExactListLabels():void
    {
        $record=[
            'values'=>['category'=>'a','resin'=>'r','surfaces'=>['s','missing'],'dry_touch'=>'Synthetic <script>','voc'=>['unexpected'=>'private'],'storage'=>'Store','application'=>'Apply','unrelated'=>'Not public'],
            'metadata'=>['fields'=>[
                ['key'=>'category','active'=>true,'type'=>'select','list'=>'category'],
                ['key'=>'resin','active'=>true,'type'=>'select','list'=>'resin'],
                ['key'=>'surfaces','active'=>true,'type'=>'multi','list'=>'surfaces'],
                ['key'=>'dry_touch','active'=>true,'type'=>'text'],
                ['key'=>'voc','active'=>true,'type'=>'text'],
                ['key'=>'storage','active'=>false,'type'=>'textarea'],
                ['key'=>'application','active'=>true,'type'=>'textarea'],
            ],'lists'=>[
                'category'=>[['id'=>'a','label'=>'Known category']],
                'resin'=>[['id'=>'r','label'=>'One'],['id'=>'r','label'=>'Conflicting']],
                'surfaces'=>[['id'=>'s','label'=>'Known surface']],
            ]],
        ];
        $result=ProductPresentation::from($record);
        self::assertSame(['Known category'],$result['badges']);
        self::assertSame([['label'=>'زمان خشک شدن سطحی','value'=>'Synthetic <script>']],$result['technical']);
        self::assertSame('Apply',$result['application']);
        self::assertSame('',$result['storage']);
        self::assertSame(['badges'=>[],'technical'=>[],'application'=>'','storage'=>''],ProductPresentation::from(['values'=>['application'=>'unknown']]));
    }
}
