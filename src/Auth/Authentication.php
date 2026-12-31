<?php
declare(strict_types=1);
namespace NikCms\Auth;

use PDO;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

final readonly class Authentication
{
    public function __construct(private PDO $db, private string $storage) {}

    /** @return array{id:int,username:string,role:string}|null */
    public function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id) || (int)($_SESSION['last_activity'] ?? 0) < time() - 1800) {
            unset($_SESSION['user_id'], $_SESSION['last_activity']);
            return null;
        }
        $q = $this->db->prepare('SELECT id,username,role FROM nk_users WHERE id=? AND active=1');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!is_array($row)) {
            // A disabled/deleted account must not regain its old session
            // merely because it is later enabled again.
            unset($_SESSION['user_id'], $_SESSION['last_activity']);
            return null;
        }
        $_SESSION['last_activity'] = time();
        return ['id'=>(int)$row['id'],'username'=>(string)$row['username'],'role'=>(string)$row['role']];
    }

    public function login(string $username, string $password, string $ip): bool
    {
        foreach (['cache','locks'] as $directory) {
            $path=$this->storage.'/'.$directory;
            if (!is_dir($path) && !@mkdir($path,0700,true) && !is_dir($path)) throw new \RuntimeException('Runtime directory unavailable');
        }
        $cache = new FilesystemAdapter('nikcms_login', 900, $this->storage.'/cache');
        $locks = new LockFactory(new FlockStore($this->storage.'/locks'));
        $factory = new RateLimiterFactory(['id'=>'login', 'policy'=>'fixed_window', 'limit'=>8, 'interval'=>'15 minutes'], new CacheStorage($cache), $locks);
        $limiter = $factory->create(hash('sha256', $ip));
        if (!$limiter->consume()->isAccepted()) return false;
        $stmt = $this->db->prepare('SELECT id,password_hash FROM nk_users WHERE username=? AND active=1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        // Keep unknown-user verification comparable to a real bcrypt verification.
        $hash = is_array($row) ? (string)$row['password_hash'] : '$2y$12$4r0eTGqvXMsywaRzTGLsGOGqpPtUSxX6C2WmSvYsKTQeO9yAqpq7u';
        if (!password_verify($password, $hash) || !is_array($row)) return false;
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $stmt = $this->db->prepare('UPDATE nk_users SET password_hash=? WHERE id=?');
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        session_regenerate_id(true);
        $_SESSION = ['user_id'=>(int)$row['id'], 'last_activity'=>time()];
        return true;
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
