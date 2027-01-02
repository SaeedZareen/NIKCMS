import {expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import {deflateSync} from 'node:zlib';
const path=(r,params={})=>'/index.php?'+new URLSearchParams({r,...params}).toString();
// Deliberately synthetic geometric image, not company/product or stock artwork.
function fixtureImage(){
  const w=800,h=360,pixels=Buffer.alloc((w*3+1)*h);
  for(let y=0;y<h;y++)for(let x=0;x<w;x++){
    const i=y*(w*3+1)+1+x*3;
    const color=x<260?[45,88,161]:x<540?[196,165,73]:[223,230,240];
    const factor=(y%90<45)?1:0.91;
    for(let k=0;k<3;k++)pixels[i+k]=Math.round(color[k]*factor);
  }
  const chunk=(tag,data)=>{
    const prefix=Buffer.alloc(4);prefix.writeUInt32BE(data.length);
    const payload=Buffer.concat([Buffer.from(tag),data]);let crc=0xffffffff;
    for(const b of payload){crc^=b;for(let i=0;i<8;i++)crc=(crc>>>1)^((crc&1)?0xedb88320:0);}
    const suffix=Buffer.alloc(4);suffix.writeUInt32BE((crc^0xffffffff)>>>0);
    return Buffer.concat([prefix,payload,suffix]);
  };
  const ihdr=Buffer.alloc(13);ihdr.writeUInt32BE(w,0);ihdr.writeUInt32BE(h,4);ihdr[8]=8;ihdr[9]=2;
  return Buffer.concat([Buffer.from([137,80,78,71,13,10,26,10]),chunk('IHDR',ihdr),chunk('IDAT',deflateSync(pixels)),chunk('IEND',Buffer.alloc(0))]);
}
export async function testPublicHome({page,browser},testInfo){
  const guest=await browser.newContext({baseURL:"http://127.0.0.1:8085"});
  const pub=await guest.newPage();const external=[],errors=[];
  pub.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:8085/'))external.push(r.url())});
  pub.on('pageerror',e=>errors.push(String(e)));
  const home=path('/',{locale:'fa'});
  const edit=path('/admin/site/edit',{key:'home',locale:'fa'});
  const layout=path('/admin/site/edit',{key:'layout',locale:'fa'});
  const submit=async(name,route,status=303)=>{
    const [response]=await Promise.all([
      page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).searchParams.get('r')===route),
      page.waitForEvent('domcontentloaded'),
      page.getByRole('button',{name,exact:true}).click()
    ]);
    expect(response.status()).toBe(status);
  };
  try{
    await page.goto(path('/admin/site/media'));
    await page.locator('#media-label').fill('Fixture home image');
    const blob=fixtureImage();
    await page.locator('#media-image').setInputFiles({name:'home-fixture.png',mimeType:'image/png',buffer:blob});
    await submit('افزودن فایل','/admin/site/media');
    const card=page.locator('.media-card').filter({has:page.getByRole('img',{name:'Fixture home image'})});
    await expect(card).toContainText('800 × 360');
    const thumb=await card.locator('img').getAttribute('src');
    const id=new URL(thumb,'http://127.0.0.1:8085').searchParams.get('id');
    const original=path('/media',{id});
    const removalToken=await card.locator('input[name=_csrf]').inputValue();
    expect((await guest.request.get(original)).status()).toBe(404);
    await page.goto(edit);
    await page.locator('#site-title').fill('خانه جدید آزمایشی');
    await page.locator('#site-lead').fill('معرفی کوتاه ساختگی برای آزمون طراحی');
    await page.locator('#site-body').fill('متن معرفی آزمایشی، بدون ادعای فنی');
    await page.locator('#home-hero').selectOption(id);
    await page.locator('#home-hero-alt').fill('تصویر هندسی آزمایشی');
    await page.locator('#home-why-title').fill('ویژگی های آزمایشی');
    for(let n=1;n<=3;n++){
      await page.locator('#home-why-'+n+'-title').fill('ویژگی آزمایشی '+n);
      await page.locator('#home-why-'+n+'-body').fill('توضیح ساختگی '+n);
    }
    await submit('ذخیره پیش نویس','/admin/site/edit');
    const heroVersion=await page.locator('form:has(#site-title) input[name=version]').inputValue();
    await pub.goto(home);
    await expect(pub.locator('h1')).toHaveText('خانه آزمایشی');
    await expect(pub.locator('.home-hero-img')).toHaveCount(0);
    expect((await guest.request.get(original,{headers:{'If-None-Match':'*'}})).status()).toBe(404);
    const protectedRemove=await page.request.post(path('/admin/site/media/remove'),{form:{_csrf:removalToken,id},maxRedirects:0});
    expect(protectedRemove.status()).toBe(409);
    await page.getByRole('link',{name:'پیش نمایش',exact:true}).click();
    await expect(page.locator('h1')).toHaveText('خانه جدید آزمایشی');
    await expect(page.locator('.home-hero-img')).toHaveAttribute('alt','تصویر هندسی آزمایشی');
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content','noindex,nofollow');
    await page.getByRole('link',{name:'بازگشت به ویرایش'}).click();
    await submit('انتشار پیش نویس','/admin/site/publish');
    const first=await guest.request.get(original);expect(first.status()).toBe(200);
    expect(await first.body()).toEqual(blob);const etag=first.headers().etag;expect(etag).toMatch(/^"[a-f0-9]{64}"$/);
    expect((await guest.request.get(original,{headers:{'If-None-Match':etag}})).status()).toBe(304);
    await pub.goto(home);
    await expect(pub.locator('.home-why-card')).toHaveCount(3);
    await expect(pub.locator('.home-group-grid a')).toHaveCount(2);
    await expect.poll(()=>pub.locator('.home-hero-img').evaluate(img=>img.complete&&img.naturalWidth===800)).toBe(true);
    await page.goto(path('/admin/site/media',{edit:id}));
    await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('تصویر خانه');
    await expect(page.getByRole('table',{name:'کاربرد رسانه'})).toContainText('نسخه انتشار');
    // Revoke public access while keeping the historical reference, then restore.
    await page.goto(edit);
    await page.locator('#home-hero').selectOption('');
    await page.locator('#home-hero-alt').fill('');
    await submit('ذخیره پیش نویس','/admin/site/edit');await submit('انتشار پیش نویس','/admin/site/publish');
    expect((await guest.request.get(original,{headers:{'If-None-Match':etag}})).status()).toBe(404);
    expect((await page.request.post(path('/admin/site/media/remove'),{form:{_csrf:removalToken,id},maxRedirects:0})).status()).toBe(409);
    await submit('انتشار نسخه '+heroVersion,'/admin/site/publish');
    expect((await guest.request.get(original,{headers:{'If-None-Match':etag}})).status()).toBe(304);
    await pub.reload();
    await expect(pub.locator('.home-hero-img')).toHaveAttribute('alt','تصویر هندسی آزمایشی');
    // Existing footer fields are optional, locale-versioned, provider links only:
    // never an embed, redirect or network lookup.
    await page.goto(layout);await page.getByRole('tab',{name:'فوتر',exact:true}).click();
    await page.locator('#social-instagram').fill('https://instagram.com.example.invalid/fake');
    await submit('ذخیره پیش نویس','/admin/site/edit',409);
    await page.goto(layout);await page.getByRole('tab',{name:'فوتر',exact:true}).click();
    const socials={instagram:'https://www.instagram.com/nikcms_ci_fixture_only/',linkedin:'https://www.linkedin.com/company/nikcms-ci-fixture-only/',aparat:'https://www.aparat.com/nikcms_ci_fixture_only',whatsapp:'https://wa.me/0000000000'};
    for(const [name,url] of Object.entries(socials))await page.locator('#social-'+name).fill(url);
    await submit('ذخیره پیش نویس','/admin/site/edit');
    await pub.reload();await expect(pub.locator('.site-social a')).toHaveCount(0);
    await submit('انتشار پیش نویس','/admin/site/publish');
    await pub.reload();await expect(pub.locator('.site-social a')).toHaveCount(4);
    for(const url of Object.values(socials))await expect(pub.locator('.site-social a[href="'+url+'"]')).toHaveCount(1);
    for(const width of [320,390,1440]){
      await pub.setViewportSize({width,height:900});
      expect(await pub.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
      await pub.screenshot({path:testInfo.outputPath('fixed-home-'+width+'.png'),fullPage:true});
      const axe=await new AxeBuilder({page:pub}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();
      expect(axe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)}))).toEqual([]);
    }
    await pub.getByRole('link',{name:'مشاهده محصولات',exact:true}).click();await expect(pub.locator('main.catalog-public')).toBeVisible();
    expect(external).toEqual([]);expect(errors).toEqual([]);
  }finally{await guest.close()}
}
