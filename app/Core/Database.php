<?php
namespace Core\Core;
if(!defined('CORE_BOOT')){http_response_code(404);exit;}
use PDO;
final class Database {
    public static function connect(array $c):PDO{
        $host=$c['host']??'localhost';$port=$c['port']??3306;$db=$c['database']??'';
        if(!is_string($host)||!preg_match('/^[A-Za-z0-9.-]{1,253}$/D',$host)||!is_int($port)||$port<1||$port>65535||!is_string($db)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$db))throw new HttpError(422,'مشخصات اتصال دیتابیس نامعتبر است.');
        try{$pdo=new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",(string)($c['username']??''),(string)($c['password']??''),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);
            $pdo->exec("SET time_zone='+00:00'");
            return $pdo;
        }catch(\PDOException $x){throw new HttpError(503,'اتصال به دیتابیس برقرار نشد. اطلاعات و سطح دسترسی کاربر دیتابیس را بررسی کنید.');}
    }
    public static function query(PDO $pdo,string $sql,array $args=[]):\PDOStatement{$s=$pdo->prepare($sql);$s->execute($args);return $s;}
    public static function tx(PDO $pdo,callable $work):mixed{
        $pdo->beginTransaction();try{$r=$work();$pdo->commit();return $r;}catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
