<?php
declare(strict_types=1);

// This utility is excluded from the release ZIP. It may only touch the
// isolated CI browser database. Never provision or modify a real account.
if (PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||
    !in_array(getenv('BROWSER'),['chromium','firefox','webkit'],true)) {
    throw new RuntimeException('CI role fixture only');
}
require dirname(__DIR__).'/vendor/autoload.php';

use NikCms\Core\{Config,Database};

$config=(new Config(dirname(__DIR__).'/storage'))->db();
if($config['host']!=='127.0.0.1'||$config['port']!==3306||$config['name']!=='nikcms_test'||$config['user']!=='nikcms_test'||
    $config['password']!=='ci-fixture-only-password')throw new RuntimeException('Wrong test database');
$db=Database::connect($config);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='nikcms_test')throw new RuntimeException('Wrong test database');
$name='qa-role-only-fixture';
switch($argv[1]??''){
    case 'provision':
        $q=$db->prepare('INSERT INTO nk_users(username,password_hash,role,active) VALUES(?,?,?,1)');
        $q->execute([$name,password_hash('Synthetic-role-only-2026!',PASSWORD_DEFAULT),'owner']);
        break;
    case 'demote':
        $q=$db->prepare("UPDATE nk_users SET role='editor' WHERE username=? AND role='owner' AND active=1");
        $q->execute([$name]);
        if($q->rowCount()!==1)throw new RuntimeException('Fixture role transition failed');
        break;
    case 'disable':
    case 'enable':
        $enabled=$argv[1]==='enable'?1:0;
        $q=$db->prepare("UPDATE nk_users SET active=? WHERE username=? AND role='editor' AND active<>?");
        $q->execute([$enabled,$name,$enabled]);
        if($q->rowCount()!==1)throw new RuntimeException('Fixture activity transition failed');
        break;
    case 'snapshot':
        // Hash only synthetic test rows; output no content or credentials.
        $snapshot=[];
        foreach(['nk_schema','nk_settings','nk_languages','nk_catalog_imports','nk_products','nk_product_sources',
            'nk_product_revisions','nk_product_locales','nk_product_routes','nk_product_aliases','nk_product_revision_media',
            'nk_site_media','nk_site_revisions','nk_site_documents','nk_site_routes','nk_audit'] as $table){
            $rows=[];
            foreach($db->query('SELECT * FROM '.$table)->fetchAll() as $row)$rows[]=json_encode($row,JSON_THROW_ON_ERROR);
            sort($rows,SORT_STRING);
            $snapshot[$table]=['count'=>count($rows),'digest'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
        }
        echo json_encode($snapshot,JSON_THROW_ON_ERROR);
        break;
    default:throw new RuntimeException('Unknown CI fixture operation');
}
