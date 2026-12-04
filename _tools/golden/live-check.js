// live-check.js — живая сверка golden-эталонов на ЛОКАЛЬНОЙ копии
// (правило 1: прод не трогаем). Chrome headless + CDP, без фреймворков.
// Использование: node live-check.js <slug> <json-input-file>
const { spawn } = require('child_process');
const fs = require('fs');
const path = require('path');

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://calcdocwp.local/calculators/finance/';

// Как заполнить форму и что прочитать — по слагу.
const DRIVERS = {
  credit: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('sum', input.sum); set('rate', input.rate); set('term', input.term);
    const t = doc.getElementById('type'); t.value = input.type; t.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('creditForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    const txt = doc.getElementById('result').innerText;
    return txt;
  },
  vat: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('amount', input.amount);
    const t = doc.getElementById('target'); t.value = input.target; t.dispatchEvent(new Event('change', { bubbles: true }));
    const r = doc.getElementById('rate'); r.value = input.rate; r.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('vatForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  penalty: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('debt', input.debt); set('rate', input.rate); set('days', input.days);
    const c = doc.getElementById('coeff'); c.value = input.coeff; c.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('penaltyForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  compoundInterest: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('principal', input.principal); set('monthly', input.monthly); set('rate', input.rate); set('months', input.months);
    doc.getElementById('compoundForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  ndfl: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('income', input.income); set('housing', input.housing); set('iis', input.iis);
    doc.getElementById('ndflForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  deposit: async (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('initial', input.initial); set('rate', input.rate);
    const u = doc.getElementById('unit'); u.value = input.unit; u.dispatchEvent(new Event('change', { bubbles: true }));
    set('months', input.months); set('topup', input.topup);
    const c = doc.getElementById('cap'); c.value = input.cap; c.dispatchEvent(new Event('change', { bubbles: true }));
    const t = doc.getElementById('tax'); if (t) { t.checked = input.tax; t.dispatchEvent(new Event('change', { bubbles: true })); }
    doc.getElementById('depositForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await new Promise((r) => setTimeout(r, 1200));
    return doc.getElementById('resTotal').textContent + '|' + doc.getElementById('resInterest').textContent + '|' + doc.getElementById('resInvested').textContent;
  },
  taxFreelancer: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('income', input.income);
    const r = doc.getElementById('rate'); r.value = input.rate; r.dispatchEvent(new Event('change', { bubbles: true }));
    const p = doc.getElementById('period'); p.value = input.period; p.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('taxForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  sickLeave: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('income', input.income); set('days', input.days);
    const t = doc.getElementById('tenure'); t.value = input.tenure; t.dispatchEvent(new Event('change', { bubbles: true }));
    set('mrot', input.mrot); set('maxDaily', input.maxDaily);
    doc.getElementById('sickLeaveForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  vacationPay: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('salary', input.salary);
    const b = doc.getElementById('salaryBasis'); b.value = input.salaryBasis; b.dispatchEvent(new Event('change', { bubbles: true }));
    set('days', input.days);
    doc.getElementById('vacationForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  salaryDelay: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('sum', input.sum); set('rate', input.rate); set('days', input.days);
    const d = doc.getElementById('div'); d.value = input.div; d.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('delayForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  averageEarnings: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('income', input.income); set('days', input.days);
    const t = doc.getElementById('tenure'); t.value = input.tenure; t.dispatchEvent(new Event('change', { bubbles: true }));
    set('sickDays', input.sickDays);
    doc.getElementById('avgForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  alimony: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('debt', input.debt); set('days', input.days);
    const r = doc.getElementById('rate'); r.value = input.rate; r.dispatchEvent(new Event('change', { bubbles: true }));
    doc.getElementById('alimonyForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  ipInsurance: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    set('income', input.income); set('fixed', input.fixed); set('limit', input.limit); set('rate', input.rate);
    doc.getElementById('ipForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
  maternity: (doc, input) => {
    const set = (id, v) => { const el = doc.getElementById(id); if (el) { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); } };
    const m = doc.getElementById('mode'); m.value = input.mode; m.dispatchEvent(new Event('change', { bubbles: true }));
    set('income', input.income);
    const d = doc.getElementById('days'); d.value = input.days; d.dispatchEvent(new Event('change', { bubbles: true }));
    set('mrot', input.mrot); set('minCare', input.minCare);
    doc.getElementById('maternityForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    return doc.getElementById('result').innerText;
  },
};

async function main() {
  const slug = process.argv[2];
  const inputFile = process.argv[3];
  const input = JSON.parse(fs.readFileSync(inputFile, 'utf8'));
  const driver = DRIVERS[slug] || DRIVERS[{
    'compound-interest': 'compoundInterest',
    'tax-freelancer': 'taxFreelancer',
    'sick-leave': 'sickLeave',
    'vacation-pay': 'vacationPay',
    'salary-delay': 'salaryDelay',
    'average-earnings': 'averageEarnings',
    'ip-insurance': 'ipInsurance',
    'dosrochnoe': 'dosrochnoe',
  }[slug]];
  if (!driver) { console.error('NO_DRIVER', slug); process.exit(2); }

  const port = 9333 + (slug.length % 100);
  const chrome = spawn(CHROME, [
    '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
    `--remote-debugging-port=${port}`, '--user-data-dir=' + path.join(__dirname, '_tmp_chrome_' + slug),
    'about:blank'
  ], { stdio: 'ignore' });

  // ждём devtools endpoint
  const endpoint = await new Promise((resolve, reject) => {
    const deadline = Date.now() + 8000;
    const tick = () => {
      try {
        const raw = require('child_process').execSync(`curl -s http://127.0.0.1:${port}/json`, { encoding: 'utf8' });
        const list = JSON.parse(raw);
        const page = list.find((t) => t.type === 'page');
        if (page && page.webSocketDebuggerUrl) { resolve(page.webSocketDebuggerUrl); return; }
      } catch (e) { /* ещё не готов */ }
      if (Date.now() > deadline) reject(new Error('CDP timeout'));
      else setTimeout(tick, 200);
    };
    tick();
  });

  const ws = new WebSocket(endpoint);
  let msgId = 0;
  const pending = new Map();
  const send = (method, params = {}) => new Promise((res) => {
    const id = ++msgId; pending.set(id, res);
    ws.send(JSON.stringify({ id, method, params }));
  });

  ws.onmessage = (ev) => {
    const m = JSON.parse(ev.data);
    if (m.id && pending.has(m.id)) { pending.get(m.id)(m.result); pending.delete(m.id); }
  };

  await new Promise((r) => ws.onopen = r);
  await send('Page.enable');
  await send('Runtime.enable');
  await send('Page.navigate', { url: BASE + slug + '/' });
  await new Promise((r) => setTimeout(r, 2500)); // загрузка + JS

  const expr = `(${driver.toString()})(document, ${JSON.stringify(input)})`;
  // диагностика: наличие формы и заголовок
  const diag = await send('Runtime.evaluate', {
    expression: 'JSON.stringify({title: document.title, hasForm: !!document.getElementById("creditForm"), url: location.href})',
    returnByValue: true,
  });
  console.log('DIAG-RAW:', JSON.stringify(diag));
  const res = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true });
  console.log('RES-RAW:', JSON.stringify(res).slice(0, 600));
  if (res && res.exceptionDetails) {
    console.error('EXC:', JSON.stringify(res.exceptionDetails));
    process.exit(3);
  }
  console.log(JSON.stringify({ result: res && res.result && res.result.value }, null, 1));

  ws.close();
  chrome.kill();
}

main().catch((e) => { console.error('ERR', e.message); process.exit(1); });
