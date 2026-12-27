// №130 заменяет карту №128. Все внешние запросы перехватываются до отправки.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PKKS_PLAYWRIGHT);
const { firefox, webkit } = require(process.env.PW_SECOND);
const root = 'http://127.0.0.1:44181';
const plan = 'https://dev.polymap.ru/pkks';
const dev = 'https://kavweb.ru/';
const widths = [1440,390,320,360,375,379,380,412,414,430,431,432,480,576,739,740,768,992,1024,1025,1200,1280,1920,2560];
const cases = widths.map(w => [w, w === 320 ? 568 : w === 360 ? 720 : w === 390 ? 844 : w === 768 ? 1024 : 900]);
cases.push([844,390],[568,320],[1024,768]);

function geometry() {
  const el = s => document.querySelector(s);
  const box = s => el(s).getBoundingClientRect();
  const style = s => getComputedStyle(el(s));
  const bottom = '.site-footer__bottom p', link = '.site-footer__developer', label = link+' span';
  const text = box(label), logo = box('.abk'), image = box('.imgEntrance img');
  const contact = box('.contacts-content'), pay = box('.contacts-payment__button');
  const nav = [...document.querySelectorAll('.site-footer__nav a')];
  const outside = [...document.querySelectorAll('.contacts-panel *, #footer *')].some(e=>{
    const r=e.getBoundingClientRect();
    return r.x < -1 || r.right > innerWidth+1;
  });
  return {
    overflow:document.documentElement.scrollWidth-innerWidth, outside,
    separated:innerWidth>=740 ? contact.right<=image.left : contact.bottom<=image.top,
    nav:nav.length===5 && nav.every((e,i)=>e.hash==='#link'+(i+1) && el(e.hash)?.tagName==='H2' && e.offsetHeight>=44),
    copyright:el(bottom).textContent.includes('©') && el(bottom).textContent.includes(el('.site-footer__name').textContent),
    font:style(label).fontSize, copyFont:style(bottom).fontSize, line:style(label).lineHeight,
    typeface:style(label).fontFamily, width:logo.width, height:logo.height,
    gap:logo.left-text.right, delta:logo.top+logo.height/2-text.top-text.height/2,
    row:text.height<=parseFloat(style(label).lineHeight)+1 && box(link).height>=44,
    photo:[image.width,image.height], caption:box('.imgEntrance__caption').top>=image.top,
    payment:Math.abs(pay.width-pay.height)<1 && Math.abs(pay.bottom-pay.height/2-box('.contacts-panel').top)<1,
    tail:Math.round(box('#footer').bottom-box('#smooth-content').bottom)
  };
}

async function interactions(ctx,p,name,touch) {
  const focus = ['.imgEntrance__link',...Array.from({length:5},(_,i)=>'.site-footer__nav a:nth-child('+(i+1)+')'),'.site-footer__developer'];
  await p.locator('.contacts-list a[href^="mailto:"]').focus();
  for (const selector of focus) {
    await p.keyboard.press('Tab');
    // В WebKit для Windows переход Tab по ссылкам зависит от системной настройки.
    if (name==='webkit') await p.locator(selector).focus();
    assert(await p.locator(selector).evaluate(e=>e===document.activeElement && e.matches(':focus-visible') && parseFloat(getComputedStyle(e).outlineWidth)>=2),selector);
  }
  for (const [selector,url] of [['.imgEntrance img',plan],['.imgEntrance__caption',plan],['.site-footer__developer',dev]]) {
    const link=p.locator(selector);
    await link.evaluate(e=>{
      const s=window.ScrollSmoother?.get();
      if(s) s.scrollTo(e,false,'center center');
      else e.scrollIntoView({block:'center',behavior:'instant'});
    });
    await p.waitForTimeout(380);
    const [popup]=await Promise.all([ctx.waitForEvent('page',{timeout:7500}),touch?link.tap():link.click()]);
    await popup.waitForLoadState();
    assert.equal(popup.url(),url);
    await popup.close();
  }
}

async function test(name,type) {
  const b=await type.launch();
  const results=[];
  let size;
  try {
    for (const [width,height] of cases) {
      size=width+'x'+height;
      const touch=width<=768 || height<800;
      const ctx=await b.newContext({viewport:{width,height},hasTouch:touch,locale:'ru-RU'});
      const external=[],errors=[];
      await ctx.route('**/*',route=>{
        const url=new URL(route.request().url());
        if (url.origin===root) return route.continue();
        external.push(url.href);
        return route.fulfill({status:200,contentType:'text/plain',body:'Контроль перехода'});
      });
      const p=await ctx.newPage();
      p.setDefaultTimeout(7500);
      p.on('pageerror',e=>errors.push(e.name));
      p.on('console',m=>{ if(m.type()==='error') errors.push(m.type()); });
      p.on('response',r=>{ if(r.status()>=400) errors.push(r.status()); });
      p.on('requestfailed',r=>{ if(new URL(r.url()).origin===root) errors.push(r.resourceType()); });
      assert.equal((await p.goto(root+'/#link5')).status(),200);
      await p.evaluate(()=>document.fonts.ready);
      await p.locator('.imgEntrance img').evaluate(async e=>{e.loading='eager';await e.decode();});
      await p.waitForTimeout(700);
      assert.equal(await p.locator('iframe,.sbp__direct,script[src*="contact-map"],.map,.map__frame,.map__actions,.pkks-plan,a[href*="rtext="],.contacts-list div:first-child a,#footer a[href^="tel:"],#footer a[href^="mailto:"]').count(),0);
      assert.equal(await p.locator('a[href*="polymap.ru"]').count(),1);
      assert.equal(await p.locator('.imgEntrance__link .imgEntrance__caption').count(),1);
      assert.equal(await p.locator('#footer a').count(),6);
      for (const protocol of ['tel:','mailto:']) assert(await p.locator('.contacts-list a[href^="'+protocol+'"]').count());
      for (const [s,url] of [['.imgEntrance__link',plan],['.site-footer__developer',dev]]) {
        const link=p.locator(s);
        assert.equal(await link.getAttribute('href'),url);
        assert.equal(await link.getAttribute('target'),'_blank');
        assert.equal(await link.getAttribute('rel'),'noopener noreferrer');
        assert(await link.evaluate(e=>!!(e.getAttribute('aria-label')||e.textContent.trim())));
      }
      assert(await p.locator('.abk').evaluate(e=>e.complete && e.naturalWidth>0 && e.alt==='KAVWEB' && e.getAttribute('src')==='img/kavweb-on-dark.svg'));
      const d=await p.evaluate(geometry);
      assert(!d.overflow && !d.outside && d.separated && d.nav && d.copyright && d.payment && d.caption && Math.abs(d.tail)<=1,JSON.stringify(d));
      assert(d.font==='13px' && d.copyFont===d.font && d.typeface.includes('Manrope') && d.width===27 && Math.abs(d.height-27*49/81)<0.6 && d.row && Math.abs(d.delta+2)<0.6 && Math.abs(d.gap-7)<0.6,JSON.stringify(d));
      assert.deepEqual(external,[]);
      if ([1440,390,320,768].includes(width)) {
        await p.addScriptTag({path:process.env.AXE});
        const issues=await p.evaluate(async()=> (await axe.run(document.querySelectorAll('.contacts-panel,#footer'))).violations.map(v=>[v.id,v.nodes.map(n=>n.target)]));
        assert.deepEqual(issues,[]);
      }
      if ([390,1440].includes(width)) {
        await interactions(ctx,p,name,touch);
        assert.deepEqual(external,[plan,plan,dev]);
      }
      await p.evaluate(()=>{document.documentElement.style.fontSize='200%';});
      const zoom=await p.evaluate(geometry);
      assert(zoom.font==='26px' && !zoom.outside && zoom.separated && zoom.caption && zoom.row,JSON.stringify(zoom));
      assert.deepEqual(errors,[]);
      results.push({size,d,zoom,transitions:external.length,errors});
      fs.writeFileSync(path.join(process.env.WK,'contacts-'+name+'.json'),JSON.stringify(results));
      await ctx.close();
    }
    console.log(name,results.length);
  } catch(e) {
    console.error(name,size,e.message.slice(0,600),e.stack.split('\n').filter(l=>l.includes('.cjs:')).slice(-1));
    process.exitCode=1;
  } finally {await b.close();}
}
Promise.all(Object.entries({chromium,firefox,webkit})
  .filter(([name])=>!process.argv[2]||process.argv.slice(2).includes(name))
  .map(([name,type])=>test(name,type)));
