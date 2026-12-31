const paymentStates={pending:'در انتظار بررسی',accepted:'تأیید شده',rejected:'رد شده'};
const entryNames={create:'ساخت اشتراک',renew:'تمدید',add_gb:'افزایش حجم',replace_volume:'تمدید حجم',payment:'دریافتی یا تعدیل'};
const amountInput=(id,placeholder='')=>`<input id="${id}" class="ltr" type="number" step="1" placeholder="${placeholder}">`;
const volumeInput=id=>`<input id="${id}" class="ltr" type="number" step="any" min="0">`;

function dateForField(seconds){
  if(!seconds)return '';
  const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(seconds*1000);
  const values=Object.fromEntries(parts.map(x=>[x.type,x.value]));
  return [values.year,values.month,values.day].join('-');
}

function renewForm(account){
  const owner=ME.role==='owner';
  if(!owner&&!can('renew_time')&&!can('renew_volume'))return toast('مجوز تمدید فعال نیست','err');
  const pid=account.panel_id||DEFAULT_PANEL;
  const pTitle=account.panel_name||panelLabel(pid);
  const initGb=Math.max(10,Math.round((account.limit||0)/1073741824)||30);
  const wasUnlimitedTime=!account.expire;
  const requestId=Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');

  openM(`<form id="renewForm"><div class="panel-heading"><h3>${ic('clock')} تمدید ۳۰ روزه اشتراک</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px"><strong dir="ltr" style="font-size:16px">${esc(account.username)}</strong>${panelBadge(pid,pTitle)}<span class="fixed-30-pill">۳۰ روز اعتبار جدید</span></div>
    <label for="renewGb">حجم دوره جدید (گیگابایت)</label>
    ${volumeControlHtml('renewGb',initGb)}
    ${owner?`<details class="more"><summary>تغییر دستی تعداد روز (ویژه مدیر · پیش‌فرض ۳۰ روز)</summary><label for="renewDays">تعداد روز اعتبار جدید</label><input id="renewDays" type="number" min="1" max="3650" value="30"></details>`:''}
    <div class="live-quote-box" id="renewLiveQuote"></div>
    <p class="sub" style="margin:8px 2px 0">با ثبت تمدید، مصرف قبلی صفر می‌شود، حجم انتخابی جایگزین می‌شود و مهلت اشتراک از همین لحظه ۳۰ روز محاسبه می‌گردد${wasUnlimitedTime?' (انقضای نامحدود قبلی به ۳۰ روز تبدیل می‌شود)':''}.</p>
    ${customerPurchaseFields(account)}
    <p id="renewError" role="alert" class="form-error"></p>
    <div class="form-actions"><button class="btn p lg" style="flex:1" id="renewSubmit">ثبت تمدید ۳۰ روزه</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);

  const form=$('#renewForm'),size=$('#renewGb'),daysInp=$('#renewDays');
  const up=unitPriceFor(pid);
  const showMoney=!owner&&can('finance')&&up!=null;

  const updateQuote=()=>{
    const gbVal=Math.max(0,+size.value||0);
    const dVal=owner&&daysInp?(+daysInp.value||30):30;
    $('#renewSubmit').textContent=`ثبت تمدید (${fn(dVal)} روزه · ${gbn(gbVal)})`;
    $('#renewLiveQuote').innerHTML=`
      <div class="live-quote-row"><span>وضعیت فعلی</span><b>${account.limit?gb(account.limit):'حجم نامحدود'} · ${jd(account.expire)}</b></div>
      <div class="live-quote-row"><span>اعتبار پس از تمدید</span><span class="fixed-30-pill">${fn(dVal)} روز · ${jd(new Date(Date.now()+dVal*86400000))}</span></div>
      ${showMoney?`<div class="live-quote-row"><span>تعرفه سرور «${esc(pTitle)}»</span><b>هر گیگ ${money(up)}</b></div>
      <div class="live-quote-row total"><span>مبلغ قابل پرداخت</span><b>${money(gbVal*up)}</b></div>`:''}`;
  };

  bindVolumeControl(form,'renewGb',updateQuote);
  if(daysInp)daysInp.addEventListener('input',updateQuote);

  form.onsubmit=async e=>{
    e.preventDefault();const btn=$('#renewSubmit'),err=$('#renewError');
    err.textContent='';
    if(!(+size.value>0)){err.textContent='حجم جدید باید بیشتر از صفر باشد.';return}
    const dVal=owner&&daysInp?(+daysInp.value||30):30;
    btn.disabled=true;
    try{
      const result=await confirmSale('user_renew',{...customerPaymentValues(form),panel_id:pid,username:account.username,mode:'both',gb:+size.value,days:dVal,request_id:requestId});
      if(!result)return;
      closeM();saleFeedback(result,'تمدید ۳۰ روزه ثبت شد');render();
    }catch(error){err.textContent=error.message}
    finally{btn.disabled=false}
  };
}

function addVolumeForm(account){
  const owner=ME.role==='owner';
  if(!owner&&!can('volume'))return toast('مجوز افزایش حجم فعال نیست','err');
  const pid=account.panel_id||DEFAULT_PANEL;
  const pTitle=account.panel_name||panelLabel(pid);
  const requestId=Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
  const curGb=account.limit>0?+(account.limit/1073741824).toFixed(2):0;
  const expTs=account.expire?Date.parse(account.expire):null;
  const needsAuto30=!expTs||expTs<=Date.now();
  const up=unitPriceFor(pid);
  const showMoney=!owner&&can('finance')&&up!=null;

  openM(`<form id="topupForm"><div class="panel-heading"><h3>${ic('plus')} افزایش حجم اشتراک</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px"><strong dir="ltr" style="font-size:16px">${esc(account.username)}</strong>${panelBadge(pid,pTitle)}</div>
    ${owner?'<label for="topupPartner">ثبت مبلغ در حساب</label><select id="topupPartner" required disabled><option value="">در حال دریافت همکاران…</option></select>':''}
    <label for="topupGb">مقدار حجم اضافه‌شونده (گیگابایت)</label>
    ${volumeControlHtml('topupGb',10)}
    <div class="live-quote-box" id="topupLiveQuote"></div>
    <p class="sub" style="margin:8px 2px 0">${needsAuto30?'این اکانت تاریخ انقضای فعال نداشت؛ با ثبت افزایش حجم، مهلت آن به‌صورت خودکار روی ۳۰ روز تنظیم می‌شود.':'حجم جدید به سقف فعلی اضافه می‌شود و مصرف و تاریخ انقضای فعلی اکانت سر جای خود می‌ماند.'}</p>
    ${customerPurchaseFields(account)}
    <p id="topupError" role="alert" class="form-error"></p>
    <div class="form-actions"><button class="btn p lg" style="flex:1" id="topupSubmit">افزودن حجم</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);

  const form=$('#topupForm'),size=$('#topupGb'),partner=$('#topupPartner');
  let partners=[];
  if(owner){
    $('#topupSubmit').disabled=true;
    api('resellers').then(({resellers})=>{
      if(!form.isConnected)return;
      partners=resellers.filter(r=>+r.id===+account.reseller_id||(+r.active&&!+r.archived));
      partner.innerHTML='<option value="">انتخاب همکار</option><option value="0">حساب شخصی مدیر (بدون بدهی همکار)</option>'+
        partners.map(r=>`<option value="${+r.id}">${esc(r.name||r.username)}</option>`).join('');
      if(account.reseller_id){partner.value=String(account.reseller_id);partner.disabled=true}
      else partner.disabled=false;
      partner.onchange=updateQuote;
      $('#topupSubmit').disabled=false;
      updateQuote();
    }).catch(e=>{if(form.isConnected)$('#topupError').textContent=e.message});
  }
  const updateQuote=()=>{
    const selected=partners.find(r=>+r.id===+partner?.value);
    const rate=owner?unitPriceFor(pid,selected):up;
    const addVal=Math.max(0,+size.value||0);
    const totalGb=+(curGb+addVal).toFixed(2);
    $('#topupSubmit').textContent=`افزودن ${gbn(addVal)} به اشتراک`;
    $('#topupLiveQuote').innerHTML=`
      <div class="live-quote-row"><span>سقف حجم جدید</span><b>${curGb>0?gbn(curGb)+' + '+gbn(addVal)+' = ':''}${gbn(totalGb)}</b></div>
      <div class="live-quote-row"><span>وضعیت زمان اعتبار</span>${needsAuto30?'<span class="fixed-30-pill">تنظیم خودکار روی ۳۰ روز</span>':`<b>حفظ انقضای فعلی (${jd(account.expire)})</b>`}</div>
      ${showMoney||selected?`<div class="live-quote-row"><span>تعرفه سرور «${esc(pTitle)}»</span><b>هر گیگ ${money(rate)}</b></div>
      <div class="live-quote-row total"><span>مبلغ افزایش حجم</span><b>${money(Math.round(addVal*rate))}</b></div>`:''}`;
  };

  bindVolumeControl(form,'topupGb',updateQuote);

  form.onsubmit=async e=>{
    e.preventDefault();const btn=$('#topupSubmit'),err=$('#topupError');
    err.textContent='';
    if(owner&&(!partner.value||(!account.reseller_id&&partner.disabled))){err.textContent='همکار یا حساب شخصی مدیر را انتخاب کنید.';return}
    if(!(+size.value>0)){err.textContent='مقدار حجم باید بیشتر از صفر باشد.';return}
    btn.disabled=true;
    try{
      const result=await confirmSale('user_edit',{...customerPaymentValues(form),request_id:requestId,panel_id:pid,username:account.username,add_gb:+size.value,...(owner?{reseller_id:+partner.value}:{})});
      if(!result)return;
      closeM();saleFeedback(result,result.balance_after==null?'حجم اشتراک افزایش یافت':'افزایش حجم ثبت شد · مبلغ '+money(result.amount)+' · مانده '+money(result.balance_after));render();
    }catch(error){err.textContent=error.message}
    finally{btn.disabled=false}
  };
}

async function updateStatement(panel,r,owner){
  const outlet=$('.statement-content',panel);
  try{
    const data=await api('statement',{reseller_id:r.id});
    if(!outlet.isConnected)return;
    const rows=data.rows;
    outlet.innerHTML=`<section class="card"><div class="panel-heading"><h3>صورتحساب همکار</h3><button class="btn s" id="statementCsv">${ic('dl')} CSV</button></div>
    <div class="tw daily-table"><table><thead><tr><th>سند</th><th>تاریخ</th><th>عملیات</th><th>اکانت</th><th>حجم / مدت</th><th>تعرفه</th><th>اثر حساب</th><th>مانده قبل / بعد</th><th>پیگیری</th></tr></thead>
    <tbody>${rows.map(x=>`<tr><td>${x.src==='payment'?'دریافتی':'فروش'} #${fn(x.id)}</td><td>${jts(x.ts)}</td><td>${entryNames[x.type]||esc(x.type)}</td><td dir="ltr" style="text-align:right">${esc(x.username||'—')} ${x.panel_id?panelBadge(x.panel_id,x.panel_name):''}</td><td>${x.gb?gbn(x.gb):'—'} ${x.days?'· '+fn(x.days)+' روز':''}</td><td>${x.unit_price==null?'—':money(x.unit_price)}</td><td class="bal ${+x.amount>0?'neg':'pos'}">${money(x.amount)}</td><td>${money(x.balance_before)} ← ${money(x.balance_after)}</td><td>${esc(x.ref||'—')}
      ${x.dispute?`<p>${esc(x.dispute)}</p><p>${esc(x.reply||'در انتظار بررسی')}</p>`:''}
      ${x.src==='sale'&&(!owner&&!x.dispute||owner&&x.dispute&&!x.reply)?`<button class="btn s" data-dispute="${x.id}">${owner?'پاسخ':'اعتراض'}</button>`:''}</td></tr>`).join('')||'<tr><td colspan="9" class="empty">سندی ثبت نشده است.</td></tr>'}</tbody></table></div></section>
    <section class="card"><h3>رسیدهای واریز</h3>
    ${!owner?renderPaymentCardBox():''}
    ${!owner&&data.can_submit?`<form id="submitReceipt"><div class="row"><div><label for="receiptAmount">مبلغ واریز (تومان)</label><input id="receiptAmount" class="ltr" type="number" min="1" required></div><div><label for="receiptRef">شماره پیگیری بانکی</label><input id="receiptRef" class="ltr" required maxlength="80"></div></div><label for="receiptNote">توضیح (اختیاری)</label><input id="receiptNote" maxlength="120"><label for="receiptImage">تصویر رسید (اختیاری، حداکثر ۱ مگابایت)</label><input type="file" id="receiptImage" accept="image/jpeg,image/png,image/webp"><div class="form-actions"><button class="btn p">ارسال برای بررسی</button></div></form>`:''}
    ${!owner&&!data.can_submit?'<p class="sub">پرداخت اول را مدیر بعد از دریافت خارج از پنل ثبت می‌کند.</p>':''}
    <div class="tw"><table><thead><tr><th>شماره رسید</th><th>زمان ارسال</th><th>مبلغ</th><th>پیگیری</th><th>وضعیت</th><th>سند پرداخت</th></tr></thead><tbody>${data.receipts.map(x=>`<tr><td>#${fn(x.id)}</td><td>${jts(x.ts)}</td><td>${money(x.amount)}</td><td>${esc(x.ref)}</td><td>${paymentStates[x.status]}<div class="sub">${esc(x.review_note||'')}</div></td><td>${x.payment_id?fn(x.payment_id):'—'} ${+x.has_image?`<button class="btn s" data-receipt-image="${x.id}">تصویر</button>`:''}</td></tr>`).join('')||'<tr><td colspan="6" class="empty">رسیدی ثبت نشده است.</td></tr>'}</tbody></table></div></section>`;
    hydrateTables(outlet);
    if($('#copyBankCard',outlet))$('#copyBankCard',outlet).onclick=()=>copy(PAYMENT_CARD.number);
    $('#statementCsv',outlet).onclick=()=>csv('reseller-statement.csv',[['date','document','type','panel','account','gb','days','balance_effect','reference','note'],...rows.map(x=>[new Date(x.ts*1000).toISOString(),x.src+'-'+x.id,x.type,x.panel_name||'',x.username,x.gb,x.days,x.amount,x.ref,x.note])]);
    outlet.querySelectorAll('[data-dispute]').forEach(b=>b.onclick=guard(async()=>{
      const note=prompt(owner?'پاسخ به اعتراض':'علت اعتراض به این سند');
      if(!note?.trim())return;
      await api('sale_dispute',{id:+b.dataset.dispute,reseller_id:r.id,note});
      await updateStatement(panel,r,owner);
    }));
    outlet.querySelectorAll('[data-receipt-image]').forEach(b=>b.onclick=()=>{
      openM(`<div class="panel-heading"><h3>تصویر رسید</h3><button class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div><div id="receiptPreview"></div>`);
      showReceiptImage(+b.dataset.receiptImage,$('#receiptPreview'));
    });
    const form=$('#submitReceipt',outlet);
    if(form)form.onsubmit=guard(async e=>{
      e.preventDefault();
      const btn=form.querySelector('button');btn.disabled=true;
      try{
        const file=$('#receiptImage',outlet).files[0];
        const image=file?await readReceiptImage(file):null;
        await api('receipt_submit',{amount:$('#receiptAmount',outlet).value,ref:$('#receiptRef',outlet).value,note:$('#receiptNote',outlet).value,image});toast('رسید در انتظار بررسی است');if(outlet.isConnected)updateStatement(panel,r,owner)}
      finally{btn.disabled=false}
    });
  }catch(e){if(outlet.isConnected)outlet.textContent=e.message}
}

async function vFollowup(){
  setTop('');const view=$('#view');view.innerHTML=sk(3);
  const data=await api('followup',{panel_id:ACTIVE_PANEL});if(!view.isConnected)return;
  const groups=[['exp3','تا ۳ روز'],['exp7','۴ تا ۷ روز'],['expired','منقضی'],['near','نزدیک اتمام حجم'],['limited','اتمام حجم'],['due','موعد تسویه']];
  view.innerHTML=`${renderWarnings(data.panel_warnings)}<div class="followup-strip">${groups.map(([key,label])=>`<button type="button" class="signal" data-queue="${key}"><span>${label}</span><b>${fn((key==='due'?data.due:data.accounts[key]||[]).length)}</b></button>`).join('')}</div><div class="card" id="queueContent"></div>`;
  const show=(key)=>{
    const label=groups.find(x=>x[0]===key)[1],el=$('#queueContent',view);
    view.querySelectorAll('[data-queue]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.queue===key));
    if(key==='due'){
      el.innerHTML=`<h3>${label}</h3><div class="tw"><table><thead><tr><th>همکار</th><th>موعد</th><th>وضعیت</th><th>بدهی کل</th><th>عملیات</th></tr></thead><tbody>${data.due.map(x=>`<tr><td>${esc(x.name||x.username)}</td><td>${jd(new Date(x.due_at*1000).toISOString())}</td><td>${x.due_at*1000<=Date.now()?'معوق‌شده':x.due_at*1000-Date.now()<=3*86400000?'تا ۳ روز':'۴ تا ۷ روز'}</td><td class="bal neg">${money(x.balance)}</td><td><button class="btn s" data-partner="${x.id}">صورتحساب</button></td></tr>`).join('')||'<tr><td colspan="5" class="empty">بدهی سررسیدشده یا نزدیک سررسید وجود ندارد.</td></tr>'}</tbody></table></div>`;
      hydrateTables(el);
      el.querySelectorAll('[data-partner]').forEach(b=>b.onclick=()=>{DET=+b.dataset.partner;DETAIL_TAB='finance';PAGE='detail';render()});
      return;
    }
    const rows=data.accounts[key]||[];
    el.innerHTML=`<h3>${label}</h3><div class="tw"><table><thead><tr><th>اکانت و مشتری</th>${PANELS.length>1?'<th>سرور</th>':''}<th>همکار</th><th>انقضا</th><th>مصرف</th><th>عملیات</th></tr></thead><tbody>${rows.map((x,i)=>`<tr><td><strong dir="ltr">${esc(x.username)}</strong>${x.customer_name||x.customer_phone?`<div class="sub">${esc(x.customer_name||'')}${x.customer_name&&x.customer_phone?' · ':''}<bdi dir="ltr">${esc(x.customer_phone||'')}</bdi></div>`:''}</td>${PANELS.length>1?`<td>${panelBadge(x.panel_id,x.panel_name)}</td>`:''}<td>${esc(x.owner||'—')}</td><td>${jd(x.expire)}</td><td>${gb(x.used)} / ${x.limit?gb(x.limit):'نامحدود'}</td><td><button class="btn s" data-open-row="${i}">مدیریت</button> <button class="btn s" data-rem-row="${i}">${ic('tg')} یادآوری</button> ${(can('renew_time')||can('renew_volume'))?`<button class="btn s p" data-renew-row="${i}">تمدید</button>`:''}</td></tr>`).join('')||`<tr><td colspan="${PANELS.length>1?6:5}" class="empty">اکانتی در این گروه نیست.</td></tr>`}</tbody></table></div>`;
    hydrateTables(el);
    el.querySelectorAll('[data-open-row]').forEach(b=>{const row=rows[+b.dataset.openRow];b.onclick=()=>showAccount(row.username,row.panel_id)});
    el.querySelectorAll('[data-rem-row]').forEach(b=>b.onclick=()=>reminderModal(rows[+b.dataset.remRow]));
    el.querySelectorAll('[data-renew-row]').forEach(b=>b.onclick=()=>renewForm(rows[+b.dataset.renewRow]));
  };
  view.querySelectorAll('[data-queue]').forEach(b=>b.onclick=()=>show(b.dataset.queue));show('exp3');
}

async function vPlans(){
  setTop('');const view=$('#view');view.innerHTML=sk(2);
  const [p,g]=await Promise.all([api('plan_list',{panel_id:ACTIVE_PANEL}),api('groups',{panel_id:'all'})]);if(!view.isConnected)return;
  const byPanel=g.by_panel||{},allGroups=g.groups||[],plans=p.plans||[];
  const groupTitle=(pid,gid)=>(byPanel[pid]||allGroups).find(x=>+x.id===+gid&&(!x.panel_id||x.panel_id===pid))?.name||'گروه #'+fn(gid);

  const edit=x=>{
    const defPid=ACTIVE_PANEL!=='all'?ACTIVE_PANEL:DEFAULT_PANEL;
    const plan=x||{id:0,panel_id:defPid,name:'',gb:10,days:30,group_id:0,published:0};
    let curPid=plan.panel_id||defPid;
    openM(`<form id="planForm"><div class="panel-heading"><h3>${x?'ویرایش پلن':'پلن جدید'}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    ${PANELS.length>1?`<label for="planPanel">سرور مقصد</label><select id="planPanel">${PANELS.map(s=>`<option value="${esc(s.id)}" ${s.id===curPid?'selected':''}>${esc(s.name)}</option>`).join('')}</select>`:''}
    <label for="planName">نام پلن</label><input id="planName" value="${esc(plan.name)}" required maxlength="80" placeholder="مثلاً ۳۰ گیگ یک‌ماهه">
    <div class="row"><div><label for="planGb">حجم (GB)</label><input id="planGb" type="number" min="0" step="any" value="${+plan.gb}" required></div><div><label for="planDays">مدت (روز)</label><input id="planDays" type="number" min="1" max="3650" value="${+plan.days}" required></div></div>
    <label for="planGroup">گروه سرور</label><select id="planGroup" required></select>
    <label class="check-inline" style="margin-top:10px"><input id="planOpen" type="checkbox" ${+plan.published?'checked':''}> انتشار برای همکاران دارای مجوز این گروه</label>
    <div class="form-actions"><button class="btn p">ذخیره پلن</button>${x?`<button type="button" class="btn d" id="delPlanBtn">حذف پلن</button>`:''}<button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);

    const fillGroups=()=>{
      const list=byPanel[curPid]||[];
      $('#planGroup').innerHTML=`<option value="">گروه را انتخاب کن</option>`+list.map(g=>`<option value="${+g.id}" ${+g.id===+plan.group_id&&curPid===plan.panel_id?'selected':''}>${esc(g.name)}</option>`).join('');
      if(list.length===1&&!$('#planGroup').value)$('#planGroup').value=String(list[0].id);
    };
    fillGroups();
    if($('#planPanel'))$('#planPanel').onchange=e=>{curPid=e.target.value;fillGroups()};
    if($('#delPlanBtn'))$('#delPlanBtn').onclick=guard(async()=>{if(!confirm('این پلن حذف شود؟'))return;await api('plan_delete',{id:plan.id});closeM();toast('پلن حذف شد');render()});
    const f=$('#planForm');f.onsubmit=guard(async e=>{e.preventDefault();const b=f.querySelector('button.p');b.disabled=true;
      try{await api('plan_save',{id:plan.id,panel_id:curPid,name:$('#planName').value,gb:$('#planGb').value,days:$('#planDays').value,group_id:$('#planGroup').value,published:$('#planOpen').checked});closeM();toast('پلن ذخیره شد');render()}
      finally{b.disabled=false}});
  };

  setTop('<button class="btn p" id="newPlan">'+ic('plus')+' پلن جدید</button>');$('#newPlan').onclick=()=>edit();
  view.innerHTML=`<section class="card"><h3>پلن‌های فروش آماده</h3><p class="sub">هر پلن به گروه مشخصی در سرور مربوطه متصل است و فقط برای همکاران مجاز همان سرور نمایش داده می‌شود.</p><div class="tw"><table><thead><tr><th>نام پلن</th>${PANELS.length>1?'<th>سرور</th>':''}<th>حجم</th><th>مدت</th><th>گروه</th><th>دسترسی</th><th>عملیات</th></tr></thead><tbody>${plans.map((x,i)=>`<tr><td><strong>${esc(x.name)}</strong></td>${PANELS.length>1?`<td>${panelBadge(x.panel_id,x.panel_name)}</td>`:''}<td>${gbn(x.gb)}</td><td>${fn(x.days)} روز</td><td><span class="tag">${esc(groupTitle(x.panel_id,x.group_id))}</span></td><td>${+x.published?'<span class="badge active">منتشرشده</span>':'<span class="badge">فقط مدیر</span>'}</td><td><button class="btn s" data-plan="${i}">ویرایش</button></td></tr>`).join('')||`<tr><td colspan="${PANELS.length>1?7:6}" class="empty">پلنی ثبت نشده است.</td></tr>`}</tbody></table></div></section>`;
  hydrateTables(view);
  view.querySelectorAll('[data-plan]').forEach(b=>b.onclick=()=>edit(plans[+b.dataset.plan]));
}

async function vReceiptInbox(){
  setTop('');const view=$('#view');view.innerHTML=sk(2);
  const r=await api('receipt_inbox');if(!view.isConnected)return;
  view.innerHTML=`<section class="card"><h3>رسیدهای در انتظار تأیید</h3><div class="tw"><table><thead><tr><th>همکار</th><th>مبلغ</th><th>پیگیری</th><th>زمان</th><th>توضیح</th><th>عملیات</th></tr></thead><tbody>${r.rows.map((x,i)=>`<tr><td><strong>${esc(x.name||x.username)}</strong></td><td>${money(x.amount)}</td><td>${esc(x.ref)}</td><td>${jts(x.ts)}</td><td>${esc(x.note||'—')}</td><td><button class="btn s p" data-receipt="${i}">بررسی</button></td></tr>`).join('')||'<tr><td colspan="6" class="empty">رسیدی در انتظار بررسی نیست.</td></tr>'}</tbody></table></div></section>`;
  hydrateTables(view);
  view.querySelectorAll('[data-receipt]').forEach(b=>b.onclick=()=>{
    const x=r.rows[+b.dataset.receipt];
    openM(`<form id="reviewReceipt"><div class="panel-heading"><h3>بررسی رسید #${fn(x.id)}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div><p>${money(x.amount)} · <bdi>${esc(x.ref)}</bdi></p>
    ${+x.has_image?'<button class="btn s" id="reviewImage" type="button">مشاهده تصویر رسید</button><div id="receiptPreview"></div>':''}
    <label for="receiptDecision">نتیجه</label><select id="receiptDecision"><option value="accepted">تأیید و ثبت دریافتی</option><option value="rejected">رد رسید</option></select>
    <label for="reviewGb">حجم خریداری‌شده پیش‌خرید (اختیاری)</label>${volumeInput('reviewGb')}<label for="reviewNote">توضیح (برای رد الزامی)</label><input id="reviewNote" maxlength="120"><div class="form-actions"><button class="btn p">ثبت نتیجه</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
    const photo=$('#reviewImage');if(photo)photo.onclick=()=>showReceiptImage(x.id,$('#receiptPreview'));
    const form=$('#reviewReceipt');form.onsubmit=guard(async e=>{
      e.preventDefault();const btn=form.querySelector('button.p');btn.disabled=true;
      try{await api('receipt_review',{id:x.id,decision:$('#receiptDecision').value,gb:$('#reviewGb').value||0,note:$('#reviewNote').value});closeM();toast('نتیجه ثبت شد');render()}
      finally{btn.disabled=false}
    });
  });
}

function requestReview(x,i){
  const labels={user_create:'ساخت اشتراک',user_trial_create:'ساخت تست',user_edit:'ویرایش اشتراک',user_renew:'تمدید',user_reset:'ریست مصرف',user_delete:'حذف',user_migrate:'انتقال',service_hold:'توقف',service_release:'فعال‌سازی'};
  const states={not_applied:'اعمال نشده',partial:'بخشی اعمال شده',unknown:'نامشخص',billing:'مغایرت مالی',legacy:'سابقهٔ قدیمی',review:'نیازمند بررسی'};
  const names={data_limit:'حجم',expire:'انقضا',status:'وضعیت',used_traffic:'مصرف'};
  const display=(key,value)=>{
    if(key==='expire')return value?jts(value):'بدون انقضا';
    if(value==null)return '—';
    if(key==='status')return esc(SL[value]||({deleted:'حذف شده'}[value])||value);
    return value===0?'۰ گیگ':gb(value);
  };
  return `<section class="card">
    <div class="panel-heading"><h3>${states[x.result]} · ${labels[x.action]} #${fn(x.id)}</h3><span class="sub">${jts(x.ts)}</span></div>
    <p><bdi>${esc(x.target)}</bdi> · ${esc(panelLabel(x.panel_id))}${x.destination?' ← '+esc(panelLabel(x.destination))+' · '+esc(x.new_name):''}</p>
    ${x.fields.length||x.amount>0?`<div class="tw"><table><thead><tr><th>مورد</th><th>قبل</th><th>درخواست</th><th>سرور</th></tr></thead><tbody>
      ${x.fields.map(f=>`<tr><td>${names[f.key]}${f.destination?' مقصد':''}</td><td>${display(f.key,f.before)}</td>
      <td>${display(f.key,f.requested)}</td><td class="${f.match?'bal pos':'bal neg'}">${f.missing&&f.key!=='status'?'حساب موجود نیست':f.known?display(f.key,f.actual):'نامشخص'}</td></tr>`).join('')}
      ${x.amount>0?`<tr><td>مبلغ</td><td>—</td><td>${money(x.amount)}</td><td>${x.booked==null?'ثبت نشده':money(x.booked)}</td></tr>`:''}</tbody></table></div>`:''}
    ${x.result==='legacy'?'<p class="sub">مقدار درخواست اصلی در این نسخه ذخیره نشده است.</p>':''}
    ${x.superseded?'<p class="sub">بعضی مقادیر با درخواست‌های جدیدتر جایگزین شده‌اند.</p>':''}
    ${x.detail?`<p class="sub">${esc(x.detail)}</p>`:''}
    <div class="form-actions">
    ${x.can_book?`<button type="button" class="btn p" data-review="audit_book" data-index="${i}">ثبت فقط مبلغ</button>`:''}
    ${x.can_retry?`<button type="button" class="btn p" data-review="retry_topup" data-index="${i}">ارسال دوبارهٔ افزایش حجم</button>`:''}
    <button type="button" class="btn s" data-review="audit_ack" data-index="${i}">بستن بررسی</button>
    </div></section>`;
}

async function vSync(){
  setTop('<button class="btn s" id="syncRefresh">بررسی دوبارهٔ همهٔ سرورها</button>');
  $('#syncRefresh').onclick=guard(vSync);
  const view=$('#view');view.innerHTML=sk(2);
  const r=await api('sync_issues',{panel_id:'all'});if(!view.isConnected)return;
  const volume=b=>b==null?'—':gb(b);
  const date=t=>t?jts(t):'—';
  view.innerHTML=`${renderWarnings(r.panel_warnings)}
  <section class="card"><h3>درخواست‌های نیازمند بررسی · ${fn(r.reviews.length)}</h3>
    <p class="sub">همهٔ سرورها · ${jts(Math.floor(Date.now()/1000))} · مبلغ از صورت‌حساب لینکدیسک خوانده می‌شود.</p>
    ${r.reviews.length?'':'<p>درخواست نیازمند بررسی پیدا نشد.</p>'}</section>
  ${r.reviews.map(requestReview).join('')}
  <section class="card"><h3>تمدیدهای نیازمند بررسی</h3><div class="tw"><table><thead><tr><th>اکانت</th>${PANELS.length>1?'<th>سرور</th>':''}<th>علت</th><th>حجم هدف / فعلی</th><th>انقضای هدف / فعلی</th><th>مصرف فعلی</th><th>عملیات</th></tr></thead><tbody>
  ${r.renewals.map((x,i)=>`<tr><td dir="ltr" style="text-align:right"><strong>${esc(x.username)}</strong></td>${PANELS.length>1?`<td>${panelBadge(x.panel_id,x.panel_name)}</td>`:''}<td>${esc(x.reason||x.state)}</td><td>${volume(x.target_limit)} / ${volume(x.remote_limit)}</td><td>${date(x.target_expire)} / ${date(x.remote_expire)}</td><td>${volume(x.remote_used)}</td><td><button class="btn s p" data-sync-row="${i}">رسیدگی</button></td></tr>`).join('')||`<tr><td colspan="${PANELS.length>1?7:6}" class="empty">تمدید نیازمند بررسی وجود ندارد.</td></tr>`}</tbody></table></div></section>
  <section class="card"><h3>مغایرت اکانت‌ها با پنل مادر</h3><div class="tw"><table><thead><tr><th>اکانت</th>${PANELS.length>1?'<th>سرور</th>':''}<th>همکار</th><th>حجم ثبت محلی</th><th>وضعیت پنل مادر</th></tr></thead><tbody>${r.issues.map(x=>`<tr><td dir="ltr" style="text-align:right"><strong>${esc(x.username)}</strong></td>${PANELS.length>1?`<td>${panelBadge(x.panel_id,x.panel_name)}</td>`:''}<td>${esc(x.reseller)}</td><td>${gbn(x.gb)}</td><td>${x.kind==='missing'?'در پنل مادر پیدا نشد':x.kind==='identity'?(assignmentReasons[x.assignment_status]||'تخصیص نیازمند بررسی است.'):gbn(x.remote_gb)}</td></tr>`).join('')||`<tr><td colspan="${PANELS.length>1?5:4}" class="empty">مغایرتی پیدا نشد.</td></tr>`}</tbody></table></div></section>`;
  hydrateTables(view);
  view.querySelectorAll('[data-review]').forEach(b=>b.onclick=guard(async()=>{
    const x=r.reviews[+b.dataset.index],action=b.dataset.review;
    const msg=action==='audit_ack'?'فقط بررسی بسته شود؟ هیچ تغییری در حساب اعمال نمی‌شود.':
      (action==='audit_book'?'فقط مبلغ ثبت شود؟':'درخواست افزایش حجم دوباره ارسال شود؟')+'\\n'+x.target+' · '+panelLabel(x.panel_id)+' · '+money(x.amount);
    if(!confirm(msg))return;
    b.disabled=true;
    try{
      await api(action,{id:x.id,amount:x.amount});
      toast('رسیدگی ثبت شد');
      await vSync();
    }finally{b.disabled=false}
  }));
  view.querySelectorAll('[data-sync-row]').forEach(b=>b.onclick=()=>{
    const x=r.renewals[+b.dataset.syncRow];
    openM(`<form id="syncForm"><div class="panel-heading"><h3>رسیدگی به تمدید</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div><p>وضعیت اشتراک <b dir="ltr">${esc(x.username)}</b> را در «${esc(x.panel_name||panelLabel(x.panel_id))}» بررسی کن.</p><label for="syncDecision">نتیجه</label><select id="syncDecision"><option value="book">ثبت سند پس از تأیید نتیجه</option><option value="dismiss">بستن بررسی بدون ثبت سند</option></select><label class="check-inline" style="margin-top:10px"><input type="checkbox" required> مقادیر فعلی را با درخواست مقایسه کردم.</label><div class="form-actions"><button class="btn p">ثبت نتیجه</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
    const f=$('#syncForm');f.onsubmit=guard(async e=>{e.preventDefault();const b=f.querySelector('button.p');b.disabled=true;try{await api('sync_resolve',{id:x.id,resolution:$('#syncDecision').value});closeM();toast('نتیجه ثبت شد');render()}finally{b.disabled=false}});
  });
}

function readReceiptImage(file){
  if(file.size>1048576)throw new Error('حجم تصویر رسید حداکثر ۱ مگابایت است.');
  return new Promise((resolve,reject)=>{
    const reader=new FileReader();
    reader.onload=()=>resolve(String(reader.result).split(',',2)[1]);
    reader.onerror=()=>reject(new Error('خواندن تصویر رسید ممکن نشد.'));
    reader.readAsDataURL(file);
  });
}

async function showReceiptImage(id,container){
  container.textContent='در حال بارگذاری تصویر…';
  try{
    const img=await api('receipt_image',{id});
    const image=document.createElement('img');
    image.className='receipt-image';image.alt='تصویر رسید پرداخت';
    image.src='data:'+img.mime+';base64,'+img.image;
    container.replaceChildren(image);
  }catch(e){container.textContent=e.message}
}

function extendTimeForm(account){
  const start=Math.max(Date.now(),Date.parse(account.expire)||0);
  openM(`<form id="extendForm"><div class="panel-heading"><h3>افزایش زمان اشتراک</h3>
    <button class="btn s" type="button" onclick="closeM()">بستن</button></div>
    <b dir="ltr">${esc(account.username)}</b> ${panelBadge(account.panel_id,account.panel_name)}
    <p class="sub">از پایان اعتبار فعلی یا امروز برای حساب منقضی و بدون تاریخ. حجم و مصرف حفظ می‌شوند.</p>
    <label>تاریخ انقضای جدید</label>
    ${jalaliPickerHtml('extendUntil',dateForField((start+30*86400000)/1000),new Date(start).toISOString())}
    <p id="extendResult"></p><p id="extendError" role="alert" class="form-error"></p>
    <button class="btn p" id="extendSubmit">بررسی و ثبت افزایش زمان</button></form>`);
  const form=$('#extendForm'),button=$('#extendSubmit');
  const baseDay=dateForField(start/1000);
  const show=date=>{
    const days=(Date.parse(date)-Date.parse(baseDay))/86400000;
    button.disabled=!(days>0&&days<=3650);
    $('#extendResult').textContent=button.disabled?'تاریخی پس از اعتبار فعلی انتخاب کنید.':
      'افزایش '+fn(days)+' روز · انقضا به وقت تهران: '+jts(Math.floor(start/1000)+days*86400);
  };
  bindJalaliPicker(form,'extendUntil',show);
  $('[data-jadd="30"]',form).classList.add('on');
  show($('#extendUntil').value);
  form.onsubmit=async e=>{
    e.preventDefault();button.disabled=true;
    try{
      const result=await confirmSale('user_edit',{panel_id:account.panel_id,username:account.username,extend_until:$("#extendUntil").value});
      if(result){closeM();saleFeedback(result,'زمان اشتراک افزایش یافت');render()}
    }catch(error){$('#extendError').textContent=error.message}
    finally{button.disabled=false}
  };
}
