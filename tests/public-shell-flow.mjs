import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
const path=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
export async function testPublicShell({page,browser},testInfo){
  const savePublish=async(key,fields)=>{
    const edit=path('/admin/site/edit',{key,locale:'fa'});
    await page.goto(edit);
    const form=page.locator(key==='layout'?'form:has(#site-brand)':'form:has(#site-title)');
    const save=await page.request.post(edit,{form:{
      _csrf:await form.locator('[name=_csrf]').inputValue(),version:await form.locator('[name=version]').inputValue(),...fields
    },maxRedirects:0});
    expect(save.status()).toBe(303);
    await page.goto(edit);
    const publish=page.locator('form:has(button:text-is("انتشار پیش نویس"))');
    const res=await page.request.post(path('/admin/site/publish',{key,locale:'fa'}),{form:{
      _csrf:await publish.locator('[name=_csrf]').inputValue(),version:await publish.locator('[name=version]').inputValue(),revision_id:await publish.locator('[name=revision_id]').inputValue()
    },maxRedirects:0});
    expect(res.status()).toBe(303);
  };
  for(const [key,title,slug] of [['about','درباره آزمایشی','shell-about'],['contact','تماس آزمایشی','shell-contact'],['privacy','حریم خصوصی آزمایشی','shell-privacy'],['terms','شرایط آزمایشی','shell-terms']])
    await savePublish(key,{title,slug,lead:'',body:'محتوای ساختگی برای آزمون مسیر',seo_title:'',seo_description:''});
  await page.goto(path('/admin/site/edit',{key:'layout',locale:'fa'}));
  await page.locator('#site-logo').selectOption({label:'Fixture logo'});
  const logo=await page.locator('#site-logo').inputValue();
  const product='product:be123100-1302-4000-8000-000000000001';
  const scale=i=>'product:be123100-1302-4000-8000-00000000'+(2000+i);
  const fields={brand:'برند آزمایشی',tagline:'معرفی ساختگی',phone:'+98 21 1234 5678',email:'fixture@example.invalid',address:'آدرس آزمایشی',copyright:'حقوق آزمایشی',logo_id:logo,layout_complete:'1',
    'external[0][position]':'0','external[0][label]':'گروه آزمایشی اول','external[0][url]':'https://example.invalid/a',
    'external[1][position]':'1','external[1][label]':'گروه آزمایشی دوم','external[1][url]':'https://example.invalid/b'};
  // Structural four-mother-menu acceptance using synthetic actual destinations.
  // The actual Guide/Dealer modules and business taxonomy are later scope.
  const groups=[['محصولات',[['همه محصولات','catalog'],['محصول نمونه',product]]],['راهنمای انتخاب',[['مسیر آزمایشی دوم',scale(1)]]],['درباره نیکسا',[['درباره آزمایشی','about']]],['نمایندگی و خرید',[['تماس آزمایشی','contact']]]];
  groups.forEach(([label,children],i)=>{
    fields['header['+i+'][position]']=String(i);fields['header['+i+'][label]']=label;fields['header['+i+'][target]']='';
    children.forEach(([label,target],j)=>{
      const p='header['+i+'][children]['+j+']';
      fields[p+'[position]']=String(j);fields[p+'[label]']=label;fields[p+'[target]']=target;
    });
  });
  const quick=[['همه محصولات','catalog'],['درباره','about'],['تماس','contact'],['نمونه الف',product],['نمونه ب',scale(1)],['نمونه پ',scale(2)],['نمونه ت',scale(3)],['نمونه ث',scale(4)]];
  quick.forEach(([label,target],i)=>{
    fields['footer['+i+'][position]']=String(i);fields['footer['+i+'][label]']=label;fields['footer['+i+'][target]']=target;
  });
  await savePublish('layout',fields);
  const guest=await browser.newContext({baseURL:"http://127.0.0.1:8085"});
  try{
    const p=await guest.newPage();const external=[],errors=[];
    p.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
    p.on('pageerror',e=>errors.push(String(e)));
    const home=path('/',{locale:'fa'});
    await p.setViewportSize({width:1440,height:900});await p.goto(home);
    const main=p.locator('#site-main-nav');
    await expect(main.locator(':scope > details')).toHaveCount(4);
    await expect(main.locator(':scope > details > summary')).toHaveText(groups.map(g=>g[0]));
    await expect(p.locator('.site-brand')).toHaveAttribute('href',/locale=fa/);
    await expect(p.locator('.site-logo')).toBeVisible();
    await expect(p.locator('.site-partners a')).toHaveCount(2);
    await expect(p.locator('.site-phone')).toHaveAttribute('href','tel:+982112345678');
    await expect(p.locator('.site-topbar')).toHaveCSS('background-color','rgb(0, 48, 135)');
    await expect(p.locator('.site-footer')).toHaveCSS('background-color','rgb(15, 23, 42)');
    await expect(p.locator('.footer-links a')).toHaveCount(8);
    await expect(p.locator('.footer-legal a')).toHaveCount(2);
    await expect(p.locator('.site-footer-contact a[href^="mailto:"]')).toHaveAttribute('href','mailto:fixture@example.invalid');
    for(const width of [1440,1100]){
      await p.setViewportSize({width,height:900});
      for(const [label] of groups){
        const summary=main.locator(':scope > details > summary').filter({hasText:label});
        await summary.click();
        await expect(summary.locator('xpath=..')).toHaveAttribute('open','');
        const popup=summary.locator('xpath=..').locator(':scope > .site-submenu');
        await expect.poll(()=>popup.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=-1&&r.right<=innerWidth+1&&r.width>0})).toBe(true);
        await summary.focus();await p.keyboard.press('Escape');
        await expect(summary.locator('xpath=..')).not.toHaveAttribute('open','');
        await expect(summary).toBeFocused();
      }
      expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
    }
    await p.setViewportSize({width:1440,height:900});
    await main.locator(':scope > details > summary').first().click();
    await p.screenshot({path:testInfo.outputPath('public-shell-desktop-menu.png'),fullPage:true});
    await main.locator(':scope > details > summary').first().focus();await p.keyboard.press('Escape');
    await p.getByRole('link',{name:'جستجوی محصولات',exact:true}).click();
    await expect(p.locator('main.catalog-public')).toBeVisible();
    await p.goto(path('/product',{locale:'fa',slug:'published-persian-fixture'}));
    const language=p.locator('.site-language-desktop');
    await language.locator('summary').click();
    await expect(language.locator('a[hreflang=en]')).toHaveAttribute('href',/english-fixture-new/);
    await expect(language.locator('a[hreflang=ar]')).toHaveCount(0);
    await language.locator('a[hreflang=en]').click();
    await expect(p.locator('h1')).toHaveText('English fixture coating');
    await expect(p.locator('html')).toHaveAttribute('dir','ltr');
    await p.goto(path('/page',{locale:'fa',slug:'shell-about'}));
    await p.locator('.site-language-desktop summary').click();
    await expect(p.locator('.site-language-desktop a[hreflang=en]')).toHaveAttribute('href',/about-fixture/);
    await p.locator('.site-language-desktop a[hreflang=en]').click();
    await expect(p.locator('h1')).toHaveText('About fixture');
    for(const width of [320,390]){
      await p.setViewportSize({width,height:900});await p.goto(home);
      const toggle=p.getByRole('button',{name:'منو',exact:true});
      await expect(toggle).toHaveAttribute('aria-expanded','false');
      await expect(main).toBeHidden();
      await toggle.focus();await p.keyboard.press('Enter');
      await expect(toggle).toHaveAttribute('aria-expanded','true');
      await expect(main).toBeVisible();
      const last=main.locator(':scope > details > summary').last();
      await last.click();await expect(last.locator('xpath=..')).toHaveAttribute('open','');
      await expect(last.locator('xpath=..').getByRole('link',{name:'تماس آزمایشی'})).toBeVisible();
      await last.focus();await p.keyboard.press('Escape');await expect(last).toBeFocused();
      await p.keyboard.press('Escape');await expect(toggle).toBeFocused();
      await expect(main).toBeHidden();
      await toggle.click();
      await main.locator(':scope > details > summary').first().click();
      expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
      await p.screenshot({path:testInfo.outputPath('public-shell-mobile-'+width+'.png'),fullPage:true});
      const axe=await new AxeBuilder({page:p}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
      expect(axe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
      await main.getByRole('link',{name:'همه محصولات',exact:true}).click();
      await expect(p.locator('main.catalog-public')).toBeVisible();
    }
    const noJs=await browser.newContext({baseURL:"http://127.0.0.1:8085",javaScriptEnabled:false,viewport:{width:320,height:900}});
    try{const q=await noJs.newPage();await q.goto(home);await expect(q.locator('#site-main-nav')).toBeVisible();await q.locator('#site-main-nav summary').first().click();await q.locator('#site-main-nav').getByRole('link',{name:'همه محصولات'}).click();await expect(q.locator('main.catalog-public')).toBeVisible();}finally{await noJs.close()}
    expect(external).toEqual([]);expect(errors).toEqual([]);
  }finally{await guest.close()}
}
