(() => {
  'use strict';

  const map = document.querySelector('.map__frame');
  if (!map) return;

  // При исходном масштабе отметка находится на 251 пиксель левее центра.
  // На телефоне сдвигаем только обзор. Саму метку задаёт конструктор Яндекса.
  const original = map.src;
  const narrow = matchMedia('(max-width: 640px)');
  const update = () => {
    const target = narrow.matches ? original + '&ll=30.2333,59.985202&z=17' : original;
    if (map.src !== target) map.src = target;
  };

  update();
  narrow.addEventListener('change', update);
})();
