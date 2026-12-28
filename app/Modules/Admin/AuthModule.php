<?php
declare(strict_types=1);
namespace Core\Modules\Admin;
use Core\Core\{HttpError, Router, View};
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class AuthModule extends Controller {
    public function register(Router $r): void {
        $r->add('GET','login',$this->loginPage(...));
        $r->add('POST','login',$this->login(...));
        $r->add('POST','logout',$this->logout(...),'profile.manage');
        $r->add('GET','admin/profile',fn()=>$this->view('profile',[],'حساب من'),'profile.manage');
        $r->add('POST','admin/profile',$this->password(...),'profile.manage');
    }
    private function loginPage(): void {
        if($this->context->auth->user()) redirect('admin');
        View::show('login',[],'ورود',$this->context->settings,$this->context->auth);
    }
    private function login(): void {
        try {
            $this->context->auth->attempt(param('username'),param('password'));
            redirect('admin');
        } catch(HttpError $e) {
            http_response_code($e->status);
            View::show('login',['loginError'=>$e->getMessage()],'ورود',$this->context->settings,$this->context->auth);
        }
    }
    private function logout(): void { $this->context->auth->logout(); redirect('login'); }
    private function password(): void {
        try {
            $new=param('password');
            if($new!==param('password_confirm')) throw new HttpError(422,'تکرار رمز مطابقت ندارد.');
            $this->context->auth->changePassword(param('old_password'),$new);
            flash('رمز عبور تغییر کرد.');
        } catch(HttpError $e) { flash($e->getMessage(),'danger'); }
        redirect('admin/profile');
    }
}
