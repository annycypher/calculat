// theme-dark.js — переключает документ в тёмную тему перед снимком экрана.
// Используется cdp-geom.ps1: JS выполняется, затем снимается скриншот.
(() => {
  document.documentElement.setAttribute('data-theme', 'dark');
  const cs = getComputedStyle(document.body);
  return 'тема=' + document.documentElement.getAttribute('data-theme') + ' фон=' + cs.backgroundColor;
})()
