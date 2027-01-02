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
    await publicPage.getByRole('link',{name:'بعدی',exact:true}).click();
    await expect(cards).toHaveCount(2);
    await expect(cards.first()).toContainText('SCOPE-0012');
    await expect(cards.last()).toContainText('SCOPE-0013');
    await expect(publicPage.locator('[aria-current=page]')).toHaveText('2');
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
    await expect.poll(()=>cards.locator('img').evaluate(i=>i.complete&&i.naturalWidth>0)).toBe(true);
    await publicPage.screenshot({path:testInfo.outputPath('public-catalog-ltr-published.png'),fullPage:true});
    expect((await guest.request.get(route({locale:'invalid'}))).status()).toBe(404);
    expect((await guest.request.get(route({sort:'wrong'}))).status()).toBe(400);
    expect((await guest.request.post(route())).status()).toBe(405);
    expect(external).toEqual([]);
  }finally{await guest.close()}
}
