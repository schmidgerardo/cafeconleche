(function(){
'use strict';
const navs=[document.getElementById('mokkaBottomNav'),document.getElementById('mokkaSideNav')].filter(Boolean);
if(!navs.length)return;
const nav=navs[0];
const tabs=navs.reduce((list,bar)=>list.concat([...bar.querySelectorAll('[data-tab]')]),[]);
const setActive=name=>tabs.forEach(tab=>tab.classList.toggle('is-active',tab.dataset.tab===name));
const aiLauncher=document.getElementById('mokkaAiLauncher');
const aiPanel=document.getElementById('mokkaAiPanel');
const aiInput=document.getElementById('mokkaAiInput');
const orderTab=nav.querySelector('[data-tab="orders"]');
const countBadges=[document.getElementById('mokkaNavCartCount'),document.getElementById('mokkaSideCartCount')].filter(Boolean);
function updateCount(){
 const source=document.getElementById('cartCount');
 const n=source?parseInt(source.textContent||'0',10):0;
 countBadges.forEach(badge=>{badge.textContent=n>9?'9+':String(n);badge.hidden=!(n>0);});
}
const cartCountNode=document.getElementById('cartCount');
if(cartCountNode&&'MutationObserver'in window)new MutationObserver(updateCount).observe(cartCountNode,{childList:true,characterData:true,subtree:true});
updateCount();
tabs.forEach(tab=>{
 tab.addEventListener('click',()=>{
  const name=tab.dataset.tab;
  if(name==='home'){setActive(name);window.scrollTo({top:0,behavior:'smooth'});return;}
  if(name==='menu'){setActive(name);const menu=document.getElementById('menu');if(menu)menu.scrollIntoView({behavior:'smooth',block:'start'});return;}
  if(name==='orders'){setActive('orders');return;}
  if(name==='assistant'){
   setActive('assistant');
   if(window.Chatbot&&typeof window.Chatbot.open==='function')window.Chatbot.open({});
   else if(aiLauncher)aiLauncher.click();
  }
 });
});
window.addEventListener('scroll',()=>{
 if(window.scrollY<260)setActive('home');
 else{
  const menu=document.getElementById('menu');
  if(menu&&menu.getBoundingClientRect().top<180)setActive('menu');
 }
},{passive:true});
document.addEventListener('click',e=>{
 if(e.target.closest('#mokkaAiClose'))setActive('home');
 if(e.target.closest('#cartModal .close-btn'))setActive('home');
});
window.addEventListener('mokka:cart-updated',updateCount);
})();

/* Onboarding: se presenta una vez por pestaña/sesión, sin bloquear visitas futuras. */
(function(){
 'use strict';
 const welcome=document.getElementById('mokkaWelcome');
 const enter=document.getElementById('mokkaWelcomeEnter');
 if(!welcome||!enter)return;
 let seen=false;
 try{seen=sessionStorage.getItem('mokka_welcome_seen')==='1'}catch(e){}
 if(seen){welcome.remove();return}
 document.body.classList.add('mokka-welcome-active');
 const dismiss=()=>{
   try{sessionStorage.setItem('mokka_welcome_seen','1')}catch(e){}
   welcome.classList.add('is-leaving');
   document.body.classList.remove('mokka-welcome-active');
   window.setTimeout(()=>welcome.remove(),520);
   window.setTimeout(()=>window.scrollTo({top:0,behavior:'smooth'}),180);
 };
 enter.addEventListener('click',dismiss);
 welcome.addEventListener('keydown',e=>{if(e.key==='Escape')dismiss()});
})();
