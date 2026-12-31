import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
const route=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
const styles=['vega','nova','maia','lyra','mira','luma','sera','rhea'];
const longName='پوشش آزمایشی بلند برای بررسی خوانایی نام فارسی در جدول و نمایش کامل جزئیات محصول';
const checkAxe=async(page,label)=>{
  const result=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(result.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)})),label).toEqual([]);
};

export async function testThemeTasks({page},testInfo){
  const external=[],failed=[],errors=[];
  page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  page.on('response',r=>{if(r.url().includes('/assets/')&&r.status()>=400)failed.push(r.url()+':'+r.status())});
  page.on('pageerror',e=>errors.push(String(e)));
  const get=async(path,params={})=>{const response=await page.goto(route(path,params));expect(response.status(),path).toBe(200);};
  const submit=async(name,path)=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===path),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name,exact:true}).click()
    ]);
    expect(response.status(),path).toBe(303);
  };
  const fit=async(label)=>{
    await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),{message:label}).toBe(true);
  };
  const active=async(style)=>{
    await expect(page.locator('html')).toHaveAttribute('data-ui-theme',style);
    expect(await page.locator('link[rel=stylesheet]').evaluateAll(els=>els.filter(el=>/\/vendor\/(vega|nova|maia|lyra|mira|luma|sera|rhea)\.css(?:\?|$)/.test(el.href)).map(el=>el.href.match(/\/([^/]+)\.css(?:\?|$)/)[1]))).toEqual([style]);
  };
  const applied=()=>page.evaluate(()=>window.NikCatalogTable?.rows({search:'applied'}).count());
  const table=page.locator('#catalog-table');
  const trigger=page.locator('.catalog-filter-trigger');
  const builder=page.locator('.dtsb-searchBuilder:visible');
  const dialog=page.locator('.dt-button-collection:visible');
  const dialogFits=()=>dialog.evaluate(el=>{
    const r=el.getBoundingClientRect();
    return r.left>=-1&&r.right<=innerWidth+1&&r.top>=-1&&r.bottom<=innerHeight+1&&
      [...el.querySelectorAll('button,select,input')].filter(e=>e.getBoundingClientRect().width>0).every(e=>{
        const b=e.getBoundingClientRect();return b.left>=r.left-1&&b.right<=r.right+1;
      });
  });
  const toolbarFits=()=>page.locator('#catalog-table_wrapper .dt-layout-row:not(.dt-layout-table)').evaluateAll(rows=>rows.every(row=>{
    const bounds=row.getBoundingClientRect();return bounds.left>=-1&&bounds.right<=innerWidth+1&&
      [...row.querySelectorAll('button,input,select')].filter(e=>e.getBoundingClientRect().width>0).every(e=>{
        const b=e.getBoundingClientRect();return b.left>=-1&&b.right<=innerWidth+1;
      });
  }));
  await get('/login');
  await page.locator('#username').fill('qa-owner');
  await page.locator('#password').fill('Fixture-owner-2026!');
  await submit('ورود','/login');
  await expect(page.getByRole('heading',{name:'حساب مالک',exact:true})).toBeVisible();
  for(const style of styles){
    await page.setViewportSize({width:1440,height:900});
    await get('/admin/appearance',{preview:style});
    await submit('ذخیره استایل','/admin/appearance');
    await active(style);
    // Actual searchable catalog range of ten, including the deliberately
    // long Persian name and LTR source code, not a component mockup.
    await get('/admin/products',{q:'SCOPE-099'});
    await active(style);
    await expect(table).toHaveAttribute('data-table-ready','true');
    await expect.poll(applied).toBe(10);
    await fit(style+' catalog 1440');
    await expect.poll(toolbarFits).toBe(true);
    await page.screenshot({path:testInfo.outputPath('theme-'+style+'-catalog-desktop.png'),fullPage:false});

    await page.setViewportSize({width:320,height:844});
    await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
    await fit(style+' catalog 320');
    await expect.poll(toolbarFits).toBe(true);
    await trigger.focus();await page.keyboard.press('Enter');
    await expect(builder).toBeVisible();
    const field=builder.getByRole('combobox',{name:'ستون',exact:true});
    const condition=builder.getByRole('combobox',{name:'شرط',exact:true});
    await expect(field).toBeFocused();
    await field.selectOption({label:'کد'});
    await page.keyboard.press('Tab');
    await expect(condition).toBeFocused();
    await condition.selectOption({label:'برابر'});
    const value=builder.locator('input.dtsb-value:visible,select.dtsb-value:visible');
    await expect(value).toHaveCount(1);
    await page.keyboard.press('Tab');
    await expect(value).toBeFocused();
    if(await value.evaluate(el=>el.tagName==='SELECT'))await value.selectOption({label:'SCOPE-0999'});
    else await value.fill('SCOPE-0999');
    await expect.poll(applied).toBe(1);
    await expect(table.locator('.catalog-name')).toHaveText(longName);
    await expect.poll(dialogFits).toBe(true);
    await fit(style+' filter 320');
    await checkAxe(page,style+' real filter 320');
    await page.screenshot({path:testInfo.outputPath('theme-'+style+'-filter-320.png'),fullPage:false});
    await page.setViewportSize({width:390,height:844});
    await expect.poll(dialogFits).toBe(true);
    await fit(style+' filter 390');
    await page.setViewportSize({width:320,height:844});
    await expect.poll(dialogFits).toBe(true);
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded','false');
    await expect.poll(applied).toBe(1);
    const details=table.getByRole('button',{name:'جزئیات '+longName,exact:true});
    await expect(details).toBeVisible();
    await details.focus();await page.keyboard.press('Enter');
    await expect(details).toHaveAttribute('aria-expanded','true');
    const child=table.locator('tbody tr.child .dtr-details');
    await expect(child).toContainText('نسخه فنی');
    await expect(child).toContainText('زبان منتشر شده');
    // At the very narrow viewport, a code may live in real row details
    // instead of the main table; never allow its content to disappear.
    const codeCell=table.locator('tbody tr').first().locator('td[dir=ltr]');
    if(await codeCell.isVisible()){
      await expect(codeCell).toHaveText('SCOPE-0999');
      await expect.poll(()=>codeCell.evaluate(el=>{const r=document.createRange();r.selectNodeContents(el);return r.getClientRects().length===1})).toBe(true);
    }else await expect(child).toContainText('SCOPE-0999');
    await page.screenshot({path:testInfo.outputPath('theme-'+style+'-details-320.png'),fullPage:false});
    await details.focus();await page.keyboard.press('Enter');
    await expect(details).toHaveAttribute('aria-expanded','false');
    await expect(child).toHaveCount(0);
    const action=table.getByRole('link',{name:'مدیریت محصول',exact:true});
    await action.scrollIntoViewIfNeeded();
    await expect.poll(()=>action.evaluate(el=>{const b=el.getBoundingClientRect();return b.left>=-1&&b.right<=innerWidth+1&&b.width>=32})).toBe(true);
    await action.click();
    await expect(page.getByRole('heading',{name:longName,exact:true})).toBeVisible();
    await active(style);await fit(style+' product 320');
    const mediaTab=page.getByRole('tab',{name:'رسانه و اسناد',exact:true});
    await mediaTab.focus();await page.keyboard.press('Enter');
    await expect(mediaTab).toHaveAttribute('aria-selected','true');
    await expect(page.locator('#product-hero-alt')).toBeVisible();
    if(style==='mira'){
      // Invalid required fields live in another tab. Clicking Save must
      // reveal that panel and preserve the revision rather than submit.
      const revision=await page.locator('form:has(#product-title) [name=version]').inputValue();
      await page.getByRole('tab',{name:'سئو',exact:true}).click();
      await page.getByRole('button',{name:'ذخیره پیش نویس',exact:true}).click();
      await expect(page.getByRole('tab',{name:'معرفی',exact:true})).toHaveAttribute('aria-selected','true');
      await expect(page.locator('#product-title')).toBeFocused();
      await expect(page.locator('form:has(#product-title) [name=version]')).toHaveValue(revision);
      await checkAxe(page,'mira actual product form 320');
      await page.screenshot({path:testInfo.outputPath('theme-mira-validation-320.png'),fullPage:false});
    }

    // Real medium/galleries/usage route: opening a selected asset should
    // land directly on its metadata, not require scrolling past every card.
    await get('/admin/site/media');
    await page.getByRole('link',{name:'فراداده و ارجاع Fixture logo',exact:true}).click();
    await active(style);
    await expect(page.locator('#media-edit-label')).toHaveValue('Fixture logo');
    await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('لوگو');
    expect(await page.locator('#media-detail').evaluate(el=>el.getBoundingClientRect().top<360&&
      el.compareDocumentPosition(document.getElementById('media-list'))===Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);
    await fit(style+' media details 320');
    if(['mira','nova','rhea'].includes(style)){
      await checkAxe(page,style+' actual media 320');
      await page.screenshot({path:testInfo.outputPath('theme-'+style+'-media-320.png'),fullPage:false});
    }
    await get('/admin/site/edit',{key:'about',locale:'de'});
    await active(style);await fit(style+' page editor 320');
    await expect(page.locator('#site-title')).toHaveValue('Editor draft page fixture');
    await expect(page.getByRole('button',{name:'ذخیره پیش نویس',exact:true})).toBeVisible();
    console.log('PASS: real theme tasks',style,'catalog 1440/390/320, keyboard filter + focus return, product action/metadata/page editor 320');
  }
  // Rhea was the fixture's selected style before the matrix and is last;
  // actual public content was not changed by these route/read/invalid form tasks.
  expect(external).toEqual([]);expect(failed).toEqual([]);expect(errors).toEqual([]);
}
