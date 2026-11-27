// js/calc-dosrochnoe.js
// Калькулятор досрочного погашения — /calculators/finance/dosrochnoe/ (кластер «Досрочное погашение»).
// Три стратегии: А — сокращение срока, Б — уменьшение платежа, В — «плати по-старому».
// Считает только браузер, без сервера.
//
// 30.09.2026 (задача B): ядро переписано на помесячную симуляцию с датами платежей.
//   Модель, согласованная с владельцем: досрочка вносится в дату платежа и зачитывается ДО
//   начисления процентов за этот месяц (прежнее ядро считало так же: «с 6-го месяца» =
//   после 5-го платежа — то же событие), поэтому прежние цифры воспроизводятся.
//   А (shorten): платёж прежний, срок сокращается сам.
//   Б (reduce): после каждой досрочки обязательный платёж пересчитывается на остаток срока.
//   В (oldpay, вариант В1): обязательный платёж снижается как в Б, но фактически вносится прежняя
//   сумма, а разница зачитывается как досрочка В ДАТУ ТЕКУЩЕГО ПЛАТЕЖА. Денежный поток совпадает
//   с А → совпадают срок, переплата и экономия; отличие В — низкий обязательный платёж (страховка)
//   и растущая авто-досрочка (первый месяц → средняя → последний).
// 30.09.2026 (полировка перед выкладкой): «₽» не отрывается от числа — в fmt() неразрывный
//   пробел вместо обычного (на узких ширинах знак валюты уезжал на вторую строку подсказки);
//   название стратегии в тумблере графика и в «Скопировать сравнение» — с заглавной буквы.
// 30.09.2026 (задача C, редизайн вывода): ядро расчёта НЕ изменялось (sim/annuity как были).
//   Переписана только отрисовка результата: сравнительная строка мини-карточек (.mcard —
//   клик = выбор стратегии), карточка выбранной стратегии (sel* — экономия, %, срок, дата
//   последнего платежа, блок «снежного кома» для В) и календарь платежей (первые 12 месяцев,
//   прокрутка вместо обрезки колонок). Старая таблица .cmp и бары .chart убраны из разметки.
(function(){
'use strict';
const $=id=>document.getElementById(id);
const fmt=n=>Math.round(n).toLocaleString('ru-RU')+'\u00a0₽';   /* \u00a0 — число и ₽ не разрываются */
const months=n=>{const y=Math.floor(n/12),m=n%12;return (y?y+' г ':'')+m+' м';};
const MAXM=1200;
const STRAT={shorten:'сократить срок',reduce:'уменьшить платёж',oldpay:'плати по-старому'};
/* «сократить срок» → «Сократить срок»: подпись стратегии в тумблере графика и в копировании */
const cap=s=>s.charAt(0).toUpperCase()+s.slice(1);

/* аннуитетный платёж */
function annuity(S,rate,n){
  if(n<=0)return S;
  const i=rate/100/12;
  if(i<=0)return S/n;
  const k=Math.pow(1+i,n);
  return S*i*k/(k-1);
}
/* обратная задача: остаток долга по известному ежемесячному платежу */
function balanceByPay(pay,rate,n){
  if(n<=0)return 0;
  const i=rate/100/12;
  if(i<=0)return pay*n;
  return pay*(1-Math.pow(1+i,-n))/i;
}
/* --- даты платежей --- */
const pad2=n=>String(n).padStart(2,'0');
const iso=(y,m,d)=>y+'-'+pad2(m)+'-'+pad2(d);
const dim=(y,m)=>new Date(y,m,0).getDate();
function shift(y,m,d,k){                    /* +k месяцев, день прижат к концу месяца */
  const t=(m-1)+k, ny=y+Math.floor(t/12), nm=((t%12)+12)%12+1;
  return [ny,nm,Math.min(d,dim(ny,nm))];
}
function parseISO(s){
  const m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(s||'');
  return m?{y:+m[1],m:+m[2],d:+m[3]}:null;
}
const ru=s=>{const p=(s||'').split('-');return p.length===3?p[2]+'.'+p[1]+'.'+p[0]:'—';};
let DATES=[];                               /* 12 ближайших дат платежа */
function paymentDates(issueISO,count){
  const today=new Date(); today.setHours(0,0,0,0);
  const iss=parseISO(issueISO)||{y:today.getFullYear(),m:today.getMonth()+1,d:today.getDate()};
  for(let k=0;k<36;k++){
    const [y,m,d]=shift(iss.y,iss.m,iss.d,k);
    if(new Date(y,m-1,d)>=today){
      const out=[];
      for(let j=0;j<count;j++){const [a,b,c]=shift(y,m,d,j);out.push(iso(a,b,c));}
      return out;
    }
  }
  return [];
}
function lastDate(k){                       /* дата платежа №k+1 (нумерация с 0) */
  const d0=parseISO(DATES[0]); if(!d0)return '—';
  const [y,m,d]=shift(d0.y,d0.m,d0.d,k); return ru(iso(y,m,d));
}

/* Помесячная симуляция.
   opts: mode 'shorten'|'reduce'|'oldpay', E — сумма досрочки,
         kind 'once'|'monthly', startIdx — индекс первой даты с досрочкой (с 0). */
function sim(S,rate,n,opts){
  const mode=opts.mode, E=opts.E, kind=opts.kind, startIdx=opts.startIdx;
  const i=rate/100/12, pay0=annuity(S,rate,n);
  let bal=S, m=0, interest=0, factFirst=null, factLast=0;
  let minFirst=pay0, minLast=pay0, cut=false;  /* cut: платёж пересчитывался хотя бы раз */
  let autoSum=0, autoFirst=null, autoLast=0;
  const sched=[];
  while(bal>0.5 && m<MAXM){
    /* 1) досрочка в дату платежа — до начисления процентов за месяц */
    let extra=0;
    if(E>0 && (kind==='monthly' ? m>=startIdx : m===startIdx)) extra=Math.min(E,bal);
    bal-=extra;
    if(bal<=0.5){                           /* досрочка закрыла долг: платежа в этот месяц нет */
      sched.push({extra:extra,minPay:0,auto:0,int:0,principal:0,bal:0});
      m++; break;
    }
    /* 2) обязательный платёж на эту дату: А — прежний, Б/В — пересчёт на остаток срока */
    let minPay=pay0;
    if(mode!=='shorten' && m>=startIdx){ minPay=annuity(bal,rate,n-m); if(!cut)minFirst=minPay; cut=true; }
    /* 3) фактический взнос: А — прежний, Б — новый обязательный, В — прежний (не меньше обязательного) */
    let cash=(mode==='reduce')?minPay:Math.max(pay0,minPay);
    const int=bal*i;
    if(bal+int<cash) cash=bal+int;          /* последний платёж закрывает долг */
    const auto=(mode==='oldpay')?Math.max(0,cash-Math.min(minPay,cash)):0;
    const principal=cash-int;
    bal-=principal; if(bal<0.5)bal=0;
    interest+=int; minLast=minPay;
    if(factFirst===null)factFirst=cash;
    factLast=cash;
    if(auto>0){ autoSum+=auto; if(autoFirst===null)autoFirst=auto; autoLast=auto; }
    sched.push({extra:extra,minPay:Math.min(minPay,cash),auto:auto,int:int,principal:principal,bal:Math.max(0,bal)});
    m++;
  }
  return {months:m,interest:interest,pay0:pay0,minFirst:minFirst,minLast:minLast,cut:cut,
    factFirst:factFirst===null?0:factFirst,factLast:factLast,
    autoSum:autoSum,autoFirst:autoFirst===null?0:autoFirst,autoLast:autoLast,
    autoAvg:autoFirst===null?0:autoSum/m,sched:sched};
}
/* ---------- интерфейс ---------- */
function strategy(){return (document.querySelector('input[name=strategy]:checked')||{}).value||'oldpay';}
function sumMode(){return ((document.querySelector('input[name=sumMode]:checked')||{}).value||'sum')==='pay'?'pay':'sum';}
function startIndexOf(){const v=$('startAt').value;if(v==='auto')return 0;const k=DATES.indexOf(v);return k<0?0:k;}
function buildStartOptions(){
  DATES=paymentDates($('issueDate').value,12);
  const sel=$('startAt'), prev=sel.value;
  sel.innerHTML='<option value="auto">С ближайшего платежа ('+ru(DATES[0])+')</option>'+
    DATES.map(function(d){return '<option value="'+d+'">'+ru(d)+'</option>';}).join('');
  sel.value=(prev&&sel.querySelector('option[value="'+prev+'"]'))?prev:'auto';
}
function money(a,b){return Math.abs(a-b)<2?fmt(a):fmt(a)+' → '+fmt(b);}
function reset(){
  ['tShortenTerm','tShortenLast','tShortenInt','tShortenPay','tShortenFact','tShortenSave',
   'tOldTerm','tOldLast','tOldInt','tOldPay','tOldFact','tOldSave',
   'tRedTerm','tRedLast','tRedInt','tRedPay','tRedFact','tRedSave'].forEach(function(i){const e=$(i);if(e)e.textContent='—';});
  ['bar0','bar1','bar2','bar3'].forEach(function(i){const e=$(i);if(e)e.style.width='0';});   /* бары убраны (задача C), вызовы безвредны */
  ['val0','val1','val2','val3'].forEach(function(i){const e=$(i);if(e)e.textContent='—';});
  /* задача C: карточка выбранной стратегии и блок авто-досрочки */
  ['selSave','selSavePct','selTerm','selLast','selPay','selFact','selInt',
   'selAutoFirst','selAutoAvg','selAutoLast','selAutoSum'].forEach(function(i){const e=$(i);if(e)e.textContent='—';});
  const box=$('selAutoBox'); if(box)box.hidden=true;
  const bdg=$('selBadge'); if(bdg)bdg.classList.remove('on');
  document.querySelectorAll('.mcard').forEach(function(c){c.classList.remove('best');});
  $('schedBody').innerHTML='';
  $('oldExtra').textContent='Авто-досрочка в «плати по-старому»: —';
  $('verdict').textContent='Введите параметры кредита.';
}
function buildSchedule(x){
  const tb=$('schedBody'); tb.innerHTML='';
  if(!x||!x.sched)return;
  x.sched.forEach(function(r,k){
    const tr=document.createElement('tr'), dop=r.extra+r.auto;
    tr.innerHTML='<td>'+lastDate(k)+'</td><td>'+fmt(r.minPay)+'</td><td>'+(dop>0?fmt(dop):'—')+
      '</td><td>'+fmt(r.int)+'</td><td>'+fmt(r.principal)+'</td><td>'+fmt(r.bal)+'</td>';
    tb.appendChild(tr);
  });
}
function calc(){
  const mode=sumMode();
  const rate=parseFloat($('rate').value)||0, years=parseFloat($('years').value)||0;
  const n=Math.round(years*12);
  const S=(mode==='pay')?balanceByPay(parseFloat($('pay').value)||0,rate,n):(parseFloat($('sum').value)||0);
  const E=Math.max(0,parseFloat($('early').value)||0);
  const kind=$('earlyType').value, st=strategy();
  $('balHint').textContent=(mode==='pay')
    ? 'Ваш остаток ≈ '+fmt(S)+' — платёж по графику '+fmt(annuity(S,rate,n))
    : 'Ваш остаток ≈ —';
  $('schedToggle').textContent=($('schedule').classList.contains('on')?'▲ Скрыть календарь':'▼ Показать календарь платежей')+' (стратегия «'+cap(STRAT[st])+'»)';
  if(!(S>0)||!(rate>0)||!(n>0)){reset();return;}
  const i=rate/100/12, pay0=annuity(S,rate,n);
  if(pay0<=S*i){reset();$('verdict').textContent='Платёж не покрывает проценты — увеличьте платёж или срок.';return;}
  const si=startIndexOf();
  const base={months:n,interest:pay0*n-S};
  const A=sim(S,rate,n,{mode:'shorten',E:E,kind:kind,startIdx:si});
  const B=sim(S,rate,n,{mode:'reduce',E:E,kind:kind,startIdx:si});
  const V=sim(S,rate,n,{mode:'oldpay',E:E,kind:kind,startIdx:si});
  const row=function(pre,x,down){
    $(pre+'Term').textContent=months(x.months);
    $(pre+'Last').textContent=lastDate(x.months-1);
    $(pre+'Int').textContent=fmt(x.interest);
    $(pre+'Pay').textContent=fmt(x.minFirst)+(down&&x.cut?' ↓':'');
    $(pre+'Fact').textContent=money(x.factFirst,x.factLast);
    $(pre+'Save').textContent=fmt(base.interest-x.interest);
  };
  row('tShorten',A,false); row('tOld',V,true); row('tRed',B,true);
  const maxI=Math.max(base.interest,A.interest,B.interest,V.interest);
  const bar=function(id,val){const e=$(id),v=$(id.replace('bar','val'));if(e)e.style.width=(val/maxI*100)+'%';if(v)v.textContent=fmt(val);};  /* бары убраны из разметки (задача C) — терпим их отсутствие */
  bar('bar0',base.interest); bar('bar1',A.interest); bar('bar2',V.interest); bar('bar3',B.interest);
  const save=function(x){return fmt(base.interest-x.interest);};
  /* --- задача C: сравнительная строка мини-карточек + карточка выбранной стратегии --- */
  const X={shorten:A,reduce:B,oldpay:V};
  const saveN=function(x){return base.interest-x.interest;};            /* экономия в рублях, для сравнения */
  const bestSave=Math.max(saveN(A),saveN(B),saveN(V));
  [['mcard-shorten','shorten'],['mcard-oldpay','oldpay'],['mcard-reduce','reduce']].forEach(function(c){
    const el=$(c[0]); if(!el)return;
    const isSel=(c[1]===st), isBest=(bestSave>0&&saveN(X[c[1]])===bestSave);
    el.classList.toggle('sel',isSel);
    el.classList.toggle('best',isBest);                                  /* ★ лучшая — у стратегии с максимальной экономией */
    el.setAttribute('aria-checked',isSel?'true':'false');
  });
  const cur=X[st];
  $('selName').textContent=cap(STRAT[st]);
  $('selSave').textContent=save(cur);
  $('selSavePct').textContent=(base.interest>0?(Math.round(saveN(cur)/base.interest*1000)/10).toLocaleString('ru-RU'):'0')+' %';
  $('selTerm').textContent=months(cur.months);
  $('selLast').textContent=lastDate(cur.months-1);
  $('selPay').textContent=fmt(cur.minFirst)+(cur.cut?' ↓':'');
  $('selFact').textContent=money(cur.factFirst,cur.factLast);
  $('selInt').textContent=fmt(cur.interest);
  const autoBox=$('selAutoBox'), badge=$('selBadge');
  if(autoBox)autoBox.hidden=(st!=='oldpay');                              /* «снежный ком» — только у В */
  if(badge)badge.classList.toggle('on',bestSave>0&&saveN(cur)===bestSave);
  if(st==='oldpay'){
    $('selAutoFirst').textContent=fmt(V.autoFirst);
    $('selAutoAvg').textContent=fmt(V.autoAvg);
    $('selAutoLast').textContent=fmt(V.autoLast);
    $('selAutoSum').textContent=fmt(V.autoSum);
  }
  if(st==='shorten'){
    $('verdict').innerHTML='<b>Сократить срок:</b> платёж остаётся '+fmt(pay0)+', долг закроется через '+
      months(A.months)+' — последний платёж '+lastDate(A.months-1)+'. Переплата '+fmt(A.interest)+
      ', экономия '+save(A)+' против графика без досрочки.';
  }else if(st==='reduce'){
    $('verdict').innerHTML='<b>Уменьшить платёж:</b> обязательный платёж после досрочки — '+fmt(B.minFirst)+
      ' ↓, вы платите '+money(B.factFirst,B.factLast)+' в месяц, долг закроется через '+months(B.months)+
      ' ('+lastDate(B.months-1)+'). Переплата '+fmt(B.interest)+', экономия '+save(B)+
      '. Страховка: в трудный месяц обязательный платёж уже снижен.';
  }else{
    $('verdict').innerHTML='<b>Плати по-старому:</b> обязательный платёж снижается до '+fmt(V.minFirst)+
      ' ↓ (страховка), но вы вносите прежние '+money(V.factFirst,V.factLast)+
      ' — разница автоматически уходит в досрочку ('+fmt(V.autoFirst)+' в первый месяц, '+
      fmt(V.autoLast)+' в последний). Срок, переплата и экономия совпадают со «сократить срок»: '+
      months(V.months)+' ('+lastDate(V.months-1)+'), переплата '+fmt(V.interest)+
      ', экономия '+save(V)+'.';
  }
  $('oldExtra').textContent='Авто-досрочка в «плати по-старому»: '+fmt(V.autoFirst)+' в первый месяц → '+
    fmt(V.autoAvg)+' средняя за срок → '+fmt(V.autoLast)+' в последний (всего '+fmt(V.autoSum)+
    '). Сумма растёт по месяцам: после каждой досрочки обязательный платёж пересчитывается, и разница с прежним платежом увеличивается — это свойство аннуитета, а не ошибка расчёта.';
  buildSchedule(st==='shorten'?A:(st==='reduce'?B:V));
}
/* привязки полей и кнопок */
['sum','pay','rate','years','early'].forEach(function(id){$(id).addEventListener('input',calc);});
$('earlyType').addEventListener('change',calc);
$('startAt').addEventListener('change',calc);
$('issueDate').addEventListener('change',function(){buildStartOptions();calc();});
document.querySelectorAll('input[name=sumMode]').forEach(function(r){
  r.addEventListener('change',function(){
    document.querySelectorAll('input[name=sumMode]').forEach(function(x){x.closest('label').classList.toggle('sel',x.checked);});
    $('f-sum').hidden=(r.value!=='sum');
    $('f-pay').hidden=(r.value!=='pay');
    calc();
  });
});
document.querySelectorAll('input[name=strategy]').forEach(function(r){
  r.addEventListener('change',function(){
    document.querySelectorAll('.strat:not(.seg2) label').forEach(function(l){l.classList.remove('sel');});
    r.closest('label').classList.add('sel');
    calc();
  });
});
/* задача C: клик по мини-карточке сравнительной строки = выбор той же стратегии,
   что и радиокнопкой выше (одно состояние, два способа выбора) */
document.querySelectorAll('.mcard').forEach(function(c){
  c.addEventListener('click',function(){
    const r=document.querySelector('input[name=strategy][value="'+c.dataset.strat+'"]');
    if(r&&!r.checked){ r.checked=true; r.dispatchEvent(new Event('change',{bubbles:true})); }
  });
});
$('schedToggle').addEventListener('click',function(){
  const s=$('schedule'); s.classList.toggle('on');
  $('schedToggle').textContent=(s.classList.contains('on')?'▲ Скрыть календарь':'▼ Показать календарь платежей')+
    ' (стратегия «'+cap(STRAT[strategy()])+'»)';
});
$('copyBtn').addEventListener('click',function(){
  const st=strategy(), pre=st==='shorten'?'tShorten':(st==='reduce'?'tRed':'tOld');
  const t='Стратегия «'+cap(STRAT[st])+'»: срок '+$(pre+'Term').textContent+
    ', последний платёж '+$(pre+'Last').textContent+
    ', переплата '+$(pre+'Int').textContent+
    ', обязательный платёж после досрочки '+$(pre+'Pay').textContent+
    ', фактическая трата в месяц '+$(pre+'Fact').textContent+
    ', экономия '+$(pre+'Save').textContent+' (CalcDoc)';
  navigator.clipboard.writeText(t).then(function(){$('copyBtn').textContent='Скопировано ✓';
    setTimeout(function(){$('copyBtn').textContent='Скопировать сравнение';},1800);});
});
$('pdfBtn').addEventListener('click',function(){
  alert('В окне печати выберите «Сохранить как PDF».');
  window.print();
});
$('shareBtn').addEventListener('click',function(){
  const p=new URLSearchParams({m:sumMode(),sum:$('sum').value,pay:$('pay').value,rate:$('rate').value,
    years:$('years').value,early:$('early').value,et:$('earlyType').value,st:strategy(),
    d:$('issueDate').value,s:$('startAt').value,gr:$('schedule').classList.contains('on')?'1':'0'});
  const url=location.origin+location.pathname+'?'+p;
  if(navigator.share)navigator.share({title:'Сравнение стратегий досрочки',url}).catch(function(){});
  else navigator.clipboard.writeText(url).then(function(){$('shareBtn').textContent='Ссылка ✓';
    setTimeout(function(){$('shareBtn').textContent='Поделиться';},1800);});
});
/* старт: дата по умолчанию, параметры из ссылки, первичный расчёт */
(function init(){
  const t=new Date();
  $('issueDate').value=iso(t.getFullYear(),t.getMonth()+1,t.getDate());
  const q=new URLSearchParams(location.search);
  if(q.get('sum'))$('sum').value=q.get('sum');
  if(q.get('pay'))$('pay').value=q.get('pay');
  if(q.get('rate'))$('rate').value=q.get('rate');
  if(q.get('years'))$('years').value=q.get('years');
  if(q.get('early'))$('early').value=q.get('early');
  if(q.get('et')==='monthly')$('earlyType').value='monthly';
  if(q.get('d'))$('issueDate').value=q.get('d');
  if(q.get('st')){
    const r=document.querySelector('input[name=strategy][value="'+q.get('st')+'"]');
    if(r){r.checked=true;
      document.querySelectorAll('.strat:not(.seg2) label').forEach(function(l){l.classList.remove('sel');});
      r.closest('label').classList.add('sel');}
  }
  if(q.get('m')==='pay'){
    const r=document.querySelector('input[name=sumMode][value=pay]');
    if(r){r.checked=true;
      document.querySelectorAll('input[name=sumMode]').forEach(function(x){x.closest('label').classList.toggle('sel',x.checked);});
      $('f-sum').hidden=true; $('f-pay').hidden=false;}
  }
  buildStartOptions();
  if(q.get('gr')==='1')$('schedule').classList.add('on');
  const s=q.get('s');
  if(s&&$('startAt').querySelector('option[value="'+s+'"]'))$('startAt').value=s;
  else if(q.get('em')){const k=parseInt(q.get('em'),10);if(k>1&&DATES[k-1])$('startAt').value=DATES[k-1];}
  calc();
})();


})();
