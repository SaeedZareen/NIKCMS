<?php
declare(strict_types=1);
namespace NikCms\Catalog;

use JsonStreamingParser\Listener\{ListenerInterface,PositionAwareInterface};

/** Builds one validated envelope member or product at a time from SAX events.
 * Native json_validate has already validated the original byte stream.
 */
final class EntryStreamListener implements ListenerInterface, PositionAwareInterface
{
    public const MAX_RECORD_BYTES=4*1024*1024;
    public const MAX_METADATA_BYTES=2*1024*1024;
    private const MAX_EVENTS=30000;
    /** @var list<array{value:array<mixed>|\stdClass,key:?string,products:bool}> */
    private array $stack=[];
    private ?\stdClass $document=null;
    private bool $started=false;
    private bool $ended=false;
    private int $characters=0;
    private int $recordStart=0;
    private int $metadataBytes=0;
    private int $events=0;
    private int $records=0;
    public function __construct(private readonly EntryProductSpool $raw){}

    public function startDocument():void
    {
        if($this->started)$this->invalid();
        $this->started=true;
    }
    public function endDocument():void
    {
        if($this->stack!==[]||$this->document===null)$this->invalid();
        $this->ended=true;
    }
    public function document():\stdClass
    {
        if(!$this->ended||$this->document===null)$this->invalid();
        return $this->document;
    }
    public function setFilePosition(int $lineNumber,int $charNumber):void
    {
        // Parser invokes this before each source byte (line separators are
        // omitted by the library; native syntax validation runs first).
        $this->characters++;
        if($this->inProducts()){
            if($this->characters-$this->recordStart>self::MAX_RECORD_BYTES)$this->limit();
        } elseif($this->metadataBytes+$this->characters-$this->recordStart>self::MAX_METADATA_BYTES)$this->limit();
    }
    public function startObject():void{$this->open(new \stdClass());}
    public function endObject():void{$this->close();}
    public function startArray():void{$this->open([]);}
    public function endArray():void{$this->close();}
    public function whitespace(string $whitespace):void{}
    public function key(string $key):void
    {
        $this->event();
        $idx=count($this->stack)-1;
        if($idx<0||!$this->stack[$idx]['value'] instanceof \stdClass||property_exists($this->stack[$idx]['value'],$key))$this->invalid();
        $this->stack[$idx]['key']=$key;
    }
    public function value($value):void{$this->event();$this->add($value);}

    private function open(array|\stdClass $value):void
    {
        $this->event();
        $depth=count($this->stack);
        if($depth===0&&!$value instanceof \stdClass)$this->invalid();
        $products=$depth===1&&$this->stack[0]['key']==='products';
        if($products){
            if(!is_array($value))$this->invalid();
            $this->metadataBytes+=$this->characters-$this->recordStart;
            $this->recordStart=$this->characters;
            $this->events=0;
        }
        $this->stack[]=['value'=>$value,'key'=>null,'products'=>$products];
    }
    private function close():void
    {
        $this->event();
        $node=array_pop($this->stack);
        if($node===null)$this->invalid();
        if($this->stack===[]){
            if(!$node['value'] instanceof \stdClass)$this->invalid();
            $this->document=$node['value'];return;
        }
        if($node['products']){
            // Product records were spooled individually, not retained in the root.
            $this->recordStart=$this->characters;
            $this->events=0;
        }
        $this->add($node['value']);
    }
    private function add(mixed $value):void
    {
        $idx=count($this->stack)-1;
        if($idx<0)$this->invalid();
        if($this->stack[$idx]['products']){
            if(!$value instanceof \stdClass||++$this->records>1000)$this->invalid();
            $this->raw->append($value);
            $this->recordStart=$this->characters;
            $this->events=0;
            return;
        }
        if(is_array($this->stack[$idx]['value'])){$this->stack[$idx]['value'][]=$value;return;}
        $key=$this->stack[$idx]['key'];
        if($key===null||property_exists($this->stack[$idx]['value'],$key))$this->invalid();
        $this->stack[$idx]['value']->{$key}=$value;
        $this->stack[$idx]['key']=null;
    }
    private function inProducts():bool{return ($this->stack[1]['products']??false)===true;}
    private function event():void{if(++$this->events>self::MAX_EVENTS)$this->limit();}
    private function invalid():never{throw new \DomainException('ساختار فایل Entry یا کلید تکراری نامعتبر است.');}
    private function limit():never{throw new \DomainException('اندازه یا پیچیدگی یک رکورد یا اطلاعات پایه از سقف پردازش بیشتر است.');}
}
