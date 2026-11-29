// Actual Woo checkout.js + plugin events/gate helpers; local HTTP fixtures, no shop/orders.
const {chromium}=require('playwright'),fs=require('node:fs'),assert=require('node:assert/strict');
const read=p=>fs.readFileSync(p,'utf8'),modal=read('assets/js/address-ml-modal.js');
const woo=process.env.WC_CHECKOUT_SOURCE;
if(!woo)throw new Error('Set WC_CHECKOUT_SOURCE to the reference WooCommerce assets/js/frontend/checkout.js');
const extract=(name,next)=>modal.slice(modal.indexOf('    function '+name+'('),modal.indexOf('    function '+next+'('));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [390,1280]){
 const page=await browser.newPage({viewport:{width,height:844}}),errors=[];let calls=0,mode='recover',orderCalls=0;
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://fixture.test/**',route=>{
  if(route.request().method()==='POST'){
   const url=new URL(route.request().url());if(url.searchParams.get('wc-ajax')==='checkout'){orderCalls++;throw new Error('Must never submit an order');}
   calls++;return route.fulfill({status:mode==='fail'||calls===1?503:200,contentType:'application/json',body:JSON.stringify({result:'success',fragments:{'.woocommerce-checkout-review-order-table':'<table class="woocommerce-checkout-review-order-table"><tr><td class="order-total">R$ 108,00</td></tr></table>'}})});
  }
  return route.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><body class="ctwpml-ml-only"><form class="checkout"><input id="billing_country" name="billing_country" value="BR"><input id="draft" value="Dados em edição"><input id="terms" name="terms" type="checkbox" checked><input type="radio" name="shipping_method[0]" data-index="0" value="flat_rate:3" checked><input name="payment_method" type="radio" value="pix" checked><table class="woocommerce-checkout-review-order-table"></table></form><div id="ctwpml-address-modal-overlay"><div id="ctwpml-review-initial-summary"></div><button id="ctwpml-review-confirm">Confirmar</button></div>'});
 });
 await page.goto('https://fixture.test/checkout/');await page.addScriptTag({content:read(require.resolve('jquery/dist/jquery.js'))});
 await page.addStyleTag({content:read('assets/css/address-ml-modal.css')});
 await page.addStyleTag({content:'body.elementor-kit-9 button,body.elementor-kit-9 p{color:#fff!important;-webkit-text-fill-color:#fff!important;background:#fff!important;opacity:.2!important}'});
 await page.evaluate(()=>{
  document.body.classList.add('elementor-kit-9');const $=jQuery;$.blockUI={defaults:{overlayCSS:{}}};$.fn.block=$.fn.unblock=function(){return this;};$.scroll_to_notices=()=>{};
  window.wc={customPlaceOrderButton:{__cleanup(){},__maybeHideDefaultButtonOnInit(){},__maybeShow(){}}};
  window.wc_checkout_params={wc_ajax_url:'/?wc-ajax=%%endpoint%%',is_checkout:'0',update_order_review_nonce:'fixture'};
  window.state={$ ,params:{ml_only:1},log(){},events:[],checkpoint(...args){this.events.push(args);},__ctwpmlReviewGate:{active:true,pendingWooUpdate:true,pendingShipping:false,totalsReady:false,appliedMatch:true,billingReady:true,paymentReady:true,mode:'shipping'}};
  window.advanced=0;window.manual=0;state.__ctwpmlReviewGate.onReady=()=>advanced++;
  window.ctwpmlReviewGateUnlockSpinner=()=>{};window.ctwpmlReviewGateApplyCtaState=()=>{};
  window.ctwpmlReviewGateBlockingReasons=()=>['woo_update_pending'];window.ctwpmlPrepareCheckoutForReview=(context,cb)=>{manual++;jQuery(document.body).trigger('update_checkout');cb();};window.showReviewConfirmScreen=()=>{};
 });
 await page.addScriptTag({content:extract('ctwpmlReviewGateIsReady','ctwpmlReviewGateBlockingReasons')+extract('ctwpmlReviewGateFinish','ctwpmlReviewGateTimeout')+extract('ctwpmlSetReviewCtaEnabled','ctwpmlSyncWooTerms')});
 await page.addScriptTag({content:read('assets/js/woocommerce-events.js')});await page.evaluate(()=>CCCheckoutTabs.setupWooEvents(state));
 await page.addScriptTag({content:read(woo)});await page.waitForTimeout(100);
 await page.evaluate(()=>{jQuery(document.body).on('updated_checkout.fixture',()=>{const g=state.__ctwpmlReviewGate;g.pendingWooUpdate=false;g.totalsReady=true;if(ctwpmlReviewGateIsReady())ctwpmlReviewGateFinish();});jQuery(document.body).trigger('update_checkout');});
 await page.waitForFunction(()=>advanced===1);assert.equal(calls,2);assert.equal(orderCalls,0);
 assert.equal(await page.locator('#draft').inputValue(),'Dados em edição');assert.equal(await page.locator('#terms').isChecked(),true);assert.equal(await page.locator('input[name^="shipping_method"]').isChecked(),true);
 assert.equal(await page.evaluate(()=>state.isUpdateCheckoutInProgress()),false);
 // Repeated failure stops automatically and exposes a high-contrast manual action.
 mode='fail';const before=calls;await page.evaluate(()=>jQuery(document.body).trigger('update_checkout'));
 await page.waitForFunction(()=>state.hasCheckoutUpdateFailed());assert.equal(calls,before+3);assert.equal(orderCalls,0);
 assert.equal(await page.evaluate(()=>ctwpmlReviewGateIsReady()),false,'Old totals must not authorize a failed checkout');
 await page.evaluate(()=>ctwpmlSetReviewCtaEnabled(false));const button=page.locator('#ctwpml-review-readiness button');
 for(const action of ['normal','hover','focus']){if(action==='hover')await button.hover();if(action==='focus')await button.focus();assert.deepEqual(await button.evaluate(n=>{const s=getComputedStyle(n);return [s.color,s.webkitTextFillColor,s.backgroundColor,s.opacity];}),['rgb(255, 255, 255)','rgb(255, 255, 255)','rgb(0, 95, 204)','1']);}
 assert.equal(await page.locator('#ctwpml-review-readiness p').evaluate(n=>getComputedStyle(n).color),'rgb(23, 36, 45)');
 if(process.env.GRAMMAGE_QA_OUTPUT)await page.screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/checkout-recovery-'+width+'.png'});
 mode='recover';await button.click();await page.waitForFunction(()=>!state.isUpdateCheckoutInProgress());assert.equal(await page.evaluate(()=>manual),1);assert.equal(await page.locator('#draft').inputValue(),'Dados em edição');assert.equal(orderCalls,0);assert.deepEqual(errors,[]);
 await page.close();
}
console.log('Edge 390/1280: actual Woo totals 503 -> automatic recovery; native fragments, gate continuation once, drafts/terms/shipping preserved; repeated failure bounded, visible Elementor-proof repair and manual retry; zero order POSTs.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
