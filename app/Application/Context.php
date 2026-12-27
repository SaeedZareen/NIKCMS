<?php
declare(strict_types=1);

namespace Core\Application;

use PDO;
use Core\Core\{Auth, Audit, Config, Database, Locale, Settings};
use Core\Http\Request;

if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

/** One composition root. Credentials never become controller/view data. */
final readonly class Context
{
    public function __construct(
        public PDO $db,
        public Settings $settings,
        public Auth $auth,
        public Audit $audit,
        public string $databaseName
    ) {}

    public static function connect(Request $request): self
    {
        $config = Config::load();
        $db = Database::connect($config['db']);
        $settings = new Settings($db);
        Locale::boot($request->route, $settings);
        $audit = new Audit($db);

        return new self($db, $settings, new Auth($db, $audit, $config['secret']), $audit, $config['db']['database']);
    }
}
