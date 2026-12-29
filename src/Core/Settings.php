<?php
declare(strict_types=1);
namespace NikCms\Core;

use PDO;

final readonly class Settings
{
    public function __construct(private PDO $db) {}

    public function get(string $key): string
    {
        $stmt = $this->db->prepare('SELECT setting_value FROM nk_settings WHERE setting_key=?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        if (!is_string($value)) throw new \RuntimeException('Setting missing');
        return $value;
    }

    public function theme(string $value, int $actor): void
    {
        if (!Theme::valid($value)) throw new \DomainException('استایل نامعتبر است.');
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("UPDATE nk_settings SET setting_value=? WHERE setting_key='theme'");
            $stmt->execute([$value]);
            Database::audit($this->db, $actor, 'settings.theme.changed', ['theme'=>$value]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
