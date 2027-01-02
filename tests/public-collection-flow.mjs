import fs from 'node:fs/promises';
import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
const path=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
export async function testPublicCollections({page,browser},testInfo){
  const guest=await browser.newContext({baseURL:"http://127.0.0.1:8085"});
  const pub=await guest.newPage();const external=[],errors=[];
  pub.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  pub.on('pageerror',e=>errors.push(String(e)));
  const home=path('/',{locale:'fa'}),layout=path('/admin/site/edit',{key:'layout',locale:'fa'});
  const catalog=(key,extra={})=>path('/products',{locale:'fa',collection:key,...extra});
  // Synthetic choices only: unit-test fixture classifications do not encode
  // marketing or product claims for Saeed's real data.
  const mappings=[
    ['interior',{location:'location_1',base:'base_2'}],['exterior',{location:'location_2'}],
    ['plastic',{gloss:'gloss_3'}],['acrylic',{chemistry:'chemistry_2'}],['alkyd',{base:'base_1'}],
    ['primer',{base:'base_2'}],['floor',{category:'category_2'}],['nano',{gloss:'gloss_3',chemistry:'chemistry_2'}]
  ];
  const submit=async(name,route,status=303)=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===route),
      page.waitForEvent('domcontentloaded'),page.getByRole('button',{name,exact:true}).click()
    ]);
    expect(response.status()).toBe(status);
  };
  try{
    await page.goto(layout);
    const form=page.locator('form:has(#site-brand)');
    const initial=await form.locator('[name=version]').inputValue();
    const forged=await page.request.post(layout,{form:{
      _csrf:await form.locator('[name=_csrf]').inputValue(),version:initial,brand:'Fixture',layout_complete:'1',
      'collections[interior][label]':'Invalid','collections[interior][filters][category]':'not-real'
    },maxRedirects:0});
    expect(forged.status()).toBe(409);
    await page.reload();await expect(form.locator('[name=version]')).toHaveValue(initial);
    await page.getByRole('tab',{name:'دسته بندی',exact:true}).click();
    for(let i=0;i<mappings.length;i++){
      const [key,filters]=mappings[i];
      await page.locator('#collection-row-'+key+' summary').click();
      await page.locator('#collection-'+key+'-label').fill('دسته آزمایشی '+String(i+1));
      for(const [field,id] of Object.entries(filters))await page.locator('#collection-'+key+'-'+field).selectOption(id);
      await page.locator('#collection-row-'+key+' summary').click();
    }
    await page.setViewportSize({width:320,height:900});
    expect(await page.locator('#layout-tabs [role=tablist]').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(2);
    // Basecoat supplies a fixed one-line height: wrapped tabs and their line
    // indicators must remain within their list, above the visible panel.
    expect(await page.locator('#layout-tabs').evaluate(el=>{
      const list=el.querySelector('[role=tablist]').getBoundingClientRect();
      const panel=el.querySelector('[role=tabpanel]:not([hidden])').getBoundingClientRect();
      const rows=Array.from(el.querySelectorAll('[role=tab]'),tab=>tab.getBoundingClientRect());
      return rows.every(r=>r.top>=list.top-1&&r.bottom<=list.bottom+1)&&
        rows[2].top>=rows[0].bottom+5&&panel.top>=Math.max(...rows.map(r=>r.bottom))+10;
    })).toBe(true);
    await page.locator('#collection-row-interior summary').click();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
    await page.screenshot({path:testInfo.outputPath('collection-editor-320.png'),fullPage:false});
    const axe=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(axe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    await page.setViewportSize({width:1440,height:900});
    expect(await page.locator('#layout-tabs [role=tablist]').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(4);
    await page.getByRole('tab',{name:'هدر',exact:true}).click();
    await page.locator('#header-label-0').fill('محصولات');
    await page.getByText('زیرمنوهای گروه 1',{exact:true}).click();
    for(const [child,group,label] of [[1,mappings.slice(0,5),'دسته ها'],[2,mappings.slice(5),'تخصصی']]){
      await page.locator('#header-0-child-label-'+child).fill(label);
      await page.locator('#header-0-child-target-'+child).selectOption('');
      const row=page.locator('#header-0-child-label-'+child).locator('xpath=ancestor::*[@data-menu-row][1]');
      await row.getByText('پیوندهای سطح سوم ردیف '+String(child+1),{exact:true}).click();
      for(let i=0;i<group.length;i++){
        await row.getByRole('button',{name:'افزودن زیرپیوند',exact:true}).click();
        await page.locator('#header-0-child-'+child+'-leaf-label-'+i).fill('پیوند دسته '+group[i][0]);
        await page.locator('#header-0-child-'+child+'-leaf-target-'+i).selectOption('collection:'+group[i][0]);
      }
      if(group.length===5)await expect(row.getByRole('button',{name:'افزودن زیرپیوند',exact:true})).toBeDisabled();
    }
    await submit('ذخیره پیش نویس','/admin/site/edit');
    expect((await guest.request.get(catalog('interior'))).status()).toBe(404);
    await pub.goto(home);await expect(pub.locator('.home-category')).toHaveCount(0);
    await submit('انتشار پیش نویس','/admin/site/publish');
    await pub.goto(home);await expect(pub.locator('.home-category')).toHaveCount(8);
    await pub.setViewportSize({width:1440,height:900});
    await pub.screenshot({path:testInfo.outputPath('home-categories-desktop.png'),fullPage:true});
    await pub.locator('#site-main-nav > details > summary').first().click();
    await pub.getByText('دسته ها',{exact:true}).click();
    await expect(pub.locator('.site-menu-nested[open] > .site-submenu a')).toHaveCount(5);
    // A full-page Chromium screenshot can temporarily change the viewport and
    // close responsive disclosures. Capture the actual visible header viewport.
    await pub.screenshot({path:testInfo.outputPath('header-five-category-leaves.png'),fullPage:false});
    await expect(pub.locator('#site-main-nav > details').first()).toHaveAttribute('open','');
    const firstDestination=pub.getByRole('link',{name:'پیوند دسته interior'});
    await expect(firstDestination).toBeVisible();
    await firstDestination.click({timeout:10000});
    await expect(pub.locator('h1')).toHaveText('دسته آزمایشی 1');
    // Conflict notices must not insert a full-width grid item between fields.
    await expect(pub.locator('.catalog-facet')).toHaveCount(5);
    expect(await pub.locator('.catalog-controls').evaluate(el=>{
      const fields=[...el.querySelectorAll('.catalog-facet select')].map(e=>e.getBoundingClientRect());
      const notice=el.querySelector('.catalog-facet-notice').getBoundingClientRect();
      return fields.every(r=>Math.abs(r.top-fields[0].top)<=1)&&notice.top>=Math.max(...fields.map(r=>r.bottom));
    })).toBe(true);
    await pub.screenshot({path:testInfo.outputPath('collection-filter-conflict-desktop.png'),fullPage:false});
    const absolute=target=>new URL(target,'https://fixture.example').href;
    await expect(pub.locator('link[rel=canonical]')).toHaveAttribute('href',absolute(catalog('interior')));
    await expect(pub.locator('link[rel=alternate][hreflang]')).toHaveCount(1);
    // Both predicates are independently available, but jointly match zero.
    const emptyCollection=await pub.goto(catalog('nano'));
    expect(emptyCollection.status()).toBe(200);
    expect(emptyCollection.headers()['x-robots-tag']).toContain('noindex');
    await expect(pub.locator('.catalog-count')).toHaveText('0 محصول');
    await expect(pub.locator('.catalog-card')).toHaveCount(0);
    await expect(pub.locator('link[rel=canonical]')).toHaveCount(0);
    // Filter scope cannot be overridden by another query parameter.
    await pub.goto(catalog('interior',{q:'SCOPE-'}));
    await expect(pub.locator('.catalog-card')).toHaveCount(4);
    await expect(pub.locator('.catalog-cards')).not.toContainText('SCOPE-0001');
    await pub.locator('#facet-base').selectOption('base_1');
    await pub.getByRole('button',{name:'اعمال',exact:true}).click();
    await expect(pub.locator('.catalog-card')).toHaveCount(0);
    await expect(pub.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
    await pub.getByRole('link',{name:'پاک کردن فیلترها',exact:true}).click();
    expect(new URL(pub.url()).searchParams.get('collection')).toBe('interior');
    await expect(pub.locator('.catalog-card')).toHaveCount(5);
    // No false alternate locale for a collection not published in that locale.
    await expect(pub.locator('.site-language a[hreflang=en]')).toHaveCount(0);
    expect((await guest.request.get(catalog('unknown'))).status()).toBe(404);
    // An English mapping becomes an eligible reciprocal alternate only after
    // publication, and only if its own joint scope has a real product.
    const enLayout=path('/admin/site/edit',{key:'layout',locale:'en'});
    const enCollection=path('/products',{locale:'en',collection:'interior'});
    await page.goto(enLayout);
    // English had no saved layout; establish its required brand via the actual UI.
    await page.locator('#site-brand').fill('English fixture brand');
    await page.getByRole('tab',{name:'دسته بندی',exact:true}).click();
    await page.locator('#collection-row-interior summary').click();
    await page.locator('#collection-interior-label').fill('Interior fixture');
    await page.locator('#collection-interior-location').selectOption('location_1');
    await page.locator('#collection-interior-base').selectOption('base_2');
    expect(await page.locator('form:has(#site-brand)').evaluate(f=>f.checkValidity())).toBe(true);
    await submit('ذخیره پیش نویس','/admin/site/edit');
    expect((await guest.request.get(enCollection)).status()).toBe(404);
    await submit('انتشار پیش نویس','/admin/site/publish');
    await pub.goto(catalog('interior'));
    await expect(pub.locator('link[rel=alternate][hreflang=en]')).toHaveAttribute('href',absolute(enCollection));
    await pub.goto(enCollection);
    await expect(pub.locator('link[rel=canonical]')).toHaveAttribute('href',absolute(enCollection));
    await expect(pub.locator('link[rel=alternate][hreflang=fa]')).toHaveAttribute('href',absolute(catalog('interior')));
    await pub.setViewportSize({width:320,height:900});await pub.goto(home);
    const rail=pub.locator('#home-category-rail');
    await expect(pub.locator('[data-category-next]')).toBeVisible();
    await pub.locator('[data-category-next]').click();
    await expect.poll(()=>rail.evaluate(el=>Math.abs(el.scrollLeft))).toBeGreaterThan(0);
    await pub.locator('[data-category-prev]').click();
    await expect.poll(()=>rail.evaluate(el=>Math.abs(el.scrollLeft))).toBeLessThan(3);
    await expect(pub.locator('[data-category-prev]')).toBeDisabled();
    expect(await pub.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
    await pub.screenshot({path:testInfo.outputPath('home-category-rail-320.png'),fullPage:true});
    const homeAudit=await new AxeBuilder({page:pub}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(homeAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    // Confirm an imported definition change does not alter the route until the
    // relevant product is republished. Conflicting used source labels then
    // suppress the affected collection everywhere instead of widening it.
    const seed=JSON.parse(await fs.readFile('docs/catalog-seed.json','utf8'));seed.revision=9;seed.config_revision=3;
    seed.lists.location.find(o=>o.id==='location_1').label='محل با برچسب آزمایشی متعارض';
    const id='be123100-1302-4000-8000-000000002002';
    seed.products=[{id,status:'approved',version:2,created_at:'2026-12-29T00:00:00Z',updated_at:'2026-12-30T00:00:00Z',values:{name_fa:'Scale table 0002',code:'SCOPE-0002',slug:'scope-table-0002',category:'category_1',gloss:'gloss_3',location:['location_1'],base:'base_1',short_description:'Synthetic scale test',packaging:[]}}];
    await page.goto(path('/admin/products/import'));
    await page.locator('#catalog').setInputFiles({name:'collection-conflict.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(seed))});
    await submit('بررسی فایل','/admin/products/import');
    await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('نسخه جدید');
    await submit('ثبت اطلاعات تایید شده','/admin/products/import/commit');
    expect((await guest.request.get(catalog('interior'))).status()).toBe(200);
    await page.goto(path('/admin/products/edit',{id,locale:'fa'}));
    await submit('ذخیره پیش نویس','/admin/products/edit');
    await submit('انتشار فقط فارسی','/admin/products/publish');
    expect((await guest.request.get(catalog('interior'))).status()).toBe(404);
    expect((await guest.request.get(catalog('exterior'))).status()).toBe(200);
    await pub.goto(enCollection);
    await expect(pub.locator('link[rel=canonical]')).toHaveAttribute('href',absolute(enCollection));
    await expect(pub.locator('link[rel=alternate][hreflang=fa]')).toHaveCount(0);
    await pub.goto(home);
    await expect(pub.locator('.home-category')).toHaveCount(7);
    await expect(pub.locator('a[href*="collection=interior"]')).toHaveCount(0);
    expect(external).toEqual([]);expect(errors).toEqual([]);
  }finally{await guest.close()}
}
