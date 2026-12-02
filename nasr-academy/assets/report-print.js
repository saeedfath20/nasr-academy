(async function () {
  'use strict';
  const message=document.getElementById('nasr-report-message');
  const sheet=document.getElementById('nasr-report-card');
  const print=document.getElementById('nasr-report-submit');
  const ticket=location.hash.slice(1);
  const url=location.pathname+location.search;

  history.replaceState(null,'',url);
  try {
    if (!/^[a-f0-9]{64}$/.test(ticket)) throw new Error('Missing print grant');
    const response=await fetch(url,{
      method:'POST',body:new URLSearchParams({ticket}),credentials:'omit',cache:'no-store',redirect:'error'
    });
    if (!response.ok) throw new Error('Print grant unavailable');
    const assets=document.body.dataset.assets;
    const report=window.NasrReportCard;
    const style=document.createElement('style');
    style.textContent=report.css(assets);
    document.head.append(style);
    const payload=await response.json();
    sheet.innerHTML=report.pages(payload.cards || [payload],payload.preferences,assets);
    const resize=()=>sheet.style.setProperty('--nasr-report-zoom',Math.min(1,document.documentElement.clientWidth/(148*96/25.4)));
    window.addEventListener('resize',resize);
    resize();
    sheet.hidden=false;
    await Promise.all([...sheet.querySelectorAll('.nasr-card-background')].map(image=>image.decode()));
    await document.fonts.ready;
    report.prepare(document);
    message.textContent='می‌توانید از منوی مرورگر هم «اشتراک‌گذاری» و سپس «چاپ» را انتخاب کنید.';
    print.hidden=false;
    print.addEventListener('click',()=>window.print());
  } catch {
    sheet.hidden=true;
    message.textContent='کارنامه باز نشد. دوباره از داخل اپ گزینهٔ چاپ کارنامه را بزنید.';
  }
})();
