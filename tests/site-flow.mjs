import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
const route=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
export async function testSite({page,request},testInfo){
  const navigate=(key,locale='de')=>page.goto(route('/admin/site/edit',{key,locale}));
  const publicPath=(slug,locale='de')=>route('/page',{locale,slug});
  // A click alone is not a commit barrier in WebKit. Wait for the exact POST
  // response and the resulting document before an API request races the form.
  const submit=async(name,path,status=303)=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===path),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name,exact:true}).click(),
    ]);
    expect(response.status()).toBe(status);
  };
  const saveDraft=async(path,field)=>{
    const version=page.locator(`form:has(${field}) input[name=version]`);
    const before=await version.inputValue();
    expect(before).toMatch(/^\d+$/);
    await submit('ذخیره پیش نویس',path);
    await expect(version).toHaveValue(String(Number(before)+1));
  };
  const publish=async(name='انتشار پیش نویس',path='/admin/site/publish')=>{
    await submit(name,path);
    await expect(page.getByRole('table',{name:path.includes('/products/')?'تاریخچه ترجمه':'تاریخچه صفحه'})).toBeVisible();
  };

  await page.goto(route('/admin/site/languages'));
  await page.locator('#language-code').fill('de');
  await page.locator('#language-label').fill('Deutsch');
  await submit('افزودن زبان','/admin/site/languages');
  await expect(page.getByRole('table',{name:'زبان ها'})).toContainText('Deutsch');
  expect((await page.request.post(route('/admin/site/languages'),{form:{code:'xx',label:'X',direction:'ltr'}})).status()).toBe(403);
  const productId='be123100-1302-4000-8000-000000000001';
  await page.goto(route('/admin/products/edit',{id:productId,locale:'de'}));
  await page.locator('#product-title').fill('Deutsches Testprodukt');
  await page.locator('#slug').fill('testprodukt');
  await page.locator('#description').fill('Testprodukt Beschreibung');
  await saveDraft('/admin/products/edit','#product-title');
  await publish('انتشار فقط Deutsch','/admin/products/publish');
  const canonicalOrigin='https://fixture.example';
  const absolute=(path)=>new URL(path,canonicalOrigin).href;
  const checkSeo=async(path,variants)=>{
    await page.goto(path);
    await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href',absolute(path));
    await expect(page.locator('meta[name=robots]')).toHaveCount(0);
    await expect(page.locator('link[rel=alternate][hreflang]')).toHaveCount(Object.keys(variants).length);
    for(const [locale,target] of Object.entries(variants))await expect(page.locator('link[rel=alternate][hreflang="'+locale+'"]')).toHaveAttribute('href',absolute(target));
  };
  const germanProduct=route('/product',{locale:'de',slug:'testprodukt'});
  const englishProduct=route('/product',{locale:'en',slug:'english-fixture-new'});
  const englishCatalog=route('/products',{locale:'en'}),germanCatalog=route('/products',{locale:'de'}),persianCatalog=route('/products',{locale:'fa'});
  const initialCatalog=await page.goto(englishCatalog);
  expect(initialCatalog.headers()['x-robots-tag']).toContain('noindex');
  await expect(page.locator('link[rel=canonical]')).toHaveCount(0);
  const initialProduct=await page.goto(germanProduct);
  expect(initialProduct.headers()['x-robots-tag']).toContain('noindex');
  await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  await expect(page.locator('link[rel=canonical]')).toHaveCount(0);
  await page.goto(route('/admin/site/seo'));
  const seoForm=page.locator('form:has(#canonical-origin)');
  const seoToken=await seoForm.locator('[name=_csrf]').inputValue();
  expect((await request.get(route('/admin/site/seo'),{maxRedirects:0})).status()).toBe(303);
  expect((await page.request.post(route('/admin/site/seo'),{form:{origin:canonicalOrigin,expected:''}})).status()).toBe(403);
  const badOrigin=await page.request.post(route('/admin/site/seo'),{form:{_csrf:seoToken,origin:'https://fixture.example/path',expected:''},maxRedirects:0});
  expect(badOrigin.status()).toBe(409);
  await page.locator('#canonical-origin').fill(canonicalOrigin);
  await submit('ذخیره تنظیمات سئو','/admin/site/seo');
  await expect(page.locator('#canonical-origin')).toHaveValue(canonicalOrigin);
  await page.screenshot({path:testInfo.outputPath('seo-settings-desktop.png'),fullPage:true});
  const staleOrigin=await page.request.post(route('/admin/site/seo'),{form:{_csrf:seoToken,origin:'https://different.example',expected:''},maxRedirects:0});
  expect(staleOrigin.status()).toBe(409);
  await checkSeo(germanProduct,{de:germanProduct,en:englishProduct});
  await checkSeo(englishProduct,{de:germanProduct,en:englishProduct});
  await checkSeo(englishCatalog,{de:germanCatalog,en:englishCatalog});
  await checkSeo(germanCatalog,{de:germanCatalog,en:englishCatalog});
  const emptyCatalog=await page.goto(persianCatalog);
  expect(emptyCatalog.headers()['x-robots-tag']).toContain('noindex');
  await expect(page.locator('link[rel=canonical],link[rel=alternate][hreflang]')).toHaveCount(0);
  const spoofCatalog=await request.get(englishCatalog,{headers:{Host:'forged.example','X-Forwarded-Host':'other.example'}});
  expect(spoofCatalog.status()).toBe(200);
  expect(await spoofCatalog.text()).toContain('https://fixture.example/index.php');
  expect(await spoofCatalog.text()).not.toContain('forged.example');
  expect(await spoofCatalog.text()).not.toContain('other.example');
  const spoof=await request.get(germanProduct,{headers:{Host:'forged.example'}});
  expect(spoof.status()).toBe(200);
  expect(await spoof.text()).toContain('https://fixture.example/index.php');
  expect(await spoof.text()).not.toContain('forged.example');
  await navigate('about');
  await expect(page.locator('#site-locale')).toHaveValue('de');
  const fill=async(title,slug,body)=>{
    await page.locator('#site-title').fill(title);await page.locator('#site-slug').fill(slug);
    await page.locator('#site-body').fill(body);await saveDraft('/admin/site/edit','#site-title');
  };
  await fill('Über uns','uber-uns','German fixture <script>alert(1)</script>');
  await expect(page.getByRole('link',{name:'پیش نمایش',exact:true})).toBeVisible();
  expect((await request.get(publicPath('uber-uns'))).status()).toBe(404);
  const privatePreview=await request.get(route('/admin/site/preview',{key:'about',locale:'de'}),{maxRedirects:0});
  expect(privatePreview.status()).toBe(303);
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('html')).toHaveAttribute('lang','de');
  await expect(page.locator('html')).toHaveAttribute('dir','ltr');
  await expect(page.locator('article')).toContainText('<script>alert(1)</script>');
  await expect(page.locator('article script')).toHaveCount(0);
  await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await publish();
  expect((await request.get(publicPath('uber-uns'))).status()).toBe(200);
  expect((await request.get(publicPath('uber-uns','fa'))).status()).toBe(404);
  await checkSeo(publicPath('uber-uns'),{de:publicPath('uber-uns')});
  await navigate('about','en');await fill('About fixture','about-fixture','English about');await publish();
  const englishAbout=publicPath('about-fixture','en');
  await checkSeo(englishAbout,{en:englishAbout,de:publicPath('uber-uns')});
  await checkSeo(publicPath('uber-uns'),{en:englishAbout,de:publicPath('uber-uns')});
  await page.goto(route('/admin/site/media'));
  await page.locator('#media-label').fill('Fixture logo');
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgMGgHAADrALid2Cn5AAAAAElFTkSuQmCC','base64');
  await page.locator('#media-image').setInputFiles({name:'logo.png',mimeType:'image/png',buffer:png});
  await submit('افزودن فایل','/admin/site/media');
  await expect(page.getByRole('img',{name:'Fixture logo'})).toBeVisible();
  const mediaUrl=await page.getByRole('img',{name:'Fixture logo'}).getAttribute('src');
  expect((await request.get(mediaUrl)).status()).toBe(404);
  expect((await page.request.get(mediaUrl)).status()).toBe(200);
  expect(await page.getByRole('img',{name:'Fixture logo'}).evaluate(img=>img.naturalWidth)).toBe(1);
  expect((await request.get(mediaUrl,{headers:{'If-None-Match':'*'}})).status()).toBe(404);
  const privateLogo=await page.request.get(mediaUrl,{headers:{'If-None-Match':'*'}});
  expect(privateLogo.status()).toBe(200);expect(privateLogo.headers().etag).toBeUndefined();
  const orphanPng=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGPUtMlkYGBgYmBgYGBgAAAJkgDSXzRx9gAAAABJRU5ErkJggg==','base64');
  const addOrphan=async()=>{
    await page.locator('#media-label').fill('Fixture unused');
    await page.locator('#media-image').setInputFiles({name:'unused.png',mimeType:'image/png',buffer:orphanPng});
    await submit('افزودن فایل','/admin/site/media');
    await expect(page.getByRole('img',{name:'Fixture unused'})).toBeVisible();
    return await page.getByRole('img',{name:'Fixture unused'}).getAttribute('src');
  };
  const orphanUrl=await addOrphan();
  const orphanCard=page.locator('.media-card').filter({has:page.getByRole('img',{name:'Fixture unused'})});
  const removalToken=await orphanCard.locator('input[name=_csrf]').inputValue();
  const orphanId=new URL(orphanUrl,'http://localhost').searchParams.get('id');
  const logoId=new URL(mediaUrl,'http://localhost').searchParams.get('id');
  expect((await page.request.get(route('/admin/site/media/remove'))).status()).toBe(405);
  expect((await page.request.post(route('/admin/site/media/remove'),{form:{id:orphanId}})).status()).toBe(403);
  const removeOrphan=async()=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/site/media/remove'),
      page.waitForEvent('domcontentloaded'),
      orphanCard.getByRole('button',{name:'خروج از کتابخانه'}).click(),
    ]);
    expect(response.status()).toBe(303);
    await expect(page.getByRole('img',{name:'Fixture unused'})).toHaveCount(0);
  };
  await removeOrphan();
  expect((await page.request.get(orphanUrl)).status()).toBe(404);
  const restoredUrl=await addOrphan();expect(restoredUrl).not.toBe(orphanUrl);
  await removeOrphan();
  const referencedDoc=page.locator('.media-card').filter({hasText:'Fixture TDS'});
  const docUrl=await referencedDoc.locator('a[data-media-file]').getAttribute('href');
  const docId=new URL(docUrl,'http://localhost').searchParams.get('id');
  await expect(referencedDoc.getByRole('button',{name:'خروج از کتابخانه'})).toHaveCount(0);
  const forgedDoc=await page.request.post(route('/admin/site/media/remove'),{form:{id:docId,_csrf:removalToken},maxRedirects:0});
  expect(forgedDoc.status()).toBe(409);
  await page.screenshot({path:testInfo.outputPath('media-library-desktop.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('media-library-mobile.png'),fullPage:true});
  await page.setViewportSize({width:1440,height:900});
  await page.locator('#media-label').fill('Rejected');
  await page.locator('#media-image').setInputFiles({name:'fake.png',mimeType:'image/png',buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"></svg>')});
  await submit('افزودن فایل','/admin/site/media',409);
  await expect(page.locator('body')).toContainText('تنها تصویر معتبر');
  await navigate('layout');
  await page.locator('#site-logo').selectOption({label:'Fixture logo'});
  await page.locator('#site-brand').fill('Fixture Paint');
  await page.locator('#site-tagline').fill('Test site');
  await page.locator('#site-phone').fill('+49 123 456');
  await page.locator('#site-email').fill('test@example.invalid');
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await expect(page.getByRole('tabpanel',{name:'هدر'})).toBeVisible();
  await page.locator('#header-label-0').fill('Über uns');
  await page.locator('#header-target-0').selectOption('about');
  await page.locator('#header-label-1').fill('Kontakt');
  await page.locator('#header-target-1').selectOption('contact');
  await page.locator('#header-label-2').fill('Produkte');
  await page.getByText('زیرمنوهای گروه 3',{exact:true}).click();
  await page.locator('#header-2-child-label-0').fill('Testprodukt');
  await page.locator('#header-2-child-target-0').selectOption('product:'+productId);
  await page.locator('#external-label-0').fill('Partner');
  await page.locator('#external-url-0').fill('https://example.invalid/partner');
  await page.getByRole('tab',{name:'فوتر',exact:true}).click();
  await page.locator('#footer-label-0').fill('Über uns');
  await page.locator('#footer-target-0').selectOption('about');
  await saveDraft('/admin/site/edit','#site-brand');
  const draftRef=await page.request.post(route('/admin/site/media/remove'),{form:{id:logoId,_csrf:removalToken},maxRedirects:0});
  expect(draftRef.status()).toBe(409);
  await publish();
  await page.goto(publicPath('uber-uns'));
  await expect(page.locator('header .site-brand')).toHaveText('Fixture Paint');
  await expect(page.locator('.site-logo')).toBeVisible();
  const mediaResponse=await request.get(mediaUrl);expect(mediaResponse.status()).toBe(200);expect(mediaResponse.headers()['content-type']).toBe('image/png');
  const logoTag=mediaResponse.headers().etag;expect(logoTag).toMatch(/^"[a-f0-9]{64}"$/);
  const same=await request.get(mediaUrl,{headers:{'If-None-Match':logoTag}});expect(same.status()).toBe(304);expect((await same.body()).length).toBe(0);
  expect((await request.get(mediaUrl,{headers:{'If-None-Match':'"different"'}})).status()).toBe(200);
  expect(mediaResponse.headers()['cache-control']).toContain('no-store');
  await expect(page.locator('header nav > a')).toHaveCount(1); // unpublished contact omitted
  await expect(page.locator('.site-partners a')).toHaveAttribute('href','https://example.invalid/partner');
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await expect(page.getByRole('link',{name:'Testprodukt'})).toBeVisible();
  await page.getByRole('link',{name:'Testprodukt'}).click();
  await expect(page.locator('h1')).toHaveText('Deutsches Testprodukt');
  await expect(page.locator('header .site-logo')).toBeVisible();
  await page.goto(publicPath('uber-uns'));
  await expect(page.locator('footer nav a')).toHaveCount(1);
  await page.screenshot({path:testInfo.outputPath('site-published-de.png'),fullPage:true});
  await navigate('about');
  const editForm=page.locator('form:has(#site-title)');
  const oldVersion=await editForm.locator('input[name=version]').inputValue();
  const csrf=await editForm.locator('input[name=_csrf]').inputValue();
  await fill('Über uns neu','unternehmen','Revised content');
  const committedVersion=String(Number(oldVersion)+1);
  await expect(editForm.locator('input[name=version]')).toHaveValue(committedVersion);
  const stale=await page.request.post(route('/admin/site/edit',{key:'about',locale:'de'}),{
    maxRedirects:0,form:{_csrf:csrf,version:oldVersion,title:'Stale',slug:'stale',body:'Stale'},
  });
  expect(stale.status()).toBe(409);
  expect(await stale.text()).toContain('نسخه تغییر کرده است');
  await navigate('about');
  await expect(editForm.locator('input[name=version]')).toHaveValue(committedVersion);
  await expect(page.locator('#site-title')).toHaveValue('Über uns neu');
  await expect(page.locator('#site-slug')).toHaveValue('unternehmen');
  await expect(page.locator('#site-body')).toHaveValue('Revised content');
  await expect(page.getByRole('table',{name:'تاریخچه صفحه'}).locator('tbody tr')).toHaveCount(2);
  const stillPublished=await request.get(publicPath('uber-uns'),{maxRedirects:0});
  expect(stillPublished.status()).toBe(200);
  expect(await stillPublished.text()).not.toContain('Über uns neu');
  expect((await request.get(publicPath('unternehmen'))).status()).toBe(404);
  expect((await request.get(publicPath('stale'))).status()).toBe(404);
  await publish();
  const redirect=await request.get(publicPath('uber-uns'),{maxRedirects:0});
  expect(redirect.status()).toBe(301);expect(redirect.headers().location).toContain('unternehmen');
  await checkSeo(publicPath('unternehmen'),{en:englishAbout,de:publicPath('unternehmen')});
  await expect(page.locator('header nav > a')).toHaveAttribute('href',/unternehmen/);
  await expect(page.locator('h1')).toHaveText('Über uns neu');
  await navigate('about');
  await publish('انتشار نسخه 1');
  const rollback=await request.get(publicPath('unternehmen'),{maxRedirects:0});expect(rollback.status()).toBe(301);
  await page.goto(publicPath('uber-uns'));await expect(page.locator('h1')).toHaveText('Über uns');
  // Publish a separate RTL home and keep the German version independent.
  await navigate('home','fa');await fill('خانه آزمایشی','خانه','محتوای آزمایشی');await publish();
  await page.goto(route('/'));await expect(page.locator('html')).toHaveAttribute('dir','rtl');await expect(page.locator('h1')).toHaveText('خانه آزمایشی');
  await navigate('layout');
  await page.locator('#site-logo').selectOption('');
  await saveDraft('/admin/site/edit','#site-brand');await publish();
  const revoked=await request.get(mediaUrl,{headers:{'If-None-Match':logoTag}});
  expect(revoked.status()).toBe(404);expect(revoked.headers().etag).toBeUndefined();
  const historical=await page.request.post(route('/admin/site/media/remove'),{form:{id:logoId,_csrf:removalToken},maxRedirects:0});
  expect(historical.status()).toBe(409);expect(await historical.text()).toContain('تاریخچه');
  await publish('انتشار نسخه 1');
  expect((await request.get(mediaUrl)).status()).toBe(200);
  for(const width of [390,768,1440]){
    await page.setViewportSize({width,height:900});await page.waitForTimeout(250);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), 'layout editor '+width).toBeTruthy();
    expect(await page.evaluate(()=>[...document.querySelectorAll('.btn')].filter(e=>e.getBoundingClientRect().width>0).every(e=>{const s=getComputedStyle(e);return s.alignItems==='center'&&s.justifyContent==='center'&&s.textAlign==='center'}))).toBeTruthy();
    if(width>=768)expect(await page.evaluate(()=>{const n=document.querySelector('.sidebar>nav').getBoundingClientRect();const m=document.querySelector('.admin-main').getBoundingClientRect();return m.right<=n.left+1&&Math.abs(m.left)<=1}), 'no sidebar overlap '+width).toBeTruthy();
    for(const name of ['هویت برند','هدر','فوتر']){
      await page.getByRole('tab',{name,exact:true}).click();
      await expect(page.getByRole('tabpanel',{name,exact:true})).toBeVisible();
      expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
    }
    await page.getByRole('tab',{name:'هویت برند',exact:true}).click();
    await page.screenshot({path:testInfo.outputPath('layout-editor-'+width+'.png'),fullPage:false});
  }
  const audit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(audit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
  await page.setViewportSize({width:390,height:844});await page.goto(publicPath('uber-uns'));
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('site-mobile-de.png'),fullPage:true});

  // Language settings are independent of content history and the Persian admin.
  await page.setViewportSize({width:1440,height:900});
  await page.goto(route('/admin/site/languages'));
  await page.getByRole('link',{name:'ویرایش زبان de'}).click();
  const languageForm=page.locator('form:has(#edit-language-label)');
  const oldLanguage={
    _csrf:await languageForm.locator('[name=_csrf]').inputValue(),
    code:'de',label:'Deutsch',direction:'ltr',enabled:'1',sort_order:'100',
    expected:await languageForm.locator('[name=expected]').inputValue(),
  };
  expect((await page.request.get(route('/admin/site/languages/edit'))).status()).toBe(405);
  expect((await page.request.post(route('/admin/site/languages/edit'),{form:{...oldLanguage,_csrf:'invalid'}})).status()).toBe(403);
  await page.locator('#edit-language-label').fill('Deutsch geändert');
  await page.locator('#edit-language-direction').selectOption('rtl');
  await page.locator('#edit-language-order').fill('5');
  await page.locator('#edit-language-enabled').selectOption('0');
  await submit('ذخیره تنظیمات زبان','/admin/site/languages/edit');
  await expect(page.locator('#edit-language-enabled')).toHaveValue('0');
  await expect(page.getByRole('table',{name:'زبان ها'}).locator('tbody tr').nth(1)).toContainText('Deutsch geändert');
  await expect(page.getByRole('table',{name:'زبان ها'}).locator('tbody tr').nth(1)).toContainText('غیرفعال');
  const staleLanguage=await page.request.post(route('/admin/site/languages/edit'),{form:oldLanguage,maxRedirects:0});
  expect(staleLanguage.status()).toBe(409);expect(await staleLanguage.text()).toContain('تنظیمات زبان تغییر کرده است');
  expect((await request.get(publicPath('uber-uns'))).status()).toBe(404);
  expect((await request.get(publicPath('unternehmen'),{maxRedirects:0})).status()).toBe(404);
  expect((await request.get(route('/product',{locale:'de',slug:'testprodukt'}))).status()).toBe(404);
  expect((await request.get(route('/',{locale:'de'}))).status()).toBe(404);
  expect((await request.get(mediaUrl,{headers:{'If-None-Match':logoTag}})).status()).toBe(404);
  expect((await page.request.get(route('/admin/site/edit',{key:'about',locale:'de'}))).status()).toBe(404);
  expect((await page.request.get(route('/admin/products/edit',{id:productId,locale:'de'}))).status()).toBe(404);
  expect((await request.get(route('/'))).status()).toBe(200);
  // The English routes remain published, but disabled German alternates vanish.
  expect((await request.get(germanCatalog)).status()).toBe(404);
  const disabledLanguageUrl=page.url();
  await checkSeo(englishCatalog,{en:englishCatalog});
  await checkSeo(englishProduct,{en:englishProduct});
  await expect(page.locator('.site-language a[hreflang=de]')).toHaveCount(0);
  await checkSeo(englishAbout,{en:englishAbout});
  await expect(page.locator('.site-language a[hreflang=de]')).toHaveCount(0);
  await page.goto(disabledLanguageUrl);
  await page.screenshot({path:testInfo.outputPath('languages-desktop.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('languages-mobile.png'),fullPage:true});
  const languageAudit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(languageAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
  await page.locator('#edit-language-enabled').selectOption('1');
  await submit('ذخیره تنظیمات زبان','/admin/site/languages/edit');
  await expect(page.locator('#edit-language-enabled')).toHaveValue('1');
  await page.goto(publicPath('uber-uns'));await expect(page.locator('html')).toHaveAttribute('dir','rtl');
  await expect(page.locator('h1')).toHaveText('Über uns');
  expect((await request.get(publicPath('unternehmen'),{maxRedirects:0})).status()).toBe(301);
  expect((await request.get(route('/product',{locale:'de',slug:'testprodukt'}))).status()).toBe(200);
  expect((await request.get(mediaUrl)).status()).toBe(200);
  await checkSeo(englishProduct,{en:englishProduct,de:germanProduct});
  await checkSeo(englishAbout,{en:englishAbout,de:publicPath('uber-uns')});
  await page.goto(route('/admin/site/languages',{edit:'de'}));
  await page.locator('#edit-language-direction').selectOption('ltr');
  await submit('ذخیره تنظیمات زبان','/admin/site/languages/edit');
  await page.goto(publicPath('uber-uns'));await expect(page.locator('html')).toHaveAttribute('dir','ltr');
  await navigate('about');await expect(page.getByRole('table',{name:'تاریخچه صفحه'}).locator('tbody tr')).toHaveCount(2);

  await page.goto(route('/admin/site/media',{edit:logoId}));
  await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('Fixture Paint');
  await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('لوگو');
  await page.screenshot({path:testInfo.outputPath('media-usage-mobile.png'),fullPage:true});
  await page.goto(route('/admin/site/languages',{edit:'fa'}));
  const sourceForm=page.locator('form:has(#edit-language-label)');
  const sourceLanguage={
    _csrf:await sourceForm.locator('[name=_csrf]').inputValue(),
    expected:await sourceForm.locator('[name=expected]').inputValue(),
    code:'fa',label:await page.locator('#edit-language-label').inputValue(),direction:'rtl',enabled:'0',sort_order:'0',
  };
  await expect(page.locator('#edit-language-enabled')).toHaveAttribute('readonly','');
  const forbidden=await page.request.post(route('/admin/site/languages/edit'),{form:sourceLanguage,maxRedirects:0});
  expect(forbidden.status()).toBe(409);expect(await forbidden.text()).toContain('زبان منبع فارسی');
  expect((await page.request.post(route('/admin/site/languages/edit'),{form:{...sourceLanguage,enabled:'1',direction:'ltr'},maxRedirects:0})).status()).toBe(409);
  expect((await request.get(route('/'))).status()).toBe(200);
  await page.goto(route('/admin/site/seo'));await page.locator('#canonical-origin').fill('');
  await submit('ذخیره تنظیمات سئو','/admin/site/seo');
  await page.goto(germanProduct);await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  await expect(page.locator('link[rel=canonical]')).toHaveCount(0);
  await expect(page.locator('link[rel=alternate][hreflang]')).toHaveCount(0);
  await page.goto(route('/admin/site/seo'));await page.locator('#canonical-origin').fill(canonicalOrigin);
  await submit('ذخیره تنظیمات سئو','/admin/site/seo');
  await checkSeo(germanProduct,{de:germanProduct,en:englishProduct});
  await page.screenshot({path:testInfo.outputPath('seo-public-mobile.png'),fullPage:true});

  // Reorder actual sibling rows with the keyboard; the entire header group
  // (and all child destinations) must move together as one node.
  await page.setViewportSize({width:1440,height:900});
  await navigate('privacy');await fill('Datenschutz','datenschutz','Privacy fixture');await publish();
  await navigate('layout');
  await page.locator('#site-logo').selectOption({label:'Fixture logo'});
  const layoutForm=page.locator('form:has(#site-brand)');
  const beforeMenu=await layoutForm.locator('[name=version]').inputValue();
  const menuToken=await layoutForm.locator('[name=_csrf]').inputValue();
  const forgedMenu=async(fields)=>page.request.post(route('/admin/site/edit',{key:'layout',locale:'de'}),{
    maxRedirects:0,form:{_csrf:menuToken,version:beforeMenu,brand:'Fixture Paint',layout_complete:'1',...fields}
  });
  const missing=await forgedMenu({layout_complete:'0'});expect(missing.status()).toBe(409);expect(await missing.text()).toContain('فرم کامل دریافت نشده');
  const duplicateOrder=await forgedMenu({'header[0][label]':'A','header[0][target]':'about','header[0][position]':'0',
    'header[1][label]':'B','header[1][target]':'home','header[1][position]':'0'});
  expect(duplicateOrder.status()).toBe(409);expect(await duplicateOrder.text()).toContain('ترتیب پیوندها');
  const unknownTarget=await forgedMenu({'header[0][label]':'Missing','header[0][target]':'product:be123100-1302-4000-8000-000000009999','header[0][position]':'0'});
  expect(unknownTarget.status()).toBe(409);expect(await unknownTarget.text()).toContain('محصول مقصد یافت نشد');
  await expect(layoutForm.locator('[name=version]')).toHaveValue(beforeMenu);
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await page.getByText('زیرمنوهای گروه 3',{exact:true}).click();
  await page.locator('#header-2-child-label-1').fill('Datenschutz');
  await page.locator('#header-2-child-target-1').selectOption('privacy');
  await page.locator('#header-2-child-label-2').fill('Nicht veröffentlicht');
  await page.locator('#header-2-child-target-2').selectOption('terms');
  const shiftUp=async(selector)=>{
    // Use the nearest data-menu-row, not a parent group.
    const trigger=page.locator(selector).locator('xpath=ancestor::*[@data-menu-row][1]').locator(':scope > [data-menu-controls] button[data-menu-shift="-1"]');
    await trigger.focus();await trigger.press('Enter');
    await expect(page.locator('#menu-reorder-status')).toContainText('ترتیب');
  };
  await shiftUp('#header-2-child-label-1');
  await shiftUp('#header-label-2');await shiftUp('#header-label-2');
  const headerRows=page.locator('[data-menu-list="هدر"] > [data-menu-row]');
  await expect(headerRows.first().locator('#header-label-2')).toHaveValue('Produkte');
  await expect(headerRows.first().locator('[data-menu-list] > [data-menu-row]').first().locator('#header-2-child-label-1')).toHaveValue('Datenschutz');
  await page.locator('#external-label-1').fill('Zweiter Partner');
  await page.locator('#external-url-1').fill('https://second.example.invalid/');
  await shiftUp('#external-label-1');
  await headerRows.first().scrollIntoViewIfNeeded();
  await page.screenshot({path:testInfo.outputPath('menu-editor-desktop.png'),fullPage:false});
  await page.setViewportSize({width:390,height:844});
  await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
  await headerRows.first().locator('#header-label-2').scrollIntoViewIfNeeded();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('menu-editor-mobile.png'),fullPage:false});
  const historyRegion=page.getByRole('region',{name:'جدول تاریخچه نسخه های صفحه'});
  await expect(historyRegion).toHaveAttribute('tabindex','0');
  await historyRegion.focus();await expect(historyRegion).toBeFocused();
  const menuAudit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(menuAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
  await page.getByRole('tab',{name:'فوتر',exact:true}).click();
  await page.locator('#footer-label-1').fill('Datenschutz');
  await page.locator('#footer-target-1').selectOption('privacy');
  await shiftUp('#footer-label-1');
  await saveDraft('/admin/site/edit','#site-brand');
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await expect(page.locator('#header-label-0')).toHaveValue('Produkte');
  await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
  await expect(page.locator('#header-0-child-label-0')).toHaveValue('Datenschutz');
  const stillOldMenu=await request.get(publicPath('uber-uns'));
  expect(await stillOldMenu.text()).not.toContain('Datenschutz');
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await expect(page.locator('.site-submenu a').first()).toHaveText('Datenschutz');
  await expect(page.locator('.site-submenu a').nth(1)).toHaveText('Testprodukt');
  await expect(page.locator('.site-submenu a')).toHaveCount(2);
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await publish();
  await page.goto(publicPath('uber-uns'));
  await expect(page.locator('header nav > *').first().locator('summary')).toHaveText('Produkte');
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await expect(page.locator('.site-submenu a').first()).toHaveText('Datenschutz');
  await expect(page.locator('.site-submenu a').nth(1)).toHaveText('Testprodukt');
  await expect(page.locator('.site-submenu a')).toHaveCount(2);
  await expect(page.locator('.site-partners a').first()).toHaveText('Zweiter Partner');
  await expect(page.locator('footer nav a').first()).toHaveText('Datenschutz');
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('menu-published-mobile.png'),fullPage:true});

  // Build a third-level group only when needed. Existing two-level content
  // must still be unchanged until the owner publishes the new tree.
  await page.setViewportSize({width:1440,height:900});
  await navigate('home');await fill('Startseite','startseite','German home fixture');await publish();
  await navigate('layout');
  const nestedForm=page.locator('form:has(#site-brand)');
  const nestedVersion=await nestedForm.locator('[name=version]').inputValue();
  const nestedToken=await nestedForm.locator('[name=_csrf]').inputValue();
  const badLeaf=await page.request.post(route('/admin/site/edit',{key:'layout',locale:'de'}),{maxRedirects:0,form:{
    _csrf:nestedToken,version:nestedVersion,brand:'Fixture Paint',layout_complete:'1',
    'header[0][label]':'Root','header[0][target]':'','header[0][position]':'0',
    'header[0][children][0][label]':'Group','header[0][children][0][target]':'','header[0][children][0][position]':'0',
    'header[0][children][0][children][0][label]':'Missing','header[0][children][0][children][0][target]':'product:be123100-1302-4000-8000-000000009999','header[0][children][0][children][0][position]':'0'
  }});
  expect(badLeaf.status()).toBe(409);expect(await badLeaf.text()).toContain('محصول مقصد یافت نشد');
  await expect(nestedForm.locator('[name=version]')).toHaveValue(nestedVersion);
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
  await page.locator('#header-0-child-label-1').fill('Produktgruppe');
  await page.locator('#header-0-child-target-1').selectOption('');
  await page.locator('#header-0-child-label-2').fill('');
  await page.locator('#header-0-child-target-2').selectOption('');
  const childRow=page.locator('#header-0-child-label-1').locator('xpath=ancestor::*[@data-menu-row][1]');
  await childRow.getByText('پیوندهای سطح سوم ردیف 2',{exact:true}).click();
  const leafList=page.locator('#header-0-child-1-leaf-list');
  await expect(leafList.locator(':scope > [data-menu-row]')).toHaveCount(0);
  const addLeaf=childRow.getByRole('button',{name:'افزودن زیرپیوند',exact:true});
  for(let i=0;i<5;i++)await addLeaf.click();
  await expect(addLeaf).toBeDisabled();
  await expect(leafList.locator(':scope > [data-menu-row]')).toHaveCount(5);
  await leafList.locator(':scope > [data-menu-row]').nth(4).getByRole('button',{name:'حذف زیرپیوند ردیف 5'}).click();
  await expect(addLeaf).toBeEnabled();
  await expect(leafList.locator(':scope > [data-menu-row]')).toHaveCount(4);
  await page.locator('#header-0-child-1-leaf-label-0').fill('Testprodukt');
  await page.locator('#header-0-child-1-leaf-target-0').selectOption('product:'+productId);
  await page.locator('#header-0-child-1-leaf-label-1').fill('Startseite');
  await page.locator('#header-0-child-1-leaf-target-1').selectOption('home');
  await page.locator('#header-0-child-1-leaf-label-2').fill('Nicht veröffentlicht');
  await page.locator('#header-0-child-1-leaf-target-2').selectOption('terms');
  await shiftUp('#header-0-child-1-leaf-label-1');
  await expect(leafList.locator(':scope > [data-menu-row]').first().locator('#header-0-child-1-leaf-label-1')).toHaveValue('Startseite');
  await leafList.scrollIntoViewIfNeeded();
  await page.screenshot({path:testInfo.outputPath('menu-depth3-editor-desktop.png'),fullPage:false});
  await page.setViewportSize({width:390,height:844});
  await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
  await leafList.locator(':scope > [data-menu-row]').first().scrollIntoViewIfNeeded();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('menu-depth3-editor-mobile.png'),fullPage:false});
  const nestedAudit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(nestedAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
  await saveDraft('/admin/site/edit','#site-brand');
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
  const savedChild=page.locator('#header-0-child-label-1').locator('xpath=ancestor::*[@data-menu-row][1]');
  await savedChild.getByText('پیوندهای سطح سوم ردیف 2',{exact:true}).click();
  await expect(page.locator('#header-0-child-1-leaf-label-0')).toHaveValue('Startseite');
  await expect(page.locator('#header-0-child-1-leaf-label-1')).toHaveValue('Testprodukt');
  const priorTree=await request.get(publicPath('uber-uns'));expect(await priorTree.text()).not.toContain('Produktgruppe');
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await page.getByText('Produktgruppe',{exact:true}).click();
  await expect(page.locator('.site-menu-nested > .site-submenu a')).toHaveCount(2);
  await expect(page.locator('.site-menu-nested > .site-submenu a').first()).toHaveText('Startseite');
  await expect(page.locator('.site-menu-nested > .site-submenu a').nth(1)).toHaveText('Testprodukt');
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await publish();
  await page.goto(publicPath('uber-uns'));
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await page.getByText('Produktgruppe',{exact:true}).click();
  await expect(page.locator('.site-menu-nested > .site-submenu a')).toHaveCount(2);
  await expect(page.locator('.site-menu-nested > .site-submenu a').first()).toHaveText('Startseite');
  await expect(page.getByText('Nicht veröffentlicht',{exact:true})).toHaveCount(0);
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('menu-depth3-published-mobile.png'),fullPage:true});
  await page.locator('.site-menu-nested > .site-submenu a').nth(1).click();
  await expect(page.locator('h1')).toHaveText('Deutsches Testprodukt');
}


// Run after the real 1018-product scale import. This would have generated
// ~44,000 options and silently omitted later products with the old LIMIT.
export async function testMenuTargetScale({page,request},testInfo){
  const layout=route('/admin/site/edit',{key:'layout',locale:'de'});
  const publicPath=route('/page',{locale:'de',slug:'uber-uns'});
  const before=await (await request.get(publicPath)).text();
  const first='product:be123100-1302-4000-8000-000000000001';
  const later='product:be123100-1302-4000-8000-000000002999';
  const endpoint=route('/admin/site/product-targets');
  expect((await request.get(endpoint,{maxRedirects:0})).status()).toBe(303);
  const initial=await page.request.get(endpoint);expect(initial.status()).toBe(200);
  const initialData=await initial.json();expect(initialData.rows).toHaveLength(30);expect(initialData.more).toBe(true);
  for(const q of ['SCOPE-%','SCOPE-_']){
    const r=await page.request.get(route('/admin/site/product-targets',{q}));expect(r.status()).toBe(200);
    expect(await r.json()).toEqual({rows:[],more:false});
  }
  expect((await page.request.get(route('/admin/site/product-targets',{q:'x'.repeat(121)}))).status()).toBe(422);
  await page.setViewportSize({width:1440,height:900});
  await page.goto(layout);
  const version=page.locator('form:has(#site-brand) [name=version]');
  const savedVersion=await version.inputValue();
  const status=page.locator('#menu-product-status');
  const input=page.locator('#menu-product-query');
  const groups=page.locator('#layout-tabs [data-menu-product-options]');
  const existing=page.locator('#header-0-child-1-leaf-target-1');
  await expect(existing).toHaveValue(first);
  await expect(status).toContainText('30 محصول');
  expect(await groups.evaluateAll(elements=>elements.every(el=>el.querySelectorAll('option').length<=31))).toBe(true);
  await expect(existing.locator('option[value="'+later+'"]')).toHaveCount(0);

  const search=async(q,useEnter=false)=>{
    await input.fill(q);
    const response=page.waitForResponse(r=>new URL(r.url()).searchParams.get('r')==='/admin/site/product-targets'&&new URL(r.url()).searchParams.get('q')===q);
    if(useEnter)await input.press('Enter');else await page.getByRole('button',{name:'جستجوی محصول',exact:true}).click();
    const r=await response;expect(r.status()).toBe(200);return r.json();
  };
  const result=await search('SCOPE-0999',true);
  expect(result.rows).toHaveLength(1);expect(result.rows[0].source_code).toBe('SCOPE-0999');expect(result.more).toBe(false);
  await expect(status).toContainText('1 محصول');
  await expect(version).toHaveValue(savedVersion); // Enter searched, did not submit the draft
  await expect(existing).toHaveValue(first);
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
  const child=page.locator('#header-0-child-label-1').locator('xpath=ancestor::*[@data-menu-row][1]');
  await child.getByText('پیوندهای سطح سوم ردیف 2',{exact:true}).click();
  await child.getByRole('button',{name:'افزودن زیرپیوند',exact:true}).click();
  const newLabel=page.locator('#header-0-child-1-leaf-label-3');
  const newTarget=page.locator('#header-0-child-1-leaf-target-3');
  await expect(newTarget.locator('option[value="'+later+'"]')).toContainText('SCOPE-0999');
  await newLabel.fill('Unpublished scale target');await newTarget.selectOption(later);

  // Subsequent searches (even no results) keep both exact unsaved/saved choices.
  const empty=await search('NO-FIXTURE-MATCH');
  expect(empty).toEqual({rows:[],more:false});
  await expect(status).toContainText('محصولی یافت نشد');
  await expect(existing).toHaveValue(first);
  await expect(newTarget).toHaveValue(later);
  await expect(newLabel).toHaveValue('Unpublished scale target');
  await page.setViewportSize({width:390,height:844});
  await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
  await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
  await page.locator('#menu-target-search').scrollIntoViewIfNeeded();
  await page.screenshot({path:testInfo.outputPath('menu-target-search-mobile.png'),fullPage:false});
  const [saved]=await Promise.all([
    page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/site/edit'),
    page.waitForEvent('domcontentloaded'),
    page.getByRole('button',{name:'ذخیره پیش نویس',exact:true}).click()
  ]);
  expect(saved.status()).toBe(303);await expect(version).toHaveValue(String(Number(savedVersion)+1));
  await page.getByRole('tab',{name:'هدر',exact:true}).click();
  await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
  await child.getByText('پیوندهای سطح سوم ردیف 2',{exact:true}).click();
  await expect(existing).toHaveValue(first);
  await expect(newTarget).toHaveValue(later);
  await expect(newTarget.locator('option:checked')).toContainText('SCOPE-0999');
  expect(await groups.evaluateAll(elements=>elements.every(el=>el.querySelectorAll('option').length<=31))).toBe(true);
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
  {const toggle=page.locator('[data-site-menu-toggle]');if(await toggle.isVisible()){await expect(toggle).toHaveAttribute('aria-expanded','false');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');}}
  await page.getByText('Produkte',{exact:true}).click();
  await page.getByText('Produktgruppe',{exact:true}).click();
  await expect(page.locator('.site-menu-nested > .site-submenu a')).toHaveCount(2);
  await expect(page.getByText('Unpublished scale target',{exact:true})).toHaveCount(0);
  expect(await (await request.get(publicPath)).text()).toBe(before);
  console.log('PASS: menu destination search over 1018 records, <=31 options per field, retained saved/unsaved/lazy targets, unpublished target pruned.');
}
