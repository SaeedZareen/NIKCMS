<?php
declare(strict_types=1);

use NikCms\Site\MediaThumbnail;
use PHPUnit\Framework\TestCase;

final class MediaThumbnailTest extends TestCase
{
    private string $storage;
    protected function setUp():void
    {
        self::assertTrue(extension_loaded('gd'),'CI must exercise real GD, not the fallback');
        $this->storage=sys_get_temp_dir().'/nikcms-thumb-'.bin2hex(random_bytes(8));mkdir($this->storage,0700);
    }
    protected function tearDown():void
    {
        foreach(glob($this->storage.'/media-thumbs/*')?:[] as $path)unlink($path);
        if(is_dir($this->storage.'/media-thumbs'))rmdir($this->storage.'/media-thumbs');
        rmdir($this->storage);
    }
    private function png(int $w,int $h):string
    {
        $im=imagecreatetruecolor($w,$h);self::assertNotFalse($im);
        imagealphablending($im,false);imagesavealpha($im,true);
        for($y=0;$y<$h;$y++)for($x=0;$x<$w;$x++)imagesetpixel($im,$x,$y,($x<10?0x7f000000:0)|(($x*31+$y*73)&0xffffff));
        ob_start();imagepng($im,null,0);$data=ob_get_clean();self::assertIsString($data);return $data;
    }
    public function testRealThumbCachedAndCorruptionRegenerated():void
    {
        $raw=$this->png(640,480);$digest=hash('sha256',$raw);
        $meta=['mime'=>'image/png','digest'=>$digest,'width'=>640,'height'=>480];
        $store=new MediaThumbnail($this->storage);$result=$store->variant($meta,$raw);
        self::assertTrue($result['derived']);
        self::assertLessThan(strlen($raw),strlen($result['content']));
        self::assertSame(hash('sha256',$result['content']),$result['digest']);
        self::assertNotSame($digest,$result['digest']);
        $info=getimagesizefromstring($result['content']);self::assertSame([320,240],[$info[0],$info[1]]);
        $decoded=imagecreatefromstring($result['content']);self::assertNotFalse($decoded);
        self::assertGreaterThan(100,(imagecolorat($decoded,0,0)>>24)&0x7f);
        $path=$this->storage.'/media-thumbs/'.$digest.'-320-v1.thumb';
        self::assertSame(0600,fileperms($path)&0777);
        self::assertSame($result,$store->variant($meta,$raw));
        file_put_contents($path,'damaged');
        self::assertSame($result,$store->variant($meta,$raw));
        self::assertSame($digest,hash('sha256',$raw));
    }
    public function testSmallImageAndPixelSafetyFallback():void
    {
        $raw=$this->png(20,10);$digest=hash('sha256',$raw);
        $store=new MediaThumbnail($this->storage);
        $result=$store->variant(['mime'=>'image/png','digest'=>$digest,'width'=>20,'height'=>10],$raw);
        self::assertFalse($result['derived']);self::assertSame($raw,$result['content']);
        $result=$store->variant(['mime'=>'image/png','digest'=>$digest,'width'=>5000,'height'=>2000],$raw);
        self::assertFalse($result['derived']);self::assertSame($raw,$result['content']);
        self::assertDirectoryDoesNotExist($this->storage.'/media-thumbs');
    }
    public function testRealJpegAndWebpWhenCiProvidesCodecs():void
    {
        self::assertTrue(function_exists('imagewebp'));
        self::assertTrue(function_exists('exif_read_data'));
        $im=imagecreatetruecolor(640,480);self::assertNotFalse($im);
        mt_srand(497);
        for($y=0;$y<480;$y++)for($x=0;$x<640;$x++)imagesetpixel($im,$x,$y,mt_rand(0,0xffffff));
        foreach(['image/jpeg','image/webp'] as $mime){
            ob_start();
            if($mime==='image/jpeg')imagejpeg($im,null,96);else imagewebp($im,null,100);
            $raw=ob_get_clean();self::assertIsString($raw);
            $result=(new MediaThumbnail($this->storage))->variant(['mime'=>$mime,'digest'=>hash('sha256',$raw),'width'=>640,'height'=>480],$raw);
            self::assertTrue($result['derived'],$mime);
            self::assertSame($mime,$result['mime']);
            $info=getimagesizefromstring($result['content']);
            self::assertSame([320,240],[$info[0],$info[1]]);
            self::assertLessThan(strlen($raw),strlen($result['content']));
        }
    }
}
