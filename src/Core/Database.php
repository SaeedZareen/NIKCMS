<?php
declare(strict_types=1);
namespace NikCms\Core;

use PDO;

final class Database
{
    /** @param array{host:string,port:int,name:string,user:string,password:string} $c */
    public static function connect(array $c): PDO
    {
        if (!preg_match('/\A[a-zA-Z0-9._-]{1,253}\z/', $c['host']) ||
            !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $c['name']) ||
            $c['port'] < 1 || $c['port'] > 65535) {
            throw new \InvalidArgumentException('Invalid database configuration');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
        return new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }

    /** @param array<string,mixed> $values */
    public static function audit(PDO $db, int $actor, string $event, array $values = []): void
    {
        $stmt = $db->prepare('INSERT INTO nk_audit (actor_id, event, details) VALUES (?,?,?)');
        $stmt->execute([$actor, $event, json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }
}
