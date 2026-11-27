/* home-mobile-probe.js — геометрия домашней сетки на проде (через cdp-geom.ps1).
   Печатает scrollWidth/вьюпорт, треки .grid и .steps, затем переключает тему
   кнопкой #themeToggle и повторяет замер — правка CSS должна работать в обеих темах. */
(async function () {
  var de = document.documentElement;
  function snap(tag) {
    var g = document.querySelector('.grid'), s = document.querySelector('.steps');
    var o = [tag + ': vw=' + de.clientWidth + ' scrollW=' + de.scrollWidth + ' theme=' + (de.getAttribute('data-theme') || 'светлая')];
    if (g) {
      var cs = getComputedStyle(g);
      o.push('  .grid cols=' + cs.gridTemplateColumns + ' gap=' + cs.gap);
      var kids = g.children, w = [];
      for (var i = 0; i < Math.min(kids.length, 4); i++) { w.push(Math.round(kids[i].getBoundingClientRect().width)); }
      o.push('  .grid карточки: ' + w.join(' / ') + '  (элементов ' + kids.length + ')');
    } else { o.push('  .grid не найден'); }
    if (s) {
      var cs2 = getComputedStyle(s);
      o.push('  .steps cols=' + cs2.gridTemplateColumns + ' gap=' + cs2.gap);
    } else { o.push('  .steps не найден'); }
    return o.join('\n');
  }
  var out = [snap('ДО')];
  var t = document.getElementById('themeToggle');
  if (t) {
    t.click();
    await new Promise(function (r) { setTimeout(r, 500); });
    out.push(snap('ПОСЛЕ клика #themeToggle'));
    t.click();
    await new Promise(function (r) { setTimeout(r, 300); });
    out.push('тема возвращена: ' + (de.getAttribute('data-theme') || 'светлая'));
  } else {
    out.push('кнопки #themeToggle нет');
  }
  return out.join('\n');
})()
