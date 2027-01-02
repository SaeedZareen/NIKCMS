import {expect} from '@playwright/test';
import fs from 'node:fs/promises';
import {createHash} from 'node:crypto';
import JSZip from 'jszip';
import AxeBuilder from '@axe-core/playwright';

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
    {id,status:'approved',version:1,created_at:date,updated_at:date,values:{name_fa:'محصول آزمایشی پوشش',name_en:'Fixture coating',slug:'fixture-coating',code:'FIXTURE-001',category:'category_2',gloss:'gloss_1',chemistry:'chemistry_2',location:['location_1','location_2'],base:'base_2',resin:'resin_2',dry_touch:'زمان آزمایشی A',dry_full:'زمان آزمایشی B',coverage:'پوشش آزمایشی <sample>',thinner:'thinner_2',surfaces:['surfaces_1','surfaces_2'],tools:['tools_1'],voc:{unexpected:'DO-NOT-RENDER'},application:'راهنمای اجرای آزمایشی <script>not executable</script>',storage:'روش نگهداری آزمایشی',short_description:'توضیح فنی فارسی آزمایشی',packaging}},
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
  // A real interrupted chunk transfer resumes from server-confirmed bytes;
  // finishing never imports or publishes a catalog before explicit confirmation.
  const transport=structuredClone(files);
  transport.products[0].values.short_description='x'.repeat(300000);
  const transportPayload=payload(transport),raw=transportPayload.buffer;
  const hash=bytes=>createHash('sha256').update(bytes).digest('hex');
  const uploadToken=await page.locator('#entry-upload-form').getAttribute('data-upload-token');
  const beginPath=route('/admin/products/import/upload/start'),chunkPath=route('/admin/products/import/upload/chunk'),finishPath=route('/admin/products/import/upload/finish');
  const beginData={_csrf:uploadToken,size:String(raw.length),digest:hash(raw)};
  expect((await request.post(beginPath,{form:beginData,maxRedirects:0})).status()).toBe(303);
  expect((await page.request.post(beginPath,{form:{...beginData,_csrf:'invalid'},maxRedirects:0})).status()).toBe(403);
  const began=await page.request.post(beginPath,{form:beginData});expect(began.status()).toBe(200);const stage=await began.json();
  expect(stage.offset).toBe(0);expect(stage.chunk_bytes).toBe(262144);
  const part=raw.subarray(0,stage.chunk_bytes);
  const sendChunk=(digest,offset)=>page.request.post(chunkPath,{multipart:{_csrf:uploadToken,id:stage.id,offset:String(offset),digest,chunk:{name:'chunk.bin',mimeType:'application/octet-stream',buffer:part}}});
  expect((await sendChunk('0'.repeat(64),0)).status()).toBe(409);
  const first=await sendChunk(hash(part),0);expect(first.status()).toBe(200);expect((await first.json()).offset).toBe(part.length);
  expect((await sendChunk(hash(part),0)).status()).toBe(409);
  expect((await page.request.post(finishPath,{form:{_csrf:uploadToken,id:stage.id}})).status()).toBe(409);
  const resumed=await page.request.post(beginPath,{form:beginData});expect(resumed.status()).toBe(200);expect(await resumed.json()).toMatchObject({id:stage.id,offset:part.length});
  await page.locator('#catalog').setInputFiles(transportPayload);
  await page.getByRole('button',{name:'انتقال قطعه ای',exact:true}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('محصول آزمایشی پوشش');
  await page.screenshot({path:testInfo.outputPath('import-chunk-preview.png'),fullPage:true});
  await page.goto(route('/admin/products'));
  await expect(page.getByText('هنوز محصولی وارد نشده است.',{exact:true})).toBeVisible();
  await page.goto(route('/admin/products/import'));
  await page.locator('#catalog').setInputFiles(payload(files));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('heading',{name:'۲. پیش نمایش اختلاف'})).toBeVisible();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('محصول آزمایشی پوشش');
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).not.toContainText('پیش نویس آزمایشی');
  expect((await request.get(route('/admin/products'))).status()).toBe(200); // follows redirect to login; explicit body below
  expect(await (await request.get(route('/admin/products'))).text()).toContain('ورود به');
  const confirmation=page.locator('form').filter({has:page.getByRole('button',{name:'ثبت اطلاعات تایید شده',exact:true})});
  const oldConfirmation={_csrf:await confirmation.locator('[name=_csrf]').inputValue(),fingerprint:await confirmation.locator('[name=fingerprint]').inputValue()};
  // A second tab/session stage in the same account may replace the pending preview.
  // An approval from the first rendered form must not commit the replacement file.
  const alternate=structuredClone(files);
  alternate.products[0].values.name_fa='Alternate fixture preview';
  await page.locator('#catalog').setInputFiles(payload(alternate));
  await submit('بررسی فایل','/admin/products/import');
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('Alternate fixture preview');
  await expect(confirmation.locator('[name=fingerprint]')).not.toHaveValue(oldConfirmation.fingerprint);
  const stalePreview=await page.request.post(route('/admin/products/import/commit'),{form:oldConfirmation,maxRedirects:0});
  expect(stalePreview.status()).toBe(409);
  expect(await stalePreview.text()).toContain('پیش نمایش تغییر کرده یا منقضی شده است');
  await page.goto(route('/admin/products'));
  await expect(page.getByText('هنوز محصولی وارد نشده است.',{exact:true})).toBeVisible();
  await page.goto(route('/admin/products/import'));
  await page.locator('#catalog').setInputFiles(payload(files));
  await submit('بررسی فایل','/admin/products/import');
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('محصول آزمایشی پوشش');
  await submit('ثبت اطلاعات تایید شده','/admin/products/import/commit');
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
  const docPath=await page.locator('.media-card a[data-media-file]').getAttribute('href');
  expect((await request.get(docPath)).status()).toBe(404);
  expect((await request.get(docPath,{headers:{'If-None-Match':'*'}})).status()).toBe(404);
  const privateDoc=await page.request.get(docPath,{headers:{'If-None-Match':'*'}});
  expect(privateDoc.status()).toBe(200);expect(privateDoc.headers().etag).toBeUndefined();
  await page.locator('#media-label').fill('Fixture product image');
  const productPng=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNYoKAAAAJEAOGv3CUQAAAAAElFTkSuQmCC','base64');
  await page.locator('#media-image').setInputFiles({name:'product.png',mimeType:'image/png',buffer:productPng});
  await page.getByRole('button',{name:'افزودن فایل'}).click();
  const productImg=await page.getByRole('img',{name:'Fixture product image'}).getAttribute('src');
  expect((await request.get(productImg)).status()).toBe(404);
  const largePng=await fs.readFile(process.env.NK_THUMB_FIXTURE);
  await page.locator('#media-label').fill('Fixture large gallery');
  await page.locator('#media-image').setInputFiles({name:'large.png',mimeType:'image/png',buffer:largePng});
  await submit('افزودن فایل','/admin/site/media');
  const largeImage=page.getByRole('img',{name:'Fixture large gallery'});
  await expect(largeImage).toBeVisible();
  await expect.poll(()=>largeImage.evaluate(img=>img.complete&&img.naturalWidth===320&&img.naturalHeight===240)).toBe(true);
  const largeThumb=await largeImage.getAttribute('src');expect(largeThumb).toContain('variant=thumb');
  expect((await request.get(largeThumb,{headers:{'If-None-Match':'*'}})).status()).toBe(404);
  const privateThumb=await page.request.get(largeThumb);expect(privateThumb.status()).toBe(200);
  expect(privateThumb.headers()['x-nikcms-media-variant']).toBe('thumbnail');
  expect((await privateThumb.body()).length).toBeLessThan(largePng.length);
  await page.screenshot({path:testInfo.outputPath('media-thumbnails-desktop.png'),fullPage:true});
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(page.locator('#product-title')).toHaveValue('English fixture coating');
  await page.getByRole('tab',{name:'رسانه و اسناد',exact:true}).click();
  await page.locator('#product-tds').selectOption({label:'Fixture TDS'});
  await page.locator('#product-hero').selectOption({label:'Fixture product image'});
  await page.locator('#product-hero-alt').fill('English hero description');
  await page.locator('#gallery-0').selectOption({label:'Fixture product image'});
  await page.locator('#gallery-alt-0').fill('English gallery description');
  await page.locator('#gallery-1').selectOption({label:'Fixture large gallery'});
  await page.locator('#gallery-alt-1').fill('Large gallery thumbnail');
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
  const publicDocTag=publicDoc.headers().etag;expect(publicDocTag).toMatch(/^"[a-f0-9]{64}"$/);
  const conditionalDoc=await request.get(docPath,{headers:{'If-None-Match':publicDocTag}});
  expect(conditionalDoc.status()).toBe(304);expect((await conditionalDoc.body()).length).toBe(0);
  const publicPath=route('/product',{locale:'en',slug:'english-fixture-new'});
  await page.goto(publicPath);
  await expect(page.locator('.product-hero-image')).toHaveAttribute('alt','English hero description');
  await expect(page.locator('.product-gallery img').first()).toHaveAttribute('alt','English gallery description');
  const publishedLarge=page.getByRole('img',{name:'Large gallery thumbnail'});
  await publishedLarge.scrollIntoViewIfNeeded();await expect.poll(()=>publishedLarge.evaluate(img=>img.complete&&img.naturalWidth===320)).toBe(true);
  const largeFull=await publishedLarge.locator('xpath=..').getAttribute('href');
  expect(await (await request.get(largeFull)).body()).toEqual(largePng);
  const publicThumb=await request.get(largeThumb);expect(publicThumb.status()).toBe(200);
  const thumbTag=publicThumb.headers().etag;expect(thumbTag).toMatch(/^"[a-f0-9]{64}"$/);
  expect((await request.get(largeThumb,{headers:{'If-None-Match':thumbTag}})).status()).toBe(304);
  expect((await request.get(largeFull)).headers().etag).not.toBe(thumbTag);
  const imageId=new URL(productImg,'http://localhost').searchParams.get('id');
  await page.goto(route('/admin/site/media',{edit:imageId}));
  const metaForm=page.locator('form:has(#media-edit-label)');
  const staleMeta={_csrf:await metaForm.locator('[name=_csrf]').inputValue(),expected:await metaForm.locator('[name=expected]').inputValue(),
    id:imageId,label:'Fixture product image',description:'Old note',alt_hint:'Old hint'};
  await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('English fixture coating');
  await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('نسخه انتشار');
  expect((await page.request.post(route('/admin/site/media/edit'),{form:{...staleMeta,_csrf:'invalid'}})).status()).toBe(403);
  await page.locator('#media-description').fill('Internal asset note');
  await page.locator('#media-alt-hint').fill('Library hint, not public alt');
  await submit('ذخیره فراداده','/admin/site/media/edit');
  await expect(page.locator('#media-description')).toHaveValue('Internal asset note');
  expect((await page.request.post(route('/admin/site/media/edit'),{form:staleMeta,maxRedirects:0})).status()).toBe(409);
  await page.screenshot({path:testInfo.outputPath('media-metadata-desktop.png'),fullPage:true});
  await page.goto(publicPath);
  await expect(page.locator('.product-hero-image')).toHaveAttribute('alt','English hero description');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await page.getByRole('tab',{name:'رسانه و اسناد',exact:true}).click();
  await expect(page.locator('#product-hero-alt')).toHaveValue('English hero description');
  await expect(page.locator('#gallery-alt-0')).toHaveValue('English gallery description');
  await page.locator('#product-hero-alt').fill('Revised English hero');
  await submit('ذخیره پیش نویس','/admin/products/edit');
  await page.goto(publicPath);
  await expect(page.locator('.product-hero-image')).toHaveAttribute('alt','English hero description');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  const publishForm=page.locator('form').filter({has:page.getByRole('button',{name:'انتشار فقط English',exact:true})});
  const preRollback={
    _csrf:await publishForm.locator('[name=_csrf]').inputValue(),
    draft:await publishForm.locator('[name=draft]').inputValue(),
    published:await publishForm.locator('[name=published]').inputValue(),
  };
  await submit('انتشار نسخه 1','/admin/products/publish');
  await expect(page.getByText('تغییرات منتشر نشده',{exact:true})).toBeVisible();
  await expect(publishForm.locator('[name=draft]')).toHaveValue(preRollback.draft);
  await expect(publishForm.locator('[name=published]')).not.toHaveValue(preRollback.published);
  // The same draft is still present, but the previous owner's publication has changed.
  const stalePublication=await page.request.post(route('/admin/products/publish',{id,locale:'en'}),{form:preRollback,maxRedirects:0});
  expect(stalePublication.status()).toBe(409);
  expect(await stalePublication.text()).toContain('نسخه منتشر شده تغییر کرده است');
  expect((await request.get(docPath)).status()).toBe(404);
  expect((await request.get(docPath,{headers:{'If-None-Match':publicDocTag}})).status()).toBe(404);
  expect((await request.get(productImg)).status()).toBe(404);
  expect((await request.get(largeThumb,{headers:{'If-None-Match':thumbTag}})).status()).toBe(404);
  expect((await request.get(route('/product',{locale:'en',slug:'english-fixture-new'}),{maxRedirects:0})).status()).toBe(301);
  await publish();
  expect((await request.get(docPath)).status()).toBe(200);
  await page.goto(publicPath);
  await expect(page.locator('.product-hero-image')).toHaveAttribute('alt','Revised English hero');
  await expect(page.locator('.product-gallery img').first()).toHaveAttribute('alt','English gallery description');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));

  // Capture a real open editor before another session imports a new technical source.
  // Its draft revision can remain unchanged even though the source has advanced.
  const editor=page.locator('form:has(#product-title)');
  const preImport={
    _csrf:await editor.locator('[name=_csrf]').inputValue(),
    version:await editor.locator('[name=version]').inputValue(),
    source_version:await editor.locator('[name=source_version]').inputValue(),
    title:'Unreviewed older source',slug:'stale-source',description:'Should never save',seo_title:'',seo_description:'',
  };
  expect(preImport.source_version).toBe('1');
  const history=page.getByRole('table',{name:'تاریخچه ترجمه'}).locator('tbody tr');
  const preImportHistory=await history.count();
  // A higher approved Entry version is previewed, imported, and snapshotted without changing published technical data.
  const changed=structuredClone(files);changed.revision=2;changed.products[0].version=2;changed.products[0].values.packaging[0].quantity=2;changed.products[0].values.category='category_1';changed.products[0].values.dry_touch='زمان آزمایشی C';
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(changed));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('نسخه جدید');
  await page.getByRole('button',{name:'ثبت اطلاعات تایید شده'}).click();
  await expect(page.locator('.alert')).toContainText('1 نسخه فنی جدید');
  await page.goto(route('/product',{locale:'en',slug:'english-fixture-new'}));
  await expect(page.locator('.product-packs')).toContainText('1 l');
  await expect(page.locator('.product-packs')).not.toContainText('2 l');
  const staleSource=await page.request.post(route('/admin/products/edit',{id,locale:'en'}),{form:preImport,maxRedirects:0});
  expect(staleSource.status()).toBe(409);
  expect(await staleSource.text()).toContain('نسخه فنی تغییر کرده است');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(editor.locator('[name=version]')).toHaveValue(preImport.version);
  await expect(editor.locator('[name=source_version]')).toHaveValue('2');
  await expect(page.locator('#product-title')).toHaveValue('English fixture coating');
  await expect(page.locator('#slug')).toHaveValue('english-fixture-new');
  await expect(history).toHaveCount(preImportHistory);
  await expect(page.getByRole('table',{name:'تاریخچه داده فنی'}).locator('tbody tr')).toHaveCount(2);
  await expect(page.getByRole('table',{name:'بسته بندی ها'}).locator('tbody tr').first()).toContainText('2');
  await expect(page.getByRole('status')).toContainText('نسخه فنی پیش نویس 1');
  expect((await request.get(route('/product',{locale:'en',slug:'stale-source'}))).status()).toBe(404);
  const unchangedPublic=await request.get(route('/product',{locale:'en',slug:'english-fixture-new'}));
  expect(unchangedPublic.status()).toBe(200);
  expect(await unchangedPublic.text()).toContain('<bdi>1 l</bdi>');
  expect(await unchangedPublic.text()).not.toContain('<bdi>2 l</bdi>');
  expect(await unchangedPublic.text()).toContain('زمان آزمایشی A');
  expect(await unchangedPublic.text()).not.toContain('زمان آزمایشی C');
  const unchangedListing=await request.get(route('/products',{locale:'en',q:'FIXTURE-001'}));
  expect(unchangedListing.status()).toBe(200);
  expect(await unchangedListing.text()).toContain('<bdi>1 l</bdi>');
  expect(await unchangedListing.text()).not.toContain('<bdi>2 l</bdi>');
  const oldFacet=await request.get(route('/products',{locale:'en',q:'FIXTURE-001',category:'category_2'}));
  expect(oldFacet.status()).toBe(200);
  expect(await oldFacet.text()).toContain('English fixture coating');
  expect((await request.get(route('/products',{locale:'en',q:'FIXTURE-001',category:'category_1'}))).status()).toBe(400);


  await submit('انتشار فقط English','/admin/products/publish',409);
  await expect(page.locator('body')).toContainText('نسخه فنی تغییر کرده است');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  const staleDraft={...preImport,_csrf:await editor.locator('[name=_csrf]').inputValue(),source_version:'2'};
  await submit('ذخیره پیش نویس','/admin/products/edit');
  await expect(editor.locator('[name=version]')).toHaveValue(String(Number(preImport.version)+1));
  const staleEdit=await page.request.post(route('/admin/products/edit',{id,locale:'en'}),{form:staleDraft,maxRedirects:0});
  expect(staleEdit.status()).toBe(409);
  expect(await staleEdit.text()).toContain('نسخه تغییر کرده است');
  await page.reload();
  await expect(history).toHaveCount(preImportHistory+1);
  await expect(page.locator('#product-title')).toHaveValue('English fixture coating');
  await publish();
  await page.goto(route('/product',{locale:'en',slug:'english-fixture-new'}));
  await expect(page.locator('.product-packs')).toContainText('2 l');
  await expect(page.locator('.product-specifications')).toContainText('زمان آزمایشی C');
  await expect(page.locator('.product-specifications')).not.toContainText('زمان آزمایشی A');
  const hero=page.locator('.product-hero-image');
  const gallery=page.locator('.product-gallery img');
  await expect(hero).toBeVisible();
  await expect(gallery).toHaveCount(2);
  // Every real gallery image must decode, including the resized second item.
  for(const img of [hero,gallery.nth(0),gallery.nth(1)]){
    await img.scrollIntoViewIfNeeded();
    await expect.poll(()=>img.evaluate(el=>el.complete&&el.naturalWidth>0)).toBe(true);
    await img.evaluate(el=>el.decode());
  }
  await expect(page.getByRole('link',{name:'TDS (PDF)'})).toBeVisible();
  await page.screenshot({path:testInfo.outputPath('product-published-assets.png'),fullPage:true});
  await page.goto(route('/admin/products/import'));await page.locator('#catalog').setInputFiles(payload(files));
  await page.getByRole('button',{name:'بررسی فایل'}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('تعارض');
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده'})).toHaveCount(0);
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await page.setViewportSize({width:390,height:844});await page.waitForTimeout(500);
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('product-edit-mobile.png'),fullPage:true});

  // Import one independent product to establish a conflict fixture.
  await page.setViewportSize({width:1440,height:900});
  const makeProduct=(pid,name,code,slug,version=1)=>({
    ...structuredClone(files.products[0]),id:pid,version,
    values:{...structuredClone(files.products[0].values),name_fa:name,code,slug},
  });
  const anchor=makeProduct('be123100-1302-4000-8000-000000000002','Fixture anchor','FIXTURE-ANCHOR','fixture-anchor');
  const newA=makeProduct('be123100-1302-4000-8000-000000000003','Fixture selected A','FIXTURE-A','fixture-a');
  const newB=makeProduct('be123100-1302-4000-8000-000000000004','Fixture selected B','FIXTURE-B','fixture-b');
  const envelope=(revision,products)=>({...structuredClone(files),revision,products});
  const preview=async data=>{
    await page.goto(route('/admin/products/import'));
    await page.locator('#catalog').setInputFiles(payload(data));
    await submit('بررسی فایل','/admin/products/import');
    await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toBeVisible();
  };
  await preview(envelope(3,[anchor]));
  await submit('ثبت اطلاعات تایید شده','/admin/products/import/commit');
  await expect(page.locator('#catalog-table tbody')).toContainText('Fixture anchor');
  const conflicting=structuredClone(anchor);conflicting.values.name_fa='Conflicting same-version anchor';
  const higher=structuredClone(changed.products[0]);higher.version=3;higher.values.packaging[0].quantity=3;
  const mixed=envelope(4,[higher,conflicting,newA,newB]);
  await preview(mixed);
  const previewTable=page.getByRole('table',{name:'پیش نمایش ورود'});
  const selectedRows=previewTable.getByRole('checkbox');
  const selectUpdate=page.getByRole('checkbox',{name:'انتخاب محصول آزمایشی پوشش',exact:true});
  const selectA=page.getByRole('checkbox',{name:'انتخاب Fixture selected A',exact:true});
  const selectB=page.getByRole('checkbox',{name:'انتخاب Fixture selected B',exact:true});
  await expect(selectedRows).toHaveCount(3);
  for(const checkbox of [selectUpdate,selectA,selectB])await expect(checkbox).not.toBeChecked();
  await expect(previewTable.getByRole('row').filter({hasText:'Conflicting same-version anchor'})).toContainText('شماره نسخه یکسان ولی محتوای فنی متفاوت است');
  await expect(page.getByRole('checkbox',{name:'انتخاب Conflicting same-version anchor',exact:true})).toHaveCount(0);
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده',exact:true})).toHaveCount(0);
  const selectedForm=page.locator('#catalog-confirm');
  const mixedConfirmation={_csrf:await selectedForm.locator('[name=_csrf]').inputValue(),fingerprint:await selectedForm.locator('[name=fingerprint]').inputValue()};
  const commitRoute=route('/admin/products/import/commit');
  const emptySelection=await page.request.post(commitRoute,{form:mixedConfirmation,maxRedirects:0});
  expect(emptySelection.status()).toBe(409);
  const forged=await page.request.post(commitRoute,{form:{...mixedConfirmation,'selected[0]':newA.id,'selected[1]':anchor.id},maxRedirects:0});
  expect(forged.status()).toBe(409);
  expect(await forged.text()).toContain('انتخاب رکوردهای ورود معتبر نیست');
  // A forged mixed selection is all-or-nothing, not a partial mutation.
  await page.goto(route('/admin/products'));
  await expect(page.locator('#catalog-table tbody')).toContainText('Fixture anchor');
  await expect(page.locator('#catalog-table tbody')).not.toContainText('Fixture selected A');
  await expect(page.locator('#catalog-table tbody')).not.toContainText('Fixture selected B');
  await page.goto(route('/admin/products/import'));
  await selectUpdate.check();await selectA.check();
  await expect(selectB).not.toBeChecked();
  await page.screenshot({path:testInfo.outputPath('import-selective-desktop.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  await page.screenshot({path:testInfo.outputPath('import-selective-mobile.png'),fullPage:true});
  const importAudit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
  expect(importAudit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
  await page.setViewportSize({width:1440,height:900});
  await submit('ثبت موارد انتخاب شده','/admin/products/import/commit');
  await expect(page.locator('.alert[role=status]')).toContainText('1 محصول جدید، 1 نسخه فنی جدید ثبت شد');
  await expect(page.locator('.alert[role=status]')).toContainText('1 تعارض و 1 مورد انتخاب نشده بدون تغییر ماند');
  await expect(page.locator('#catalog-table tbody')).toContainText('Fixture selected A');
  await expect(page.locator('#catalog-table tbody')).not.toContainText('Fixture selected B');
  await expect(page.locator('#catalog-table tbody')).toContainText('Fixture anchor');
  await expect(page.locator('#catalog-table tbody')).not.toContainText('Conflicting same-version anchor');
  await page.goto(route('/product',{locale:'en',slug:'english-fixture-new'}));
  await expect(page.locator('.product-packs')).toContainText('2 l');
  await expect(page.locator('.product-packs')).not.toContainText('3 l');
  await page.goto(route('/admin/products/edit',{id,locale:'en'}));
  await expect(page.getByRole('table',{name:'تاریخچه داده فنی'}).locator('tbody tr')).toHaveCount(3);
  await expect(page.getByRole('table',{name:'بسته بندی ها'}).locator('tbody tr').first()).toContainText('3');
  // Exact same source digest can be used to import the unselected remainder once.
  await preview(mixed);
  await expect(previewTable.getByRole('checkbox')).toHaveCount(1);
  await expect(selectB).not.toBeChecked();await selectB.check();
  await submit('ثبت موارد انتخاب شده','/admin/products/import/commit');
  await expect(page.locator('.alert[role=status]')).toContainText('1 محصول جدید، 0 نسخه فنی جدید ثبت شد');
  await expect(page.locator('#catalog-table tbody')).toContainText('Fixture selected B');
  await preview(mixed);
  await expect(previewTable.getByRole('checkbox')).toHaveCount(0);
  await expect(page.getByRole('button',{name:'ثبت موارد انتخاب شده',exact:true})).toHaveCount(0);
  await expect(page.getByRole('button',{name:'ثبت اطلاعات تایید شده',exact:true})).toHaveCount(0);
  // Code collisions and older source versions are reported rather than offered for overwrite.
  const colliding=makeProduct('be123100-1302-4000-8000-000000000005','Fixture duplicate code','FIXTURE-ANCHOR','fixture-duplicate');
  await preview(envelope(5,[files.products[0],colliding]));
  await expect(previewTable).toContainText('کد متعلق به محصول دیگری است');
  await expect(previewTable).toContainText('نسخه ورودی از نسخه ثبت شده قدیمی تر است');
  await expect(previewTable.getByRole('checkbox')).toHaveCount(0);

  // Independent synthetic records exercise the actual interactive table,
  // rather than confirming a toolbar on a single product.
  const tableRecords=Array.from({length:14},(_,i)=>{
    const n=String(i+1).padStart(4,'0');
    return makeProduct('be123100-1302-4000-8000-00000000'+(1000+i),i===13?'=1+1':'Fixture table '+n,'TABLE-'+n,'fixture-table-'+n,(i+1)%2===0?2:1);
  });
  await preview(envelope(6,tableRecords));
  await submit('ثبت اطلاعات تایید شده','/admin/products/import/commit');
  await expect(page.locator('.alert[role=status]')).toContainText('14 محصول جدید');
  const table=page.locator('#catalog-table');
  await expect(table).toHaveAttribute('data-table-ready','true');
  const tableSearch=page.locator('#catalog-table_wrapper input[type=search]');
  await tableSearch.fill('TABLE-');
  const appliedCount=()=>page.evaluate(()=>window.NikCatalogTable.rows({search:'applied'}).count());
  await expect.poll(appliedCount).toBe(14);
  await expect(table.locator('tbody tr')).toHaveCount(10);
  const codeHeader=table.getByRole('columnheader',{name:/^کد/});
  await codeHeader.click();await expect(table.locator('tbody tr').first()).toContainText('TABLE-0001');
  await codeHeader.click();await expect(table.locator('tbody tr').first()).toContainText('TABLE-0014');
  await page.locator('#catalog-table_wrapper .dt-paging-button.next').click();
  await expect(table.locator('tbody tr')).toHaveCount(4);
  await expect(table.locator('tbody tr').last()).toContainText('TABLE-0001');
  await page.locator('#catalog-table_wrapper .dt-length select').selectOption('25');
  await expect(table.locator('tbody tr')).toHaveCount(14);

  await page.getByRole('button',{name:'فیلتر پیشرفته',exact:true}).click();
  const builder=page.locator('.dtsb-searchBuilder:visible');
  await expect(builder).toBeVisible();
  // SearchBuilder creates one empty criterion when first opened. A second
  // click on Add creates an additional condition, not the initial row.
  await expect(builder.locator('select.dtsb-data')).toHaveCount(1);
  await builder.locator('select.dtsb-data').selectOption({label:'نسخه فنی'});
  await builder.locator('select.dtsb-condition').selectOption({label:'برابر'});
  const value=builder.locator('input.dtsb-value:visible,select.dtsb-value:visible');
  await expect(value).toHaveCount(1);
  await expect(value).toBeVisible();
  if(await value.evaluate(el=>el.tagName==='SELECT'))await value.selectOption({label:'2'});
  else await value.fill('2');
  await expect.poll(appliedCount).toBe(7);
  const collection=page.locator('.dt-button-collection:visible');
  const dialogFits=()=>collection.evaluate(el=>{
    const r=el.getBoundingClientRect();
    return r.left>=-1&&r.top>=-1&&r.right<=innerWidth+1&&r.bottom<=innerHeight+1&&
      [...el.querySelectorAll('select,input,button')].filter(control=>control.getBoundingClientRect().width>0)
        .every(control=>{const b=control.getBoundingClientRect();return b.left>=r.left-1&&b.right<=r.right+1});
  });
  await expect.poll(dialogFits).toBe(true);
  await page.screenshot({path:testInfo.outputPath('products-filter-desktop.png'),fullPage:true});
  // Buttons uses a backdrop to close a collection; clicking the heading
  // behind it cannot work. Test keyboard dismissal independently.
  await page.keyboard.press('Escape');
  await expect(builder).toHaveCount(0);
  await expect(table.locator('tbody tr')).toHaveCount(7);
  await expect(table.locator('tbody tr').first()).toContainText('TABLE-0014');
  await expect(table.locator('tbody tr').last()).toContainText('TABLE-0002');
  await expect(table.locator('tbody')).not.toContainText('TABLE-0001');

  const filteredCsv=page.waitForEvent('download',{timeout:15000});
  await page.getByRole('button',{name:'CSV',exact:true}).click();
  const csvText=await fs.readFile(await (await filteredCsv).path(),'utf8');
  for(let i=2;i<=14;i+=2)expect(csvText).toContain('TABLE-'+String(i).padStart(4,'0'));
  for(let i=1;i<14;i+=2)expect(csvText).not.toContain('TABLE-'+String(i).padStart(4,'0'));
  expect(csvText).toContain("'=1+1"); // safe literal, not a spreadsheet formula
  expect(csvText).not.toContain('مدیریت محصول');
  expect(csvText.trim().split(/\r?\n/)).toHaveLength(8);

  await page.getByRole('button',{name:/^ستون ها/}).click();
  const columns=page.locator('.dt-button-collection:visible');
  await expect(columns).toBeVisible();
  const codeToggle=columns.getByRole('button',{name:'کد',exact:true});
  await expect(codeToggle).toHaveAttribute('aria-pressed','true');
  await codeToggle.click();
  await expect(codeToggle).toHaveAttribute('aria-pressed','false');
  await expect(codeHeader).toHaveCount(0);
  await page.locator('.dt-button-background:visible').click({position:{x:5,y:5}});
  await expect(columns).toHaveCount(0);
  const filteredExcel=page.waitForEvent('download',{timeout:15000});
  await page.getByRole('button',{name:'Excel',exact:true}).click();
  const filteredXlsx=await JSZip.loadAsync(await fs.readFile(await (await filteredExcel).path()));
  const filteredSheet=await filteredXlsx.file('xl/worksheets/sheet1.xml').async('string');
  expect(filteredSheet).toContain('Fixture table 0002');
  expect(filteredSheet).not.toContain('Fixture table 0001');
  expect(filteredSheet).not.toContain('TABLE-0014');
  expect(filteredSheet).not.toContain('مدیریت محصول');
  expect(filteredSheet).not.toMatch(/<f[ >]/);
  expect(filteredSheet).toContain('=1+1');
  // Restore the actual column through the toolbar.
  await page.getByRole('button',{name:/^ستون ها/}).click();
  await expect(codeToggle).toHaveAttribute('aria-pressed','false');
  await codeToggle.click();
  await expect(codeToggle).toHaveAttribute('aria-pressed','true');
  await page.locator('.dt-button-background:visible').click({position:{x:5,y:5}});
  await expect(columns).toHaveCount(0);
  await expect(codeHeader).toBeVisible();

  await page.setViewportSize({width:390,height:844});
  await page.getByRole('button',{name:/^فیلتر پیشرفته/}).click();
  await expect(builder).toBeVisible();
  await expect.poll(dialogFits).toBe(true);
  await expect.poll(appliedCount).toBe(7);
  // Mobile selects should be normal touch controls, not 110px-tall
  // boxes created by a flex-basis on a vertical flex layout.
  const mobileFields=builder.locator('select.dtsb-data,select.dtsb-condition,select.dtsb-value,input.dtsb-value');
  await expect.poll(()=>mobileFields.evaluateAll(els=>els.length===3&&els.every(e=>{const b=e.getBoundingClientRect();return b.height>=36&&b.height<=48&&b.width>=80}))).toBe(true);
  await expect.poll(()=>builder.locator('.dtsb-logicContainer:visible').evaluateAll(els=>els.every(e=>e.getBoundingClientRect().height<=48))).toBe(true);
  await page.screenshot({path:testInfo.outputPath('products-filter-mobile.png'),fullPage:false});
  await builder.getByRole('button',{name:'پاک کردن',exact:true}).click();
  await expect.poll(appliedCount).toBe(14);
  await page.keyboard.press('Escape');
  await expect(builder).toHaveCount(0);
  await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
  await expect(table).toHaveClass(/collapsed/);
  await expect(table.getByRole('columnheader',{name:/^نسخه فنی/})).toHaveCount(0);
  await expect(table.getByRole('columnheader',{name:/^زبان منتشر شده/})).toHaveCount(0);
  const firstRow=table.locator('tbody tr').first();
  const firstCode=firstRow.locator('td[dir=ltr]');
  await expect(firstCode).toBeVisible();
  await expect(firstCode).toHaveText('TABLE-0014');
  await expect.poll(()=>firstCode.evaluate(el=>{const r=document.createRange();r.selectNodeContents(el);return r.getClientRects().length===1})).toBe(true);
  const details=firstRow.getByRole('button',{name:'جزئیات =1+1',exact:true});
  await expect(details).toBeVisible();
  await expect(details).toHaveAttribute('aria-expanded','false');
  await details.focus();await page.keyboard.press('Enter');
  await expect(details).toHaveAttribute('aria-expanded','true');
  const hiddenDetails=table.locator('tbody tr.child .dtr-details');
  await expect(hiddenDetails).toContainText('نسخه فنی');
  await expect(hiddenDetails).toContainText('زبان منتشر شده');
  await expect(hiddenDetails).toContainText('2');
  await expect(hiddenDetails).toContainText('0');
  await page.screenshot({path:testInfo.outputPath('products-row-details-mobile.png'),fullPage:false});
  await details.focus();await page.keyboard.press('Enter');
  await expect(details).toHaveAttribute('aria-expanded','false');
  await expect(hiddenDetails).toHaveCount(0);
  const firstAction=firstRow.getByRole('link',{name:'مدیریت محصول',exact:true});
  await expect(firstAction).toBeVisible();
  const usableAction=()=>firstAction.evaluate(el=>{const r=el.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1&&r.width>=32});
  await expect.poll(usableAction).toBe(true);
  await page.screenshot({path:testInfo.outputPath('products-table-mobile.png'),fullPage:true});
  await firstAction.click();
  await expect(page.getByRole('heading',{name:'=1+1',exact:true})).toBeVisible();


}

export async function testCatalogScale({page},testInfo){
  const seed=JSON.parse(await fs.readFile('docs/catalog-seed.json','utf8'));
  const table=page.locator('#catalog-table');
  // Load a full 1000-row client batch through the real import workflow.
  // Multiple imports may exceed 1000 products overall; global search must find
  // the final record even if it falls outside the first client batch.
  await page.setViewportSize({width:1440,height:900});
  const fullBatch=Array.from({length:1000},(_,i)=>{
    const n=String(i).padStart(4,'0');
    return {id:'be123100-1302-4000-8000-00000000'+(2000+i),status:'approved',version:1,created_at:'2026-12-29T00:00:00Z',updated_at:'2026-12-29T00:00:00Z',values:{name_fa:i===999?'پوشش آزمایشی بلند برای بررسی خوانایی نام فارسی در جدول و نمایش کامل جزئیات محصول':'Scale table '+n,code:'SCOPE-'+n,slug:'scope-table-'+n,category:i%2===0?'category_1':'category_2',gloss:i%3===0?'gloss_1':'gloss_3',location:i%2===0?['location_1']:['location_1','location_2'],base:i%4===0?'base_2':'base_1',short_description:'Synthetic scale test',packaging:[]}};
  });
  await page.goto(route('/admin/products/import'));
  await page.locator('#catalog').setInputFiles({name:'entry-table-scale.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify({...seed,revision:7,products:fullBatch}))});
  await page.getByRole('button',{name:'بررسی فایل',exact:true}).click();
  await expect(page.getByRole('table',{name:'پیش نمایش ورود'})).toContainText('SCOPE-0999');
  const committed=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')==='/admin/products/import/commit');
  await page.getByRole('button',{name:'ثبت اطلاعات تایید شده',exact:true}).click();
  expect((await committed).status()).toBe(303);
  await expect(page.locator('#catalog-total')).toContainText('1018 محصول');
  await expect(table).toHaveAttribute('data-table-ready','true');
  await expect.poll(()=>page.evaluate(()=>window.NikCatalogTable.rows().count())).toBe(1000);
  await expect(page.locator('#catalog-scope-note')).toContainText('1000 از 1018 محصول');
  await expect(page.locator('#catalog-scope-note')).toContainText('فیلتر و خروجی جدول فقط برای این بخش است');
  await page.getByRole('link',{name:'بخش بعدی'}).click();
  await expect.poll(()=>page.evaluate(()=>window.NikCatalogTable?.rows().count())).toBe(18);
  await page.locator('#catalog-query').fill('SCOPE-0999');
  await page.getByRole('button',{name:'جستجو در کل',exact:true}).click();
  await expect(page.locator('#catalog-total')).toContainText('1 مطابق جستجو');
  await expect(table.locator('tbody')).toContainText('SCOPE-0999');
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await page.screenshot({path:testInfo.outputPath('products-global-query.png'),fullPage:true});
  await page.getByRole('link',{name:'پاک کردن',exact:true}).click();
  await expect.poll(()=>page.evaluate(()=>window.NikCatalogTable?.rows().count())).toBe(1000);

}
