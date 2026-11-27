(() => {
  const g = document.querySelector('.grid');
  const cards = g ? g.querySelectorAll(':scope > .card') : [];
  const cs = g ? getComputedStyle(g) : null;
  const out = {
    innerWidth: window.innerWidth,
    media640: matchMedia('(max-width:640px)').matches,
    gridCols: cs ? cs.gridTemplateColumns : null,
    gap: cs ? cs.gap : null,
    cardPad: cards[0] ? getComputedStyle(cards[0]).padding : null,
    cardsFound: cards.length,
    coverImgs: document.querySelectorAll('.card-cover img').length,
    sheets: [],
    gridRules: []
  };
  for (const s of document.styleSheets) {
    try { out.sheets.push(s.cssRules.length); } catch (e) { out.sheets.push('err'); }
    try {
      for (const r of s.cssRules) {
        const m = r.media ? String(r.media.mediaText) : '';
        if ((r.selectorText || '').includes('.grid')) {
          out.gridRules.push((m ? '@media ' + m + ' ' : '') + r.selectorText + ' => ' + (r.style.gridTemplateColumns || ''));
        }
        if (m.includes('640') && r.cssRules) {
          const inner = [...r.cssRules].filter(x => (x.selectorText || '').includes('.grid'))
            .map(x => x.selectorText + ' => ' + (x.style.gridTemplateColumns || ''));
          if (inner.length) { out.gridRules.push('@media ' + m + ' [inner] ' + inner.join(' | ')); }
        }
      }
    } catch (e) { out.gridRules.push('err:' + e.message); }
  }
  return JSON.stringify(out);
})();
