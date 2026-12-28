<?php
declare(strict_types=1);
namespace Core\Modules\Admin;
use Core\Application\Context;
use Core\Core\{HttpError, Registry, Router};
use Core\Services\Accounts;
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class AccountsModule extends Controller {
    private readonly Accounts $accounts;
    public function __construct(Context $context){parent::__construct($context);$this->accounts=new Accounts($context->db,$context->audit);}
    public function register(Router $r): void {
        $r->add('GET','admin/users',fn()=>$this->view('users',['rows'=>$this->accounts->list(),'roles'=>Registry::ROLES],'کاربران و نقش ها'),'users.view');
        $r->add('POST','admin/users/create',$this->create(...),'users.manage');
        $r->add('POST','admin/users/update',$this->update(...),'users.manage');
    }
    private function create(): void {
        try { $this->accounts->create($_POST,$this->actor());flash('حساب کاربر ایجاد شد.'); }
        catch(HttpError $e){flash($e->getMessage(),'danger');}
        catch(\PDOException $e){if($e->getCode()==='23000')flash('نام کاربری یا ایمیل تکراری است.','danger');else throw $e;}
        redirect('admin/users');
    }
    private function update(): void {
        try{$this->accounts->update($_POST,$this->actor());flash('حساب کاربر ذخیره شد.');}
        catch(HttpError $e){flash($e->getMessage(),'danger');}
        redirect('admin/users');
    }
}
