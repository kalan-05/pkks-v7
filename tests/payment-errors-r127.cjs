// Проверки ошибок загрузки и системного сохранения без внешних переходов.
const {chromium} = require(process.env.PKKS_PLAYWRIGHT);
const assert = require('node:assert/strict');
const fs = require('node:fs');
const root = 'http://127.0.0.1:44178';
const folder = process.env.WK;
const cases = ['nojs','noscript','unsupported','throw','slow','missing','wrong','corrupt','cancel','share','refused','download','resize'];

async function run() {
  const b = await chromium.launch();
  const results = [];
  try {
    for (const mode of cases) {
      const ctx = await b.newContext({
        hasTouch:true,viewport:{width:390,height:844},locale:'ru-RU',javaScriptEnabled:mode!=='nojs',
        userAgent:'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'
      });
      let hits = 0;
      const errors = [];
      await ctx.route('**/*',async r => {
        const u = new URL(r.request().url());
        if (u.hostname === 'qr.nspk.ru') hits++;
        if (u.origin !== root) return r.abort();
        if (mode === 'noscript' && u.pathname === '/js/payment.js') return r.abort();
        if (u.pathname.startsWith('/img/team/payment-')) {
          if (mode === 'slow') await new Promise(done => setTimeout(done,1500));
          if (mode === 'missing') return r.fulfill({status:404});
          if (mode === 'wrong') return r.fulfill({contentType:'image/jpeg',body:'invalid'});
          if (mode === 'corrupt') return r.fulfill({contentType:'image/png',body:'invalid'});
        }
        return r.continue();
      });
      const p = await ctx.newPage();
      p.setDefaultTimeout(8000);
      p.on('pageerror', e => errors.push(e.name));
      await p.addInitScript(mode => {
        if (mode === 'unsupported') HTMLDialogElement.prototype.showModal = undefined;
        if (mode === 'throw') HTMLDialogElement.prototype.showModal = () => { throw Error(); };
        if (['share','cancel','refused'].includes(mode)) {
          Object.defineProperty(navigator,'canShare',{value:({files})=>files[0].type==='image/png'});
          Object.defineProperty(navigator,'share',{value:async ({files})=>{
            const f = files[0];
            window.testFile = [f.name,f.type,f.size];
            if (mode !== 'share') throw new DOMException('',mode === 'cancel'?'AbortError':'NotAllowedError');
          }});
        }
      },mode);
      await p.goto(root+'/#payment',{waitUntil:'domcontentloaded'});
      const trigger = p.locator('.contacts-payment__button');
      if (mode === 'throw' || !['nojs','noscript','unsupported'].includes(mode)) await trigger.evaluate(el => el.click());
      if (['nojs','noscript','unsupported','throw'].includes(mode)) {
        assert(await trigger.isDisabled());
        assert(await p.locator('.contacts-payment__notice').isVisible());
        assert(!await p.locator('a[href*="qr.nspk.ru"]').count());
      } else if (['missing','wrong','corrupt'].includes(mode)) {
        await p.getByText('Сейчас QR-код недоступен.',{exact:false}).filter({visible:true}).first().waitFor();
        assert(!await p.locator('.sbp__save').isVisible());
        if (mode === 'missing') await p.screenshot({path:folder+'/08-unavailable.png'});
      } else {
        if (mode === 'slow') assert(await p.locator('.sbp__status').isVisible());
        const save = p.locator('.sbp__save');
        await save.waitFor();
        if (['share','cancel','refused'].includes(mode)) {
          await save.click();
          const message = await p.locator('.sbp__hint').innerText();
          assert(message.includes({share:'Проверьте «Фото»',cancel:'отменено',refused:'Не удалось'}[mode]));
          const data = await p.evaluate(()=>window.testFile);
          assert(data[0]==='PKKS-SBP.png' && data[1]==='image/png' && data[2]>0);
        }
        if (mode === 'download') {
          const event = p.waitForEvent('download');
          await save.click();
          assert.equal((await event).suggestedFilename(),'PKKS-SBP.png');
          assert((await p.locator('.sbp__hint').innerText()).includes('Файлы'));
        }
        if (mode === 'resize') {
          await p.setViewportSize({width:844,height:390});
          await p.waitForTimeout(180);
          assert(await p.locator('.sbp__code').isVisible());
          assert(await p.locator('#sbp').evaluate(el=>el.scrollWidth<=el.clientWidth));
        }
      }
      assert.equal(hits,0);
      assert.deepEqual(errors,[]);
      results.push(mode);
      await ctx.close();
    }
    fs.writeFileSync(folder+'/negative.json', JSON.stringify(results));
    console.log(results);
  } finally { await b.close(); }
}
run().catch(e=>{console.error(e.message.slice(0,170),e.stack.split('\n').filter(s=>s.includes('.cjs:')));process.exitCode=1;});
