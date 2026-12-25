(() => {
  'use strict';

  const button = document.querySelector('.contacts-payment__button');
  const dialog = document.getElementById('sbp');
  if (!button || !dialog || typeof dialog.showModal !== 'function') return;

  const close = dialog.querySelector('.sbp__close');
  const image = dialog.querySelector('.sbp__code');
  const body = dialog.querySelector('.sbp__body');
  const status = dialog.querySelector('.sbp__status');
  const save = dialog.querySelector('.sbp__save');
  const hint = dialog.querySelector('.sbp__hint');
  if (!close || !image || !body || !status || !save || !hint) return;

  let paused = null;
  let file = null;
  let loading = false;
  let sharing = false;
  const initialHint = hint.textContent;
  const screenshot = 'Сделайте снимок экрана или отсканируйте код другим телефоном.';

  // Из одного проверенного файла получаем и изображение, и загрузку без перекодирования.
  async function loadCode() {
    if (file || loading) return;
    loading = true;
    status.textContent = 'Загружаем QR-код…';
    let timeout;
    let src;
    try {
      const controller = new AbortController();
      timeout = setTimeout(() => controller.abort(), 12000);
      const response = await fetch(image.dataset.src, {
        signal: controller.signal, mode: 'same-origin', redirect: 'error', cache: 'no-store'
      });
      if (!response.ok) throw Error();
      const blob = await response.blob();
      if (blob.type !== 'image/png' || !blob.size || blob.size > 1048576) throw Error();
      const digest = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer());
      const hex = Array.from(new Uint8Array(digest), n => n.toString(16).padStart(2, '0')).join('');
      if (hex !== image.dataset.sha256) throw Error();

      src = URL.createObjectURL(blob);
      image.src = src;
      await image.decode();
      if (!image.naturalWidth || image.naturalWidth !== image.naturalHeight) throw Error();
      file = blob;
      status.hidden = true;
      body.hidden = false;
    } catch {
      if (src) URL.revokeObjectURL(src);
      image.removeAttribute('src');
      status.textContent = status.dataset.unavailable;
    } finally {
      clearTimeout(timeout);
      loading = false;
    }
  }

  save.addEventListener('click', async () => {
    if (!file || sharing) return;
    const name = 'PKKS-SBP.png';
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent)
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    sharing = true;
    try {
      // На iPhone выгрузка в «Файлы» сама по себе не добавляет снимок в «Фото».
      if (ios && window.File && navigator.canShare && navigator.share) {
        const files = [new File([file], name, { type: file.type })];
        if (navigator.canShare({ files })) {
          hint.textContent = 'В меню «Поделиться» выберите «Сохранить изображение», если этот пункт доступен.';
          await navigator.share({ files });
          hint.textContent = 'Проверьте «Фото». Если изображения нет, сделайте снимок экрана.';
          return;
        }
      }
      const link = document.createElement('a');
      if (!('download' in link)) throw Error();
      link.href = image.src;
      link.download = name;
      document.body.append(link);
      try { link.click(); } finally { link.remove(); }
      hint.textContent = ios
        ? 'Проверьте «Файлы» → «Загрузки». Чтобы добавить в «Фото», откройте файл и выберите «Поделиться» → «Сохранить изображение».'
        : 'Проверьте папку «Загрузки». Если изображения нет в галерее, сделайте снимок экрана.';
    } catch (error) {
      hint.textContent = error.name === 'AbortError'
        ? 'Сохранение отменено. Можно сделать снимок экрана.'
        : 'Не удалось сохранить изображение. ' + screenshot;
    } finally {
      sharing = false;
    }
  });

  function unlock() {
    if (dialog.open) return;
    document.documentElement.classList.remove('sbp-open');
    if (paused) {
      paused.paused(false);
      paused = null;
    }
    button.focus({ preventScroll: true });
  }

  button.addEventListener('click', () => {
    if (dialog.open) return;
    try {
      hint.textContent = initialHint;
      dialog.showModal();
      if (!dialog.open) throw Error();
      dialog.scrollTop = 0;
      const smoother = window.ScrollSmoother?.get();
      if (smoother && !smoother.paused()) {
        smoother.paused(true);
        paused = smoother;
      }
      document.documentElement.classList.add('sbp-open');
      close.focus({ preventScroll: true });
      loadCode();
    } catch {
      if (dialog.open) dialog.close();
      button.disabled = true;
      unlock();
    }
  });

  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', unlock);
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const box = dialog.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX >= box.right
        || event.clientY < box.top || event.clientY >= box.bottom) dialog.close();
  });
  dialog.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    event.preventDefault();
    const mobile = save.getClientRects().length > 0;
    (mobile && document.activeElement === close ? save : close).focus();
  });

  // До завершения инициализации доступно только местное сообщение о недоступности.
  button.setAttribute('aria-haspopup', 'dialog');
  button.disabled = false;
})();
