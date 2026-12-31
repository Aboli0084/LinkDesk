let BROADCAST={text:'',type:'info'},PAYMENT_CARD={number:'',holder:'',bank:''},TRIAL_CFG={gb:1,hours:24},OPEN_TICKETS=0,DEFERRED_PWA=null;

/* ───── PWA Registration & Smart Install Guide ───── */
function isStandalonePwa(){
  return window.matchMedia('(display-mode: standalone)').matches||window.navigator.standalone===true;
}
if('serviceWorker' in navigator){
  window.addEventListener('load',()=>navigator.serviceWorker.register('sw.js').catch(()=>{}));
}
window.addEventListener('beforeinstallprompt',e=>{
  e.preventDefault();
  DEFERRED_PWA=e;
  const b=$('#pwaInstallBtn');
  if(b)b.hidden=false;
});
async function triggerPwaInstall(){
  if(DEFERRED_PWA){
    DEFERRED_PWA.prompt();
    const ch=await DEFERRED_PWA.userChoice.catch(()=>null);
    DEFERRED_PWA=null;
    if(ch&&ch.outcome==='accepted'){toast('اپلیکیشن با موفقیت نصب شد');const b=$('#pwaInstallBtn');if(b)b.hidden=true}
    return;
  }
  const ua=navigator.userAgent;
  const isIos=/iPhone|iPad|iPod/i.test(ua);
  const isAndroid=/Android/i.test(ua);
  const isHttp=location.protocol!=='https:'&&location.hostname!=='localhost'&&location.hostname!=='127.0.0.1';
  const steps=isIos
    ? ['۱. در مرورگر <b>Safari</b> دکمه <b>Share</b> (مربع با فلش بالا در پایین صفحه) را بزنید.','۲. گزینه <b>Add to Home Screen</b> (افزودن به صفحه اصلی) را انتخاب کنید.','۳. در بالا سمت راست روی <b>Add</b> بزنید تا آیکون اپلیکیشن اضافه شود.']
    : isAndroid
    ? ['۱. در مرورگر <b>Chrome</b> روی منوی سه‌نقطه بالا (⋮) بزنید.','۲. گزینه <b>Install app</b> یا <b>Add to Home screen</b> را انتخاب کنید.','۳. دکمه <b>Install</b> را بزنید تا اپ روی صفحه گوشی نصب شود.']
    : ['۱. در مرورگر <b>Chrome</b> یا <b>Edge</b> سمت راست نوار آدرس روی آیکون کوچک <b>Install</b> کلیک کنید.','۲. یا از منوی سه‌نقطه مرورگر گزینه <b>Install page as app</b> را بزنید.','۳. آیکون پنل روی دسکتاپ و منوی Start ویندوز اضافه می‌شود.'];
  openM(`<div class="panel-heading"><h3>${ic('phone')} نصب اپلیکیشن پنل</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <div class="pv" style="margin-top:0;margin-bottom:12px"><div class="mk"><img src="assets/logo.png" alt=""></div><div><b>${esc(BRAND||'پنل همکاران')}</b><div class="sub">نسخه اپلیکیشن تحت وب (PWA) · بدون نیاز به فروشگاه</div></div></div>
    ${isHttp?'<div class="warning-banner" style="margin-bottom:10px">'+ic('warn')+'<div>برای فعال شدن نصب خودکار، پنل را با آدرس امن <b>HTTPS</b> باز کنید.</div></div>':''}
    <div class="delivery-box" style="white-space:normal;line-height:2">${steps.join('<br>')}</div>
    <div class="form-actions"><button type="button" class="btn p" style="flex:1" onclick="closeM()">متوجه شدم</button></div>`);
}

/* ───── Broadcast Banner, Bank Card Box & Renewal Forecast ───── */
function renderBroadcastBanner(){
  if(!BROADCAST||!BROADCAST.text)return '';
  const dismissed=sessionStorage.getItem('bc_dismiss')===BROADCAST.text;
  if(dismissed)return '';
  const tone=BROADCAST.type||'info';
  return `<div class="broadcast-banner ${esc(tone)}" role="status">
    <div class="bc-body">${ic(tone==='warn'?'warn':'info')}<span>${esc(BROADCAST.text)}</span></div>
    <button type="button" class="btn s" id="dismissBc" aria-label="بستن">${ic('x')}</button>
  </div>`;
}
function bindBroadcastBanner(){
  const b=$('#dismissBc');
  if(b)b.onclick=()=>{sessionStorage.setItem('bc_dismiss',BROADCAST.text);b.closest('.broadcast-banner')?.remove()};
}

function renderPaymentCardBox(){
  if(!PAYMENT_CARD||!PAYMENT_CARD.number)return '';
  const clean=PAYMENT_CARD.number.replace(/\s+/g,'');
  const spaced=clean.replace(/(\d{4})(?=\d)/g,'$1 ');
  return `<div class="bank-card-box">
    <div class="bank-card-info">
      <span class="sub">${ic('wal')} مشخصات کارت واریز مدیریت${PAYMENT_CARD.bank?' · '+esc(PAYMENT_CARD.bank):''}</span>
      <strong dir="ltr" class="bank-card-num">${esc(spaced)}</strong>
      ${PAYMENT_CARD.holder?`<small class="sub">به نام: <b style="color:var(--tx)">${esc(PAYMENT_CARD.holder)}</b></small>`:''}
    </div>
    <button type="button" class="btn s p" id="copyBankCard">${ic('copy')} کپی شماره کارت</button>
  </div>`;
}

function renderForecastCard(f){
  if(!f)return '';
  return `<section class="card forecast-card">
    <div class="panel-heading">
      <div><h3>${ic('up')} پیش‌بینی درآمد تمدیدهای پیش‌رو</h3><p class="sub">برآورد بر اساس حجم و تعرفه فعلی اکانت‌های نزدیک به انقضا</p></div>
      ${OPEN_TICKETS>0?`<button type="button" class="btn s p" id="goOpenTickets">تیکت‌های باز (${fn(OPEN_TICKETS)})</button>`:''}
    </div>
    <div class="forecast-grid">
      <div class="forecast-tile">
        <span>انقضا در ۷ روز آینده</span>
        <b>${fn(f.d7_count)} اشتراک</b>
        <small>پتانسیل تمدید: <strong style="color:var(--ok)">${money(f.d7_amount)}</strong></small>
      </div>
      <div class="forecast-tile">
        <span>انقضا در ۳۰ روز آینده</span>
        <b>${fn(f.d30_count)} اشتراک</b>
        <small>پتانسیل تمدید: <strong style="color:var(--ac)">${money(f.d30_amount)}</strong></small>
      </div>
    </div>
  </section>`;
}

function serverLoadTag(p){
  if(!p?.load?.label)return '';
  const cls=p.load.tone==='ok'?'active':p.load.tone==='bad'?'disabled':'on_hold';
  return `<span class="badge ${cls}" style="font-size:10px;padding:1px 7px">${esc(p.load.label)}</span>`;
}

/* ───── 1-Click Trial Account Modal ───── */
async function quickTrialModal(){
  const owner=ME.role==='owner';
  const createPanels=PANELS.filter(p=>owner||p.can_create);
  if(!createPanels.length)return toast('هیچ سروری برای ساخت تست فعال نیست.','err');
  let curPid=ACTIVE_PANEL!=='all'&&createPanels.some(p=>p.id===ACTIVE_PANEL)?ACTIVE_PANEL:createPanels[0].id;
  const gbTxt=gbn(TRIAL_CFG?.gb||1),hrsTxt=fn(TRIAL_CFG?.hours||24)+' ساعت';
  const qLimit=RB?.daily_trial_limit??3,qUsed=RB?.trials_today??0;

  const drawCards=()=>createPanels.map(p=>`<button type="button" class="srv-pick-card ${p.id===curPid?'on':''}" data-trial-srv="${esc(p.id)}">
    <div class="sp-top"><span>${esc(p.name)}</span><i class="sp-dot"></i></div>
    <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">${serverLoadTag(p)}<small>رایگان (${gbTxt})</small></div>
  </button>`).join('');

  openM(`<form id="trialForm"><div class="panel-heading"><h3>${ic('clock')} ساخت اکانت تست سریع</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <div class="live-quote-box" style="margin-top:0;margin-bottom:12px">
      <div class="live-quote-row"><span>مشخصات اکانت تست</span><span class="fixed-30-pill"><bdi dir="ltr">${gbTxt}</bdi> · ${hrsTxt} · رایگان</span></div>
      ${!owner?`<div class="live-quote-row"><span>سهمیه تست امروز شما</span><b>${fn(Math.max(0,qLimit-qUsed))} عدد باقی‌مانده از ${fn(qLimit)}</b></div>`:''}
    </div>
    ${createPanels.length>1?`<label>سرور تست</label><div class="srv-picker-grid" id="trialSrvSlot">${drawCards()}</div>`:''}
    <label for="trialUser">نام کاربری دلخواه (اختیاری — خالی = ساخت خودکار)</label>
    <input id="trialUser" class="ltr" maxlength="64" placeholder="مثلاً test-ali">
    <div class="row"><div><label for="trialCustName">نام مشتری (اختیاری)</label><input id="trialCustName" maxlength="80" placeholder="مثلاً علی رضایی"></div>
    <div><label for="trialCustPhone">شماره تماس (اختیاری)</label><input id="trialCustPhone" class="ltr" maxlength="24" placeholder="09123456789"></div></div>
    <label for="trialNote">یادداشت (اختیاری)</label>
    <input id="trialNote" maxlength="160" placeholder="مثلاً تست همراه اول">
    <p class="sub" style="margin-top:8px">پس از رضایت مشتری، با دکمه «تمدید ۳۰ روزه» همین اکانت بدون تغییر لینک به اشتراک رسمی تبدیل می‌شود.</p>
    <p id="trialErr" class="form-error" role="alert"></p>
    <div class="form-actions"><button class="btn p lg" style="flex:1" id="trialGo">ساخت فوری اکانت تست</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);

  const bindCards=()=>{
    const slot=$('#trialSrvSlot');if(!slot)return;
    slot.innerHTML=drawCards();
    slot.querySelectorAll('[data-trial-srv]').forEach(b=>b.onclick=()=>{curPid=b.dataset.trialSrv;bindCards()});
  };
  bindCards();

  $('#trialForm').onsubmit=async e=>{
    e.preventDefault();
    const btn=$('#trialGo'),err=$('#trialErr');
    btn.disabled=true;err.textContent='';
    try{
      const r=await api('user_trial_create',{panel_id:curPid,username:$('#trialUser').value.trim(),customer_name:$('#trialCustName')?.value.trim()||'',customer_phone:$('#trialCustPhone')?.value.trim()||'',note:$('#trialNote').value.trim()});
      if(RB&&RB.trials_today!=null)RB.trials_today++;
      closeM();
      toast('اکانت تست ساخته شد: '+r.user.username);
      showAccount(r.user.username,r.panel_id||curPid);
    }catch(ex){err.textContent=ex.message}
    finally{btn.disabled=false}
  };
}

/* ───── 1-Click Renewal Reminder Modal (with Direct Customer Phone/WhatsApp/Telegram) ───── */
function waNumber(phone){
  const d=String(phone||'').replace(/[^0-9]/g,'');
  if(!d)return '';
  if(d.startsWith('09')&&d.length===11)return '98'+d.slice(1);
  if(d.startsWith('98'))return d;
  return d;
}
function reminderModal(account){
  const brandTitle=(ME?.role==='reseller'&&RB?.name)?RB.name:BRAND;
  const sup=(ME?.role==='reseller'&&RB?.support)?'\nبرای تمدید پیام دهید: '+RB.support:'';
  const remGb=account.limit>0?gb(Math.max(0,account.limit-account.used)):'نامحدود';
  const dStr=dleft(account);
  const greeting=account.customer_name?('سلام '+account.customer_name+' عزیز 🌟'):'سلام وقت بخیر 🌟';
  const msg=[
    greeting,
    'یادآوری اشتراک '+brandTitle+':',
    'نام کاربری: '+account.username,
    ...(account.panel_name?['نوع اتصال: '+account.panel_name]:[]),
    'حجم باقی‌مانده: '+remGb,
    'تاریخ انقضا: '+jd(account.expire)+(dStr?' ('+dStr+')':''),
    'برای جلوگیری از قطع سرویس، می‌توانید همین الان برای تمدید ۳۰ روزه اقدام کنید.'+sup
  ].join('\n');
  const waNum=waNumber(account.customer_phone);
  const waHref=waNum?('https://wa.me/'+waNum+'?text='+encodeURIComponent(msg)):('https://wa.me/?text='+encodeURIComponent(msg));
  const tgUser=(account.customer_telegram||'').replace(/^@/,'').trim();
  const tgHref=tgUser?('https://t.me/'+encodeURIComponent(tgUser)+'?text='+encodeURIComponent(msg)):('https://t.me/share/url?url='+encodeURIComponent(' ')+'&text='+encodeURIComponent(msg));

  openM(`<div class="panel-heading"><h3>${ic('tg')} پیام یادآوری تمدید</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    ${account.customer_name||account.customer_phone?`<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px"><span class="tag">${esc(account.customer_name||'مشتری')}${account.customer_phone?' · <bdi dir="ltr">'+esc(account.customer_phone)+'</bdi>':''}</span>${account.customer_phone?`<a class="btn s" href="tel:${esc(account.customer_phone)}">تماس</a>`:''}</div>`:''}
    <div class="delivery-box" id="remMsgBox">${esc(msg)}</div>
    <div class="form-actions">
      <button type="button" class="btn p" style="flex:1" id="copyRemBtn">${ic('copy')} کپی پیام</button>
      <a class="btn" target="_blank" rel="noopener" href="${waHref}">${waNum?'واتساپ مستقیم':'واتساپ'}</a>
      <a class="btn" target="_blank" rel="noopener" href="${tgHref}">${tgUser?'تلگرام مستقیم':'تلگرام'}</a>
    </div>`);
  $('#copyRemBtn').onclick=()=>{copy(msg);closeM()};
}

/* ───── Shareable Luxury Graphic Delivery Card (PNG via Canvas) ───── */
function downloadDeliveryCard(u,subUrl,brandTitle){
  const W=880,H=500;
  const cv=document.createElement('canvas');
  cv.width=W;cv.height=H;
  const ctx=cv.getContext('2d');

  // Background Lumina Dark luxury gradient
  const grad=ctx.createLinearGradient(0,0,W,H);
  grad.addColorStop(0,'#070b14');
  grad.addColorStop(0.55,'#0e1b38');
  grad.addColorStop(1,'#091122');
  ctx.fillStyle=grad;
  ctx.fillRect(0,0,W,H);

  // Subtle ambient glow
  const g1=ctx.createRadialGradient(130,90,10,130,90,280);
  g1.addColorStop(0,'rgba(0, 216, 240, 0.24)');
  g1.addColorStop(1,'rgba(0, 216, 240, 0)');
  ctx.fillStyle=g1;ctx.fillRect(0,0,W,H);

  const g2=ctx.createRadialGradient(780,430,10,780,430,260);
  g2.addColorStop(0,'rgba(99, 102, 241, 0.25)');
  g2.addColorStop(1,'rgba(99, 102, 241, 0)');
  ctx.fillStyle=g2;ctx.fillRect(0,0,W,H);

  // Outer card bezel
  ctx.strokeStyle='rgba(0, 216, 240, 0.35)';
  ctx.lineWidth=2;
  ctx.beginPath();ctx.roundRect(22,22,W-44,H-44,24);ctx.stroke();

  // Brand title (RTL right aligned)
  ctx.textAlign='right';
  ctx.fillStyle='#00d8f0';
  ctx.font='700 20px Vazirmatn, Tahoma, sans-serif';
  ctx.fillText(brandTitle||'کارت اشتراک',W-54,78);

  ctx.fillStyle='#f8fafc';
  ctx.font='800 34px Vazirmatn, Tahoma, sans-serif';
  ctx.fillText(u.username,W-54,126);

  // Server pill
  const pTxt=u.panel_name||panelLabel(u.panel_id)||'اشتراک اختصاصی';
  ctx.fillStyle='rgba(0, 216, 240, 0.14)';
  ctx.beginPath();ctx.roundRect(W-244,148,190,38,19);ctx.fill();
  ctx.strokeStyle='rgba(0, 216, 240, 0.45)';
  ctx.lineWidth=1.5;ctx.stroke();
  ctx.fillStyle='#00f2fe';
  ctx.textAlign='center';
  ctx.font='700 17px Vazirmatn, Tahoma, sans-serif';
  ctx.fillText('سرویس: '+pTxt,W-149,173);

  // Info tiles on right side
  const info=[
    ['حجم اشتراک',u.limit>0?(u.limit/1073741824).toFixed(1).replace(/\.0$/,'')+' GB':'نامحدود'],
    ['تاریخ انقضا',jd(u.expire)],
    ['وضعیت',SL[u.status]||'فعال']
  ];
  info.forEach(([lbl,val],idx)=>{
    const y=214+idx*74;
    ctx.fillStyle='rgba(11, 19, 41, 0.85)';
    ctx.beginPath();ctx.roundRect(330,y,W-384,60,14);ctx.fill();
    ctx.strokeStyle='rgba(148, 163, 184, 0.18)';
    ctx.lineWidth=1;ctx.stroke();
    ctx.textAlign='right';
    ctx.fillStyle='#94a3b8';
    ctx.font='500 15px Vazirmatn, Tahoma, sans-serif';
    ctx.fillText(lbl,W-72,y+36);
    ctx.textAlign='left';
    ctx.fillStyle='#f8fafc';
    ctx.font='700 19px Vazirmatn, Tahoma, sans-serif';
    ctx.fillText(val,352,y+37);
  });

  // Footer note
  ctx.textAlign='right';
  ctx.fillStyle='#94a3b8';
  ctx.font='400 14px Vazirmatn, Tahoma, sans-serif';
  ctx.fillText('کد QR را در برنامه Hiddify یا V2rayNG اسکن کنید',W-54,H-44);

  // Render QR code on left side inside white rounded frame
  const qrWrap=document.createElement('div');
  qrWrap.style.cssText='position:fixed;left:-9999px;top:-9999px';
  document.body.appendChild(qrWrap);
  const finish=()=>{
    const qrCanvas=qrWrap.querySelector('canvas');
    const qrImg=qrWrap.querySelector('img');
    ctx.fillStyle='#ffffff';
    ctx.beginPath();ctx.roundRect(54,104,242,242,20);ctx.fill();
    if(qrCanvas)ctx.drawImage(qrCanvas,72,122,206,206);
    else if(qrImg)ctx.drawImage(qrImg,72,122,206,206);
    ctx.fillStyle='#cbd5e1';
    ctx.textAlign='center';
    ctx.font='600 14px Vazirmatn, Tahoma, sans-serif';
    ctx.fillText('اسکن برای اتصال سریع',175,376);
    qrWrap.remove();
    const a=document.createElement('a');
    a.download='card-'+u.username+'.png';
    a.href=cv.toDataURL('image/png');
    a.click();
    toast('کارت تصویری اشتراک دانلود شد');
  };
  if(window.QRCode&&subUrl){
    new QRCode(qrWrap,{text:subUrl,width:220,height:220,correctLevel:QRCode.CorrectLevel.M});
    setTimeout(finish,80);
  }else{
    finish();
  }
}

/* ───── 1-Click Smart Migration (Tunnel <-> Direct) ───── */
function migrateAccountModal(account){
  const items=Array.isArray(account)?account:[account];
  const targets=PANELS.filter(p=>items.every(u=>u.panel_id!==p.id)&&(ME.role==='owner'||p.can_create));
  if(!targets.length)return toast('سرور مقصد مشترک دیگری برای انتقال فعال نیست.','err');
  const batch=items.length>1;
  openM(`<form id="migForm"><div class="panel-heading"><h3>انتقال ${fn(items.length)} اشتراک</h3><button type="button" class="btn s" onclick="closeM()">بستن</button></div>
    <label>سرور مقصد</label><select id="migTarget">${targets.map(p=>`<option value="${esc(p.id)}">${esc(p.name)}</option>`).join('')}</select>
    ${batch?'':`<label>نام کاربری مقصد</label><input id="migNewName" class="ltr" required value="${esc(items[0].username)}">`}
    <p class="sub">حجم و تاریخ باقی‌مانده منتقل می‌شوند. پس از تأیید مقصد، مبدأ غیرفعال می‌شود.</p>
    ${!batch&&can('delete')?'<label class="check-inline"><input type="checkbox" id="migDel"> حذف مبدأ پس از تأیید مقصد</label>':''}
    <div id="migQuote"></div><p id="migErr" class="form-error" role="alert"></p>
    <div class="form-actions"><button class="btn p" id="migGo">بررسی انتقال</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  const form=$('#migForm'),btn=$('#migGo'),box=$('#migQuote');
  let plans=[];
  const reset=()=>{plans=[];box.textContent='';btn.textContent='بررسی انتقال'};
  $('#migTarget').onchange=reset;
  if(!batch)$('#migNewName').oninput=reset;
  if($('#migDel'))$('#migDel').onchange=reset;
  form.onsubmit=async e=>{
    e.preventDefault();btn.disabled=true;$('#migErr').textContent='';
    const target=$('#migTarget').value;
    $('#migTarget').disabled=true;
    if(!batch)$('#migNewName').disabled=true;
    if($('#migDel'))$('#migDel').disabled=true;
    try{
      if(!plans.length){
        const names=new Set();
        for(const u of items){
          const newName=batch?u.username:$('#migNewName').value.trim();
          if(names.has(newName))throw new Error('نام تکراری در مقصد. این حساب‌ها را جداگانه منتقل کنید.');
          names.add(newName);
          const data={from_panel_id:u.panel_id,to_panel_id:target,username:u.username,new_username:newName,delete_old:!!$('#migDel')?.checked};
          const {plan}=await api('migration_preview',data);
          plans.push({...data,quote_version:plan.version});
          box.insertAdjacentHTML('beforeend',`<p><bdi>${esc(u.username)}</bdi> · ${esc(panelLabel(u.panel_id))} · ${gb(plan.remaining)} · ${jts(plan.expire)} · ${money(plan.diff)} · ${esc(plan.status||'بار سرور نامشخص')}</p>`);
        }
        btn.textContent='تأیید و انتقال';
      }else{
        if(!confirm('انتقال به '+panelLabel(target)+' و '+(plans[0].delete_old?'حذف':'غیرفعال شدن')+' حساب‌های مبدأ تأیید شود؟'))return;
        const batchPlans=plans;plans=[];
        box.textContent='';
        for(const job of batchPlans){
          try{
            await api('user_migrate',job);
            box.insertAdjacentHTML('beforeend',`<p>${esc(job.username)} · منتقل شد</p>`);
          }catch(ex){box.insertAdjacentHTML('beforeend',`<p class="form-error">${esc(job.username)} · ${esc(ex.message)}</p>`)}
        }
        form.onsubmit=e=>e.preventDefault();
        btn.textContent='بستن و به‌روزرسانی';btn.type='button';
        btn.onclick=()=>{closeM();render()};
      }
    }catch(ex){reset();$('#migErr').textContent=ex.message}
    finally{
      btn.disabled=false;
      if(btn.type==='submit'){
        $('#migTarget').disabled=false;
        if(!batch)$('#migNewName').disabled=false;
        if($('#migDel'))$('#migDel').disabled=false;
      }
    }
  };
}

/* ───── Support Tickets Workspace & Account Ticket Modal ───── */
function newTicketModal(account=null){
  openM(`<form id="tkForm"><div class="panel-heading"><h3>${ic('info')} ثبت تیکت پشتیبانی</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    ${account?`<div style="display:flex;gap:6px;align-items:center;margin-bottom:8px"><span class="sub">مرتبط با اکانت:</span><b dir="ltr">${esc(account.username)}</b>${panelBadge(account.panel_id,account.panel_name)}</div>`:''}
    <label for="tkSub">موضوع درخواست</label>
    <input id="tkSub" required maxlength="100" placeholder="مثلاً بررسی قطعی روی ایرانسل یا درخواست تغییر سرور">
    <label for="tkMsg">توضیحات کامل</label>
    <textarea id="tkMsg" rows="4" required maxlength="1000" placeholder="جزئیات مشکل یا درخواست خود را بنویسید…"></textarea>
    <p id="tkErr" class="form-error" role="alert"></p>
    <div class="form-actions"><button class="btn p lg" style="flex:1" id="tkGo">ارسال تیکت</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  $('#tkForm').onsubmit=async e=>{
    e.preventDefault();
    const btn=$('#tkGo'),err=$('#tkErr');btn.disabled=true;err.textContent='';
    try{
      await api('ticket_create',{panel_id:account?.panel_id||'',username:account?.username||'',subject:$('#tkSub').value,message:$('#tkMsg').value});
      closeM();toast('تیکت با موفقیت برای مدیریت ثبت شد');
      if(PAGE==='tickets')render();
    }catch(ex){err.textContent=ex.message}
    finally{btn.disabled=false}
  };
}

async function vTickets(){
  const owner=ME.role==='owner',view=$('#view');
  setTop(owner?'':'<button class="btn p" id="newTkBtn">'+ic('plus')+' تیکت جدید</button>');
  if($('#newTkBtn'))$('#newTkBtn').onclick=()=>newTicketModal();
  view.innerHTML=sk(2);
  const r=await api('ticket_list');if(!view.isConnected)return;
  const rows=r.tickets||[];
  OPEN_TICKETS=rows.filter(x=>x.status==='open').length;
  const stBadge=s=>s==='open'?'<span class="badge on_hold">در انتظار پاسخ</span>':s==='answered'?'<span class="badge active">پاسخ داده‌شده</span>':'<span class="badge">بسته‌شده</span>';

  view.innerHTML=`<section class="card"><h3>${ic('info')} ${owner?'تیکت‌های پشتیبانی همکاران':'تیکت‌های پشتیبانی من'}</h3>
    <div class="tw"><table><thead><tr><th>شماره</th>${owner?'<th>همکار</th>':''}<th>موضوع و اکانت</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead>
    <tbody>${rows.map((t,i)=>`<tr>
      <td>#${fn(t.id)}</td>
      ${owner?`<td><strong>${esc(t.reseller_name||t.reseller)}</strong></td>`:''}
      <td><strong>${esc(t.subject)}</strong>${t.username?`<div class="sub"><bdi dir="ltr">${esc(t.username)}</bdi> ${t.panel_id?panelBadge(t.panel_id,t.panel_name):''}</div>`:''}</td>
      <td>${stBadge(t.status)}</td>
      <td>${jts(t.updated)}</td>
      <td><button type="button" class="btn s ${owner&&t.status==='open'?'p':''}" data-tk="${i}">${owner?'پاسخ / بررسی':'مشاهده'}</button></td>
    </tr>`).join('')||`<tr><td colspan="${owner?6:5}" class="empty">تیکتی ثبت نشده است.</td></tr>`}</tbody></table></div></section>`;
  hydrateTables(view);

  view.querySelectorAll('[data-tk]').forEach(b=>b.onclick=()=>{
    const t=rows[+b.dataset.tk];
    openM(`<div class="panel-heading"><h3>تیکت #${fn(t.id)} · ${esc(t.subject)}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px">${stBadge(t.status)}${t.username?`<b dir="ltr">${esc(t.username)}</b>`:''}${t.panel_id?panelBadge(t.panel_id,t.panel_name):''}</div>
      <div class="delivery-box"><strong>پیام همکار:</strong>\n${esc(t.message)}</div>
      ${t.reply?`<div class="delivery-box" style="border-color:var(--ac)"><strong>پاسخ مدیریت:</strong>\n${esc(t.reply)}</div>`:''}
      ${owner?`<form id="tkRepForm"><label for="tkRep">پاسخ مدیریت</label><textarea id="tkRep" rows="3" maxlength="1000" placeholder="پاسخ خود را بنویسید…">${esc(t.reply||'')}</textarea>
        <div class="form-actions"><button class="btn p" id="tkRepSend">ثبت پاسخ</button><button type="button" class="btn" id="tkRepClose">بستن تیکت</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`:'<div class="form-actions"><button type="button" class="btn" onclick="closeM()">بستن</button></div>'}`);
    if(owner){
      const send=async closeFlag=>{
        await api('ticket_reply',{id:t.id,reply:$('#tkRep').value,close:closeFlag});
        closeM();toast(closeFlag?'تیکت بسته شد':'پاسخ ثبت شد');render();
      };
      $('#tkRepForm').onsubmit=guard(async e=>{e.preventDefault();await send(false)});
      $('#tkRepClose').onclick=guard(()=>send(true));
    }
  });
}

/* ───── Owner PWA / Browser Push Notifications & Volume Stock Inventory (v17) ───── */
let OWNER_ALERT_TIMER=null;
async function fireOsNotification(title,body){
  if(!('Notification' in window)||Notification.permission!=='granted')return;
  try{
    const reg=navigator.serviceWorker?await navigator.serviceWorker.ready.catch(()=>null):null;
    if(reg&&reg.showNotification){
      await reg.showNotification(title,{body,icon:'assets/icon-192.png',badge:'assets/icon-192.png',dir:'rtl',lang:'fa',tag:'rpanel-stock-'+Date.now()});
      return;
    }
  }catch(e){}
  try{new Notification(title,{body,icon:'assets/icon-192.png',dir:'rtl',lang:'fa'})}catch(e){}
}

async function enableOwnerNotifications(){
  if(!('Notification' in window))return toast('این مرورگر از اعلان سیستم پشتیبانی نمی‌کند. روی آیفون ابتدا اپ را روی صفحه اصلی نصب (Add to Home Screen) کنید.','err');
  const perm=await Notification.requestPermission();
  if(perm!=='granted')return toast('دسترسی اعلان توسط مرورگر رد شد. از تنظیمات مرورگر اجازه Notification بدهید.','err');
  await fireOsNotification('اعلان‌های پنل فعال شد ✅','از این پس هشدارهای پله‌ای موجودی حجم روی گوشی و ویندوز شما نمایش داده می‌شود.');
  toast('اعلان‌های گوشی و ویندوز فعال شد');
  startOwnerAlertPoller(true);
  render();
}

function startOwnerAlertPoller(immediate=false){
  if(!ME||ME.role!=='owner')return;
  const check=async()=>{
    if(!ME||ME.role!=='owner')return;
    try{
      const r=await api('alerts_poll');
      if(r.alerts&&r.alerts.length){
        for(const a of r.alerts){
          toast(a.title+': '+a.body,'err');
          await fireOsNotification(a.title,a.body);
        }
        await api('alerts_ack',{ids:r.alerts.map(x=>x.id)}).catch(()=>{});
      }
    }catch(e){}
  };
  if(immediate)check();
  if(OWNER_ALERT_TIMER)return;
  OWNER_ALERT_TIMER=setInterval(check,45000);
}

function renderStockCard(stock){
  if(!stock)return '';
  const cfg=stock.config||{step_gb:50,warn_gb:70};
  const notifOn=('Notification' in window)&&Notification.permission==='granted';
  const pct=stock.purchased>0?Math.max(0,Math.min(100,(stock.remaining/stock.purchased)*100)):0;
  const barCls=stock.low?'b':pct<30?'w':'g';
  return `<section class="card stock-card">
    <div class="panel-heading">
      <div>
        <h3>${ic('db')} انبار موجودی حجم مالک ${stock.low?'<span class="badge expired">کمبود موجودی!</span>':''}</h3>
        <p class="sub">هشدار خودکار هر <b>${gbn(cfg.step_gb)}</b> و آستانه خطر <b>${gbn(cfg.warn_gb)}</b></p>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <button type="button" class="btn s p" id="stockReadNow">ثبت مصرف اکنون</button><button type="button" class="btn s p" id="openStockAddBtn">${ic('plus')} تنظیم موجودی</button>
        <button type="button" class="btn s" id="openStockCfgBtn">${ic('cog')} تنظیم هشدار</button>
        <button type="button" class="btn s" id="enableNotifBtn">${ic('warn')} ${notifOn?'اعلان فعال ✓':'فعال‌سازی نوتیفیکیشن'}</button>
      </div>
    </div>
    ${stock.has_stock?`
      <div class="forecast-grid" style="margin-bottom:10px">
        <div class="forecast-tile"><span>موجودی باقی‌مانده فعلی</span><b style="color:${stock.low?'var(--bad)':'var(--ok)'}" dir="ltr">${gbn(stock.remaining)}</b><small>از کل ${gbn(stock.purchased)} خریداری‌شده</small></div>
        <div class="forecast-tile"><span>مصرف ثبت‌شده از شروع پایش</span><b dir="ltr">${gbn(stock.consumed)}</b><small>بر اساس اختلاف شمارنده‌های سرور</small></div>
      </div>
      <div class="bar ${barCls}" style="height:9px"><i style="width:${pct.toFixed(1)}%"></i></div>
      ${stock.by_panel&&stock.by_panel.length>1?`<div style="display:flex;gap:7px;flex-wrap:wrap;margin-top:10px">${stock.by_panel.map(p=>`<span class="${p.low?'badge expired':'tag'}">${esc(p.name)}: <bdi dir="ltr">${gbn(p.remaining)}</bdi></span>`).join('')}</div>`:''}
    `:`<p class="sub" style="margin:4px 0 0">هنوز موجودی حجم خریداری‌شده‌تان را ثبت نکرده‌اید. روی <b>«شارژ موجودی»</b> بزنید (مثلاً ۵۰۰ یا ۱۰۰۰ گیگ) تا سیستم با ثبت مصرف حجم را کم کند و هر ${gbn(cfg.step_gb)} به شما هشدار بدهد.</p>`}
    <div class="forecast-grid" style="margin-top:12px">
      ${(stock.usage||[]).map(p=>`<div class="forecast-tile"><span>${esc(p.name)} · ${p.scope==='all'?'انبار مشترک':p.scope?'انبار مستقل':'بدون موجودی ثبت‌شده'}</span>
      <b>${p.ts?gbn(p.bytes/1073741824):'در انتظار اولین قرائت'}</b>
      <small>${p.ts?'مصرف از قرائت قبلی · '+jts(p.ts):'اولین قرائت بدون کسر حجم است.'}</small>
      ${p.error?'<p class="form-error">خواندن مصرف ناموفق بود. آخرین قرائت حفظ شده است.</p>':''}
      ${+p.gaps?'<p class="form-error">'+fn(p.gaps)+' حساب حذف شده یا شمارنده کاهش یافته است. مصرف این موارد نیاز به بررسی دارد.</p>':''}
      </div>`).join('')}
    </div>
    <p class="sub">پایش هر ۲۴ ساعت با کرون فعال انجام می‌شود. ماندهٔ قبلی مبنای شروع است. برای اصلاح مانده از شارژ یا تعدیل استفاده کنید.</p>
  </section>`;
}

function bindStockCard(stock){
  if($('#enableNotifBtn'))$('#enableNotifBtn').onclick=enableOwnerNotifications;
  if($('#stockReadNow'))$('#stockReadNow').onclick=guard(async e=>{
    const button=e.currentTarget;
    button.disabled=true;
    try{
      const data=await api('stock_sync');
      toast(data.errors?'برخی سرورها پاسخ کامل ندادند.':'قرائت مصرف ثبت شد',data.errors?'err':'ok');
      render();
    }finally{button.disabled=false}
  });
  if($('#openStockAddBtn'))$('#openStockAddBtn').onclick=()=>openStockAddModal(stock);
  if($('#openStockCfgBtn'))$('#openStockCfgBtn').onclick=()=>openStockCfgModal(stock);
}

function openStockAddModal(stock){
  openM(`<form id="stockAddForm"><div class="panel-heading"><h3>${ic('db')} شارژ یا تعدیل موجودی حجم مالک</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <label for="stScope">انبار مقصد</label>
    <select id="stScope"><option value="all">موجودی مشترک سرورهای بدون انبار مستقل</option>${PANELS.map(p=>`<option value="${esc(p.id)}">فقط سرور «${esc(p.name)}»</option>`).join('')}</select>
    <label for="stMode">نوع تغییر</label>
    <select id="stMode"><option value="set">تنظیم ماندهٔ نهایی</option><option value="purchase">افزودن خرید جدید</option><option value="subtract">کسر دستی</option></select>
    <p class="sub" id="stBefore"></p>
    <label for="stGb" id="stLabel">ماندهٔ نهایی (گیگابایت)</label>
    <input id="stGb" class="ltr" type="number" step="0.01" min="0" required>
    <div class="vol-presets" style="margin-bottom:10px">${[100,250,500,1000,2000,5000].map(v=>`<button type="button" class="vol-chip" data-stpreset="${v}">${v} GB</button>`).join('')}</div>
    <label for="stNote">توضیح (اختیاری)</label>
    <input id="stNote" maxlength="140" placeholder="مثلاً خرید پکیج ۵۰۰ گیگ">
    ${stock?.recent?.length?`<details class="more"><summary>آخرین گردش‌های انبار حجم</summary><div class="delivery-box" style="max-height:170px;overflow:auto">${stock.recent.slice(0,10).map(x=>`${jts(x.ts)} · ${esc(x.panel_name)} · ${+x.gb>0?'+':''}${gbn(x.gb)} · ${esc(x.note)}`).join('\n')}</div></details>`:''}
    <div class="form-actions"><button class="btn p lg" style="flex:1">ثبت در موجودی حجم</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  const scope=$('#stScope'), mode=$('#stMode'), field=$('#stGb');
  const updateStockForm=()=>{
    const current=stock.by_panel.find(p=>p.panel_id===scope.value)?.remaining??0;
    $('#stBefore').textContent='ماندهٔ فعلی '+gbn(current);
    $('#stLabel').textContent=mode.value==='set'?'ماندهٔ نهایی (گیگابایت)':'مقدار تغییر (گیگابایت)';
    field.value=mode.value==='set'?Math.max(0,current):'';
    field.min=mode.value==='set'?0:0.01;
    $('.vol-presets',$('#stockAddForm')).hidden=mode.value!=='purchase';
    $('.vol-presets',$('#stockAddForm')).style.display=mode.value==='purchase'?'flex':'none';
  };
  if(stock.by_panel.length)scope.value=stock.by_panel[0].panel_id;
  scope.onchange=mode.onchange=updateStockForm;
  updateStockForm();
  document.querySelectorAll('[data-stpreset]').forEach(b=>b.onclick=()=>{$('#stGb').value=b.dataset.stpreset});
  $('#stockAddForm').onsubmit=guard(async e=>{
    e.preventDefault();
    await api('stock_add',{mode:mode.value,panel_id:$('#stScope').value,gb:$('#stGb').value,note:$('#stNote').value});
    closeM();toast('موجودی حجم مالک بروزرسانی شد');render();
  });
}

function openStockCfgModal(stock){
  const cfg=stock?.config||{step_gb:50,warn_gb:70};
  openM(`<form id="stockCfgForm"><div class="panel-heading"><h3>${ic('cog')} تنظیم پله‌های هشدار موجودی حجم</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <p class="sub" style="margin-top:0">هر بار که موجودی شما به اندازه «پله هشدار» پایین برود یا به «آستانه کمبود» برسد، سیستم هم در پنل، هم با نوتیفیکیشن گوشی/ویندوز و هم در تلگرام (در صورت اتصال) به شما خبر می‌دهد.</p>
    <div class="row">
      <div><label for="stStep">اعلان پله‌ای هر چند گیگ؟ (GB)</label><input id="stStep" class="ltr" type="number" min="1" max="100000" step="any" value="${cfg.step_gb}" required></div>
      <div><label for="stWarn">آستانه هشدار کمبود (GB آخر)</label><input id="stWarn" class="ltr" type="number" min="1" max="100000" step="any" value="${cfg.warn_gb}" required></div>
    </div>
    <div class="form-actions"><button class="btn p lg" style="flex:1">ذخیره تنظیمات هشدار</button><button type="button" class="btn" onclick="closeM()">انصراف</button></div></form>`);
  $('#stockCfgForm').onsubmit=guard(async e=>{
    e.preventDefault();
    await api('stock_settings',{step_gb:$('#stStep').value,warn_gb:$('#stWarn').value});
    closeM();toast('تنظیمات هشدار موجودی ذخیره شد');render();
  });
}

/* ───── Dynamic Server Add / Edit Modal (No config.php Editing Needed!) ───── */
function panelFormModal(existing=null){
  const isEdit=!!existing;
  openM(`<form id="srvEditForm"><div class="panel-heading"><h3>${ic('server')} ${isEdit?'ویرایش سرور '+esc(existing.name):'افزودن پنل / سرور جدید PasarGuard'}</h3><button type="button" class="btn s" onclick="closeM()" aria-label="بستن">${ic('x')}</button></div>
    <p class="sub" style="margin-top:0">لینک پنل، نام کاربری و رمز ادمین PasarGuard را وارد کنید تا بدون دست زدن به فایل‌ها، مستقیم به سیستم وصل شود.</p>
    <label for="srvName">نام نمایشی سرور (برای نمایش در بالای پنل)</label>
    <input id="srvName" maxlength="40" required value="${esc(existing?.name||'')}" placeholder="مثلاً تانل ۲ یا آلمان ویژه">
    <label for="srvUrl">آدرس پنل PasarGuard</label>
    <input id="srvUrl" class="ltr" required value="${esc(existing?.url||'')}" placeholder="https://panel.example.com">
    <div class="row">
      <div><label for="srvUser">نام کاربری ادمین پنل</label><input id="srvUser" class="ltr" required value="${esc(existing?.user||'')}" placeholder="admin"></div>
      <div><label for="srvPass">${isEdit?'رمز جدید (خالی = حفظ رمز فعلی)':'رمز عبور ادمین پنل'}</label><input id="srvPass" type="password" class="ltr" ${isEdit?'':'required'} placeholder="••••••••"></div>
    </div>
    <div id="srvDraftRes" class="sub" style="margin-top:8px"></div>
    <div class="form-actions">
      <button type="button" class="btn" id="srvTestDraftBtn">${ic('refresh')} تست اتصال</button>
      <button class="btn p" style="flex:1" id="srvSaveBtn">${isEdit?'ذخیره تغییرات سرور':'اتصال و افزودن سرور'}</button>
      ${isEdit?`<button type="button" class="btn d" id="srvDelBtn">حذف</button>`:''}
    </div></form>`);

  $('#srvTestDraftBtn').onclick=guard(async e=>{
    const b=e.currentTarget,out=$('#srvDraftRes');
    b.disabled=true;out.textContent='در حال تست اتصال به پنل…';
    try{
      const r=await api('panel_test_draft',{id:existing?.id||'',url:$('#srvUrl').value,user:$('#srvUser').value,pass:$('#srvPass').value});
      const y=r.system||{};
      out.innerHTML=`<span class="badge active">اتصال موفق ✓${y.version?' · نسخه '+esc(y.version):''}${y.total_user!=null?' · '+fn(y.total_user)+' کاربر':''}</span>`;
      toast('اتصال به سرور برقرار است');
    }catch(ex){out.innerHTML=`<span class="badge disabled">${esc(ex.message)}</span>`;toast(ex.message,'err')}
    finally{b.disabled=false}
  });

  if($('#srvDelBtn'))$('#srvDelBtn').onclick=guard(async()=>{
    if(!confirm('سرور «'+existing.name+'» از پنل حذف شود؟ (اکانت‌های روی خود سرور مادر پاک نمی‌شوند)'))return;
    const r=await api('panel_delete',{id:existing.id});
    PANELS=r.panels||PANELS;syncActivePanel();
    closeM();toast('سرور حذف شد');render();
  });

  $('#srvEditForm').onsubmit=guard(async e=>{
    e.preventDefault();
    const b=$('#srvSaveBtn');b.disabled=true;
    try{
      const r=await api('panel_save',{id:existing?.id||'',name:$('#srvName').value,url:$('#srvUrl').value,user:$('#srvUser').value,pass:$('#srvPass').value});
      PANELS=r.panels||PANELS;syncActivePanel();
      closeM();toast(isEdit?'تغییرات سرور ذخیره شد':'سرور جدید با موفقیت متصل شد');render();
    }finally{b.disabled=false}
  });
}

/* ───── Reseller Bot & API Easy Setup Page ───── */
async function vBotApi(){
  setTop('');
  const view=$('#view');
  const key=RB?.api_key||'';
  const apiUrl=base();
  const samplePid=PANELS[0]?.id||'p1';
  const pyCode=`import requests

API_URL = "${apiUrl}"
HEADERS = {"X-API-Key": "${key||'YOUR_API_KEY'}"}

# 1) ساخت اشتراک ۳۰ روزه (panel_id: ${PANELS.map(p=>p.id+'='+p.name).join(' | ')})
r = requests.post(f"{API_URL}?rapi=create", headers=HEADERS, json={
    "panel_id": "${samplePid}",
    "username": "user101",
    "gb": 30
})
print(r.json())  # subscription_url در پاسخ برمی‌گردد

# 2) ساخت اکانت تست سریع (رایگان با سهمیه روزانه)
t = requests.post(f"{API_URL}?rapi=trial", headers=HEADERS, json={"panel_id": "${samplePid}"})
print(t.json())

# 3) تمدید ۳۰ روزه یا افزایش حجم
requests.post(f"{API_URL}?rapi=renew", headers=HEADERS, json={"panel_id": "${samplePid}", "username": "user101", "gb": 30})
requests.post(f"{API_URL}?rapi=add_gb", headers=HEADERS, json={"panel_id": "${samplePid}", "username": "user101", "gb": 10})`;

  view.innerHTML=`<section class="card">
    <div class="panel-heading"><div><h3>${ic('link')} اتصال ربات تلگرام و وب‌سرویس (API)</h3><p class="sub">اگر ربات تلگرام فروش دارید، با این کلید می‌توانید فروش، تست، تمدید و افزایش حجم را ۱۰۰٪ خودکار کنید.</p></div>
    ${key?`<button type="button" class="btn p" id="testMyApiBtn">${ic('refresh')} تست زنده اتصال API</button>`:''}</div>
    ${key?`
      <label>کلید اختصاصی API شما (محرمانه)</label>
      <div class="name-check"><input class="ltr" readonly value="${esc(key)}" onclick="this.select()"><button type="button" class="btn p" id="cpMyKey">${ic('copy')} کپی کلید</button></div>
      <div id="apiTestOut" class="sub" style="margin-top:8px"></div>
    `:`<div class="warning-banner" style="margin:0">${ic('warn')}<div>کلید API برای حساب شما هنوز فعال نشده است. از مدیریت بخواهید در بخش «همکاران ← ویرایش ← حساب» کلید API شما را بسازد.</div></div>`}
  </section>
  <div class="g2">
    <section class="card"><h3>${ic('server')} کد سرورها و تعرفه شما</h3>
      <div class="tw"><table><thead><tr><th>نام سرور</th><th>کد (panel_id)</th><th>تعرفه هر گیگ</th></tr></thead><tbody>
        ${PANELS.map(p=>`<tr><td><strong>${esc(p.name)}</strong></td><td class="ltr"><code>${esc(p.id)}</code></td><td>${p.price_gb!=null?money(p.price_gb):'—'}</td></tr>`).join('')}
      </tbody></table></div>
      <p class="sub" style="margin-top:10px">متدهای قابل استفاده (ارسال با هدر <bdi dir="ltr">X-API-Key</bdi>):<br>
      <bdi dir="ltr">?rapi=me</bdi> · <bdi dir="ltr">?rapi=create</bdi> · <bdi dir="ltr">?rapi=trial</bdi> · <bdi dir="ltr">?rapi=renew</bdi> · <bdi dir="ltr">?rapi=add_gb</bdi> · <bdi dir="ltr">?rapi=info</bdi> · <bdi dir="ltr">?rapi=revoke</bdi></p>
    </section>
    <section class="card"><div class="panel-heading"><h3>نمونه کد آماده ربات تلگرام (Python)</h3><button type="button" class="btn s" id="cpPyBtn">${ic('copy')} کپی کد</button></div>
      <pre class="raw-config ltr" style="max-height:290px">${esc(pyCode)}</pre>
    </section>
  </div>`;
  hydrateTables(view);
  if($('#cpMyKey'))$('#cpMyKey').onclick=()=>copy(key);
  $('#cpPyBtn').onclick=()=>copy(pyCode);
  if($('#testMyApiBtn'))$('#testMyApiBtn').onclick=guard(async e=>{
    const b=e.currentTarget,out=$('#apiTestOut');b.disabled=true;out.textContent='در حال تست…';
    try{
      const res=await fetch(apiUrl+'?rapi=me',{headers:{'X-API-Key':key}});
      const j=await res.json();
      if(!j.ok)throw new Error(j.error||'خطا');
      out.innerHTML=`<span class="badge active">اتصال API کاملاً سالم است ✓ · تست امروز: ${fn(j.trials_today)} از ${fn(j.daily_trial_limit)}</span>`;
      toast('API شما آماده اتصال به ربات است');
    }catch(ex){out.innerHTML=`<span class="badge disabled">${esc(ex.message)}</span>`;toast(ex.message,'err')}
    finally{b.disabled=false}
  });
}

/* ───── 1-Click Backup Restore (.sqlite) from Settings ───── */
function triggerRestoreBackup(){
  const inp=document.createElement('input');
  inp.type='file';inp.accept='.sqlite,.db,application/x-sqlite3,application/octet-stream';
  inp.onchange=guard(async()=>{
    const file=inp.files?.[0];if(!file)return;
    if(file.size>25*1024*1024)throw new Error('حجم فایل حداکثر ۲۵ مگابایت است.');

    const b64=await new Promise((res,rej)=>{
      const rd=new FileReader();
      rd.onload=()=>res(String(rd.result).split(',',2)[1]||'');
      rd.onerror=()=>rej(new Error('خواندن فایل ممکن نشد.'));
      rd.readAsDataURL(file);
    });
    const p=await api('backup_preview',{data:b64});
    const c=p.counts;
    if(!confirm(['پشتیبان سالم است · '+file.name,'آخرین رویداد مالی: '+(p.last_event?jts(p.last_event):'ندارد'),
      fn(c.accounts)+' حساب · '+fn(c.resellers)+' همکار · '+fn(c.payments)+' پرداخت · '+fn(c.events)+' رویداد',
      'دیتابیس فعلی با این نسخه جایگزین شود؟'].join('\n')))return;
    await api('backup_restore',{data:b64,hash:p.hash});
    toast('پشتیبان با موفقیت بازیابی شد! در حال بارگذاری مجدد…');
    setTimeout(()=>location.reload(),900);
  });
  inp.click();
}

/* ───── Lightweight Persian Jalali Calendar Picker (تقویم شمسی + دکمه ۳۰ روزه) ───── */
const J_MONTHS=['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
function g2j(gy,gm,gd){
  const gdm=[0,31,59,90,120,151,181,212,243,273,304,334];
  let jy=gy<=1600?0:979;gy-=gy<=1600?621:1600;
  const gy2=gm>2?gy+1:gy;
  let days=365*gy+Math.floor((gy2+3)/4)-Math.floor((gy2+99)/100)+Math.floor((gy2+399)/400)-80+gd+gdm[gm-1];
  jy+=33*Math.floor(days/12053);days%=12053;
  jy+=4*Math.floor(days/1461);days%=1461;
  if(days>365){jy+=Math.floor((days-1)/365);days=(days-1)%365}
  const jm=days<186?1+Math.floor(days/31):7+Math.floor((days-186)/30);
  const jd=1+(days<186?days%31:(days-186)%30);
  return [jy,jm,jd];
}
function j2g(jy,jm,jd){
  let gy=jy<=979?621:1600;jy-=jy<=979?0:979;
  let days=365*jy+Math.floor(jy/33)*8+Math.floor((jy%33+3)/4)+78+jd+(jm<7?(jm-1)*31:(jm-7)*30+186);
  gy+=400*Math.floor(days/146097);days%=146097;
  if(days>36524){gy+=100*Math.floor(--days/36524);days%=36524;if(days>=365)days++}
  gy+=4*Math.floor(days/1461);days%=1461;
  if(days>365){gy+=Math.floor((days-1)/365);days=(days-1)%365}
  let gd=days+1;
  const sal=[0,31,(gy%4===0&&gy%100!==0)||gy%400===0?29:28,31,30,31,30,31,31,30,31,30,31];
  let gm=0;while(gm<13&&gd>sal[gm]){gd-=sal[gm];gm++}
  return [gy,gm,gd];
}
function isoFromG(gy,gm,gd){return String(gy).padStart(4,'0')+'-'+String(gm).padStart(2,'0')+'-'+String(gd).padStart(2,'0')}
function jLabelFromIso(iso){
  if(!iso||!/^\d{4}-\d{2}-\d{2}$/.test(iso))return '';
  const [gy,gm,gd]=iso.split('-').map(Number);
  const [jy,jm,jd]=g2j(gy,gm,gd);
  return `${fn(jd)} ${J_MONTHS[jm-1]} ${fn(jy)}`;
}
function jalaliDaysInMonth(jy,jm){
  if(jm<=6)return 31;
  if(jm<=11)return 30;
  const [gy,gm,gd]=j2g(jy,12,30);
  const [cy,cm,cd]=g2j(gy,gm,gd);
  return cy===jy&&cm===12&&cd===30?30:29;
}

function jalaliPickerHtml(id,initialIso='',baseExpireIso=''){
  return `<div class="jcal-wrap" data-jcal="${id}" data-base="${esc(baseExpireIso||'')}">
    <input type="hidden" id="${id}" value="${esc(initialIso||'')}">
    <div class="jcal-display-row">
      <input type="text" class="jcal-show" readonly value="${esc(jLabelFromIso(initialIso))}" placeholder="انتخاب از تقویم شمسی یا دکمه ۳۰ روزه…">
      <button type="button" class="btn s jcal-toggle">تقویم شمسی</button>
    </div>
    <div class="vol-presets" style="margin-top:6px">
      <button type="button" class="vol-chip" data-jadd="30">+ ۳۰ روز</button>
      <button type="button" class="vol-chip" data-jadd="60">+ ۶۰ روز</button>
      <button type="button" class="vol-chip" data-jadd="90">+ ۹۰ روز</button>
      <button type="button" class="vol-chip" data-jadd="7">+ ۷ روز</button>
      <button type="button" class="vol-chip" data-jadd="0">پاک</button>
    </div>
    <div class="jcal-pop" hidden></div>
  </div>`;
}

function bindJalaliPicker(root,id,onChange){
  const wrap=root.querySelector(`[data-jcal="${id}"]`);
  if(!wrap)return;
  const hid=$('#'+id,wrap),show=$('.jcal-show',wrap),pop=$('.jcal-pop',wrap),tog=$('.jcal-toggle',wrap);
  let [curY,curM]=g2j(...dateForField(Date.now()/1000).split('-').map(Number));
  if(hid.value&&/^\d{4}-\d{2}-\d{2}$/.test(hid.value)){
    const [gy,gm,gd]=hid.value.split('-').map(Number);
    [curY,curM]=g2j(gy,gm,gd);
  }
  const setIso=iso=>{
    hid.value=iso||'';
    show.value=jLabelFromIso(iso);
    wrap.querySelectorAll('[data-jadd]').forEach(b=>b.classList.remove('on'));
    if(iso&&/^\d{4}-\d{2}-\d{2}$/.test(iso)){
      const [gy,gm,gd]=iso.split('-').map(Number);
      [curY,curM]=g2j(gy,gm,gd);
    }
    if(onChange)onChange(hid.value);
  };
  const draw=()=>{
    const dim=jalaliDaysInMonth(curY,curM);
    const [fgY,fgM,fgD]=j2g(curY,curM,1);
    const firstWd=(new Date(fgY,fgM-1,fgD).getDay()+1)%7; // Saturday = 0
    const selIso=hid.value;
    let cells='';
    for(let i=0;i<firstWd;i++)cells+='<span class="jcal-empty"></span>';
    for(let d=1;d<=dim;d++){
      const [gy,gm,gd]=j2g(curY,curM,d);
      const iso=isoFromG(gy,gm,gd);
      cells+=`<button type="button" class="jcal-day ${iso===selIso?'on':''}" data-jiso="${iso}">${fn(d)}</button>`;
    }
    pop.innerHTML=`<div class="jcal-head">
      <button type="button" class="btn s" data-jnav="-1">ماه قبل</button>
      <strong>${J_MONTHS[curM-1]} ${fn(curY)}</strong>
      <button type="button" class="btn s" data-jnav="1">ماه بعد</button>
    </div>
    <div class="jcal-wds"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>
    <div class="jcal-grid">${cells}</div>`;
    pop.querySelectorAll('[data-jnav]').forEach(b=>b.onclick=()=>{
      curM+=+b.dataset.jnav;
      if(curM<1){curM=12;curY--}else if(curM>12){curM=1;curY++}
      draw();
    });
    pop.querySelectorAll('[data-jiso]').forEach(b=>b.onclick=()=>{
      setIso(b.dataset.jiso);pop.hidden=true;
    });
  };
  tog.onclick=()=>{pop.hidden=!pop.hidden;if(!pop.hidden)draw()};
  show.onclick=()=>{pop.hidden=!pop.hidden;if(!pop.hidden)draw()};
  wrap.querySelectorAll('[data-jadd]').forEach(b=>b.onclick=()=>{
    const days=+b.dataset.jadd;
    if(!days){setIso('');pop.hidden=true;return}
    const baseStr=wrap.dataset.base;
    const baseMs=baseStr?Math.max(Date.now(),Date.parse(baseStr)||Date.now()):Date.now();
    setIso(dateForField((baseMs+days*86400000)/1000));
    b.classList.add('on');
    pop.hidden=true;
  });
}

