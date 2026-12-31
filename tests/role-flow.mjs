import {expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import fs from 'node:fs/promises';
import AxeBuilder from '@axe-core/playwright';

const route=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
const fixture=action=>execFileSync('php',['tests/role-fixture.php',action],{encoding:'utf8'});
const snapshot=()=>JSON.parse(fixture('snapshot'));
const productId='be123100-1302-4000-8000-000000000001';

export async function testRoles({page:ownerPage,request,browser},testInfo){
  fixture('provision');
  const context=await browser.newContext({baseURL:'http://127.0.0.1:8085',viewport:{width:1440,height:900}});
  const page=await context.newPage();
  const external=[],failed=[],errors=[];
  page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  page.on('response',r=>{if(r.url().includes('/assets/')&&r.status()>=400)failed.push(r.url()+':'+r.status())});
  page.on('pageerror',e=>errors.push(String(e)));
  const get=async (path,params={})=>{const r=await page.goto(route(path,params));expect(r.status(),path).toBe(200);};
  const formFields=async locator=>{
    await expect(locator).toHaveCount(1);
    return locator.evaluate(form=>Object.fromEntries([...new FormData(form)].filter(([,value])=>typeof value==='string')));
  };
  const formByButton=name=>page.locator('form').filter({has:page.getByRole('button',{name,exact:true})});
  const submit=async(name,path)=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===path),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name,exact:true}).click()
    ]);
    expect(response.status(),path).toBe(303);
  };
  const state=async(path)=> {
    const r=await request.get(path);expect(r.status()).toBe(200);return r.text();
  };
  const unauthorized=async(path,options,bodyType='form')=>{
    const r=await page.request.post(path,{[bodyType]:options,maxRedirects:0});
    expect(r.status(),path).toBe(403);
    // Chunk endpoints return JSON with escaped Unicode. Assert the
    // decoded authorization error and content type, not raw JSON bytes.
    if(new URL(path,'http://127.0.0.1').searchParams.get('r').startsWith('/admin/products/import/upload/')){
      expect(r.headers()['content-type']).toContain('application/json');
      expect(await r.json()).toEqual({error:'دسترسی لازم را ندارید.'});
    }else expect(await r.text()).toMatch(/دسترسی لازم|درخواست مجاز نیست/);
  };
  const productParams={id:productId,locale:'de'};
  const siteParams={key:'about',locale:'de'};
  const publicProduct=route('/product',{locale:'de',slug:'testprodukt'});
  const publicPage=route('/page',{locale:'de',slug:'uber-uns'});
  try{
    await get('/login');
    await page.locator('#username').fill('qa-role-only-fixture');
    await page.locator('#password').fill('Synthetic-role-only-2026!');
    await submit('ورود','/login');
    await expect(page.getByRole('heading',{name:'حساب مالک',exact:true})).toBeVisible();
    const beforeProduct=await state(publicProduct),beforePage=await state(publicPage);

    // Obtain genuine owner-only CSRF tokens and current fingerprints in
    // this exact session. A demotion must invalidate authorization, not
    // merely reject a missing/forged CSRF token or a stale form.
    await get('/admin/products/edit',productParams);
    await page.locator('#product-title').fill('Owner pending product fixture');
    await submit('ذخیره پیش نویس','/admin/products/edit');
    // The preceding language-settings flow intentionally renamed Deutsch.
    await expect(page.locator('#product-locale option:checked')).toContainText('Deutsch geändert');
    const productPublish=await formFields(formByButton('انتشار فقط Deutsch geändert'));
    await get('/admin/site/edit',siteParams);
    await page.locator('#site-title').fill('Owner pending page fixture');
    await submit('ذخیره پیش نویس','/admin/site/edit');
    const sitePublish=await formFields(formByButton('انتشار پیش نویس'));
    await get('/admin/appearance',{preview:'mira'});
    const appearance=await formFields(formByButton('ذخیره استایل'));
    expect(appearance.theme).toBe('mira');
    await get('/admin/site/seo');
    const seo={...await formFields(formByButton('ذخیره تنظیمات سئو')),origin:'https://role-fixture.example'};
    await get('/admin/site/languages',{edit:'de'});
    const languageNew={...await formFields(formByButton('افزودن زبان')),code:'fr',label:'Français',direction:'ltr'};
    const languageEdit={...await formFields(formByButton('ذخیره تنظیمات زبان')),label:'Role language fixture'};

    // A genuinely unused synthetic 2×2 image can be removed by the owner,
    // so a 403 after demotion cannot be explained by a reference conflict.
    await get('/admin/site/media');
    const image=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP4v1hS8tJNBuPsN7UBqwAulgaB0sjMYQAAAABJRU5ErkJggg==','base64');
    const uploadToken=await page.locator('form:has(#media-image) [name=_csrf]').inputValue();
    await page.locator('#media-label').fill('Role unused fixture');
    await page.locator('#media-image').setInputFiles({name:'role-fixture.png',mimeType:'image/png',buffer:image});
    await submit('افزودن فایل','/admin/site/media');
    const mediaCard=page.locator('.media-card').filter({hasText:'Role unused fixture'});
    await expect(mediaCard).toHaveCount(1);
    const mediaRemove=await formFields(mediaCard.locator('form'));
    const mediaId=mediaRemove.id;
    await mediaCard.getByRole('link',{name:'فراداده و ارجاع Role unused fixture'}).click();
    const mediaEdit={...await formFields(formByButton('ذخیره فراداده')),label:'Role forbidden label'};
    const privateMedia=route('/media',{id:mediaId});
    expect((await request.get(privateMedia,{maxRedirects:0})).status()).toBe(404);

    await get('/admin/products/import');
    const source=JSON.parse(await fs.readFile('docs/catalog-seed.json','utf8'));
    source.revision=99;
    source.products=[{id:'be123100-1302-4000-8000-000000009900',status:'approved',version:1,created_at:'2026-12-29T00:00:00Z',updated_at:'2026-12-29T00:00:00Z',values:{name_fa:'Role import fixture',code:'ROLE-IMPORT',slug:'role-import-fixture',category:'category_2',short_description:'synthetic',packaging:[]}}];
    const raw=Buffer.from(JSON.stringify(source));
    const upload={name:'role-import.json',mimeType:'application/json',buffer:raw};
    const importToken=await page.locator('#entry-upload-form [name=_csrf]').inputValue();
    const chunkToken=await page.locator('#entry-upload-form').getAttribute('data-upload-token');
    await page.locator('#catalog').setInputFiles(upload);
    await submit('بررسی فایل','/admin/products/import');
    await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('ROLE-IMPORT');
    const commit=await formFields(formByButton('ثبت اطلاعات تایید شده'));
    const digest=createHash('sha256').update(raw).digest('hex');
    const start={_csrf:chunkToken,size:String(raw.length),digest};
    const begun=await page.request.post(route('/admin/products/import/upload/start'),{form:start});
    expect(begun.status()).toBe(200);const stage=await begun.json();
    expect(stage.offset).toBe(0);
    expect(raw.length).toBeLessThan(stage.chunk_bytes);
    const chunk={_csrf:chunkToken,id:stage.id,offset:'0',digest,chunk:{name:'chunk.bin',mimeType:'application/octet-stream',buffer:raw}};
    const appended=await page.request.post(route('/admin/products/import/upload/chunk'),{multipart:chunk});
    expect(appended.status()).toBe(200);expect((await appended.json()).offset).toBe(raw.length);

    // The database role changes while the authenticated session and its
    // original owner-issued form tokens remain present.
    console.log('Role fixture: authentic owner forms and complete private chunk staged.');
    fixture('demote');
    const deniedBaseline=snapshot();
    for(const path of ['/admin/appearance','/admin/site/seo','/admin/site/languages','/admin/products/import']){
      const r=await page.request.get(route(path),{maxRedirects:0});expect(r.status(),path).toBe(403);
    }
    await unauthorized(route('/admin/products/publish',productParams),productPublish);
    await unauthorized(route('/admin/site/publish',siteParams),sitePublish);
    await unauthorized(route('/admin/appearance'),appearance);
    await unauthorized(route('/admin/site/seo'),seo);
    await unauthorized(route('/admin/site/languages'),languageNew);
    await unauthorized(route('/admin/site/languages/edit'),languageEdit);
    await unauthorized(route('/admin/site/media'),{_csrf:uploadToken,label:'Role forbidden upload',image:{name:'fixture.png',mimeType:'image/png',buffer:image}},'multipart');
    await unauthorized(route('/admin/site/media/edit'),mediaEdit);
    await unauthorized(route('/admin/site/media/remove'),mediaRemove);
    await unauthorized(route('/admin/products/import'),{_csrf:importToken,catalog:upload},'multipart');
    await unauthorized(route('/admin/products/import/commit'),commit);
    await unauthorized(route('/admin/products/import/upload/start'),start);
    await unauthorized(route('/admin/products/import/upload/chunk'),chunk,'multipart');
    await unauthorized(route('/admin/products/import/upload/finish'),{_csrf:chunkToken,id:stage.id});
    expect(snapshot()).toEqual(deniedBaseline);
    expect(await state(publicProduct)).toBe(beforeProduct);
    expect(await state(publicPage)).toBe(beforePage);
    console.log('Role fixture: owner-only authorization denials preserve every snapshot.');

    await get('/admin');
    await expect(page.getByRole('heading',{name:'حساب ویراستار',exact:true})).toBeVisible();
    await expect(page.locator('#settings-nav')).toHaveCount(0);
    await expect(page.getByRole('link',{name:'تنظیم ظاهر'})).toHaveCount(0);
    await page.screenshot({path:testInfo.outputPath('editor-dashboard-desktop.png'),fullPage:true});
    await get('/admin/products');
    await expect(page.getByRole('link',{name:'ورود JSON'})).toHaveCount(0);
    await expect(page.locator('#catalog-table')).toHaveAttribute('data-table-ready','true');
    const targetLookup=await page.request.get(route('/admin/site/product-targets',{q:'FIXTURE-001'}));
    expect(targetLookup.status()).toBe(200);expect((await targetLookup.json()).rows.map(row=>row.id)).toEqual([productId]);
    await get('/admin/site/media',{edit:mediaId});
    await expect(page.getByRole('heading',{name:'فراداده و کاربرد: Role unused fixture'})).toBeVisible();
    await expect(page.getByRole('button',{name:'افزودن فایل',exact:true})).toHaveCount(0);
    await expect(page.getByRole('button',{name:'ذخیره فراداده',exact:true})).toHaveCount(0);
    await expect(page.getByRole('button',{name:'خروج از کتابخانه',exact:true})).toHaveCount(0);
    await expect(page.locator('#media-detail').getByRole('link',{name:'بازگشت',exact:true})).toBeVisible();
    const privateRead=await page.request.get(privateMedia);expect(privateRead.status()).toBe(200);
    expect(await privateRead.body()).toEqual(image);

    // Actual allowed editor tasks: save a new draft and view it privately.
    await get('/admin/products/edit',productParams);
    await expect(page.getByRole('button',{name:/^انتشار/})).toHaveCount(0);
    await page.locator('#product-title').fill('Editor draft product fixture');
    const invalidProduct=await page.request.post(route('/admin/products/edit',productParams),{form:{...await formFields(formByButton('ذخیره پیش نویس')),_csrf:'invalid'},maxRedirects:0});
    expect(invalidProduct.status()).toBe(403);
    expect(snapshot()).toEqual(deniedBaseline);
    await submit('ذخیره پیش نویس','/admin/products/edit');
    await expect(page.locator('#product-title')).toHaveValue('Editor draft product fixture');
    await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
    await expect(page.locator('article[lang=de]')).toContainText('Editor draft product fixture');
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
    expect((await page.request.get(route('/admin/products/preview',productParams))).headers()['cache-control']).toContain('no-store');
    expect((await request.get(route('/admin/products/preview',productParams),{maxRedirects:0})).status()).toBe(303);
    expect(await state(publicProduct)).toBe(beforeProduct);

    await get('/admin/site/edit',siteParams);
    await expect(page.getByRole('button',{name:/^انتشار/})).toHaveCount(0);
    await page.locator('#site-title').fill('Editor draft page fixture');
    const beforeInvalidSite=snapshot();
    const invalidSite=await page.request.post(route('/admin/site/edit',siteParams),{form:{...await formFields(formByButton('ذخیره پیش نویس')),_csrf:'invalid'},maxRedirects:0});
    expect(invalidSite.status()).toBe(403);
    expect(snapshot()).toEqual(beforeInvalidSite);
    await submit('ذخیره پیش نویس','/admin/site/edit');
    await expect(page.locator('#site-title')).toHaveValue('Editor draft page fixture');
    await page.setViewportSize({width:390,height:844});
    await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
    await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
    await page.screenshot({path:testInfo.outputPath('editor-draft-mobile.png'),fullPage:true});
    const audit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(audit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
    await expect(page.locator('article')).toContainText('Editor draft page fixture');
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
    expect((await page.request.get(route('/admin/site/preview',siteParams))).headers()['cache-control']).toContain('no-store');
    expect((await request.get(route('/admin/site/preview',siteParams),{maxRedirects:0})).status()).toBe(303);
    expect(await state(publicPage)).toBe(beforePage);
    const allowed=snapshot();
    expect(allowed.nk_product_revisions.count).toBe(deniedBaseline.nk_product_revisions.count+1);
    expect(allowed.nk_site_revisions.count).toBe(deniedBaseline.nk_site_revisions.count+1);
    for(const table of ['nk_products','nk_product_sources','nk_catalog_imports','nk_settings','nk_languages','nk_site_media','nk_product_routes','nk_site_routes'])
      expect(allowed[table],table).toEqual(deniedBaseline[table]);

    // Disable must revoke the observed session, not revive it on re-enable.
    fixture('disable');
    const disabled=await page.request.get(route('/admin'),{maxRedirects:0});expect(disabled.status()).toBe(303);
    expect(disabled.headers().location).toContain('%2Flogin');
    expect((await page.request.get(privateMedia,{maxRedirects:0})).status()).toBe(404);
    fixture('enable');
    expect((await page.request.get(route('/admin'),{maxRedirects:0})).status()).toBe(303);
    // Reauthentication is allowed only through an actual new editor login.
    await get('/login');
    await page.locator('#username').fill('qa-role-only-fixture');
    await page.locator('#password').fill('Synthetic-role-only-2026!');
    await submit('ورود','/login');
    await expect(page.getByRole('heading',{name:'حساب ویراستار',exact:true})).toBeVisible();
    await submit('خروج','/logout');
    await expect(page.getByRole('heading',{name:'ورود به نیکسا پینت تست'})).toBeVisible();
    expect((await page.request.get(route('/admin'),{maxRedirects:0})).status()).toBe(303);
    fixture('disable');
    const ownerStillAllowed=await ownerPage.request.get(route('/admin/appearance'),{maxRedirects:0});
    expect(ownerStillAllowed.status()).toBe(200);
    expect(external).toEqual([]);expect(failed).toEqual([]);expect(errors).toEqual([]);
    console.log('PASS: owner-issued CSRF forms denied after demotion; 4 GET + 14 owner-only POST + 2 invalid-CSRF editor denials, exact DB snapshot, two real editor drafts, public unchanged, disabled session revoked and reauthentication required.');
  }finally{await context.close();}
}
