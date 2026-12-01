const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {JSDOM}=require('jsdom');
const jquery=require('jquery');
function setup(t){const dom=new JSDOM('<form class="checkout"></form>',{url:'https://shop.example.test/checkout/',runScripts:'outside-only'});t.after(()=>dom.window.close());const w=dom.window,$=jquery(w);w.jQuery=$;w.console={log(){}};w.eval(readFileSync('assets/js/address-ml-modal.js','utf8'));return{w,$};}
test('native triggerHandler success reaches feedback without vetoing the WooCommerce redirect',t=>{
 const{w,$}=setup(t),events=[];w.CCCheckoutTabs.bindCheckoutSuccess(data=>events.push(data.result));
 const data={result:'success',redirect:'https://shop.example.test/order-received/1/?key=fixture'};
 assert.equal($('form').triggerHandler('checkout_place_order_success',[data]),undefined);assert.deepEqual(events,['success']);
 // trigger normal pode subir até body: não repetir limpeza/animação para o mesmo objeto.
 $('form').trigger('checkout_place_order_success',[data]);assert.equal(events.length,1);
 $('form').triggerHandler('checkout_place_order_success',[{result:'failure',messages:'Recusado'}]);
 $('form').triggerHandler('checkout_place_order_success',[{result:'success'}]);assert.equal(events.length,1);
});
test('form replacement rebinds success and feedback exceptions never block native navigation',t=>{
 const{w,$}=setup(t);let calls=0;w.CCCheckoutTabs.bindCheckoutSuccess(()=>{calls++;throw new Error('fixture animation failure');});
 $('form').replaceWith('<form class="woocommerce-checkout"></form>');$(w.document.body).trigger('ctwpml_woo_updated');
 const result=$('form').triggerHandler('checkout_place_order_success',[{result:'success',redirect:'/order-received/2/'}]);assert.equal(result,undefined);assert.equal(calls,1);
});
test('another gateway veto remains intact; this listener does not override its false result',t=>{
 const{w,$}=setup(t);$('form').on('checkout_place_order_success.externalGateway',()=>false);w.CCCheckoutTabs.bindCheckoutSuccess(()=>{});
 assert.equal($('form').triggerHandler('checkout_place_order_success',[{result:'success',redirect:'/order-received/3/'}]),false);
});
test('real success animation is shown only after a successful form result, then error releases it',t=>{
 const{w,$}=setup(t);w.eval(readFileSync('assets/js/cta-anim.js','utf8'));w.CCCheckoutTabs.bindCheckoutSuccess(()=>w.CTWPMLCtaAnim.completeSuccess());
 assert.equal(w.document.querySelector('#ctwpml-success-overlay'),null);
 $('form').triggerHandler('checkout_place_order_success',[{result:'failure'}]);assert.equal(w.document.querySelector('#ctwpml-success-overlay'),null);
 $('form').triggerHandler('checkout_place_order_success',[{result:'success',redirect:'/order-received/4/'}]);
 assert.equal(w.document.querySelector('#ctwpml-success-overlay').getAttribute('aria-hidden'),'false');
 assert.equal(w.document.querySelector('.ctwpml-success-progress-percent').textContent,'100%');
 $(w.document.body).trigger('checkout_error');assert.equal(w.document.querySelector('#ctwpml-success-overlay').getAttribute('aria-hidden'),'true');
});

test('final checkout indicator survives background address preparation until an explicit terminal result',t=>{
 const{w,$}=setup(t);w.cc_params={};w.eval(readFileSync('assets/js/preparing-checkout.js','utf8'));
 w.CTWPMLPrepare.showPreparingOverlay('Finalizando seu pedido…','checkout');
 w.CTWPMLPrepare.showPreparingOverlay('Atualizando endereço');
 assert.equal(w.document.querySelector('.ctwpml-preparing-title').textContent,'Finalizando seu pedido…');
 assert.equal(w.document.querySelector('#ctwpml-preparing-overlay').classList.contains('is-visible'),true);
 assert.equal(w.document.querySelector('#ctwpml-preparing-overlay').classList.contains('is-finalizing'),true);
 assert.equal(w.document.querySelector('#ctwpml-success-overlay'),null);
 w.CTWPMLPrepare.hidePreparingOverlay();
 assert.equal(w.document.querySelector('#ctwpml-preparing-overlay').classList.contains('is-visible'),false);
});

test('recovery progress waits for evidence and survives checkout ownership without claiming time remaining',async t=>{
 const{w}=setup(t),events=[];w.cc_params={};w.CCCheckoutTabsState={__ctwpmlPasswordRecovery:true,checkpoint:(...a)=>events.push(a)};
 w.eval(readFileSync('assets/js/preparing-checkout.js','utf8'));const prep=w.CTWPMLPrepare;
 prep.setAuthProgress('saving');prep.showPreparingOverlay('Salvando…','auth');
 const meter=w.document.querySelector('.ctwpml-preparing-spinner'),fill=meter.querySelector('.ctwpml-auth-fill');
 assert.equal(meter.getAttribute('aria-valuenow'),'0');prep.setAuthProgress('authenticated');
 await new Promise(r=>setTimeout(r,60));assert.equal(meter.getAttribute('aria-valuenow'),'1');assert.equal(fill.style.strokeDashoffset,'75');
 prep.setAuthProgress('restored');prep.setAuthProgress('authenticated');assert.equal(meter.getAttribute('aria-valuenow'),'2');
 prep.setAuthProgress('review');prep.showPreparingOverlay('Finalizando…','checkout');
 assert.ok(meter.closest('.is-auth-recovery.is-finalizing'));prep.hidePreparingOverlay('auth');assert.ok(meter.closest('.is-visible'));
 prep.setAuthProgress('ordered',{result:'failure',redirect:'/received/'});prep.setAuthProgress('ordered',{result:'success'});assert.equal(meter.getAttribute('aria-valuenow'),'3');
 prep.setAuthProgress('ordered',{result:'success',redirect:'/received/'});assert.equal(meter.getAttribute('aria-valuenow'),'4');assert.equal(fill.style.strokeDashoffset,'0');
 assert.equal(meter.querySelector('.ctwpml-auth-energy').hasAttribute('hidden'),true);assert.equal(events.filter(e=>e[0]==='CHK_AUTH_PROCESSING_STAGE').length,5);
 prep.hidePreparingOverlay();assert.equal(meter.closest('#ctwpml-preparing-overlay').classList.contains('is-visible'),false);
});
