// Real transition/loading functions and CSS; isolated DOM, no checkout/order/network side effects.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),source=read('assets/js/address-ml-modal.js'),prepare=read('assets/js/preparing-checkout.js');
const loading=source.slice(source.indexOf('    function showModalSpinner()'),source.indexOf('    // GATE de sincronização'));
const scroll=source.slice(source.indexOf('    var ctwpmlScreenScrollCleanup'),source.indexOf('    function showInitial()'));
const list=source.slice(source.indexOf('    function showList()'),source.indexOf('    function showForm()'));
const preparing=prepare.slice(prepare.indexOf('  function ensureOverlay()'),prepare.indexOf('  // Preparar checkout quando usuário demonstra'));
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{for(const width of [390,1280]){
  const page=await browser.newPage({viewport:{width,height:844}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><div class="ctwpml-spinner outside-spinner">Other component</div><div id="ctwpml-address-modal-overlay" class="ctwpml-modal-overlay" style="display:block"><div class="ctwpml-modal"><header class="ctwpml-modal-header"><h2 id="ctwpml-modal-title">Endereço</h2></header><div class="ctwpml-modal-body"><div id="ctwpml-view-form" style="height:1500px"><input id="kept" value="Complemento editado"></div><div id="ctwpml-view-list" style="display:none;height:1500px"><div class="ctwpml-section-title">Escolha onde você quer receber sua compra</div></div><div id="ctwpml-review-loading"><div class="ctwpml-spinner" style="width:40px;height:40px;border:3px solid blue">Loading</div></div></div><button id="ctwpml-btn-primary">Salvar</button><button id="ctwpml-btn-secondary">Voltar</button></div></div>');
  await page.addStyleTag({content:read('assets/css/address-ml-modal.css')+read('assets/css/preparing-checkout.css')});
  await page.addStyleTag({content:'body.elementor-kit-9 .ctwpml-spinner{visibility:visible!important}'});await page.evaluate(()=>document.body.classList.add('elementor-kit-9'));
  await page.addScriptTag({content:read(require.resolve('jquery'))});
  await page.addScriptTag({content:`var $=jQuery,currentView='form',formDirty=false,checkoutOwnsOverlay=false;var state={checkpoint:()=>{}},setFooterVisible=()=>{},persistModalState=()=>{},log=()=>{};window.CCCheckoutTabsState=state;${loading}${scroll}${list}${preparing}`});
  await page.evaluate(()=>{document.querySelector('#kept').focus();document.querySelector('.ctwpml-modal-body').scrollTop=350;showList();});
  await page.waitForFunction(()=>document.querySelector('.ctwpml-modal-body').scrollTop===0&&document.activeElement.classList.contains('ctwpml-section-title'));
  assert.equal(await page.locator('#kept').inputValue(),'Complemento editado');
  assert.ok(await page.locator('.ctwpml-section-title').evaluate(n=>n.getBoundingClientRect().top>=n.closest('.ctwpml-modal-body').getBoundingClientRect().top-1));
  // A late keyboard viewport resize is corrected, but a deliberate new scroll is respected.
  await page.evaluate(()=>{document.querySelector('.ctwpml-modal-body').scrollTop=100;visualViewport.dispatchEvent(new Event('resize'));});assert.equal(await page.locator('.ctwpml-modal-body').evaluate(n=>n.scrollTop),0);
  await page.evaluate(()=>{const b=document.querySelector('.ctwpml-modal-body');b.dispatchEvent(new PointerEvent('pointerdown'));b.scrollTop=160;visualViewport.dispatchEvent(new Event('resize'));showList();});
  await page.waitForTimeout(330);assert.equal(await page.locator('.ctwpml-modal-body').evaluate(n=>n.scrollTop),160);
  const count=()=>page.locator('#ctwpml-address-modal-overlay .ctwpml-spinner,#ctwpml-preparing-overlay .ctwpml-preparing-spinner').evaluateAll(ns=>ns.filter(n=>n.getClientRects().length&&getComputedStyle(n).visibility!=='hidden'&&getComputedStyle(n).display!=='none').length);
  await page.evaluate(()=>{ctwpmlSpinnerAcquire('first');ctwpmlSpinnerAcquire('second');hideModalSpinner();});assert.equal(await count(),1);
  assert.equal(await page.locator('#ctwpml-address-modal-overlay').evaluate(n=>getComputedStyle(n).pointerEvents),'none');
  await page.evaluate(()=>CTWPMLPrepare.showPreparingOverlay('Finalizando seu pedido…','checkout'));assert.equal(await count(),1);assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),true);
  // Background completion must not clear checkout-owned blocking feedback.
  await page.evaluate(()=>hideOverlay());assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),true);
  await page.evaluate(()=>CTWPMLPrepare.hidePreparingOverlay());assert.equal(await count(),1);
  await page.evaluate(()=>ctwpmlSpinnerRelease('first'));assert.equal(await count(),1);
  if(process.env.AUTH_QA_OUTPUT){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+`/checkout-single-loader-${width}.png`});}
  await page.evaluate(()=>{document.querySelector('#ctwpml-review-loading').hidden=true;ctwpmlSpinnerRelease('second');});assert.equal(await count(),0);
  assert.equal(await page.locator('#ctwpml-address-modal-overlay').evaluate(n=>getComputedStyle(n).pointerEvents),'auto');assert.equal(await page.locator('.outside-spinner').isVisible(),true);assert.deepEqual(errors,[]);await page.close();
 }}finally{await browser.close();}
 console.log('Edge 390/1280: address transition resets keyboard-era scroll, preserves edited values/new user scroll, and only one foreground loader remains while ownership and input blocking are preserved.');
})().catch(e=>{console.error(e);process.exitCode=1;});
