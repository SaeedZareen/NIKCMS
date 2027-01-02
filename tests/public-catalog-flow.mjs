import fs from 'node:fs/promises';
import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
const path=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
export async function testPublicCatalog({page,browser},testInfo){
  // Use the real imported scale records. Create 14 published Persian locales
  // and a fifteenth draft through normal owner forms, not privileged SQL.
  for(let i=0;i<15;i++){
    const id='be123100-1302-4000-8000-00000000'+(2000+i);
    const edit=path('/admin/products/edit',{id,locale:'fa'});
    const code=String(i).padStart(2,'0');
    await page.goto(edit);
    const form=page.locator('form:has(#product-title)');
    const save=await page.request.post(edit,{form:{
      _csrf:await form.locator('[name=_csrf]').inputValue(),
      version:await form.locator('[name=version]').inputValue(),
      source_version:await form.locator('[name=source_version]').inputValue(),
      title:'محصول کاتالوگ '+code,slug:'public-fixture-'+code,description:'اطلاعات آزمایشی',
      seo_title:'',seo_description:''
    },maxRedirects:0});
    expect(save.status()).toBe(303);
    await page.goto(edit);
    if(i===14)continue;
    const publish=page.locator('form:has(button:text-is("انتشار فقط فارسی"))');
    const res=await page.request.post(path('/admin/products/publish',{id,locale:'fa'}),{form:{
      _csrf:await publish.locator('[name=_csrf]').inputValue(),
      draft:await publish.locator('[name=draft]').inputValue(),
      published:await publish.locator('[name=published]').inputValue()
    },maxRedirects:0});
    expect(res.status()).toBe(303);
  }
  const guest=await browser.newContext({baseURL:"http://127.0.0.1:8085"});
  try{
    const publicPage=await guest.newPage();
    const external=[];publicPage.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
    const route=(params={})=>path('/products',{locale:'fa',...params});
    const canonical=target=>new URL(target,'https://fixture.example').href;
    await publicPage.goto(route());
    await expect(publicPage.locator('link[rel=canonical]')).toHaveAttribute('href',canonical(route()));
    await expect(publicPage.locator('link[rel=alternate][hreflang]')).toHaveCount(3);
    for(const locale of ['fa','en','de'])await expect(publicPage.locator('link[rel=alternate][hreflang="'+locale+'"]')).toHaveAttribute('href',canonical(path('/products',{locale})));
    await publicPage.getByRole('link',{name:'بعدی',exact:true}).click();
    await expect(publicPage.locator('link[rel=canonical]')).toHaveAttribute('href',canonical(route({page:'2'})));
    await expect(publicPage.locator('link[rel=alternate][hreflang]')).toHaveCount(0);
    await expect(publicPage.locator('.catalog-card')).toHaveCount(2);
    await expect(publicPage.getByRole('link',{name:'قبلی',exact:true})).toHaveAttribute('href',route());
    await publicPage.goto(route({page:'1',q:'',sort:'name',view:'grid'}));
    await expect(publicPage.locator('link[rel=canonical]')).toHaveAttribute('href',canonical(route()));
    for(const params of [{page:'99'},{sort:'recent'},{view:'list'},{category:'category_1'},{q:'SCOPE-'}]){
      const variant=await publicPage.goto(route(params));
      expect(variant.headers()['x-robots-tag']).toContain('noindex');
      await expect(publicPage.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
      await expect(publicPage.locator('link[rel=canonical],link[rel=alternate][hreflang]')).toHaveCount(0);
    }

    await publicPage.setViewportSize({width:1440,height:900});
    const response=await publicPage.goto(route({q:'SCOPE-'}));
    expect(response.status()).toBe(200);
    expect(response.headers()['x-robots-tag']).toContain('noindex');
    await expect(publicPage.locator('.catalog-count')).toContainText('14');
    const cards=publicPage.locator('.catalog-card');
    await expect(cards).toHaveCount(12);
    await expect(cards.first()).toContainText('محصول کاتالوگ 00');
    await expect(cards.first().locator('.catalog-badges li')).toHaveText(['رنگ های روغنی','براق (Gloss)','داخلی','پایه آب']);
    await expect(cards.nth(1).locator('.catalog-badges li')).toHaveText(['رنگ های پایه آب','مات (Matt)','داخلی، خارجی','حلالی']);
    await expect(cards.first().locator('.catalog-badges li[lang=fa][dir=rtl]')).toHaveCount(4);
    await expect(cards.last()).toContainText('محصول کاتالوگ 11');
    await expect(publicPage.locator('html')).toHaveAttribute('dir','rtl');
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-rtl-grid.png'),fullPage:true});
    await publicPage.locator('#facet-location').selectOption('location_1');
    await publicPage.getByRole('button',{name:'اعمال',exact:true}).click();
    await expect(cards).toHaveCount(12);
    await expect(publicPage.locator('.catalog-count')).toContainText('14');
    await publicPage.getByRole('link',{name:'بعدی',exact:true}).click();
    await expect(cards).toHaveCount(2);
    await expect(cards.first()).toContainText('SCOPE-0012');
    await expect(cards.last()).toContainText('SCOPE-0013');
    await expect(publicPage.locator('[aria-current=page]')).toHaveText('2');
    await expect(publicPage.locator('#facet-location')).toHaveValue('location_1');
    // Match exact category, gloss, base and array location from the approved
    // immutable snapshot, not inferred product names or free-text application.
    await publicPage.locator('#facet-category').selectOption('category_1');
    await publicPage.locator('#facet-gloss').selectOption('gloss_1');
    await publicPage.locator('#facet-base').selectOption('base_2');
    await publicPage.getByRole('button',{name:'اعمال',exact:true}).click();
    await expect(cards).toHaveCount(2);
    await expect(cards.first()).toContainText('SCOPE-0000');
    await expect(cards.last()).toContainText('SCOPE-0012');
    await expect(publicPage.locator('.catalog-count')).toContainText('2');
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-combined-facets.png'),fullPage:true});
    await publicPage.locator('#facet-category').selectOption('');
    await publicPage.locator('#facet-gloss').selectOption('');
    await publicPage.locator('#facet-base').selectOption('');
    await publicPage.locator('#facet-location').selectOption('location_2');
    await publicPage.getByRole('button',{name:'اعمال',exact:true}).click();
    await expect(cards).toHaveCount(7);
    await expect(cards.first()).toContainText('SCOPE-0001');
    await publicPage.locator('#facet-location').selectOption('');

    await publicPage.locator('#catalog-view').selectOption('list');
    await publicPage.locator('#catalog-order').selectOption('recent');
    await publicPage.getByRole('button',{name:'اعمال',exact:true}).click();
    await expect(publicPage.locator('.catalog-cards--list')).toBeVisible();
    await expect(cards.first()).toContainText('SCOPE-0013');
    await expect(cards).toHaveCount(12);
    for(const width of [320,390,1440]){
      await publicPage.setViewportSize({width,height:900});
      expect(await publicPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
      if(width===320)await publicPage.screenshot({path:testInfo.outputPath('public-catalog-rtl-list-320.png'),fullPage:true});
    }
    const violations=await new AxeBuilder({page:publicPage}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(violations.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    await publicPage.goto(route({q:'SCOPE-0014'}));await expect(cards).toHaveCount(0);
    await publicPage.goto(route({q:'SCOPE-%'}));await expect(cards).toHaveCount(0);
    await publicPage.goto(route({q:'SCOPE-0999'}));await expect(cards).toHaveCount(0);
    await publicPage.goto(route({q:'SCOPE-0013'}));await expect(cards).toHaveCount(1);
    await cards.locator('h2 a').click();
    await expect(publicPage.locator('h1')).toHaveText('محصول کاتالوگ 13');
    await publicPage.goto(path('/products',{locale:'en',q:'SCOPE-'}));await expect(cards).toHaveCount(0);
    await expect(publicPage.locator('html')).toHaveAttribute('dir','ltr');
    await publicPage.goto(path('/products',{locale:'en',q:'FIXTURE-001'}));
    await expect(cards).toHaveCount(1);await expect(cards.first()).toContainText('English fixture coating');
    await expect(cards.locator('img')).toHaveCount(1);
    const sourceBadges=cards.locator('.catalog-badges li');
    await expect(sourceBadges.first()).toHaveText('رنگ های روغنی');
    await expect(sourceBadges).toContainText(['براق (Gloss)']);
    await expect(cards.locator('.catalog-badges')).not.toContainText('DO-NOT-RENDER');
    const cardBadges=await sourceBadges.allTextContents();
    expect(cardBadges.length).toBeGreaterThan(1);
    await expect(publicPage.locator('#facet-category option[value=category_1]')).toHaveCount(1);
    await expect(publicPage.locator('#facet-category option[value=category_2]')).toHaveCount(0);
    await expect.poll(()=>cards.locator('img').evaluate(i=>i.complete&&i.naturalWidth>0)).toBe(true);
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-ltr-published.png'),fullPage:true});
    await publicPage.goto(path('/products',{locale:'en',q:'FIXTURE-001',view:'list'}));
    await publicPage.setViewportSize({width:320,height:900});
    await expect(cards.locator('.catalog-badges li')).toHaveText(cardBadges);
    // Long localized labels may wrap; inputs on the same row stay aligned.
    expect(await publicPage.locator('.catalog-facets').evaluate(el=>{
      const a=el.querySelector('#facet-gloss').getBoundingClientRect();
      const b=el.querySelector('#facet-location').getBoundingClientRect();
      return Math.abs(a.top-b.top)<=1&&Math.abs(a.height-b.height)<=1;
    })).toBe(true);
    expect(await cards.evaluate(el=>{const box=el.getBoundingClientRect();return [...el.querySelectorAll('.catalog-badges li')].every(badge=>{const r=badge.getBoundingClientRect();return r.left>=box.left-1&&r.right<=box.right+1&&r.bottom<=box.bottom+1})})).toBe(true);
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-ltr-list-320.png'),fullPage:true});
    const cardAudit=await new AxeBuilder({page:publicPage}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(cardAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    await cards.locator('h2 a').click();
    await expect(publicPage.locator('.product-badges')).toContainText('براق (Gloss)');
    await expect(publicPage.locator('.product-badges span')).toHaveText(cardBadges);
    await expect(publicPage.locator('.product-specifications')).toContainText('زمان آزمایشی C');
    await expect(publicPage.locator('.product-specifications')).toContainText('چوب، فلز');
    await expect(publicPage.locator('.product-specifications')).not.toContainText('DO-NOT-RENDER');
    await expect(publicPage.locator('.product-packs')).toContainText('2 l');
    await expect(publicPage.locator('.product-packs')).toContainText('10 kg');
    await expect(publicPage.locator('.product-packs .product-pack')).toHaveCount(4);
    const approvedHero=new URL(await publicPage.locator('.product-hero-image').getAttribute('src'),'http://127.0.0.1:8085').searchParams.get('id');
    expect(approvedHero).toMatch(/^\d+$/);

    const specTab=publicPage.getByRole('tab',{name:'Specifications'});
    const appTab=publicPage.getByRole('tab',{name:'Application'});
    const storageTab=publicPage.getByRole('tab',{name:'Storage'});
    await expect(specTab).toHaveAttribute('aria-selected','true');
    await specTab.focus();await publicPage.keyboard.press('ArrowRight');
    await expect(appTab).toBeFocused();await expect(appTab).toHaveAttribute('aria-selected','true');
    await expect(publicPage.getByRole('tabpanel')).toContainText('<script>not executable</script>');
    await expect(publicPage.locator('.product-section script')).toHaveCount(0);
    await publicPage.keyboard.press('End');
    await expect(storageTab).toBeFocused();
    await expect(publicPage.getByRole('tabpanel')).toContainText('روش نگهداری آزمایشی');
    await publicPage.keyboard.press('Home');
    await expect(specTab).toBeFocused();
    await expect(publicPage.getByRole('tabpanel')).toContainText('زمان آزمایشی C');
    await expect(publicPage.getByRole('link',{name:'TDS (PDF)'})).toBeVisible();
    for(const width of [320,390,1440]){
      await publicPage.setViewportSize({width,height:900});
      expect(await publicPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
      await publicPage.screenshot({path:testInfo.outputPath('public-detail-ltr-'+width+'.png'),fullPage:true});
    }
    const detailAxe=await new AxeBuilder({page:publicPage}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(detailAxe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    const noJs=await browser.newContext({baseURL:"http://127.0.0.1:8085",javaScriptEnabled:false});
    try{
      const noJsPage=await noJs.newPage();
      await noJsPage.goto(path('/product',{locale:'en',slug:'english-fixture-new'}));
      await expect(noJsPage.locator('#product-section-technical')).toBeVisible();
      await expect(noJsPage.locator('#product-section-application')).toBeVisible();
      await expect(noJsPage.locator('#product-section-storage')).toBeVisible();
      await noJsPage.getByRole('link',{name:'Storage',exact:true}).click();
      expect(new URL(noJsPage.url()).hash).toBe('#product-section-storage');
    }finally{await noJs.close()}

    expect((await guest.request.get(route({locale:'invalid'}))).status()).toBe(404);
    expect((await guest.request.get(route({sort:'wrong'}))).status()).toBe(400);
    expect((await guest.request.get(route({category:'not-a-real-id'}))).status()).toBe(400);
    expect((await guest.request.get(route({category:'category_1 OR 1=1'}))).status()).toBe(400);
    expect((await guest.request.post(route())).status()).toBe(405);
    // A changed source definition is not a new marketing category until reviewed.
    // Re-import one existing synthetic product with a new source revision and
    // conflicting label for the same stable ID; the old public facet stays
    // unchanged until an owner explicitly republishes that product.
    const seed=JSON.parse(await fs.readFile('docs/catalog-seed.json','utf8'));
    seed.revision=8;seed.config_revision=2;
    seed.lists.category.find(o=>o.id==='category_1').label='عنوان آزمایشی متفاوت';
    const id='be123100-1302-4000-8000-000000002000';
    seed.products=[{id,status:'approved',version:2,created_at:'2026-12-29T00:00:00Z',updated_at:'2026-12-30T00:00:00Z',values:{name_fa:'Scale table 0000',code:'SCOPE-0000',slug:'scope-table-0000',category:'category_1',gloss:'gloss_1',location:['location_1'],base:'base_2',short_description:'Synthetic scale test',packaging:[]}}];
    await page.goto(path('/admin/products/import'));
    await page.locator('#catalog').setInputFiles({name:'facet-conflict.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(seed))});
    await page.getByRole('button',{name:'بررسی فایل',exact:true}).click();
    await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('نسخه جدید');
    const committed=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/products/import/commit');
    await page.getByRole('button',{name:'ثبت اطلاعات تایید شده',exact:true}).click();
    expect((await committed).status()).toBe(303);
    await expect(page.locator('.alert[role=status]')).toContainText('1 نسخه فنی جدید');
    await publicPage.goto(route({category:'category_1'}));
    await expect(cards).toHaveCount(7);
    await expect(publicPage.locator('#facet-category option[value=category_1]')).toHaveText('رنگ های روغنی');
    await expect(cards.filter({hasText:'SCOPE-0000'}).locator('.catalog-badges li').first()).toHaveText('رنگ های روغنی');
    await expect(publicPage.locator('.catalog-cards')).not.toContainText('عنوان آزمایشی متفاوت');
    const edit=path('/admin/products/edit',{id,locale:'fa'});
    await page.goto(edit);
    await expect(page.locator('form:has(#product-title) [name=source_version]')).toHaveValue('2');
    const [saveResponse]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/products/edit'),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name:'ذخیره پیش نویس',exact:true}).click(),
    ]);
    expect(saveResponse.status()).toBe(303);
    const [published]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/products/publish'),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name:'انتشار فقط فارسی',exact:true}).click(),
    ]);
    expect(published.status()).toBe(303);
    await publicPage.goto(route({}));
    await expect(publicPage.locator('#facet-category option[value=category_1]')).toHaveCount(0);
    await expect(cards.filter({hasText:'SCOPE-0000'}).locator('.catalog-badges li').first()).toHaveText('عنوان آزمایشی متفاوت');
    await expect(cards.filter({hasText:'SCOPE-0002'}).locator('.catalog-badges li').first()).toHaveText('رنگ های روغنی');
    await expect(publicPage.locator('#facet-category option[value=category_2]')).toHaveCount(1);
    await expect(publicPage.locator('.catalog-facet-notice')).toContainText('برخی گزینه ها');
    expect((await guest.request.get(route({category:'category_1'}))).status()).toBe(400);
    await expect(publicPage.locator('.catalog-count')).toContainText('14');
    // A real owner publishes a Persian locale of the same approved product.
    // Render the technical layout in RTL, including independent mass and volume.
    const faId='be123100-1302-4000-8000-000000000001';
    const faEdit=path('/admin/products/edit',{id:faId,locale:'fa'});
    await page.goto(faEdit);
    const faForm=page.locator('form:has(#product-title)');
    const faSave=await page.request.post(faEdit,{form:{
      _csrf:await faForm.locator('[name=_csrf]').inputValue(),version:await faForm.locator('[name=version]').inputValue(),
      source_version:await faForm.locator('[name=source_version]').inputValue(),
      title:'محصول آزمایشی پوشش',slug:'published-persian-fixture',description:'توضیح آزمایشی فارسی برای نمایش محصول',
      'media[hero][]':approvedHero,'media_alt[hero][]':'تصویر آزمایشی محصول',seo_title:'',seo_description:''
    },maxRedirects:0});
    expect(faSave.status()).toBe(303);
    await page.goto(faEdit);
    const faPublish=page.locator('form:has(button:text-is("انتشار فقط فارسی"))');
    const faResponse=await page.request.post(path('/admin/products/publish',{id:faId,locale:'fa'}),{form:{
      _csrf:await faPublish.locator('[name=_csrf]').inputValue(),draft:await faPublish.locator('[name=draft]').inputValue(),published:await faPublish.locator('[name=published]').inputValue()
    },maxRedirects:0});
    expect(faResponse.status()).toBe(303);
    await publicPage.goto(path('/product',{locale:'fa',slug:'published-persian-fixture'}));
    await expect(publicPage.locator('html')).toHaveAttribute('dir','rtl');
    await expect(publicPage.locator('.product-packs')).toContainText('3 l');
    await expect(publicPage.locator('.product-packs')).toContainText('10 kg');
    await expect(publicPage.locator('.product-hero-image')).toHaveAttribute('alt','تصویر آزمایشی محصول');
    await expect(publicPage.getByRole('tab',{name:'مشخصات فنی'})).toHaveAttribute('aria-selected','true');
    await publicPage.getByRole('tab',{name:'مشخصات فنی'}).focus();
    await publicPage.keyboard.press('ArrowLeft');
    await expect(publicPage.getByRole('tab',{name:'راهنمای اجرا'})).toBeFocused();
    await publicPage.keyboard.press('Home');
    await expect(publicPage.getByRole('tab',{name:'مشخصات فنی'})).toBeFocused();
    for(const width of [320,1440]){
      await publicPage.setViewportSize({width,height:900});
      expect(await publicPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
      await publicPage.screenshot({path:testInfo.outputPath('public-detail-rtl-'+width+'.png'),fullPage:true});
    }
    const rtlAxe=await new AxeBuilder({page:publicPage}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(rtlAxe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    expect(external).toEqual([]);


  }finally{await guest.close()}
}
