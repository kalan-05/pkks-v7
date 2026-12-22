(() => {
  'use strict';

  const button = document.querySelector('.contacts-payment__button');
  const dialog = document.getElementById('sbp');
  if (!button || !dialog || typeof dialog.showModal !== 'function') return;

  const close = dialog.querySelector('.sbp__close');
  const direct = dialog.querySelector('.sbp__direct');
  const image = dialog.querySelector('.sbp__code');
  if (!image || !close || !direct || direct.href !== button.href) return;

  const phone = () => {
    const touch = navigator.maxTouchPoints > 0 || matchMedia('(pointer: coarse)').matches;
    const shortSide = Math.min(screen.width, screen.height);
    return (touch && shortSide > 0 && shortSide < 600)
      || matchMedia('(max-width: 576px) and (hover: none)').matches;
  };
  let paused = null;

  // До загрузки проверенного изображения кнопка остаётся обычной банковской ссылкой.
  const ready = () => image.complete && image.naturalWidth > 0 && image.naturalWidth === image.naturalHeight;
  const sync = () => {
    if (!phone() && ready()) button.setAttribute('aria-haspopup', 'dialog');
    else button.removeAttribute('aria-haspopup');
  };
  image.addEventListener('load', sync);
  image.addEventListener('error', sync);
  window.addEventListener('resize', sync);
  sync();

  function unlock() {
    document.documentElement.classList.remove('sbp-open');
    if (paused) {
      paused.paused(false);
      paused = null;
    }
    button.focus({ preventScroll: true });
  }

  button.addEventListener('click', event => {
    if (event.defaultPrevented || event.button || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey
        || phone() || !ready() || button.href !== direct.href) return;
    try {
      dialog.showModal();
      if (!dialog.open) return;
      const smoother = window.ScrollSmoother?.get();
      if (smoother && !smoother.paused()) {
        smoother.paused(true);
        paused = smoother;
      }
      document.documentElement.classList.add('sbp-open');
      close.focus({ preventScroll: true });
      event.preventDefault();
    } catch {
      if (dialog.open) dialog.close();
      else unlock();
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
    (document.activeElement === close ? direct : close).focus();
  });
})();
