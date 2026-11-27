(function () {
  document.documentElement.setAttribute('data-theme', 'dark');
  var cs = getComputedStyle(document.documentElement);
  var card = document.querySelector('.form-card');
  var badge = document.querySelector('.privacy-badge');
  return JSON.stringify({
    theme: document.documentElement.getAttribute('data-theme'),
    bgVar: cs.getPropertyValue('--bg').trim(),
    textVar: cs.getPropertyValue('--text').trim(),
    bodyBg: getComputedStyle(document.body).backgroundColor,
    cardBg: card ? getComputedStyle(card).backgroundColor : 'нет',
    badgeText: badge ? badge.textContent.trim() : 'нет',
    accentVar: cs.getPropertyValue('--primary').trim()
  });
})()
