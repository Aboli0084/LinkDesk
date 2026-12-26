<?php
// Customer subscription page (Mobile-First v20). Variables from index.php: $SUB (array|null), $BRAND_ARR
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$color = preg_match('/^#[0-9a-fA-F]{6}$/', $BRAND_ARR['color']) ? $BRAND_ARR['color'] : '#00d8f0';
$support = (string)$BRAND_ARR['support'];
if ($support !== '' && !preg_match('#^(https?://|tg://|mailto:)#i', $support)) $support = 'https://t.me/' . ltrim($support, '@');
$renewLink = $support;
if ($SUB && $support !== '') {
    $pLabel = (string)($SUB['panel_name'] ?? '');
    $renewText = 'سلام، قصد تمدید یا افزایش حجم اشتراک ' . $SUB['username'] . ($pLabel !== '' ? ' (' . $pLabel . ')' : '') . ' را دارم.';
    if (preg_match('#^https?://t\.me/([A-Za-z0-9_]+)$#i', $support, $tm)) {
        $renewLink = 'https://t.me/' . $tm[1] . '?text=' . rawurlencode($renewText);
    } elseif (preg_match('#^https?://wa\.me/(\d+)#i', $support, $wm)) {
        $renewLink = 'https://wa.me/' . $wm[1] . '?text=' . rawurlencode($renewText);
    }
}
$logo = (string)$BRAND_ARR['logo'];
$bname = (string)$BRAND_ARR['name'];
function fmtb(int $b): string {
    $s = $b >= 1073741824 ? number_format($b / 1073741824, 2) . ' GB' : ($b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format($b / 1024, 0) . ' KB');
    return '<bdi dir="ltr">' . $s . '</bdi>';
}
$labels = ['active' => 'فعال', 'disabled' => 'غیرفعال', 'expired' => 'منقضی', 'limited' => 'اتمام حجم', 'on_hold' => 'در انتظار اتصال'];
if ($SUB) {
    $used = (int)$SUB['used']; $limit = (int)$SUB['limit'];
    $pct = $limit > 0 ? min(100, $used / $limit * 100) : 0;
    $exp = $SUB['expire'] ? strtotime($SUB['expire']) : null;
    $left = $exp ? (int)ceil(($exp - time()) / 86400) : null;
    $st = (string)$SUB['status'];
    $alert = null;
    if ($st === 'limited') $alert = ['bad', 'حجم اشتراک شما به پایان رسیده است. برای افزایش حجم یا تمدید با پشتیبانی در ارتباط باشید.'];
    elseif ($st === 'expired') $alert = ['bad', 'مهلت زمانی اشتراک شما به پایان رسیده است. برای تمدید با پشتیبانی تماس بگیرید.'];
    elseif ($st === 'disabled') $alert = ['bad', 'این اشتراک موقتاً غیرفعال است. برای بررسی با پشتیبانی تماس بگیرید.'];
    elseif ($st === 'on_hold') $alert = ['warn', 'اشتراک شما آماده است و با اولین اتصال، شمارش مهلت آن آغاز می‌شود.'];
    elseif ($limit > 0 && $pct >= 90) $alert = ['warn', 'بیش از ۹۰٪ حجم اشتراک مصرف شده است. پیش از قطع سرویس نسبت به تمدید اقدام کنید.'];
    elseif ($left !== null && $left >= 0 && $left <= 3) $alert = ['warn', 'تنها ' . $left . ' روز تا پایان اعتبار اشتراک باقی مانده است.'];
    $gcol = ($pct >= 95 || in_array($st, ['limited', 'expired', 'disabled'], true)) ? 'var(--bad)' : ($pct >= 80 ? 'var(--warn)' : 'var(--ac)');
    $C = 2 * M_PI * 54; $off = $C * (1 - $pct / 100);
}
?><!doctype html>
<html lang="fa" dir="rtl">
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
<title><?= $h($bname) ?><?= $SUB ? ' · ' . $h($SUB['username']) : '' ?></title>
<style>
@font-face{font-family:Vazirmatn;src:url(assets/vazirmatn.woff2) format("woff2");font-weight:100 900;font-display:swap}
:root{
  --ac:<?= $color ?>;
  --bg:#070b14;--card:#0b1329;--card2:#111c38;--bezel:rgba(255,255,255,.08);--line:rgba(148,163,184,.14);
  --tx:#f1f5f9;--mut:#94a3b8;--ok:#2dd4a0;--bad:#fb7185;--warn:#fbbf24;
  --ease-out:cubic-bezier(0.23,1,0.32,1);
}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;overflow-x:clip}
body{
  background-color:var(--bg);
  background-image:radial-gradient(760px 340px at 50% -90px,color-mix(in srgb,var(--ac) 18%,transparent),transparent 72%);
  color:var(--tx);
  font:14px/1.65 Vazirmatn,Tahoma,system-ui,sans-serif;
  min-height:100dvh;
}
b,strong,.num{font-variant-numeric:tabular-nums}
svg{width:19px;height:19px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex:none}
.w{max-width:520px;margin:0 auto;padding:max(14px,env(safe-area-inset-top)) 14px 104px}
@media(min-width:860px){.w{max-width:860px;padding-bottom:44px}.bento{display:grid;grid-template-columns:minmax(0,0.95fr) minmax(0,1.15fr);gap:14px;align-items:start}.dock{display:none}}

.hd{display:flex;align-items:center;gap:12px;padding:4px 2px 14px}
.hd .mk{
  width:44px;height:44px;border-radius:13px;
  background:var(--card2);border:1px solid var(--bezel);
  display:grid;place-items:center;color:#fff;font-weight:800;font-size:18px;overflow:hidden;flex:none
}
.hd .mk img{width:100%;height:100%;object-fit:cover}
.hd h1{font-size:16.5px;font-weight:800;margin:0;line-height:1.3}
.hd span{color:var(--mut);font-size:12px}

.card{
  background:linear-gradient(180deg,color-mix(in srgb,var(--card2) 45%,var(--card)),var(--card));
  border:1px solid var(--bezel);
  box-shadow:inset 0 1px 0 rgba(255,255,255,.06),0 12px 28px -10px rgba(2,6,23,.65);
  border-radius:18px;padding:15px;margin-bottom:12px
}
.card h2{font-size:14px;font-weight:750;margin:0 0 12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.card h2 svg{color:var(--ac)}

.alert{display:flex;gap:10px;align-items:flex-start;border-radius:14px;padding:12px 14px;margin-bottom:12px;font-size:13px;border:1px solid}
.alert.bad{background:color-mix(in srgb,var(--bad) 12%,var(--card));border-color:color-mix(in srgb,var(--bad) 38%,transparent);color:var(--bad)}
.alert.warn{background:color-mix(in srgb,var(--warn) 12%,var(--card));border-color:color-mix(in srgb,var(--warn) 38%,transparent);color:var(--warn)}
.alert p{margin:0;color:var(--tx)}

.top{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.name{font-weight:800;font-size:17px;direction:ltr;unicode-bidi:plaintext;overflow:hidden;text-overflow:ellipsis;max-width:100%}
.badge{padding:2px 10px;border-radius:99px;font-size:11.5px;font-weight:700;background:var(--card2);border:1px solid var(--line);white-space:nowrap}
.badge.active{background:color-mix(in srgb,var(--ok) 15%,transparent);border-color:color-mix(in srgb,var(--ok) 32%,transparent);color:var(--ok)}
.badge.disabled,.badge.expired,.badge.limited{background:color-mix(in srgb,var(--bad) 15%,transparent);border-color:color-mix(in srgb,var(--bad) 32%,transparent);color:var(--bad)}
.badge.on_hold{background:color-mix(in srgb,var(--warn) 16%,transparent);border-color:color-mix(in srgb,var(--warn) 35%,transparent);color:var(--warn)}

.ring{position:relative;width:162px;height:162px;margin:10px auto 6px}
.ring svg{width:162px;height:162px;transform:rotate(-90deg);stroke-width:10}
.ring .t{position:absolute;inset:0;display:grid;place-items:center;text-align:center;line-height:1.35}
.ring b{font-size:28px;font-weight:800;display:block}
.ring small{color:var(--mut);font-size:11.5px;display:block}
.ring .arc{transition:stroke-dashoffset 850ms var(--ease-out)}
.sum{display:flex;justify-content:space-between;color:var(--mut);font-size:12px;padding:4px 4px 0}

.tiles{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:12px}
.tile{background:var(--card);border:1px solid var(--bezel);border-radius:14px;padding:10px 6px;text-align:center;min-width:0}
.tile span{display:block;color:var(--mut);font-size:10.5px}
.tile b{display:block;font-size:13px;font-weight:750;margin-top:2px;line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* OS Switcher Tabs (Android / iPhone) */
.os-tabs{display:grid;grid-template-columns:1fr 1fr;gap:4px;background:var(--bg);border:1px solid var(--line);border-radius:12px;padding:3px;margin-bottom:12px}
.os-tab{border:0;background:transparent;color:var(--mut);padding:8px 10px;border-radius:9px;font:inherit;font-size:12.5px;font-weight:700;cursor:pointer;transition:background-color 150ms ease,color 150ms ease}
.os-tab.on{background:color-mix(in srgb,var(--ac) 18%,var(--card2));color:var(--ac);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--ac) 34%,transparent)}

/* Primary Connect + Download Row */
.hero-connect{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;align-items:stretch;margin-bottom:12px}
.btn{
  display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;
  background:var(--ac);color:#04131a;border-radius:13px;padding:12px 14px;font:inherit;font-size:13.5px;font-weight:800;
  cursor:pointer;text-decoration:none;white-space:nowrap;transition:transform 140ms var(--ease-out)
}
.btn:active{transform:scale(.97)}
.btn.s{background:var(--card2);color:var(--tx);border:1px solid var(--line);font-weight:650}
.btn.full{width:100%}
.btn.big{padding:13px 14px;font-size:14.5px;box-shadow:0 8px 22px -4px color-mix(in srgb,var(--ac) 40%,transparent)}

/* App List Rows: Connect on Right + Direct Download on Left */
.app-rows{display:grid;gap:8px}
.app-row{
  display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;align-items:center;
  background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:8px 10px
}
.app-connect{
  display:flex;align-items:center;gap:10px;min-width:0;color:var(--tx);text-decoration:none;padding:2px 0
}
.app-ico{
  width:36px;height:36px;border-radius:10px;background:color-mix(in srgb,var(--ac) 14%,var(--card2));
  border:1px solid color-mix(in srgb,var(--ac) 28%,transparent);color:var(--ac);
  display:grid;place-items:center;font-weight:800;font-size:12px;flex:none
}
.app-info{min-width:0}
.app-info b{display:block;font-size:13.5px;line-height:1.25}
.app-info small{display:block;color:var(--mut);font-size:11px;line-height:1.3}
.app-btns{display:flex;align-items:center;gap:6px;flex:none}
.app-btns a{
  display:inline-flex;align-items:center;justify-content:center;gap:4px;
  padding:7px 10px;border-radius:10px;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap
}
.app-btns .go-app{background:color-mix(in srgb,var(--ac) 16%,var(--card2));border:1px solid color-mix(in srgb,var(--ac) 35%,transparent);color:var(--ac)}
.app-btns .dl-app{background:var(--card2);border:1px solid var(--line);color:var(--tx)}

/* Clean Subscription Link Input + Copy (No Broken Code Truncation) */
.lk-box{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;align-items:center;margin-bottom:10px}
.lk-inp{
  width:100%;min-width:0;direction:ltr;text-align:left;
  background:var(--bg);border:1px solid var(--line);border-radius:12px;
  padding:10px 12px;color:var(--tx);font:12.5px/1.4 ui-monospace,Consolas,monospace;
  outline:0;overflow:hidden;text-overflow:ellipsis
}
.lk-inp:focus{border-color:var(--ac)}

#qrw{display:none;margin-top:12px;text-align:center}#qrw.on{display:block}
#qr{display:inline-grid;place-items:center;padding:12px;background:#fff;border-radius:15px}

.sup{display:flex;align-items:center;gap:11px}
.sup .ic{width:40px;height:40px;border-radius:12px;background:color-mix(in srgb,var(--ac) 16%,transparent);color:var(--ac);display:grid;place-items:center;flex:none}
.sup>div:not(.ic){flex:1;min-width:0}
.sup b{display:block;font-size:13.5px}.sup small{color:var(--mut);font-size:11.5px}
.sup a{background:var(--ac);color:#04131a;text-decoration:none;border-radius:11px;padding:8px 13px;font-size:12.5px;font-weight:800;white-space:nowrap}

.nf{text-align:center;padding:34px 16px}.nf h2{justify-content:center;font-size:17px}
.mut{color:var(--mut);font-size:12px}

.dock{
  position:fixed;left:0;right:0;bottom:0;
  background:color-mix(in srgb,var(--card) 92%,transparent);
  backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);
  border-top:1px solid var(--line);
  padding:9px 14px max(10px,env(safe-area-inset-bottom));
  z-index:40;transition:transform 240ms var(--ease-out)
}
.dock .in{max-width:520px;margin:0 auto;display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:10px}
.dock small{display:block;color:var(--mut);font-size:10.5px;line-height:1.25}
.dock b{font-size:14px}
.dock.hid{transform:translateY(115%)}

.toast{
  position:fixed;bottom:76px;left:50%;transform:translateX(-50%) translateY(10px);
  background:var(--card2);border:1px solid var(--ac);color:var(--tx);padding:9px 16px;border-radius:12px;
  font-size:13px;font-weight:650;opacity:0;visibility:hidden;transition:opacity 180ms ease,transform 180ms var(--ease-out);z-index:60
}
.toast.on{opacity:1;visibility:visible;transform:translateX(-50%) translateY(0)}
</style>
</head>
<body><div class="w">
<div class="hd">
  <div class="mk"><?php if ($logo !== ''): ?><img src="<?= $h($logo) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><img src="assets/logo.png" alt=""><?php endif; ?></div>
  <div><h1><?= $h($bname) ?></h1><span>اتصال مستقیم و وضعیت اشتراک موبایل</span></div>
</div>

<?php if (!$SUB): ?>
<div class="card nf">
  <h2><?= !empty($temporary) ? 'سرویس موقتاً در دسترس نیست' : 'لینک اشتراک معتبر نیست' ?></h2>
  <p class="mut"><?= !empty($temporary) ? 'چند دقیقه دیگر دوباره تلاش کنید.' : 'این لینک وجود ندارد یا تعویض شده است. لینک جدید را از پشتیبانی دریافت کنید.' ?></p>
  <?php if ($support !== ''): ?><a class="btn" style="max-width:240px;margin:14px auto 0" href="<?= $h($support) ?>" rel="noopener">ارتباط با پشتیبانی</a><?php endif; ?>
</div>
<?php else: ?>

<?php if ($alert): ?><div class="alert <?= $alert[0] ?>"><svg viewBox="0 0 24 24"><path d="M12 3l10 18H2zM12 10v5M12 18h.01"/></svg><p><?= $h($alert[1]) ?></p></div><?php endif; ?>

<div class="bento">
  <div>
    <div class="card">
      <div class="top">
        <span class="name"><?= $h($SUB['username']) ?></span>
        <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">
          <?php if (!empty($SUB['panel_name'])): ?><span class="badge" style="color:var(--ac);border-color:color-mix(in srgb,var(--ac) 35%,transparent)"><?= $h($SUB['panel_name']) ?></span><?php endif; ?>
          <span class="badge <?= $h($st) ?>"><?= $h($labels[$st] ?? $st) ?></span>
        </div>
      </div>
      <div class="ring">
        <svg viewBox="0 0 132 132"><circle cx="66" cy="66" r="54" stroke="var(--line)"/><circle class="arc" cx="66" cy="66" r="54" stroke="<?= $gcol ?>" stroke-dasharray="<?= round($C, 2) ?>" stroke-dashoffset="<?= round($C, 2) ?>" data-off="<?= round($off, 2) ?>"/></svg>
        <div class="t"><div><b><?= $limit > 0 ? round($pct) . '٪' : '∞' ?></b><small><?= $limit > 0 ? 'مانده ' . fmtb(max(0, $limit - $used)) : 'حجم نامحدود' ?></small></div></div>
      </div>
      <div class="sum"><span>مصرف: <?= fmtb($used) ?></span><span>کل: <?= $limit > 0 ? fmtb($limit) : '∞' ?></span></div>
    </div>

    <div class="tiles">
      <div class="tile"><span>روز مانده</span><b><?= $left === null ? '∞' : ($left > 0 ? $left . ' روز' : '۰ روز') ?></b></div>
      <div class="tile"><span>تاریخ انقضا</span><b id="exp" data-ts="<?= $exp ? $h(gmdate('c', $exp)) : '' ?>"><?= $exp ? '' : 'نامحدود' ?></b></div>
      <div class="tile"><span>آخرین اتصال</span><b id="onl" data-ts="<?= !empty($SUB['online_at']) ? $h($SUB['online_at']) : '' ?>">—</b></div>
    </div>
  </div>

  <div>
    <?php if ($SUB['sub'] !== ''): ?>
    <div class="card">
      <h2><svg viewBox="0 0 24 24"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>اتصال مستقیم و دانلود برنامه گوشی</h2>
      <div class="os-tabs" role="tablist">
        <button type="button" class="os-tab" id="tabAndroid" data-os="android">گوشی اندروید (Android)</button>
        <button type="button" class="os-tab" id="tabIos" data-os="ios">گوشی آیفون (iOS)</button>
      </div>
      <div class="hero-connect">
        <a class="btn big" id="mainConnect"><svg viewBox="0 0 24 24"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg><span id="mainConnectTxt">اتصال مستقیم</span></a>
        <a class="btn s" id="mainDownload" target="_blank" rel="noopener"><svg viewBox="0 0 24 24"><path d="M12 4v11M7 11l5 5 5-5M4 20h16"/></svg><span>دانلود برنامه</span></a>
      </div>
      <div class="app-rows" id="appRows"></div>
    </div>

    <div class="card">
      <h2><svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/></svg>لینک اشتراک و کد QR</h2>
      <div class="lk-box">
        <input class="lk-inp" id="su" readonly dir="ltr" value="<?= $h($SUB['sub']) ?>" onclick="this.select()" aria-label="لینک اشتراک">
        <button class="btn" id="cp" type="button"><svg viewBox="0 0 24 24"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 012-2h9"/></svg>کپی</button>
      </div>
      <button class="btn s full" id="qrb" type="button">نمایش کد QR اشتراک</button>
      <div id="qrw"><div id="qr"></div><div class="mut" style="margin-top:8px">کد QR را مستقیم داخل برنامه گوشی اسکن کنید</div></div>
    </div>
    <?php endif; ?>

    <?php if ($support !== ''): ?>
    <div class="card sup">
      <div class="ic"><svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
      <div><b>درخواست تمدید سریع یا پشتیبانی</b><small>ارسال خودکار مشخصات اشتراک به <?= $h($bname) ?></small></div>
      <a href="<?= $h($renewLink) ?>" rel="noopener">تمدید سریع</a>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($SUB['sub'] !== ''): ?>
<?php $dead = in_array($st, ['limited', 'expired', 'disabled'], true); ?>
<div class="dock"><div class="in">
  <div><small><?= $dead ? 'وضعیت' : 'مانده' ?></small><b><?= $dead ? $h($labels[$st] ?? $st) : ($limit > 0 ? fmtb(max(0, $limit - $used)) : '∞') ?></b></div>
  <?php if ($dead && $support !== ''): ?>
    <a class="btn" href="<?= $h($renewLink) ?>" rel="noopener" style="grid-column:span 2">تمدید سریع اشتراک</a>
  <?php else: ?>
    <a class="btn" id="dockConnect"><span id="dockConnectTxt">اتصال مستقیم</span></a>
    <a class="btn s" id="dockDownload" target="_blank" rel="noopener">دانلود</a>
  <?php endif; ?>
</div></div>
<?php endif; ?>

<div class="toast" id="toast"></div>
<script src="assets/qrcode.min.js" defer></script>
<script>
(function(){
 var $=function(s){return document.querySelector(s)};
 var fa=function(d,o){try{return new Date(d).toLocaleDateString('fa-IR-u-ca-persian',o)}catch(e){return d}};
 var e=$('#exp');if(e&&e.dataset.ts)e.textContent=fa(e.dataset.ts,{month:'short',day:'numeric'});
 var o=$('#onl');if(o&&o.dataset.ts){var m=(Date.now()-new Date(o.dataset.ts))/6e4;o.textContent=m<3?'آنلاین':m<60?Math.round(m)+' د پیش':m<1440?Math.round(m/60)+' س پیش':fa(o.dataset.ts,{month:'short',day:'numeric'})}
 var arc=$('.arc');if(arc)setTimeout(function(){arc.style.strokeDashoffset=arc.dataset.off},60);
 var su=$('#su');if(!su)return;
 var full=su.value;
 var nm=<?= json_encode($bname . ' · ' . $SUB['username'], JSON_UNESCAPED_UNICODE) ?>,enc=encodeURIComponent(full),en=encodeURIComponent(nm);

 var APPS={
   android:[
     {id:'happ',code:'HP',name:'Happ',sub:'پیشنهادی اندروید · اتصال مستقیم و سریع',deep:'happ://add/'+full,dl:'https://play.google.com/store/apps/details?id=com.happproxy'},
     {id:'v2rayng',code:'V2',name:'v2rayNG',sub:'سریع و سبک برای اندروید',deep:'v2rayng://install-sub?url='+enc+'&name='+en,dl:'https://play.google.com/store/apps/details?id=com.v2ray.ang'},
     {id:'hiddify',code:'H',name:'Hiddify',sub:'مدرن و ساده برای اندروید',deep:'hiddify://import/'+full+'#'+en,dl:'https://play.google.com/store/apps/details?id=app.hiddify.com'}
   ],
   ios:[
     {id:'happ',code:'HP',name:'Happ',sub:'پیشنهادی آیفون · رایگان در اپ‌استور',deep:'happ://add/'+full,dl:'https://apps.apple.com/app/happ-proxy-utility/id6504287215'},
     {id:'streisand',code:'S',name:'Streisand',sub:'حرفه‌ای و پرسرعت برای iOS',deep:'streisand://import/'+full+'#'+en,dl:'https://apps.apple.com/app/streisand/id6450534064'},
     {id:'v2box',code:'VB',name:'V2Box',sub:'ساده و محبوب آیفون',deep:'v2box://install-sub?url='+enc+'&name='+en,dl:'https://apps.apple.com/app/v2box-v2ray-client/id6446814690'}
   ]
 };

 var isIos=/iPhone|iPad|iPod/i.test(navigator.userAgent);
 var curOs=isIos?'ios':'android';

 function renderOs(os){
   curOs=os;
   $('#tabAndroid').classList.toggle('on',os==='android');
   $('#tabIos').classList.toggle('on',os==='ios');
   var list=APPS[os]||APPS.android;
   var first=list[0];
   $('#mainConnect').href=first.deep;
   $('#mainConnectTxt').textContent='اتصال مستقیم به '+first.name;
   $('#mainDownload').href=first.dl;
   if($('#dockConnect')){
     $('#dockConnect').href=first.deep;
     $('#dockConnectTxt').textContent='اتصال به '+first.name;
     $('#dockDownload').href=first.dl;
   }
   $('#appRows').innerHTML=list.map(function(a){
     return '<div class="app-row">'
       +'<a class="app-connect" href="'+a.deep+'"><span class="app-ico">'+a.code+'</span><span class="app-info"><b>'+a.name+'</b><small>'+a.sub+'</small></span></a>'
       +'<div class="app-btns"><a class="go-app" href="'+a.deep+'">اتصال</a><a class="dl-app" href="'+a.dl+'" target="_blank" rel="noopener">دانلود</a></div>'
       +'</div>';
   }).join('');
 }

 $('#tabAndroid').onclick=function(){renderOs('android')};
 $('#tabIos').onclick=function(){renderOs('ios')};
 renderOs(curOs);

 var dk=$('.dock'),m1=$('#mainConnect');
 if(dk&&m1&&$('#dockConnect')&&'IntersectionObserver' in window){
   dk.classList.add('hid');
   new IntersectionObserver(function(entries){dk.classList.toggle('hid',entries[0].isIntersecting)}).observe(m1);
 }

 var t=$('#toast');
 function toast(m){t.textContent=m;t.classList.add('on');clearTimeout(t._t);t._t=setTimeout(function(){t.classList.remove('on')},2200)}
 $('#cp').onclick=function(){
   var ok=function(){toast('لینک اشتراک کپی شد')};
   if(navigator.clipboard)navigator.clipboard.writeText(full).then(ok,fb);else fb();
   function fb(){su.select();document.execCommand('copy');ok()}
 };
 var q=$('#qrb'),done=false;
 q.onclick=function(){
   var w=$('#qrw');w.classList.toggle('on');
   q.textContent=w.classList.contains('on')?'پنهان کردن کد QR':'نمایش کد QR اشتراک';
   if(!done&&window.QRCode){new QRCode($('#qr'),{text:full,width:196,height:196,correctLevel:QRCode.CorrectLevel.M});done=true}
 };
})();
</script>
<?php endif; ?>
</div></body></html>
