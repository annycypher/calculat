/* _dosrochnoe-a-height.js — вспомогательный замер: высота страницы в iframe theme-shot.html (для снимков без лишней заливки). */
(async () => {
  const f = document.querySelector("iframe");
  for (let i = 0; i < 50; i++) {
    const d = f && f.contentDocument;
    if (d && d.querySelector("h1") && d.querySelector(".site-footer")) break;
    await new Promise((r) => setTimeout(r, 150));
  }
  const d = f.contentDocument, w = f.contentWindow;
  return [
    "iframe w=" + f.getAttribute("width") + ", тема=" + d.documentElement.getAttribute("data-theme"),
    "высота страницы=" + d.documentElement.scrollHeight + " px, внутренний innerWidth=" + w.innerWidth,
    "body background=" + w.getComputedStyle(d.body).backgroundColor,
    "подвалов=" + d.querySelectorAll("footer.site-footer").length + ", @font-face=" + (d.head.innerHTML.match(/@font-face/g) || []).length,
  ].join("\n");
})()