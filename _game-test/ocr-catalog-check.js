(function () {
  var out = [];
  var a = document.querySelector('a.card[href="/converters/ocr/"]');
  out.push('карточка_есть=' + (a ? 'ДА' : 'нет'));
  if (a) {
    var h3 = a.querySelector('h3'), p = a.querySelector('p'), b = a.querySelector('.card-badge');
    out.push('h3=' + (h3 ? h3.textContent.trim() : 'нет'));
    out.push('описание=' + (p ? p.textContent.trim() : 'нет'));
    out.push('бейдж=' + (b ? b.textContent.trim() : 'нет'));
    var r = a.getBoundingClientRect();
    out.push('размер_на_экране=' + Math.round(r.width) + 'x' + Math.round(r.height));
    out.push('видима=' + (r.width > 0 && r.height > 0 ? 'ДА' : 'нет'));
  }
  out.push('всего_карточек_a.card=' + document.querySelectorAll('a.card').length);
  out.push('ссылок_на_ocr_на_странице=' + document.querySelectorAll('a[href="/converters/ocr/"]').length);
  return out.join('\n');
})()
