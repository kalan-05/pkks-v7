// Только изолированный стенд PKKS. Запросы за пределы локального сайта блокируются до отправки.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { chromium } = require(process.env.PKKS_PLAYWRIGHT);
const { firefox, webkit } = require(process.env.PW_SECOND);
const output = process.env.WK;
const origin = 'http://127.0.0.1:44178';
const shot = name => path.join(output, name + '.png');
const button = '.contacts-payment__button';
const widths = [1440, 390, 360, 320, 768, 576, 480, 992, 1024, 1200, 1920, 2560];
const cases = widths.map(w => [w, w === 320 ? 568 : w === 360 ? 720 : w === 390 ? 844 : w === 768 ? 1024 : 900]);
cases.push([844, 390], [568, 320], [1024, 768]);
const outputFile = name => path.join(output, name + '.json');
const hash = bytes => crypto.createHash('sha256').update(bytes).digest('hex');

async function test(name, browserType) {
  const browser = await browserType.launch();
  const results = [];
  const seen = [];
  let size, current;
  try {
    for (const [width, height] of cases) {
      size = width + 'x' + height;
      const touch = width <= 768 || height < 800;
      const ctx = await browser.newContext({
        viewport: { width, height }, hasTouch: touch, locale: 'ru-RU',
        reducedMotion: 'reduce', acceptDownloads: true
      });
      const errors = [];
      await ctx.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.hostname === 'qr.nspk.ru') seen.push(size);
        return url.origin === origin ? route.continue() : route.abort();
      });
      const p = await ctx.newPage();
      current = p;
      p.setDefaultTimeout(16000);
      p.on('pageerror', e => errors.push(e.name));
      p.on('console', m => {
        if (m.type() === 'error' && !m.text().includes('Failed to load resource')) errors.push(m.type());
      });
      await p.goto(origin + '/#payment', { waitUntil: 'domcontentloaded' });
      await p.waitForLoadState('load');
      await p.evaluate(() => document.fonts.ready);
      await p.waitForTimeout(850);
      const trigger = p.locator(button);
      assert.equal(await p.locator('a[href*="qr.nspk.ru"],.sbp__direct').count(), 0);
      await trigger.evaluate(el => {
        const smoother = window.ScrollSmoother?.get();
        if (smoother) smoother.scrollTo(el, false, 'center center');
        else el.scrollIntoView({block:'center'});
      });
      await p.waitForTimeout(950);
      await trigger.scrollIntoViewIfNeeded();
      await p.waitForTimeout(400);
      const before = await p.evaluate(() => scrollY);
      if (touch) await trigger.tap(); else await trigger.click();
      await p.waitForSelector('#sbp[open] .sbp__code', { state: 'visible' });
      const dialog = p.locator('#sbp');
      const inspect = () => dialog.evaluate(el => {
        const b = el.getBoundingClientRect();
        const img = el.querySelector('img').getBoundingClientRect();
        return {
          width: Math.round(img.width), overflow: Math.max(document.documentElement.scrollWidth-innerWidth, el.scrollWidth-el.clientWidth),
          outside: b.left < -1 || b.top < -1 || b.right > innerWidth+1 || b.bottom > innerHeight+1,
          clipped: img.top < b.top-1 || img.bottom > b.bottom+1, scroll: el.scrollHeight - el.clientHeight
        };
      });
      const dims = await inspect();
      assert(!dims.overflow && !dims.outside && !dims.clipped && dims.scroll <= 1 && dims.width >= 165, JSON.stringify(dims));
      const save = p.locator('.sbp__save');
      const mobile = await save.isVisible();
      if (width <= 390) assert(mobile, 'Нет сохранения на телефоне');
      if (width >= 1200) assert(!mobile, 'Лишняя кнопка на компьютере');
      const focused = () => p.evaluate(() => document.activeElement.className);
      assert.equal(await focused(), 'sbp__close');
      await p.keyboard.press('Tab');
      assert.equal(await focused(), mobile ? 'sbp__save' : 'sbp__close');
      await p.keyboard.press('Shift+Tab');
      assert.equal(await focused(), 'sbp__close');
      const screenshot = {
        'chromium1440x900':'02-desktop', 'webkit390x844':'03-ios-webkit',
        'chromium360x720':'04-android-chromium', 'chromium768x1024':'05-tablet',
        'chromium320x568':'06-small', 'webkit568x320':'11-landscape'
      }[name+size];
      if (screenshot) await p.screenshot({path:shot(screenshot)});
      let download, axe;
      if (width === 360) {
        const event = p.waitForEvent('download');
        await save.click();
        const d = await event;
        assert.equal(d.suggestedFilename(), 'PKKS-SBP.png');
        download = hash(fs.readFileSync(await d.path()));
        assert.equal(download, await p.locator('.sbp__code').getAttribute('data-sha256'));
        if (name === 'chromium') {
          await d.saveAs(path.join(output,'PKKS-SBP.png'));
          await p.screenshot({path:shot('07-download')});
        }
      }
      if (name === 'chromium' && [1440, 320].includes(width)) {
        await p.addScriptTag({path:process.env.AXE});
        axe = await p.evaluate(async () => (await window.axe.run(document.querySelector('#sbp'))).violations.map(v => v.id));
        assert.deepEqual(axe, []);
      }
      await p.keyboard.press('Escape');
      await p.waitForFunction(() => document.activeElement === document.querySelector('.contacts-payment__button')
        && !document.documentElement.classList.contains('sbp-open'));
      const drift = Math.abs((await p.evaluate(() => scrollY)) - before);
      assert(drift <= 3, 'Прокрутка ' + drift);
      await trigger.evaluate(el => { el.click(); el.click(); });
      if (width === 390) {
        await p.setViewportSize({width, height:640});
        const reduced = await inspect();
        assert(!reduced.overflow && !reduced.outside && !reduced.clipped);
        await p.setViewportSize({width, height});
      }
      await p.locator('.sbp__close').click();
      assert(!await dialog.isVisible());
      if (width === 1440) {
        await trigger.focus();
        await p.keyboard.press('Enter');
        await p.waitForSelector('#sbp[open]');
        await p.mouse.click(10, 10);
        assert(!await dialog.isVisible());
      }
      assert.deepEqual(seen, []);
      assert.deepEqual(errors, []);
      results.push({size, mobile, dims, drift, errors, download, axe});
      fs.writeFileSync(outputFile(name), JSON.stringify(results));
      await ctx.close();
    }
    console.log(name, results.length);
  } catch (e) {
    if (current && !current.isClosed()) console.log(await current.evaluate(() => [document.querySelector('#sbp')?.open, document.querySelector('.sbp__status')?.textContent]));
    console.log(name, size, e.name, e.message.slice(0,160), e.stack.split('\n').filter(s => s.includes('.cjs:')).slice(-2));
    process.exitCode = 1;
  } finally { await browser.close(); }
}

Promise.all(Object.entries({chromium, firefox, webkit})
  .filter(([name]) => !process.argv[2] || process.argv.slice(2).includes(name))
  .map(([name, type]) => test(name, type))).catch(e => {console.log(e.message.slice(0,180));process.exitCode=1;});
