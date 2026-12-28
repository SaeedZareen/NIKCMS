"""Cross-engine real-package smoke and warm-cache UPDATE verification.

No route interception: the same permanent browser context caches the actual
prior package assets. All DB records are disposable and loopback-only.
"""
import json, os, re, secrets, shutil, subprocess, tempfile, time
from pathlib import Path
from zipfile import ZipFile
import httpx
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
VERSION=(ROOT/'VERSION').read_text().strip()
ENGINE=os.environ.get('NIKCMS_SMOKE_BROWSER','chromium')
assert ENGINE in {'chromium','firefox','webkit'}
OUT=Path(os.environ.get('NIKCMS_TEST_ARTIFACTS','test-results/smoke')).resolve()
OUT.mkdir(parents=True,exist_ok=True)
PRIOR=Path(os.environ['NIKCMS_PREVIOUS_ZIP']) if os.environ.get('NIKCMS_PREVIOUS_ZIP') else None
FULL=ROOT/'dist'/f'NIKCMS-v{VERSION}-cPanel.zip'
UPDATE=ROOT/'dist'/f'NIKCMS-v{VERSION}-UPDATE.zip'
URL='http://127.0.0.1:18891'
PORT=int(os.environ.get('NIKCMS_TEST_DB_PORT','3306'))
assert os.environ.get('NIKCMS_TEST_DB_HOST','127.0.0.1')=='127.0.0.1'
ENV=dict(os.environ,MYSQL_PWD=os.environ['NIKCMS_TEST_DB_PASSWORD'])
SUFFIX=secrets.token_hex(4)
DB='cms_smoke_'+SUFFIX
USER='cms_user_'+SUFFIX
PW=secrets.token_hex(16)

def sql(q):
    p=subprocess.run(['mariadb','--no-defaults','--host=127.0.0.1','--port='+str(PORT),'--user=root','--protocol=tcp','-N','-e',q],env=ENV,capture_output=True,text=True,check=True)
    return p.stdout

# A development-only router applies the same long-lived asset cache policy
# that was actually observed on cPanel; production source is unchanged.
ROUTER="""<?php
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if(str_starts_with($path,'/assets/')){
 $root=realpath(__DIR__.'/app/assets');
 $file=realpath(__DIR__.'/app'.$path);
 if($file!==false&&str_starts_with($file,$root.'/')&&is_file($file)){
  $type=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','json'=>'application/json','png'=>'image/png','jpg'=>'image/jpeg','webp'=>'image/webp','woff'=>'font/woff'];
  header('Content-Type: '.($type[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));
  header('Cache-Control: public, max-age=31536000');
  header('Last-Modified: Tue, 31 Dec 2019 20:30:00 GMT');
  header('Content-Length: '.filesize($file));readfile($file);return true;
 }
}
return false;
"""

with tempfile.TemporaryDirectory() as tmp:
    base=Path(tmp);work=base/'app';work.mkdir()
    with ZipFile(PRIOR or FULL) as z:z.extractall(work)
    prior_version=(work/'VERSION').read_text().strip()
    if PRIOR:assert prior_version=='0.7.0',prior_version
    else:assert prior_version==VERSION
    token='fixture-'+secrets.token_urlsafe(24)
    (work/'storage/setup-key.php').write_text("<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} return '"+token+"';")
    sess=base/'sessions';sess.mkdir();(base/'router.php').write_text(ROUTER)
    log=open(OUT/'php.log','w')
    server=None
    def start():
        global server
        server=subprocess.Popen(['php','-d','session.save_path='+str(sess),'-S','127.0.0.1:18891','-t',str(work),str(base/'router.php')],stdout=log,stderr=log)
        for _ in range(60):
            try:
                route='login' if (work/'storage/config.php').exists() else 'install'
                if httpx.get(URL+'/index.php?r='+route,trust_env=False).status_code in (200,302,303):return
            except httpx.ConnectError:pass
            time.sleep(.15)
        raise RuntimeError('Fixture PHP service did not start')
    def stop():
        global server
        if server:server.terminate();server.wait(timeout=10);server=None
    try:
        sql(f"CREATE DATABASE {DB} CHARACTER SET utf8mb4;CREATE USER '{USER}'@'%' IDENTIFIED BY '{PW}';GRANT ALL ON {DB}.* TO '{USER}'@'%';")
        start()
        with httpx.Client(base_url=URL,trust_env=False,follow_redirects=False) as c:
            r=c.get('/index.php?r=install');assert r.status_code==200
            csrf=re.search(r'name="_csrf" value="([a-f0-9]+)"',r.text).group(1)
            r=c.post('/index.php?r=install',data={'_csrf':csrf,'site_name':'نیکسا پینت تست','display_name':'مدیر آزمون','username':'owner','email':'owner@example.test','password':'Owner-test-1234','password_confirm':'Owner-test-1234','db_host':'127.0.0.1','db_port':PORT,'db_name':DB,'db_user':USER,'db_password':PW,'setup_code':token})
            assert r.status_code in (302,303),r.status_code
        with sync_playwright() as pw:
            browser_type=getattr(pw,ENGINE)
            kwargs={'headless':True,'viewport':{'width':1440,'height':900}}
            if ENGINE=='chromium' and os.environ.get('NIKCMS_CHROMIUM_PATH'):
                kwargs.update(executable_path=os.environ['NIKCMS_CHROMIUM_PATH'],args=['--no-sandbox'])
            ctx=browser_type.launch_persistent_context(str(base/'profile'),**kwargs)
            page=ctx.pages[0] if ctx.pages else ctx.new_page()
            errors=[];external=[];bad=[]
            page.on('pageerror',lambda e: errors.append(str(e)))
            page.on('request',lambda r:external.append(r.url) if r.url.startswith(('http://','https://')) and not r.url.startswith(URL+'/') else None)
            page.on('response',lambda r:bad.append((r.url,r.status)) if '/assets/' in r.url and r.status>=400 else None)
            def nav(route):page.goto(URL+'/index.php?r='+route)
            def assets():
                return page.evaluate("()=>[...document.querySelectorAll('link[rel=stylesheet],script[src]')].map(e=>new URL(e.href||e.src).pathname)")
            def grid_ready():
                page.wait_for_function("()=>window.DataTable&&DataTable.isDataTable('#accounts-grid')&&document.querySelector('#accounts-grid_wrapper .nik-grid-toolbar')")
            nav('login');page.locator('#username').fill('owner');page.locator('#password').fill('Owner-test-1234')
            page.get_by_role('button',name='ورود',exact=True).click()
            page.get_by_role('heading',name='داشبورد',exact=True).wait_for()
            assert page.locator('html').get_attribute('data-core-version')==prior_version
            nav('admin/users');grid_ready()
            prior_assets=set(assets())
            page.locator('#user-tab-create').click()
            page.locator('#display_name').fill('کاربر آزمون')
            page.locator('#username').fill('qa-smoke')
            page.locator('#email').fill('qa-smoke@example.test')
            page.locator('#role').select_option('editor')
            page.locator('#password').fill('Smoke-editor-1234')
            page.get_by_role('button',name='ایجاد کاربر').click()
            grid_ready()
            assert page.locator('#accounts-grid tbody').get_by_text('qa-smoke',exact=True).count()==1
            if PRIOR:
                # The same un-routed persistent context navigates to warm CSS,
                # JS and font assets before replacement.
                nav('admin');nav('admin/users');grid_ready()
                cache_hits=page.evaluate("()=>performance.getEntriesByType('resource').filter(e=>e.name.includes('/assets/releases/')&&e.transferSize===0&&e.decodedBodySize>0).length")
                assert cache_hits>0,'Expected at least one real warm HTTP-cache hit'
                snapshot={t:sql(f'SELECT * FROM {DB}.{t}') for t in ['cms_users','cms_settings','cms_entries','cms_revisions','cms_layout_state','cms_layout_revisions','cms_migrations']}
                config=(work/'storage/config.php').read_bytes()
                stop()
                with ZipFile(UPDATE) as z:z.extractall(work)
                start()
                nav('admin/users');page.locator('#backup').check();page.get_by_role('button',name='اجرای ارتقا').click();page.get_by_role('heading',name='داشبورد',exact=True).wait_for();nav('admin/users');grid_ready()
                assert page.locator('html').get_attribute('data-core-version')==VERSION
                new_assets=set(assets());assert not (new_assets&prior_assets),(new_assets&prior_assets)
                assert all('/assets/releases/'+VERSION+'-' in a for a in new_assets)
                assert config==(work/'storage/config.php').read_bytes()
                assert all(snapshot[t]==sql(f'SELECT * FROM {DB}.{t}') for t in snapshot if t!='cms_migrations')
                assert sql(f'SELECT MAX(version) FROM {DB}.cms_migrations').strip()=='005'
                assert sql(f'SELECT COUNT(*) FROM {DB}.cms_media').strip()=='0'
                print('PASS: warm cached prior real package, UPDATE only, new physical paths and unchanged DB/config; cache hits:',cache_hits,flush=True)
            assert page.locator('#accounts-grid tbody').get_by_text('qa-smoke',exact=True).count()==1
            search=page.locator('#accounts-grid_wrapper .dt-search input');search.fill('qa-smoke')
            page.wait_for_function("()=>new DataTable('#accounts-grid',{retrieve:true}).rows({search:'applied'}).count()===1")
            assert page.evaluate("()=>[...document.querySelectorAll('#accounts-grid th,#accounts-grid td')].filter(e=>e.getBoundingClientRect().width>0).every(e=>getComputedStyle(e).textAlign==='center')")
            page.screenshot(path=str(OUT/'users-desktop.png'),full_page=False)
            search.fill('');page.locator('#user-tab-permissions').click()
            page.locator('#permissions-grid').wait_for()
            page.locator('#user-tab-accounts').click();grid_ready()
            page.locator('.user-edit-trigger').first.click()
            page.locator('#accountModal[open]').wait_for(state='attached')
            page.keyboard.press('Escape');page.locator('#accountModal:not([open])').wait_for(state='attached')
            page.set_viewport_size({'width':390,'height':844})
            page.locator('[data-sidebar-toggle=adminMenu]').click()
            page.locator('#adminMenu[aria-hidden=false]').wait_for()
            page.keyboard.press('Escape');page.locator('#adminMenu[aria-hidden=true]').wait_for(state='attached')
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            page.screenshot(path=str(OUT/'users-mobile.png'),full_page=False)
            nav('admin/settings');page.locator('#timezone-search').fill('Tehran')
            page.locator('#timezone-listbox [role=option][data-value="Asia/Tehran"]').click()
            assert page.locator('#timezone').input_value()=='Asia/Tehran'
            assert not errors,errors;assert not external,external;assert not bad,bad
            print('PASS:',ENGINE,'real package, login, account creation/search, centred table, tab, native dialog, mobile sidebar, combobox; no external or failed assets.',flush=True)
            ctx.close()
    finally:
        stop()
        try:sql(f"DROP DATABASE IF EXISTS {DB};DROP USER IF EXISTS '{USER}'@'%';")
        except Exception:pass
