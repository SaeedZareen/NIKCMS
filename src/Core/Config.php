<?php
declare(strict_types=1);
namespace NikCms\Core;

final readonly class Config
{
    public function __construct(public string $storage) {}

    public function exists(): bool { return is_file($this->storage . '/config.json'); }

    /** @return array{host:string,port:int,name:string,user:string,password:string} */
    public function db(): array
    {
        $raw = file_get_contents($this->storage . '/config.json');
        if ($raw === false) throw new \RuntimeException('Config unavailable');
        $c = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($c) || !is_string($c['host'] ?? null) || !is_int($c['port'] ?? null) ||
            !is_string($c['name'] ?? null) || !is_string($c['user'] ?? null) || !is_string($c['password'] ?? null)) {
            throw new \RuntimeException('Invalid configuration');
        }
        return $c;
    }

    public function tokenMatches(string $token): bool
    {
        $path = $this->storage.'/setup-token.txt';
        if (!is_file($path)) return false;
        $expected = trim((string) file_get_contents($path));
        return strlen($expected) >= 32 && hash_equals($expected, $token);
    }

    /** @param array{host:string,port:int,name:string,user:string,password:string} $database */
    public function write(array $database): void
    {
        $tmp = tempnam($this->storage, '.config-');
        if ($tmp === false) throw new \RuntimeException('Config storage not writable');
        try {
            chmod($tmp, 0600);
            if (file_put_contents($tmp, json_encode($database, JSON_THROW_ON_ERROR)) === false ||
                !rename($tmp, $this->storage.'/config.json')) throw new \RuntimeException('Config write failed');
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
    }
}
