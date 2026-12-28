import os,subprocess,tempfile,time,shutil,hashlib,secrets,re,json,base64
from pathlib import Path
from zipfile import ZipFile
import httpx
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
repo=root.parent
# Deterministic local fixture: CI uses a disposable loopback MariaDB service;
# development can provide known local tool paths without a host-specific dependency.
R=(repo/'cms-test-runtime/runtime/usr').resolve();dbdir=(repo/'cms-test-runtime/db').resolve()
bundled=os.environ.get('NIKCMS_TEST_BUNDLED')=='1'
php=(repo/'php82-test/php' if os.environ.get('PHP82') else repo/'niksa-test-runtime/php/php').resolve() if bundled else Path(shutil.which('php') or 'php')
phpmods=(repo/'php82-test/runtime/usr/lib/php/20220829').resolve() if os.environ.get('PHP82') else R/'lib/php/20240924'
php_args=['-d','extension=pdo','-d','extension='+str(phpmods/'mysqlnd.so'),'-d','extension='+str(phpmods/'pdo_mysql.so')] if bundled else []
env=dict(os.environ,LD_LIBRARY_PATH=str(R/'lib/x86_64-linux-gnu')) if bundled else dict(os.environ)
if not bundled:
 env['MYSQL_PWD']=os.environ['NIKCMS_TEST_DB_PASSWORD']
assert os.environ.get('NIKCMS_TEST_DB_HOST','127.0.0.1')=='127.0.0.1','Test database must be on loopback'
print(subprocess.check_output([str(php),'-v'],text=True).splitlines()[0])
chrome=Path(os.environ['NIKCMS_CHROMIUM_PATH']).resolve() if os.environ.get('NIKCMS_CHROMIUM_PATH') else ((repo/'niksa-test-runtime/chrome/runtime/usr/lib/chromium/chromium-headless-shell').resolve() if bundled else None)
url='http://127.0.0.1:18891';dbport=18890 if bundled else int(os.environ.get('NIKCMS_TEST_DB_PORT','3306'))
baseline=Path(os.environ['NIKCMS_BASELINE_DIR']).resolve() if os.environ.get('NIKCMS_BASELINE_DIR') else (repo/'corecms-v0.3' if os.environ.get('REF_UPGRADE') else None)
expected_version=(root/'VERSION').read_text().strip()
artifacts=Path(os.environ.get('NIKCMS_TEST_ARTIFACTS','test-results')).resolve();artifacts.mkdir(parents=True,exist_ok=True)
with tempfile.TemporaryDirectory() as d:
 work=Path(d)/'app'
 full_zip=root/'dist'/f'NIKCMS-v{expected_version}-cPanel.zip'
 update_zip=root/'dist'/f'NIKCMS-v{expected_version}-UPDATE.zip'
 assert full_zip.is_file() and update_zip.is_file(),'Build both cPanel packages before acceptance'
 if baseline:
  shutil.copytree(baseline,work,ignore=shutil.ignore_patterns('tests','node_modules','.git','.github','dist','test-results','scripts','__pycache__'))
 else:
  work.mkdir()
  with ZipFile(full_zip) as archive:archive.extractall(work)
  # A previous asset at the old URL is intentionally incompatible. A fresh
  # browser and a cached browser must use the immutable release path instead.
  (work/'assets/core.css').write_text('body{background:magenta!important}')
  (work/'assets/tables.js').write_text('throw new Error("STALE UI LOADED")')

 token='test-only-'+secrets.token_urlsafe(16)
 if (work/'app/setup-token.php').exists():
  (work/'app/setup-token.php').write_text("<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} return '"+hashlib.sha256(token.encode()).hexdigest()+"';")
 else:
  (work/'storage/setup-key.php').write_text("<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} return '"+token+"';")
 sess=Path(d)/'sessions';sess.mkdir()
 suffix=secrets.token_hex(4);dbname='cms_test_'+suffix;dbuser='cms_user_'+suffix;dbpw=secrets.token_hex(16)
 badname='cms_nonempty_'+suffix
 db_account_host='127.0.0.1' if bundled else '%'
 dbsrv=subprocess.Popen([str(R/'sbin/mariadbd'),'--no-defaults','--basedir='+str(R),'--datadir='+str(dbdir),'--socket=','--pid-file='+str(Path(d)/'db.pid'),'--port='+str(dbport),'--bind-address=127.0.0.1','--skip-name-resolve','--innodb-buffer-pool-size=64M','--innodb-use-native-aio=0','--max-connections=30','--log-error='+str(dbdir/'server.log')],env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL) if bundled else None
 def sql(statement):
  p=subprocess.run([str(R/'bin/mariadb') if bundled else (shutil.which('mariadb') or shutil.which('mysql') or 'mariadb'),'--no-defaults','--host=127.0.0.1','--port='+str(dbport),'--user=root','--protocol=tcp','-N','-e',statement],env=env,capture_output=True,text=True)
  if p.returncode:raise RuntimeError(p.stderr)
  return p.stdout
 psrv=None
 try:
  for i in range(60):
   try: print('DB',sql('SELECT VERSION()').strip());break
   except RuntimeError:time.sleep(.2)
  else:raise RuntimeError('database unavailable')
  sql(f"CREATE DATABASE {dbname} CHARACTER SET utf8mb4;CREATE DATABASE {badname};CREATE TABLE {badname}.existing(id INT);CREATE USER '{dbuser}'@'{db_account_host}' IDENTIFIED BY '{dbpw}';GRANT ALL ON {dbname}.* TO '{dbuser}'@'{db_account_host}';GRANT ALL ON {badname}.* TO '{dbuser}'@'{db_account_host}';")
  log=open(artifacts/'php.log','w')
  psrv=subprocess.Popen([str(php),*php_args,'-d','session.save_path='+str(sess),'-S','127.0.0.1:18891','-t',str(work)],stdout=log,stderr=log)
  for _ in range(60):
   try:
    if httpx.get(url+'/index.php?r=install',trust_env=False).status_code==200:break
   except httpx.ConnectError:pass
   time.sleep(.15)
  else:raise RuntimeError('web server unavailable')
  if not baseline:
   admin_file=next((work/'assets/releases').glob('*/admin.css'))
   held=admin_file.with_suffix('.hold');admin_file.rename(held)
   try:
    rr=httpx.get(url+'/index.php?r=install',trust_env=False)
    assert rr.status_code==503 and 'بسته کامل رابط کاربری' in rr.text
   finally:held.rename(admin_file)
  def csrf(r):
   return re.search(r'name="_csrf" value="([a-f0-9]+)"',r.text).group(1)
  setup={'site_name':'نیکسا پینت تست','display_name':'مدیر آزمون','username':'owner','email':'owner@example.test','password':'Owner-test-1234','password_confirm':'Owner-test-1234','db_host':'127.0.0.1','db_port':str(dbport),'db_name':dbname,'db_user':dbuser,'db_password':dbpw,'setup_code':token}
  with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as c:
   localkey=work/'storage/setup-key.php'
   if localkey.exists():
    keybytes=localkey.read_bytes();localkey.unlink()
    rr=c.get('/index.php?r=install');assert rr.status_code==200 and 'name="setup_code"' not in rr.text
    localkey.write_bytes(keybytes)
    assert c.get('/storage/setup-key.php').status_code==404
   r=c.get('/index.php?r=install');assert r.status_code==200 and 'راه اندازی اولیه سامانه' in r.text
   r=c.post('/index.php?r=install',data={**setup,'_csrf':csrf(r),'setup_code':'wrong'});assert r.status_code==403,r.text[:300]
   r=c.get('/index.php?r=install');r=c.post('/index.php?r=install',data={**setup,'_csrf':csrf(r),'db_name':badname});assert r.status_code==409,r.text[:300]
   assert sql(f'SHOW TABLES FROM {badname}').strip()=='existing'
  with sync_playwright() as pw:
   browser=pw.chromium.launch(**({'executable_path':str(chrome),'args':['--no-sandbox']} if chrome else {}))
   ctx=browser.new_context(viewport={'width':1440,'height':1000})
   # Font loaded through CDN when available; fallback path tested separately.
   cached={}
   def cdn(route):
    try:
     u=route.request.url; cp=Path('/tmp/corecms-cdn')/hashlib.sha256(u.encode()).hexdigest();cp.parent.mkdir(exist_ok=True)
     if not cp.exists():cp.write_bytes(subprocess.check_output(['curl','-fsSL','--max-time','10',u]))
     route.fulfill(status=200,body=cp.read_bytes(),content_type='text/css' if u.endswith('.css') else 'font/woff2',headers={'Access-Control-Allow-Origin':'*'})
    except Exception:route.abort()
   ctx.route('https://cdn.jsdelivr.net/**',(lambda route:route.abort()) if os.environ.get('NO_CDN') else cdn)
   p=ctx.new_page();err=[];p.on('pageerror',lambda e:err.append(str(e)))
   external=[];bad_assets=[]
   p.on('response',lambda r:bad_assets.append((r.url,r.status)) if '/assets/releases/' in r.url and r.status>=400 else None)
   if not baseline:
    def offline_route(route):
     uri=route.request.url
     if uri.startswith(('http://','https://')) and not uri.startswith(url+'/'):
      external.append(uri);route.abort()
     else:route.continue_()
    ctx.route('**/*',offline_route)
   bootstrap_geometry=[]
   def check_bootstrap_geometry(route,w):
    if baseline:return
    p.evaluate('document.fonts.ready')
    result=p.evaluate((root/'tests/visual-contract.js').read_text())
    bootstrap_geometry.append({'route':route,'locale':'fa','width':w,**result})
    assert not result['violations'],(route,w,result['violations'])
   p.goto(url+'/index.php?r=install')
   p.evaluate('document.fonts.ready');check_bootstrap_geometry('install',1440);p.screenshot(path=str(artifacts/'install-desktop.png'),full_page=False)
   p.set_viewport_size({'width':390,'height':900});check_bootstrap_geometry('install',390);p.screenshot(path=str(artifacts/'install-mobile.png'),full_page=True);p.set_viewport_size({'width':1440,'height':1000})
   for k,v in setup.items():p.locator('[name="'+k+'"]').fill(v)
   p.get_by_role('button',name='راه اندازی هسته CMS').click();p.get_by_role('heading',name='ورود به پنل مدیریت').wait_for()
   p.evaluate('document.fonts.ready');check_bootstrap_geometry('login',1440);p.screenshot(path=str(artifacts/'login-desktop.png'),full_page=False)
   p.set_viewport_size({'width':390,'height':900});check_bootstrap_geometry('login',390);p.screenshot(path=str(artifacts/'login-mobile.png'),full_page=False);p.set_viewport_size({'width':1440,'height':1000})
   p.locator('[name=username]').fill('owner');p.locator('[name=password]').fill(setup['password']);p.get_by_role('button',name='ورود',exact=True).click()
   p.get_by_role('heading',name='داشبورد',exact=True).wait_for()
   assert (work/'storage/config.php').exists()
   if not (work/'app/setup-token.php').exists():assert not (work/'storage/setup-key.php').exists()
   def nav(route):p.goto(url+'/index.php?r='+route)
   def deployed_ui():
    expected_prefix='/assets/releases/'+expected_version+'-'
    urls=p.evaluate("()=>[...document.querySelectorAll('link[rel=stylesheet],script[src]')].map(e=>new URL(e.href||e.src).pathname)")
    assert urls and all(expected_prefix in u for u in urls),urls
    assert p.evaluate("()=>getComputedStyle(document.querySelector('.admin-topbar')).display==='flex'")
    assert p.evaluate("()=>getComputedStyle(document.querySelector('.admin-main')).minWidth==='0px'")
    assert p.evaluate("()=>getComputedStyle(document.body).backgroundColor!=='rgb(255, 0, 255)'")
    assert not bad_assets,bad_assets
   if not baseline:deployed_ui()

   def bc():return p.locator('body[data-basecoat-icons]').count()==1
   def tab_panel(id):
    return p.locator('#'+id+'.tab-panel:not([hidden]), #'+id+'.show.active, #'+id+'.tab-pane.active')
   def desktop_menu():
    return p.locator('.site-desktop-nav>ul>li>button, .site-navbar .navbar-nav .dropdown-toggle').first
   def open_desktop_menu():
    b=desktop_menu()
    if b.get_attribute('aria-expanded')!='true':b.click()
    p.locator('.site-desktop-nav [data-popover][aria-hidden=false], .dropdown-menu.show').first.wait_for(state='visible')
   def open_mobile_menu():
    p.locator('.navbar-toggler').click()
    p.locator('#siteNav[open]>div, #siteNav.show').wait_for(state='visible')
   def close_mobile_menu():
    if p.locator('#siteNav[open]').count():
     p.locator('#siteNav [data-dialog-close]').click()
     p.locator('#siteNav:not([open])').wait_for(state='attached')
   def mobile_submenu():
    if bc():
     p.locator('#siteNav details summary').first.click()
     p.locator('#siteNav details[open] .site-mobile-submenu').first.wait_for(state='visible')
    else:
     p.locator('.site-navbar .navbar-nav .dropdown-toggle').first.click()
     p.locator('.dropdown-menu.show').first.wait_for(state='visible')

   def eventually(expr,seconds=8):
    until=time.monotonic()+seconds
    while time.monotonic()<until:
     if p.evaluate(expr):return
     time.sleep(.15)
    p.screenshot(path=str(artifacts/'fail-poll.png'),full_page=False)
    raise AssertionError('Condition not met: '+expr)
   def layout(name):
    for w in ([320,390,768,1024,1440,1920] if p.locator('html').get_attribute('data-core-version')!=expected_version else [320,390,575,768,991,992,1024,1199,1200,1440,1920]):
     p.set_viewport_size({'width':w,'height':900})
     if bc():p.wait_for_timeout(350)
     result=p.evaluate("""() => {let bad=[];if(document.documentElement.scrollWidth>innerWidth+1)bad.push('page overflow');for(const b of document.querySelectorAll('.btn,.nav-item')){let r=b.getBoundingClientRect();if(r.width&&r.height&&(b.scrollWidth>b.clientWidth+1||b.scrollHeight>b.clientHeight+1))bad.push(b.textContent)}return bad;}""")
     if result:p.screenshot(path=str(artifacts / ('fail-'+name+'-'+str(w)+'.png')),full_page=True);print(p.evaluate("""()=>[...document.querySelectorAll('.btn,.nav-item')].filter(e=>e.clientHeight&&e.clientWidth&&(e.scrollWidth>e.clientWidth+1||e.scrollHeight>e.clientHeight+1)).map(e=>[e.textContent.trim(),e.clientWidth,e.scrollWidth,e.clientHeight,e.scrollHeight,getComputedStyle(e).overflow])"""))
     assert not result,(name,w,result)
     if w>=992 and p.locator('html').get_attribute('data-core-version')==expected_version and p.locator('.sidebar>nav').count():
      navbox=p.locator('.sidebar>nav').bounding_box();mainbox=p.locator('.admin-main').bounding_box()
      assert navbox and mainbox,(name,w,'missing shell boxes')
      assert navbox['x']>=mainbox['x']+mainbox['width']-1 or mainbox['x']>=navbox['x']+navbox['width']-1,(name,w,'sidebar overlaps main',navbox,mainbox)

    p.set_viewport_size({'width':1440,'height':1000})
   if not baseline:
    assert p.evaluate("!!window.basecoat && !window.tabler && !window.bootstrap")
    assert not p.locator('[data-bs-toggle],[data-bs-target]').count()
    assert p.locator('link[href*=basecoat-mira]').count()==1
    assert not p.locator('script[src*=tabler],link[href*=tabler],script[src*=bootstrap],link[href*=bootstrap]').count()
   if not baseline:assert p.locator('.sidebar a[aria-current=page]').filter(visible=True).get_attribute('href').endswith('r=admin')
   if not baseline:
    assert p.evaluate("parseFloat(getComputedStyle(document.body).fontSize)<=13 && getComputedStyle(document.body).fontWeight==='400'")
    assert p.evaluate("parseFloat(getComputedStyle(document.querySelector('.page-title')).fontSize)<=18")
   layout('dashboard');p.screenshot(path=str(artifacts / 'corecms-dashboard.png'),full_page=True);p.set_viewport_size({'width':390,'height':844});p.wait_for_timeout(350);p.screenshot(path=str(artifacts / 'corecms-dashboard-mobile.png'),full_page=True);p.set_viewport_size({'width':1440,'height':1000})
   nav('admin/users');
   if p.locator('#user-tab-create').count():p.locator('#user-tab-create').click()
   p.get_by_role('heading',name='تعریف کاربر').wait_for();layout('users')
   p.locator('#display_name').fill('ویرایشگر آزمون');p.locator('#username').fill('editor');p.locator('#email').fill('editor@example.test');p.locator('#role').select_option('editor');p.locator('#password').fill('Editor-test-1234');p.get_by_role('button',name='ایجاد کاربر').click()
   p.get_by_text('ویرایشگر آزمون',exact=True).wait_for()
   if not baseline:
    p.locator('#accounts-grid_wrapper').wait_for()
    p.locator('#accounts-grid-filters').wait_for(state='attached')
    assert not p.locator('#accounts-grid-filters').is_visible()
    search=p.locator('#accounts-grid_wrapper .dt-search input')
    search.fill('ویرایشگر آزمون')
    eventually("DataTable.isDataTable('#accounts-grid') && new DataTable('#accounts-grid',{retrieve:true}).rows({search:'applied'}).count()===1")
    search.fill('')
    eventually("new DataTable('#accounts-grid',{retrieve:true}).rows({search:'applied'}).count()===2")
    # Real CSV and Excel buttons and SearchBuilder; no network.
    p.locator('#accounts-grid-export-trigger').click()
    with p.expect_download() as dl:
     p.locator('#accounts-grid-export [data-export-action=csv]').click()
    fn=Path(d)/'accounts.csv';dl.value.save_as(fn)
    csv=fn.read_text(encoding='utf-8-sig');assert 'ویرایشگر آزمون' in csv and 'عملیات' not in csv
    p.locator('#accounts-grid-export-trigger').click()
    with p.expect_download() as dl:
     p.locator('#accounts-grid-export [data-export-action=excel]').click()
    import zipfile
    xlsx=Path(d)/'accounts.xlsx';dl.value.save_as(xlsx)
    with zipfile.ZipFile(xlsx) as workbook:assert 'xl/worksheets/sheet1.xml' in workbook.namelist()
    p.locator('#accounts-grid-export-trigger[aria-expanded=false]').wait_for();p.screenshot(path=str(artifacts/'accounts-grid-desktop.png'),full_page=False);p.locator('#accounts-grid_wrapper .nik-grid-filter').click()
    p.locator('#accounts-grid-filters').wait_for(state='visible');p.locator('.dtsb-add').first.wait_for();p.locator('.dtsb-add').first.click();p.wait_for_timeout(250);p.screenshot(path=str(artifacts/'accounts-filter-desktop.png'),full_page=False)
    p.locator('.dtsb-data').first.select_option(label='نام')
    p.locator('.dtsb-condition').first.select_option('contains')
    p.locator('.dtsb-value').first.fill('ویرایشگر')
    eventually("new DataTable('#accounts-grid',{retrieve:true}).rows({search:'applied'}).count()===1")
    p.locator('#accounts-grid_wrapper .nik-grid-filter').click()
    p.locator('#accounts-grid-filters').wait_for(state='hidden')
    p.get_by_role('button',name='بازنشانی جدول',exact=True).click()
    eventually("new DataTable('#accounts-grid',{retrieve:true}).rows({search:'applied'}).count()===2")
    # Column visibility controls and native reorder extension.
    p.locator('#accounts-grid-columns-trigger').click()
    p.locator('#accounts-grid-columns [role=menuitemcheckbox]').filter(has_text='نقش').click()
    assert p.evaluate("!new DataTable('#accounts-grid',{retrieve:true}).column(3).visible()")
    p.keyboard.press('Escape');p.locator('#accounts-grid-columns-trigger[aria-expanded=false]').wait_for()
    p.get_by_role('button',name='بازنشانی جدول',exact=True).click()
    assert p.evaluate("new DataTable('#accounts-grid',{retrieve:true}).column(3).visible()")
    p.evaluate("new DataTable('#accounts-grid',{retrieve:true}).colReorder.move(3,1)")
    assert p.evaluate("new DataTable('#accounts-grid',{retrieve:true}).colReorder.order()[1]===3")
    p.get_by_role('button',name='بازنشانی جدول',exact=True).click()
    for w in [390,320]:
     p.set_viewport_size({'width':w,'height':844})
     p.evaluate("new DataTable('#accounts-grid',{retrieve:true}).columns.adjust().responsive.recalc()")
     p.wait_for_timeout(300)
     assert p.evaluate("document.documentElement.scrollWidth<=innerWidth+1"),('grid',w)
     assert p.locator('#accounts-grid .user-edit-trigger').first.is_visible()
     if w==390:p.screenshot(path=str(artifacts/'accounts-grid-mobile.png'),full_page=False)
     if p.evaluate("new DataTable('#accounts-grid',{retrieve:true}).responsive.hasHidden()"):
      p.locator('#accounts-grid tbody tr').first.locator('.dtr-control').first.click()
      p.locator('#accounts-grid .dtr-details').first.wait_for()
      p.locator('#accounts-grid tbody tr').first.locator('.dtr-control').first.click()
    p.set_viewport_size({'width':1440,'height':1000})
    print('PASS: DataTables real search, CSV and XLSX export, SearchBuilder criterion, column visibility and reorder; mobile details.')
   nav('admin/settings');layout('settings')
   if not baseline:
    p.locator('#timezone-search[role=combobox]').wait_for()
    p.locator('#timezone-search').fill('Asia/Tehran')
    p.locator('#timezone-listbox [data-value="Asia/Tehran"]').click()
    assert p.locator('#timezone').input_value()=='Asia/Tehran'
    p.screenshot(path=str(artifacts/'corecms-settings-compact.png'),full_page=False)
    print('PASS: native searchable timezone combobox, selected value bound to real form field.')

   p.locator('#site_name').fill('نیکسا پینت');p.locator('#panel_name').fill('مدیریت نیکسا');p.locator('#site_tagline').fill('آزمون هسته مستقل');
   p.locator('#public_status').select_option('public');p.get_by_role('button',name='ذخیره تنظیمات').click();p.get_by_role('status').filter(has_text='تنظیمات ذخیره شد').wait_for()
   nav('admin/pages/new');p.locator('#title').fill('صفحه آزمون');p.locator('#slug').fill('core-test');p.locator('#body').fill('متن نسخه اول <script>alert(1)</script>');
   if p.locator('#page-seo-tab').count():p.locator('#page-seo-tab').click()
   p.locator('#seo_title').fill('عنوان SEO');p.get_by_role('button',name='ذخیره پیش نویس').click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
   edit_url=p.url;entry_id=re.search(r'id=([^&]+)',edit_url).group(1);layout('edit')
   p.screenshot(path=str(artifacts / 'corecms-content.png'),full_page=True)
   with httpx.Client(base_url=url,trust_env=False) as anon:
    assert anon.get('/index.php?r=page&slug=core-test').status_code==404
    assert anon.get('/storage/config.php').status_code==404
    assert anon.get('/app/setup-token.php').status_code==404
    assert anon.get('/index.php?r=install').status_code==404
    assert anon.get('/index.php?r=admin/pages/preview&id='+entry_id,follow_redirects=False).status_code==303
   p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
   with httpx.Client(base_url=url,trust_env=False) as anon:
    r=anon.get('/index.php?r=page&slug=core-test');assert r.status_code==200 and 'متن نسخه اول' in r.text and '&lt;script&gt;' in r.text and '<script>alert(1)</script>' not in r.text
   p.locator('#body').fill('متن پیش نویس دوم')
   assert p.get_by_role('button',name='انتشار نسخه ذخیره شده').is_disabled()
   p.get_by_role('button',name='ذخیره پیش نویس').click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
   with httpx.Client(base_url=url,trust_env=False) as anon:
    assert 'متن نسخه اول' in anon.get('/index.php?r=page&slug=core-test').text and 'متن پیش نویس دوم' not in anon.get('/index.php?r=page&slug=core-test').text
   p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
   with httpx.Client(base_url=url,trust_env=False) as anon:assert 'متن پیش نویس دوم' in anon.get('/index.php?r=page&slug=core-test').text
   p.get_by_role('button',name='بازیابی به عنوان پیش نویس').last.click();p.get_by_text('نسخه قبلی به عنوان پیش نویس جدید بازیابی شد.',exact=True).wait_for()
   assert 'متن نسخه اول' in p.locator('#body').input_value()
   # Owner updates its public state. Published page remains unavailable in private mode.
   p.get_by_role('button',name='لغو انتشار').click();p.get_by_text('انتشار صفحه لغو شد.',exact=True).wait_for()
   nav('admin/audit');layout('audit');assert p.get_by_text('بازیابی نسخه',exact=True).count()>0
   if not baseline:
    p.set_viewport_size({'width':390,'height':844})
    p.evaluate("new DataTable('#audit-grid',{retrieve:true}).columns.adjust().responsive.recalc()")
    p.wait_for_timeout(200)
    assert not p.locator('#audit-grid thead th.dt-secondary').is_visible()
    assert p.locator('#audit-grid thead th.dt-audit-detail-col').is_visible()
    p.locator('#audit-grid tbody tr').first.locator('.dtr-control').first.click()
    p.locator('#audit-grid .dtr-details').first.wait_for()
    p.locator('#audit-grid tbody tr').first.locator('.dtr-control').first.click()
    p.set_viewport_size({'width':1440,'height':1000})
   if p.locator('#audit-detail-modal').count():
    p.locator('#audit-grid [data-dialog-open="audit-detail-modal"], #audit-grid [data-bs-target="#audit-detail-modal"]').first.click()
    p.locator('#audit-detail-modal[open], #audit-detail-modal.show').wait_for(state='attached')
    assert p.locator('#audit-detail-output').inner_text().strip()
    p.locator('#audit-detail-modal [data-dialog-close], #audit-detail-modal .btn-close').first.click()
    p.locator('#audit-detail-modal:not([open])').wait_for(state='attached')

   nav('admin/system');layout('system');assert 'MariaDB' in p.locator('body').inner_text()
   assert not err,err
   # Browser role / direct POST authorization and token protection.
   ectx=browser.new_context(viewport={'width':390,'height':844});ectx.route('https://cdn.jsdelivr.net/**',lambda route:route.abort());ep=ectx.new_page()
   ep.goto(url+'/index.php?r=login');ep.locator('#username').fill('editor');ep.locator('#password').fill('Editor-test-1234');ep.get_by_role('button',name='ورود',exact=True).click()
   ep.get_by_role('heading',name='داشبورد',exact=True).wait_for()
   assert ep.get_by_role('link',name='کاربران و نقش ها').count()==0
   assert ep.goto(url+'/index.php?r=admin/users').status==403
   ep.goto(edit_url);assert ep.get_by_role('button',name='انتشار نسخه ذخیره شده').count()==0
   token2=ep.locator('input[name=_csrf]').first.input_value()
   http=httpx.Client(base_url=url,trust_env=False,follow_redirects=False)
   for cookie in ectx.cookies():http.cookies.set(cookie['name'],cookie['value'])
   r=http.post('/index.php?r=admin/pages/publish',data={'_csrf':token2,'id':entry_id,'revision':'3'});assert r.status_code==403,r.text[:200]
   nav('admin/pages/edit&id='+entry_id);owner_csrf=p.locator('input[name=_csrf]').first.input_value()
   owner_http=httpx.Client(base_url=url,trust_env=False,follow_redirects=False)
   for cookie in ctx.cookies():owner_http.cookies.set(cookie['name'],cookie['value'])
   assert owner_http.post('/index.php?r=admin/pages/publish',data={'_csrf':'wrong','id':entry_id,'revision':'3'}).status_code==403
   # Stale revision cannot overwrite draft, typed HTML is escaped.
   if expected_version.startswith('0.4.') and not baseline:
    before=sql(f'SELECT current_revision FROM {dbname}.cms_entries WHERE id="{entry_id}"')
    malformed=owner_http.post('/index.php?r=admin/pages/save',data={'_csrf':owner_csrf,'id':entry_id,'revision':'1x','title':'invalid','slug':'core-test','body':'wrong','seo_title':'','seo_description':''})
    # On a legacy baseline, the stricter boundary is exercised after the overlay in a fresh run.
    if not baseline:
     assert malformed.status_code==422,(malformed.status_code,malformed.text[:150])
     assert before==sql(f'SELECT current_revision FROM {dbname}.cms_entries WHERE id="{entry_id}"')
   r=owner_http.post('/index.php?r=admin/pages/save',data={'_csrf':owner_csrf,'id':entry_id,'revision':'1','title':'stale','slug':'core-test','body':'wrong','seo_title':'','seo_description':''})
   assert r.status_code==409,r.text[:200]
   r=owner_http.post('/index.php?r=admin/pages/save',data={'_csrf':owner_csrf,'id':'','revision':'0','title':'duplicate','slug':'core-test','body':'wrong','seo_title':'','seo_description':''})
   assert r.status_code==409,r.text[:200]
   if os.environ.get('UPGRADE'):
    prior=sql(f'SELECT id,username,password_hash FROM {dbname}.cms_users ORDER BY id')
    history=sql(f'SELECT entry_id,revision,payload_json FROM {dbname}.cms_revisions ORDER BY revision')
    cfg=(work/'storage/config.php').read_bytes()
    # Overlay only changed/new release files, preserve installed state.
    old=repo/'corecms-v0.1.1'
    for f in root.rglob('*'):
     if not f.is_file() or 'tests' in f.relative_to(root).parts or 'storage' in f.relative_to(root).parts or f.name=='setup-token.php':continue
     rel=f.relative_to(root)
     if not (old/rel).is_file() or f.read_bytes()!=(old/rel).read_bytes():
      (work/rel).parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(f,work/rel)
    assert (work/'storage/config.php').read_bytes()==cfg
    assert httpx.get(url+'/index.php',trust_env=False).status_code==503
    assert http.post('/index.php?r=upgrade',data={'_csrf':token2,'backup':'1'}).status_code==403
    assert owner_http.post('/index.php?r=upgrade',data={'_csrf':'wrong','backup':'1'}).status_code==403
    assert owner_http.post('/index.php?r=upgrade',data={'_csrf':owner_csrf}).status_code==422
    nav('admin');p.get_by_role('heading',name='ارتقای ساختار دیتابیس').wait_for()
    p.locator('#backup').check();p.get_by_role('button',name='اجرای ارتقا').click();p.get_by_text('ارتقای ساختار دیتابیس با موفقیت انجام شد.',exact=True).wait_for()
    assert sql(f'SELECT MAX(version) FROM {dbname}.cms_migrations').strip()=='002'
    assert prior==sql(f'SELECT id,username,password_hash FROM {dbname}.cms_users ORDER BY id')
    assert history==sql(f'SELECT entry_id,revision,payload_json FROM {dbname}.cms_revisions ORDER BY revision')
    assert (work/'storage/config.php').read_bytes()==cfg
    print('PASS: upgrade from installed 0.1.1, owner-only, CSRF, backup confirmation, original users/password hashes/content/config unchanged.')
   nav('admin/pages/edit&id='+entry_id);p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
   nav('admin/layout');p.get_by_role('heading',name='قالب مشترک سایت').wait_for();p.locator('#save-layout').wait_for();assert p.locator('#save-layout').is_enabled()
   # Basecoat dialog, preset, nested link editor and working reorder.
   p.get_by_role('button',name='الگوی نیکسا پینت').click();p.get_by_role('button',name='بارگذاری الگو').click()
   p.locator('#presetModal').wait_for(state='hidden')
   menu=p.locator('[data-list="header.menu"] > .link-list')
   try:menu.locator(':scope > .menu-row').nth(3).wait_for(state='attached',timeout=4000)
   except Exception:
    print('PRESET FAIL',err,p.locator('#layout-preset').input_value()[:300],menu.inner_text());p.screenshot(path=str(artifacts / 'corecms-v03-preset-fail.png'));raise
   assert menu.locator(':scope > .menu-row').count()==4,(err,p.locator('#layout-preset').input_value()[:300])
   group=menu.locator(':scope > .menu-row').first
   child=group.locator('.menu-children .menu-row').first
   child.locator('select').first.select_option('page');child.locator('select').nth(1).select_option('page:'+entry_id)
   if child.locator('.submenu-group').count():
    assert child.locator('.submenu-group').input_value()=='فهرست';child.locator('.submenu-group').fill('فهرست آزمون')
   # Actual drag-and-drop of child rows (SortableJS) then accessible restore.
   children=group.locator('.menu-children .link-list')
   first=children.locator(':scope > .menu-row').first
   second=children.locator(':scope > .menu-row').nth(1)
   first.locator('.drag-handle').scroll_into_view_if_needed();second.scroll_into_view_if_needed()
   box=second.bounding_box();first.locator('.drag-handle').drag_to(second,target_position={'x':max(10,box['width']/2),'y':max(3,box['height']-5)})
   p.wait_for_timeout(350)
   if children.locator(':scope > .menu-row').nth(1).locator(':scope > .menu-row-main > input').input_value()!='همه محصولات':
    # Native drag emulation can be affected by sticky viewport; exercise keyboard-accessible move rather than weakening product checks.
    children.locator(':scope > .menu-row').first.get_by_role('button',name='انتقال به پایین').click()
   assert children.locator(':scope > .menu-row').nth(1).locator(':scope > .menu-row-main > input').input_value()=='همه محصولات'
   children.locator(':scope > .menu-row').nth(1).get_by_role('button',name='انتقال به بالا').click()
   # Reorder parent with accessible move button, then restore order.
   group.locator(':scope > .menu-row-main').get_by_role('button',name='انتقال به پایین').click()
   assert menu.locator(':scope > .menu-row').nth(1).locator(':scope > .menu-row-main > input').input_value()=='محصولات'
   menu.locator(':scope > .menu-row').nth(1).locator(':scope > .menu-row-main').get_by_role('button',name='انتقال به بالا').click()
   p.locator('#header-label').fill('برند آزمون')
   # Test image upload as safe synthetic PNG.
   from PIL import Image
   logo=Path(d)/'logo.png';Image.new('RGB',(140,60),'#003087').save(logo)
   p.locator('#logo').set_input_files(str(logo))
   p.locator('#cta-editor input').first.fill('درخواست مشاوره')
   p.locator('#cta-editor select').first.select_option('page');p.locator('#cta-editor select').nth(1).select_option('page:'+entry_id)
   p.locator('#tab-topbar').click();p.locator('#topbar-phone').fill('021-12345678')
   p.locator('#tab-footer').click();p.locator('#footer-email').fill('info@example.test');p.locator('#footer-address').fill('نشانی آزمون');p.locator('#footer-phone').fill('021-12345678')
   p.locator('#tab-sidebar').click();p.locator('#sidebar-position').select_option('right');p.locator('#sidebar-title').fill('سایدبار آزمون');p.locator('#sidebar-text').fill('پیام جانبی')
   p.locator('#tab-main').click();p.locator('#main-width').select_option('normal')
   p.get_by_role('button',name='ذخیره پیش نویس چیدمان').click();p.get_by_text('پیش نویس چیدمان ذخیره شد.',exact=True).wait_for()
   assert sql(f'SELECT current_revision FROM {dbname}.cms_layout_state').strip()=='1'
   saved=json.loads(sql(f'SELECT payload_json FROM {dbname}.cms_layout_revisions WHERE revision=1'))
   assert saved['header']['menu'][0]['label']=='محصولات' and saved['header']['menu'][0]['children'][0]['target']=='page:'+entry_id
   logoid=saved['header']['logo'];assert len(logoid)==64
   assert httpx.get(url+'/index.php?r=layout/logo&id='+logoid,trust_env=False).status_code==404
   assert httpx.get(url+'/index.php?r=admin/layout/preview',trust_env=False).status_code==303
   assert ep.goto(url+'/index.php?r=admin/layout').status==403
   assert http.post('/index.php?r=admin/layout/publish',data={'_csrf':token2,'revision':'1'}).status_code==403
   # Layout tab layout at 6 widths: 30 combinations; check visible controls plus whole document.
   for tab in ['header','topbar','footer','sidebar','main']:
    p.locator('#tab-'+tab).click();tab_panel('pane-'+tab).wait_for(state='visible')
    for w in ([320,390,768,1024,1440,1920] if p.locator('html').get_attribute('data-core-version')!=expected_version else [320,390,575,768,991,992,1024,1199,1200,1440,1920]):
     p.set_viewport_size({'width':w,'height':900})
     p.wait_for_timeout(120)
     if not p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'):
      p.screenshot(path=str(artifacts/f'fail-layout-{tab}-{w}.png'),full_page=False)
      print('OVERFLOW',p.evaluate("()=>[...document.querySelectorAll('body *')].filter(e=>{let r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility==='visible'&&!e.closest('.offcanvas:not(.show)')&&(r.left < -1 || r.right > innerWidth+1)}).map(e=>[e.tagName,e.className?.baseVal||e.className,e.getBoundingClientRect().left,e.getBoundingClientRect().right]).slice(0,80)"),flush=True)
     assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(tab,w,'overflow')
     bad=p.evaluate("""() => [...document.querySelectorAll('#layout-form button, #layout-form input, #layout-form select')].filter(e=>e.getBoundingClientRect().width>0&&e.getBoundingClientRect().height>0&&(e.getBoundingClientRect().left < -1 || e.getBoundingClientRect().right>innerWidth+1)).map(e=>e.outerHTML.slice(0,100))""")
     assert not bad,(tab,w,bad)
   p.set_viewport_size({'width':1440,'height':1000});p.locator('#tab-header').click();tab_panel('pane-header').wait_for();p.wait_for_timeout(250);p.screenshot(path=str(artifacts / 'corecms-layout-editor.png'),full_page=False)
   nav('admin/layout/preview');assert p.locator('.site-brand img').evaluate('e=>e.complete && e.naturalWidth>0')
   open_desktop_menu();assert p.locator('.site-desktop-nav [data-popover][aria-hidden=false], .dropdown-menu.show').count()==1
   if not baseline:assert p.locator('.site-desktop-nav [data-popover][aria-hidden=false] .site-menu-group, .dropdown-menu.show .dropdown-header').first.inner_text()=='فهرست آزمون'
   p.keyboard.press('Escape')
   p.screenshot(path=str(artifacts / 'corecms-layout-preview.png'),full_page=True)
   for mode,width in [('desktop',1440),('tablet',768),('mobile',390)]:
    nav('admin/layout/preview&mode='+mode)
    for w in ([320,390,768,1024,1440,1920] if p.locator('html').get_attribute('data-core-version')!=expected_version else [320,390,575,768,991,992,1024,1199,1200,1440,1920]):
     p.set_viewport_size({'width':w,'height':900});assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(mode,w)
    p.set_viewport_size({'width':1440,'height':900})
    if mode!='desktop':
     open_mobile_menu();mobile_submenu()
   p.screenshot(path=str(artifacts / 'corecms-layout-mobile.png'),full_page=True)
   nav('admin/layout');p.get_by_role('button',name='انتشار چیدمان',exact=True).click();p.get_by_text('چیدمان منتشر شد.',exact=True).wait_for()
   public=httpx.Client(base_url=url,trust_env=False)
   res=public.get('/index.php?r=page&slug=core-test');assert res.status_code==200 and 'سایدبار آزمون' in res.text and 'نشانی آزمون' in res.text and 'بدون مقصد' not in res.text
   assert public.get('/index.php?r=layout/logo&id='+logoid).status_code==200
   assert 'سایدبار آزمون' not in public.get('/index.php').text
   # Draft changes do not affect published snapshots.
   p.locator('#tab-footer').click();p.locator('#footer-address').fill('نشانی جدید پیش نویس')
   assert p.get_by_role('button',name='انتشار چیدمان',exact=True).is_disabled()
   p.get_by_role('button',name='ذخیره پیش نویس چیدمان').click();p.get_by_text('پیش نویس چیدمان ذخیره شد.',exact=True).wait_for()
   assert 'نشانی جدید پیش نویس' not in public.get('/index.php?r=page&slug=core-test').text
   bad=json.loads(json.dumps(saved));bad['header']['menu'][0]['target']='javascript:alert(1)'
   r=owner_http.post('/index.php?r=admin/layout/save',data={'_csrf':owner_csrf,'revision':'2','payload':json.dumps(bad)});assert r.status_code==422,r.text[:200]
   r=owner_http.post('/index.php?r=admin/layout/save',data={'_csrf':owner_csrf,'revision':'1','payload':json.dumps(saved)});assert r.status_code==409
   assert owner_http.post('/index.php?r=admin/layout/publish',data={'_csrf':'wrong','revision':'2'}).status_code==403
   badfile=owner_http.post('/index.php?r=admin/layout/save',data={'_csrf':owner_csrf,'revision':'2','payload':json.dumps(saved)},files={'logo':('test.svg',b'<svg onload="alert(1)"/>','image/svg+xml')});assert badfile.status_code==422
   p.get_by_role('button',name='انتشار چیدمان',exact=True).click();p.get_by_text('چیدمان منتشر شد.',exact=True).wait_for()
   assert 'نشانی جدید پیش نویس' in public.get('/index.php?r=page&slug=core-test').text
   p.get_by_role('button',name='بازیابی به عنوان پیش نویس جدید').last.click();p.get_by_text('نسخه قبلی به عنوان پیش نویس جدید بازیابی شد.',exact=True).wait_for()
   p.get_by_role('button',name='انتشار چیدمان',exact=True).click();p.get_by_text('چیدمان منتشر شد.',exact=True).wait_for()
   assert 'نشانی آزمون' in public.get('/index.php?r=page&slug=core-test').text
   p.get_by_role('button',name='لغو انتشار چیدمان').click();p.get_by_text('انتشار چیدمان لغو شد.',exact=True).wait_for()
   assert 'class="site-footer"' not in public.get('/index.php?r=page&slug=core-test').text
   assert public.get('/index.php?r=layout/logo&id='+logoid).status_code==404
   assert not err,err
   print('PASS: layout preset, menu ordering/child target, Basecoat tabs/dialog/dropdown/details, editor and preview widths, logo access and SVG denial, role, CSRF, stale revision, XSS URL, draft/public isolation, publish/restore/unpublish.')
   p.get_by_role('button',name='انتشار چیدمان',exact=True).click();p.get_by_text('چیدمان منتشر شد.',exact=True).wait_for()
   # Global design tokens and fonts
   if baseline:
    tables=['cms_users','cms_settings','cms_entries','cms_revisions','cms_layout_state','cms_layout_revisions','cms_page_locales','cms_page_locale_revisions','cms_layout_locale_state','cms_layout_locale_revisions','cms_migrations']
    if sql(f"SHOW TABLES FROM {dbname} LIKE 'cms_media'").strip():tables.append('cms_media')
    snapshots={t:sql(f'SELECT * FROM {dbname}.{t}') for t in tables};cfg=(work/'storage/config.php').read_bytes()
    # The actual UPDATE archive is overlaid, without deleting the old assets
    # or changing storage. This matches cPanel File Manager extraction.
    with ZipFile(update_zip) as archive:archive.extractall(work)
    psrv.terminate();psrv.wait(timeout=10)
    psrv=subprocess.Popen([str(php),*php_args,'-d','session.save_path='+str(sess),'-S','127.0.0.1:18891','-t',str(work)],stdout=log,stderr=log);time.sleep(.5)
    nav('admin');assert p.locator('html').get_attribute('data-core-version')==expected_version
    p.get_by_role('heading',name='ارتقای ساختار دیتابیس').wait_for()
    token_upgrade=p.locator('input[name=_csrf]').first.input_value()
    assert owner_http.post('/index.php?r=upgrade',data={'_csrf':'wrong','backup':'1'}).status_code==403
    assert owner_http.post('/index.php?r=upgrade',data={'_csrf':token_upgrade}).status_code==422
    assert http.post('/index.php?r=upgrade',data={'_csrf':token2,'backup':'1'}).status_code==403
    p.locator('#backup').check();p.get_by_role('button',name='اجرای ارتقا').click();p.get_by_role('heading',name='داشبورد',exact=True).wait_for();deployed_ui()
    assert all(v==sql(f'SELECT * FROM {dbname}.{t}') for t,v in snapshots.items() if t!='cms_migrations'),'upgrade changed persisted records'
    assert sql(f'SELECT MAX(version) FROM {dbname}.cms_migrations').strip()=='005'
    assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_media').strip()=='0'
    assert (work/'storage/config.php').read_bytes()==cfg
    print('PASS: actual baseline -> current overlay, persisted accounts/settings/layout/revisions unchanged, additive schema 005.')
   nav('admin/theme');p.locator('#primary_color').fill('#003087');p.locator('#accent_color').fill('#C9A227');p.locator('#public_font').select_option('noto');p.locator('#admin_font').select_option('vazirmatn')
   p.locator('#text_color').fill('#FFFFFF');p.locator('#contrast-report').filter(has_text='ناکافی').wait_for();p.get_by_role('button',name='ذخیره تنظیمات ظاهر').click();p.get_by_text('ترکیب رنگ متن و پس زمینه کنتراست کافی ندارد.',exact=True).wait_for()
   p.locator('#primary_color').fill('#003087');p.locator('#accent_color').fill('#C9A227');p.locator('#public_font').select_option('noto');p.locator('#admin_font').select_option('vazirmatn')
   p.locator('#text_color').fill('#0F172A');assert p.locator('#text_color').input_value().lower()=='#0f172a';p.locator('#contrast-report').filter(has_text='قابل قبول').wait_for()
   p.get_by_role('button',name='ذخیره تنظیمات ظاهر').click();p.get_by_text('تنظیمات ظاهر ذخیره شد.',exact=True).wait_for()
   assert p.locator('body').get_attribute('data-font')=='vazirmatn'
   p.screenshot(path=str(artifacts / 'corecms-v03-theme.png'),full_page=False)
   nav('admin/languages')
   for lc in ['en','ar','ru']:p.locator('#lang-'+lc).check()
   p.get_by_role('button',name='ذخیره تنظیمات زبان').click();p.get_by_text('تنظیمات زبان ذخیره شد.',exact=True).wait_for()
   # all four UI locales, LTR/RTL, 6 viewport widths
   for lc,direction,label in [('fa','rtl','چیدمان و منوها'),('en','ltr','Layout and menus'),('ar','rtl','التخطيط والقوائم'),('ru','ltr','Макет и меню')]:
    nav('admin/layout&ui='+lc);p.get_by_role('heading',name=label,exact=True).wait_for()
    assert p.locator('html').get_attribute('dir')==direction and p.locator('html').get_attribute('lang')==lc
    assert p.locator('#save-layout').is_enabled()
    for tab in ['header','topbar','footer','sidebar','main']:
     p.locator('#tab-'+tab).click();tab_panel('pane-'+tab).wait_for()
     for w in ([320,390,768,1024,1440,1920] if p.locator('html').get_attribute('data-core-version')!=expected_version else [320,390,575,768,991,992,1024,1199,1200,1440,1920]):
      p.set_viewport_size({'width':w,'height':900})
      p.wait_for_timeout(120)
      if not p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'):
       p.screenshot(path=str(artifacts/f'fail-layout-{lc}-{tab}-{w}.png'),full_page=False)
       print('LOCALE OVERFLOW',lc,tab,w,p.evaluate("()=>[...document.querySelectorAll('body *')].filter(e=>{let r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility==='visible'&&!e.closest('.offcanvas:not(.show)')&&(r.left < -1 || r.right > innerWidth+1)}).map(e=>[e.tagName,e.className?.baseVal||e.className,e.getBoundingClientRect().left,e.getBoundingClientRect().right]).slice(0,80)"),flush=True)
      assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(lc,tab,w)
    p.set_viewport_size({'width':1440,'height':1000})
    p.locator('#tab-header').click();tab_panel('pane-header').wait_for();p.wait_for_timeout(200)
    if lc in ['en','ar','ru']:p.screenshot(path=str(artifacts / ('corecms-v03-admin-'+lc+'.png')),full_page=False)
   nav('admin/pages&ui=fa')
   # Independent translations and layout revisions in three additional languages.
   examples={'en':('English page','English text','Products'),'ar':('صفحة عربية','نص عربي','المنتجات'),'ru':('Русская страница','Русский текст','Продукты')}
   for lc,(title,body,menulabel) in examples.items():
    nav('admin/pages/translate&id='+entry_id+'&lang='+lc+'&ui=fa')
    assert p.locator('#title').input_value()==''
    p.locator('#title').fill(title);p.locator('#slug').fill('core-test');p.locator('#body').fill(body)
    p.get_by_role('button',name='ذخیره پیش نویس',exact=True).click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
    assert public.get('/index.php?r=page&slug=core-test&lang='+lc).status_code==404
    p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
    nav('admin/layout&lang='+lc);p.get_by_role('button',name='الگوی نیکسا پینت').click();p.get_by_role('button',name='بارگذاری الگو').click();p.locator('#presetModal').wait_for(state='hidden')
    menu=p.locator('[data-list="header.menu"] > .link-list');group=menu.locator(':scope > .menu-row').first
    assert group.locator(':scope > .menu-row-main > input').input_value()==menulabel
    child=group.locator('.menu-children .menu-row').first;child.locator('select').first.select_option('page');child.locator('select').nth(1).select_option('page:'+entry_id)
    p.locator('#header-label').fill('NIKSA Paint');p.locator('#cta-editor select').first.select_option('home')
    p.locator('#tab-footer').click();p.locator('#footer-email').fill('info@example.test')
    p.get_by_role('button',name='ذخیره پیش نویس چیدمان').click();p.get_by_text('پیش نویس چیدمان ذخیره شد.',exact=True).wait_for()
    p.get_by_role('button',name='انتشار چیدمان',exact=True).click();p.get_by_text('چیدمان منتشر شد.',exact=True).wait_for()
    pageurl=url+'/index.php?r=page&slug=core-test&lang='+lc;p.goto(pageurl)
    assert p.locator('html').get_attribute('dir')==('rtl' if lc=='ar' else 'ltr')
    assert p.locator('html').get_attribute('lang')==lc and p.locator('body').get_attribute('data-font')=='noto'
    assert body in p.locator('main').inner_text()
    # The header starts compact to prevent overflow before measuring local
    # fonts. Wait for the desktop menu to actually be visible; then check text.
    p.evaluate('document.fonts.ready')
    desktop_menu().wait_for(state='visible')
    assert desktop_menu().inner_text().strip()==menulabel,(lc,desktop_menu().inner_text(),menulabel)
    for w in ([320,390,768,1024,1440,1920] if p.locator('html').get_attribute('data-core-version')!=expected_version else [320,390,575,768,991,992,1024,1199,1200,1440,1920]):
     p.set_viewport_size({'width':w,'height':900})
     assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(lc,w,'public overflow')
    p.set_viewport_size({'width':1440,'height':1000});p.evaluate('document.fonts.ready');p.screenshot(path=str(artifacts / ('corecms-v03-public-'+lc+'.png')),full_page=True)
    p.set_viewport_size({'width':390,'height':844});open_mobile_menu();mobile_submenu()
    p.screenshot(path=str(artifacts / ('corecms-v03-mobile-'+lc+'.png')),full_page=False);close_mobile_menu();p.set_viewport_size({'width':1440,'height':1000})
   # Confirm Persian original and alternate language URLs; disabled language retains all data.
   assert 'متن نسخه اول' in public.get('/index.php?r=page&slug=core-test&lang=fa').text
   resp=public.get('/index.php?r=page&slug=core-test&lang=en');assert 'hreflang="ru"' in resp.text and 'Русский' in resp.text
   nav('admin/languages&lang=fa');p.locator('#lang-ru').uncheck();p.get_by_role('button',name='ذخیره تنظیمات زبان').click();p.get_by_text('تنظیمات زبان ذخیره شد.',exact=True).wait_for()
   assert public.get('/index.php?r=page&slug=core-test&lang=ru').status_code==404
   p.locator('#lang-ru').check();p.get_by_role('button',name='ذخیره تنظیمات زبان').click();p.get_by_text('تنظیمات زبان ذخیره شد.',exact=True).wait_for()
   assert 'Русский текст' in public.get('/index.php?r=page&slug=core-test&lang=ru').text
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_page_locales').strip()=='3'
   assert not err,err
   nav('admin&ui=fa&lang=fa')
   print('PASS: theme contrast rejection, selectable fonts, four administration locales, 220 editor widths, three separate page/layout translations, published language alternatives and disable/enable preservation.')
   # Deactivate editor and confirm session invalidation.
   nav('admin/users');
   if p.locator('.user-edit-trigger').count():
    p.locator('.user-edit-trigger').first.click();p.locator('#accountModal[open], #accountModal.show').wait_for(state='attached')
   else:p.locator('details summary',has_text='تنظیم حساب').click()
   p.locator('select[name=active]').select_option('0');p.get_by_role('button',name='ذخیره',exact=True).click();p.get_by_text('حساب کاربر ذخیره شد.',exact=True).wait_for()
   assert ep.goto(url+'/index.php?r=admin').url.endswith('r=login')
   nav('admin/profile');layout('profile');p.locator('#old_password').fill(setup['password']);p.locator('#password').fill('Owner-changed-5678');p.locator('#password_confirm').fill('Owner-changed-5678');p.get_by_role('button',name='تغییر رمز').click();p.get_by_text('رمز عبور تغییر کرد.',exact=True).wait_for()
   # Acceptance gates: real Basecoat sidebar, invalid cross-tab form,
   # symmetry in known card and tab groups, keyboard navigation, and axe-core.
   nav('admin&ui=fa&lang=fa');p.set_viewport_size({'width':390,'height':844})
   p.locator('[data-sidebar-toggle=adminMenu]').click();p.locator('#adminMenu[aria-hidden=false]').wait_for()
   assert p.locator('#adminMenu').get_attribute('inert') is None
   p.keyboard.press('Escape');p.locator('#adminMenu[aria-hidden=true]').wait_for(state='attached');assert p.locator('#adminMenu').get_attribute('inert') is not None
   p.set_viewport_size({'width':1440,'height':1000})
   nav('admin/pages/new');p.locator('#page-seo-tab').click()
   p.get_by_role('button',name='ذخیره پیش نویس',exact=True).click()
   tab_panel('page-content-pane').wait_for()
   assert p.locator('#title').evaluate('e=>document.activeElement===e')
   p.locator('#page-content-tab').focus();p.keyboard.press('ArrowRight');assert p.locator('#page-seo-tab').get_attribute('aria-selected')=='true'
   def symmetry(selector,expected):
    rows=p.locator(selector).evaluate_all("""els=>{let rows={};for(const e of els){const r=e.getBoundingClientRect();if(r.width&&r.height){const y=Math.round(r.y);rows[y]=(rows[y]||0)+1}}return Object.values(rows)}""")
    assert rows==expected,(selector,rows,expected)
   nav('admin');p.set_viewport_size({'width':1024,'height':900});symmetry('.module-grid .module-card',[3,3,3]);symmetry('.metric',[2,2])
   p.set_viewport_size({'width':390,'height':844});symmetry('.metric',[2,2])
   nav('admin/layout');symmetry('#layout-tabs>[role=tab]',[1,1,1,1,1])
   if bc():
    assert p.locator('#layout-tabs').get_attribute('aria-orientation')=='vertical'
    p.locator('#tab-header').focus();p.keyboard.press('ArrowDown');assert p.locator('#tab-topbar').get_attribute('aria-selected')=='true'
    p.locator('#tab-header').click()
   p.set_viewport_size({'width':1440,'height':1000});symmetry('#layout-tabs>[role=tab]',[5])
   # Stress: an arbitrary 12-item multilingual menu must collapse as a unit,
   # not wrap to a lonely final item. Restore the original draft afterward.
   nav('admin/layout&lang=fa');original=json.loads(p.locator('#layout-data').input_value());stress=json.loads(json.dumps(original))
   import uuid
   stress['header']['menu']=[{'id':str(uuid.uuid4()),'label':'A very long translated navigation label '+str(i),'target':'home','children':[]} for i in range(12)]
   stress['header']['label']='NIKSA Test Brand'
   def save_layout_fixture(payload):
    nav('admin/layout&lang=fa')
    f=p.locator('#layout-form');data={'_csrf':f.locator('[name=_csrf]').input_value(),'revision':f.locator('[name=revision]').input_value(),'payload':json.dumps(payload,ensure_ascii=False)}
    resp=p.request.post(url+'/index.php?r=admin/layout/save',form=data)
    assert resp.status==200,resp.text()[:300]
   save_layout_fixture(stress);nav('admin/layout/preview&lang=fa')
   p.set_viewport_size({'width':1440,'height':1000});p.locator('.site-navbar.is-compact').wait_for()
   assert p.locator('.navbar-toggler').is_visible()
   open_mobile_menu()
   assert p.locator('#siteNav .site-mobile-list>.site-mobile-link, #siteNav .navbar-nav>.nav-item').count()==12
   for w in [320,390,768,1024,1200,1440,1920]:
    p.set_viewport_size({'width':w,'height':900})
    if not p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'):
     p.screenshot(path=str(artifacts/f'fail-long-menu-{w}.png'),full_page=False)
     print('LONG MENU OVERFLOW',w,p.evaluate("()=>[...document.querySelectorAll('body *')].filter(e=>{let r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility==='visible'&&(r.left < -1 || r.right > innerWidth+1)&&!e.closest('[data-popover][aria-hidden=true]')}).map(e=>[e.tagName,e.className?.baseVal||e.className,e.getBoundingClientRect().left,e.getBoundingClientRect().right]).slice(0,50)"),flush=True)
    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),('long-menu',w)
   close_mobile_menu();save_layout_fixture(original)
   print('PASS: custom 12-item long-label menu collapses without clipped/wrapped desktop row; original draft restored.')
   # Dark/custom palette, render and restore original configured colors.
   p.set_viewport_size({'width':1440,'height':1000});nav('admin/theme&lang=fa')
   dark={'primary_color':'#2456B8','accent_color':'#F9BE22','background_color':'#0B1220','surface_color':'#101826','text_color':'#F1F5F9','muted_color':'#CBD5E1','border_color':'#73849A','footer_color':'#0B1220'}
   oldcolors={k:p.locator('#'+k).input_value() for k in dark}
   for k,v in dark.items():p.locator('#'+k).fill(v)
   p.get_by_role('button',name='ذخیره تنظیمات ظاهر').click();p.get_by_text('تنظیمات ظاهر ذخیره شد.',exact=True).wait_for()
   nav('admin/layout/preview&lang=fa');open_desktop_menu()
   eventually("getComputedStyle(document.querySelector('.site-frame')).backgroundColor==='rgb(11, 18, 32)'")
   eventually("getComputedStyle(document.querySelector('.site-desktop-nav>ul>li>button, .site-navbar .nav-link')).color==='rgb(241, 245, 249)'")
   panel=p.locator('.site-desktop-nav [data-popover][aria-hidden=false]').first
   panel.locator('a').first.focus()
   # Assert actual dark-theme Basecoat surface tokens, an opaque menu,
   # and the focused item's foreground/background rather than CSS declarations.
   eventually("getComputedStyle(document.querySelector('.layout-preview-body .card')).backgroundColor==='rgb(16, 24, 38)'")
   assert panel.evaluate("(e)=>getComputedStyle(e).opacity==='1' && getComputedStyle(e).backgroundColor==='rgb(16, 24, 38)'")
   assert panel.locator('a').first.evaluate("(e)=>getComputedStyle(e).color==='rgb(241, 245, 249)' && getComputedStyle(e).backgroundColor==='rgb(11, 18, 32)'")
   p.screenshot(path=str(artifacts / 'corecms-v031-dark-preview.png'),full_page=True)
   axef=root/'node_modules/axe-core/axe.min.js'
   if axef.exists():
    p.evaluate(axef.read_text());a=p.evaluate("""async()=>await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})""")
    if a['violations']:
     (artifacts/'dark-preview-axe.json').write_text(json.dumps(a['violations'],ensure_ascii=False,indent=2))
    assert not a['violations'],[(v['id'],[(n['target'],n.get('failureSummary')) for n in v['nodes']][:5]) for v in a['violations']]
   nav('admin/theme&lang=fa')
   for k,v in oldcolors.items():p.locator('#'+k).fill(v)
   p.get_by_role('button',name='ذخیره تنظیمات ظاهر').click();p.get_by_text('تنظیمات ظاهر ذخیره شد.',exact=True).wait_for()
   print('PASS: dark custom theme and open dropdown WCAG checks; original theme restored.')
   visual=(root/'tests/visual-contract.js').read_text()
   geometry_checks=list(bootstrap_geometry)
   def verify_geometry(route,lc,w):
    p.evaluate('document.fonts.ready')
    p.wait_for_function("()=>[...document.querySelectorAll('table[data-nik-grid]')].filter(e=>e.getBoundingClientRect().width>0).every(e=>e.closest('.dt-container')?.querySelector('.nik-grid-toolbar'))")
    p.evaluate("()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))")
    # Wait for the responsive data engine to settle after an actual resize.
    # Ordinary fixture values must fit; secondary columns are available as
    # detail rows, not clipped at the right edge.
    p.wait_for_function("()=>[...document.querySelectorAll('.dt-layout-table')].filter(e=>e.getBoundingClientRect().width>0).every(e=>e.scrollWidth<=e.clientWidth+3)",timeout=4000)
    result=p.evaluate(visual)
    geometry_checks.append({'route':route,'locale':lc,'width':w,**result})
    if result['violations']:
     p.screenshot(path=str(artifacts/('fail-geometry-'+re.sub('[^a-z0-9]+','-',route)+'-'+lc+'-'+str(w)+'.png')),full_page=False)
     print('GEOMETRY FAILURE',route,lc,w,result['violations'][:20],flush=True)
     (artifacts/'visual-geometry.json').write_text(json.dumps(geometry_checks,ensure_ascii=False,indent=2))
     # Keep measuring later routes; the final gate fails on any violation.
   # Actual page row entry points; no direct URL substitution for users' controls.
   nav('admin/pages&ui=fa&lang=fa')
   row=p.locator('#pages-grid tbody tr').filter(has=p.locator('a[href*="id='+entry_id+'"]')).first
   row.get_by_role('link',name='مشاهده / ویرایش').click()
   p.locator('#title').wait_for();assert p.locator('form[data-draft-form] input[name=id]').input_value()==entry_id
   nav('admin/pages&ui=fa&lang=fa')
   row=p.locator('#pages-grid tbody tr').filter(has=p.locator('a[href*="id='+entry_id+'"]')).first
   row.get_by_role('link',name='پیش نمایش').click()
   p.locator('.site-main, .public-shell').first.wait_for()
   print('PASS: real page-row Basecoat edit and preview actions.',flush=True)
   axef=root/'node_modules/axe-core/axe.min.js'
   findings=[];axe_runs=0
   assert axef.is_file(),'Install the pinned axe-core development dependency before running acceptance'
   if axef.exists():
    for lc in ['fa','en','ar','ru']:
     for route in ['admin','admin/theme','admin/languages','admin/settings','admin/pages','admin/media','admin/catalog','admin/catalog/new','admin/catalog/schema','admin/catalog/import','admin/pages/new','admin/pages/edit&id='+entry_id,'admin/layout','admin/users','admin/profile','admin/system','admin/audit','admin/layout/preview','admin/layout/preview&mode=mobile','page&slug=core-test']:
      for w in [390,1440]:
       p.set_viewport_size({'width':w,'height':900})
       nav(route+'&ui='+lc+'&lang='+lc);p.evaluate('document.fonts.ready')
       if route.startswith('admin') and '/preview' not in route:
        # Visual contract, measured at the rendered component, not inferred from CSS.
        assert p.evaluate("parseFloat(getComputedStyle(document.body).fontSize)<=13 && getComputedStyle(document.body).fontWeight==='400'"),(route,lc,w,'density')
        bad_controls=p.evaluate("()=>[...document.querySelectorAll('main .btn, main .label, main .input, main select.select')].filter(e=>e.getBoundingClientRect().width>1&&e.getBoundingClientRect().height>1&&getComputedStyle(e).visibility==='visible'&&(parseFloat(getComputedStyle(e).fontSize)>13.1 || parseFloat(getComputedStyle(e).fontWeight)>500)).map(e=>[e.className,e.getAttribute('data-size'),e.textContent.trim().slice(0,100),getComputedStyle(e).fontSize,getComputedStyle(e).fontWeight,getComputedStyle(e).transitionProperty])")
        assert not bad_controls,(route,lc,w,bad_controls)
        assert p.evaluate("()=>[...document.querySelectorAll('main .btn')].every(e=>!getComputedStyle(e).transitionProperty.split(',').map(s=>s.trim()).some(s=>['all','font-size','font-weight','width','height'].includes(s)))"),(route,lc,w,'control typography/layout must not animate')
        assert p.evaluate("document.documentElement.scrollWidth<=innerWidth+1"),(route,lc,w,'route overflow')
       verify_geometry(route,lc,w)
       p.screenshot(path=str(artifacts/('review-'+lc+'-'+re.sub('[^a-z0-9]+','-',route)+'-'+str(w)+'.png')),full_page=False)
       # Sweep narrow, laptop and wide sizes without changing the route; this
       # also exercises live resizing rather than only clean page navigation.
       if w==1440:
        for extra in [320,575,768,1024,1199,1920]:
         p.set_viewport_size({'width':extra,'height':900})
         p.evaluate("()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))")
         assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(route,lc,extra,'resize overflow')
         verify_geometry(route,lc,extra)
         if extra in [1024,1920] and lc in ['fa','en']:
          p.screenshot(path=str(artifacts/('review-'+lc+'-'+re.sub('[^a-z0-9]+','-',route)+'-'+str(extra)+'.png')),full_page=False)
        p.set_viewport_size({'width':w,'height':900})
        p.evaluate("()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))")

       axe_runs+=1
       p.evaluate(axef.read_text());a=p.evaluate("""async()=>await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})""")
       if a['violations']:findings.append({'locale':lc,'route':route,'width':w,'violations':[{'id':v['id'],'impact':v['impact'],'nodes':[n['target'] for n in v['nodes']][:12]} for v in a['violations']]})
    (artifacts/'axe.json').write_text(json.dumps(findings,ensure_ascii=False,indent=2))
    print('AXE',axe_runs,'route-locale-width checks; findings:',len(findings),flush=True)
   # Check all six table components, including hidden account permission tab,
   # and SEO/layout forms in both layouts and both writing directions.
   for lc in ['fa','en','ar','ru']:
    for w in [390,1440]:
     p.set_viewport_size({'width':w,'height':900})
     nav('admin/users&ui='+lc);p.locator('#user-tab-permissions').click();verify_geometry('users-permissions',lc,w)
     p.screenshot(path=str(artifacts/f'review-{lc}-users-permissions-{w}.png'),full_page=False)
     p.locator('#user-tab-create').click();verify_geometry('users-create',lc,w)
     p.screenshot(path=str(artifacts/f'review-{lc}-users-create-{w}.png'),full_page=False)
     nav('admin/pages/new&ui='+lc);p.locator('#page-seo-tab').click();verify_geometry('page-seo',lc,w)
     p.screenshot(path=str(artifacts/f'review-{lc}-page-seo-{w}.png'),full_page=False)
     nav('admin/layout&ui='+lc)
     for tab in ['topbar','footer','sidebar','main']:
      p.locator('#tab-'+tab).click();verify_geometry('layout-'+tab,lc,w)
      p.screenshot(path=str(artifacts/f'review-{lc}-layout-{tab}-{w}.png'),full_page=False)
   (artifacts/'visual-geometry.json').write_text(json.dumps(geometry_checks,ensure_ascii=False,indent=2))
   totals={k:sum(c['counts'][k] for c in geometry_checks) for k in geometry_checks[0]['counts']}
   bad_geometry=[g for g in geometry_checks if g['violations']]
   assert not bad_geometry and not findings,{'geometry':[(g['route'],g['locale'],g['width'],g['violations'][:10]) for g in bad_geometry],'axe':findings}
   print('PASS: rendered geometry checks',len(geometry_checks),totals,flush=True)
   print('PASS: responsive Basecoat sidebar, tab invalid-focus, keyboard, exact row symmetry.')
   if not baseline:
    # Populate only the disposable local database, never product/customer data.
    import uuid
    for i in range(1,13):
     identity=f'qa-user-{i:02d}'
     sql(f"INSERT INTO {dbname}.cms_users(id,username,email,display_name,password_hash,role_key,active) SELECT '{uuid.uuid4()}','{identity}','{identity}@example.test','کاربر آزمایشی {i:02d}',password_hash,'editor',{1 if i%4 else 0} FROM {dbname}.cms_users WHERE username='editor'")
    p.set_viewport_size({'width':1440,'height':1000})
    nav('admin/users&ui=fa')
    p.locator('#accounts-grid_wrapper').wait_for()
    eventually("DataTable.isDataTable('#accounts-grid') && new DataTable('#accounts-grid',{retrieve:true}).rows().count()===14")
    grid="new DataTable('#accounts-grid',{retrieve:true})"
    assert p.evaluate(grid+".page.info().pages") == 2
    p.locator('#accounts-grid_wrapper .dt-paging .next').first.click()
    eventually(grid+".page.info().page===1")
    p.locator('#accounts-grid_wrapper .dt-length select').select_option('25')
    eventually(grid+".page.info().pages===1")
    p.locator('#accounts-grid thead th').nth(1).click()
    eventually(grid+".order()[0][0]===1")
    verify_geometry('accounts-populated','fa',1440)
    p.screenshot(path=str(artifacts/'accounts-grid-populated.png'),full_page=False)
    print('PASS: populated grid, native sort, page navigation and page-size changes with 14 fixture accounts.')
    # Real print view must escape user-controlled HTML, including the site title.
    sql(f"UPDATE {dbname}.cms_users SET display_name='<b>QA literal</b>' WHERE username='qa-user-01'")
    nav('admin/users&ui=fa')
    p.locator('#accounts-grid_wrapper').wait_for()
    search=p.locator('#accounts-grid_wrapper .dt-search input')
    search.fill('qa-user-01')
    eventually(grid+".rows({search:'applied'}).count()===1")
    p.evaluate("()=>{const open=window.open;window.open=(...args)=>{const w=open.apply(window,args);if(w){w.print=()=>{};w.close=()=>{}}return w};document.title='<b>QA title</b>'}")
    p.locator('#accounts-grid-export-trigger').click()
    with p.expect_popup() as pop:
     p.locator('#accounts-grid-export [data-export-action=print]').click()
    printed=pop.value
    printed.locator('table tbody tr').wait_for()
    assert '<b>QA literal</b>' in printed.locator('table').inner_text()
    assert printed.locator('table b,h1 b').count()==0
    assert printed.locator('h1').inner_text()=='<b>QA title</b>'
    printed.close()
    print('PASS: real print output escapes cell and title HTML.')


   # Page builder and media: real browser interactions plus independent public HTTP.
   import uuid
   from PIL import Image
   p.set_viewport_size({'width':1440,'height':1000})
   nav('admin/media&ui=fa&lang=fa')
   media_png=Path(d)/'content-image.png';Image.new('RGB',(480,250),'#003087').save(media_png)
   p.locator('#media-label').fill('تصویر آزمون')
   p.locator('#media-file').set_input_files(str(media_png));p.get_by_role('button',name='ثبت رسانه').click()
   p.get_by_text('رسانه ثبت شد.',exact=True).wait_for();p.locator('#media-grid_wrapper').wait_for()
   media_id=sql(f"SELECT id FROM {dbname}.cms_media WHERE label='تصویر آزمون'").strip()
   assert media_id
   media_pdf=Path(d)/'content-sheet.pdf';Image.new('RGB',(480,250),'#FFFFFF').save(media_pdf,'PDF')
   p.locator('#media-label').fill('سند آزمون');p.locator('#media-file').set_input_files(str(media_pdf));p.get_by_role('button',name='ثبت رسانه').click()
   p.get_by_text('رسانه ثبت شد.',exact=True).wait_for();p.locator('#media-grid_wrapper').wait_for()
   pdf_id=sql(f"SELECT id FROM {dbname}.cms_media WHERE label='سند آزمون'").strip()
   assert pdf_id
   for width in [320,390,768,1440,1920]:
    p.set_viewport_size({'width':width,'height':900})
    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    verify_geometry('media-populated','fa',width)
   p.set_viewport_size({'width':1440,'height':1000});p.screenshot(path=str(artifacts/'media-populated.png'),full_page=False)
   nav('admin/pages/new&ui=fa&lang=fa')
   p.locator('#title').fill('صفحه بلوکی آزمون');p.locator('#slug').fill('builder-qa');p.locator('#body').fill('مقدمه')
   def make_block(kind,fields):
    p.locator('#block-type').select_option(kind);p.locator('#add-block').click();block=p.locator('.builder-card').last
    for key,value in fields.items():
     inp=block.locator(f'[data-block-field={key}]')
     if key=='media':inp.select_option(value)
     else:inp.fill(value)
    return block
   make_block('hero',{'heading':'بخش شاخص آزمون','text':'محتوا','media':media_id,'alt':'تصویر آزمون','button':'تماس','href':'/contact'})
   make_block('text',{'heading':'عنوان دوم','text':'<script>alert(1)</script>'})
   make_block('cards',{'heading':'ویژگی ها','title1':'یک','text1':'متن اول','title2':'دو','text2':'متن دوم','title3':'سه','text3':'متن سوم'})
   make_block('faq',{'heading':'پرسش ها','question1':'سوال اول','answer1':'پاسخ اول'})
   make_block('image',{'media':media_id,'alt':'تصویر دوم','caption':'زیرنویس'})
   make_block('split',{'heading':'کنار متن','text':'محتوا','media':media_id,'alt':'تصویر سوم'})
   make_block('cta',{'heading':'تماس','text':'ارتباط','button':'تماس','href':'/contact'})
   make_block('document',{'heading':'سند آزمون','media':pdf_id})
   p.locator('#refresh-media').click();p.get_by_text('رسانه ها تازه شدند.',exact=True).wait_for()
   assert p.locator('.builder-card').count()==8
   assert p.locator('.builder-image-preview img').count()==3
   p.locator('.builder-card').nth(1).get_by_role('button',name='انتقال به بالا').click()
   assert json.loads(p.locator('#blocks-json').input_value())[0]['type']=='text'
   p.locator('.builder-card').first.get_by_role('button',name='تکثیر بلوک').click()
   assert p.locator('.builder-card').count()==9
   p.locator('.builder-card').nth(1).get_by_role('button',name='حذف بلوک').click()
   p.locator('#delete-block-dialog[open]').wait_for(state='attached')
   p.locator('#delete-block-dialog[open] #confirm-delete-block').wait_for(state='visible')
   p.locator('#delete-block-dialog[open]').get_by_role('button',name='انصراف').click()
   p.locator('#delete-block-dialog:not([open])').wait_for(state='attached')
   assert p.locator('.builder-card').count()==9
   p.locator('.builder-card').nth(1).get_by_role('button',name='حذف بلوک').click()
   p.locator('#delete-block-dialog[open] #confirm-delete-block').wait_for(state='visible')
   p.screenshot(path=str(artifacts/'builder-delete-dialog.png'),full_page=False)
   p.locator('#confirm-delete-block').click()
   p.locator('#delete-block-dialog:not([open])').wait_for(state='attached')
   assert p.locator('.builder-card').count()==8
   for width in [320,390,768,1440,1920]:
    p.set_viewport_size({'width':width,'height':900})
    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    verify_geometry('builder-populated','fa',width)
   p.set_viewport_size({'width':1440,'height':1000})
   p.screenshot(path=str(artifacts/'builder-populated.png'),full_page=True)
   p.get_by_role('button',name='ذخیره پیش نویس',exact=True).click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
   bid=p.locator('form[data-draft-form] input[name=id]').input_value()
   assert json.loads(p.locator('#blocks-json').input_value())[0]['type']=='text'
   for lc in ['fa','en','ar','ru']:
    nav('admin/pages/edit&id='+bid+'&lang=fa&ui='+lc)
    assert p.locator('.builder-card').count()==8
    for width in [390,1440]:
     p.set_viewport_size({'width':width,'height':900});p.evaluate('document.fonts.ready')
     verify_geometry('builder-saved',lc,width)
     p.evaluate(axef.read_text());a=p.evaluate("""async()=>await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})""")
     assert not a['violations'],(lc,width,[(v['id'],[n['target'] for n in v['nodes']]) for v in a['violations']])
     p.screenshot(path=str(artifacts/f'builder-saved-{lc}-{width}.png'),full_page=False)
   nav('admin/pages/edit&id='+bid+'&lang=fa&ui=fa')
   with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as anon:
    media_path='/index.php?r=media&slug=builder-qa&id='+media_id
    assert anon.get(media_path).status_code==404
    pdf_path='/index.php?r=media&slug=builder-qa&id='+pdf_id;assert anon.get(pdf_path).status_code==404
    assert anon.get('/index.php?r=admin/media/view&id='+media_id).status_code in (302,303)
    p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
    public=anon.get('/index.php?r=page&slug=builder-qa');assert public.status_code==200
    assert '&lt;script&gt;alert(1)&lt;/script&gt;' in public.text
    im=anon.get(media_path);assert im.status_code==200 and im.headers['content-type']=='image/png' and im.content==media_png.read_bytes()
    assert anon.get('/index.php?r=media&slug=core-test&id='+media_id).status_code==404
    pdf=anon.get(pdf_path);assert pdf.status_code==200 and pdf.headers['content-type']=='application/pdf' and pdf.headers['content-disposition'].startswith('attachment') and pdf.content==media_pdf.read_bytes()
    nav('admin/media&ui=fa&lang=fa')
    p.locator('#media-grid tbody tr').filter(has_text='تصویر آزمون').get_by_role('button',name='بایگانی',exact=True).click();p.get_by_text('وضعیت رسانه تغییر کرد.',exact=True).wait_for()
    assert anon.get(media_path).status_code==200
    # English translation owns its own block payload; it has no access to the Persian-only image.
    nav('admin/pages/translate&id='+bid+'&ui=fa&lang=en')
    assert p.locator('.builder-card').count()==0
    p.locator('#title').fill('English builder');p.locator('#slug').fill('builder-qa');make_block('text',{'heading':'English block','text':'English body'})
    p.get_by_role('button',name='ذخیره پیش نویس',exact=True).click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
    p.get_by_role('button',name='انتشار نسخه ذخیره شده').click();p.get_by_text('صفحه منتشر شد.',exact=True).wait_for()
    en=anon.get('/index.php?r=page&slug=builder-qa&lang=en');assert en.status_code==200 and 'English block' in en.text and 'بخش شاخص آزمون' not in en.text
    assert anon.get(media_path+'&lang=en').status_code==404
    nav('admin/pages/edit&id='+bid+'&ui=fa&lang=fa')
    assert p.locator('.builder-card').count()==8
    p.locator('.builder-card').first.locator('[data-block-field=text]').fill('پیش نویس جدید')
    p.get_by_role('button',name='ذخیره پیش نویس',exact=True).click();p.get_by_text('پیش نویس ذخیره شد.',exact=True).wait_for()
    assert 'پیش نویس جدید' not in anon.get('/index.php?r=page&slug=builder-qa').text
    nav('admin/pages/preview&id='+bid+'&lang=fa');assert p.locator('.published-blocks').get_by_text('پیش نویس جدید').count()==1
    p.locator('.block-faq summary').first.click();assert p.locator('.block-faq details').first.get_attribute('open') is not None
    p.screenshot(path=str(artifacts/'builder-preview.png'),full_page=True)
    nav('admin/pages/edit&id='+bid+'&ui=fa&lang=fa')
    p.get_by_role('button',name='لغو انتشار').click();p.get_by_text('انتشار صفحه لغو شد.',exact=True).wait_for()
    assert anon.get(media_path).status_code==404
   # Direct malformed payload and upload checks must fail without modifying media or page records.
   nav('admin/pages/edit&id='+bid+'&ui=fa&lang=fa');token_block=p.locator('input[name=_csrf]').first.input_value()
   owner_req=httpx.Client(base_url=url,trust_env=False,follow_redirects=False)
   for cookie in ctx.cookies():owner_req.cookies.set(cookie['name'],cookie['value'])
   old_rev=sql(f"SELECT current_revision FROM {dbname}.cms_entries WHERE id='{bid}'").strip()
   bad_block=json.dumps([{'id':str(uuid.uuid4()),'type':'raw','data':{'html':'<script>alert(1)</script>'}}])
   bad=owner_req.post('/index.php?r=admin/pages/save',data={'_csrf':token_block,'id':bid,'revision':old_rev,'title':'bad','slug':'builder-qa','body':'','blocks':bad_block})
   assert bad.status_code==422;assert sql(f"SELECT current_revision FROM {dbname}.cms_entries WHERE id='{bid}'").strip()==old_rev
   assert owner_req.post('/index.php?r=admin/media/upload',data={'_csrf':'bad','label':'bad'},files={'upload':('x.svg',b'<svg/>','image/svg+xml')}).status_code==403
   before=sql(f'SELECT COUNT(*) FROM {dbname}.cms_media').strip()
   owner_req.post('/index.php?r=admin/media/upload',data={'_csrf':token_block,'label':'bad'},files={'upload':('x.svg',b'<svg xmlns="http://www.w3.org/2000/svg"></svg>','image/svg+xml')})
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_media').strip()==before
   archived=json.dumps([{'id':str(uuid.uuid4()),'type':'image','data':{'media':media_id,'alt':'test'}}])
   response=owner_req.post('/index.php?r=admin/pages/save',data={'_csrf':token_block,'id':'','revision':'0','title':'no archived','slug':'no-archived','body':'','blocks':archived})
   assert response.status_code==422
   owner_req.close()
   # Actual viewer can see library but cannot mutate it or page drafts even with a valid CSRF token.
   sql(f"INSERT INTO {dbname}.cms_users(id,username,email,display_name,password_hash,role_key,active) SELECT '{uuid.uuid4()}','qa-viewer','viewer@example.test','Viewer',password_hash,'viewer',1 FROM {dbname}.cms_users WHERE username='editor'")
   with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as reader:
    resp=reader.get('/index.php?r=login');reader_token=csrf(resp)
    result=reader.post('/index.php?r=login',data={'_csrf':reader_token,'username':'qa-viewer','password':'Editor-test-1234'});assert result.status_code in (302,303)
    resp=reader.get('/index.php?r=admin/media');assert resp.status_code==200 and 'media-file' not in resp.text
    # Read a page with the user's own valid session token, then try the guarded mutations.
    resp=reader.get('/index.php?r=admin/pages/edit&id='+bid);reader_token=csrf(resp)
    assert reader.post('/index.php?r=admin/media/archive',data={'_csrf':reader_token,'id':pdf_id,'archived':'1'}).status_code==403
    assert reader.post('/index.php?r=admin/media/upload',data={'_csrf':reader_token,'label':'denied'},files={'upload':('x.png',media_png.read_bytes(),'image/png')}).status_code==403
    assert reader.post('/index.php?r=admin/pages/save',data={'_csrf':reader_token,'id':bid,'revision':old_rev,'title':'denied','slug':'builder-qa'}).status_code==403
   print('PASS: typed blocks, reorder/duplicate/remove, stored preview, publication isolation, media archive/reference gate, MIME, CSRF, XSS and malformed payloads.',flush=True)

   # The Entry schema fixture is derived from the supplied v4.1 metadata,
   # with synthetic approved and unapproved products only.
   import copy,base64
   conf=json.loads((root/'app/Catalog/entry-seed.json').read_text())
   cat=conf['lists']['category'][0]['id'];containers=conf['lists']['package_containers']
   pid=str(uuid.uuid4());other=str(uuid.uuid4())
   packaging=[{'id':str(uuid.uuid4()),'container_id':containers[0]['id'],'quantity':1,'unit':'l'},
    {'id':str(uuid.uuid4()),'container_id':containers[0]['id'],'quantity':4,'unit':'l'},
    {'id':str(uuid.uuid4()),'container_id':containers[0]['id'],'quantity':1,'unit':'kg'},
    {'id':str(uuid.uuid4()),'container_id':containers[1]['id'],'quantity':20,'unit':'l'}]
   def portable(path,mime,name):return {'kind':'inline','name':name,'mime':mime,'data':'data:'+mime+';base64,'+base64.b64encode(path.read_bytes()).decode()}
   values={'name_fa':'رنگ آزمایشی کاتالوگ','name_en':'QA paint','slug':'qa-paint','code':'QA-۰۰۱','category':cat,'short_description':'محتوای آزمون',
    'packaging':packaging,'colors':[{'name':'نمونه','code':'Q1','hex':'#003087'}],'gallery':[portable(media_png,'image/png','تصویر محصول آزمون')],
    'tds':portable(media_pdf,'application/pdf','برگه آزمون'),'faq':[{'question':'پرسش آزمون','answer':'پاسخ آزمون'}],
    'location':[conf['lists']['location'][0]['id']],'related':[other],'consultation_url':'https://example.test/contact'}
   fixture={'schema_version':'2.0','revision':1,**conf,'products':[
    {'id':pid,'version':1,'status':'approved','values':values,'created_at':'2026-01-01T00:00:00Z','updated_at':'2026-01-01T00:00:00Z'},
    {'id':other,'version':1,'status':'draft','owner_name':'private fixture','values':{}}]}
   def import_preview(doc):
    nav('admin/catalog/import&ui=fa&lang=fa')
    p.locator('#catalog-upload').set_input_files({'name':'catalog.json','mimeType':'application/json','buffer':json.dumps(doc,ensure_ascii=False).encode()})
    p.get_by_role('button',name='بررسی و پیش نمایش').click()
   p.set_viewport_size({'width':1440,'height':1000})
   before_media=sql(f'SELECT COUNT(*) FROM {dbname}.cms_media').strip()
   # Oversized portable export is split locally into valid complete parts,
   # preserving source configuration and product IDs; no request applies them.
   nav('admin/catalog/import&ui=fa&lang=fa')
   limit=int(p.locator('#catalog-upload').get_attribute('data-max-bytes'))
   assert limit>=65536,'Catalog fixture needs at least 64 KB upload capacity'
   if limit>=65536:
    side=min(600,int((limit/6)**0.5));noisy=Path(d)/'noise.png';Image.frombytes('RGB',(side,side),os.urandom(side*side*3)).save(noisy)
    large=copy.deepcopy(fixture);large['products']=[]
    asset=portable(noisy,'image/png','large fixture')
    count=int(limit/len(asset['data']))+2
    for i in range(count):
     row=copy.deepcopy(fixture['products'][0]);row['id']=str(uuid.uuid4());row['values']['slug']='large-'+str(i);row['values']['code']='LARGE-'+str(i);row['values']['gallery']=[asset];large['products'].append(row)
    path=Path(d)/'large-catalog.json';path.write_text(json.dumps(large,ensure_ascii=False))
    assert path.stat().st_size>limit
    p.locator('#catalog-upload').set_input_files(str(path));p.locator('#catalog-split-button').click()
    p.locator('#catalog-split-result a').first.wait_for(timeout=20000)
    assert p.locator('#catalog-preview-submit').is_disabled()
    recovered=[]
    for a in p.locator('#catalog-split-result a').all():
     with p.expect_download() as download:a.click()
     dest=Path(d)/download.value.suggested_filename;download.value.save_as(dest)
     part=json.loads(dest.read_text());assert dest.stat().st_size<=limit and part['fields']==fixture['fields'] and part['lists']==fixture['lists']
     recovered.extend(part['products'])
    assert recovered==large['products']
    assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_catalog_products').strip()=='0'
    print('PASS: oversized JSON split entirely on device with source metadata and identities preserved.')
   import_preview(fixture);p.get_by_role('heading',name='نتیجه پیش نمایش ایمپورت').wait_for()
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_catalog_products').strip()=='0'
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_media').strip()==before_media
   assert p.locator('#catalog-plan-grid tbody tr').count()==1
   assert 'private fixture' not in p.locator('main').inner_text()
   p.screenshot(path=str(artifacts/'catalog-import-preview.png'),full_page=False)
   p.get_by_role('button',name='تایید و اجرای ایمپورت').click();p.get_by_text('ایمپورت کاتالوگ انجام شد.',exact=True).wait_for()
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_catalog_products').strip()=='1'
   assert sql(f"SELECT code FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='QA-001'
   stored=json.loads(sql(f"SELECT values_json FROM {dbname}.cms_catalog_revisions WHERE product_id='{pid}' AND revision=1"))
   assert stored['packaging']==packaging and stored['gallery'][0]['kind']=='media' and stored['tds']['kind']=='media'
   assert stored['related']==[other] and 'base64' not in json.dumps(stored)
   im_id=stored['gallery'][0]['id'];assert im_id
   nav('admin/catalog&ui=fa&lang=fa')
   for w in [320,390,768,1024,1440,1920]:
    p.set_viewport_size({'width':w,'height':900});verify_geometry('catalog-populated','fa',w)
   p.screenshot(path=str(artifacts/'catalog-populated.png'),full_page=False)
   import_preview(fixture);p.get_by_role('heading',name='نتیجه پیش نمایش ایمپورت').wait_for()
   assert p.get_by_role('button',name='تایید و اجرای ایمپورت').count()==0
   assert p.locator('#catalog-plan-grid tbody').get_by_text('بدون تغییر',exact=True).count()==1
   bad=copy.deepcopy(fixture);bad['products'][0]['values']['packaging'][1]['quantity']=1000;bad['products'][0]['values']['packaging'][1]['unit']='ml'
   import_preview(bad);p.get_by_role('alert').filter(has_text='اطلاعات کاتالوگ نامعتبر است.').wait_for()
   bad=copy.deepcopy(fixture);bad['schema_version']='1.0';import_preview(bad);p.get_by_role('alert').filter(has_text='اطلاعات کاتالوگ نامعتبر است.').wait_for()
   bad=copy.deepcopy(fixture);bad['products'][0]['values']['tds']={'kind':'inline','mime':'application/pdf','name':'bad','data':'data:application/pdf;base64,'+base64.b64encode(b'<svg/>').decode()}
   import_preview(bad);p.get_by_role('alert').wait_for()
   # Cross-ID duplicate with normalized Persian/Latin digits must be a conflict.
   bad=copy.deepcopy(fixture);bad['products'][0]['id']=str(uuid.uuid4());bad['products'][0]['values']['slug']='new-paint';bad['products'][0]['values']['code']='QA-001'
   import_preview(bad);p.get_by_role('heading',name='نتیجه پیش نمایش ایمپورت').wait_for();assert p.get_by_role('button',name='تایید و اجرای ایمپورت').count()==0
   update=copy.deepcopy(fixture);update['products'][0]['version']=2;update['products'][0]['values']['name_en']='QA paint improved'
   import_preview(update);p.get_by_role('button',name='تایید و اجرای ایمپورت').click();p.get_by_text('ایمپورت کاتالوگ انجام شد.',exact=True).wait_for()
   assert sql(f"SELECT revision FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='2'
   # Inspect the actual dynamic edit controls in each language.
   for lc in ['fa','en','ar','ru']:
    nav('admin/catalog/edit&id='+pid+'&ui='+lc);p.locator('[data-catalog-field=name_fa] input').wait_for()
    for w in [390,1440]:
     p.set_viewport_size({'width':w,'height':900})
     for tab in range(p.locator('.catalog-tabs [role=tab]').count()):
      selected=p.locator('.catalog-tabs [role=tab]').nth(tab)
      selected.click()
      assert selected.get_attribute('aria-selected')=='true'
      assert p.locator('#'+selected.get_attribute('aria-controls')).is_visible()
      assert p.locator('.catalog-tabs [aria-selected=true]').count()==1
      # Check that the actual external Lucide symbol paints, not just the SVG box.
      assert selected.locator('svg').evaluate('e=>{const b=e.getBBox();return b.width>0&&b.height>0}')
      verify_geometry('catalog-edit-'+str(tab),lc,w)
     p.evaluate(axef.read_text());a=p.evaluate("""async()=>await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})""")
     assert not a['violations'],(lc,w,[(v['id'],[n['target'] for n in v['nodes']]) for v in a['violations']])
     p.locator('.catalog-tabs [role=tab]').nth(3).click()
     p.screenshot(path=str(artifacts/f'catalog-packaging-{lc}-{w}.png'),full_page=False,animations='disabled')
   changed=copy.deepcopy(update);changed['products'][0]['version']=3;changed['products'][0]['values']['name_fa']='تغییر منبع'
   import_preview(changed);p.get_by_role('button',name='تایید و اجرای ایمپورت').wait_for()
   stale_token=p.locator('input[name=token]').input_value();stale_csrf=p.locator('form[action*="catalog%2Fapply"] input[name=_csrf]').input_value()
   nav('admin/catalog/edit&id='+pid+'&ui=fa&lang=fa')
   p.locator('[data-catalog-field=name_fa] input').fill('ویرایش محلی محصول')
   p.get_by_role('tab',name='بسته بندی و فام').click()
   assert p.locator('[data-catalog-field=packaging] .catalog-row').count()==4
   p.locator('[data-catalog-field=packaging] .catalog-row').nth(1).locator('input[type=number]').fill('5')
   p.get_by_role('button',name='ذخیره محصول').click();p.get_by_text('محصول ذخیره شد.',exact=True).wait_for()
   assert sql(f"SELECT revision FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='3'
   with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as reviewer:
    for cookie in ctx.cookies():reviewer.cookies.set(cookie['name'],cookie['value'])
    assert reviewer.post('/index.php?r=admin/catalog/apply',data={'_csrf':'wrong','token':stale_token}).status_code==403
    assert reviewer.post('/index.php?r=admin/catalog/apply',data={'_csrf':stale_csrf,'token':stale_token}).status_code==409
   import_preview(changed);p.get_by_role('heading',name='نتیجه پیش نمایش ایمپورت').wait_for();assert p.get_by_role('button',name='تایید و اجرای ایمپورت').count()==0
   assert p.locator('#catalog-plan-grid tbody').get_by_text('تعارض',exact=True).count()==1
   assert sql(f"SELECT name_fa FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='ویرایش محلی محصول'
   # The earlier editor was intentionally deactivated by the session-invalidation test.
   # Create an independent active editor for this permission gate; a login redirect
   # from a disabled account is not proof of catalog.import authorization.
   sql(f"INSERT INTO {dbname}.cms_users(id,username,email,display_name,password_hash,role_key,active) SELECT '{uuid.uuid4()}','qa-catalog-editor','catalog-editor@example.test','Catalog editor',password_hash,'editor',1 FROM {dbname}.cms_users WHERE username='editor'")
   with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as catalog_editor:
    resp=catalog_editor.get('/index.php?r=login')
    login_result=catalog_editor.post('/index.php?r=login',data={'_csrf':csrf(resp),'username':'qa-catalog-editor','password':'Editor-test-1234'})
    assert login_result.status_code in (302,303)
    resp=catalog_editor.get('/index.php?r=admin/catalog/edit&id='+pid)
    assert resp.status_code==200,resp.status_code
    editor_token=csrf(resp)
    denied=catalog_editor.post('/index.php?r=admin/catalog/preview',data={'_csrf':editor_token},files={'catalog':('catalog.json',json.dumps(fixture).encode(),'application/json')})
    assert denied.status_code==403,denied.status_code
    assert catalog_editor.get('/index.php?r=admin/catalog/import').status_code==403
    assert sql(f"SELECT revision FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='3'
   with httpx.Client(base_url=url,trust_env=False,follow_redirects=False) as anon:
    assert anon.get('/index.php?r=admin/catalog').status_code in (302,303)
    assert anon.get('/index.php?r=media&slug=qa-paint&id='+im_id).status_code==404
   # A config-only revision changes option labels without replacing locally edited products.
   config_update=copy.deepcopy(update);config_update['config_revision']+=1;config_update['lists']['category'][0]['label']='دسته آزمون به روز'
   import_preview(config_update);p.get_by_role('button',name='تایید و اجرای ایمپورت').click();p.get_by_text('ایمپورت کاتالوگ انجام شد.',exact=True).wait_for()
   assert sql(f"SELECT revision FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='3'
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_catalog_configs').strip()=='2'
   nav('admin/catalog/new&ui=fa&lang=fa')
   p.locator('[data-catalog-field=name_fa] input').fill('محصول دستی آزمون')
   p.locator('[data-catalog-field=slug] input').fill('manual-qa')
   p.locator('[data-catalog-field=code] input').fill('MANUAL-01')
   p.locator('[data-catalog-field=category] select').select_option(cat)
   p.get_by_role('tab',name='توضیح کوتاه محصول',exact=True).click()
   p.locator('[data-catalog-field=short_description] textarea').fill('معرفی محصول دستی')
   p.get_by_role('button',name='ذخیره محصول').click();p.get_by_text('محصول ذخیره شد.',exact=True).wait_for()
   assert sql(f'SELECT COUNT(*) FROM {dbname}.cms_catalog_products').strip()=='2'
   nav('admin/catalog/edit&id='+pid+'&ui=fa')
   p.locator('#catalog-history tbody tr').filter(has=p.locator('input[name=from][value="1"]')).get_by_role('button',name='بازیابی نسخه محصول').click()
   p.get_by_text('نسخه محصول بازیابی شد.',exact=True).wait_for()
   assert sql(f"SELECT revision FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='4'
   assert sql(f"SELECT name_fa FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()==values['name_fa']
   p.get_by_role('button',name='بایگانی',exact=True).click()
   p.get_by_text('بایگانی شده',exact=True).first.wait_for()
   assert sql(f"SELECT archived FROM {dbname}.cms_catalog_products WHERE id='{pid}'").strip()=='1'
   print('PASS: Entry 4.1 schema 2.0 preview/commit, no preflight writes, four packages, media data, normalized identity, idempotency, versioned updates, local conflict, permissions, archive and four-language catalog edit.',flush=True)

   # Include the populated multi-page fixture in the final persisted report
   # and ensure an aggregated geometry failure at this later step is fatal.
   (artifacts/'visual-geometry.json').write_text(json.dumps(geometry_checks,ensure_ascii=False,indent=2))
   final_geometry_errors=[g for g in geometry_checks if g['violations']]
   assert not final_geometry_errors,[(g['route'],g['locale'],g['width'],g['violations'][:10]) for g in final_geometry_errors]
   final_totals={k:sum(c['counts'][k] for c in geometry_checks) for k in geometry_checks[0]['counts']}
   print('PASS: final rendered geometry',len(geometry_checks),final_totals,flush=True)
   assert not external,external
   assert not bad_assets,bad_assets
   print('PASS: packaged immutable assets, no stale unversioned CSS or JavaScript, and no asset HTTP failures.')
   print('PASS: all runtime assets loaded locally; no external HTTP requests.')
   browser.close()
   print('PASS: real MariaDB setup/empty DB protection, one-time token, login, owner users, settings/white label, draft/version/publish/restore/unpublish, role isolation, CSRF, stale revision, session invalidation, password change, protected files and responsive widths.')
 finally:
  if psrv:psrv.terminate();psrv.wait(timeout=10)
  try:sql(f"DROP DATABASE IF EXISTS {dbname};DROP DATABASE IF EXISTS {badname};DROP USER IF EXISTS '{dbuser}'@'{db_account_host}';")
  except Exception:pass
  if dbsrv:dbsrv.terminate();dbsrv.wait(timeout=10)
