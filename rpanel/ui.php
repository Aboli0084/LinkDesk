<!doctype html>
<html lang="fa" dir="rtl" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#070b14">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="manifest" href="manifest.webmanifest?v=22">
<link rel="icon" type="image/png" sizes="192x192" href="assets/icon-192.png?v=22">
<link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=22">
<title>ورود به پنل</title>
<script>
(function(){var t=localStorage.getItem('th');document.documentElement.dataset.theme=t==='light'?'light':'dark'})();
</script>
<link rel="stylesheet" href="workspace.css?v=28">
</head>
<body>
<div id="app"><main class="plain-login"><div class="login-shell"><div class="card login-form"><h1>ورود به پنل</h1><p class="sub" role="status">در حال بررسی وضعیت ورود…</p><noscript>برای استفاده از پنل، جاوااسکریپت را فعال کنید.</noscript></div></div></main></div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="assets/qrcode.min.js" defer></script>
<script src="business-ui.js?v=27"></script>
<script src="account-guide.js?v=22"></script>
<script src="account-ui.js?v=31"></script>
<script src="control-ui.js?v=31"></script>
<script src="pro-ui.js?v=30"></script>
<script>
const $=(s,r=document)=>r.querySelector(s);
let CSRF=null,ME=null,RB=null,BRAND='لینک‌دسک',PANELS=[],DEFAULT_PANEL='p1',ACTIVE_PANEL=localStorage.getItem('active_panel')||'all';
let GROUPS=[],GROUPS_BY_PANEL={},RES=[],PAGE='dash',DAYS=7,DET=null,DETAIL_TAB='sales',USERS=[],FILT='all',SORT='new',QS='',OV=null,ACCOUNT_PAGE=1,RESELLER_FILTER='',renderVersion=0;

const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fn=n=>Number(n||0).toLocaleString('fa-IR');
const money=n=>fn(Math.round(n))+' تومان';
const gb=b=>b>=1073741824?fn((b/1073741824).toFixed(2))+' GB':b>=1048576?fn((b/1048576).toFixed(1))+' MB':fn((b/1024).toFixed(0))+' KB';
const gbn=x=>fn(+(+x).toFixed(2))+' GB';
const jd=s=>s?new Date(s).toLocaleDateString('fa-IR-u-ca-persian'):'نامحدود';
const jds=s=>new Date(s+'T12:00:00Z').toLocaleDateString('fa-IR-u-ca-persian',{month:'short',day:'numeric'});
const jts=t=>t?new Date(t*1000).toLocaleString('fa-IR-u-ca-persian',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Tehran'}):'—';
const daysLeft=u=>u.expire?(new Date(u.expire)-Date.now())/864e5:null;
const dleft=u=>{const d=daysLeft(u);if(d===null)return'';return d>=0?fn(Math.ceil(d))+' روز مانده':'منقضی'};
const SL={active:'فعال',disabled:'غیرفعال',expired:'منقضی',limited:'اتمام حجم',on_hold:'در انتظار'};

const I={
  info:'<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
  phone:'<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
  left:'<path d="m14 6-6 6 6 6"/>',
  right:'<path d="m10 6 6 6-6 6"/>',
  grid:'<rect x="3" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.8"/>',
  users:'<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 2.9-6 6.5-6s6.5 2.5 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14.5c2 .7 3.5 2.6 3.5 5.5"/>',
  brief:'<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 012-2h2a2 2 0 012 2v2M3 13h18"/>',
  chart:'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  list:'<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
  cog:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
  out:'<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
  plus:'<path d="M12 5v14M5 12h14"/>',
  copy:'<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 012-2h9"/>',
  pal:'<circle cx="12" cy="12" r="9"/><circle cx="8" cy="10" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16" cy="10" r="1"/><path d="M12 21a2 2 0 002-2c0-1.2-1-1.5-1-2.5s.8-1.5 2-1.5h2.5a2.5 2.5 0 002.5-2.5"/>',
  wal:'<path d="M3 7a2 2 0 012-2h13v4M3 7v11a2 2 0 002 2h15V9H5a2 2 0 01-2-2zM16 14h2"/>',
  clock:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  db:'<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
  server:'<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/><path d="M7 7h.01M7 17h.01"/>',
  more:'<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
  refresh:'<path d="M21 12a9 9 0 1 1-2.6-6.4M21 4v5h-5"/>',
  warn:'<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>',
  up:'<path d="M12 19V5M5 12l7-7 7 7"/>',
  sun:'<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
  dl:'<path d="M12 4v11M7 11l5 5 5-5M4 20h16"/>',
  srch:'<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
  shield:'<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
  tg:'<path d="M21 4L3 11l6 2 2 7 3-4 5 4z"/>',
  x:'<path d="M6 6l12 12M18 6L6 18"/>',
  link:'<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
  trash:'<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
  pw:'<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>'
};
const ic=n=>`<svg viewBox="0 0 24 24" aria-hidden="true">${I[n]||''}</svg>`;

function syncActivePanel(){
  if(!PANELS.length){ACTIVE_PANEL=DEFAULT_PANEL;return}
  if(PANELS.length===1){ACTIVE_PANEL=PANELS[0].id;return}
  if(ACTIVE_PANEL!=='all'&&!PANELS.some(p=>p.id===ACTIVE_PANEL))ACTIVE_PANEL='all';
}
function setPanel(pid){
  ACTIVE_PANEL=pid;
  localStorage.setItem('active_panel',pid);
  ACCOUNT_PAGE=1;
  if(PAGE==='account')leaveAccount();
  else render();
}
const panelLabel=pid=>PANELS.find(p=>p.id===pid)?.name||pid||'';
const panelBadge=(pid,name)=>PANELS.length>1&&pid?`<span class="srv-badge">${ic('server')}<span>${esc(name||panelLabel(pid))}</span></span>`:'';
const VOL_PRESETS=[10,20,30,50,80,100];

function unitPriceFor(pid,resellerObj=null){
  if(ME?.role==='reseller'){
    if(!can('finance'))return null;
    const pMap=RB?.panel_prices||{};
    if(pid&&pMap[pid]!=null)return +pMap[pid];
    const pItem=PANELS.find(x=>x.id===pid);
    if(pItem&&pItem.price_gb!=null)return +pItem.price_gb;
    return +(RB?.price_gb||0);
  }
  if(resellerObj){
    const pm=resellerObj.panel_prices_map||resellerObj.panel_prices||{};
    return +(pm[pid]??resellerObj.price_gb??0);
  }
  return 0;
}

function formatPanelPricesSummary(pricesMap,fallbackPrice=0){
  if(!PANELS.length)return money(fallbackPrice);
  const parts=PANELS.map(p=>`${esc(p.name)}: <b>${fn(pricesMap?.[p.id]??fallbackPrice)}</b>`);
  return parts.join(' · ');
}

function volumeControlHtml(inputId,initialVal=30){
  return `<div class="vol-stepper">
    <button type="button" class="btn vol-step-btn" data-vstep="-5">− ۵</button>
    <input id="${inputId}" type="number" min="1" max="100000" step="any" value="${initialVal}" required>
    <button type="button" class="btn vol-step-btn" data-vstep="5">+ ۵</button>
  </div>
  <div class="vol-presets">${VOL_PRESETS.map(v=>`<button type="button" class="vol-chip ${+initialVal===v?'on':''}" data-vset="${v}">${v} GB</button>`).join('')}</div>`;
}

function bindVolumeControl(root,inputId,onChange){
  const inp=$('#'+inputId,root);
  if(!inp)return;
  const syncChips=()=>{
    const val=+inp.value;
    root.querySelectorAll('[data-vset]').forEach(c=>c.classList.toggle('on',+c.dataset.vset===val));
    if(onChange)onChange(val);
  };
  root.querySelectorAll('[data-vstep]').forEach(b=>b.onclick=()=>{
    if(inp.readOnly||inp.disabled)return;
    const step=+b.dataset.vstep;
    const next=Math.max(1,Math.round(((+inp.value||0)+step)*100)/100);
    inp.value=next;syncChips();
  });
  root.querySelectorAll('[data-vset]').forEach(b=>b.onclick=()=>{
    if(inp.readOnly||inp.disabled)return;
    inp.value=b.dataset.vset;syncChips();
  });
  inp.addEventListener('input',syncChips);
  syncChips();
}
const renderWarnings=w=>{
  const msgs=w&&typeof w==='object'?Object.values(w).filter(Boolean):[];
  return msgs.length?`<div class="warning-banner" role="status">${ic('warn')}<div>${msgs.map(esc).join(' · ')}</div></div>`:'';
};

function hydrateTables(root=document){
  root.querySelectorAll('table').forEach(tb=>{
    if(tb.classList.contains('dense-matrix'))return;
    tb.classList.add('rtable');
    const heads=[...tb.querySelectorAll('thead th')].map(th=>th.textContent.replace(/[▲▼]/g,'').trim());
    if(!heads.length)return;
    tb.querySelectorAll('tbody tr').forEach(tr=>{
      [...tr.children].forEach((td,i)=>{
        if(td.tagName!=='TD')return;
        const label=heads[i]||'';
        const isEmpty=td.classList.contains('empty')||!!td.querySelector('.empty');
        if(isEmpty)return;
        if(!td.hasAttribute('data-label')&&label)td.setAttribute('data-label',label);
        if(i===0)td.classList.add('td-head');
        if(!label||label==='عملیات'||label==='اقدام')td.classList.add('td-actions');
        if(!td.querySelector(':scope > .td-val')){
          const wrap=document.createElement('div');
          wrap.className='td-val';
          while(td.firstChild)wrap.appendChild(td.firstChild);
          td.appendChild(wrap);
        }
      });
    });
  });
}
new MutationObserver(()=>hydrateTables()).observe(document.body,{childList:true,subtree:true});

function toast(m,t='ok'){
  const e=$('#toast');
  e.textContent=m;
  e.className='toast '+t+' show';
  clearTimeout(e._t);
  e._t=setTimeout(()=>e.classList.remove('show'),3600);
}

async function api(a,body={}){
  const r=await fetch('?api='+a,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':CSRF||''},body:JSON.stringify(body),credentials:'same-origin'});
  let j;try{j=await r.json()}catch(e){throw new Error('هاست پاسخ قابل‌خواندن نداد (HTTP '+r.status+').')}
  if(!j.ok){if(r.status===401&&a!=='login'){ME=null;render()}throw new Error(j.error||'خطا')}
  return j;
}
const guard=f=>async(...a)=>{try{await f(...a)}catch(e){toast(e.message,'err')}};

/* Explicit Modal Stacking & Style State (Rule 1) */
const openM=h=>{
  const md=$('#md'),mb=$('#mb');
  if(!md||!mb)return;
  mb.innerHTML='<div class="sheet-handle" aria-hidden="true"></div>'+h;
  md.style.visibility='visible';
  md.style.opacity='1';
  md.classList.add('on');
  hydrateTables(mb);
};
const closeM=()=>{
  const md=$('#md');
  if(!md)return;
  md.classList.remove('on');
  md.style.opacity='';
  setTimeout(()=>{if(!md.classList.contains('on'))md.style.visibility=''},220);
};

/* Circular View-Transition Theme Toggle (Rules 7 & 8) */
function toggleTheme(ev){
  const cur=document.documentElement.dataset.theme==='light'?'light':'dark';
  const next=cur==='dark'?'light':'dark';
  const apply=()=>{document.documentElement.dataset.theme=next;localStorage.setItem('th',next)};
  if(!document.startViewTransition||window.matchMedia('(prefers-reduced-motion: reduce)').matches){apply();return}
  const x=ev?.clientX??innerWidth/2,y=ev?.clientY??28;
  const endR=Math.hypot(Math.max(x,innerWidth-x),Math.max(y,innerHeight-y));
  document.documentElement.classList.add('theme-view-transitioning');
  const vt=document.startViewTransition(apply);
  vt.ready.then(()=>{
    document.documentElement.animate(
      {clipPath:[`circle(0px at ${x}px ${y}px)`,`circle(${endR}px at ${x}px ${y}px)`]},
      {duration:360,easing:'cubic-bezier(0.23, 1, 0.32, 1)',pseudoElement:'::view-transition-new(root)'}
    );
  }).catch(()=>{});
  vt.finished.finally(()=>document.documentElement.classList.remove('theme-view-transitioning'));
}

const can=key=>ME?.role==='owner'||(RB?.permissions||[]).includes(key);
const permissionLabels={
 accounts:'مشاهده و مدیریت اکانت‌های تخصیص‌یافته',links:'لینک اشتراک و QR',usage:'تاریخچه مصرف و فعالیت',finance:'صورتحساب و مانده‌حساب',receipt:'ارسال رسید',branding:'ویرایش برند',
 create:'ساخت اکانت',volume:'افزایش حجم',renew_time:'تمدید یا افزایش مدت',renew_volume:'تمدید حجمی با جایگزینی دوره',
 groups_view:'مشاهده گروه‌های اکانت',groups_edit:'ویرایش از گروه‌های مجاز',proxy_view:'مشاهده وضعیت پروکسی',clients:'سابقه کلاینت‌ها',devices:'دستگاه‌ها و HWID پوشانده‌شده',device_limit:'تنظیم سقف دستگاه اکانت',next_plan:'مشاهده پلن بعدی',
 status:'فعال‌سازی و غیرفعال‌سازی',note:'ویرایش یادداشت',reset:'ریست دستی مصرف',revoke:'تعویض لینک',delete:'حذف اکانت'
};
const copy=async t=>{try{await navigator.clipboard.writeText(t);toast('کپی شد')}catch{toast('کپی نشد. لینک را دستی انتخاب کنید.','err')}};
const base=()=>location.origin+location.pathname;
const accent=c=>c?document.documentElement.style.setProperty('--ac',c):document.documentElement.style.removeProperty('--ac');
function csv(name,rows){const b=new Blob(['\uFEFF'+rows.map(r=>r.map(c=>{const t=String(c??'');return '"'+(typeof c==='string'&&/^[\s]*[=+@\-]|^[\t\r\n]/.test(t)?"'"+t:t).replace(/"/g,'""')+'"'}).join(',')).join('\n')],{type:'text/csv'});const a=document.createElement('a');a.href=URL.createObjectURL(b);a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000)}
const sk=n=>'<div class="grid">'+Array(n).fill('<div class="sk"></div>').join('')+'</div>';
const mkLogo=(b)=>b&&b.logo?`<img src="${esc(b.logo)}" alt="" referrerpolicy="no-referrer">`:esc(((b&&b.name)||'P')[0]);

async function boot(){
  try{
    const j=await api('session');
    ME=j.me;CSRF=j.csrf;BRAND=j.brand||BRAND;RB=j.rb;
    PANELS=j.panels||[];DEFAULT_PANEL=j.default_panel||'p1';syncActivePanel();
    BROADCAST=j.broadcast||{text:'',type:'info'};PAYMENT_CARD=j.payment_card||{number:'',holder:'',bank:''};TRIAL_CFG=j.trial_cfg||{gb:1,hours:24};OPEN_TICKETS=j.open_tickets||0;
    restoreAccountRoute();render();
  }catch(e){render();if($('#loginError'))$('#loginError').textContent=e.message}
}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeM()});

async function doLogout(){
  await api('logout').catch(()=>{});
  ME=null;CSRF=null;RB=null;RES=[];GROUPS=[];GROUPS_BY_PANEL={};PANELS=[];RESELLER_FILTER='';QS='';FILT='all';
  clearAccountHash();PAGE='dash';render();
}

function openMoreMenu(){
  const items=[
    ['report','chart','گزارش‌ها و تحلیل'],
    ['logs','list','لاگ رویدادها'],
    ['settings','cog','تنظیمات و سرورها'],
  ];
  openM(`<div class="panel-heading"><h3>بخش‌های مدیریتی</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <div class="more-menu-grid">
      ${items.map(([p,icon,label])=>`<button type="button" class="more-menu-item" data-more-nav="${p}">${ic(icon)}<span>${label}</span></button>`).join('')}
      ${isStandalonePwa()?'':`<button type="button" class="more-menu-item" id="moreInstallPwa">${ic('phone')}<span>نصب اپلیکیشن</span></button>`}
      <button type="button" class="more-menu-item danger" id="moreLogout">${ic('out')}<span>خروج از حساب</span></button>
    </div>`);
  document.querySelectorAll('[data-more-nav]').forEach(b=>b.onclick=()=>{closeM();clearAccountHash();PAGE=b.dataset.moreNav;render()});
  if($('#moreInstallPwa'))$('#moreInstallPwa').onclick=()=>{closeM();triggerPwaInstall()};
  $('#moreLogout').onclick=()=>{closeM();doLogout()};
}

function render(){
  const version=++renderVersion;
  if(!ME){
    accent(null);document.title='ورود به پنل';
    $('#app').innerHTML=`<main class="plain-login"><div class="login-shell"><form class="card login-form" id="loginForm">
      <div class="login-brand-row"><div class="login-mark"><img src="assets/logo.png" alt=""></div><div><h1>ورود به پنل</h1><span class="sub">${esc(BRAND)}</span></div></div>
      <label for="lu">نام کاربری</label><input id="lu" class="ltr" autocomplete="username" required placeholder="username">
      <label for="lp">رمز عبور</label><input id="lp" type="password" class="ltr" autocomplete="current-password" required placeholder="••••••••">
      <button class="btn p lg" id="lb">ورود به حساب</button><p id="loginError" class="form-error" role="alert"></p></form></div></main>`;
    $('#loginForm').onsubmit=async e=>{
      e.preventDefault();const b=$('#lb'),error=$('#loginError');b.disabled=true;b.textContent='در حال ورود…';error.textContent='';
      try{
        const j=await api('login',{username:$('#lu').value,password:$('#lp').value});
        ME=j.me;CSRF=j.csrf;BRAND=j.brand||BRAND;RB=j.rb;
        PANELS=j.panels||[];DEFAULT_PANEL=j.default_panel||'p1';syncActivePanel();
        BROADCAST=j.broadcast||{text:'',type:'info'};PAYMENT_CARD=j.payment_card||{number:'',holder:'',bank:''};TRIAL_CFG=j.trial_cfg||{gb:1,hours:24};OPEN_TICKETS=j.open_tickets||0;
        PAGE='dash';restoreAccountRoute();render();
      }catch(e){error.textContent=e.message}finally{b.disabled=false;b.textContent='ورود به حساب'}
    };
    return;
  }
  syncActivePanel();
  const owner=ME.role==='owner';
  accent(owner?null:RB&&RB.color);
  const nm=owner?BRAND:(RB&&RB.name)||ME.username;document.title=nm;

  const navItems=owner
    ? [['dash','grid','داشبورد',0],['users','users','اکانت‌ها',0],['resellers','brief','همکاران',0],['followup','clock','عملیات',0],['report','chart','گزارش‌ها',1],['logs','list','لاگ‌ها',1],['settings','cog','تنظیمات',1]]
    : [['dash','grid','داشبورد',0],...(can('accounts')?[['users','users','اکانت‌ها',0]]:[]),['api','link','ربات/API',0],['tickets','info','پشتیبانی',0],...(can('branding')?[['brand','pal','برند',0]]:[['orders','list','درخواست‌ها',0]])];

  const TT={dash:owner?'داشبورد مدیریت':'داشبورد من',users:'اکانت‌ها',account:'مدیریت اکانت',resellers:'همکاران',detail:'پرونده همکار',report:'گزارش‌ها و تحلیل',logs:'لاگ سیستم',settings:'تنظیمات و سرورها',brand:'برند و حساب',followup:'مرکز عملیات',receipts:'مرکز عملیات',plans:'مرکز عملیات',sync:'مرکز عملیات',approval:'مرکز عملیات',tickets:owner?'مرکز عملیات':'پشتیبانی و تیکت‌ها',api:'اتصال ربات و API',orders:'درخواست‌های فروش'};
  const extraActive=owner&&['report','logs','settings'].includes(PAGE);

  const pillsMarkup=PANELS.length>1?`
      <button type="button" class="srv-pill ${ACTIVE_PANEL==='all'?'on':''}" data-srv="all"><i class="dot"></i><span>همه</span></button>
      ${PANELS.map(p=>`<button type="button" class="srv-pill ${ACTIVE_PANEL===p.id?'on':''}" data-srv="${esc(p.id)}"><i class="dot"></i><span>${esc(p.name)}</span></button>`).join('')}`:'';

  const desktopSwitcherHtml=PANELS.length>1?`<div class="server-switcher" role="group" aria-label="انتخاب سرور">${pillsMarkup}</div>`:'';
  const mobileSwitcherHtml=PANELS.length>1?`<div class="mobile-server-strip" role="group" aria-label="انتخاب سرور">${pillsMarkup}</div>`:'';

  const desktopNavHtml=navItems.map(i=>`<button type="button" class="nav ${PAGE===i[0]||(PAGE==='account'&&i[0]==='users')||(PAGE==='detail'&&i[0]==='resellers')||(i[0]==='followup'&&OPS.some(([key])=>key===PAGE))?'on':''}" data-p="${i[0]}">${ic(i[1])}<span>${i[2]}</span></button>`).join('');
  const mobileDockHtml=navItems.filter(i=>!i[3]).map(i=>`<button type="button" class="nav ${PAGE===i[0]||(PAGE==='account'&&i[0]==='users')||(PAGE==='detail'&&i[0]==='resellers')||(i[0]==='followup'&&OPS.some(([key])=>key===PAGE))?'on':''}" data-p="${i[0]}">${ic(i[1])}<span>${i[2]}</span></button>`).join('')+(owner?`<button type="button" class="nav nav-mobile-more ${extraActive?'on':''}" id="openMoreBtn">${ic('more')}<span>بیشتر</span></button>`:'');

  $('#app').innerHTML=`<div class="shell"><header class="app-header"><div class="header-inner">
    <div class="logo"><div class="mk">${owner?'<img src="assets/logo.png" alt="">':mkLogo(RB)}</div><div><b>${esc(nm)}</b><small>${owner?'مدیریت چندسروره':'پنل همکار'}</small></div></div>
    <nav class="primary-nav" aria-label="منوی اصلی">${desktopNavHtml}</nav>
    ${desktopSwitcherHtml}
    <div class="header-actions ${owner?'':'reseller-actions'}">
      <button type="button" class="btn icon-btn" id="pwaInstallBtn" ${isStandalonePwa()?'hidden':''} aria-label="نصب اپلیکیشن" title="نصب اپلیکیشن">${ic('phone')}</button>
      <button type="button" class="btn icon-btn" id="thm" aria-label="تغییر تم" title="تغییر تم">${ic('sun')}</button>
      <button type="button" class="btn icon-btn" id="lo" aria-label="خروج" title="خروج">${ic('out')}</button>
    </div>
  </div></header>
  <main class="main">${mobileSwitcherHtml}${renderBroadcastBanner()}<div class="top"><div class="heading"><h1>${TT[PAGE]||''} ${ACTIVE_PANEL!=='all'&&PANELS.length>1?panelBadge(ACTIVE_PANEL):''}</h1></div><div id="tact" class="top-actions"></div></div><div id="view" aria-live="polite"></div></main>
  <nav class="mobile-dock" aria-label="منوی پایین موبایل">${mobileDockHtml}</nav></div>
  <div class="over" id="md"><div class="box" id="mb"></div></div>`;

  bindBroadcastBanner();
  if($('#pwaInstallBtn'))$('#pwaInstallBtn').onclick=triggerPwaInstall;
  document.querySelectorAll('.nav[data-p]').forEach(e=>e.onclick=()=>{clearAccountHash();PAGE=e.dataset.p;if(PAGE==='dash')DETAIL_TAB='sales';render()});
  if($('#openMoreBtn'))$('#openMoreBtn').onclick=openMoreMenu;
  document.querySelectorAll('[data-srv]').forEach(b=>b.onclick=()=>setPanel(b.dataset.srv));
  $('#lo').onclick=doLogout;
  $('#thm').onclick=e=>toggleTheme(e);
  $('#md').onclick=e=>{if(e.target.id==='md')closeM()};

  const P={dash:owner?vDash:()=>vDetail(ME.id),detail:()=>vDetail(DET),users:vUsers,account:vAccount,resellers:vRes,report:vReport,logs:vLogs,settings:vSet,brand:vBrand,followup:vFollowup,receipts:vReceiptInbox,plans:vPlans,sync:vSync,approval:vApprovals,orders:vApprovals,tickets:vTickets,api:vBotApi};
  Promise.resolve().then(()=>P[PAGE]()).catch(e=>{
    if(version!==renderVersion)return;
    $('#view').innerHTML=`<section class="card load-error"><h3>دریافت اطلاعات ناموفق بود</h3><p class="sub">${esc(e.message)}</p><button class="btn" id="retryView">${ic('refresh')} تلاش دوباره</button></section>`;
    $('#retryView').onclick=render;
  });
}

const OPS=[['followup','پیگیری'],['receipts','رسیدها'],['tickets','تیکت‌ها'],['plans','پلن‌ها'],['approval','تأیید فروش'],['sync','مغایرت‌ها']];
const setTop=h=>{
  const el=$('#tact'),ops=OPS.some(([key])=>key===PAGE);
  el.innerHTML=(ops?`<nav class="workspace-tabs" aria-label="مرکز عملیات">${OPS.map(([key,label])=>`<button type="button" data-ops="${key}" aria-pressed="${key===PAGE}">${label}</button>`).join('')}</nav>`:'')+h;
  el.querySelectorAll('[data-ops]').forEach(b=>b.onclick=()=>{PAGE=b.dataset.ops;render()});
};
const st=(l,v,i,c,s='',hot=false)=>`<div class="stat ${hot?'hot':''}" style="--c:${c||'var(--ac)'}"><div class="ic">${ic(i)}</div><div><span>${l}</span><b>${v}</b>${s?`<small>${s}</small>`:''}</div></div>`;
const seg=(cur,f)=>`<div class="seg">${[7,30,90].map(d=>`<button type="button" class="${cur===d?'on':''}" onclick="${f}(${d})">${fn(d)} روز</button>`).join('')}</div>`;
window.setDays=d=>{DAYS=d;render()};

/* ───── Responsive SVG Charts ───── */
const cw=cols=>{
  const effCols=window.innerWidth<=900?1:cols;
  const v=document.querySelector('#view');
  return Math.max(260,Math.round(((v?v.clientWidth:Math.min(window.innerWidth-32,1200))-(effCols>1?16*effCols:0))/effCols-34));
};
function bars(data,key,f,color,cols=2){
  if(!data.length)return'<div class="empty">داده‌ای نیست</div>';
  const W=cw(cols),H=150,pad=22,max=Math.max(...data.map(d=>d[key]),1),step=W/data.length,bw=Math.max(3,step*.64);
  let s=`<svg class="chart" viewBox="0 0 ${W} ${H+pad}">`;
  [0,.5,1].forEach(g=>s+=`<line x1="0" x2="${W}" y1="${H-g*H*.9}" y2="${H-g*H*.9}" stroke="var(--line)"/>`);
  data.forEach((d,i)=>{const h=Math.max(d[key]>0?3:0,d[key]/max*H*.9),x=i*step+(step-bw)/2;
    s+=`<rect x="${x}" y="${H-h}" width="${bw}" height="${h}" rx="3.5" fill="${color||'var(--ac)'}" opacity="${d[key]>0?1:.2}"><title>${jds(d.d)} · ${f(d[key])}</title></rect>`;
    if(i===0||i===data.length-1||i===Math.floor(data.length/2))s+=`<text x="${x+bw/2}" y="${H+15}" text-anchor="middle">${jds(d.d)}</text>`});
  return s+'</svg>';
}
function area(data,key,f,cols=2){
  if(data.length<2)return'<div class="empty">داده‌ای نیست</div>';
  const W=cw(cols),H=160,pad=22,max=Math.max(...data.map(d=>d[key]),1),step=W/(data.length-1);
  const pts=data.map((d,i)=>[i*step,H-d[key]/max*H*.88-4]);
  const line=pts.map((p,i)=>(i?'L':'M')+p[0].toFixed(1)+' '+p[1].toFixed(1)).join(' ');
  let s=`<svg class="chart" viewBox="0 0 ${W} ${H+pad}"><defs><linearGradient id="ag" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--ac)" stop-opacity=".34"/><stop offset="1" stop-color="var(--ac)" stop-opacity="0"/></linearGradient></defs>`;
  [0,.5,1].forEach(g=>s+=`<line x1="0" x2="${W}" y1="${H-g*H*.88-4}" y2="${H-g*H*.88-4}" stroke="var(--line)"/>`);
  s+=`<path d="${line} L${W} ${H} L0 ${H}Z" fill="url(#ag)"/><path d="${line}" fill="none" stroke="var(--ac)" stroke-width="2.2" stroke-linejoin="round"/>`;
  data.forEach((d,i)=>{s+=`<circle cx="${pts[i][0]}" cy="${pts[i][1]}" r="${data.length>40?0:3}" fill="var(--ac)"><title>${jds(d.d)} · ${f(d[key])}</title></circle>`;
    if(i===0||i===data.length-1||i===Math.floor(data.length/2))s+=`<text x="${Math.min(W-14,Math.max(14,pts[i][0]))}" y="${H+15}" text-anchor="middle">${jds(d.d)}</text>`});
  return s+'</svg>';
}
function bars2(data,k1,k2,cols=2){
  if(!data.length)return'<div class="empty">داده‌ای نیست</div>';
  const W=cw(cols),H=150,pad=22,max=Math.max(...data.map(d=>Math.max(d[k1],d[k2])),1),step=W/data.length,bw=Math.max(2.5,step*.34);
  let s=`<svg class="chart" viewBox="0 0 ${W} ${H+pad}">`;
  [0,.5,1].forEach(g=>s+=`<line x1="0" x2="${W}" y1="${H-g*H*.9}" y2="${H-g*H*.9}" stroke="var(--line)"/>`);
  data.forEach((d,i)=>{[[k1,'var(--ac)',0],[k2,'var(--ac-2)',1]].forEach(([k,c,o])=>{const h=Math.max(d[k]>0?3:0,d[k]/max*H*.9),x=i*step+step*.12+o*bw*1.1;s+=`<rect x="${x}" y="${H-h}" width="${bw}" height="${h}" rx="2.5" fill="${c}" opacity="${d[k]>0?1:.2}"><title>${jds(d.d)} · ${k==='n'?'فروش جدید':'تمدید'}: ${fn(d[k])}</title></rect>`});
    if(i===0||i===data.length-1||i===Math.floor(data.length/2))s+=`<text x="${i*step+step/2}" y="${H+15}" text-anchor="middle">${jds(d.d)}</text>`});
  return s+'</svg>';
}
const hl=(rows,tot,f)=>rows.length?rows.map(r=>`<div class="hl"><span class="n">${f(r)}</span><div class="bar"><i style="width:${tot?r.n/tot*100:0}%"></i></div><span class="v">${fn(r.n)}</span></div>`).join(''):'<div class="empty">در این بازه فروشی نبوده</div>';
const ubar=(u,l)=>{const p=l?Math.min(100,u/l*100):0;return`<div class="bar ${p>=95?'b':p>=80?'w':''}"><i style="width:${p}%"></i></div>`};

/* ───── Owner Dashboard (Multi-Server) ───── */
async function vDash(){
  setTop('<button class="btn" id="goFollowup">'+ic('clock')+' صف پیگیری</button>'+seg(DAYS,'setDays'));
  $('#goFollowup').onclick=()=>{PAGE='followup';render()};
  const view=$('#view');view.innerHTML=sk(4);
  const s=await api('dashboard',{days:DAYS,panel_id:ACTIVE_PANEL});if(!view.isConnected)return;
  OPEN_TICKETS=s.open_tickets||0;
  const rows=s.overview,systems=s.systems||[];
  const states=[
    ['active','فعال',s.active,'var(--ok)'],['limited','اتمام حجم',s.limited,'var(--bad)'],
    ['near','نزدیک اتمام حجم',s.near_limit,'var(--warn)'],['exp3','انقضا تا ۳ روز',s.exp3,'var(--warn)'],
    ['expired','منقضی',s.expired,'var(--bad)'],['unassigned','بدون همکار',s.unassigned,'var(--mut)']
  ];
  const summaries=states.map(([key,label,n,color])=>`<button type="button" class="signal" data-f="${key}" style="--signal:${color}"><span>${label}</span><b>${fn(n)}</b></button>`).join('');

  const serversHtml=systems.map(srv=>{
    const y=srv.system||{};
    return `<article class="card server-card">
      <div class="server-card-head">
        <div class="server-card-title"><div class="server-icon">${ic('server')}</div><div><strong>${esc(srv.name)}</strong><div class="sub ltr">${esc(srv.host)}</div></div></div>
        ${srv.ok?`<span class="badge active">آنلاین ${y.version?'· v'+esc(y.version):''}</span>`:`<span class="badge disabled">عدم دسترسی</span>`}
      </div>
      <div class="server-card-metrics">
        <div><span>کاربران سرور</span><b>${y.total_user!=null?fn(y.total_user):'—'}</b></div>
        <div><span>آنلاین لحظه‌ای</span><b>${y.online_users!=null?fn(y.online_users):'—'}</b></div>
        <div><span>پردازنده</span><b>${y.cpu_usage!=null?fn(Math.round(y.cpu_usage))+'٪':'—'}</b></div>
        <div><span>رم مصرفی</span><b>${y.mem_total?gb(y.mem_used):'—'}</b></div>
      </div>
    </article>`;
  }).join('');

  view.innerHTML=`${renderWarnings(s.panel_warnings)}
  <div class="command-grid">
    <section class="operations-hero">
      <div class="command-title">
        <div class="eyebrow-pill">${ic('server')} <span>${ACTIVE_PANEL==='all'?'نمای یکپارچه '+fn(PANELS.length)+' سرور':esc(panelLabel(ACTIVE_PANEL))}</span></div>
        <h2>مرکز فرماندهی اشتراک‌ها</h2>
        <span>پایش لحظه‌ای ظرفیت سرورها، وضعیت کاربران و تراز مالی همکاران</span>
      </div>
      <div class="command-numbers">
        <div><span>اکانت ثبت‌شده</span><b>${fn(s.users)}</b></div>
        <div><span>همکاران</span><b>${fn(s.resellers)}</b></div>
        <div><span>مصرف تجمیعی</span><b>${gb(s.used)}</b></div>
      </div>
      <div class="hero-cta-row">
        <button class="btn command-btn" id="goAccounts">${ic('users')} مدیریت اکانت‌ها</button>
        <div class="eyebrow-pill hero-debt-pill">${ic('wal')} <span>مانده کل همکاران: <b style="color:#fff">${money(s.debt)}</b></span></div>
      </div>
    </section>
    <section class="card signals"><h3>${ic('warn')} وضعیت لحظه‌ای اکانت‌ها</h3><div class="signal-grid">${summaries}</div></section>
  </div>
  <div class="servers-health-grid">${serversHtml}</div>
  ${renderStockCard(s.stock)}
  ${renderForecastCard(s.forecast)}
  <section class="card partner-board"><div class="panel-heading"><div><h3>${ic('brief')} عملکرد همکاران</h3><p class="sub">${fn(DAYS)} روز اخیر · فروش، تمدید و مانده‌حساب کل</p></div><button class="btn" id="goPartners">مدیریت همکاران</button></div>
  <div class="tw"><table><thead><tr><th>همکار</th><th>اکانت فعال / کل</th><th>انقضا تا ۷ روز</th><th>حجم فروش</th><th>تمدید</th><th>مبلغ فروش</th><th>مانده‌حساب کل</th><th>عملیات</th></tr></thead><tbody>
  ${rows.map(r=>`<tr><td><strong>${esc(r.name||r.username)}</strong> ${+r.active?'':'<span class="badge disabled">غیرفعال</span>'}<div class="sub ltr" style="text-align:right">@${esc(r.username)}</div></td><td>${fn(r.live.active)} / ${fn(r.live.total)}</td><td>${fn(r.live.exp7)}</td><td>${gbn(r.sold_gb)}</td><td>${fn(r.renewals)}</td><td>${money(r.amount)}</td><td class="bal ${r.balance>0?'neg':'pos'}">${money(r.balance)}</td><td><button class="btn s" data-d="${r.id}">پرونده</button></td></tr>`).join('')||'<tr><td colspan="8" class="empty">هنوز همکاری ثبت نشده است.</td></tr>'}</tbody></table></div></section>`;
  hydrateTables(view);
  bindStockCard(s.stock);
  startOwnerAlertPoller();
  $('#goAccounts').onclick=()=>{FILT='all';RESELLER_FILTER='';QS='';ACCOUNT_PAGE=1;PAGE='users';render()};
  if($('#goOpenTickets'))$('#goOpenTickets').onclick=()=>{PAGE='tickets';render()};
  $('#goPartners').onclick=()=>{PAGE='resellers';render()};
  view.querySelectorAll('[data-d]').forEach(e=>e.onclick=()=>{DET=+e.dataset.d;DETAIL_TAB='sales';PAGE='detail';render()});
  view.querySelectorAll('[data-f]').forEach(e=>e.onclick=()=>{FILT=e.dataset.f;RESELLER_FILTER='';QS='';ACCOUNT_PAGE=1;PAGE='users';render()});
}

/* ───── Reseller Workspace ───── */
async function vDetail(id){
  if(!id){PAGE='resellers';return render()}
  const owner=ME.role==='owner',view=$('#view');
  setTop(owner?'<button class="btn" id="bk">'+ic('right')+' همکاران</button>':'');
  if(owner)$('#bk').onclick=()=>{PAGE='resellers';render()};
  view.innerHTML=sk(4);
  const d=(await api('reseller_detail',{id,days:DAYS,panel_id:ACTIVE_PANEL})).d,r=d.reseller,L=d.live,S=d.sales,F=d.finance;
  if(!view.isConnected)return;
  if(owner)DET=id;
  const tabs=[['sales','فروش روزانه']];
  if(can('usage'))tabs.push(['usage','اکانت‌ها و مصرف']);
  if(F)tabs.push(['finance','حساب مالی']);
  if(owner)tabs.push(['control','کنترل همکاری']);
  if(!tabs.some(([key])=>key===DETAIL_TAB))DETAIL_TAB='sales';
  const accountBtn=`<button class="btn command-btn" id="rsAccounts">${ic('users')} اکانت‌ها</button>`;
  view.innerHTML=`${renderWarnings(d.panel_warnings)}
  <section class="reseller-hero">
    <div class="profile-title"><div class="profile-avatar">${mkLogo(r)}</div><div><div class="eyebrow-pill">پرونده همکاری</div><h2>${esc(r.name||r.username)}</h2><span dir="ltr">@${esc(r.username)}</span></div></div>
    <div class="profile-metrics">${F?`<div><span>مانده‌حساب کل</span><b>${money(F.balance)}</b></div>`:''}<div><span>اکانت فعال</span><b>${fn(L.active)} از ${fn(L.total)}</b></div>${F?`<div><span>تعرفه هر گیگ (تومان)</span><b style="font-size:14px;font-weight:700">${formatPanelPricesSummary(r.panel_prices,r.price_gb)}</b></div>`:''}</div>
    <div class="profile-actions">${can('accounts')?accountBtn:''}<button class="btn command-btn" data-cp="${esc(base())}">${ic('copy')} کپی لینک ورود</button>${owner?'<button class="btn command-btn" id="ed">ویرایش همکار</button>':''}</div>
  </section>
  <div class="profile-meta">${F&&r.volume_mode==='prepaid'?`<span>حجم پیش‌خرید باقی‌مانده: <b>${gb(F.volume_available)}</b></span>`:''}${r.due_at?`<span>موعد تسویه: ${jd(new Date(r.due_at*1000).toISOString())}</span>`:''}<span>وضعیت: ${r.active?'فعال':r.archived?'بایگانی‌شده':'مسدود'}</span><span>سقف حجم فروش: ${r.max_gb?gbn(r.max_gb):'نامحدود'}</span><span>آخرین ورود: ${jts(d.activity.last_login)}</span><span>آخرین فعالیت: ${jts(d.activity.last_action)}</span></div>
  <div class="report-toolbar"><div class="workspace-tabs" aria-label="بخش‌های پرونده">${tabs.map(([key,label])=>`<button type="button" data-tab="${key}">${label}</button>`).join('')}</div>${seg(DAYS,'setDays')}</div>
  <section id="partnerReport"></section>`;
  view.querySelector('[data-cp]').onclick=e=>copy(e.currentTarget.dataset.cp);
  if($('#rsAccounts'))$('#rsAccounts').onclick=()=>{RESELLER_FILTER=owner?r.username:'';FILT='all';QS='';ACCOUNT_PAGE=1;PAGE='users';render()};
  if(owner){
    $('#ed').insertAdjacentHTML('beforebegin','<button class="btn command-btn" id="previewPartner">نمای حساب‌های همکار</button>');
    $('#previewPartner').onclick=guard(async()=>{
      const data=await api('reseller_preview',{reseller_id:id,panel_id:'all',refresh:true});
      const reason={changed_id:'شناسه تغییر کرده',unverified:'تخصیص تأیید نشده',missing_id:'شناسه دریافت نشد',offline:'سرور در دسترس نیست',missing:'در فهرست سرور نیست'};
      openM(`<div class="panel-heading"><h3>نمای همکار · ${esc(r.name||r.username)}</h3><button class="btn s" onclick="closeM()">بستن</button></div>
        <p>فقط خواندنی · همهٔ سرورها · ${fn(data.users.length)} حساب قابل مشاهده</p>
        ${data.users.map((u,i)=>`<p><bdi>${esc(u.username)}</bdi> · ${esc(u.panel_name)} · ${esc(SL[u.status]||u.status)} · ${jd(u.expire)}
          <button type="button" class="btn s" data-manage-partner="${i}">مدیریت اشتراک</button></p>`).join('')}
        ${data.hidden.length?'<h3>حساب‌های پنهان و علت</h3>':''}
        ${data.hidden.map((u,i)=>`<p><bdi>${esc(u.username)}</bdi> · ${esc(panelLabel(u.panel_id))} · ${reason[u.reason]}
          ${['changed_id','unverified','missing_id'].includes(u.reason)?`<button type="button" class="btn s" data-manage-hidden="${i}">بررسی تخصیص</button>`:''}</p>`).join('')}`);
      $('#mb').querySelectorAll('[data-manage-partner],[data-manage-hidden]').forEach(b=>b.onclick=()=>{
        const u=b.hasAttribute('data-manage-partner')?data.users[+b.dataset.managePartner]:data.hidden[+b.dataset.manageHidden];
        closeM();
        showAccount(u.username,u.panel_id);
        if(b.hasAttribute('data-manage-hidden'))ACCOUNT_SECTION='actions';
      });
    });
  }
  if(owner)$('#ed').onclick=guard(async()=>{await loadRes();await loadAllGroups();if(view.isConnected)resForm(RES.find(x=>x.id==id))});
  view.querySelectorAll('[data-tab]').forEach(b=>b.onclick=()=>{DETAIL_TAB=b.dataset.tab;showTab()});
  showTab();

  function showTab(){
    const panel=$('#partnerReport');
    view.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.tab===DETAIL_TAB));
    if(DETAIL_TAB==='control'){vControls(panel,id);return}
    if(DETAIL_TAB==='finance'){
      const items=[['جمع فروش از ابتدا',money(F.charges)],['دریافتی ثبت‌شده',money(F.payments)],['مانده‌حساب کل',money(F.balance)]];
      if(r.volume_mode==='prepaid')items.push(['حجم پیش‌خرید باقی‌مانده',gb(F.volume_available)]);
      panel.innerHTML=`<div class="summary-strip">${strip(items)}</div>
      ${owner?`<section class="card"><h3>${ic('wal')} ثبت پرداخت یا شارژ توسط مدیر</h3><div class="row"><div><label for="pa">مبلغ (تومان)</label>${amountInput('pa','مثبت: دریافتی · منفی: تعدیل')}</div><div><label for="manualGb">حجم خرید پیش‌خرید (GB)</label>${volumeInput('manualGb')}</div><div><label for="manualRef">شماره پیگیری (اختیاری)</label><input id="manualRef" class="ltr" maxlength="80"></div><div><label for="pn">توضیح</label><input id="pn" maxlength="120"></div></div><div class="form-actions"><button class="btn p" id="pb">ثبت پرداخت یا شارژ</button></div></section>`:''}
      <div class="statement-content"><p class="sub">در حال دریافت صورتحساب…</p></div>`;
      if(owner)$('#pb').onclick=guard(async e=>{const b=e.currentTarget;b.disabled=true;try{await api('payment_add',{reseller_id:id,amount:$('#pa').value||0,gb:$('#manualGb').value||0,ref:$('#manualRef').value,note:$('#pn').value});toast('ثبت مالی انجام شد');render()}finally{b.disabled=false}});
      updateStatement(panel,r,owner);
      return;
    }
    if(DETAIL_TAB==='usage'){
      const pct=L.sold_bytes?Math.min(100,L.used_bytes/L.sold_bytes*100):0;
      panel.innerHTML=`<div class="summary-strip">${strip([['فعال',fn(L.active)],['اتمام حجم',fn(L.limited)],['نزدیک اتمام حجم',fn(L.near_limit)],['انقضا تا ۷ روز',fn(L.exp7)],['منقضی',fn(L.expired)],['غیرفعال',fn(L.disabled)]])}</div>
      <section class="card"><h3>${ic('db')} حجم مصرف‌شده</h3><p class="sub">${gb(L.used_bytes)} از ${gb(L.sold_bytes)} · ${fn(Math.round(pct))}٪${L.missing?(' · '+fn(L.missing)+' اکانت در پنل مادر پیدا نشد'):''}</p>${ubar(L.used_bytes,L.sold_bytes)}
      <h3 class="section-gap">${ic('chart')} مصرف روزانه</h3>${d.has_history?area(d.usage_daily,'bytes',gb,1):'<div class="empty">هنوز تاریخچه مصرف کافی ثبت نشده است.</div>'}</section>
      <div class="report-columns">${[['پرمصرف‌ترین‌ها',d.top],['کم‌مصرف‌ترین‌ها',d.low]].map(([title,items])=>`<section class="card"><h3>${title}</h3><table><thead><tr><th>اکانت</th>${PANELS.length>1?'<th>سرور</th>':''}<th>مصرف ${d.has_history?'در بازه':'کل'}</th></tr></thead><tbody>${items.map(u=>`<tr><td dir="ltr" style="text-align:right">${esc(u.username)}</td>${PANELS.length>1?`<td>${panelBadge(u.panel_id,u.panel_name)}</td>`:''}<td>${gb(d.has_history?u.period_used:u.used)}</td></tr>`).join('')||`<tr><td colspan="${PANELS.length>1?3:2}" class="empty">داده‌ای نیست.</td></tr>`}</tbody></table></section>`).join('')}</div>`;
      hydrateTables(panel);
      return;
    }
    const days=[...S.daily].reverse();
    panel.innerHTML=`<div class="summary-strip">${strip([...(F?[['فروش دوره',money(S.amount)]]:[]),['اکانت جدید',fn(S.created)],['تمدید',fn(S.renewals)],['حجم اولیه',gbn(S.created_gb)],['افزایش حجم',gbn(S.added_gb)],['حذف اکانت',fn(S.deleted)]])}</div>
    <div class="report-columns"><section class="card sales-graph"><h3>${ic('chart')} ${F?'روند مبلغ فروش':'روند حجم فروش'}</h3><div class="sub">${F?'تومان':'گیگابایت'} · روزهای تقویمی تهران</div>${bars(S.daily,F?'amount':'gb',F?money:gbn,'var(--ac)',2)}</section>
    <section class="card"><h3>ترکیب خرید</h3><div class="report-columns"><div><h4>حجم اشتراک</h4>${hl(S.tiers,S.created,x=>gbn(x.gb))}</div><div><h4>مدت اشتراک</h4>${hl(S.durations,S.created,x=>fn(x.days)+' روز')}</div></div></section></div>
    <section class="card"><div class="panel-heading"><h3>ریز فروش روزانه</h3><button class="btn s" id="dailyExport">${ic('dl')} CSV</button></div><div class="tw daily-table"><table><thead><tr><th>تاریخ</th><th>اکانت جدید</th><th>تمدید</th><th>حجم فروش</th>${F?'<th>مبلغ</th>':''}</tr></thead><tbody>${days.map(x=>`<tr><td>${jds(x.d)}</td><td>${fn(x.n)}</td><td>${fn(x.renewals)}</td><td>${gbn(x.gb)}</td>${F?`<td>${money(x.amount)}</td>`:''}</tr>`).join('')}</tbody></table></div></section>`;
    hydrateTables(panel);
    $('#dailyExport').onclick=()=>csv('daily-sales.csv',[['date','new_accounts','renewals','gb',...(F?['amount_toman']:[])],...days.map(x=>[x.d,x.n,x.renewals,x.gb,...(F?[x.amount]:[])])]);
  }
}
const strip=values=>values.map(([label,value])=>`<div><span>${label}</span><b>${value}</b></div>`).join('');

/* ───── Accounts Filtering & Creation (Multi-Panel) ───── */
const CATS=[['all','همه',()=>true],['unpaid','پرداخت نشده',u=>u.customer_sale?.paid===0],['paid','پرداخت شده',u=>u.customer_sale?.paid===1],['review','نیازمند بررسی',needsReview,0,1],['active','فعال',u=>u.status==='active'],['trial','اکانت‌های تست',u=>!!u.is_trial],
 ['near','نزدیک اتمام حجم',u=>u.status==='active'&&u.limit>0&&u.used/u.limit>=.9,1],['limited','اتمام حجم',u=>u.status==='limited',1],
 ['exp3','تا ۳ روز دیگر',u=>u.status==='active'&&daysLeft(u)!==null&&daysLeft(u)>=0&&daysLeft(u)<=3,1],['exp7','تا ۷ روز دیگر',u=>u.status==='active'&&daysLeft(u)!==null&&daysLeft(u)>=0&&daysLeft(u)<=7],
 ['expired','منقضی',u=>u.status==='expired',1],['disabled','غیرفعال',u=>u.status==='disabled'],['on_hold','در انتظار',u=>u.status==='on_hold'],
 ['online','آنلاین الان',u=>u.online_at&&(Date.now()-new Date(u.online_at))<180000],['unused','بدون مصرف',u=>u.used===0],['unassigned','بدون همکار',u=>!u.owner,0,1]];
const SORTS=[['new','جدیدترین'],['usage','بیشترین درصد مصرف'],['exp','نزدیک‌ترین انقضا'],['name','نام کاربری']];
const filtered=()=>{
  const c=CATS.find(x=>x[0]===FILT)||CATS[0],q=QS.toLowerCase();
  const rows=USERS.filter(u=>c[2](u)&&(!RESELLER_FILTER||u.owner===RESELLER_FILTER)&&(!q||u.username.toLowerCase().includes(q)||(u.note||'').toLowerCase().includes(q)||(u.owner||'').toLowerCase().includes(q)||(u.panel_name||'').toLowerCase().includes(q)||(u.customer_name||'').toLowerCase().includes(q)||(u.customer_phone||'').toLowerCase().includes(q)||(u.customer_telegram||'').toLowerCase().includes(q)));
  const k={new:(a,b)=>String(b.created_at||'').localeCompare(String(a.created_at||'')),usage:(a,b)=>(b.limit?b.used/b.limit:0)-(a.limit?a.used/a.limit:0),exp:(a,b)=>(daysLeft(a)??1e9)-(daysLeft(b)??1e9),name:(a,b)=>a.username.localeCompare(b.username)}[SORT];
  return rows.sort(k);
};

const gchips=(list,sel=[])=>list.length?`<div class="chk" id="gc">${list.map(g=>`<label><input type="checkbox" value="${g.id}" ${sel.includes(+g.id)?'checked':''}>${esc(g.name)}</label>`).join('')}</div>`:'<p class="mut">گروهی در این سرور تعریف نشده یا برای شما مجاز نیست.</p>';
const checked=()=>[...document.querySelectorAll('#gc input:checked')].map(i=>+i.value);

async function loadRes(){RES=(await api('resellers')).resellers}
async function loadAllGroups(){
  const g=await api('groups',{panel_id:'all'});
  GROUPS=g.groups||[];
  GROUPS_BY_PANEL=g.by_panel||{};
}

async function newUser(){
  const owner=ME.role==='owner',view=$('#view');
  const [gData,resellers,plansData,devicePolicy]=await Promise.all([api('groups',{panel_id:'all'}),owner?api('resellers'):null,api('plan_list',{panel_id:'all'}),api('device_policy')]);
  if(!view.isConnected)return;
  GROUPS=gData.groups||[];
  GROUPS_BY_PANEL=gData.by_panel||{};
  if(owner)RES=resellers.resellers;
  const allPlans=plansData.plans||[];
  const createPanels=PANELS.filter(p=>owner||p.can_create);
  if(!createPanels.length)return toast('هیچ سروری برای ساخت اشتراک در حساب شما فعال نیست.','err');
  let curPid=ACTIVE_PANEL!=='all'&&createPanels.some(p=>p.id===ACTIVE_PANEL)?ACTIVE_PANEL:createPanels[0].id;

  const drawServerCards=()=>{
    const selRes=owner&&$('#nr')?RES.find(r=>+r.id===+$('#nr').value):null;
    return createPanels.map(p=>{
      const up=unitPriceFor(p.id,selRes);
      const priceTxt=(!owner&&can('finance')&&up!=null)||(owner&&selRes)?`هر گیگ ${money(up||0)}`:(owner&&p.host?esc(p.host):'آماده ساخت اشتراک');
      return `<button type="button" class="srv-pick-card ${p.id===curPid?'on':''}" data-pick-srv="${esc(p.id)}">
        <div class="sp-top"><span>${esc(p.name)}</span><i class="sp-dot"></i></div>
        <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">${serverLoadTag(p)}<small>${priceTxt}</small></div>
      </button>`;
    }).join('');
  };

  openM(`<form id="createAccount"><div class="panel-heading"><h3>${ic('plus')} ساخت اشتراک جدید</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
  ${createPanels.length>1?`<label>نوع اتصال (سرور)</label><div class="srv-picker-grid" id="srvCardSlot">${drawServerCards()}</div>`:''}
  <label for="nn">نام کاربری مشتری</label><div class="name-check"><input id="nn" class="ltr" maxlength="128" required placeholder="arya-1405" autocomplete="off" aria-describedby="nameRules nameFeedback"><button type="button" class="btn" id="checkName">بررسی نام</button></div>
  <p class="sub" id="nameRules">حروف انگلیسی، عدد و <bdi>- _ @ .</bdi> مجازند.</p><p class="field-feedback" id="nameFeedback" aria-live="polite"></p>
  ${can('finance')?customerPaymentFields()+'<p class="sub">مبلغ فروش به مشتری جدا از بدهی همکار به مالک است.</p>':''}
  <div id="planSlot"></div>
  <label for="ng">حجم اشتراک (گیگابایت)</label>
  ${volumeControlHtml('ng',30)}
  ${owner?`<details class="more"><summary>تنظیمات زمان، همکار و سقف دستگاه (ویژه مدیر)</summary>
    <div class="row"><div><label for="nd">مدت اعتبار (روز · ۰ = نامحدود)</label><input id="nd" type="number" min="0" max="3650" value="30" required></div>
    <div><label for="newDeviceCap">سقف دستگاه</label><input id="newDeviceCap" type="number" min="0" max="10000" step="1" placeholder="${devicePolicy.default_hwid_limit??'پیش‌فرض پنل مادر'}"></div></div>
    <label for="nr">تخصیص به همکار (برای محاسبه تعرفه همان سرور)</label><select id="nr"><option value="0">بدون همکار (حساب مدیر)</option>${RES.filter(r=>!+r.archived).map(r=>`<option value="${r.id}" ${r.username===RESELLER_FILTER?'selected':''}>${esc(r.name||r.username)}</option>`).join('')}</select>
  </details>`:''}
  <div class="row"><div><label for="custName">نام و نام خانوادگی مشتری (اختیاری)</label><input id="custName" maxlength="80" placeholder="مثلاً علی رضایی"></div>
  <div><label for="custPhone">شماره تماس / واتساپ (اختیاری)</label><input id="custPhone" class="ltr" maxlength="24" placeholder="09123456789"></div></div>
  ${can('note')?'<label for="nt">یادداشت مشتری (اختیاری)</label><input id="nt" maxlength="500" placeholder="مثلاً آیدی تلگرام یا توضیح">':''}
  <div id="groupWrap"><label>گروه دسترسی</label><div id="groupSlot"></div></div>
  <div class="live-quote-box" id="createLiveQuote"></div>
  <p class="form-error" id="createError" role="alert"></p><div class="form-actions"><button class="btn p lg" style="flex:1" id="go">ساخت اشتراک ۳۰ روزه</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);

  const form=$('#createAccount'),name=$('#nn'),notice=$('#nameFeedback'),error=$('#createError'),check=$('#checkName');
  const validity=(message,kind)=>{notice.textContent=message;notice.dataset.kind=kind};

  const updateCreateQuote=()=>{
    const gbVal=Math.max(0,+$('#ng').value||0);
    const daysVal=owner?(+$('#nd').value||0):30;
    const selRes=owner&&$('#nr')?RES.find(r=>+r.id===+$('#nr').value):null;
    const up=unitPriceFor(curPid,selRes);
    const showMoney=(!owner&&can('finance')&&up!=null)||(owner&&selRes);
    $('#go').textContent=daysVal>0?`ساخت اشتراک (${fn(daysVal)} روزه)`:'ساخت اشتراک (نامحدود)';
    $('#createLiveQuote').innerHTML=`
      <div class="live-quote-row"><span>نوع سرور</span><b>${esc(panelLabel(curPid))}</b></div>
      <div class="live-quote-row"><span>مدت اعتبار</span><span class="fixed-30-pill">${daysVal>0?fn(daysVal)+' روز اعتبار':'نامحدود'}</span></div>
      ${showMoney?`<div class="live-quote-row"><span>تعرفه هر گیگ (${esc(panelLabel(curPid))})</span><b>${money(up)}</b></div>
      <div class="live-quote-row total"><span>مبلغ کل (${gbn(gbVal)})</span><b>${money(gbVal*up)}</b></div>`:`<div class="live-quote-row"><span>حجم انتخابی</span><b>${gbn(gbVal)}</b></div>`}`;
  };

  const bindServerCards=()=>{
    const slot=$('#srvCardSlot');
    if(!slot)return;
    slot.innerHTML=drawServerCards();
    slot.querySelectorAll('[data-pick-srv]').forEach(btn=>btn.onclick=()=>{
      curPid=btn.dataset.pickSrv;validity('','');error.textContent='';
      bindServerCards();syncPanelFields();
    });
  };

  const syncPanelFields=()=>{
    const pGroups=GROUPS_BY_PANEL[curPid]||[];
    const pPlans=allPlans.filter(x=>x.panel_id===curPid);
    $('#groupSlot').innerHTML=gchips(pGroups,pGroups.length===1?[+pGroups[0].id]:(pGroups[0]?[+pGroups[0].id]:[]));
    // Hide technical group checkbox for reseller if there is only 1 allowed group on this server!
    $('#groupWrap').hidden=!owner&&pGroups.length===1;
    $('#planSlot').innerHTML=pPlans.length?`<label for="usePlan">پلن آماده (${esc(panelLabel(curPid))})</label><select id="usePlan"><option value="0">${!owner&&RB?.published_plans_only?'یک پلن انتخاب کن':'انتخاب آزاد حجم (۳۰ روزه)'}</option>${pPlans.map(x=>`<option value="${x.id}">${esc(x.name)} (${gbn(x.gb)} · ${fn(x.days)} روز)${owner&&!+x.published?' · فقط مدیر':''}</option>`).join('')}</select>`:'';
    $('#ng').readOnly=false;if($('#nd'))$('#nd').readOnly=false;
    const planPicker=$('#usePlan');
    if(planPicker)planPicker.onchange=()=>{
      const plan=pPlans.find(x=>+x.id===+planPicker.value);
      $('#ng').readOnly=!!plan;if($('#nd'))$('#nd').readOnly=!!plan;
      document.querySelectorAll('#gc input').forEach(x=>{x.disabled=!!plan;if(plan)x.checked=+x.value===+plan.group_id});
      if(plan){$('#ng').value=plan.gb;if($('#nd'))$('#nd').value=plan.days}
      updateCreateQuote();
    };
    updateCreateQuote();
  };

  bindVolumeControl(form,'ng',updateCreateQuote);
  bindServerCards();
  syncPanelFields();
  if($('#nd'))$('#nd').addEventListener('input',updateCreateQuote);
  if($('#nr'))$('#nr').onchange=()=>{bindServerCards();updateCreateQuote()};

  name.addEventListener('input',()=>{validity('','');error.textContent=''});
  check.onclick=async()=>{
    if(!name.reportValidity())return;
    const text=name.value.trim();check.disabled=true;validity('در حال بررسی نام در سرور '+panelLabel(curPid)+'…','');
    try{const r=await api('user_name_check',{username:text,panel_id:curPid});if(name.value.trim()===text)validity('نام آزاد و قابل ثبت است: '+r.username,'ok')}
    catch(e){if(name.value.trim()===text)validity(e.message,'bad')}
    finally{check.disabled=false}
  };
  form.onsubmit=async e=>{
    e.preventDefault();
    const submit=$('#go'),volume=$('#ng'),daysVal=owner?(+$('#nd').value):30,planPicker=$('#usePlan');
    error.textContent='';
    if(!owner&&!(+volume.value>0)){error.textContent='حجم بیشتر از صفر الزامی است.';volume.focus();return}
    if(!checked().length){error.textContent='حداقل یک گروه برای اشتراک انتخاب کنید.';return}
    submit.disabled=true;
    try{
      const j=await confirmSale('user_create',{...customerPaymentValues(form),panel_id:curPid,username:name.value.trim(),gb:volume.value,days:daysVal,plan_id:+(planPicker?.value||0),note:$('#nt')?.value||'',customer_name:$('#custName')?.value.trim()||'',customer_phone:$('#custPhone')?.value.trim()||'',group_ids:checked(),reseller_id:$('#nr')?+$('#nr').value:0,...($('#newDeviceCap')?.value?{hwid_limit:$('#newDeviceCap').value}:{})});
      if(!j)return;
      closeM();saleFeedback(j,'اشتراک در «'+panelLabel(curPid)+'» ساخته شد: '+(j.user?.username||name.value.trim()));
      if(j.user?.username)showAccount(j.user.username,curPid);
      else if(view.isConnected)render();
    }catch(e){error.textContent=e.message}
    finally{submit.disabled=false}
  };
  name.focus();
}

/* ───── Resellers Management (Multi-Server Group Permissions) ───── */
async function vRes(){
  setTop('<button class="btn p" id="nr">'+ic('plus')+' همکار جدید</button>');$('#view').innerHTML=sk(3);
  const view=$('#view');
  const [o,data]=await Promise.all([api('overview',{days:DAYS,panel_id:ACTIVE_PANEL}),api('resellers')]);
  if(!view.isConnected)return;
  RES=data.resellers;OV=o;
  const ov=Object.fromEntries(o.rows.map(r=>[r.id,r]));
  $('#view').innerHTML=`<div class="rc">${RES.map(x=>{const r=ov[x.id]||{live:{total:0,active:0,limited:0},sold_gb:0,balance:0,last_action:null};
   const pIds=Object.keys(x.panel_groups_map||{});
   const pMap=x.panel_prices_map||{};
   return `<div class="rcard" data-v="${x.id}"><div class="hd"><div class="mk" style="background:${esc(x.brand_color||'#00d8f0')}">${mkLogo({name:x.brand_name||x.name||x.username,logo:x.brand_logo})}</div><div style="flex:1;min-width:0"><b>${esc(x.name||x.username)}</b><div class="sub ltr">@${esc(x.username)}</div></div>${+x.active?'<span class="badge active">فعال</span>':`<span class="badge disabled">${+x.archived?'بایگانی':'غیرفعال'}</span>`}</div>
   ${PANELS.length>1?`<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">${PANELS.map(p=>`<span class="${pIds.includes(p.id)?'srv-badge':'tag'}">${ic('server')}${esc(p.name)}: ${fn(pMap[p.id]??x.price_gb)} ت</span>`).join('')}</div>`:''}
   <div class="kv"><div><span>اکانت</span><b>${fn(r.live.total)}</b></div><div><span>فعال</span><b>${fn(r.live.active)}</b></div><div><span>اتمام حجم</span><b class="${r.live.limited?'bal neg':''}">${fn(r.live.limited)}</b></div></div>
   <div class="kv"><div><span>فروش ${fn(DAYS)} روز</span><b>${gbn(r.sold_gb)}</b></div><div><span>سقف حجم</span><b>${x.max_gb?gbn(x.max_gb):'نامحدود'}</b></div><div><span>بدهی کل</span><b class="bal ${r.balance>0?'neg':'pos'}">${fn(r.balance)}</b></div></div>
   <div style="display:flex;gap:8px"><button class="btn s" style="flex:1" data-v="${x.id}">پرونده و گزارش</button><button class="btn s" data-r="${x.id}">ویرایش و تعرفه</button></div></div>`}).join('')}</div>`+(RES.length?'':`<div class="card"><div class="empty">${ic('brief')}<br>هنوز همکاری نساخته‌ای.<br><br><button class="btn p lg" id="nr2">+ ساخت اولین همکار</button></div></div>`);
  const nw=guard(async()=>{await loadAllGroups();if(view.isConnected)resForm(null)});$('#nr').onclick=nw;$('#nr2')&&($('#nr2').onclick=nw);
  document.querySelectorAll('[data-r]').forEach(b=>b.onclick=guard(async e=>{e.stopPropagation();await loadAllGroups();if(view.isConnected)resForm(RES.find(x=>x.id==b.dataset.r))}));
  document.querySelectorAll('[data-v]').forEach(b=>b.onclick=()=>{DET=+b.dataset.v;DETAIL_TAB='sales';PAGE='detail';render()});
}

function resForm(r){
  const x=r||{id:0,username:'',name:'',prefix:'',max_users:0,max_gb:0,group_ids:'',panel_groups_map:{},panel_prices_map:{},active:1,permissions:'',price_gb:0,brand_name:'',brand_logo:'',brand_color:'#00d8f0',support:''};
  const permissions=x.effective_permissions??Object.keys(permissionLabels).filter(k=>!['groups_view','groups_edit','proxy_view','clients','devices','device_limit','next_plan'].includes(k));
  const pgMap=x.panel_groups_map||{};
  const ppMap=x.panel_prices_map||{};

  const panelGroupsHtml=PANELS.map(p=>{
    const pGroups=GROUPS_BY_PANEL[p.id]||[];
    const sel=(pgMap[p.id]||[]).map(Number);
    return `<div class="panel-group-section">
      <strong>${ic('server')} سرور ${esc(p.name)} <span class="sub ltr" style="margin-right:auto">${esc(p.host)}</span></strong>
      ${pGroups.length?`<div class="chk">${pGroups.map(g=>`<label><input type="checkbox" data-pg-panel="${esc(p.id)}" value="${g.id}" ${sel.includes(+g.id)?'checked':''}>${esc(g.name)}</label>`).join('')}</div>`:'<p class="sub" style="margin:0">گروهی از این سرور دریافت نشد.</p>'}
    </div>`;
  }).join('');

  const panelPricesHtml=PANELS.map(p=>{
    const val=ppMap[p.id]??x.price_gb??0;
    return `<div class="price-server-box">
      <label for="pp_${esc(p.id)}">${ic('server')} قیمت هر گیگ «${esc(p.name)}» (تومان)</label>
      <input id="pp_${esc(p.id)}" data-pp-panel="${esc(p.id)}" class="ltr" type="number" min="0" step="1" value="${+val}">
      <div class="price-readout" id="ppRead_${esc(p.id)}">${money(val)} به ازای هر گیگ</div>
    </div>`;
  }).join('');

  openM(`<div class="panel-heading"><h3>${r?'ویرایش همکار و تعرفه‌ها':'همکار جدید'}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
  <div class="tabs"><button type="button" class="on" data-t="a">حساب</button><button type="button" data-t="b">تعرفه هر سرور</button><button type="button" data-t="c">سرورها و گروه‌ها</button><button type="button" data-t="d">برند</button><button type="button" data-t="perm">دسترسی‌ها</button></div>
  <div class="pane on" id="pa_a"><div class="row"><div><label>نام کاربری ورود</label><input id="ru" class="ltr" maxlength="128" value="${esc(x.username)}"><small class="sub">حروف انگلیسی، عدد و - _ @ .</small></div><div><label>${r?'رمز جدید (اختیاری)':'رمز (حداقل ۸ کاراکتر)'}</label><input id="rp" type="password" class="ltr"></div></div>
   <div class="row"><div><label>نام نمایشی</label><input id="rn" value="${esc(x.name)}"></div><div><label>پیشوند اکانت‌ها</label><input id="rx" class="ltr" value="${esc(x.prefix)}" placeholder="مثلا ali"></div></div>
   ${r?`<div class="chk" style="margin-top:8px"><label><input type="checkbox" id="ra" ${+x.active?'checked':''}>حساب فعال باشد</label></div>
   <div class="panel-group-section" style="margin-top:10px">
     <strong>${ic('link')} کلید API ربات تلگرام همکار</strong>
     <div class="name-check"><input id="rApiKey" class="ltr" readonly value="${esc(x.api_key||'')}" placeholder="کلیدی ساخته نشده است"><button type="button" class="btn s" id="rGenKey">${x.api_key?'تغییر کلید':'ساخت کلید'}</button>${x.api_key?'<button type="button" class="btn s" id="rCopyKey">کپی</button>':''}</div>
     <small class="sub">آدرس وب‌سرویس: <bdi dir="ltr">${esc(base())}?rapi=create</bdi> (هدر <bdi dir="ltr">X-API-Key</bdi>)</small>
   </div>`:''}</div>
  <div class="pane" id="pa_b">
    <p class="sub" style="margin-top:0">برای هر سرور (تانل / مستقیم) تعرفه هر گیگ این همکار را جداگانه وارد کنید:</p>
    <div class="price-grid-cards">${panelPricesHtml}</div>
    <div class="row"><div><label>سقف مجموع GB کل سرورها (۰ = نامحدود)</label><input id="rg" type="number" value="${x.max_gb}"></div>
    <div><label for="rTrial">سهمیه اکانت تست روزانه (۰ = غیرفعال)</label><input id="rTrial" type="number" min="0" max="100" value="${x.daily_trial_limit??3}"></div></div>
    <div class="row"><div><label for="volumeMode">روش همکاری</label><select id="volumeMode"><option value="flex" ${x.volume_mode!=='prepaid'?'selected':''}>آزاد / تسویه توافقی</option><option value="prepaid" ${x.volume_mode==='prepaid'?'selected':''}>پیش‌خرید حجم</option></select></div>
    <div><label>موعد تسویه (تقویم شمسی، اختیاری)</label>${jalaliPickerHtml('dueDate',dateForField(x.due_at))}</div></div>
    ${r?'':`<div class="opening-payment"><h4>ثبت پرداخت اول خارج از پنل</h4><div class="row"><div><label for="openingAmount">دریافتی (تومان)</label>${amountInput('openingAmount')}</div><div><label for="openingGb">حجم خرید (GB)</label>${volumeInput('openingGb')}</div></div><label for="openingRef">شماره پیگیری (اختیاری)</label><input id="openingRef" class="ltr" maxlength="80"></div>`}
  </div>
  <div class="pane" id="pa_c"><p class="sub" style="margin-top:0">گروه‌های مجاز همکار را در هر یک از سرورها مشخص کنید:</p>${panelGroupsHtml}</div>
  <div class="pane" id="pa_perm"><div class="control-permissions" id="permissionChecks">${Object.entries(permissionLabels).map(([key,label])=>`<label class="check-inline"><input type="checkbox" value="${key}" ${permissions.includes(key)?'checked':''}>${label}</label>`).join('')}</div></div>
  <div class="pane" id="pa_d"><div class="row"><div><label>نام برند</label><input id="bn" value="${esc(x.brand_name)}"></div><div><label>رنگ برند</label><input id="bc" type="color" value="${esc(x.brand_color||'#00d8f0')}" style="height:40px;padding:3px"></div></div>
   <label>آدرس لوگو (لینک تصویر)</label><input id="bl" class="ltr" value="${esc(x.brand_logo)}" placeholder="https://…/logo.png"><label>پشتیبانی (آیدی تلگرام یا لینک)</label><input id="bs" class="ltr" value="${esc(x.support)}" placeholder="@support">
   <div class="pv" id="pv"></div></div>
  <div class="form-actions"><button class="btn p" id="rs">ذخیره تغییرات</button>${r?'<button class="btn d" id="rd">بایگانی همکار</button>':''}<button type="button" class="btn" onclick="closeM()">انصراف</button></div>`);

  document.querySelectorAll('[data-pp-panel]').forEach(inp=>inp.addEventListener('input',()=>{
    const ro=$('#ppRead_'+inp.dataset.ppPanel);
    if(ro)ro.textContent=money(+inp.value||0)+' به ازای هر گیگ';
  }));
  document.querySelectorAll('.tabs button').forEach(b=>b.onclick=()=>{document.querySelectorAll('.tabs button').forEach(t=>t.classList.toggle('on',t===b));document.querySelectorAll('.pane').forEach(p=>p.classList.toggle('on',p.id==='pa_'+b.dataset.t))});
  bindJalaliPicker($('#mb'),'dueDate');
  const pv=()=>{const n=$('#bn').value||$('#rn').value||$('#ru').value||'برند',c=$('#bc').value,l=$('#bl').value;$('#pv').innerHTML=`<div class="mk" style="background:${esc(c)}">${/^https?:/.test(l)?`<img src="${esc(l)}" alt="" referrerpolicy="no-referrer">`:esc(n[0])}</div><div><b>${esc(n)}</b><div class="sub">پیش‌نمایش برند در صفحه مشتری</div></div><span class="tag" style="margin-right:auto;border-color:${esc(c)};color:${esc(c)}">${esc(c)}</span>`};
  ['bn','bc','bl','rn','ru'].forEach(i=>$('#'+i).oninput=pv);pv();

  if($('#rGenKey'))$('#rGenKey').onclick=guard(async()=>{
    const res=await api('reseller_api_key',{id:x.id});
    $('#rApiKey').value=res.api_key||'';
    toast('کلید API همکار ساخته شد');
  });
  if($('#rCopyKey'))$('#rCopyKey').onclick=()=>copy($('#rApiKey').value);
  $('#rs').onclick=guard(async()=>{
    const collectedPg={};
    document.querySelectorAll('[data-pg-panel]:checked').forEach(inp=>{
      const pid=inp.dataset.pgPanel;
      (collectedPg[pid]??=[]).push(+inp.value);
    });
    const collectedPp={};
    document.querySelectorAll('[data-pp-panel]').forEach(inp=>{
      collectedPp[inp.dataset.ppPanel]=Math.max(0,+inp.value||0);
    });
    const basePrice=collectedPp[DEFAULT_PANEL]??Object.values(collectedPp)[0]??0;
    await api('reseller_save',{
      id:x.id,username:$('#ru').value.trim(),password:$('#rp').value,name:$('#rn').value,prefix:$('#rx').value,
      price_gb:basePrice,panel_prices:collectedPp,max_gb:+$('#rg').value,daily_trial_limit:+($('#rTrial')?.value??3),volume_mode:$('#volumeMode').value,due_date:$('#dueDate').value,
      initial_amount:$('#openingAmount')?.value||0,initial_gb:$('#openingGb')?.value||0,initial_ref:$('#openingRef')?.value||'',
      panel_groups:collectedPg,
      permissions:[...document.querySelectorAll('#permissionChecks input:checked')].map(i=>i.value),
      active:$('#ra')?$('#ra').checked:1,brand_name:$('#bn').value,brand_color:$('#bc').value,brand_logo:$('#bl').value,support:$('#bs').value
    });
    closeM();toast('همکار و تعرفه‌ها ذخیره شد');render();
  });
  $('#rd')&&($('#rd').onclick=guard(async()=>{if(!confirm('دسترسی همکار بسته و حسابش بایگانی شود؟'))return;await api('reseller_delete',{id:x.id});closeM();PAGE='resellers';render()}));
}

/* ───── Reseller Brand & Account ───── */
function vBrand(){
  setTop('');const b=RB||{};
  $('#view').innerHTML=`<div class="g2"><div class="card"><h3>${ic('pal')} هویت بصری و برند شما</h3>
  <label>نام برند</label><input id="bn" value="${esc(b.name)}"><label>رنگ برند</label><input id="bc" type="color" value="${esc(b.color||'#00d8f0')}" style="height:42px;padding:4px">
  <label>آدرس لوگو (لینک تصویر)</label><input id="bl" class="ltr" value="${esc(b.logo)}" placeholder="https://…/logo.png"><label>پشتیبانی (آیدی تلگرام یا لینک)</label><input id="bs" class="ltr" value="${esc(b.support)}" placeholder="@support">
  <div class="row"><div><label>رمز جدید (اختیاری، حداقل ۸ کاراکتر)</label><input id="bp" type="password" class="ltr" autocomplete="new-password"></div><div><label for="oldbp">رمز فعلی برای تغییر رمز</label><input id="oldbp" type="password" class="ltr" autocomplete="current-password"></div></div>
  <div class="form-actions"><button class="btn p" id="sv">ذخیره تنظیمات برند</button></div></div>
  <div><div class="card"><h3>${ic('link')} لینک‌های شما</h3><label>لینک ورود به پنل</label><input class="ltr" readonly value="${esc(base())}" onclick="this.select()"><div class="form-actions"><button class="btn s" id="c1">${ic('copy')} کپی لینک</button></div>
  <p class="mut">لینک صفحه اختصاصی هر مشتری را از دکمه «مدیریت» روی هر اکانت کپی کنید. آن صفحه با نام، لوگو و رنگ برند شما نمایش داده می‌شود.</p></div><div class="card"><h3>پیش‌نمایش کارت مشتری</h3><div class="pv" id="pv"></div></div></div></div>`;
  const pv=()=>{const n=$('#bn').value||ME.username,c=$('#bc').value,l=$('#bl').value;$('#pv').innerHTML=`<div class="mk" style="background:${esc(c)}">${/^https?:/.test(l)?`<img src="${esc(l)}" alt="" referrerpolicy="no-referrer">`:esc(n[0])}</div><div><b>${esc(n)}</b><div class="sub">وضعیت و اتصال اشتراک</div></div>`};['bn','bc','bl'].forEach(i=>$('#'+i).oninput=pv);pv();
  $('#c1').onclick=()=>copy(base());
  $('#sv').onclick=guard(async()=>{const j=await api('brand_save',{brand_name:$('#bn').value,brand_color:$('#bc').value,brand_logo:$('#bl').value,support:$('#bs').value,password:$('#bp').value,current_password:$('#oldbp').value});RB=j.rb;if(j.reauth){ME=null;CSRF=null}toast('ذخیره شد');render()});
}

/* ───── Reports ───── */
const RF={from:'',to:''};let RK={col:'amount',dir:-1},REP=null;
const dlt=(c,p,inv)=>{if(!p&&!c)return'<span class="dl0">—</span>';if(!p)return'<span class="dl up">جدید</span>';const v=(c-p)/p*100,good=inv?v<=0:v>=0;return`<span class="dl ${v===0?'z':good?'up':'dn'}">${v>0?'▲':v<0?'▼':'•'} ${fn(Math.abs(Math.round(v)))}٪</span>`};
function area2(data,key,pkey,f,cols){
  if(data.length<2)return'<div class="empty">داده‌ای نیست</div>';
  const W=cw(cols),H=170,pad=22,max=Math.max(...data.map(d=>Math.max(d[key],d[pkey]||0)),1),step=W/(data.length-1);
  const y=v=>H-v/max*H*.88-4,P=data.map((d,i)=>[i*step,y(d[key])]),Q=data.map((d,i)=>[i*step,y(d[pkey]||0)]);
  const ln=a=>a.map((p,i)=>(i?'L':'M')+p[0].toFixed(1)+' '+p[1].toFixed(1)).join(' ');
  let s=`<svg class="chart" viewBox="0 0 ${W} ${H+pad}"><defs><linearGradient id="ag2" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--ac)" stop-opacity=".32"/><stop offset="1" stop-color="var(--ac)" stop-opacity="0"/></linearGradient></defs>`;
  [0,.5,1].forEach(g=>s+=`<line x1="0" x2="${W}" y1="${H-g*H*.88-4}" y2="${H-g*H*.88-4}" stroke="var(--line)"/>`);
  s+=`<path d="${ln(P)} L${W} ${H} L0 ${H}Z" fill="url(#ag2)"/><path d="${ln(Q)}" fill="none" stroke="var(--mut)" stroke-width="1.6" stroke-dasharray="5 4"/><path d="${ln(P)}" fill="none" stroke="var(--ac)" stroke-width="2.2" stroke-linejoin="round"/>`;
  data.forEach((d,i)=>{s+=`<circle cx="${P[i][0]}" cy="${P[i][1]}" r="${data.length>45?0:3}" fill="var(--ac)"><title>${jds(d.d)} · ${f(d[key])}${pkey?' · قبلی: '+f(d[pkey]||0):''}</title></circle>`;
    if(i===0||i===data.length-1||i===Math.floor(data.length/2))s+=`<text x="${Math.min(W-14,Math.max(14,P[i][0]))}" y="${H+15}" text-anchor="middle">${jds(d.d)}</text>`});
  return s+'</svg>';
}
const rk=(a,b,col)=>{const v=x=>x[col]==null?-1:typeof x[col]==='string'?x[col].toLowerCase():x[col];return v(a)>v(b)?1:v(a)<v(b)?-1:0};

async function vReport(){
  const view=$('#view'), version=renderVersion;
  const custom=!!(RF.from&&RF.to);
  setTop(`<div class="seg report-period">${[1,7,30,90].map(d=>`<button type="button" class="${!custom&&DAYS===d?'on':''}" data-period="${d}">${d===1?'امروز':fn(d)+' روز'}</button>`).join('')}</div>
    <button class="btn" id="customRange">${ic('clock')} بازهٔ شمسی</button>
    <button class="btn" id="exr" disabled>${ic('dl')} CSV</button><button class="btn" id="printReport">چاپ</button>`);
  $('#tact').querySelectorAll('[data-period]').forEach(b=>b.onclick=()=>{
    RF.from=RF.to='';DAYS=+b.dataset.period;render();
  });
  $('#printReport').onclick=()=>window.print();
  $('#customRange').onclick=()=>{
    const today=dateForField(Date.now()/1000);
    openM(`<form id="reportDates"><h3>بازهٔ گزارش</h3>
      <label for="rf">از تاریخ</label>${jalaliPickerHtml('rf',RF.from||dateForField(Date.now()/1000-(DAYS-1)*86400))}
      <label for="rt">تا تاریخ</label>${jalaliPickerHtml('rt',RF.to||today)}
      <p class="sub">حداکثر ۱۲۰ روز، با احتساب روز شروع و پایان</p>
      <div class="form-actions"><button class="btn p">نمایش گزارش</button><button type="button" class="btn" id="cancelDates">انصراف</button></div></form>`);
    const form=$('#reportDates');
    for(const id of ['rf','rt'])bindJalaliPicker(form,id);
    $('#cancelDates').onclick=closeM;
    form.onsubmit=guard(e=>{
      e.preventDefault();
      const from=$('#rf').value,to=$('#rt').value;
      if(!from||!to||from>to||to>today)throw Error('تاریخ شروع و پایان را بررسی کنید.');
      if(Date.parse(to)-Date.parse(from)>=120*86400000)throw Error('حداکثر بازه ۱۲۰ روز است.');
      RF.from=from;RF.to=to;closeM();render();
    });
  };
  view.innerHTML=sk(6);
  const r=await api('report',{...(custom?{from:RF.from,to:RF.to}:{days:DAYS}),panel_id:ACTIVE_PANEL});
  if(version!==renderVersion)return;
  REP=r;
  const C=r.cur,P=r.prev,K=r.risk,days=r.period.days;
  const ds=t=>new Date(t*1000).toLocaleDateString('fa-IR-u-ca-persian',{timeZone:'Asia/Tehran'});
  const tot=r.rank.reduce((a,b)=>a+b.amount,0);
  const totT=r.tiers.reduce((a,b)=>a+b.n,0),totD=r.durations.reduce((a,b)=>a+b.n,0);
  const scope=ACTIVE_PANEL==='all'?'همهٔ سرورها':panelLabel(ACTIVE_PANEL);
  const sum=key=>r.servers.reduce((n,x)=>n+x[key],0);
  const complete=r.servers.every(x=>x.available);
  const metrics=[
    ['amount','فروش ثبت‌شده',money,'wal',fn(C.sales)+' فروش مبلغ‌دار'],
    ['buyers','اکانت‌های دارای خرید',fn,'users',fn(C.created)+' اکانت جدید'],
    ['gb','حجم فروخته‌شده',gbn,'db',fn(C.topups)+' افزایش حجم · '+gbn(C.topup_gb)],
    ['payments','دریافتی همهٔ سرورها',money,'wal',fn(C.payment_count)+' پرداخت'],
    ['renewals','دفعات تمدید',fn,'clock',fn(C.renewed_users)+' اکانت تمدید شده'],
    ['avg_sale','میانگین هر فروش',money,'up','بر اساس فروش‌های مبلغ‌دار']
  ];
  const peak=r.trend.reduce((best,row)=>row.amount>best.amount?row:best,r.trend[0]);
  const daily=r.trend.map((x,i)=>({...x,bytes:r.usage_daily[i]?.bytes}));
  const usage=x=>x.bytes==null?'—':gb(x.bytes);
  const columns=['روز','فروش','تعداد فروش','جدید','تمدید','حجم','مصرف تقریبی'];
  const header=cols=>'<thead><tr>'+cols.map(c=>'<th>'+c+'</th>').join('')+'</tr></thead>';
  const dailyRows=daily.slice().reverse().map(x=>`<tr><td>${jds(x.d)}</td><td>${money(x.amount)}</td><td>${fn(x.sales)}</td><td>${fn(x.n)}</td><td>${fn(x.renew)}</td><td>${gbn(x.gb)}</td><td>${usage(x)}</td></tr>`).join('');
  view.innerHTML=`<section class="report-summary">
    <div class="report-band"><div><strong>${esc(scope)}</strong> · ${ds(r.period.t0)} تا ${ds(r.period.t1-1)} <span class="sub">(${fn(days)} روز)</span></div>
      <span class="sub">مقایسه با ${ds(r.period.previous_start)} تا ${ds(r.period.previous_end-1)} · ساعت تهران</span></div>
    ${renderWarnings(r.panel_warnings)}
    <div class="report-kpis">${metrics.map(([key,label,format,icon,detail])=>`<article class="card report-kpi">
      <div>${ic(icon)}<span>${label}</span>${dlt(C[key],P[key])}</div>
      <strong>${format(C[key])}</strong><small>${detail}</small>
    </article>`).join('')}</div>
    <div class="report-main">
      <section class="card"><div class="panel-heading"><h3>روند فروش</h3><div class="workspace-tabs" id="reportChart">
        <button data-chart="amount" aria-pressed="true">مبلغ</button><button data-chart="sales">تعداد</button><button data-chart="gb">حجم</button>
      </div></div>
      <div class="report-legend"><span>این بازه</span><span id="previousLegend">بازهٔ قبل</span></div>
      <div id="reportPlot"></div>
      <div class="report-band"><span>${peak.amount>0?'بیشترین فروش در '+jds(peak.d)+' · '+money(peak.amount):'در این بازه فروشی ثبت نشده است.'}</span>
      <span>${fn(daily.filter(x=>x.sales>0).length)} روز با فروش</span></div></section>
      <section class="card"><h3>جزئیات فروش</h3>
        ${r.mix.map(x=>`<div class="report-mix"><div><b>${entryNames[x.type]}</b><span>${money(x.amount)}</span></div>
          <div class="bar"><i style="width:${C.amount?Math.min(100,100*x.amount/C.amount):0}%"></i></div>
          <div class="sub"><span>${fn(x.n)} بار · ${gbn(x.gb)}</span><span>${C.amount?fn(Math.round(100*x.amount/C.amount))+'٪':'—'}</span></div></div>`).join('')||'<p class="empty">عملیاتی در این بازه ثبت نشده است.</p>'}
      </section>
    </div>
    <section class="card"><div class="panel-heading"><h3>وضعیت سرورها</h3>
      <span class="sub">تعداد اکانت‌ها مربوط به اکنون است. فروش و حجم مربوط به بازهٔ انتخابی است.</span></div>
      <div class="report-inventory">${[['کل اکانت‌ها','total'],['فعال','active'],['منقضی','expired'],['اتمام حجم','limited'],['بدون همکار','unassigned']].map(([label,key])=>`<div><span>${label}</span><b>${complete?fn(sum(key)):'—'}</b></div>`).join('')}</div>
      <div class="tw"><table class="report-table">${header(['سرور','اکانت','فعال','فروش','حجم','مبلغ فروش'])}<tbody>
      ${r.servers.map(x=>`<tr><td><button class="btn s" data-report-panel="${esc(x.id)}">${esc(x.name)}</button></td><td>${x.available?fn(x.total):'—'}</td><td>${x.available?fn(x.active):'—'}</td><td>${fn(x.sales)}</td><td>${gbn(x.gb)}</td><td>${money(x.amount)}</td></tr>`).join('')}</tbody></table></div></section>
    <section class="card"><h3>تغییرات اشتراک‌ها در بازهٔ انتخابی</h3>
      <div class="report-inventory">
      ${[['اکانت جدید','created'],['تمدید','renewals'],['افزایش حجم','topups'],['جایگزینی حجم','replacements'],['حذف اکانت','deleted']].map(([label,key])=>`<div><span>${label}</span><b>${fn(C[key])}</b><small class="sub">بازهٔ قبل · ${fn(P[key])}</small></div>`).join('')}
      </div></section>
    <details class="card more report-days"><summary>جزئیات روزانه · ${fn(days)} روز</summary>
      <div class="tw"><table class="report-table">${header(columns)}<tbody>${dailyRows}</tbody></table></div>
      <p class="sub">خط تیره یعنی برای آن روز دو قرائت مصرف در دسترس نیست.</p></details>
    <div class="report-columns"><section class="card"><h3>حجم اکانت‌های جدید</h3>${hl(r.tiers,totT,x=>gbn(x.gb))||'<p class="empty">اکانت جدیدی ثبت نشده است.</p>'}</section>
      <section class="card"><h3>مدت اکانت‌های جدید</h3>${hl(r.durations,totD,x=>fn(x.days)+' روز')||'<p class="empty">مدتی ثبت نشده است.</p>'}</section></div>
    <div class="card tw"><h3>عملکرد همکاران<span class="ml">با انتخاب ستون مرتب کنید. بدهی کل برای همهٔ سرورهاست.</span></h3><table id="rt2" class="dense-matrix"></table></div>
    <div class="report-columns"><div class="card"><h3>پیگیری اکانت‌های همکاران · اکنون</h3>
   ${[['limited','اتمام حجم',K.limited,'var(--bad)'],['near','نزدیک اتمام حجم (+۹۰٪)',K.near_limit,'var(--warn)'],['exp3','تا ۳ روز دیگر منقضی',K.exp3,'var(--warn)'],['expired','منقضی',K.expired_total,'var(--bad)']].map(a=>`<div class="attn" data-f="${a[0]}"><span style="width:9px;height:9px;border-radius:50%;background:${a[3]}"></span><span>${a[1]}</span><span class="n2">${fn(a[2])}</span></div>`).join('')}
   <div class="attn" style="cursor:default"><span style="width:9px;height:9px;border-radius:50%;background:var(--mut)"></span><span>همکار بدون فعالیت در ۷ روز اخیر</span><span class="n2">${fn(K.idle.length)}</span></div>${K.idle.length?`<div class="sub ltr" style="margin-top:6px;text-align:right">${K.idle.map(esc).join('، ')}</div>`:''}</div>
    <section class="card"><h3>فعالیت‌های ثبت‌شده · همهٔ سرورها</h3>
      ${r.by_action.map(x=>`<div class="report-band"><span>${esc(x.action)}</span><b>${fn(x.n)}</b></div>`).join('')||'<p class="empty">فعالیتی ثبت نشده است.</p>'}</section></div>
    <details class="card more"><summary>روش محاسبه</summary>
      <p>میانگین فروش از تقسیم مبلغ فروش بر تعداد تراکنش‌های مبلغ‌دار به دست می‌آید. هر اکانت با ترکیب نام کاربری و سرور شمارش می‌شود.</p>
      <p>پرداخت‌ها به سرور خاصی وابسته نیستند. مبلغ دریافتی فقط مجموع پرداخت‌های مثبت است. مصرف روزانه از اختلاف قرائت‌های ثبت‌شده برآورد می‌شود.</p>
      <p>نسبت تمدید همکار از تعداد اکانت‌های تمدیدشده و اکانت‌های منقضیِ فعلی در بازه به دست می‌آید. درصد مصرف، نسبت مصرف فعلی به سقف حجم اکانت‌هاست.</p>
    </details></section>`;
  const chartButtons=view.querySelectorAll('[data-chart]');
  const drawChart=key=>{
    chartButtons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.chart===key)));
    const format={amount:money,sales:fn,gb:gbn}[key];
    $('#previousLegend').hidden=key!=='amount';
    const rows=r.trend;
    const plot=$('#reportPlot');
    if(rows.length===1){
      plot.innerHTML=`<div class="report-single">${format(rows[0][key])}${key==='amount'?'<small>بازهٔ قبل · '+money(rows[0].prev_amount)+'</small>':''}</div>`;
    }else{
      plot.innerHTML=key==='amount'?area2(rows,key,'prev_amount',format,1):area(rows,key,format,1);
    }
  };
  chartButtons.forEach(b=>b.onclick=()=>drawChart(b.dataset.chart));
  drawChart('amount');
  view.querySelectorAll('[data-report-panel]').forEach(b=>b.onclick=()=>setPanel(b.dataset.reportPanel));
  const cols=[['username','همکار'],['created','جدید'],['gb','حجم'],['amount','مبلغ فروش'],['share','سهم'],['chg','رشد'],['renewals','تمدید'],['renew_rate','نسبت تمدید'],['usage_pct','مصرف سقف فعلی'],['balance','بدهی کل']];
  const drawRank=()=>{
    const rows=r.rank.map(x=>({...x,share:tot?x.amount/tot*100:0,chg:x.prev_amount?(x.amount-x.prev_amount)/x.prev_amount*100:(x.amount?1e6:0)})).sort((a,b)=>rk(a,b,RK.col)*RK.dir);
    $('#rt2').innerHTML=`<thead><tr><th>#</th>${cols.map(c=>`<th data-c="${c[0]}" style="cursor:pointer;user-select:none">${c[1]}${RK.col===c[0]?(RK.dir<0?' ▼':' ▲'):''}</th>`).join('')}</tr></thead><tbody>${rows.map((x,i)=>`<tr class="cl" data-d="${x.id}"><td>${fn(i+1)}</td><td><b class="ltr">${esc(x.username)}</b><div class="sub">${esc(x.name)}</div></td><td>${fn(x.created)}</td><td>${gbn(x.gb)}</td><td>${money(x.amount)}</td><td style="min-width:85px"><div class="bar"><i style="width:${x.share}%"></i></div><span class="sub">${fn(Math.round(x.share))}٪</span></td><td>${dlt(x.amount,x.prev_amount)}</td><td>${fn(x.renewals)}</td><td>${x.renew_rate==null?'—':fn(x.renew_rate)+'٪'}</td><td>${x.usage_pct==null?'—':fn(x.usage_pct)+'٪'}</td><td class="bal ${x.balance>0?'neg':'pos'}">${money(x.balance)}</td></tr>`).join('')||'<tr><td colspan="11"><div class="empty">همکاری نیست</div></td></tr>'}</tbody>`;
    document.querySelectorAll('#rt2 th[data-c]').forEach(h=>h.onclick=()=>{const c=h.dataset.c;RK=RK.col===c?{col:c,dir:-RK.dir}:{col:c,dir:c==='username'?1:-1};drawRank()});
    document.querySelectorAll('#rt2 [data-d]').forEach(e=>e.onclick=()=>{DET=+e.dataset.d;PAGE='detail';render()});
  };
  drawRank();
  view.querySelectorAll('.attn[data-f]').forEach(e=>e.onclick=()=>{
    QS='';RESELLER_FILTER='';ACCOUNT_PAGE=1;FILT=e.dataset.f;PAGE='users';render();
  });
  $('#exr').disabled=false;
  $('#exr').onclick=()=>csv('report-'+daily[0].d+'_'+daily.at(-1).d+'.csv',[
    ['سرور',scope],['شاخص','این بازه','بازه قبل'],
    ...metrics.map(([key,label])=>[label,C[key],P[key]]),
    ['تعداد پرداخت‌ها',C.payment_count,P.payment_count],['تعداد فروش',C.sales,P.sales],
    ['اکانت جدید',C.created,P.created],['افزایش حجم',C.topups,P.topups],['حذف اکانت',C.deleted,P.deleted],
    [],['سرور','اکانت','فعال','تعداد فروش','حجم','مبلغ'],
    ...r.servers.map(x=>[x.name,x.available?x.total:'',x.available?x.active:'',x.sales,x.gb,x.amount]),
    [],['همکار','اکانت جدید','حجم','فروش','فروش قبلی','تمدید','بدهی کل'],
    ...r.rank.map(x=>[x.username,x.created,x.gb,x.amount,x.prev_amount,x.renewals,x.balance]),
    [],['تاریخ میلادی','مبلغ','تعداد فروش','جدید','تمدید','حجم گیگابایت','مصرف بایت'],
    ...daily.map(x=>[x.d,x.amount,x.sales,x.n,x.renew,x.gb,x.bytes])
  ]);
}

/* ───── Logs ───── */
const LF={actor:'',action:'',from:'',to:'',q:''};
const abadge=a=>{const c=/ناموفق|حذف|خطا/.test(a)?'bad':/ساخت|ثبت|ورود$/.test(a)?(a==='ورود'?'blue':'ok'):/ویرایش|تمدید|تخصیص/.test(a)?'ac':/ریست|تعویض/.test(a)?'warn':'';return`<span class="ab ${c}">${esc(a)}</span>`};
async function vLogs(){
  setTop('<button class="btn s" id="exl">'+ic('dl')+' CSV</button>');$('#view').innerHTML=sk(2);
  const j=await api('logs',LF),F=j.facets;
  const view=$('#view');
  view.innerHTML=`<div class="card"><div class="fbar"><div><label>کاربر</label><select id="fa"><option value="">همه</option>${F.actors.map(a=>`<option ${LF.actor===a?'selected':''}>${esc(a)}</option>`).join('')}</select></div>
   <div><label>نوع عملیات</label><select id="fc"><option value="">همه</option>${F.actions.map(a=>`<option ${LF.action===a?'selected':''}>${esc(a)}</option>`).join('')}</select></div>
   <div><label>از تاریخ</label><input id="ff" type="date" value="${LF.from}"></div><div><label>تا تاریخ</label><input id="ft" type="date" value="${LF.to}"></div>
   <div class="fbar-search"><label>جستجو</label><input id="fq" placeholder="نام اکانت، سرور، IP، جزئیات…" value="${esc(LF.q)}"></div><div class="fbar-actions"><button class="btn p" id="fg">اعمال</button><button class="btn" id="fr">پاک‌کردن</button></div></div></div>
  <div class="card tw"><h3>${ic('list')} ${fn(j.logs.length)} رویداد<span class="ml">قرمز = خطا، ورود ناموفق یا حذف</span></h3><table><thead><tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>جزئیات</th><th>IP</th></tr></thead><tbody>${j.logs.map(l=>`<tr class="${/ناموفق|خطا/.test(l.action)?'fail':''}"><td>${jts(l.ts)}</td><td>${esc(l.actor)}</td><td>${abadge(l.action)}</td><td class="ltr" style="text-align:right">${esc(l.detail)}</td><td class="ltr">${esc(l.ip)}</td></tr>`).join('')||'<tr><td colspan="5" class="empty">رویدادی با این فیلتر نیست</td></tr>'}</tbody></table></div>`;
  hydrateTables(view);
  const apply=()=>{LF.actor=$('#fa').value;LF.action=$('#fc').value;LF.from=$('#ff').value;LF.to=$('#ft').value;LF.q=$('#fq').value;vLogs()};
  $('#fg').onclick=guard(apply);$('#fq').onkeydown=e=>{if(e.key==='Enter')guard(apply)()};
  $('#fr').onclick=()=>{Object.keys(LF).forEach(k=>LF[k]='');vLogs()};
  $('#exl').onclick=()=>csv('logs.csv',[['time','actor','action','detail','ip']].concat(j.logs.map(l=>[new Date(l.ts*1000).toISOString(),l.actor,l.action,l.detail,l.ip])));
}

/* ───── Settings & Multi-Panel Connection Tester ───── */
async function vSet(){
  setTop('');$('#view').innerHTML=sk(4);
  const view=$('#view'),s=await api('settings');if(!view.isConnected)return;const cron=base()+'?cron='+s.cron_key;
  const pList=s.panels||[{id:'p1',name:'سرور اصلی',url:s.panel_url,host:s.panel_url}];

  const bc=s.broadcast||{text:'',type:'info'},pc=s.payment_card||{number:'',holder:'',bank:''},tc=s.trial_cfg||{gb:1,hours:24};
  view.innerHTML=`<section class="card">
    <div class="panel-heading">
      <div><h3>${ic('server')} سرورهای متصل PasarGuard (${fn(pList.length)} سرور)</h3><p class="sub">بدون دست زدن به فایل‌ها، مستقیم از همین‌جا سرور جدید اضافه، ویرایش یا تست کنید.</p></div>
      <div style="display:flex;gap:7px;flex-wrap:wrap"><button class="btn p" id="addNewPanelBtn">${ic('plus')} افزودن سرور جدید</button><button class="btn" id="testAllPanels">${ic('refresh')} تست همه</button></div>
    </div>
    <div class="servers-health-grid">
      ${pList.map((p,idx)=>`<article class="card server-card" style="background:var(--bg)">
        <div class="server-card-head">
          <div class="server-card-title"><div class="server-icon">${ic('link')}</div><div><strong>${esc(p.name)}</strong><div class="sub ltr">${esc(p.url)}</div></div></div>
          <div style="display:flex;gap:5px"><button class="btn s" data-tp="${esc(p.id)}">تست</button><button class="btn s" data-ep="${idx}">ویرایش</button></div>
        </div>
        <div id="tpOut_${esc(p.id)}" class="sub">آماده بررسی اتصال</div>
      </article>`).join('')}
    </div>
  </section>
  <div class="g2">
    <section class="card"><h3>${ic('info')} اطلاعیه سراسری همکاران (Broadcast)</h3>
      <form id="bcForm"><label for="bcText">متن اطلاعیه بالای پنل همه همکاران (خالی = بدون اطلاعیه)</label>
      <input id="bcText" maxlength="300" value="${esc(bc.text)}" placeholder="مثلاً سرور تانل برای همراه اول بهینه شد">
      <label for="bcType">رنگ و لحن بنر</label>
      <select id="bcType"><option value="info" ${bc.type==='info'?'selected':''}>اطلاع‌رسانی (فیروزه‌ای)</option><option value="ok" ${bc.type==='ok'?'selected':''}>مژده / تخفیف (سبز)</option><option value="warn" ${bc.type==='warn'?'selected':''}>هشدار مهم (زرد)</option></select>
      <div class="form-actions"><button class="btn p">انتشار اطلاعیه</button>${bc.text?'<button type="button" class="btn" id="bcClear">حذف اطلاعیه</button>':''}</div></form>
    </section>
    <section class="card"><h3>${ic('wal')} کارت بانکی واریز و تنظیمات اکانت تست</h3>
      <form id="cardTrialForm">
      <label for="cardNum">شماره کارت بانکی (نمایش در بخش ارسال رسید همکاران)</label>
      <input id="cardNum" class="ltr" maxlength="32" value="${esc(pc.number)}" placeholder="6037-9918-xxxx-xxxx">
      <div class="row"><div><label for="cardHolder">نام صاحب کارت</label><input id="cardHolder" maxlength="80" value="${esc(pc.holder)}" placeholder="نام و نام خانوادگی"></div>
      <div><label for="cardBank">نام بانک</label><input id="cardBank" maxlength="60" value="${esc(pc.bank)}" placeholder="مثلاً بانک ملی"></div></div>
      <div class="row"><div><label for="trialGb">حجم اکانت تست (GB)</label><input id="trialGb" type="number" min="0.2" max="50" step="any" value="${tc.gb}"></div>
      <div><label for="trialHours">مدت تست (ساعت)</label><input id="trialHours" type="number" min="1" max="168" value="${tc.hours}"></div></div>
      <div class="form-actions"><button class="btn p">ذخیره کارت و تست</button></div></form>
    </section>
    <section class="card"><h3>${ic('phone')} سقف دستگاه اشتراک‌های جدید</h3>
      <form id="deviceDefaultForm"><label for="deviceDefaultLimit">سقف پیش‌فرض دستگاه (HWID)</label>
      <input id="deviceDefaultLimit" type="number" min="1" max="10000" step="1" placeholder="پیروی از پنل مادر" value="${s.default_hwid_limit??''}">
      <p class="sub">روی تمام اشتراک‌های جدید اعمال می‌شود. مقدار خالی از سیاست هر پنل مادر پیروی می‌کند.</p>
      <div class="form-actions"><button class="btn p">ذخیره سقف پیش‌فرض</button></div></form>
    </section>
    <div class="card"><h3>${ic('db')} تاریخچه مصرف و پشتیبان‌گیری<span class="ml">خودکار</span></h3>
      <div class="grid" style="grid-template-columns:1fr 1fr;margin-bottom:10px">${st('آخرین ثبت',s.last_snapshot?jts(s.last_snapshot):'هنوز نه','clock','var(--blue)')}${st('رکوردهای ثبت‌شده',fn(s.snapshots),'db')}</div>
      <p class="mut" style="margin:0 0 10px">اسنپ‌شات مصرف تمامی سرورها تجمیع و تا ۱۴ پشتیبان روزانه SQLite نگهداری می‌شود.</p>
      <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn s" id="sn">ثبت دستی الان</button><button class="btn s" id="bk">${ic('dl')} دانلود پشتیبان تازه</button><button class="btn s" id="rstBk">${ic('up')} بازگردانی پشتیبان</button><button class="btn s" id="hx">${ic('dl')} CSV تاریخچه</button></div>
      ${s.backups.length?`<div class="sub" style="margin:10px 0 4px">پشتیبان‌های روزانه</div>${s.backups.map(b=>`<div class="hl" style="margin:4px 0"><span class="n ltr" style="flex:1;text-align:left">${esc(b.name)}</span><span class="v" style="flex:0 0 75px">${gb(b.size)}</span><button class="btn s" data-bk="${esc(b.name)}">دانلود</button></div>`).join('')}`:''}
      <details class="more"><summary>کرون خارجی · ثبت مصرف انبار هر ۲۴ ساعت</summary><p class="sub">این نشانی خصوصی را با زمان‌بند هاست هر ساعت فراخوانی کنید. اولین قرائت مبناست و پس از آن هر ۲۴ ساعت مصرف ثبت می‌شود.</p><label>آدرس کرون</label><input class="ltr" readonly value="${esc(cron)}" onclick="this.select()"><div class="form-actions"><button class="btn s" id="cc">${ic('copy')} کپی آدرس</button></div></details>
    </div>
    <div class="card"><h3>${ic('tg')} گزارش تلگرام</h3><p class="mut">وضعیت: ${s.telegram?'<span class="badge active">فعال</span>':'<span class="badge disabled">غیرفعال</span>'}</p><p class="mut">برای دریافت اعلان لحظه‌ای هر عملیات در تلگرام، مقادیر telegram_bot_token و telegram_chat_id را در config.php تنظیم کنید.</p><div class="form-actions"><button class="btn" id="tt" ${s.telegram?'':'disabled'}>ارسال پیام تست</button></div></div>
    <div class="card"><h3>${ic('shield')} امنیت و کنترل همکاران</h3><div class="form-actions" style="margin-top:0;margin-bottom:12px"><button class="btn" id="openPartnerControl">مدیریت سیاست همکاران</button></div>
      <div class="grid" style="grid-template-columns:1fr 1fr;margin-bottom:8px">${st('ورود ناموفق ۲۴ ساعت',fn(s.failed_24h),'shield',s.failed_24h>5?'var(--bad)':'var(--ok)','',s.failed_24h>5)}${st('کاربر مدیر',`<span class="ltr">${esc(s.owner_user)}</span>`,'users')}</div>
      ${s.failed.length?`<div class="tw"><table><thead><tr><th>زمان</th><th>جزئیات</th><th>IP</th></tr></thead><tbody>${s.failed.map(f=>`<tr class="fail"><td>${jts(f.ts)}</td><td class="ltr">${esc(f.detail)}</td><td class="ltr">${esc(f.ip)}</td></tr>`).join('')}</tbody></table></div>`:''}
    </div>
  </div>`;
  hydrateTables(view);

  const renderTestResult=res=>{
    const box=$('#tpOut_'+res.id);
    if(!box)return;
    if(!res.ok){box.innerHTML=`<span class="badge disabled">خطا: ${esc(res.error||'عدم اتصال')}</span>`;return}
    const y=res.system||{};
    box.innerHTML=`<span class="badge active">متصل · HTTP ${res.http}${y.version?' · v'+esc(y.version):''}</span>
      <div class="sub" style="margin-top:6px">کاربران: <b>${fn(y.total_user??0)}</b> · آنلاین: <b>${fn(y.online_users??0)}</b>${y.cpu_usage!=null?' · CPU '+fn(Math.round(y.cpu_usage))+'٪':''}${y.mem_total?' · RAM '+gb(y.mem_used)+' / '+gb(y.mem_total):''}</div>`;
  };

  document.querySelectorAll('[data-tp]').forEach(btn=>btn.onclick=guard(async()=>{
    const pid=btn.dataset.tp,box=$('#tpOut_'+pid);
    btn.disabled=true;box.textContent='در حال تست اتصال…';
    try{
      const r=await api('test_panel',{panel_id:pid});
      (r.results||[]).forEach(renderTestResult);
      toast('اتصال '+panelLabel(pid)+' برقرار است');
    }catch(e){
      box.innerHTML=`<span class="badge disabled">${esc(e.message)}</span>`;
      toast(e.message,'err');
    }finally{btn.disabled=false}
  }));

  $('#addNewPanelBtn').onclick=()=>panelFormModal(null);
  document.querySelectorAll('[data-ep]').forEach(btn=>btn.onclick=()=>panelFormModal(pList[+btn.dataset.ep]));
  if($('#rstBk'))$('#rstBk').onclick=triggerRestoreBackup;
  $('#testAllPanels').onclick=guard(async e=>{
    const btn=e.currentTarget;btn.disabled=true;
    pList.forEach(p=>{const b=$('#tpOut_'+p.id);if(b)b.textContent='در حال تست…'});
    try{
      const r=await api('test_panel',{panel_id:'all'});
      (r.results||[]).forEach(renderTestResult);
      const allOk=(r.results||[]).every(x=>x.ok);
      toast(allOk?'اتصال همه سرورها برقرار است':'برخی سرورها خطا دادند',allOk?'ok':'err');
    }finally{btn.disabled=false}
  });

  $('#bcForm').onsubmit=guard(async e=>{
    e.preventDefault();
    const res=await api('broadcast_save',{text:$('#bcText').value,type:$('#bcType').value});
    BROADCAST=res.broadcast;sessionStorage.removeItem('bc_dismiss');toast('اطلاعیه سراسری ذخیره شد');render();
  });
  if($('#bcClear'))$('#bcClear').onclick=guard(async()=>{
    const res=await api('broadcast_save',{text:'',type:'info'});
    BROADCAST=res.broadcast;toast('اطلاعیه حذف شد');render();
  });
  $('#cardTrialForm').onsubmit=guard(async e=>{
    e.preventDefault();
    const res=await api('payment_card_save',{number:$('#cardNum').value,holder:$('#cardHolder').value,bank:$('#cardBank').value,trial_gb:$('#trialGb').value,trial_hours:$('#trialHours').value});
    PAYMENT_CARD=res.payment_card;TRIAL_CFG=res.trial_cfg;toast('مشخصات کارت بانکی و تنظیمات تست ذخیره شد');
  });
  $('#deviceDefaultForm').onsubmit=guard(async e=>{
    e.preventDefault();
    const button=e.currentTarget.querySelector('button');button.disabled=true;
    try{await api('device_policy_save',{limit:$('#deviceDefaultLimit').value});toast('سقف پیش‌فرض دستگاه ذخیره شد')}
    finally{button.disabled=false}
  });
  $('#openPartnerControl').onclick=()=>{PAGE='resellers';render()};
  $('#tt').onclick=guard(async()=>{await api('test_telegram');toast('پیام فرستاده شد')});
  $('#cc').onclick=()=>copy(cron);
  const dlb=async(name)=>{const r=await fetch('?api=backup_download',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':CSRF},body:JSON.stringify({name:name||''}),credentials:'same-origin'});
    if(!r.ok){let m='خطا';try{m=(await r.json()).error||m}catch(e){}throw new Error(m)}
    const b=await r.blob();const a=document.createElement('a');a.href=URL.createObjectURL(b);a.download=/filename="([^"]+)"/.exec(r.headers.get('Content-Disposition')||'')?.[1]||name||'panel.sqlite';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),3000);toast('پشتیبان دانلود شد')};
  $('#bk').onclick=guard(()=>dlb(''));
  $('#bk').insertAdjacentHTML('afterend','<button class="btn s" id="bkCfg">دانلود تنظیمات خصوصی</button>');
  $('#bkCfg').onclick=guard(()=>dlb('config'));
  document.querySelectorAll('[data-bk]').forEach(b=>b.onclick=guard(()=>dlb(b.dataset.bk)));
  $('#hx').onclick=guard(async()=>{const r=await api('history_export');csv('usage-history.csv',[['time_utc','panel_id','username','reseller','used_bytes']].concat(r.rows.map(x=>[new Date(x.ts*1000).toISOString(),x.panel_id||'',x.username,x.reseller||'',x.used])))});
  $('#sn').onclick=guard(async()=>{const r=await api('snapshot_now');toast('ثبت شد: '+fn(r.n)+' اکانت');vSet()});
}
boot();
</script>
</body>
</html>
