<?php
declare(strict_types=1);
namespace Core\Modules\Admin;
use Core\Core\{Router, Settings, Theme, Locale, Database, HttpError};
if (!defined('CORE_BOOT')) { http_response_code(404); exit; }

final class SettingsModule extends Controller {
    public function register(Router $r): void {
        $r->add('GET','admin/settings',fn()=>$this->view('settings',['values'=>$this->context->settings->all()],'تنظیمات سایت'),'settings.view');
        $r->add('POST','admin/settings',fn()=>$this->save(fn()=>Settings::fromForm(),'settings.update','تنظیمات ذخیره شد.','admin/settings'),'settings.manage');
        $r->add('GET','admin/theme',fn()=>$this->view('theme',['theme'=>Theme::settings($this->context->settings)],'ظاهر و تایپوگرافی'),'settings.view');
        $r->add('POST','admin/theme',fn()=>$this->save(fn()=>Theme::fromForm(),'theme.update','تنظیمات ظاهر ذخیره شد.','admin/theme'),'settings.manage');
        $r->add('GET','admin/languages',fn()=>$this->view('languages',['enabled'=>Locale::enabled(),'defaultLocale'=>Locale::default(),'locales'=>Locale::languages()],'زبان ها'),'settings.view');
        $r->add('POST','admin/languages',fn()=>$this->save($this->languageForm(...),'languages.update','تنظیمات زبان ذخیره شد.','admin/languages'),'settings.manage');
    }
    private function languageForm(): array {
        $enabled=$_POST['enabled']??[]; $default=param('default_locale');
        if(!is_array($enabled)||!array_is_list($enabled)||count($enabled)>count(Locale::languages())||!$enabled||count(array_filter($enabled,fn($v)=>is_string($v)&&isset(Locale::languages()[$v])))!==count($enabled)||!in_array($default,$enabled,true))
            throw new HttpError(422,'زبان پیش فرض باید در زبان های فعال باشد.');
        return ['enabled_locales'=>array_values(array_unique($enabled)),'default_locale'=>$default];
    }
    private function save(callable $validate,string $event,string $success,string $target): void {
        try {
            $values=$validate(); $ctx=$this->context;
            Database::tx($ctx->db,function()use($ctx,$values,$event){
                $ctx->settings->update($values);
                $ctx->audit->event($this->actor(),$event,null,['keys'=>array_keys($values)]);
            });
            flash($success);
        } catch(HttpError $e) { flash($e->getMessage(),'danger'); }
        redirect($target);
    }
}
