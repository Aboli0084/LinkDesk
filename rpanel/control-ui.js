const saleActionLabels={user_create:'ساخت اشتراک',user_edit:'افزایش حجم یا مدت',user_renew:'تمدید'};
const approvalLabels={pending:'در انتظار بررسی',approved:'تأیید شده · آماده اجرا',running:'در حال اجرا',review:'نیازمند بررسی',done:'انجام شده',rejected:'رد شده',closed:'بررسی بسته شد',expired:'مهلت اجرا تمام شده'};
const controlNames={...saleActionLabels,reseller_save:'ویرایش همکار',reseller_delete:'بایگانی همکار',user_assign:'تخصیص به همکار',service_hold:'تعلیق سرویس',service_release:'رفع تعلیق',control_save:'سیاست همکار',control_switch:'وضعیت همکاری',user_reset:'ریست مصرف',user_revoke:'تعویض لینک',user_delete:'حذف اکانت',approval_review:'بررسی درخواست'};
const policyFields={panel_id:'سرور',panel_groups:'گروه‌های سرورها',panel_prices:'تعرفه هر سرور',data_limit:'سقف حجم',used_traffic:'مصرف',expire:'انقضا',status:'وضعیت',id:'شناسه پایدار',reseller_id:'شناسه همکار',due_at:'موعد تسویه',group_ids:'گروه‌ها',hwid_limit:'سقف دستگاه',sales_hold:'توقف فروش',active:'ورود فعال',order_gb_cap:'سقف حجم سفارش',debt_cap:'سقف بدهی',published_plans_only:'ساخت از پلن منتشرشده',max_gb:'سقف مجموع حجم',price_gb:'قیمت هر گیگ',volume_mode:'روش تسویه',permissions:'مجوزها',request_id:'درخواست'};

async function confirmSale(action,payload){
  const {quote,already_executed}=await api('sale_quote',{operation:action,payload});
  if(already_executed)return {already_executed};
  const confirmation=[
    saleActionLabels[action]+' · '+quote.username,
    ...(quote.panel_name?['سرور: '+quote.panel_name]:[]),
    ...(action==='user_edit'&&ME.role==='owner'&&quote.gb>0?['حساب مالی: '+(quote.reseller_name||'شخصی مدیر، بدون ثبت بدهی همکار')]:[]),
    ...(action==='user_edit'&&quote.gb===0?['افزایش مدت: '+fn(quote.intent.days)+' روز، بدون تغییر حجم یا مصرف']:['حجم سفارش: '+gbn(quote.gb)]),
    ...(quote.unit_price!=null&&quote.gb>0&&(ME?.role==='reseller'||quote.reseller_name)?['تعرفه هر گیگ ('+(quote.panel_name||'سرور')+'): '+money(quote.unit_price)]:[]),
    ...(action==='user_create'&&quote.intent.customer_sale?[
      'فروش به مشتری: '+money(quote.intent.customer_sale.price)+' · '+(quote.intent.customer_sale.paid?'پرداخت شده':'پرداخت نشده')
    ]:[]),
    (action==='user_create'?'مبلغ سفارش همکار: ':'مبلغ کل سفارش: ')+money(quote.amount),
    ...(quote.hwid_limit==null?[]:['سقف دستگاه: '+(quote.hwid_limit===0?'بدون سقف اختصاصی':fn(quote.hwid_limit))]),
    ...(quote.intent?.prior_volume!=null?['حجم قبلی: '+gb(quote.intent.prior_volume)+' · حجم جدید: '+gb(action==='user_edit'?quote.intent.prior_volume+quote.gb*1073741824:quote.gb*1073741824)]:[]),
    ...(quote.intent?.prior_expire?['انقضای قبلی: '+jts(quote.intent.prior_expire)]:[]),
    ...(quote.expire?['انقضای جدید: '+jts(quote.expire)]:[]),
    ...(quote.intent?.prior_expire>quote.expire?['هشدار: اعتبار اشتراک کوتاه‌تر می‌شود.']:[]),
    ...(quote.balance_after==null?[]:['ماندهٔ قبلی: '+money(quote.balance_after-quote.amount)]),
    ...(quote.balance_after==null?[]:[quote.balance_after>0?'بدهی پس از سفارش: '+money(quote.balance_after):'اعتبار ریالی پس از سفارش: '+money(-quote.balance_after)]),
    ...(quote.credit_after==null?[]:['مانده حجم پیش‌خرید پس از سفارش: '+gb(quote.credit_after)]),
    ...(quote.requires_approval?['این سفارش برای تأیید مدیر ثبت می‌شود:',...quote.reasons]:[])
  ].join('\n');
  if(!confirm(confirmation))return null;
  return api(action,{...payload,quote_version:quote.version});
}
function saleFeedback(result,message){
  if(result.warning)toast(result.warning,'err');
  else if(result.pending)toast('درخواست شماره '+fn(result.approval_id)+' برای مدیر ثبت شد');
  else toast(message);
}

async function vApprovals(){
  setTop('');const view=$('#view');view.innerHTML=sk(2);
  const owner=ME.role==='owner';
  const show=async offset=>{
    const data=await api('approval_list',{offset,panel_id:ACTIVE_PANEL});if(!view.isConnected)return;
    view.innerHTML=`<section class="card"><h3>${owner?'صف تأیید سفارش‌های همکاران':'درخواست‌های فروش من'}</h3>
      <p class="sub">${owner?'پس از تأیید، اجرای سفارش در اختیار همان همکار است.':'سفارش تأییدشده را از همین‌جا اجرا کن. مهلت اجرا ۲۴ ساعت پس از تأیید است.'}</p>
      <div class="tw"><table><thead><tr><th>درخواست</th>${owner?'<th>همکار</th>':''}<th>اکانت</th>${PANELS.length>1?'<th>سرور</th>':''}<th>عملیات</th><th>مبلغ / حجم</th><th>وضعیت</th><th>اقدام</th></tr></thead><tbody>
        ${data.rows.map((x,i)=>`<tr><td>#${fn(x.id)}<div class="sub">${jts(x.ts)}</div></td>${owner?`<td>${esc(x.name||x.reseller)}</td>`:''}<td dir="ltr" style="text-align:right"><strong>${esc(x.username)}</strong></td>
        ${PANELS.length>1?`<td>${panelBadge(x.panel_id,x.panel_name)}</td>`:''}
        <td>${saleActionLabels[x.action]||esc(x.action)}<div class="sub">${esc((x.quote.reasons||[]).join(' · '))}</div></td>
        <td>${money(x.quote.amount)} · ${gbn(x.quote.gb)}</td><td>${approvalLabels[x.status]||esc(x.status)}${x.note?`<div class="sub">${esc(x.note)}</div>`:''}</td>
        <td>${owner&&['pending','approved','review','running'].includes(x.status)?`<button class="btn s" data-review-sale="${i}">بررسی</button>`:!owner&&x.status==='approved'?`<button class="btn p s" data-run-sale="${i}">اجرای سفارش</button>`:'—'}</td></tr>`).join('')||`<tr><td colspan="${(owner?7:6)+(PANELS.length>1?1:0)}" class="empty">درخواستی ثبت نشده است.</td></tr>`}
      </tbody></table></div>${offset||data.more?`<div class="account-mini-pager"><button id="salePrev" class="btn s" ${offset?'':'disabled'}>قبلی</button><button id="saleNext" class="btn s" ${data.more?'':'disabled'}>بعدی</button></div>`:''}</section>`;
    hydrateTables(view);
    if($('#salePrev',view))$('#salePrev',view).onclick=guard(()=>show(Math.max(0,offset-50)));
    if($('#saleNext',view))$('#saleNext',view).onclick=guard(()=>show(offset+50));
    view.querySelectorAll('[data-review-sale]').forEach(b=>b.onclick=()=>reviewSale(data.rows[+b.dataset.reviewSale],()=>show(offset)));
    view.querySelectorAll('[data-run-sale]').forEach(b=>b.onclick=guard(async()=>{
      const row=data.rows[+b.dataset.runSale];
      if(!confirm('سفارش تأییدشده برای '+row.username+' به مبلغ '+money(row.quote.amount)+' اجرا شود؟'))return;
      b.disabled=true;
      try{const result=await api('approval_execute',{id:row.id});saleFeedback(result,'سفارش انجام شد');await show(offset)}
      finally{b.disabled=false}
    }));
  };
  await show(0);
}
function reviewSale(x,refresh){
  const open=x.status==='pending',approved=x.status==='approved';
  const decisions=open?'<option value="approved">تأیید درخواست</option><option value="rejected">رد درخواست</option>'
    :approved?'<option value="rejected">لغو تأیید</option>':'<option value="closed">بستن بررسی</option>';
  openM(`<form id="reviewSale"><div class="panel-heading"><h3>بررسی درخواست #${fn(x.id)}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <p>${esc(x.username)} ${panelBadge(x.panel_id,x.panel_name)} · ${money(x.quote.amount)} · ${gbn(x.quote.gb)}</p>
    <p class="sub">${esc((x.quote.reasons||[]).join(' · '))}</p>
    ${!open&&!approved?'<p class="sub">نتیجه عملیات را در گزارش و پنل مادر بررسی کن.</p>':''}
    <label for="saleDecision">تصمیم</label><select id="saleDecision">${decisions}</select>
    <label for="saleNote">توضیح (برای رد یا بستن الزامی)</label><input id="saleNote" maxlength="240">
    <div class="form-actions"><button class="btn p">ثبت تصمیم</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  const f=$('#reviewSale');
  f.onsubmit=guard(async e=>{e.preventDefault();const b=f.querySelector('button.p');b.disabled=true;
    try{await api('approval_review',{id:x.id,decision:$('#saleDecision').value,note:$('#saleNote').value});closeM();toast('تصمیم ثبت شد');await refresh()}
    finally{b.disabled=false}});
}

async function vControls(panel,id){
  panel.innerHTML=sk(2);
  try{
    const info=await api('control_settings',{reseller_id:id});if(!panel.isConnected||DETAIL_TAB!=='control')return;
    const p=info.policy;
    panel.innerHTML=`<div class="account-detail-grid">
      <section class="card"><h3>سیاست فروش و مجوزها</h3><form id="partnerPolicy">
        <div class="row"><div><label for="orderGbCap">سقف حجم هر سفارش (GB)</label><input id="orderGbCap" type="number" min="0" step="any" value="${p.order_gb_cap||''}" placeholder="خالی = بدون سقف"></div>
        <div><label for="debtCap">سقف بدهی (تومان)</label><input id="debtCap" type="number" min="0" step="1" value="${p.debt_cap??''}" placeholder="خالی = بدون سقف"></div></div>
        <p class="sub">عبور از این دو سقف، سفارش را به صف تأیید می‌فرستد. برای سقف بدهی، صفر یعنی فروش با بدهی تازه نیاز به تأیید دارد.</p>
        <label class="check-inline"><input id="onlyPublished" type="checkbox" ${+p.published_plans_only?'checked':''}> ساخت اشتراک فقط از پلن‌های منتشرشده</label>
        <div class="control-permissions">${Object.entries(permissionLabels).map(([key,label])=>`<label class="check-inline"><input type="checkbox" name="permission" value="${key}" ${p.permissions.includes(key)?'checked':''}>${label}</label>`).join('')}</div>
        <div class="form-actions"><button class="btn p">ذخیره سیاست</button></div></form></section>
      <div><section class="card"><h3>وضعیت همکاری</h3><p class="sub">توقف فروش، ورود، مشاهده اطلاعات و ثبت رسید را حفظ می‌کند. وضعیت اشتراک‌های مشتری تغییر نمی‌کند.</p>
       <div class="form-actions"><button class="btn" id="controlSale">${+p.sales_hold?'باز کردن فروش':'توقف فروش'}</button><button class="btn" id="controlLogin">${+p.active?'بستن ورود':'باز کردن ورود'}</button></div></section>
      <section class="card"><h3>تعلیق اشتراک‌های منتخب</h3><p class="sub">اکانت‌های فعال را در هر یک از سرورها انتخاب کن یا اشتراک‌های تعلیق‌شده را دوباره فعال کن.</p>
      <p class="sub">اکانت در تعلیق: <b>${fn(info.holds.length)}</b></p><button class="btn" id="controlCustomers">انتخاب اکانت‌ها</button></section></div></div>
      <section class="card"><h3>سابقه کنترل و تغییرات</h3><div class="tw"><table><thead><tr><th>زمان</th><th>عامل</th><th>عملیات</th><th>هدف</th><th>نتیجه</th><th>مقادیر</th></tr></thead><tbody>
       ${info.audit.map(a=>`<tr><td>${jts(a.ts)}</td><td>${esc(a.actor)}</td><td>${controlNames[a.action]||esc(a.action)}</td><td>${esc(a.target)} ${a.panel_id?panelBadge(a.panel_id,a.panel_name):''}</td><td>${a.state==='done'?'<span class="badge active">تأیید شده</span>':'<span class="badge on_hold">نیازمند بررسی</span>'}${a.detail?`<div class="sub">${esc(a.detail)}</div>`:''}</td>
        <td><details class="audit-details"><summary>قبل و بعد</summary><b>قبل</b>${auditFields(a.before_values)}<b>بعد یا درخواستی</b>${auditFields(a.after_values)}</details></td></tr>`).join('')||'<tr><td colspan="6" class="empty">تغییری ثبت نشده است.</td></tr>'}
      </tbody></table></div></section>`;
    hydrateTables(panel);
    const form=$('#partnerPolicy',panel);
    form.onsubmit=guard(async e=>{e.preventDefault();const b=form.querySelector('button');b.disabled=true;
      try{
        await api('control_save',{reseller_id:id,order_gb_cap:$('#orderGbCap',panel).value||0,debt_cap:$('#debtCap',panel).value,published_plans_only:$('#onlyPublished',panel).checked,
          permissions:[...form.querySelectorAll('[name=permission]:checked')].map(x=>x.value)});
        toast('سیاست همکار ذخیره شد');if(panel.isConnected&&DETAIL_TAB==='control')await vControls(panel,id);
      }finally{b.disabled=false}});
    for(const [selector,key] of [['#controlSale','sales_hold'],['#controlLogin','active']]){
      const b=$(selector,panel);
      b.onclick=guard(async()=>{
        if(!confirm(b.textContent.trim()+' برای این همکار اعمال شود؟'))return;
        b.disabled=true;
        try{await api('control_switch',{reseller_id:id,switch:key,enabled:!+p[key]});toast('وضعیت همکاری تغییر کرد');if(panel.isConnected&&DETAIL_TAB==='control')await vControls(panel,id)}
        finally{b.disabled=false}
      });
    }
    $('#controlCustomers',panel).onclick=guard(()=>controlCustomers(id,()=>vControls(panel,id)));
  }catch(e){if(panel.isConnected&&DETAIL_TAB==='control')panel.textContent=e.message}
}

function auditFields(fields){
  return `<dl>${Object.entries(fields||{}).map(([k,v])=>{
    const value=v===null?'—':k==='data_limit'||k==='used_traffic'?gb(v):k==='expire'&&v?typeof v==='number'?jts(v):jd(v):
      k==='permissions'&&Array.isArray(v)?v.map(x=>permissionLabels[x]||x).join('، '):k==='status'?SL[v]||approvalLabels[v]||v:
      typeof v==='boolean'?(v?'بله':'خیر'):Array.isArray(v)?v.join('، '):typeof v==='object'?JSON.stringify(v):String(v);
    return `<div><dt>${policyFields[k]||esc(k)}</dt><dd>${esc(value)}</dd></div>`;
  }).join('')||'<div class="sub">داده‌ای ثبت نشده است.</div>'}</dl>`;
}

async function controlCustomers(id,refresh){
  const {accounts,unverified}=await api('control_accounts',{reseller_id:id});
  openM(`<form id="holdCustomers"><div class="panel-heading"><h3>مدیریت سرویس مشتریان همکار</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <label for="holdType">عملیات</label><select id="holdType"><option value="pause">تعلیق اکانت فعال</option><option value="resume">رفع تعلیق ثبت‌شده</option><option value="clear_review">تطبیق تعلیق نامشخص اکانت فعال</option></select>
    ${unverified.length?`<p class="sub">${fn(unverified.length)} اکانت به بررسی مالکیت نیاز دارد: ${esc(unverified.join('، '))}</p>`:''}
    <div id="holdOptions"></div><p class="form-error" id="holdError" role="alert"></p>
    <div class="form-actions"><button class="btn p">بررسی و اعمال</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  const form=$('#holdCustomers'),type=$('#holdType');
  const draw=()=>{
    const range=accounts.filter(x=>type.value==='pause'?x.status==='active'&&!x.held:type.value==='resume'?x.status==='disabled'&&x.held:x.status==='active'&&x.hold_state==='review');
    $('#holdOptions',form).innerHTML=`<p class="sub">حداکثر ۱۰ اکانت در هر عملیات</p><div class="hold-list">${range.map(x=>`<label class="check-inline"><input type="checkbox" data-panel="${esc(x.panel_id)}" data-user="${esc(x.username)}" value="${Number(x.remote_id)}"><bdi>${esc(x.username)}</bdi> ${panelBadge(x.panel_id,x.panel_name)}</label>`).join('')||'<p class="sub">اکانت قابل انتخابی وجود ندارد.</p>'}</div>`;
  };
  type.onchange=draw;draw();
  form.onsubmit=guard(async e=>{e.preventDefault();const selected=[...form.querySelectorAll('#holdOptions input:checked')];
    if(!selected.length||selected.length>10){$('#holdError',form).textContent='۱ تا ۱۰ اکانت را انتخاب کن.';return}
    const command=type.value;
    if(!confirm((command==='pause'?'تعلیق ':command==='resume'?'رفع تعلیق ':'تطبیق وضعیت ')+fn(selected.length)+' اکانت\n'+selected.map(x=>x.dataset.user).join('، ')))return;
    const btn=form.querySelector('button.p');btn.disabled=true;
    try{
      const r=await api('control_customer_batch',{reseller_id:id,command,targets:selected.map(x=>({panel_id:x.dataset.panel,username:x.dataset.user,remote_id:+x.value}))});
      openM(`<h3>نتیجه عملیات</h3><ul style="padding-inline-start:18px">${r.results.map(x=>`<li><bdi>${esc(x.username)}</bdi> ${panelBadge(x.panel_id,x.panel_name)} · ${esc(x.detail)}</li>`).join('')}</ul><div class="form-actions"><button class="btn p" id="closeHoldResult">بستن</button></div>`);
      $('#closeHoldResult').onclick=()=>{closeM();refresh()};
    }finally{btn.disabled=false}
  });
}
