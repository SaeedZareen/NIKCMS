<?php
declare(strict_types=1);
namespace Core\Modules\Admin;
use Core\Core\{Router, Registry, Migrations};
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class DashboardModule extends Controller {
    public function register(Router $r): void {
        $r->add('GET','admin',$this->dashboard(...),'dashboard.view');
        $r->add('GET','admin/audit',fn()=>$this->view('audit',['rows'=>$this->context->audit->recent()],'رویدادها'),'audit.view');
        $r->add('GET','admin/system',$this->system(...),'system.view');
    }
    private function dashboard(): void {
        $db=$this->context->db;
        $total=(int)$db->query('SELECT COUNT(*) FROM cms_entries')->fetchColumn();
        $published=(int)$db->query('SELECT COUNT(*) FROM cms_entries e WHERE e.published_revision IS NOT NULL OR EXISTS (SELECT 1 FROM cms_page_locales l WHERE l.entry_id=e.id AND l.published_revision IS NOT NULL)')->fetchColumn();
        $users=$this->context->auth->can('users.view')?(int)$db->query('SELECT COUNT(*) FROM cms_users WHERE active=1')->fetchColumn():null;
        $this->view('dashboard',['total'=>$total,'published'=>$published,'usersCount'=>$users,'modules'=>Registry::MODULES],'داشبورد');
    }
    private function system(): void {
        $db=$this->context->db;
        $this->view('system',['dbVersion'=>(string)$db->query('SELECT VERSION()')->fetchColumn(),'migration'=>Migrations::installedVersion($db),'modules'=>Registry::MODULES],'وضعیت سیستم');
    }
}
