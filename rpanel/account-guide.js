const accountTerms=[
  ['جزئیات','وضعیت اشتراک، حجم مصرف‌شده و باقیمانده، تاریخ ساخت و انقضا، یادداشت و آخرین فعالیت.'],
  ['گروه‌ها','تعیین می‌کنند کدام ورودی‌ها و گزینه‌های اتصال در اشتراک مشتری قابل استفاده‌اند.'],
  ['قالب کاربر','تنظیم آماده پنل مادر برای حجم، مدت، گروه‌ها و گزینه‌های اشتراک. قالب کاربر با پلن فروش داخلی همکاران جداست.'],
  ['قالب کلاینت','فرمت و ساختار خروجی اشتراک برای برنامه‌هایی مثل Clash یا Sing-box را تعیین می‌کند.'],
  ['تنظیمات پروکسی','مقادیر اختصاصی پروتکل‌های یک اکانت، مثل شناسه VLESS یا روش رمزنگاری Shadowsocks.'],
  ['کلاینت‌ها','سابقه برنامه‌هایی که لینک اشتراک را دریافت یا به‌روزرسانی کرده‌اند، همراه با زمان و اطلاعات ثبت‌شده درخواست.'],
  ['شناسه دستگاه (HWID)','شناسه‌ای که برنامه سازگار هنگام دریافت اشتراک می‌فرستد. پاسارگاد از آن برای ثبت دستگاه و اعمال سقف دستگاه استفاده می‌کند.'],
  ['پلن بعدی','سهمیه و اعتبار آماده برای دوره بعد. مطابق تنظیمات پنل مادر با پایان دوره، اتمام حجم یا فعال‌سازی مدیر می‌تواند شروع شود.'],
];

const accountHelp=(title,body)=>`<aside class="account-help"><div class="account-help-icon" aria-hidden="true">${ic('info')}</div><div><strong>${title}</strong><p>${body}</p></div></aside>`;
const dateFromApi=value=>{
  if(!value)return '—';
  const ts=typeof value==='number'?value:Date.parse(value)/1000;
  return Number.isFinite(ts)?jts(ts):'—';
};

function accountGlossary(){
  return `<details class="card account-glossary"><summary>${ic('info')} راهنمای فارسی بخش‌های اکانت</summary><dl>${accountTerms.map(([term,meaning])=>`<div><dt>${term}</dt><dd>${meaning}</dd></div>`).join('')}</dl></details>`;
}

function accountAccess(el,u,j,owner,run){
  const ids=(Array.isArray(u.group_ids)?u.group_ids:[]).map(Number).filter(x=>x>0);
  const pid=u.panel_id||DEFAULT_PANEL;
  el.className='account-detail-grid';
  el.innerHTML=`<section class="card"><h3>گروه‌های دسترسی</h3>
   ${accountHelp('گروه چه کاری می‌کند؟','مثلاً اگر گروه «پایه» به دو ورودی دسترسی داشته باشد، اشتراک مشتری از همان ورودی‌ها کانفیگ می‌گیرد. تغییر گروه می‌تواند گزینه‌های اتصال مشتری را تغییر دهد.')}
   <div id="assignedGroups"><p class="sub">در حال دریافت نام گروه‌ها…</p></div></section>
   <section class="card"><h3>قالب‌های کاربر پنل مادر</h3>
   ${accountHelp('قالب کاربر کجا به درد می‌خورد؟','مثلاً یک قالب «۳۰ گیگ، ۳۰ روز» حجم، مدت و گروه‌های اولیه را یکجا تعیین می‌کند. پلن فروش داخل پنل همکاری برای فرایند فروش و محاسبه حساب همکار تعریف می‌شود.')}
   ${owner?'<div id="motherTemplateRows"><p class="sub">در حال دریافت قالب‌ها…</p></div>':'<p class="sub">فهرست قالب‌های پنل مادر در حساب مدیر نمایش داده می‌شود.</p>'}</section>`;
  const groupBox=$('#assignedGroups',el);
  api('groups',{panel_id:pid}).then(({groups})=>{
    if(!el.isConnected)return;
    const byId=new Map(groups.map(g=>[+g.id,g]));
    const title=id=>byId.get(id)?.name||'گروه '+fn(id);
    groupBox.innerHTML=`<h4>گروه‌های فعلی اکانت</h4><div class="account-tag-row">${ids.map(id=>`<span class="tag">${esc(title(id))}</span>`).join('')||'<span class="sub">گروهی گزارش نشده است.</span>'}</div>
      ${can('groups_edit')&&groups.length?'<button class="btn s" id="changeUserGroups">ویرایش گروه‌ها</button><div id="userGroupsEditor"></div>':''}`;
    if(can('groups_edit')&&groups.length)$('#changeUserGroups',el).onclick=()=>{
      const editor=$('#userGroupsEditor',el);
      editor.innerHTML=`<div class="group-options">${groups.map(g=>`<label><input type="checkbox" value="${+g.id}" ${ids.includes(+g.id)?'checked':''}><span>${esc(g.name)}</span></label>`).join('')}</div><button class="btn p" id="saveUserGroups">ذخیره گروه‌ها</button>`;
      $('#saveUserGroups',editor).onclick=run('user_edit',()=>{
        const selected=[...editor.querySelectorAll('input:checked')].map(x=>+x.value);
        const group_ids=[...new Set([...ids.filter(id=>!byId.has(id)),...selected])];
        if(!group_ids.length)throw new Error('حداقل یک گروه را انتخاب کن.');
        return {group_ids};
      },'گروه‌های اکانت ثبت شدند');
    };
  }).catch(e=>{
    if(el.isConnected)groupBox.innerHTML=`<p class="sub">${esc(e.message)}</p><div class="account-tag-row">${ids.map(id=>`<span class="tag">گروه ${fn(id)}</span>`).join('')}</div>`;
  });
  if(!owner)return;
  const box=$('#motherTemplateRows',el);
  const show=async offset=>{
    box.innerHTML='<p class="sub">در حال دریافت قالب‌ها…</p>';
    try{
      const data=await api('mother_templates',{offset,panel_id:pid});
      if(!el.isConnected)return;
      box.innerHTML=`<div class="account-template-list">${data.templates.map(t=>`<article><strong>${esc(t.name||'قالب '+fn(t.id))}</strong>${t.is_disabled?' <span class="badge disabled">غیرفعال</span>':''}
      ${data.details?`<span class="sub">${templateVolume(t.data_limit)} · ${templateDays(t.expire_duration)}${t.hwid_limit==null?'':' · '+(+t.hwid_limit===0?'بدون سقف دستگاه':fn(t.hwid_limit)+' دستگاه')}</span>`:''}</article>`).join('')||'<p class="sub">قالبی در این سرور تعریف نشده است.</p>'}</div>
      ${data.more||offset?`<div class="account-mini-pager"><button class="btn s" id="templatePrev" ${offset?'':'disabled'}>قبلی</button><button class="btn s" id="templateNext" ${data.more?'':'disabled'}>بعدی</button></div>`:''}`;
      if($('#templatePrev',box))$('#templatePrev',box).onclick=()=>show(Math.max(0,offset-data.limit));
      if($('#templateNext',box))$('#templateNext',box).onclick=()=>show(offset+data.limit);
    }catch(e){if(el.isConnected)box.textContent=e.message}
  };
  show(0);
}

const templateVolume=x=>x==null?'حجم تعیین نشده':+x===0?'حجم نامحدود':gb(x);
const templateDays=x=>{
  if(x==null)return 'مدت تعیین نشده';
  const n=+x;if(!Number.isFinite(n))return 'مدت نامشخص';
  if(n===0)return 'مدت نامحدود';
  return n%86400===0?fn(n/86400)+' روز':n%3600===0?fn(n/3600)+' ساعت':fn(Math.round(n/60))+' دقیقه';
};
const proxyTypes=[
  ['vless','VLESS','شناسه اختصاصی کاربر','id'],
  ['vmess','VMess','شناسه اختصاصی کاربر','id'],
  ['trojan','Trojan','رمز احراز هویت','password'],
  ['shadowsocks','Shadowsocks','رمز اتصال و روش رمزنگاری','password'],
  ['hysteria','Hysteria','کد احراز هویت','auth'],
  ['masque','MASQUE','رمز احراز هویت','password'],
  ['wireguard','WireGuard','کلید و آدرس همتا','public_key'],
];

function accountProxy(el,u){
  const settings=u.proxy_settings??{};
  const present=proxyTypes.filter(([key])=>settings[key]&&typeof settings[key]==='object'&&Object.keys(settings[key]).length);
  el.innerHTML=`<section class="card"><h3>تنظیمات پروکسی اکانت</h3>
   ${accountHelp('فرق تنظیم پروکسی و گروه چیست؟','گروه ورودی‌های دردسترس اشتراک را تعیین می‌کند. تنظیم پروکسی مشخص می‌کند این اکانت برای هر پروتکل با چه شناسه، رمز یا تنظیم اختصاصی احراز هویت شود.')}
   ${can('proxy_view')?`<div class="account-proxy-list">${present.map(([id,label,desc,key])=>{
      const d=settings[id];
      const meta=id==='shadowsocks'&&d.method?'روش رمزنگاری · '+d.method:id==='wireguard'&&Array.isArray(d.peer_ips)?'تعداد آدرس همتا · '+fn(d.peer_ips.length):d[key]?'مقدار اختصاصی ثبت شده':'مقدار اختصاصی گزارش نشده';
      return `<article><strong dir="ltr">${label}</strong><span>${desc}</span><small class="sub">${esc(meta)}</small></article>`;
   }).join('')||'<p class="sub">مقدار اختصاصی در پاسخ پنل مادر گزارش نشد.</p>'}</div>`:'<p class="sub">وضعیت فیلدهای اختصاصی در حساب مدیر نمایش داده می‌شود.</p>'}
   </section>`;
}

function accountNextPlan(el,u){
  const p=u.next_plan,hasPlan=p&&typeof p==='object'&&(p.user_template_id!=null||p.expire!=null||p.data_limit!=null);
  el.innerHTML=`<section class="card"><h3>پلن بعدی</h3>
   ${accountHelp('پلن بعدی چطور به کار می‌آید؟','یک دوره جدید با حجم و مدت مشخص از قبل آماده می‌شود تا بعد از پایان دوره فعلی طبق رفتار پنل مادر فعال شود.')}
   ${!can('next_plan')?'<p class="sub">مجوز مشاهده پلن بعدی لازم است.</p>':!hasPlan?'<p class="sub">برای این اکانت پلن بعدی ثبت نشده است.</p>':`<dl class="account-facts">
    <div><dt>روش تعریف</dt><dd>${p.user_template_id?'قالب کاربر، شماره '+fn(p.user_template_id):'حجم و مدت دستی'}</dd></div>
    ${p.user_template_id?'':`<div><dt>سقف حجم دوره جدید</dt><dd>${templateVolume(p.data_limit)}</dd></div><div><dt>اعتبار از زمان فعال‌شدن</dt><dd>${templateDays(p.expire)}</dd></div>`}
    <div><dt>انتقال حجم باقی‌مانده</dt><dd>${p.add_remaining_traffic?'فعال':'غیرفعال'}</dd></div></dl>`}
   </section>`;
}

function identifyClient(agent){
  const rules=[
    ['Happ',/\bHapp(?=[/\s;]|$)/i],['Hiddify',/hiddify/i],['v2rayNG',/v2rayng/i],['v2rayN',/v2rayn\b/i],
    ['v2RayTun',/v2raytun/i],['Streisand',/streisand/i],['V2Box',/v2box/i],['Shadowrocket',/shadowrocket/i],
    ['Clash',/clash(?:[\s/-]|$)/i],['sing-box',/sing[- ]?box/i],['NekoBox',/nekobox/i],['Karing',/karing/i]
  ];
  const known=rules.find(([,test])=>test.test(agent));
  const match=known?agent.match(known[1]):null;
  const version=match?agent.slice(match.index+match[0].length).match(/^[ /-]*v?(\d+(?:\.\d+){0,4})/i)?.[1]:'';
  const os=/Android/i.test(agent)?'Android':/iPhone|iPad|\biOS\b/i.test(agent)?'iOS':/Windows/i.test(agent)?'Windows':/macOS|Macintosh/i.test(agent)?'macOS':/Linux/i.test(agent)?'Linux':'';
  const title=known?known[0]:/Mozilla|Chrome|Safari|Firefox/i.test(agent)?'مرورگر':'برنامه شناسایی‌نشده';
  return {title,version,os};
}

function accountClients(el,u){
  el.innerHTML=`<section class="card"><h3>کلاینت‌های اشتراک</h3>
  ${accountHelp('کلاینت یعنی چه؟','برنامه‌ای مانند Happ، Hiddify یا v2rayNG است که از لینک اشتراک کانفیگ دریافت می‌کند. این فهرست درخواست‌های دریافت و به‌روزرسانی ثبت‌شده را نشان می‌دهد.')}
  ${can('clients')?'<div id="clientHistory" aria-live="polite"></div>':'<p class="sub">سابقه کلاینت‌ها در حساب مدیر نمایش داده می‌شود.</p>'}</section>`;
  if(!can('clients'))return;
  const box=$('#clientHistory',el);
  const show=async offset=>{
    box.innerHTML='<p class="sub">در حال دریافت سابقه کلاینت‌ها…</p>';
    try{
      const data=await api('user_clients',{username:u.username,panel_id:u.panel_id,offset});
      if(!el.isConnected)return;
      box.innerHTML=`<div class="account-client-head"><strong>درخواست‌های ثبت‌شده</strong><span class="sub">${fn(data.count)} رکورد</span></div>
       <div class="account-client-grid">${data.updates.map(x=>{
         const info=identifyClient(x.agent);
         return `<article class="account-client-record"><div class="account-client-label">${ic('phone')}<div><b>${esc(info.title)} ${info.version?esc(info.version):''}</b><span class="sub">${esc(info.os||'سیستم‌عامل نامشخص')} · ${esc(dateFromApi(x.created_at))}</span></div></div>
         <span class="tag">${x.has_hwid?'شناسه دستگاه همراه درخواست بوده':'شناسه دستگاه گزارش نشده'}</span>
         ${x.agent||x.ip?`<details><summary class="sub" style="cursor:pointer">جزئیات درخواست</summary>${x.ip?`<div class="sub">آدرس IP · <bdi>${esc(x.ip)}</bdi></div>`:''}${x.agent?`<code dir="ltr">${esc(x.agent)}</code>`:''}</details>`:''}</article>`;
       }).join('')||'<p class="sub">درخواست ثبت‌شده‌ای برای این اشتراک پیدا نشد.</p>'}</div>
       ${data.count>data.limit?`<div class="account-mini-pager"><button class="btn s" id="clientPrev" ${offset?'':'disabled'}>قبلی</button><span class="sub">صفحه ${fn(Math.floor(offset/data.limit)+1)} از ${fn(Math.ceil(data.count/data.limit))}</span><button class="btn s" id="clientNext" ${offset+data.limit>=data.count?'disabled':''}>بعدی</button></div>`:''}`;
      if($('#clientPrev',box))$('#clientPrev',box).onclick=()=>show(Math.max(0,offset-data.limit));
      if($('#clientNext',box))$('#clientNext',box).onclick=()=>show(offset+data.limit);
    }catch(e){if(el.isConnected)box.textContent=e.message}
  };
  show(0);
}
