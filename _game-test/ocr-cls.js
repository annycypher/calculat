JSON.stringify({
  cls: ((window.__cls || []).reduce(function (a, e) { return a + e.v; }, 0)).toFixed(4),
  shifts: (window.__cls || []).length,
  sources: (window.__cls || []).slice(0, 6),
  paint: (window.__paint || []).slice(0, 6),
  inserts: (window.__ins || []).slice(0, 10)
})
