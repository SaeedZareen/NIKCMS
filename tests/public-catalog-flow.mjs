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
    await publicPage.setViewportSize({width:1440,height:900});
    const response=await publicPage.goto(route({q:'SCOPE-'}));
    expect(response.status()).toBe(200);
    expect(response.headers()['x-robots-tag']).toContain('noindex');
    await expect(publicPage.locator('.catalog-count')).toContainText('14');
    const cards=publicPage.locator('.catalog-card');
    await expect(cards).toHaveCount(12);
    await expect(cards.first()).toContainText('محصول کاتالوگ 00');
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
    await expect(publicPage.locator('#facet-category option[value=category_1]')).toHaveCount(1);
    await expect(publicPage.locator('#facet-category option[value=category_2]')).toHaveCount(0);
    await expect.poll(()=>cards.locator('img').evaluate(i=>i.complete&&i.naturalWidth>0)).toBe(true);
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-ltr-published.png'),fullPage:true});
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
    await expect(publicPage.locator('#facet-category option[value=category_2]')).toHaveCount(1);
    await expect(publicPage.locator('.catalog-facet-notice')).toContainText('برخی گزینه ها');
    expect((await guest.request.get(route({category:'category_1'}))).status()).toBe(400);
    await expect(publicPage.locator('.catalog-count')).toContainText('14');
    expect(external).toEqual([]);

  }finally{await guest.close()}
}
