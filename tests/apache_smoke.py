"""Actual extracted ZIP running under Apache + isolated MariaDB; HTTP only."""
import os, subprocess, urllib.request, urllib.error, urllib.parse, http.cookiejar, re, time, json, hashlib, tempfile, struct
from pathlib import Path
from html import escape as html_escape

BASE='http://127.0.0.1:8086'
def route(r,**params): return '/index.php?'+urllib.parse.urlencode({'r':r,**params})
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**kw): return None
def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
c=client()
count=0
def call(path, data=None, expected=200, opener=c, content_type=None, timeout=10, binary=False, headers_extra=None):
    global count
    raw=data if isinstance(data,bytes) else urllib.parse.urlencode(data).encode() if data is not None else None
    headers=dict(headers_extra or {})
    if content_type:headers['Content-Type']=content_type
    req=urllib.request.Request(BASE+path,data=raw,headers=headers)
    try: resp=opener.open(req,timeout=timeout)
    except urllib.error.HTTPError as ex: resp=ex
    with resp:
        body=resp.read()
        if not binary:body=body.decode('utf-8','replace')
        assert resp.code==expected,(path,resp.code,expected,body[:300])
        count+=1
        return body,resp.headers
def csrf(html, index=0):
    m=re.findall(r'name="_csrf"\s+value="([^"]+)"',html)
    assert len(m)>index, 'Missing CSRF'
    return m[index]

def multipart(fields, name, binary, filename):
    boundary='nikcms-scale-fixture-boundary-7c2f50'
    chunks=[]
    for key,value in fields.items():
        chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
    chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{filename}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+binary+b'\r\n')
    chunks.append(f'--{boundary}--\r\n'.encode())
    return b''.join(chunks),'multipart/form-data; boundary='+boundary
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
call('/.user.ini',expected=403)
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
call('/assets/public-product.js')
call('/assets/public-site.js')
call('/assets/vendor/icons/search.svg')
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
# Actual extracted ZIP, actual Apache, 1 MiB per-file and 2 MiB request limits.
# Transfer the 8 MiB synthetic source in bounded chunks, then verify only a preview exists.
imports,_=call(route('/admin/products/import'))
chunk_token=re.search(r'data-upload-token="([^"]+)"',imports).group(1)
direct_token=csrf(imports,1)
with tempfile.TemporaryDirectory(prefix='nikcms-http-fixture-') as tmp:
    subprocess.run(['python3','scripts/entry-scale-fixtures.py',tmp],check=True)
    raw=(Path(tmp)/'byte-limit.json').read_bytes();assert len(raw)==8*1024*1024
    # Both PHP upload limits produce an actionable 413, not a missing/invalid CSRF error.
    for sample in (raw[:1024*1024+1],raw):
        body,ctype=multipart({'_csrf':direct_token},'catalog',sample,'boundary.json')
        rejected,h=call(route('/admin/products/import'),body,413,content_type=ctype)
        assert 'سقف' in rejected and 'انتقال قطعه ای' in rejected
        assert 'PHP Request Startup' not in rejected and 'Warning</b>' not in rejected
        assert h['X-Content-Type-Options']=='nosniff' and 'no-store' in h['Cache-Control']
        assert 'apache-owner' in call(route('/admin'))[0]
    begin={'_csrf':chunk_token,'size':len(raw),'digest':hashlib.sha256(raw).hexdigest()}
    start=json.loads(call(route('/admin/products/import/upload/start'),begin)[0]);assert start['offset']==0 and start['chunk_bytes']==262144
    for offset in range(0,len(raw),start['chunk_bytes']):
        part=raw[offset:offset+start['chunk_bytes']]
        form={'_csrf':chunk_token,'id':start['id'],'offset':offset,'digest':hashlib.sha256(part).hexdigest()}
        body,ctype=multipart(form,'chunk',part,'chunk.bin')
        current=json.loads(call(route('/admin/products/import/upload/chunk'),body,content_type=ctype)[0]);assert current['offset']==offset+len(part)
        if offset==0:
            again=json.loads(call(route('/admin/products/import/upload/start'),begin)[0]);assert again['id']==start['id'] and again['offset']==len(part)
            call(route('/admin/products/import/upload/finish'),{'_csrf':chunk_token,'id':start['id']},409)
    done=json.loads(call(route('/admin/products/import/upload/finish'),{'_csrf':chunk_token,'id':start['id']})[0]);assert urllib.parse.parse_qs(urllib.parse.urlsplit(done['redirect']).query)['r']==['/admin/products/import']
    pending,_=call(done['redirect']);assert 'SCALE-0000' in pending and 'SCALE-0999' in pending
    products,_=call(route('/admin/products'));assert 'Migration fixture' in products and 'SCALE-0000' not in products
    print('PASS: exact 8 MiB resumable HTTP transfer under low PHP upload limits; preview only')
    # Exercise the actual larger path, not merely CLI parsing. Only synthetic
    # data in the isolated Apache fixture database, preserve the migrated locale.
    large_path=Path(tmp)/'large.json'
    subprocess.run(['python3','scripts/entry-stream-fixture.py',str(large_path)],check=True)
    large=large_path.read_bytes();assert len(large)==53*1024*1024
    digest=hashlib.sha256(large).hexdigest()
    def sql_value(query):
        return subprocess.check_output(['docker','exec','-e','MYSQL_PWD='+os.environ['NK_SMOKE_DB_ROOT_PASSWORD'],'db-next','mariadb','-uroot','-N','-B','nk_install','-e',query],text=True).strip()
    def counts():
        return [int(sql_value('SELECT COUNT(*) FROM '+t)) for t in ('nk_products','nk_product_sources','nk_catalog_imports','nk_product_locales')]
    before=counts();assert before==[1,1,1,1],before
    # Re-read token from current import page. One extra byte must not begin.
    chunk_token=re.search(r'data-upload-token="([^"]+)"',pending).group(1)
    call(route('/admin/products/import/upload/start'),{'_csrf':chunk_token,'size':len(large)+1,'digest':digest},409)
    def large_transfer():
        begin={'_csrf':chunk_token,'size':len(large),'digest':digest}
        state=json.loads(call(route('/admin/products/import/upload/start'),begin)[0])
        assert state['offset']==0 and state['chunk_bytes']==262144
        start_time=time.monotonic()
        for offset in range(0,len(large),state['chunk_bytes']):
            part=large[offset:offset+state['chunk_bytes']]
            body,ctype=multipart({'_csrf':chunk_token,'id':state['id'],'offset':offset,'digest':hashlib.sha256(part).hexdigest()},'chunk',part,'chunk.bin')
            progress=json.loads(call(route('/admin/products/import/upload/chunk'),body,content_type=ctype)[0])
            assert progress['offset']==offset+len(part)
            if offset==10*state['chunk_bytes']:
                resume=json.loads(call(route('/admin/products/import/upload/start'),begin)[0])
                assert resume['id']==state['id'] and resume['offset']==progress['offset']
        transferred=time.monotonic()-start_time
        start_time=time.monotonic()
        done=json.loads(call(route('/admin/products/import/upload/finish'),{'_csrf':chunk_token,'id':state['id']},timeout=90)[0])
        prepared=time.monotonic()-start_time
        start_time=time.monotonic()
        html,_=call(done['redirect'],timeout=30)
        previewed=time.monotonic()-start_time
        assert 'SCALE-0000' in html and 'SCALE-0999' in html
        print('53 MiB HTTP phase timings:',json.dumps({'chunks':212,'transfer_s':round(transferred,3),'prepare_s':round(prepared,3),'preview_s':round(previewed,3)}))
        return html
    pending=large_transfer()
    assert counts()==before
    # Tamper with normalized stage file without a valid session hash: it must
    # not become an approved source. Restore by uploading the same exact file.
    # Exercise tampering under the same isolated container user without
    # changing the actual 0700/0600 storage permission policy.
    files=subprocess.check_output(['docker','exec','-u','www-data','apache-next','sh','-c','find /var/www/app/storage/imports -maxdepth 1 -type f -name "*.json"'],text=True).splitlines()
    assert len(files)==1 and re.fullmatch(r'/var/www/app/storage/imports/[a-f0-9]{48}\.json',files[0])
    staged=files[0]
    subprocess.run(['docker','exec','-u','www-data','apache-next','sh','-c','printf "\n" >> "$1"','sh',staged],check=True)
    invalid,_=call(route('/admin/products/import'),timeout=30)
    assert 'SCALE-0000' not in invalid and counts()==before
    subprocess.run(['docker','exec','-u','www-data','apache-next','test','!','-e',staged],check=True)
    pending=large_transfer()
    assert counts()==before
    fingerprint=re.search(r'name="fingerprint" value="([^"]+)"',pending).group(1)
    token=csrf(pending,2)
    call(route('/admin/products/import/commit'),{'_csrf':token,'fingerprint':'0'*64},409,timeout=60)
    assert counts()==before
    start_time=time.monotonic()
    call(route('/admin/products/import/commit'),{'_csrf':token,'fingerprint':fingerprint},303,timeout=90)
    print('53 MiB HTTP atomic commit seconds:',round(time.monotonic()-start_time,3))
    assert counts()==[1001,1001,2,1],counts()
    assert sql_value(f"SELECT COUNT(*) FROM nk_catalog_imports WHERE digest='{digest}'")=='1'
    assert sql_value("SELECT COUNT(*) FROM nk_products WHERE source_code LIKE 'SCALE-%' AND BINARY source_hash=BINARY SHA2(source_values,256)")=='1000'
    assert sql_value("SELECT COUNT(*) FROM nk_product_sources WHERE source_code LIKE 'SCALE-%' AND BINARY source_hash=BINARY SHA2(source_values,256)")=='1000'
    assert sql_value("SELECT COUNT(*) FROM nk_audit WHERE event='catalog.imported'")=='1'
    assert 'Migrated fixture' in call('/index.php?'+urllib.parse.urlencode({'r':'/product','locale':'en','slug':'migration-fixture'}),opener=client())[0]
    # The listing must not silently omit the 1001st imported record.
    def listed(html):
        table=html.split('id="catalog-table"',1)[1].split('</table>',1)[0]
        return re.findall(r'<td dir="ltr">([^<]*)</td>',table)
    first,_=call(route('/admin/products'))
    assert '1001 محصول' in first and 'بخش 1 از 2' in first and 'بخش بعدی' in first
    second,_=call(route('/admin/products',batch='2'))
    assert 'بخش 2 از 2' in second and 'بخش قبلی' in second
    first_codes,second_codes=listed(first),listed(second)
    assert len(first_codes)==1000 and len(second_codes)==1
    assert len(set(first_codes+second_codes))==1001
    assert set(f'SCALE-{i:04d}' for i in range(1000))<=set(first_codes+second_codes)
    exact,_=call(route('/admin/products',q='SCALE-0999'))
    assert listed(exact)==['SCALE-0999'] and '1 مطابق جستجو' in exact
    literal,_=call(route('/admin/products',q='SCALE-%'))
    assert 'محصولی مطابق جستجو یافت نشد.' in literal and 'id="catalog-table"' not in literal
    literal,_=call(route('/admin/products',q='SCALE-_'))
    assert 'محصولی مطابق جستجو یافت نشد.' in literal
    clamped,_=call(route('/admin/products',batch='999999'))
    assert listed(clamped)==second_codes
    print('PASS: 1001 catalog records, bounded complete batches, literal global query, no silent omission')
    # Menu destination lookup spans the full catalog without thousands of
    # native options per menu row; anonymous reads and POST are forbidden.
    targets=json.loads(call(route('/admin/site/product-targets'))[0])
    assert len(targets['rows'])==30 and targets['more'] is True
    target=json.loads(call(route('/admin/site/product-targets',q='SCALE-0999'))[0])
    assert len(target['rows'])==1 and target['rows'][0]['source_code']=='SCALE-0999' and target['more'] is False
    assert json.loads(call(route('/admin/site/product-targets',q='SCALE-%'))[0])=={'rows':[],'more':False}
    call(route('/admin/site/product-targets'),expected=303,opener=client())
    call(route('/admin/site/product-targets'),data={},expected=405)
    print('PASS: menu target lookup bounded at 30, exact global result and authorization')

    # Full repeat: preview all same, no second import or new history/audit.
    pending=large_transfer()
    assert 'بدون تغییر: 1000' in pending
    fingerprint=re.search(r'name="fingerprint" value="([^"]+)"',pending).group(1)
    call(route('/admin/products/import/commit'),{'_csrf':csrf(pending,2),'fingerprint':fingerprint},303,timeout=90)
    assert counts()==[1001,1001,2,1] and sql_value("SELECT COUNT(*) FROM nk_audit WHERE event='catalog.imported'")=='1'
    print('PASS: exact 53 MiB / 212 chunks, digest-bound private stage, tamper rejection, no DB writes before confirmation, atomic 1000 products, unchanged publication and idempotent repeat')
    # Public catalog must not list the 1000 merely imported products.
    listing,headers=call(route('/products',locale='en'),opener=client())
    assert 'Migrated fixture' in listing and listing.count('class="catalog-card"')==1
    assert 'id="facet-category"' not in listing
    assert 'class="catalog-badges"' not in listing  # no historical taxonomy metadata
    call(route('/products',locale='en',category='category_2'),expected=400,opener=client())
    call(route('/products',locale='en',collection='interior'),expected=404,opener=client())
    call(route('/products',locale='en',collection='unknown'),expected=404,opener=client())
    assert 'noindex' in headers.get('X-Robots-Tag','')
    noresults,_=call(route('/products',locale='en',q='SCALE-0999'),opener=client())
    assert 'No published products match.' in noresults and 'class="catalog-card"' not in noresults
    wildcard,_=call(route('/products',locale='en',q='MIG-%'),opener=client())
    assert 'No published products match.' in wildcard
    call(route('/products',locale='unknown'),expected=404,opener=client())
    call(route('/products',locale='en',sort='unsafe'),expected=400,opener=client())
    call(route('/products',locale='en'),data={},expected=405,opener=client())
    print('PASS: published-only public catalog, literal search, anonymous route and method validation')
    # Trusted origin is an actual owner-only setting, not a request Host.
    seo,_=call(route('/admin/site/seo'))
    origin='https://fixture.example'
    call(route('/admin/site/seo'),{'_csrf':csrf(seo,1),'expected':'','origin':origin},303)
    en_route=route('/products',locale='en')
    indexed,h=call(en_route,opener=client(),headers_extra={'X-Forwarded-Host':'forged.example'})
    canonical=html_escape(origin+en_route)
    assert f'<link rel="canonical" href="{canonical}">' in indexed
    assert f'hreflang="en" href="{canonical}"' in indexed and 'hreflang="fa" href="https://' not in indexed
    assert 'forged.example' not in indexed and 'X-Robots-Tag' not in h
    for params in [{'locale':'fa'},{'locale':'en','q':'MIG-1'},{'locale':'en','page':'2'}]:
        excluded,h=call(route('/products',**params),opener=client())
        assert 'noindex' in h.get('X-Robots-Tag','') and '<link rel="canonical"' not in excluded
    seo,_=call(route('/admin/site/seo'))
    call(route('/admin/site/seo'),{'_csrf':csrf(seo,1),'expected':origin,'origin':''},303)
    excluded,h=call(en_route,opener=client())
    assert 'noindex' in h.get('X-Robots-Tag','') and '<link rel="canonical"' not in excluded
    print('PASS: owner-controlled catalog canonical, no empty locale or query index, trusted origin reset')



# Rehearse a separate additive v4 -> v5 migration preserving a real
# uploaded PNG and revision reference (only the isolated fixture DB).
import base64
image=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgMGgHAADrALid2Cn5AAAAAElFTkSuQmCC')
library,_=call(route('/admin/site/media'))
body,ctype=multipart({'_csrf':csrf(library,1),'label':'migration-v4-image'},'image',image,'fixture.png')
call(route('/admin/site/media'),body,303,content_type=ctype)
media_id=int(sql_value("SELECT id FROM nk_site_media WHERE label='migration-v4-image'"))
rev_id=int(sql_value(f"SELECT published_id FROM nk_product_locales WHERE product_id='{fixture_id}' AND locale='en'"))
sql_value(f"INSERT INTO nk_product_revision_media(revision_id,role,position,media_id) VALUES({rev_id},'hero',0,{media_id});")
sql_value("ALTER TABLE nk_site_media DROP COLUMN description, DROP COLUMN alt_hint; ALTER TABLE nk_product_revision_media DROP COLUMN alt_text; DELETE FROM nk_schema WHERE version=5;")
assert sql_value('SELECT MAX(version) FROM nk_schema')=='4'
call(route('/admin'),expected=303)
upgrade,_=call(route('/admin/upgrade'))
call(route('/admin/upgrade'),{'_csrf':csrf(upgrade,1)},303)
assert sql_value('SELECT MAX(version) FROM nk_schema')=='5'
assert sql_value(f"SELECT digest FROM nk_site_media WHERE id={media_id}")==hashlib.sha256(image).hexdigest()
assert sql_value(f"SELECT COUNT(*) FROM nk_product_revision_media WHERE revision_id={rev_id} AND media_id={media_id} AND alt_text IS NULL")=='1'
published,_=call('/index.php?'+urllib.parse.urlencode({'r':'/product','locale':'en','slug':'migration-fixture'}),opener=client())
assert 'alt="Migrated fixture"' in published
call('/index.php?'+urllib.parse.urlencode({'r':'/media','id':media_id}),opener=client())
call(route('/admin/upgrade'),expected=303)
assert sql_value('SELECT COUNT(*) FROM nk_schema WHERE version=5')=='1'
print('PASS: isolated v4 -> v5 additive media migration, same image digest and publication reference, legacy alt fallback')
# Real GD derivative with the extracted package and host limits. The source
# stays byte-identical and the private cache cannot bypass authorization.
with tempfile.TemporaryDirectory(prefix='nikcms-thumb-http-') as temp:
    path=Path(temp)/'source.png'
    subprocess.run(['python3','scripts/media-thumbnail-fixture.py',str(path)],check=True)
    original=path.read_bytes()
    library,_=call(route('/admin/site/media'))
    body,ctype=multipart({'_csrf':csrf(library,1),'label':'thumbnail-http-fixture'},'image',original,'source.png')
    call(route('/admin/site/media'),body,303,content_type=ctype)
    large_id=int(sql_value("SELECT id FROM nk_site_media WHERE label='thumbnail-http-fixture'"))
    full='/index.php?'+urllib.parse.urlencode({'r':'/media','id':large_id})
    thumb=full+'&variant=thumb'
    call(thumb,expected=404,opener=client(),headers_extra={'If-None-Match':'*'})
    private,h=call(thumb,binary=True)
    assert h['X-NIKCMS-Media-Variant']=='thumbnail' and h.get('ETag') is None
    assert struct.unpack('>II',private[16:24])==(320,240) and len(private)<len(original)
    assert call(full,binary=True)[0]==original
    cached_path='/var/www/app/storage/media-thumbs/'+hashlib.sha256(original).hexdigest()+'-320-v1.thumb'
    subprocess.run(['docker','exec','-u','www-data','apache-next','test','-f',cached_path],check=True)
    call('/storage/media-thumbs/'+Path(cached_path).name,expected=404,opener=client())
    # Publish a new synthetic revision with this image, then restore the
    # original pointer. Historical reference remains and the old ETag is denied.
    sql_value(f"INSERT INTO nk_product_revisions(product_id,locale,revision,source_version,title,slug,description,seo_title,seo_description,actor_id) VALUES('{fixture_id}','en',2,1,'Thumbnail fixture','migration-fixture','Test','','',1);")
    new_rev=int(sql_value(f"SELECT id FROM nk_product_revisions WHERE product_id='{fixture_id}' AND locale='en' AND revision=2"))
    sql_value(f"INSERT INTO nk_product_revision_media(revision_id,role,position,media_id,alt_text) VALUES({new_rev},'gallery',0,{large_id},'Synthetic thumbnail'); UPDATE nk_product_locales SET revision=2,draft_id={new_rev},published_id={new_rev} WHERE product_id='{fixture_id}' AND locale='en';")
    public_thumb,h=call(thumb,opener=client(),binary=True);tag=h['ETag'];assert tag.strip('"')==hashlib.sha256(public_thumb).hexdigest()
    assert public_thumb==private
    assert call(thumb,expected=304,opener=client(),binary=True,headers_extra={'If-None-Match':tag})[0]==b''
    full_bytes,full_headers=call(full,opener=client(),binary=True)
    assert full_bytes==original and full_headers['ETag']!=tag
    # Tamper cached derivative under isolated container user. Original bytes
    # remain intact, derivative is regenerated and verified before serving.
    subprocess.run(['docker','exec','-u','www-data','apache-next','sh','-c','printf corrupt > "$1"','sh',cached_path],check=True)
    repaired,h=call(thumb,binary=True,opener=client());assert repaired==public_thumb and h['ETag']==tag
    sql_value(f"UPDATE nk_product_locales SET published_id={rev_id} WHERE product_id='{fixture_id}' AND locale='en';")
    call(thumb,expected=404,opener=client(),headers_extra={'If-None-Match':tag})
    assert call(thumb,binary=True)[0]==private
    print('PASS: real GD thumbnail 640x480 -> 320x240, bytes',len(original),'->',len(private),'; cache integrity and revoked access')

# Real home revision via owner HTTP; a historical product-only image becomes
# public through the home reference only on publication and is revoked again.
home_edit=route('/admin/site/edit',key='home',locale='fa')
home_publish=route('/admin/site/publish',key='home',locale='fa')
def save_home(image_id,alt):
    html,_=call(home_edit)
    version=re.search(r'name="version" value="([0-9]+)"',html).group(1)
    call(home_edit,{'_csrf':csrf(html,1),'version':version,'title':'Home fixture','slug':'home-fixture','body':'Fixture introduction','hero_id':image_id,'hero_alt':alt},303)
def publish_home():
    html,_=call(home_edit)
    version=re.search(r'name="version" value="([0-9]+)"',html).group(1)
    revision=re.search(r'name="revision_id" value="([0-9]+)"',html).group(1)
    call(home_publish,{'_csrf':csrf(html,2),'version':version,'revision_id':revision},303)
save_home(str(large_id),'Synthetic home hero')
call(full,expected=404,opener=client(),headers_extra={'If-None-Match':full_headers['ETag']})
publish_home()
home,_=call(route('/',locale='fa'),opener=client())
assert 'class="home-hero-img"' in home and 'Synthetic home hero' in home
recovered,headers=call(full,binary=True,opener=client());assert recovered==original
save_home('','');publish_home()
call(full,expected=404,opener=client(),headers_extra={'If-None-Match':headers['ETag']})
print('PASS: home hero draft/publish/revoke via real HTTP, no private-media ETag bypass')

call(route('/logout'),expected=405)
# Logout CSRF is the first hidden input on the shell.
call(route('/logout'),{'_csrf':csrf(appearance)},303)
call(route('/admin'),expected=303)
call(route('/admin'),expected=303,opener=client())
print('PASS: actual extracted ZIP, Apache, empty/nonempty install, private paths, login, persistence, logout, local assets:',count,'HTTP checks')
