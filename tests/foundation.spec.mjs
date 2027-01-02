import {testPublicCollections} from './public-collection-flow.mjs';
import {testPublicHome} from './public-home-flow.mjs';
import {testPublicShell} from './public-shell-flow.mjs';
import {testPublicCatalog} from './public-catalog-flow.mjs';
import {testSite,testMenuTargetScale} from './site-flow.mjs';
import {testRoles} from './role-flow.mjs';
import {testThemeTasks} from './theme-flow.mjs';
import {test,expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs/promises';
import {testCatalog,testCatalogScale} from './catalog-flow.mjs';
const styles=['vega','nova','maia','lyra','mira','luma','sera','rhea'];
const owner='qa-owner',pw='Fixture-owner-2026!',token='fixture-key-1038-9dA3-very-long-token-99';
const href=r=>'/index.php?r='+encodeURIComponent(r);
let ownerCookies=[];
// These serial tasks intentionally share the synthetic installation.
// Separate per-task budgets keep actual workflows intact, even on slow CI
// runners, and prevent a partial pass when an earlier task fails.
test.describe.configure({mode:'serial'});
test('real installer, access, CSRF, persistence, eight themes and responsive browser layout',async({page,request},testInfo)=>{
  const failed=[],external=[],errors=[];
  page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  page.on('response',r=>{if(r.url().includes('/assets/')&&r.status()>=400)failed.push(r.url()+':'+r.status())});
  page.on('pageerror',e=>errors.push(String(e)));
  const get=async r=>page.goto(href(r));
  await get('/admin'); await expect(page.getByRole('heading',{name:'راه اندازی اولیه'})).toBeVisible();
  expect((await request.post(href('/install'),{form:{token}})).status()).toBe(403);
  const fields={token:'wrong-token',site:'نیکسا پینت تست',host:'127.0.0.1',port:'3306',database:'nikcms_test',dbuser:'nikcms_test',dbpass:'ci-fixture-only-password',username:owner,password:pw,confirm:pw};
  async function fillInstall(values){for(const [id,value] of Object.entries(values))await page.locator('#'+id).fill(value)}
  await fillInstall(fields); await page.getByRole('button',{name:'راه اندازی سامانه'}).click();await expect(page.getByRole('alert')).toContainText('کلید راه اندازی');
  await fillInstall({...fields,token});
  await page.getByRole('button',{name:'راه اندازی سامانه'}).click();
  await expect(page.getByRole('heading',{name:'ورود به نیکسا پینت تست'})).toBeVisible();
  await fs.access('storage/config.json');await expect(fs.access('storage/setup-token.txt')).rejects.toThrow();
  expect((await request.get(href('/install'))).status()).toBe(409);
  expect((await request.get(href('/logout'))).status()).toBe(405);
  expect((await request.get('/storage/config.json')).status()).toBe(404);
  expect((await request.get('/vendor/autoload.php')).status()).toBe(404);
  await page.locator('#username').fill(owner);
  await page.locator('#password').fill('bad-password');
  await page.getByRole('button',{name:'ورود',exact:true}).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await page.locator('#username').fill(owner);
  await page.locator('#password').fill(pw);
  await page.getByRole('button',{name:'ورود',exact:true}).click();
  await expect(page.getByRole('heading',{name:'داشبورد',exact:true})).toBeVisible();
  for(const width of [390,768,1440,1920]){
    await page.setViewportSize({width,height:900});
    await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden', width<768?'true':'false');
    await page.waitForTimeout(350);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), 'dashboard '+width).toBeTruthy();
    if(width>=768)expect(await page.evaluate(()=>{const nav=document.querySelector('.sidebar>nav').getBoundingClientRect();const main=document.querySelector('.admin-main').getBoundingClientRect();return main.right<=nav.left+1&&Math.abs(main.left)<=1}), 'dashboard sidebar overlap '+width).toBeTruthy();
    expect(await page.evaluate(()=>[...document.querySelectorAll('.status-card h2')].every(e=>{const r=document.createRange();r.selectNodeContents(e);return r.getClientRects().length===1&&getComputedStyle(e).textAlign==='center'})),'dashboard titles '+width).toBeTruthy();
  }
  await page.screenshot({path:testInfo.outputPath('dashboard-wide.png'),fullPage:true});
  expect((await page.request.post(href('/admin/appearance'),{form:{theme:'vega'}})).status()).toBe(403);
  await get('/admin/appearance');await expect(page.locator('html')).toHaveAttribute('data-ui-theme','mira');
  for(const style of styles){
    await page.getByRole('link',{name:new RegExp('^'+style,'i')}).click();
    await expect(page.locator('html')).toHaveAttribute('data-ui-theme',style);
    expect(await page.locator('link[href*="/assets/vendor/"][href*=".css?"]:not([href*="/400.css"])').count()).toBe(1);
    for(const width of [390,768,1440,1920]){
      await page.setViewportSize({width,height:900});await page.waitForTimeout(120);
      expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),style+' '+width).toBeTruthy();
      await expect(page.getByRole('heading',{name:'ظاهر پنل',exact:true})).toBeVisible();
      const geometry=await page.evaluate(()=>[...document.querySelectorAll('th,td')].every(e=>getComputedStyle(e).textAlign==='center'&&getComputedStyle(e).verticalAlign==='middle'));
      expect(geometry).toBeTruthy();
      const controls=await page.evaluate(()=>[...document.querySelectorAll('.btn')].filter(e=>e.getBoundingClientRect().width>0).every(e=>{const s=getComputedStyle(e);return ['flex','inline-flex'].includes(s.display)&&s.alignItems==='center'&&s.justifyContent==='center'&&s.textAlign==='center'}));
      expect(controls,style+' centered controls at '+width).toBeTruthy();
      expect(await page.evaluate(()=>[...document.querySelectorAll('h1,h2,h3,button,a')].filter(e=>e.getBoundingClientRect().width>0).every(e=>Number(getComputedStyle(e).fontWeight)===400))).toBeTruthy();
    }
    await page.screenshot({path:testInfo.outputPath(style+'-wide.png'),fullPage:true});
    const result=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
    expect(result.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)})),style).toEqual([]);
  }
  await page.getByRole('button',{name:'ذخیره استایل'}).click();await expect(page.getByRole('status')).toContainText('ذخیره شد');
  await page.reload();await expect(page.locator('html')).toHaveAttribute('data-ui-theme','rhea');
  await page.setViewportSize({width:390,height:844});await page.waitForTimeout(350);
  await page.screenshot({path:testInfo.outputPath('mobile.png'),fullPage:true});
  await page.getByRole('button',{name:'منوی مدیریت'}).click();
  await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','false');
  await page.keyboard.press('Escape');
  await expect(page.locator('#admin-menu')).toHaveAttribute('aria-hidden','true');
  await page.getByRole('button',{name:'خروج',exact:true}).click();await expect(page.getByRole('heading',{name:'ورود به نیکسا پینت تست'})).toBeVisible();
  await get('/admin/appearance');await expect(page.getByRole('heading',{name:'ورود به نیکسا پینت تست'})).toBeVisible();
  await page.locator('#username').fill(owner);
  await page.locator('#password').fill(pw);
  await page.getByRole('button',{name:'ورود',exact:true}).click();
  await expect(page.getByRole('heading',{name:'داشبورد',exact:true})).toBeVisible();
  ownerCookies=await page.context().cookies();
  expect(external).toEqual([]);expect(failed).toEqual([]);expect(errors).toEqual([]);
});

function observeBrowser(page){
  const failed=[],external=[],errors=[];
  page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  page.on('response',r=>{if(r.url().includes('/assets/')&&r.status()>=400)failed.push(r.url()+':'+r.status())});
  page.on('pageerror',e=>errors.push(String(e)));
  return ()=>{expect(external).toEqual([]);expect(failed).toEqual([]);expect(errors).toEqual([]);};
}
async function resumeOwner(page){
  // Keep the actual isolated owner session in memory across serial tests.
  // No additional login attempts or synthetic role cookies are invented.
  expect(ownerCookies.length).toBeGreaterThan(0);
  await page.context().addCookies(ownerCookies);
  await page.setViewportSize({width:1440,height:900});
  await page.goto(href('/admin'));
  await expect(page.getByRole('heading',{name:'حساب مالک',exact:true})).toBeVisible();
}

test('catalog editor real publication workflows',async({page,request},testInfo)=>{
  const verify=observeBrowser(page);await resumeOwner(page);
  await testCatalog({page,request},testInfo);
  ownerCookies=await page.context().cookies();
  verify();
});

test('site editor real publication workflows',async({page,request},testInfo)=>{
  const verify=observeBrowser(page);await resumeOwner(page);
  await testSite({page,request},testInfo);
  ownerCookies=await page.context().cookies();
  verify();
});

test('real role boundaries and large catalog navigation',async({page,request,browser},testInfo)=>{
  const verify=observeBrowser(page);await resumeOwner(page);
  await testRoles({page,request,browser},testInfo);
  await testCatalogScale({page},testInfo);
  await testMenuTargetScale({page,request},testInfo);
  ownerCookies=await page.context().cookies();
  verify();
});

test('public published catalog and independent locales',async({page,browser},testInfo)=>{
  await resumeOwner(page);
  await testPublicCatalog({page,browser},testInfo);
});

test('public fixed shell and real locale navigation',async({page,browser},testInfo)=>{
  await resumeOwner(page);
  await testPublicShell({page,browser},testInfo);
});

test('fixed home content media and optional social publication',async({page,browser},testInfo)=>{
  await resumeOwner(page);
  await testPublicHome({page,browser},testInfo);
});

test('owner controlled collections and actual header/home destinations',async({page,browser},testInfo)=>{
  await resumeOwner(page);
  await testPublicCollections({page,browser},testInfo);
});

test('real core routes and keyboard catalog reflow in all eight themes',async({page},testInfo)=>{
  await testThemeTasks({page},testInfo);
});
