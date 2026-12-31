<?php
declare(strict_types=1);
namespace NikCms\Catalog;

/** Private request-scoped, rewindable disk spool. Never contains published records or session state.
 * @implements \IteratorAggregate<int,mixed>
 */
final class EntryProductSpool implements \IteratorAggregate, \Countable
{
    /** @var resource */
    private $file;
    private int $count=0;
    public function __construct(private readonly bool $associative)
    {
        $file=tmpfile();
        if($file===false)throw new \RuntimeException('Entry spool unavailable');
        $this->file=$file;
    }

    public function append(mixed $record):void
    {
        $line=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION)."\n";
        if(fwrite($this->file,$line)!==strlen($line))throw new \RuntimeException('Entry spool write failed');
        $this->count++;
    }

    public function count():int{return $this->count;}

    public function getIterator():\Generator
    {
        if(!fflush($this->file)||!rewind($this->file))throw new \RuntimeException('Entry spool rewind failed');
        for($i=0;$i<$this->count;$i++){
            $line=fgets($this->file);
            if($line===false)throw new \RuntimeException('Entry spool read failed');
            yield $i=>json_decode($line,$this->associative,128,JSON_THROW_ON_ERROR);
        }
    }

    public function __destruct(){if(is_resource($this->file))fclose($this->file);}
}
