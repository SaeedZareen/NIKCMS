import {expect} from '@playwright/test';
import fs from 'node:fs/promises';
import JSZip from 'jszip';

const route=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
export async function testCatalog({page,request},testInfo){
  const files=JSON.parse(await fs.readFile('docs/catalog-seed.json','utf8'));
  const id='be123100-1302-4000-8000-000000000001';
  const date='2026-12-29T00:00:00Z';
  const packaging=[
    {id:'be123100-1302-4000-8000-000000000101',container_id:'container_can',quantity:1,unit:'l'},
    {id:'be123100-1302-4000-8000-000000000102',container_id:'container_can',quantity:4,unit:'l'},
    {id:'be123100-1302-4000-8000-000000000103',container_id:'container_bucket',quantity:10,unit:'kg'},
    {id:'be123100-1302-4000-8000-000000000104',container_id:'container_gallon',quantity:20,unit:'l'}
  ];
  files.revision=1;files.products=[
    {id,status:'approved',version:1,created_at:date,updated_at:date,values:{name_fa:'محصول آزمایشی پوشش',name_en:'Fixture coating',slug:'fixture-coating',code:'FIXTURE-001',category:'category_2',short_description:'توضیح فنی فارسی آزمایشی',packaging}},
    {id:'be123100-1302-4000-8000-000000000002',status:'draft',version:1,created_at:date,updated_at:date,values:{name_fa:'پیش نویس آزمایشی'}}
  ];
  const payload=(content)=>({name:'entry-fixture.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(content))});
  await page.goto(route('/admin/products'));
  await expect(page.getByRole('heading',{name:'محصولات',exact:true})).toBeVisible();
  await page.getByRole('link',{name:'ورود JSON'}).click();
  await page.locator('#catalog').setInputFiles(payload(files));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('heading',{name:'۲. پیش نمایش اختلاف'})).toBeVisible();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('محصول آزمایشی پوشش');
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).not.toContainText('پیش نویس آزمایشی');
  expect((await request.get(route('/admin/products'))).status()).toBe(200); // follows redirect to login; explicit body below
  expect(await (await request.get(route('/admin/products'))).text()).toContain('ورود به');
  await page.getByRole('button',{name:'ثبت اطلاعات تایید شده'}).click();
  await expect(page.locator('.alert[role=status]')).toContainText('1 محصول جدید');
  await expect(page.locator('#catalog-table')).toHaveAttribute('data-table-ready','true');
  await page.locator('#catalog-table_wrapper input[type=search]').fill('FIXTURE-001');
  await expect(page.locator('#catalog-table tbody')).toContainText('محصول آزمایشی پوشش');
  await page.locator('#catalog-table_wrapper input[type=search]').fill('not-real-xyz');
  await expect(page.locator('#catalog-table tbody')).toContainText('محصولی یافت نشد');
  await page.locator('#catalog-table_wrapper input[type=search]').fill('');
  await expect(page.getByRole('button',{name:'Excel',exact:true})).toBeVisible();
  const download=page.waitForEvent('download',{timeout:15000});await page.getByRole('button',{name:'Excel',exact:true}).click();
  const excel=await download;
  expect(excel.suggestedFilename()).toMatch(/\.xlsx$/);
  const xlsx=await JSZip.loadAsync(await fs.readFile(await excel.path()));
  const sheet=await xlsx.file('xl/worksheets/sheet1.xml').async('string');
  expect(sheet).toContain('FIXTURE-001');
  const csvDownload=page.waitForEvent('download',{timeout:15000});
  await page.getByRole('button',{name:'CSV',exact:true}).click();
  const csv=await csvDownload;
  expect(await fs.readFile(await csv.path(),'utf8')).toContain('FIXTURE-001');
  await page.getByRole('button',{name:'فیلتر پیشرفته',exact:true}).click();
  await expect(page.locator('.dtsb-searchBuilder')).toBeVisible();
  await page.keyboard.press('Escape');
  await page.screenshot({path:testInfo.outputPath('products-table.png'),fullPage:true});
  await page.getByRole('link',{name:'مدیریت محصول',exact:true}).click();
  await expect(page.getByRole('table',{name:'بسته بندی ها'}).locator('tbody tr')).toHaveCount(4);
  await expect(page.getByRole('table',{name:'بسته بندی ها'})).toContainText('قوطی فلزی');
  await page.getByRole('link',{name:/English/}).click();
  await page.locator('#product-title').fill('English fixture coating');
  await page.locator('#slug').fill('english-fixture');
  await page.locator('#description').fill('Private English draft <script>alert(1)</script>');
  await page.locator('#seo-title').fill('English fixture');
  await page.getByRole('button',{name:'ذخیره پیش نویس'}).click();
  await expect(page.getByRole('link',{name:'پیش نمایش',exact:true})).toBeVisible();
  expect((await request.get(route('/product',{locale:'en',slug:'english-fixture'}))).status()).toBe(404);
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('article[lang=en]')).toContainText('Private English draft <script>alert(1)</script>');
  await expect(page.locator('article script')).toHaveCount(0);
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await page.getByRole('button',{name:'انتشار فقط English'}).click();
  const pub=await request.get(route('/product',{locale:'en',slug:'english-fixture'}));
  expect(pub.status()).toBe(200);expect(await pub.text()).toContain('English fixture coating');
  expect(await pub.text()).toContain('&lt;script&gt;');
  expect((await request.get(route('/product',{locale:'fa',slug:'english-fixture'}))).status()).toBe(404);
  await expect(page.getByRole('table',{name:'بسته بندی ها'}).locator('tbody tr')).toHaveCount(4);
  await page.getByRole('link',{name:'مشاهده نسخه منتشر شده'}).click();
  await expect(page.locator('html')).toHaveAttribute('lang','en');
  await expect(page.locator('html')).toHaveAttribute('dir','ltr');
  await page.screenshot({path:testInfo.outputPath('published-en.png'),fullPage:true});
  await page.goto(route('/admin/products/edit',{id,locale:'fa'}));
  await expect(page.locator('#product-title')).toHaveValue('');
  await expect(page.getByRole('heading',{name:'محصول آزمایشی پوشش'})).toBeVisible();
  await page.goto(route('/admin/products/import'));
  await page.locator('#catalog').setInputFiles(payload(files));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('بدون تغییر');
  await page.getByRole('button',{name:'ثبت اطلاعات تایید شده'}).click();
  await expect(page.locator('.alert[role=status]')).toContainText('0 محصول جدید');
  const changed=structuredClone(files);changed.products[0].version=2;changed.products[0].values.name_fa='Changed source';
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(changed));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('تعارض');
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده'})).toHaveCount(0);
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(page.locator('#product-title')).toHaveValue('English fixture coating');
  await page.setViewportSize({width:390,height:844});await page.waitForTimeout(500);
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('product-edit-mobile.png'),fullPage:true});
}
