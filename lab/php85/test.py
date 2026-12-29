from pathlib import Path
import urllib.request as u, urllib.parse as p, urllib.error as e
import http.cookiejar,json,time,zipfile,os
root=Path(os.environ['LAB_MOUNT'])
base='http://127.0.0.1:8085'
opener=u.build_opener(u.HTTPCookieProcessor(http.cookiejar.CookieJar()))
out=Path(__file__).resolve().parent/'out'
checks=[]
def req(path, data=None, expected=200, browser=opener):
    try:
        with browser.open(u.Request(base+path,data=None if data is None else p.urlencode(data).encode()),timeout=15) as r:status,body=r.status,r.read().decode()
    except e.HTTPError as err:status,body=err.code,err.read().decode()
    assert status==expected,(path,status,body[:400])
    checks.append((path,status))
    print('PASS',status,path)
    return body
def obj(path, data=None, expected=200, browser=opener):return json.loads(req(path,data,expected,browser))
def csrf(browser=opener):return obj('/',browser=browser)['csrf']
for i in range(60):
    try:
        with u.urlopen(base+'/',timeout=2) as r:
            if r.status==200:break
    except Exception:time.sleep(2)
else:raise RuntimeError('container unavailable')
status=obj('/')
assert status['php'].startswith('8.5.'),status
assert status['schema']==0 and status['target']==1,status
print('PHP:',status['php'],'DB:',status['database'])
for path in ('/vendor/autoload.php','/storage/fixture.txt','/composer.lock','/VERSION'):req(path,expected=403)
req('/not-a-route',expected=404);req('/install',expected=405)
obj('/install',{'setup':'wrong','password':'fixture-password-123'},403)
token=csrf()
obj('/install',{'csrf':token,'setup':'wrong','password':'fixture-password-123'},403)
assert obj('/install',{'csrf':token,'setup':os.environ['LAB_SETUP_TOKEN'],'password':'fixture-password-123'})['schema']==1
obj('/install',{'csrf':csrf(),'setup':os.environ['LAB_SETUP_TOKEN'],'password':'fixture-password-123'},409)
obj('/admin/page',{'csrf':csrf(),'locale':'bad','slug':'x','title':'','description':'a'},422)
for locale,title in [('fa','صفحه آزمایشی'),('en','<script>unsafe</script>'),('ar','صفحة تجريبية')]:
    v=obj('/admin/page',{'csrf':csrf(),'locale':locale,'slug':'demo','title':title,'description':'sample only'},201)
    assert '<script' not in v['sanitized'] and '<p>ok</p>' in v['sanitized'],v
assert 'dir="rtl"' in req('/site/fa/demo')
html=req('/site/en/demo');assert 'dir="ltr"' in html and '&lt;script&gt;unsafe&lt;/script&gt;' in html and '<script>' not in html,html
assert 'dir="rtl"' in req('/site/ar/demo')
anon=u.build_opener(u.HTTPCookieProcessor(http.cookiejar.CookieJar()))
obj('/admin/page',{'csrf':csrf(anon),'locale':'en','slug':'unauthorized','title':'No'},403,anon)
# Simulate uploading a second ZIP over the isolated document root: no Composer or shell inside the host.
with zipfile.ZipFile(out/'lab-v2.zip') as z:z.extractall(root)
status=obj('/');assert status['schema']==1 and status['target']==2,status
obj('/upgrade',{'csrf':csrf(anon)},403,anon)
# New session still verifies original account hash after overlay.
assert obj('/login',{'csrf':csrf(anon),'password':'fixture-password-123'},browser=anon)['login']
assert obj('/upgrade',{'csrf':csrf(anon)},browser=anon)=={'upgraded':True,'schema':2}
assert obj('/upgrade',{'csrf':csrf(anon)},browser=anon)=={'upgraded':False,'schema':2}
assert 'صفحه آزمایشی' in req('/site/fa/demo')
assert 'dir="ltr"' in req('/site/en/demo')
assert obj('/')['schema']==2
for path in ('/vendor/autoload.php','/storage/fixture.txt','/composer.lock'):req(path,expected=403)
print('COMPLETE',len(checks),'HTTP checks; same database, install → ZIP overlay → authenticated idempotent migration, existing records intact')
