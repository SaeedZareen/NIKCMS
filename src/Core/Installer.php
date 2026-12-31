<?php
declare(strict_types=1);
namespace NikCms\Core;

use PDO;

final readonly class Installer
{
    public function __construct(private Config $config) {}

    /** @param array{host:string,port:int,name:string,user:string,password:string} $connection */
    public function install(array $connection, string $token, string $username, string $password, string $site): void
    {
        $lock = fopen($this->config->storage . '/install.lock', 'c');
        if ($lock === false) throw new \RuntimeException('Storage is not writable');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Lock unavailable');
            if ($this->config->exists() || !$this->config->tokenMatches($token)) {
                throw new \DomainException('نصب مجاز نیست یا قبلا انجام شده است.');
            }
            $db = Database::connect($connection);
            // GET_LOCK serializes installation against the same DB from different document roots.
            $lockName = 'nk-setup-' . substr(hash('sha256', $connection['name']), 0, 40);
            $stmt = $db->prepare('SELECT GET_LOCK(?,5)');
            $stmt->execute([$lockName]);
            if ((int) $stmt->fetchColumn() !== 1) throw new \DomainException('نصب دیگری در حال اجرا است.');
            try {
                if ($db->query('SHOW FULL TABLES')->fetch() !== false) {
                    throw new \DomainException('دیتابیس باید کاملا خالی و مخصوص این نصب باشد.');
                }
                $this->schema($db);
                \NikCms\Catalog\CatalogSchema::apply($db);
                \NikCms\Site\SiteSchema::apply($db);
                \NikCms\Catalog\CatalogHistorySchema::apply($db);
                \NikCms\Site\MediaMetadataSchema::apply($db);
                $db->beginTransaction();
                $owner = $db->prepare('INSERT INTO nk_users(username,password_hash,role) VALUES(?,?,?)');
                $owner->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'owner']);
                $settings = $db->prepare('INSERT INTO nk_settings(setting_key,setting_value) VALUES(?,?)');
                $settings->execute(['theme', Theme::DEFAULT]);
                $settings->execute(['site_name', $site]);
                $db->exec("INSERT INTO nk_schema(version) VALUES(1),(2),(3),(4),(5)");
                $db->commit();
                $this->config->write($connection);
                // Config existence also permanently blocks setup if removal fails.
                @unlink($this->config->storage . '/setup-token.txt');
            } finally {
                if ($db->inTransaction()) $db->rollBack();
                $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
                $stmt->execute([$lockName]);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function schema(PDO $db): void
    {
        $db->exec('CREATE TABLE nk_schema(version INT UNSIGNED PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $db->exec("CREATE TABLE nk_users(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80) NOT NULL UNIQUE,
          password_hash VARCHAR(255) NOT NULL, role ENUM('owner','editor') NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec('CREATE TABLE nk_settings(setting_key VARCHAR(64) PRIMARY KEY,setting_value TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->exec('CREATE TABLE nk_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id BIGINT UNSIGNED NOT NULL,
            event VARCHAR(64) NOT NULL, details JSON NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (actor_id) REFERENCES nk_users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
}
