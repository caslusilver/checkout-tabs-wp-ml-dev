// Actual renderer, CSS and delegated handlers; native Woo dependencies isolated, no orders/network.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),source=read('assets/js/address-ml-modal.js');
const handlers=source.slice(source.indexOf("    $(document).on('click', '.ctwpml-payment-option'"),source.indexOf('    // Tela 3 (Pagamento): fechar drawer de cupom'));
const busy=source.slice(source.indexOf('    function ctwpmlSetPaymentOptionsBusy('),source.indexOf('    function showPaymentScreen('));
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{for(const width of [320,390,1280]){
  const context=await browser.newContext({viewport:{width,height:844},hasTouch:true,reducedMotion:'reduce'}),page=await context.newPage(),errors=[];
  page.setDefaultTimeout(10000);
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://fixture.test/**',route=>{const name=new URL(route.request().url()).pathname.split('/').pop();return route.fulfill({contentType:'image/svg+xml',body:read('assets/img/icones/'+name)});});
  await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body class="elementor-kit-fixture"><button id="outside">Outro botão</button><div id="ctwpml-address-modal-overlay" style="position:relative!important;inset:auto!important;display:block!important;height:auto!important;background:#f5f7fa!important;padding:20px 0"><form id="fixture-checkout"><div id="view"></div></form></div>');
  await page.addStyleTag({content:read('assets/css/address-ml-modal.css')+read('assets/css/checkout-desktop.css')});
  if(width>=1024)await page.locator('#ctwpml-address-modal-overlay').evaluate(n=>n.classList.add('ctwpml-desktop'));
  await page.addStyleTag({content:'body.elementor-kit-fixture button,body.elementor-kit-fixture button:hover,body.elementor-kit-fixture span{color:#fff!important;-webkit-text-fill-color:#fff!important;background-color:#fc0080!important;opacity:.2!important;box-shadow:0 0 20px red!important} #view{max-width:540px;margin:auto}'});
  await page.addScriptTag({content:read(require.resolve('jquery'))});
  await page.addScriptTag({content:'window.cc_params={plugin_url:"https://fixture.test/"};window.CCCheckoutTabs={};'});
  await page.addScriptTag({content:read('assets/js/address-ml-screens.js')});
  await page.addScriptTag({content:`var $=jQuery,currentView='payment',paymentBlocksReady=true,paymentReviewTransitionInFlight=false;
   var selections=0,reviews=0,submits=0,coupons=0,notices=[],pending=[],gatewayOk=true;
   var state={paymentGatewayMap:{pix:'native_pix'},checkpoint:()=>{},log:()=>{}};
   CCCheckoutTabs.WooHost={matchGatewayId:()=>'',selectGateway:id=>{if(gatewayOk&&id==='native_pix'){selections++;return true;}return false;}};
   function render(){document.getElementById('view').innerHTML=CCCheckoutTabs.AddressMlScreens.renderPaymentScreen({totalText:'R$ 108,00',subtotalText:'R$ 108,00'});$('.ctwpml-payment-option').not('[data-method="pix"]').hide();}
   function showNotification(message){notices.push(message);}function persistModalState(){}
   function ctwpmlSpinnerAcquire(){}function ctwpmlSpinnerRelease(){}
   function ctwpmlPrepareCheckoutForReview(reason,done){pending.push(done);}
   function showReviewConfirmScreen(){reviews++;}function ctwpmlToggleCouponDrawer(open){if(open)coupons++;}
   document.getElementById('fixture-checkout').addEventListener('submit',e=>{e.preventDefault();submits++;});
   ${busy}${handlers}render();`});
  const pix=page.locator('.ctwpml-payment-option[data-method="pix"]'),action=pix.locator('.ctwpml-payment-pix-action');
  assert.equal(await pix.getAttribute('type'),'button');assert.equal((await action.textContent()).trim(),'Continuar com Pix');
  const colors=()=>pix.evaluate(n=>{const s=getComputedStyle(n),t=getComputedStyle(n.querySelector('.ctwpml-payment-method-title')),h=getComputedStyle(n.querySelector('.ctwpml-payment-method-subtitle')),a=getComputedStyle(n.querySelector('.ctwpml-payment-pix-action'));return [s.backgroundColor,s.opacity,s.boxShadow,t.color,t.webkitTextFillColor,h.color,a.backgroundColor,a.color,a.webkitTextFillColor];});
  const expected=['rgb(255, 255, 255)','1','rgba(18, 43, 74, 0.1) 0px 2px 8px 0px','rgb(23, 36, 45)','rgb(23, 36, 45)','rgb(82, 98, 115)','rgb(0, 117, 255)','rgb(255, 255, 255)','rgb(255, 255, 255)'];
  assert.deepEqual(await colors(),expected);assert.ok(await pix.evaluate(n=>Array.from(n.querySelectorAll('span')).every(s=>getComputedStyle(s).opacity==='1'&&getComputedStyle(s).boxShadow==='none')));await pix.hover();assert.deepEqual(await colors(),expected);
  await pix.focus();assert.deepEqual(await colors(),expected);assert.notEqual(await pix.evaluate(n=>getComputedStyle(n).outlineStyle),'none');
  assert.ok(await pix.evaluate(n=>n.getBoundingClientRect().right<=innerWidth));assert.equal(await pix.locator('.ctwpml-payment-chevron').evaluate(n=>getComputedStyle(n).animationName),'none');
  assert.equal(await page.locator('#outside').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(252, 0, 128)');
  // All of the card is actionable, including its heading; in-flight reentry selects only once.
  await pix.locator('.ctwpml-payment-method-title').tap();await pix.tap({force:true});
  assert.deepEqual(await page.evaluate(()=>[selections,pending.length,reviews,submits]),[1,1,0,0]);assert.equal(await pix.getAttribute('aria-disabled'),'true');
  await page.evaluate(()=>pending.shift()());assert.equal(await pix.getAttribute('aria-disabled'),'false');assert.equal(await page.evaluate(()=>reviews),1);
  await pix.focus();await page.keyboard.press('Enter');await page.evaluate(()=>pending.shift()());
  await pix.focus();await page.keyboard.press('Space');await page.evaluate(()=>pending.shift()());
  assert.deepEqual(await page.evaluate(()=>[selections,reviews,submits]),[3,3,0]);
  // The original handler recovers from selection failure and remains delegated after replacement.
  await page.evaluate(()=>{gatewayOk=false;render();});await pix.tap();assert.equal(await page.evaluate(()=>selections),3);assert.equal(await pix.getAttribute('aria-disabled'),null);
  await page.evaluate(()=>{gatewayOk=true;render();});await action.tap();await page.evaluate(()=>pending.shift()());assert.equal(await page.evaluate(()=>reviews),4);assert.deepEqual(await colors(),expected);
  await page.locator('#ctwpml-payment-coupon').click();assert.equal(await page.evaluate(()=>coupons),1);
  await page.evaluate(()=>$('.ctwpml-payment-option[data-method="pix"]').hide());assert.equal(await pix.isVisible(),false);await page.evaluate(()=>$('.ctwpml-payment-option[data-method="pix"]').show());assert.equal(await pix.isVisible(),true);
  if(process.env.PIX_QA_OUTPUT){mkdirSync(process.env.PIX_QA_OUTPUT,{recursive:true});await pix.scrollIntoViewIfNeeded();const r=await pix.boundingBox();await page.screenshot({path:process.env.PIX_QA_OUTPUT+'/pix-card-'+width+'.png',clip:{x:Math.max(0,r.x-8),y:Math.max(0,r.y-8),width:r.width+16,height:r.height+16}});}
  assert.deepEqual(errors,[]);await context.close();
 }}finally{await browser.close();}
 console.log('Pix card 320/390/1280: real renderer/handler, touch/keyboard, no form submission, busy/reentry, failure recovery, replacement, coupon, availability and hostile CSS passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
