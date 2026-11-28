// Real plugin assets, isolated Edge and fixture transport. No store or WhatsApp is contacted.
const{chromium}=require('playwright'),{readFileSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const markup=spawnSync(process.env.VAULT_PHP,['tests/recovery.test.php','--markup'],{encoding:'utf8'});assert.equal(markup.status,0,markup.stderr);
const read=p=>readFileSync(p,'utf8');const admin=read('assets/js/recovery-admin.js'),addon=read('assets/js/recovery-offers-admin.js'),client=read('assets/js/recovery-offer.js'),css=read('assets/css/recovery.css'),publicCSS=read('assets/css/recovery-offer.css');
function form(text){const out={};for(const m of (text||'').matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)(?=\r\n--)/g))out[m[1]]=m[2];return out;}
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));let current='active',queueLoads=0;
  const record={id:1,contact:{name:'Marina',phone:'+5511999990000',city:'São Paulo',region:'SP'},context:{items:[],total:95,shipping:'Motoboy',freight:15},state:'attention',revision:1,attempts:3,has_error:0,order_id:0,updated_at:'2026-11-28 12:00:00'};
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());assert.equal(url.hostname,'fixture.example.test');
   if(url.pathname==='/ajax'){
    const f=form(route.request().postData());let data;if(f.action==='ctwpml_recovery_admin'&&['list','board'].includes(f.operation))queueLoads++;
    if(f.action==='ctwpml_recovery_offers'){
     if(f.operation==='config')data={settings:{enabled:true,minutes:3,message:'Oi {nome}: {link}'},coupons:[{id:7,code:'PURASORTE',controlled:true}]};
     else if(f.operation==='campaign_list')data={campaigns:[{id:7,name:'Campanha de novembro',code:'purasorte',minutes:3,active:true,url:'https://fixture.example.test/?ctwpml_campaign=fixture'}]};
     else if(f.operation==='draft')data={message:'Oi {nome}: {link}',revision:1,offer:{code:'PURASORTE',minutes:3,url:'https://fixture.example.test/?offer=fixture',state:'ready'}};
     else if(f.operation==='metrics')data={cohort:{people:100,created:42,paid:30,provisional:12},money:[{currency:'BRL',recovered:720,manual:450,offer:270,orders:8}],potential:1900,potential_currency:'BRL',orders:[{order_id:1042,total:180,freight:15,refunded:0,currency:'BRL',manual:1,offer_id:42}],since:'2026-11-28',timezone:'America/Sao_Paulo'};
     else data={revision:2};
    }else if(f.action==='ctwpml_recovery_offer')data={state:current,code:'PURASORTE',before:'95.00',after:'87.00',saved:'8.00',currency:'BRL',deadline:Math.floor(Date.now()/1000)+120,chance:1,chances_left:2,duration:180,now:Math.floor(Date.now()/1000),shipping_pending:false};
    else data=f.operation==='detail'?{attempts:[]}:{rows:[record],count:1,stats:{people:1,devices:[]},settings:{enabled:true,idle:15},board_counts:{attention:1}};
    await route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data})});return;
   }
   const shared='<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}*{box-sizing:border-box}</style>';
   const adminHTML=shared+'<style>'+css+'</style><style>body.elementor-kit-test :is(label,span,strong,button,textarea,input,select){color:white!important;-webkit-text-fill-color:white!important}body.elementor-kit-test :is(button,input,textarea,select){background:white!important}</style><body class="elementor-kit-test">'+markup.stdout+'<script>ctwpmlRecoveryAdmin={url:"/ajax",nonce:"fixture"}</script><script>'+addon+'</script><script>'+admin+'</script>';
   const publicHTML=shared+'<style>'+publicCSS+'</style><style>.ctwpml-desktop-summary{display:none}.ctwpml-review-sticky-footer{display:none}.ctwpml-review-sticky-footer.is-visible{display:block;position:fixed;bottom:0;left:0;width:100%}@media(min-width:1024px){.ctwpml-desktop-summary{display:block;max-width:400px}.ctwpml-review-sticky-footer.is-visible{display:none}}</style><div id="ctwpml-root"><input value="preservado"><aside class="ctwpml-desktop-summary">Resumo</aside><div id="ctwpml-view-payment"><div class="ctwpml-footer"><button>Continuar</button></div></div><div id="ctwpml-view-review" hidden><div class="ctwpml-review-summary-top"><button id="ctwpml-review-confirm">Confirmar compra</button></div><div class="ctwpml-review-sticky-footer"><button id="ctwpml-review-confirm-sticky">Confirmar compra</button></div></div></div><script>ctwpmlRecoveryOffer={url:"/ajax",nonce:"fixture",proof:"fixture",checkout:"/checkout/",shop:"/shop/"}</script><script>'+client+'</script>';
   await route.fulfill({contentType:'text/html',body:url.pathname==='/admin'?adminHTML:publicHTML});
  });
  await page.goto('https://fixture.example.test/admin');await page.locator('.cr-name').waitFor();await page.locator('.cr-name').click();
  const editor=page.locator('.cr-offer-editor textarea');await editor.waitFor();await editor.fill('Rascunho preservado {nome}');await page.locator('.cr-expand').click();await page.locator('.cr-expand').press('Enter');await assert.equal(await editor.inputValue(),'Rascunho preservado {nome}');
  // Same handle as Pack Panel: tap/incomplete/cancel do nothing; complete drag refreshes once.
  await page.evaluate(()=>scrollTo(0,0));const handle=page.locator('[data-recovery-pull]');await handle.scrollIntoViewIfNeeded();
  const hbox=await handle.boundingBox(),hx=hbox.x+25,hy=hbox.y+10,initialLoads=queueLoads;
  await handle.click();await page.mouse.move(hx,hy);await page.mouse.down();await page.mouse.move(hx,hy+40);await page.mouse.up();
  await page.mouse.move(hx,hy);await page.mouse.down();await page.mouse.move(hx,hy+100);await handle.dispatchEvent('pointercancel',{pointerId:1});await page.mouse.up();
  await page.waitForTimeout(100);assert.equal(queueLoads,initialLoads,'Tap/partial/cancel refreshed');
  await page.mouse.move(hx,hy);await page.mouse.down();await page.mouse.move(hx,hy+110);await page.mouse.up();
  await page.waitForFunction(n=>document.querySelector('[data-notice]').textContent==='',null);await page.waitForTimeout(100);
  assert.equal(queueLoads,initialLoads+1,'Full drag did not refresh exactly once');
  assert.equal(await editor.inputValue(),'Rascunho preservado {nome}');
  for(const width of [320,390,768,1280]){
   await page.setViewportSize({width,height:1000});for(const view of ['money','conversion','campaigns','queue']){await page.locator('[data-report="'+view+'"]').click();if(view==='campaigns')await page.locator('[aria-label="Nome da campanha"]').waitFor();else if(view!=='queue')await page.locator('.cr-finance-metrics').waitFor();assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'admin overflow '+width);}
  }
  const contrast=await page.locator('.cr-offer-editor textarea').evaluate(n=>({color:getComputedStyle(n).color,bg:getComputedStyle(n).backgroundColor}));assert.equal(contrast.color,'rgb(27, 41, 58)');assert.equal(contrast.bg,'rgb(255, 255, 255)');
  await page.goto('https://fixture.example.test/checkout/');await page.locator('.cro-clock').waitFor();
  for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:950});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'public overflow '+width);const h=await page.locator('.ctwpml-offer-widget').evaluate(n=>n.getBoundingClientRect().height);assert.ok(h<80,'offer card too tall '+h);}
  // One timer relocates into the visible actions across review, scrolling and desktop.
  await page.setViewportSize({width:390,height:850});
  await page.waitForFunction(()=>document.querySelector('.ctwpml-offer-widget').parentElement.classList.contains('ctwpml-footer'));
  await page.evaluate(()=>{document.querySelector('.ctwpml-footer').hidden=true;document.querySelector('#ctwpml-view-review').hidden=false;});
  await page.waitForFunction(()=>document.querySelector('.ctwpml-offer-widget').nextElementSibling?.id==='ctwpml-review-confirm');
  await page.evaluate(()=>document.querySelector('.ctwpml-review-sticky-footer').classList.add('is-visible'));
  await page.waitForFunction(()=>document.querySelector('.ctwpml-offer-widget').nextElementSibling?.id==='ctwpml-review-confirm-sticky');
  await page.setViewportSize({width:1280,height:850});
  await page.waitForFunction(()=>document.querySelector('.ctwpml-offer-widget').parentElement.classList.contains('ctwpml-desktop-summary'));
  assert.equal(await page.locator('.ctwpml-offer-widget').count(),1);
  assert.equal(await page.locator('#ctwpml-root input').inputValue(),'preservado');
  assert.match(await page.locator('.cro-saving').textContent(),/8,00/);const progress=await page.locator('.cro-track span').evaluate(n=>parseFloat(n.style.width));assert.ok(progress>60&&progress<70,'bar reset on status');
  current='expired';await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));await page.waitForFunction(()=>document.querySelector('.cro-line').hidden);assert.equal(await page.locator('#ctwpml-root input').inputValue(),'preservado');assert.deepEqual(errors,[]);
  current='ordered';await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));await page.waitForFunction(()=>document.querySelector('.ctwpml-offer-widget').hidden);
  // Native Elementor marker/DOM fixture: plugin CSS must not cover its close/navigation controls.
  const dispatchCSS=read('assets/css/dispatch-controls.css');
  await page.setContent('<style>body{margin:0}.elementor-location-header{position:relative;z-index:10}.elementor-menu-cart__container{position:fixed;inset:0;background:white;z-index:1000}.native-header{position:fixed;top:0;left:0;width:100%;height:90px;z-index:2147483000;background:orange}[hidden]{display:none!important}</style><style>'+dispatchCSS+'</style><aside class="native-header"><div class="ctwpml-dispatch-banner">Próximo envio por motoboy</div></aside><header class="elementor-location-header"><div class="elementor-widget-woocommerce-menu-cart"><div class="elementor-menu-cart__container elementor-menu-cart--shown" id="native-cart"><button id="native-close" style="position:absolute;top:12px;left:12px;min-height:44px">Fechar carrinho</button><a href="#native-checkout" style="position:absolute;top:120px">Continuar compra</a></div></div></header><input id="native-email" value="preservado"><script>document.getElementById("native-close").onclick=()=>{const c=document.getElementById("native-cart");c.classList.remove("elementor-menu-cart--shown");c.hidden=true;};</script>');
  for(const width of [320,390,1280]){
   await page.setViewportSize({width,height:900});await page.evaluate(()=>{const c=document.getElementById('native-cart');c.hidden=false;c.classList.add('elementor-menu-cart--shown');});
   assert.equal(await page.locator('.ctwpml-dispatch-banner').evaluate(n=>getComputedStyle(n).visibility),'hidden');
   await page.locator('#native-close').click();assert.equal(await page.locator('#native-cart').isVisible(),false);assert.equal(await page.locator('.ctwpml-dispatch-banner').evaluate(n=>getComputedStyle(n).visibility),'visible');assert.equal(await page.locator('#native-email').inputValue(),'preservado');
  }
  console.log('Recovery offers Edge: admin draft expansion, money/conversion, Elementor contrast, 320/390/768/1280px, compact card, real remaining progress and expiry without losing checkout input passed; backend simulated.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
