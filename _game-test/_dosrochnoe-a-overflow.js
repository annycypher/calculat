/* _dosrochnoe-a-overflow.js — переполнения/переносы после подключения реальных шрифтов.
   Запуск: cdp-check.ps1 -Url "http://127.0.0.1:8099/_game-test/theme-shot.html?page=/calculators/finance/dosrochnoe/&w=1280&theme=light" -JsFile _game-test\_dosrochnoe-a-overflow.js */
(async () => {
  const f = document.querySelector("iframe");
  for (let i = 0; i < 50; i++) {
    const dd = f && f.contentDocument;
    if (dd && dd.querySelector("h1") && dd.querySelector(".strat")) break;
    await new Promise((r) => setTimeout(r, 150));
  }
  const d = f.contentDocument, w = f.contentWindow, out = [];
  out.push("innerWidth=" + w.innerWidth + ", ширина документа=" + d.documentElement.scrollWidth + ", переполнение по X: " + (d.documentElement.scrollWidth > w.innerWidth + 1));
  const sels = ["h1", ".kicker", ".strat", ".strat label", ".cmp", ".acts", ".acts .btn", ".glass", ".tb td", ".acc-h"];
  for (const s of sels) {
    const els = [...d.querySelectorAll(s)];
    if (!els.length) { out.push(s + ": нет узлов"); continue; }
    let bad = 0; const dims = [];
    for (const e of els) {
      const r = e.getBoundingClientRect();
      if ((e.scrollHeight > e.clientHeight + 2) || (e.scrollWidth > e.clientWidth + 2)) bad++;
      dims.push(Math.round(r.width) + "x" + Math.round(r.height));
    }
    out.push(s + " (" + els.length + "): " + dims.slice(0, 5).join(", ") + (els.length > 5 ? " ..." : "") + " | переполнено внутри: " + bad);
  }
  const cm = d.querySelector(".cmp");
  if (cm) out.push(".cmp дельта scroll: X=" + (cm.scrollWidth - cm.clientWidth) + ", Y=" + (cm.scrollHeight - cm.clientHeight));
  const gl = d.querySelector(".glass");
  if (gl) out.push(".glass дельта scroll: X=" + (gl.scrollWidth - gl.clientWidth) + ", Y=" + (gl.scrollHeight - gl.clientHeight));
  const h1 = d.querySelector("h1"), lh = parseFloat(w.getComputedStyle(h1).lineHeight);
  out.push("h1 строк ~" + Math.round(h1.getBoundingClientRect().height / lh) + ", font=" + w.getComputedStyle(h1).fontFamily);
  const btn = d.querySelector(".acts .btn[onclick]");
  out.push("кнопка печати: «" + (btn ? btn.textContent.trim() : "НЕТ") + "» " + (btn ? Math.round(btn.getBoundingClientRect().width) + "x" + Math.round(btn.getBoundingClientRect().height) : ""));
  const b = d.body;
  out.push("body font=" + w.getComputedStyle(b).fontFamily + ", background=" + w.getComputedStyle(b).backgroundColor);
    const cm2 = d.querySelector(".cmp");
  if (cm2) {
    const st = d.createElement("style");
    st.textContent = ".cmp, .cmp td, .cmp th, .cmp *{font-family: Arial, Helvetica, sans-serif !important}";
    d.head.appendChild(st);
    void cm2.offsetWidth;
    out.push(".cmp дельта с системным шрифтом (как было до @font-face): X=" + (cm2.scrollWidth - cm2.clientWidth));
    st.remove();
  }
  return out.join("\n");
})()