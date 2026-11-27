/* calc_docs/tools/tg-relay-deno.js — прокси к Telegram Bot API для сайта на SpaceWeb.

   ЗАЧЕМ. С хостинга calc-doc.ru (vh319.sweb.ru) сеть Telegram закрыта полностью:
   все IP Telegram (149.154.166.110, 149.154.167.220/197/51, 91.108.56.130/170,
   149.154.175.50) не отвечают по 443 — таймаут на TCP. Проверено 26.10.2026 по SSH:
     curl https://api.telegram.org/  → 000 (Failed to connect ... timed out)
     curl https://www.google.com/    → 200   (остальной интернет открыт)
   Поэтому бот на сайте напрямую в Telegram ходить не может. Схема: сайт → этот прокси → Telegram.
   Домен *.deno.dev с хостинга ДОСТУПЕН (проверено: 404 = жив), а *.workers.dev — нет.

   КАК ПОДНЯТЬ (5 минут, без установки чего-либо):
     1. Зайти на https://dash.deno.com/playground (вход через GitHub/Google).
     2. Вставить код ниже вместо примера, нажать Save & Deploy.
     3. Скопировать адрес вида https://<имя>-<номер>.deno.dev
     4. Прописать его в content/social/telegram.json ключом api_base:
          "api_base": "https://<имя>-<номер>.deno.dev/<СЕКРЕТ>"
        где <СЕКРЕТ> — любая своя строка (например 24 случайных символа).
        Панель этот ключ не показывает и не затирает, он только для прокси.
     5. Проверить: в панели «Соцсети» → карточка бота → «Проверить связь».
        Ожидаемо: @CalcDoc_bot и зелёная галочка вместо таймаута.

   ПОЧЕМУ В АДРЕСЕ СЕКРЕТ: без него прокси стал бы открытым релеем, через который
   кто угодно может ходить в Telegram с вашего IP. С секретом посторонний получит 404.

   ВАЖНО: токен бота виден и прокси (он в пути запроса: /bot<token>/getUpdates).
   Поэтому прокси должен быть свой — публичные «tg api proxy» не брать.
*/
const SECRET = 'ЗАМЕНИТЕ_НА_СВОЮ_СТРОКУ'; // тот же текст, что в api_base после домена

Deno.serve(async (req) => {
  const url = new URL(req.url);
  const prefix = '/' + SECRET + '/';
  if (!url.pathname.startsWith(prefix)) {
    return new Response('not found', { status: 404 });
  }
  const target = 'https://api.telegram.org/' + url.pathname.slice(prefix.length) + url.search;
  const init = { method: req.method, headers: { 'content-type': req.headers.get('content-type') || 'application/x-www-form-urlencoded' } };
  if (req.method !== 'GET' && req.method !== 'HEAD') {
    init.body = await req.arrayBuffer();
  }
  try {
    const r = await fetch(target, init);
    return new Response(r.body, {
      status: r.status,
      headers: { 'content-type': r.headers.get('content-type') || 'application/json' },
    });
  } catch (e) {
    return new Response(JSON.stringify({ ok: false, error: 'relay: ' + e.message }), {
      status: 502,
      headers: { 'content-type': 'application/json' },
    });
  }
});
