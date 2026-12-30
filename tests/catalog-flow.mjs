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
  // WebKit can resolve click() before the navigation request even starts.
  // Wait for the actual server response before cross-context HTTP assertions.
  const submit=async(name,path,status=303)=>{
    const target=page.getByRole('button',{name,exact:true});
    const response=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===path);
    const loaded=page.waitForEvent('domcontentloaded');
    await target.click();expect((await response).status()).toBe(status);await loaded;
  };
  const publish=async()=>{await submit('انتشار فقط English','/admin/products/publish');await expect(page.getByRole('link',{name:'مشاهده نسخه منتشر شده'})).toBeVisible();};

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
  await page.locator('#product-locale').selectOption('en');
  await page.getByRole('button',{name:'باز کردن زبان'}).click();
  await page.locator('#product-title').fill('English fixture coating');
  await page.locator('#slug').fill('english-fixture');
  await page.locator('#description').fill('Private English draft <script>alert(1)</script>');
  await page.getByRole('tab',{name:'سئو',exact:true}).click();
  await page.locator('#seo-title').fill('English fixture');
  await submit('ذخیره پیش نویس','/admin/products/edit');
  await expect(page.getByRole('link',{name:'پیش نمایش',exact:true})).toBeVisible();
  expect((await request.get(route('/product',{locale:'en',slug:'english-fixture'}))).status()).toBe(404);
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.locator('article[lang=en]')).toContainText('Private English draft <script>alert(1)</script>');
  await expect(page.locator('article script')).toHaveCount(0);
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await publish();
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
  const altered=structuredClone(files);altered.products[0].values.name_fa='Illegal same-version mutation';
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(altered));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('تعارض');
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده'})).toHaveCount(0);

  // Local technical documents: real PDF and a distinct raster fixture.
  await page.goto(route('/admin/site/media'));
  const pdfObjects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>'];
  let pdf='%PDF-1.4\n';const offsets=[0];
  for(let i=0;i<pdfObjects.length;i++){offsets.push(Buffer.byteLength(pdf));pdf+=String(i+1)+' 0 obj\n'+pdfObjects[i]+'\nendobj\n';}
  const xref=Buffer.byteLength(pdf);pdf+='xref\n0 4\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('')+'trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF\n';
  const pdfBuffer=Buffer.from(pdf);
  await page.locator('#media-label').fill('Fixture TDS');
  await page.locator('#media-image').setInputFiles({name:'fixture.pdf',mimeType:'application/pdf',buffer:pdfBuffer});
  await page.getByRole('button',{name:'افزودن فایل'}).click();
  await expect(page.locator('.media-card')).toContainText('Fixture TDS');
  const docPath=await page.locator('.media-card a').getAttribute('href');
  expect((await request.get(docPath)).status()).toBe(404);
  await page.locator('#media-label').fill('Fixture product image');
  const productPng=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNYoKAAAAJEAOGv3CUQAAAAAElFTkSuQmCC','base64');
  await page.locator('#media-image').setInputFiles({name:'product.png',mimeType:'image/png',buffer:productPng});
  await page.getByRole('button',{name:'افزودن فایل'}).click();
  const productImg=await page.getByRole('img',{name:'Fixture product image'}).getAttribute('src');
  expect((await request.get(productImg)).status()).toBe(404);
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(page.locator('#product-title')).toHaveValue('English fixture coating');
  await page.getByRole('tab',{name:'رسانه و اسناد',exact:true}).click();
  await page.locator('#product-tds').selectOption({label:'Fixture TDS'});
  await page.locator('#product-hero').selectOption({label:'Fixture product image'});
  await page.locator('#gallery-0').selectOption({label:'Fixture product image'});
  await page.getByRole('tab',{name:'معرفی',exact:true}).click();
  await page.locator('#slug').fill('english-fixture-new');
  await submit('ذخیره پیش نویس','/admin/products/edit');
  expect((await request.get(docPath)).status()).toBe(404);
  await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
  await expect(page.getByRole('link',{name:'TDS (PDF)'})).toBeVisible();
  await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
  await publish();
  const old=await request.get(route('/product',{locale:'en',slug:'english-fixture'}),{maxRedirects:0});
  expect(old.status()).toBe(301);expect(old.headers().location).toContain('english-fixture-new');
  const publicDoc=await request.get(docPath);
  const publicImg=await request.get(productImg);expect(publicImg.status()).toBe(200);expect(await publicImg.body()).toEqual(productPng);
  expect(publicDoc.status()).toBe(200);expect(publicDoc.headers()['content-disposition']).toContain('attachment');
  expect(await publicDoc.body()).toEqual(pdfBuffer);
  await submit('انتشار نسخه 1','/admin/products/publish');
  await expect(page.getByText('تغییرات منتشر نشده',{exact:true})).toBeVisible();
  expect((await request.get(docPath)).status()).toBe(404);
  expect((await request.get(productImg)).status()).toBe(404);
  expect((await request.get(route('/product',{locale:'en',slug:'english-fixture-new'}),{maxRedirects:0})).status()).toBe(301);
  await publish();
  expect((await request.get(docPath)).status()).toBe(200);

  // A higher approved Entry version is previewed, imported, and snapshotted without changing published technical data.
  const changed=structuredClone(files);changed.revision=2;changed.products[0].version=2;changed.products[0].values.packaging[0].quantity=2;
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(changed));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('نسخه جدید');
  await page.getByRole('button',{name:'ثبت اطلاعات تایید شده'}).click();
  await expect(page.locator('.alert')).toContainText('1 نسخه فنی جدید');
  await page.goto(route('/product',{locale:'en',slug:'english-fixture-new'}));
  await expect(page.locator('.product-packs')).toContainText('1 l');
  await expect(page.locator('.product-packs')).not.toContainText('2 l');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(page.getByRole('table',{name:'تاریخچه داده فنی'}).locator('tbody tr')).toHaveCount(2);
  await expect(page.getByRole('table',{name:'بسته بندی ها'}).locator('tbody tr').first()).toContainText('2');
  await submit('انتشار فقط English','/admin/products/publish',409);
  await expect(page.locator('body')).toContainText('نسخه فنی تغییر کرده است');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await submit('ذخیره پیش نویس','/admin/products/edit');
  await publish();
  await page.goto(route('/product',{locale:'en',slug:'english-fixture-new'}));
  await expect(page.locator('.product-packs')).toContainText('2 l');
  await expect(page.locator('.product-hero-image')).toBeVisible();
  await page.screenshot({path:testInfo.outputPath('product-published-assets.png'),fullPage:true});
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(files));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('تعارض');
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده'})).toHaveCount(0);
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await page.setViewportSize({width:390,height:844});await page.waitForTimeout(500);
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('product-edit-mobile.png'),fullPage:true});
}
