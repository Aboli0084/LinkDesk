let PARTNER_BALANCE=null;
let ACCOUNT_NAME='',ACCOUNT_PANEL='',ACCOUNT_SECTION='overview';
let ACCOUNT_LAYOUT=localStorage.getItem('account_layout')==='list'?'list':'cards';

const hashParams=()=>new URLSearchParams(location.hash.slice(1));
const accountFromHash=()=>hashParams().get('account')||'';
const panelFromHash=()=>hashParams().get('panel')||'';

const assignmentReasons={
  unverified:'شناسهٔ قبلی ثبت نشده است.',
  changed_id:'شناسهٔ حساب در سرور تغییر کرده است.',
  missing_id:'سرور شناسهٔ حساب را برنگرداند.'
};
const needsReview=u=>Object.hasOwn(assignmentReasons,u.assignment_status);

function customerPaymentFields(sale=null){
  return `<div class="row"><div><label for="customerPaid">پرداخت مشتری</label>
    <select id="customerPaid"><option value="">ثبت نشده</option>
    <option value="1" ${sale?.paid===1?'selected':''}>پرداخت شده</option>
    <option value="0" ${sale?.paid===0?'selected':''}>پرداخت نشده</option></select></div>
    <div><label for="customerPrice">مبلغ فروش به مشتری (تومان)</label>
    <input id="customerPrice" type="number" inputmode="numeric" min="0" step="1" max="1000000000000" value="${sale?.price??''}" placeholder="مبلغ کل"></div></div>`;
}

function customerPurchaseFields(account){
  if(!can('finance'))return '';
  const due=account.customer_sale?.due;
  return `${due?'<p class="sub">طلب قبلی مشتری · '+money(due)+'</p>':''}
    ${customerPaymentFields()}
    <p class="sub">فقط مبلغ خرید جدید را وارد کنید. پرداخت این خرید، طلب قبلی را تسویه نمی‌کند.</p>`;
}

function customerPaymentValues(form){
  const status=$('#customerPaid',form), price=$('#customerPrice',form);
  if(!status||(!status.value&&!price.value))return {};
  if(!status.value||!price.value)throw Error('مبلغ فروش و وضعیت پرداخت مشتری را با هم وارد کنید.');
  return {customer_paid:+status.value,customer_price:price.value};
}

function showAccount(name,pid='',review=false){
  ACCOUNT_NAME=name;
  ACCOUNT_PANEL=pid||(ACTIVE_PANEL!=='all'?ACTIVE_PANEL:DEFAULT_PANEL);
  ACCOUNT_SECTION=review?'actions':'overview';
  const qs=new URLSearchParams();
  if(ACCOUNT_PANEL)qs.set('panel',ACCOUNT_PANEL);
  qs.set('account',name);
  const hash=qs.toString();
  if(location.hash.slice(1)!==hash)history.pushState(null,'','#'+hash);
  PAGE='account';render();
  window.scrollTo(0,0);
}
function clearAccountHash(){
  if(accountFromHash())history.replaceState(null,'',location.pathname+location.search);
}
function leaveAccount(){
  clearAccountHash();ACCOUNT_NAME='';ACCOUNT_PANEL='';PAGE='users';render();
}
function restoreAccountRoute(){
  const name=accountFromHash();
  if(ME&&name){ACCOUNT_NAME=name;ACCOUNT_PANEL=panelFromHash();ACCOUNT_SECTION='overview';PAGE='account'}
}
window.addEventListener('popstate',()=>{
  if(!ME)return;
  if(accountFromHash()){restoreAccountRoute();render()}
  else if(PAGE==='account'){ACCOUNT_NAME='';ACCOUNT_PANEL='';PAGE='users';render()}
});

async function vUsers(force=false){
  const owner=ME.role==='owner',view=$('#view');
  const canCreateHere=can('create')&&!RB?.sales_hold&&PANELS.some(p=>owner||p.can_create);
  const canTrial=canCreateHere&&(owner||(RB?.daily_trial_limit??3)>0);
  setTop((canCreateHere?'<button class="btn p" id="nu">'+ic('plus')+' اکانت جدید</button>':'')+(canTrial?'<button class="btn" id="newTrial">'+ic('clock')+' تست سریع</button>':'')+'<button class="btn" id="refreshUsers">'+ic('refresh')+' به‌روزرسانی</button>');
  $('#refreshUsers').onclick=guard(()=>vUsers(true));
  if($('#newTrial'))$('#newTrial').onclick=guard(quickTrialModal);
  view.innerHTML=sk(3);
  const result=await api('users',{refresh:force,panel_id:ACTIVE_PANEL});if(!view.isConnected)return;
  if(result.trial_quota&&RB){RB.daily_trial_limit=result.trial_quota.limit;RB.trials_today=result.trial_quota.used}
  USERS=result.users;
  PARTNER_BALANCE=result.partner_balance;
  view.innerHTML=`${renderWarnings(result.panel_warnings)}
   ${result.identity_warnings?'<p class="card">شناسهٔ '+fn(result.identity_warnings)+' حساب نیاز به بررسی مدیر دارد. از مدیر بخواهید تخصیص حساب را دوباره تأیید کند.</p>':''}
   ${can('finance')?'<section class="summary-strip" id="customerTotals"></section>':''}
   <section class="card account-controls">
   <div class="account-search"><label for="q">جستجوی اکانت</label><div>${ic('srch')}<input id="q" aria-label="جستجوی اکانت" placeholder="نام کاربری، مشتری، شماره یا همکار" value="${esc(QS)}"></div></div>
   ${owner?`<div><label for="resFilter">همکار</label><select id="resFilter"><option value="">همه همکاران</option>${[...new Set(USERS.map(u=>u.owner).filter(Boolean))].sort().map(n=>`<option value="${esc(n)}">${esc(n)}</option>`).join('')}</select></div>`:''}
   <div><label for="so">مرتب‌سازی</label><select id="so">${SORTS.map(([key,label])=>`<option value="${key}" ${SORT===key?'selected':''}>${label}</option>`).join('')}</select></div>
   <div class="account-view-tools"><div class="workspace-tabs" aria-label="نوع نمایش"><button type="button" data-layout="cards">کارت‌ها</button><button type="button" data-layout="list">فهرست</button></div><button class="btn s" id="ex">${ic('dl')} CSV</button></div>
   <div class="chips account-chips" id="chips"></div></section>
   <div class="results-line sub"><span id="accountResult"></span>${owner&&PANELS.length>1?'<button type="button" class="btn s" id="batchMove">انتقال انتخاب‌شده‌ها</button>':''}<button class="btn s" id="clearAccountFilters" type="button">نمایش همهٔ حساب‌ها</button></div><div id="ul"></div><div id="pager" class="pager"></div>`;
  if($('#nu'))$('#nu').onclick=guard(newUser);
  const reset=()=>{ACCOUNT_PAGE=1;drawUsers()};
  $('#clearAccountFilters').onclick=()=>{
    QS='';FILT='all';RESELLER_FILTER='';ACCOUNT_PAGE=1;
    setPanel(PANELS.length>1?'all':PANELS[0]?.id||DEFAULT_PANEL);
  };
  $('#q').oninput=e=>{QS=e.target.value;reset()};
  $('#so').onchange=e=>{SORT=e.target.value;reset()};
  const rf=$('#resFilter');
  if(rf){rf.value=RESELLER_FILTER;rf.onchange=()=>{RESELLER_FILTER=rf.value;reset()}}
  view.querySelectorAll('[data-layout]').forEach(b=>b.onclick=()=>{ACCOUNT_LAYOUT=b.dataset.layout;localStorage.setItem('account_layout',ACCOUNT_LAYOUT);drawUsers()});
  $('#ex').onclick=()=>csv('accounts.csv',[['panel_id','panel_name','username','customer_name','customer_phone','status','used_gb','limit_gb','expire','reseller','note'],...filtered().map(u=>[u.panel_id||'',u.panel_name||'',u.username,u.customer_name||'',u.customer_phone||'',u.status,(u.used/1073741824).toFixed(2),u.limit?(u.limit/1073741824).toFixed(2):'unlimited',u.expire||'',u.owner||'',u.note])]);
  drawUsers();
}

const statusBadge=u=>`<span class="badge ${esc(u.status)}">${SL[u.status]||esc(u.status||'نامشخص')}</span>`;
const remaining=u=>u.limit>0?gb(Math.max(0,u.limit-u.used)):'نامحدود';

function drawUsers(){
  const owner=ME.role==='owner';
  const pool=RESELLER_FILTER?USERS.filter(u=>u.owner===RESELLER_FILTER):USERS;
  const categories=CATS.filter(c=>(!c[4]||owner)&&(can('finance')||!['paid','unpaid'].includes(c[0])));
  const primary=['all','unpaid','review','active','near','exp7'];
  const expanded=$('#chips').querySelector('[aria-expanded="true"]')!==null||!primary.includes(FILT);
  $('#chips').innerHTML=categories.sort((a,b)=>Number(primary.includes(b[0]))-Number(primary.includes(a[0]))).map(([key,label,test])=>
    `<button type="button" class="chip" ${!expanded&&!primary.includes(key)?'hidden':''} aria-pressed="${FILT===key}" data-c="${key}">${label}<b>${fn(pool.filter(test).length)}</b></button>`).join('');
  const more=document.createElement('button');
  more.className='chip';
  more.type='button';
  more.textContent=expanded?'فیلترهای کمتر':'فیلترهای بیشتر';
  more.setAttribute('aria-expanded',String(expanded));
  more.onclick=()=>{
    const expanded=more.getAttribute('aria-expanded')==='true';
    more.setAttribute('aria-expanded',String(!expanded));
    more.textContent=expanded?'فیلترهای بیشتر':'فیلترهای کمتر';
    $('#chips').querySelectorAll('[data-c]').forEach(b=>b.hidden=expanded&&!primary.includes(b.dataset.c));
  };
  $('#chips').append(more);
  $('#chips').querySelectorAll('[data-c]').forEach(b=>b.onclick=()=>{FILT=b.dataset.c;ACCOUNT_PAGE=1;drawUsers()});
  document.querySelectorAll('[data-layout]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.layout===ACCOUNT_LAYOUT));
  const all=filtered(),total=Math.max(1,Math.ceil(all.length/24));
  if($('#customerTotals')){
    const sales=all.map(u=>u.customer_sale).filter(Boolean);
    const sum=key=>sales.reduce((total,x)=>total+x[key],0);
    const own=sum('owner_due');
    $('#customerTotals').innerHTML=`<div><span>طلب از مشتریان · ${fn(sales.filter(x=>x.due>0).length)} اکانت</span><b>${money(sum('due'))}</b></div>
      <div><span>دریافتی مشتریان · ${fn(sales.filter(x=>x.received>0).length)} اکانت</span><b>${money(sum('received'))}</b></div>
      ${owner?`<div><span>طلب مالک از مشتریان</span><b>${money(own)}</b></div><div><span>طلب همکاران از مشتریان</span><b>${money(sum('due')-own)}</b></div>`:''}
      ${PARTNER_BALANCE!=null?`<div><span>${owner?(PARTNER_BALANCE>=0?'طلب از همکاران':'اعتبار همکاران'):(PARTNER_BALANCE>=0?'بدهی به مالک':'اعتبار نزد مالک')} · همهٔ سرورها</span><b>${money(Math.abs(PARTNER_BALANCE))}</b></div>`:''}
      <div><span>وضعیت ثبت نشده</span><b>${fn(all.length-sales.length)} اکانت</b></div>`;
  }
  ACCOUNT_PAGE=Math.min(ACCOUNT_PAGE,total);
  const rows=all.slice((ACCOUNT_PAGE-1)*24,ACCOUNT_PAGE*24),list=ACCOUNT_LAYOUT==='list';
  $('#clearAccountFilters').hidden=FILT==='all'&&!QS&&!RESELLER_FILTER;
  $('#accountResult').textContent=fn(all.length)+' اشتراک';
  $('#pager').hidden=total===1;
  $('#pager').innerHTML=`<span>صفحه ${fn(ACCOUNT_PAGE)} از ${fn(total)}</span><div><button class="btn s" id="prevPage" ${ACCOUNT_PAGE===1?'disabled':''}>قبلی</button> <button class="btn s" id="nextPage" ${ACCOUNT_PAGE===total?'disabled':''}>بعدی</button></div>`;
  $('#prevPage').onclick=()=>{ACCOUNT_PAGE--;drawUsers()};$('#nextPage').onclick=()=>{ACCOUNT_PAGE++;drawUsers()};
  const outlet=$('#ul');
  const batch=$('#batchMove');
  if(batch)batch.onclick=()=>{
    const chosen=[...outlet.querySelectorAll('[data-move]:checked')].map(b=>rows[+b.dataset.move]);
    if(!chosen.length)return toast('ابتدا حساب‌ها را انتخاب کنید.','err');
    migrateAccountModal(chosen);
  };
  const canRenew=(can('renew_time')||can('renew_volume'))&&!RB?.sales_hold;
  const canTopup=can('volume')&&!RB?.sales_hold;
  outlet.className=list?'subscription-rows':'subscription-cards';
  outlet.innerHTML=rows.map((u,idx)=>{
    const dl=daysLeft(u);
    const needsRemind=(dl!==null&&dl<=7)||(u.limit>0&&u.used/u.limit>=0.85)||u.status==='limited'||u.status==='expired';
    return `<article class="card subscription-item">
    <div class="subscription-identity"><div class="subscription-mark" aria-hidden="true">${ic('users')}</div>
      <div><h2 dir="ltr">${esc(u.username)}</h2>
        <div class="subscription-meta-line">${panelBadge(u.panel_id,u.panel_name)}${u.is_trial?'<span class="badge on_hold">تست</span>':''}${u.customer_name||u.customer_phone?`<span class="tag">${esc(u.customer_name||'')}${u.customer_name&&u.customer_phone?' · ':''}<bdi dir="ltr">${esc(u.customer_phone||'')}</bdi></span>`:''}${u.note||owner?`<span class="sub">${esc(u.note||(owner?(u.owner||'بدون همکار'):''))}</span>`:''}</div>
      </div>
      <div class="subscription-status">${statusBadge(u)}
      ${u.customer_sale?`<div class="badge ${u.customer_sale.due?'on_hold':'active'}">${u.customer_sale.due?'طلب':'پرداخت شده'} · ${money(u.customer_sale.due||u.customer_sale.received)}</div>`:''}</div>
    </div>
    ${owner&&needsReview(u)?`<div class="assignment-alert">
      <span>${assignmentReasons[u.assignment_status]} همکار فعلاً این حساب را نمی‌بیند.</span>
      <button type="button" class="btn s" data-review="${idx}">بررسی تخصیص ${ic('left')}</button>
    </div>`:''}
    <div class="subscription-usage"><div><span>مانده حجم</span><b dir="auto">${remaining(u)}</b></div>${ubar(u.used,u.limit)}<small>${gb(u.used)} مصرف‌شده${u.limit?' از '+gb(u.limit):''}</small></div>
    <div class="subscription-date"><span>انقضا</span><b>${jd(u.expire)}</b><small>${esc(dleft(u)||'بدون محدودیت زمانی')}</small></div>
    <div class="subscription-footer">${owner&&u.note?`<span class="sub">${esc(u.owner||'بدون همکار')}</span>`:'<span></span>'}
      <div class="quick-card-actions">
        ${batch?`<label class="check-inline"><input type="checkbox" data-move="${idx}">انتخاب</label>`:''}
        ${canRenew?`<button type="button" class="btn s p" data-qr="${idx}">${u.is_trial?'ارتقا ۳۰ روزه':'تمدید ۳۰ روزه'}</button>`:''}
        ${canTopup?`<button type="button" class="btn s" data-qv="${idx}">+ حجم</button>`:''}
        ${needsRemind?`<button type="button" class="btn s" data-qrem="${idx}" title="پیام یادآوری تمدید">${ic('tg')} یادآوری</button>`:''}
        <button type="button" class="btn s subscription-open" data-e="${esc(u.username)}" data-p="${esc(u.panel_id||'')}">مدیریت ${ic('left')}</button>
      </div>
    </div>
    </article>`}).join('')||`<section class="card empty">${USERS.length?'اکانتی مطابق این فیلتر پیدا نشد.':'هنوز اکانتی در این نما وجود ندارد.'}</section>`;
  outlet.querySelectorAll('[data-review]').forEach(b=>b.onclick=()=>{
    const u=rows[+b.dataset.review];
    showAccount(u.username,u.panel_id,true);
  });
  outlet.querySelectorAll('[data-e]').forEach(b=>b.onclick=()=>showAccount(b.dataset.e,b.dataset.p));
  outlet.querySelectorAll('[data-qr]').forEach(b=>b.onclick=()=>renewForm(rows[+b.dataset.qr]));
  outlet.querySelectorAll('[data-qv]').forEach(b=>b.onclick=()=>addVolumeForm(rows[+b.dataset.qv]));
  outlet.querySelectorAll('[data-qrem]').forEach(b=>b.onclick=()=>reminderModal(rows[+b.dataset.qrem]));
}

async function vAccount(){
  const name=ACCOUNT_NAME,owner=ME.role==='owner',view=$('#view');
  if(!name)return leaveAccount();
  setTop('<button class="btn" id="backAccounts">'+ic('right')+' فهرست اکانت‌ها</button>');
  $('#backAccounts').onclick=leaveAccount;
  view.innerHTML=sk(3);
  const j=await api('user_sub',{username:name,panel_id:ACCOUNT_PANEL});if(!view.isConnected)return;
  const u=j.details;
  ACCOUNT_PANEL=j.panel_id||u.panel_id||ACCOUNT_PANEL||DEFAULT_PANEL;
  const cached=USERS.find(x=>x.username===name&&x.panel_id===ACCOUNT_PANEL);
  const d={...u,panel_id:ACCOUNT_PANEL,hwid_count:u.hwid_count??cached?.hwid_count};
  const tabs=[
    ['overview','جزئیات','grid'],['access','گروه‌ها و قالب‌ها','brief'],['proxy','پروکسی','shield'],
    ['share','لینک و QR','link'],['clients','کلاینت‌ها','list'],['devices','دستگاه‌ها و HWID','phone'],
    ['next','پلن بعدی','clock'],['actions','تنظیمات و عملیات','cog']
  ].filter(([key])=>can(({share:'links',access:'groups_view',proxy:'proxy_view',clients:'clients',devices:'devices',next:'next_plan'})[key]||'accounts'));
  if(!tabs.some(([key])=>key===ACCOUNT_SECTION))ACCOUNT_SECTION='overview';
  if((can('renew_time')||can('renew_volume'))&&!RB?.sales_hold){
    $('#tact').insertAdjacentHTML('beforeend','<button class="btn p" id="openRenew">'+ic('clock')+' تمدید ۳۰ روزه</button>');
    $('#openRenew').onclick=()=>renewForm(d);
  }
  if(can('volume')&&!RB?.sales_hold){
    $('#tact').insertAdjacentHTML('beforeend','<button class="btn" id="openTopup">'+ic('plus')+' افزایش حجم</button>');
    $('#openTopup').onclick=()=>addVolumeForm(d);
  }
  if(can('renew_time')&&!RB?.sales_hold){
    $('#tact').insertAdjacentHTML('beforeend','<button class="btn" id="openExtend">'+ic('clock')+' افزایش زمان</button>');
    $('#openExtend').onclick=()=>extendTimeForm(d);
  }
  if(!owner){
    $('#tact').insertAdjacentHTML('beforeend','<button class="btn" id="openAccTicket">'+ic('info')+' گزارش مشکل</button>');
    $('#openAccTicket').onclick=()=>newTicketModal(d);
  }
  view.innerHTML=`<div class="account-profile card">
    <div class="account-profile-name"><div class="subscription-mark">${ic('users')}</div><div class="account-heading"><span class="sub">پرونده اشتراک</span><h2 dir="ltr">${esc(u.username)}</h2><p>${statusBadge(u)} ${panelBadge(d.panel_id,d.panel_name)} ${owner?`<span class="tag">${esc(u.owner||'بدون همکار')}</span>`:''}</p></div></div>
    <div class="account-profile-volume"><span>مانده حجم</span><b>${remaining(u)}</b>${ubar(u.used,u.limit)}<small>${gb(u.used)} مصرف‌شده${u.limit?' از '+gb(u.limit):''}</small></div>
    <div class="account-profile-date"><span>انقضا</span><b>${jd(u.expire)}</b><small>${esc(dleft(u))}</small></div>
  </div>
  ${owner&&needsReview(d)?`<section class="assignment-alert account-review">
    <div><strong>بررسی تخصیص به ${esc(d.owner)}</strong>
    <p>${assignmentReasons[d.assignment_status]} همکار فعلاً این حساب را نمی‌بیند.</p>
    <p>شناسهٔ قبلی <b>${d.stored_id?fn(d.stored_id):'ثبت نشده'}</b> · شناسهٔ فعلی <b>${d.id?fn(d.id):'دریافت نشد'}</b></p>
    <p>${d.id?'مالکیت حساب را در پنل مادر بررسی کنید و سپس تخصیص را تأیید کنید.':'اتصال سرور را بررسی و پرونده را دوباره باز کنید.'}</p></div>
    ${d.id?'<button class="btn p" id="confirmAssignment">تأیید تخصیص</button>':''}
  </section>`:''}
  ${can('finance')&&d.id?`<section class="card"><div class="panel-heading"><h3>پرداخت مشتری</h3>
    <span>${d.customer_sale?'طلب '+money(d.customer_sale.due)+' · دریافتی '+money(d.customer_sale.received):'ثبت نشده'}</span>
    <button class="btn s" id="customerPayment">ثبت یا اصلاح پرداخت</button></div></section>`:''}
  <nav class="account-tabs" aria-label="بخش‌های اکانت">${tabs.map(([key,label,icon])=>`<button type="button" data-account-tab="${key}">${ic(icon)}${label}</button>`).join('')}</nav><section id="accountPane"></section>`;
  if($('#customerPayment'))$('#customerPayment').onclick=()=>{
    const invoices=d.customer_sale?.invoices||[];
    const labels={legacy:'ثبت قبلی',manual:'ثبت دستی',create:'ساخت',renew:'تمدید',topup:'افزایش حجم'};
    openM(`<form id="customerPaymentForm"><h3>پرداخت مشتری · ${esc(d.username)}</h3>
      ${invoices.length?`<label for="customerInvoice">خرید مورد نظر</label><select id="customerInvoice">${invoices.map((x,i)=>`<option value="${i}">${labels[x.kind]} · ${jts(x.created)} · ${money(x.price)} · ${x.paid?'پرداخت شده':'پرداخت نشده'}</option>`).join('')}</select>`:''}
      ${customerPaymentFields(invoices[0])}
      <div class="form-actions"><button class="btn p">ذخیره</button><button type="button" class="btn" id="cancelPayment">انصراف</button></div></form>`);
    const form=$('#customerPaymentForm');
    const select=$('#customerInvoice',form);
    if(select)select.onchange=()=>{
      const item=invoices[+select.value];
      $('#customerPaid',form).value=String(item.paid);
      $('#customerPrice',form).value=item.price;
    };
    $('#cancelPayment').onclick=closeM;
    form.onsubmit=guard(async e=>{
      e.preventDefault();
      const values=customerPaymentValues(form);
      if(!values.customer_price)throw Error('مبلغ و وضعیت پرداخت را وارد کنید.');
      const button=form.querySelector('button');
      button.disabled=true;
      try{
        await api('customer_sale_save',{panel_id:d.panel_id,username:d.username,remote_id:d.id,invoice_id:select?invoices[+select.value].id:0,...values});
        closeM();toast('وضعیت پرداخت مشتری ذخیره شد');render();
      }finally{button.disabled=false}
    });
  };
  const tabButtons=view.querySelectorAll('[data-account-tab]');
  const run=(action,body,message,question)=>guard(async e=>{
    if(question&&!confirm(question))return;
    const b=e.currentTarget;b.disabled=true;
    try{
      const payload={panel_id:ACCOUNT_PANEL,username:name,...body()};
      const sale=action==='user_edit'&&(payload.add_gb>0||payload.add_days>0);
      const result=sale?await confirmSale(action,payload):await api(action,payload);
      if(!result||!view.isConnected)return;
      saleFeedback(result,message);
      if(action==='user_delete')leaveAccount();else render();
    }finally{b.disabled=false}
  });
  const confirmButton=$('#confirmAssignment',view);
  if(confirmButton){
    const message=d.assignment_permissions?.includes('accounts')?'تخصیص تأیید شد. حساب در فهرست همکار قابل مشاهده است.':'تخصیص تأیید شد. مجوز مشاهدهٔ همکار غیرفعال است.';
    confirmButton.onclick=run('user_assign',()=>({
      reseller_id:+d.reseller_id,remote_id:+d.id,confirm_identity:d.assignment_status==='changed_id'
    }),message,'مالکیت '+d.username+' روی '+d.panel_name+' برای '+d.owner+' بررسی شده است؟');
  }
  const selectTab=()=>{
    tabButtons.forEach(b=>b.setAttribute('aria-pressed',b.dataset.accountTab===ACCOUNT_SECTION));
    const el=$('#accountPane',view);
    const screen=document.createElement('div');el.replaceChildren(screen);
    const views={
      overview:accountOverview,access:accountAccess,proxy:accountProxy,share:accountShare,
      clients:accountClients,devices:accountDevices,next:accountNextPlan,actions:accountActions
    };
    views[ACCOUNT_SECTION](screen,d,j,owner,run);
  };
  tabButtons.forEach(b=>b.onclick=()=>{ACCOUNT_SECTION=b.dataset.accountTab;selectTab()});
  selectTab();
  if(confirmButton&&ACCOUNT_SECTION==='actions')confirmButton.focus({preventScroll:true});
}

function accountOverview(el,u){
  const cycle={no_reset:'بدون ریست',day:'روزانه',week:'هفتگی',month:'ماهانه',year:'سالانه'};
  el.className='account-detail-grid';
  el.innerHTML=`<section class="card"><h3>${ic('info')} اطلاعات اشتراک</h3><dl class="account-facts">${[
    ...(PANELS.length>1?[['سرور میزبان',esc(u.panel_name||panelLabel(u.panel_id))]]:[]),
    ...(u.customer_name?[['نام مشتری',esc(u.customer_name)]]:[]),
    ...(u.customer_phone?[['شماره تماس',`<a href="tel:${esc(u.customer_phone)}" dir="ltr" style="color:var(--ac);text-decoration:none">${esc(u.customer_phone)}</a>`]]:[]),
    ...(u.customer_telegram?[['تلگرام مشتری',`<span dir="ltr">${esc(u.customer_telegram)}</span>`]]:[]),
    ['مصرف کل از ابتدا',esc(gb(u.lifetime_used_traffic??u.used))],
    ['آخرین اتصال',esc(u.online_at?jts(Date.parse(u.online_at)/1000):'—')],
    ['ریست خودکار',esc(cycle[u.data_limit_reset_strategy]||'—')],
    ['تاریخ ساخت',esc(u.created_at?jd(u.created_at):'—')],
    ['یادداشت',esc(u.note||'—')]
  ].map(([label,value])=>`<div><dt>${label}</dt><dd>${value}</dd></div>`).join('')}</dl>
  ${can('usage')?'<button class="btn s" id="loadUserUsage">مصرف هفت روز اخیر از پنل مادر</button><div id="userUsage" aria-live="polite"></div>':''}</section>
  ${can('usage')?'<section class="card"><h3>تاریخچه فعالیت</h3><div id="tl" class="account-activity" aria-live="polite"><p class="sub">در حال بارگذاری…</p></div></section>':''}${accountGlossary()}`;
  if(!can('usage'))return;
  const history=$('#tl',el);
  api('user_events',{username:u.username,panel_id:u.panel_id}).then(j=>{
    if(!el.isConnected)return;
    history.innerHTML=j.events.map(e=>`<div><b>${esc(e.action)}</b><span class="sub">${esc(e.actor)} · ${jts(e.ts)}</span></div>`).join('')||'<p class="sub">فعالیتی ثبت نشده است.</p>';
  }).catch(e=>{if(el.isConnected)history.textContent=e.message});
  $('#loadUserUsage',el).onclick=async e=>{
    const b=e.currentTarget,box=$('#userUsage',el);b.disabled=true;box.textContent='در حال دریافت مصرف…';
    try{
      const data=await api('user_usage',{username:u.username,panel_id:u.panel_id,days:7});
      if(el.isConnected)box.innerHTML=`<p class="sub" style="margin:8px 0 4px">مجموع ۷ روز ${gb(data.total)} · زمان‌بندی پنل مادر (UTC)</p><table><tbody>${[...data.rows].reverse().map(x=>`<tr><td>${jds(x.d)}</td><td>${gb(x.bytes)}</td></tr>`).join('')}</tbody></table>`;
    }catch(err){if(el.isConnected)box.textContent=err.message}
    finally{b.disabled=false}
  };
}

function accountShare(el,u,j){
  const pQuery=u.panel_id&&PANELS.length>1?'&p='+encodeURIComponent(u.panel_id):'';
  const link=j.token?base()+'?sub='+encodeURIComponent(j.token)+pQuery:'';
  const fields=[['صفحه اختصاصی مشتری (با برند و راهنما)',link],['لینک مستقیم اشتراک برای برنامه',j.sub]].filter(([,url])=>url);
  const brandTitle=(ME?.role==='reseller'&&RB?.name)?RB.name:BRAND;
  const supTxt=(ME?.role==='reseller'&&RB?.support)?'\nپشتیبانی: '+RB.support:'';
  const deliveryMsg=j.sub?[
    'مشخصات اشتراک '+brandTitle,
    'نام کاربری: '+u.username,
    ...(PANELS.length>1?['نوع اتصال: '+(u.panel_name||panelLabel(u.panel_id))]:[]),
    'حجم اشتراک: '+(u.limit>0?gb(u.limit):'نامحدود'),
    'تاریخ انقضا: '+jd(u.expire),
    ...(link?['صفحه وضعیت و اتصال سریع:\n'+link]:[]),
    'لینک اشتراک برنامه:\n'+j.sub+supTxt
  ].join('\n'):'';

  el.innerHTML=`<section class="card account-share"><h3>${ic('link')} ارسال اشتراک به مشتری</h3>${accountHelp('لینک اشتراک چه کاری می‌کند؟','مشتری لینک یا QR را در برنامه سازگار وارد می‌کند تا کانفیگ‌های اشتراک را دریافت کند. با تعویض لینک، برای دریافت به‌روزرسانی باید نشانی تازه را داشته باشد.')}
  ${deliveryMsg?`<div style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn p" id="copyDeliveryBtn">${ic('copy')} کپی پیام تحویل (تلگرام/واتساپ)</button><button class="btn" id="dlGraphicCardBtn">${ic('dl')} دانلود کارت تصویری (PNG)</button><button class="btn" id="openRemindBtn">${ic('tg')} یادآوری تمدید</button></div><details class="more" style="margin-top:0;margin-bottom:10px"><summary>مشاهده متن پیام تحویل</summary><div class="delivery-box">${esc(deliveryMsg)}</div></details>`:''}
  ${fields.map(([label,url],i)=>`<div class="share-row"><div><strong>${label}</strong><small class="sub">${i===0&&link?'نمایش آنلاین حجم، انقضا و اتصال تک‌لمسی':'برای وارد کردن مستقیم در کلاینت V2Ray / Hiddify'}</small></div><div style="display:flex;gap:6px"><button class="btn s p" data-copy-link="${i}">${ic('copy')} کپی لینک</button><button class="btn s" data-show-link="${i}">نمایش</button></div><input hidden dir="ltr" readonly value="${esc(url)}" data-link-field="${i}" aria-label="${label}"></div>`).join('')||'<p class="sub">لینکی برای این اکانت ثبت نشده است.</p>'}
  ${j.sub?'<button class="btn" id="qrb">نمایش QR اشتراک</button><div id="qrbox" hidden></div>':''}</section>`;
  if($('#copyDeliveryBtn',el))$('#copyDeliveryBtn',el).onclick=()=>copy(deliveryMsg);
  if($('#dlGraphicCardBtn',el))$('#dlGraphicCardBtn',el).onclick=()=>downloadDeliveryCard(u,j.sub||link,brandTitle);
  if($('#openRemindBtn',el))$('#openRemindBtn',el).onclick=()=>reminderModal(u);
  el.querySelectorAll('[data-copy-link]').forEach(b=>b.onclick=()=>copy(fields[+b.dataset.copyLink][1]));
  el.querySelectorAll('[data-show-link]').forEach(b=>b.onclick=()=>{const input=$('[data-link-field="'+b.dataset.showLink+'"]',el);input.hidden=!input.hidden;if(!input.hidden){input.focus();input.select()}});
  if(j.sub)$('#qrb',el).onclick=()=>{
    const b=$('#qrbox',el);b.hidden=!b.hidden;
    if(!b.hidden&&!b.childNodes.length){
      if(window.QRCode)new QRCode(b,{text:j.sub,width:184,height:184});
      else b.textContent='ابزار QR در دسترس نیست.';
    }
  };
}

function accountDevices(el,u,j,owner,run){
  const editable=u.device_limit_editable;
  const value=u.hwid_limit==null?'پیش‌فرض پنل مادر':+u.hwid_limit===0?'بدون محدودیت اختصاصی':fn(u.hwid_limit)+' دستگاه';
  el.className='account-detail-grid';
  el.innerHTML=`<section class="card"><h3>${ic('phone')} سقف دستگاه اشتراک</h3><dl class="account-facts">
    <div><dt>سقف تنظیم‌شده</dt><dd>${value}</dd></div>
    <div><dt>تعداد ثبت‌شده</dt><dd id="deviceCount">${u.hwid_count==null?'نامشخص':fn(u.hwid_count)}</dd></div></dl>
    ${accountHelp('شناسه دستگاه (Hardware ID یا HWID) چیست؟','این شناسه را برنامه سازگار همراه درخواست اشتراک می‌فرستد. پاسارگاد با آن دستگاه‌های ثبت‌شده را از هم تشخیص می‌دهد.')}
    <p class="sub">کم کردن سقف، دستگاه‌های ثبت‌شده را پاک نمی‌کند. برای آزاد کردن ظرفیت، دستگاه‌های اضافی را در پنل مادر حذف کنید.</p>
    ${editable?`<div class="device-edit"><label for="advDevice">سقف اختصاصی جدید${owner?' (۰ = بدون محدودیت)':''}</label><div><input id="advDevice" type="number" min="${owner?0:1}" max="10000" step="1" value="${u.hwid_limit==null?'':Number(u.hwid_limit)}"><button class="btn p" id="saveDevice">ثبت سقف</button></div></div>`:''}</section>
    <section class="card"><h3>شناسه دستگاه‌های ثبت‌شده</h3><div id="deviceList" aria-live="polite"><p class="sub">در حال دریافت دستگاه‌ها…</p></div></section>`;
  if(editable)$('#saveDevice',el).onclick=run('user_edit',()=>{
    const field=$('#advDevice',el);
    if(field.value===''||!field.reportValidity())throw new Error(owner?'یک عدد صحیح بین صفر و ۱۰۰۰۰ وارد کن.':'یک عدد صحیح بین ۱ و ۱۰۰۰۰ وارد کن.');
    return {hwid_limit:field.value};
  },'سقف دستگاه ثبت شد');
  const box=$('#deviceList',el);
  api('user_devices',{username:u.username,panel_id:u.panel_id}).then(data=>{
    if(!el.isConnected)return;
    $('#deviceCount',el).textContent=fn(data.count);
    box.innerHTML=data.devices.map(x=>`<article class="registered-device">${ic('phone')}<div><strong>${esc(x.device_model||x.device_os||'مدل نامشخص')}</strong><div class="sub">${esc([x.device_os,x.os_version].filter(Boolean).join(' '))} · شناسه <bdi>${esc(x.masked_hwid||'—')}</bdi></div>
      <div class="sub">ثبت ${esc(dateFromApi(x.created_at))} · آخرین درخواست ${esc(dateFromApi(x.last_used_at))}</div></div></article>`).join('')||'<p class="sub">دستگاهی ثبت نشده است.</p>';
  }).catch(e=>{if(el.isConnected)box.textContent=e.message});
}

function accountActions(el,u,j,owner,run){
  const finite=u.limit>0&&!!u.expire;
  const editVolume=can('volume')&&!RB?.sales_hold,canRenew=(can('renew_time')||can('renew_volume'))&&!RB?.sales_hold;
  const editNote=can('note'),editStatus=can('status');
  const reset=can('reset')&&(owner||RB?.volume_mode!=='prepaid');
  el.className='account-detail-grid';
  el.innerHTML=`<div>
    ${(canRenew||editVolume)?`<section class="card"><h3>تمدید و افزایش حجم سریع</h3>
      <p class="sub">تمدید دوره همیشه ۳۰ روزه است و مصرف را صفر می‌کند. افزایش حجم، به حجم فعلی اضافه می‌کند (و اگر اکانت بدون انقضا باشد، خودکار ۳۰ روزه می‌شود).</p>
      <div class="account-ops-btns">
        ${canRenew?`<button type="button" class="btn p" id="actRenewBtn">${ic('clock')} تمدید ۳۰ روزه</button>`:''}
        ${can('renew_time')&&!RB?.sales_hold?'<button type="button" class="btn" id="actExtendBtn">افزایش زمان</button>':''}
        ${editVolume?`<button type="button" class="btn" id="actTopupBtn" >${ic('plus')} افزایش حجم</button>`:''}
      </div></section>`:''}
    <section class="card"><h3>${ic('phone')} اطلاعات تماس مشتری (برای یادآوری تمدید)</h3>
      <div class="row"><div><label for="cName">نام و نام خانوادگی</label><input id="cName" maxlength="80" value="${esc(u.customer_name||'')}" placeholder="مثلاً علی رضایی"></div>
      <div><label for="cPhone">شماره تماس / واتساپ</label><input id="cPhone" class="ltr" maxlength="24" value="${esc(u.customer_phone||'')}" placeholder="09123456789"></div></div>
      <label for="cTg">آیدی تلگرام (اختیاری)</label><input id="cTg" class="ltr" maxlength="64" value="${esc(u.customer_telegram||'')}" placeholder="@username">
      <div class="form-actions"><button type="button" class="btn p" id="svContact">ذخیره اطلاعات تماس</button>${u.customer_phone?`<a class="btn" href="tel:${esc(u.customer_phone)}">تماس مستقیم</a>`:''}</div>
    </section>
    ${editNote?`<section class="card"><h3>یادداشت اشتراک</h3><label for="en">یادداشت</label><input id="en" maxlength="500" value="${esc(u.note)}"><div class="form-actions"><button class="btn p" id="svNote">ذخیره یادداشت</button></div></section>`:''}
    ${owner?`<section class="card"><h3>تنظیمات پیشرفته مدیر</h3><button class="btn" id="advOpen">تنظیم دستی سقف حجم، تاریخ انقضا و چرخه ریست</button>
    <details class="more"><summary>تنظیمات خام و پلن بعدی</summary><pre class="raw-config ltr">${esc(JSON.stringify({panel_id:u.panel_id,group_ids:u.group_ids??[],proxy_settings:u.proxy_settings??{},next_plan:u.next_plan??null},null,2))}</pre></details><div id="advForm"></div></section>`:''}</div>
    <div>${owner?'<section class="card"><h3>تخصیص به همکار</h3><div id="assignForm"><p class="sub">در حال دریافت همکاران…</p></div></section>':''}
    <section class="card account-operations"><h3>عملیات اکانت</h3><div class="account-ops-btns">
    ${PANELS.length>1&&(owner||(can('create')&&!RB?.sales_hold&&PANELS.filter(p=>p.id!==u.panel_id&&p.can_create).length))?`<button class="btn" id="migSrvBtn">${ic('server')} انتقال به سرور دیگر</button>`:''}
    ${editStatus?`<button class="btn" id="tg" ${!owner&&!finite&&u.status==='disabled'?'disabled':''}>${u.status==='disabled'?'فعال‌سازی':'غیرفعال‌سازی'}</button>`:''}
    ${reset?`<button class="btn" id="rs" ${!owner&&!finite?'disabled':''}>ریست مصرف</button>`:''}
    ${can('revoke')?'<button class="btn" id="rv">تعویض لینک اشتراک</button>':''}
    ${can('delete')?'<button class="btn d" id="dl">حذف اکانت</button>':''}
    </div>${!editStatus&&!reset&&!can('revoke')&&!can('delete')?'<p class="sub">عملیاتی برای این حساب فعال نیست.</p>':''}
    </section></div>`;
  if($('#actRenewBtn',el))$('#actRenewBtn',el).onclick=()=>renewForm(u);
  if($('#actExtendBtn',el))$('#actExtendBtn',el).onclick=()=>extendTimeForm(u);
  if($('#actTopupBtn',el))$('#actTopupBtn',el).onclick=()=>addVolumeForm(u);
  if($('#migSrvBtn',el))$('#migSrvBtn',el).onclick=()=>migrateAccountModal(u);
  if($('#svContact',el))$('#svContact',el).onclick=guard(async e=>{
    const b=e.currentTarget;b.disabled=true;
    try{
      await api('user_contact_save',{panel_id:u.panel_id,username:u.username,customer_name:$('#cName',el).value,customer_phone:$('#cPhone',el).value,customer_telegram:$('#cTg',el).value});
      toast('اطلاعات تماس مشتری ذخیره شد');render();
    }finally{b.disabled=false}
  });
  if(editNote){
    $('#svNote',el).onclick=run('user_edit',()=>({note:$('#en',el).value}),'یادداشت ذخیره شد');
  }
  if(editStatus)$('#tg',el).onclick=run('user_edit',()=>({status:u.status==='disabled'?'active':'disabled'}),'وضعیت تغییر کرد');
  if(reset)$('#rs',el).onclick=run('user_reset',()=>({}),'مصرف ریست شد','مصرف این اکانت ریست شود؟');
  if(can('revoke'))$('#rv',el).onclick=run('user_revoke',()=>({}),'لینک جدید ساخته شد','لینک قبلی از کار می‌افتد. ادامه می‌دهی؟');
  if(can('delete'))$('#dl',el).onclick=run('user_delete',()=>({}),'اکانت حذف شد','اکانت برای همیشه حذف شود؟');
  if(!owner)return;
  const assign=$('#assignForm',el);
  api('resellers').then(({resellers})=>{
    if(!el.isConnected)return;
    assign.innerHTML=`<label for="as">همکار</label><div class="device-edit"><div><select id="as"><option value="0">بدون همکار</option>${resellers.filter(r=>!+r.archived||r.username===u.owner).map(r=>`<option value="${Number(r.id)}" ${r.username===u.owner?'selected':''}>${esc(r.name||r.username)}</option>`).join('')}</select><button class="btn" id="asb">ذخیره</button></div></div>`;
    const state={
      verified:'شناسهٔ حساب تأیید شده است.',
      changed_id:'شناسهٔ حساب در سرور تغییر کرده است. قبل از تخصیص دوباره، مالکیت حساب جدید را بررسی کنید.',
      unverified:'شناسهٔ قبلی ثبت نشده و تاریخ ساخت برای تأیید کافی نیست. پس از بررسی مالکیت، تخصیص را ذخیره کنید.',
      missing_id:'سرور شناسهٔ حساب را برنگرداند. اتصال و پاسخ API را بررسی کنید.'
    };
    if(u.reseller_id){
      const access=u.assignment_permissions?.includes('accounts')?'مجوز مشاهدهٔ اکانت‌ها فعال است.':'مجوز مشاهدهٔ اکانت‌ها برای همکار غیرفعال است.';
      assign.insertAdjacentHTML('afterbegin',`<p class="sub">${esc(u.panel_name)} · شناسهٔ ثبت‌شده ${u.stored_id?fn(u.stored_id):'ثبت نشده'} · شناسهٔ فعلی ${u.id?fn(u.id):'دریافت نشد'}<br>${state[u.assignment_status]||''}<br>${access}</p>`);
    }
    $('#asb',el).onclick=e=>{
      const choice=$('#as',el);
      const changed=u.assignment_status==='changed_id';
      const msg='تخصیص '+u.username+' روی سرور '+u.panel_name+' به '+choice.selectedOptions[0].text+' تأیید شود؟'+(changed?'\nشناسهٔ قبلی '+u.stored_id+' با شناسهٔ جدید '+u.id+' جایگزین می‌شود.':'');
      return run('user_assign',()=>({reseller_id:+choice.value,remote_id:+u.id,confirm_identity:changed}),'تخصیص ذخیره شد',msg)(e);
    };
    const partner=resellers.find(r=>+r.id===+u.reseller_id);
    if(!partner&&u.missing_topups?.length)assign.insertAdjacentHTML('beforeend','<p class="sub">برای بررسی مبلغ افزایش حجم قبلی، ابتدا همکار را انتخاب و ذخیره کنید.</p>');
    if(partner&&u.missing_topups?.length){
      const rate=unitPriceFor(u.panel_id,partner);
      assign.insertAdjacentHTML('beforeend',`<details class="more"><summary>بررسی افزایش حجم‌های بدون سند مالی</summary>
        <p class="sub">فقط اگر افزایش حجم فروش بوده و مبلغ قبلاً ثبت نشده، مبلغ ثبت‌شدهٔ سفارش یا در سوابق قدیمی تعرفهٔ فعلی را بررسی کنید. حجم دوباره اضافه نمی‌شود.</p>
        ${u.missing_topups.map((x,i)=>`<p>${jts(x.ts)} · ${gbn(x.gb)} · ${money(x.amount??Math.round(x.gb*rate))} <button class="btn s" data-book="${i}">ثبت فقط مبلغ</button></p>`).join('')}</details>`);
      assign.querySelectorAll('[data-book]').forEach(b=>{
        const item=u.missing_topups[+b.dataset.book],amount=item.amount??Math.round(item.gb*rate);
        b.onclick=run('book_missing_topup',()=>({audit_id:item.id,reseller_id:+partner.id,amount}),'مبلغ در مانده همکار ثبت شد',
          'فقط '+money(amount)+' برای '+(partner.name||partner.username)+' ثبت شود؟\n'+u.username+' · '+u.panel_name+' · '+jts(item.ts)+'\nحجم و زمان تغییر نمی‌کنند.');
      });
    }
  }).catch(e=>{if(el.isConnected)assign.textContent=e.message});
  $('#advOpen',el).onclick=()=>{
    const cycle={no_reset:'بدون ریست',day:'روزانه',week:'هفتگی',month:'ماهانه',year:'سالانه'};
    $('#advForm',el).innerHTML=`<div style="margin-top:10px">
      <label for="advGb">حجم جدید (GB · اختیاری)</label><input id="advGb" min="0" step="any" type="number" placeholder="خالی = بدون تغییر">
      <label>تاریخ انقضای جدید (شمسی)</label>
      ${jalaliPickerHtml('advDate','',u.expire||'')}
      <label for="advReset">چرخه ریست</label><select id="advReset"><option value="">حفظ مقدار فعلی</option>${Object.entries(cycle).map(([key,label])=>`<option value="${key}">${label}</option>`).join('')}</select>
      <div class="form-actions"><button class="btn p" id="advSave">ذخیره تنظیمات</button></div></div>`;
    bindJalaliPicker($('#advForm',el),'advDate');
    $('#advSave',el).onclick=run('user_edit',()=>{
      const p={};
      for(const [id,key] of [['advGb','set_gb'],['advDate','expire_date'],['advReset','reset_strategy']]){
        const field=$('#'+id,el);if(!field.reportValidity())throw new Error('مقادیر تنظیمات را بررسی کن.');
        if(field.value!=='')p[key]=field.value;
      }
      if(p.expire_date){
        const current=u.expire?dateForField(Date.parse(u.expire)/1000):'';
        const shorter=current&&p.expire_date<current;
        const msg=(shorter?'هشدار: اعتبار کوتاه می‌شود.\n':'')+'انقضای قبلی: '+jd(u.expire)+'\nانقضای جدید: '+jd(p.expire_date+'T12:00:00Z');
        if(!confirm(msg))throw new Error('تغییر تاریخ لغو شد.');
        p.confirm_shorter=!!shorter;
      }
      return p;
    },'تنظیمات ذخیره شد');
  };
}
