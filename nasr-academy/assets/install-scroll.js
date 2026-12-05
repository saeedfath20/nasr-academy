(function () {
  'use strict';
  const root=document.getElementById('nsr');
  if(!root || root.dataset.nsrScrollReady)return;
  root.dataset.nsrScrollReady='1';
  const cards=[...root.querySelectorAll('[data-nsr-card]')];
  const panels=[...root.querySelectorAll('[data-nsr-panel]')];
  let scrollTimer;

  function show(panel,shown){
    if(shown)panel.setAttribute('data-open','1');else panel.removeAttribute('data-open');
    panel.setAttribute('aria-hidden',shown?'false':'true');
    panel.toggleAttribute('inert',!shown);
  }
  for(const panel of panels){
    panel.tabIndex=-1;
    panel.style.scrollMarginBlockStart='90px';
    show(panel,panel.hasAttribute('data-open'));
  }
  root.addEventListener('click',event=>{
    const card=event.target.closest('[data-nsr-card]');
    if(!cards.includes(card))return;
    const target=panels.find(panel=>panel.id===card.getAttribute('aria-controls'));
    if(!target)return;
    // The existing install widget binds directly to each button.
    event.stopPropagation();
    const alreadyOpen=target.hasAttribute('data-open');
    const reduceMotion=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    clearTimeout(scrollTimer);
    for(const entry of cards){
      const active=entry===card;
      if(active)entry.setAttribute('data-on','1');else entry.removeAttribute('data-on');
      entry.setAttribute('aria-expanded',active?'true':'false');
    }
    for(const panel of panels)show(panel,panel===target);
    // Wait for the widget's height transition so switching panels doesn't shift the destination.
    scrollTimer=setTimeout(()=>{
      target.focus({preventScroll:true});
      target.scrollIntoView({block:'start',behavior:reduceMotion?'instant':'smooth'});
    },alreadyOpen || reduceMotion ? 0 : 550);
  },true);
})();
