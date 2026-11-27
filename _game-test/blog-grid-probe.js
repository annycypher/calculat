(() => {
  const g = document.querySelector('.grid');
  const cards = g ? g.querySelectorAll(':scope > .card') : [];
  const cs = g ? getComputedStyle(g) : null;
  const r = g ? g.getBoundingClientRect() : null;
  const box = el => el ? [Math.round(el.getBoundingClientRect().width), Math.round(el.getBoundingClientRect().left)] : null;
  return JSON.stringify({
    innerWidth: window.innerWidth,
    media640: matchMedia('(max-width:640px)').matches,
    gridCols: cs ? cs.gridTemplateColumns : null,
    gridWidth: r ? Math.round(r.width) : null,
    cardsFound: cards.length,
    card0: box(cards[0]),
    card1: box(cards[1]),
    coverImgs: document.querySelectorAll('.card-cover img').length
  });
})();
