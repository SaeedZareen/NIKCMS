"""Actual extracted ZIP running under Apache + isolated MariaDB; HTTP only."""
import os, subprocess, urllib.request, urllib.error, urllib.parse, http.cookiejar, re, time
from pathlib import Path

BASE='http://127.0.0.1:8086'
def route(r): return '/index.php?'+urllib.parse.urlencode({'r':r})
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**kw): return None
def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
c=client()
count=0
def call(path, data=None, expected=200, opener=c):
    global count
    req=urllib.request.Request(BASE+path, data=urllib.parse.urlencode(data).encode() if data is not None else None)
    try: resp=opener.open(req,timeout=10)
    except urllib.error.HTTPError as ex: resp=ex
    with resp:
        body=resp.read().decode('utf-8','replace')
        assert resp.code==expected,(path,resp.code,expected,body[:300])
        count+=1
        return body,resp.headers
def csrf(html, index=0):
    m=re.findall(r'name="_csrf"\s+value="([^"]+)"',html)
    assert len(m)>index, 'Missing CSRF'
    return m[index]
for _ in range(60):
    try:
        page,h=call(route('/install'))
        break
    except (OSError,AssertionError): time.sleep(2)
else: raise RuntimeError('Apache installer not ready')
assert 'راه اندازی اولیه' in page
assert "frame-ancestors 'none'" in h['Content-Security-Policy']
assert h['X-Content-Type-Options']=='nosniff'
key=os.environ['NK_SMOKE_TOKEN']
pw=os.environ['NK_SMOKE_OWNER_PASSWORD']
dbpw=os.environ['NK_SMOKE_DB_PASSWORD']
root=Path(os.environ['NK_SMOKE_ROOT'])
# Verify nonempty database rejection without changing it.
form={'_csrf':csrf(page),'token':key,'host':'db-next','port':'3306','database':'nk_occupied',
      'dbuser':'nk_test','dbpass':dbpw,'username':'apache-owner','password':pw,'confirm':pw,'site':'نیکسا تست'}
call(route('/install'),{**form,'token':'wrong'},403)
call(route('/install'),form,409)
assert not (root/'storage/config.json').exists()
call(route('/install'),{**form,'database':'nk_install','_csrf':csrf(call(route('/install'))[0])},303)
assert (root/'storage/config.json').is_file() and not (root/'storage/setup-token.txt').exists()
call(route('/install'),expected=409)
for path in ['/storage/config.json','/storage/setup-token.txt','/vendor/autoload.php','/src/Core/Kernel.php','/templates/login.twig']:
    body,_=call(path,expected=404)
    assert pw not in body and dbpw not in body
# The parent deny rule deliberately returns 403 even for the otherwise absent lock path.
body,_=call('/composer.lock',expected=403)
assert dbpw not in body and pw not in body
login,_=call(route('/login'))
bad=call(route('/login'),{'username':'apache-owner','password':'wrong','_csrf':csrf(login)},401)[0]
_,hdr=call(route('/login'),{'username':'apache-owner','password':pw,'_csrf':csrf(bad)},303)
dashboard,_=call(route('/admin'))
assert 'داشبورد' in dashboard and 'apache-owner' in dashboard
for theme in ['vega','nova','maia','lyra','mira','luma','sera','rhea']:
    call('/assets/vendor/'+theme+'.css')
call('/assets/vendor/basecoat.js')
call(route('/admin/appearance'),{'theme':'lyra'},403)
appearance,_=call(route('/admin/appearance'))
call(route('/admin/appearance'),{'theme':'lyra','_csrf':csrf(appearance,1)},303)
appearance,_=call(route('/admin/appearance'))
assert 'data-ui-theme="lyra"' in appearance
# Exercise the additive migration from a schema-2 fixture in this isolated DB.
# Drop only tables introduced in schema 3; prior catalog/user/settings tables remain.
# Seed a historical 002-shaped catalog record with a published English route, from synthetic data only.
fixture_id='ab123100-1302-4000-8000-000000000001'
fixture_sql=f"""INSERT INTO nk_catalog_imports(digest,source_revision,config_revision,metadata_json,actor_id) VALUES(REPEAT('a',64),1,1,'{{"lists":{{}}}}',1);
SET @imp=LAST_INSERT_ID();
INSERT INTO nk_products(id,name_fa,source_code,source_version,source_hash,source_values,import_id) VALUES('{fixture_id}','Migration fixture','MIG-1',1,REPEAT('b',64),'{{"packaging":[]}}',@imp);
INSERT INTO nk_product_locales(product_id,locale,revision) VALUES('{fixture_id}','en',1);
INSERT INTO nk_product_revisions(product_id,locale,revision,source_version,title,slug,description,seo_title,seo_description,actor_id) VALUES('{fixture_id}','en',1,1,'Migrated fixture','migration-fixture','Preserved text','','',1);
SET @rev=LAST_INSERT_ID();
UPDATE nk_product_locales SET draft_id=@rev,published_id=@rev WHERE product_id='{fixture_id}' AND locale='en';
INSERT INTO nk_product_routes(locale,slug,product_id) VALUES('en','migration-fixture','{fixture_id}');"""
subprocess.run(['docker','exec','-e','MYSQL_PWD='+os.environ['NK_SMOKE_DB_ROOT_PASSWORD'],'db-next','mariadb','-uroot','nk_install','-e',fixture_sql],check=True)
sql="DROP TABLE nk_product_revision_media; DROP TABLE nk_product_aliases; DROP TABLE nk_product_sources; DROP TABLE nk_site_routes; DROP TABLE nk_site_documents; DROP TABLE nk_site_revisions; DROP TABLE nk_site_media; DELETE FROM nk_schema WHERE version>=3;"
subprocess.run(['docker','exec','-e','MYSQL_PWD='+os.environ['NK_SMOKE_DB_ROOT_PASSWORD'],'db-next','mariadb','-uroot','nk_install','-e',sql],check=True)
call(route('/admin'),expected=303)
upgrade,_=call(route('/admin/upgrade'))
assert 'ارتقای ساختار هسته' in upgrade
call(route('/admin/upgrade'),{'_csrf':csrf(upgrade,1)},303)
updated,_=call(route('/admin'))
assert 'apache-owner' in updated
public,_=call('/index.php?'+urllib.parse.urlencode({'r':'/product','locale':'en','slug':'migration-fixture'}),opener=client())
assert 'Migrated fixture' in public and 'Preserved text' in public
appearance,_=call(route('/admin/appearance'))
assert 'data-ui-theme="lyra"' in appearance
call(route('/logout'),expected=405)
# Logout CSRF is the first hidden input on the shell.
call(route('/logout'),{'_csrf':csrf(appearance)},303)
call(route('/admin'),expected=303)
call(route('/admin'),expected=303,opener=client())
print('PASS: actual extracted ZIP, Apache, empty/nonempty install, private paths, login, persistence, logout, local assets:',count,'HTTP checks')
