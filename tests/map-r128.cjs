// Изолированный прототип №128. Все внешние переходы перехватываются до отправки.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PKKS_PLAYWRIGHT);
const { firefox, webkit } = require(process.env.PW_SECOND);
const root = 'http://127.0.0.1:44179';
const plan = 'https://dev.polymap.ru/pkks';
const link = '.map__actions a';
const out = name => path.join(process.env.WK, name);
const widths = [1440,320,360,375,390,414,480,576,768,992,1024,1200,1280,1920,2560];
const cases = widths.map(w => [w, w === 320 ? 568 : w === 360 ? 720 : w === 390 ? 844 : w === 768 ? 1024 : 900]);
cases.push([844,390],[568,320],[1024,768]);

async function test(name, type) {
  const b = await type.launch();
  const results = [];
  let size;
  try {
    for (const [width, height] of cases) {
      size = width + 'x' + height;
      const touch = width <= 768 || height < 800;
      const ctx = await b.newContext({viewport:{width,height}, hasTouch:touch, locale:'ru-RU'});
      const external = [], errors = [];
      await ctx.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin === root) return route.continue();
        external.push(url.href);
        return route.fulfill({status:200, contentType:'text/plain', body:'Контроль перехода'});
      });
      const p = await ctx.newPage();
      p.setDefaultTimeout(7500);
      p.on('pageerror', e => errors.push(e.name));
      p.on('console', m => { if (m.type() === 'error') errors.push(m.type()); });
      p.on('response', r => { if (r.status() >= 400) errors.push(r.status()); });
      const home = await p.goto(root+'/#map');
      assert.equal(home.status(),200);
      await p.evaluate(()=>document.fonts.ready);
      await p.waitForTimeout(720);
      const map = p.locator('.map__frame');
      const logo = p.locator('.abk');
      assert.equal(await p.locator('iframe, .sbp__direct, script[src*="contact-map"]').count(),0);
      assert(await map.isVisible() && await p.locator('#plan-office').count() === 1);
      const dims = await p.evaluate(() => {
        const svg = document.querySelector('.pkks-plan');
        const box = document.querySelector('.map__frame').getBoundingClientRect();
        const texts = [...svg.querySelectorAll('text')].filter(e=>e.getBoundingClientRect().width>0);
        const labels = texts.map(e=>e.getBoundingClientRect());
        // Сравниваем контуры надписей с учётом наклона улиц.
        const quads = texts.map(e=>{
          const {x,y,width:w,height:h}=e.getBBox();
          return [[x,y],[x+w,y],[x+w,y+h],[x,y+h]].map(([a,b])=>new DOMPoint(a,b).matrixTransform(e.getScreenCTM()));
        });
        const separated = (a,b) => a.some((p,i)=>{
          const q=a[(i+1)%4];
          const proj=r=>(r.x-p.x)*(q.y-p.y)-(r.y-p.y)*(q.x-p.x);
          return Math.max(...a.map(proj))<=Math.min(...b.map(proj)) || Math.max(...b.map(proj))<=Math.min(...a.map(proj));
        });
        const inside = r => r.x >= box.x-1 && r.y >= box.y-1 && r.right <= box.right+1 && r.bottom <= box.bottom+1;
        const matrix = [...svg.querySelectorAll('use[href="#plan-area"]')].find(e=>e.getBoundingClientRect().width>0).getScreenCTM();
        const pin = [...svg.querySelectorAll('use[href="#plan-pin"]')].find(e=>e.getBoundingClientRect().width>0).getBoundingClientRect();
        const actions = [...document.querySelectorAll('.map__actions a')].map(e=>e.getBoundingClientRect());
        const l = document.querySelector('.abk').getBoundingClientRect();
        return {
          width:Math.round(box.width), height:Math.round(box.height),
          overflow:document.documentElement.scrollWidth-innerWidth,
          clipped:labels.some(r=>!inside(r)) || !inside(pin) || matrix.a*(-12)+matrix.e<box.left || matrix.a*148+matrix.e>box.right,
          overlap:quads.some((a,i)=>quads.slice(i+1).some(r=>!separated(a,r)&&!separated(r,a))),
          distorted:Math.abs(matrix.a-matrix.d)>0.001,
          labels:labels.length, font: getComputedStyle(svg).fontFamily,
          logo:l.width/l.height, buttons: actions.every(r=>r.height>=43 && r.left>=0 && r.right<=innerWidth+1),
          row:Math.abs(actions[1].y-actions[0].y)<1
        };
      });
      assert(!dims.overflow && !dims.clipped && !dims.distorted && !dims.overlap && dims.buttons && dims.labels>=4, JSON.stringify(dims));
      assert(dims.font.includes('Manrope') && Math.abs(dims.logo-81/49)<0.02);
      if (width>=1024) assert(dims.row);
      if (width<=414) assert(!dims.row);
      assert.equal(await logo.getAttribute('src'),'img/kavweb-on-dark.svg');
      assert.equal(await logo.getAttribute('alt'),'KAVWEB');
      assert(await logo.evaluate(e=>e.complete && e.naturalWidth>0));
      const route = await p.locator(link).first().getAttribute('href');
      assert.equal(new URL(route).searchParams.get('rtext'),'~197374, г. Санкт-Петербург, ул. Савушкина, д. 115, к. 1, пом. 24Н');
      assert.equal(new URL(route).origin,'https://yandex.ru');
      const links = ['.address','.contacts-list a.phone[href^="https"]','.imgEntrance__link','.map__frame','.map__actions a:last-child','.map__actions a:first-child','.site-footer__developer'];
      const expected = [plan,plan,plan,plan,plan,route,'https://kavweb.ru/'];
      for (const [i,s] of links.entries()) {
        const el=p.locator(s);
        assert.equal(await el.getAttribute('href'),expected[i]);
        assert.equal(await el.getAttribute('target'),'_blank');
        assert.equal(await el.getAttribute('rel'),'noopener noreferrer');
        assert(await el.evaluate(e=>!!(e.getAttribute('aria-label')||e.textContent.trim())));
      }
      assert.deepEqual(external,[]);
      assert.equal(await p.locator('#plan-parking rect').count(),2);
      assert.equal(await p.locator('.pkks-plan text').filter({hasText:'Вход'}).count(),2);
      if ([1440,390].includes(width)) {
        await map.focus();
        for (const s of ['.map__credit','.map__actions a:first-child','.map__actions a:last-child']) {
          if (name === 'webkit') await p.locator(s).focus(); // WebKit Windows пропускает ссылки при Tab.
          else await p.keyboard.press('Tab');
          assert(await p.locator(s).evaluate(e=>e===document.activeElement));
        }
        for (const [i,s] of links.entries()) {
          const el=p.locator(s);
          await el.evaluate(e=>{
            const smoother=window.ScrollSmoother?.get();
            if(smoother) smoother.scrollTo(e,false,'center center');
            else e.scrollIntoView({block:'center',behavior:'instant'});
          });
          await p.waitForTimeout(390);
          const opened=ctx.waitForEvent('page',{timeout:5500});
          if (name === 'webkit' && !touch && i === 3) await el.press('Enter');
          else if (touch) await el.tap(); else await el.click();
          const popup=await opened;
          await popup.waitForLoadState();
          assert.equal(popup.url(),expected[i]);
          await popup.close();
        }
        assert.deepEqual(external,expected);
      }
      assert.deepEqual(errors,[]);
      results.push({size,dims,transitions:external.length,errors});
      fs.writeFileSync(out('map-'+name+'.json'),JSON.stringify(results));
      await ctx.close();
    }
    console.log(name,results.length);
  } catch (e) {
    console.error(name,size,e.message.slice(0,320),e.stack.split('\n').filter(l=>l.includes('.cjs:')).slice(-1));
    process.exitCode=1;
  } finally {await b.close();}
}
Promise.all(Object.entries({chromium,firefox,webkit})
  .filter(([name])=>!process.argv[2]||process.argv.slice(2).includes(name))
  .map(([name,type])=>test(name,type)));
