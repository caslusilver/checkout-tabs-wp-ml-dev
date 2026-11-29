const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs');
const {JSDOM}=require('jsdom'),jquery=require('jquery');
function setup(t){
 const dom=new JSDOM('<body class="ctwpml-ml-only"><form><input id="draft" value="keep"><input type="checkbox" id="terms" checked><input name="shipping_method[0]" value="flat_rate:3" checked></form></body>',{url:'https://fixture.test/checkout/',runScripts:'outside-only',pretendToBeVisual:true});
 t.after(()=>dom.window.close());const w=dom.window,$=jquery(w),events=[],timers=new Map();let tick=0,seq=0,updates=0,submits=0;
 w.setTimeout=(cb,ms)=>{const id=++seq;timers.set(id,{cb,at:tick+ms});return id;};w.clearTimeout=id=>timers.delete(id);
 w.jQuery=$;w.eval(fs.readFileSync('assets/js/woocommerce-events.js','utf8'));
 const state={$ ,params:{ml_only:1},log(){},checkpoint:(...e)=>events.push(e)};w.CCCheckoutTabs.setupWooEvents(state);
 $(w.document.body).on('update_checkout.fixture',()=>updates++).on('checkout.fixture',()=>submits++);
 const settings={url:'/?wc-ajax=update_order_review'};
 return {w,$,state,events,get updates(){return updates;},get submits(){return submits;},advance(ms){tick+=ms;for(const [id,x] of [...timers])if(x.at<=tick){timers.delete(id);x.cb();}},
 start(xhr={status:503,statusText:'error'}){$(w.document.body).trigger('update_checkout');$(w.document).trigger('ajaxSend',[xhr,settings]);return xhr;},
 send(xhr){$(w.document).trigger('ajaxSend',[xhr,settings]);},fail(xhr,extra=settings){$(w.document).trigger('ajaxError',[xhr,extra,xhr.statusText]);},success(){$(w.document.body).trigger('updated_checkout');}};
}
test('503 totals failure recovers without reselecting shipping, clearing drafts or submitting an order',t=>{
 const f=setup(t),first=f.start();f.fail(first);assert.equal(f.state.isUpdateCheckoutInProgress(),true);
 f.advance(750);assert.equal(f.updates,2);const next={status:200};f.send(next);f.success();
 assert.equal(f.state.isUpdateCheckoutInProgress(),false);assert.equal(f.state.hasCheckoutUpdateFailed(),false);
 assert.equal(f.$('#draft').val(),'keep');assert.equal(f.$('#terms').prop('checked'),true);assert.equal(f.$('input[name^="shipping_method"]').val(),'flat_rate:3');
 assert.equal(f.events.filter(e=>e[0]==='CHK_WOO_REVIEW_RECOVERED').length,1);assert.equal(f.submits,0);f.advance(10000);assert.equal(f.updates,2);
});
test('aborted old XHR cannot unlock a newer request or queue a duplicate refresh',t=>{
 const f=setup(t),old=f.start({status:0,statusText:'abort'});f.fail(old);const current=f.start({status:503,statusText:'error'});
 f.fail(old);f.advance(1000);assert.equal(f.updates,2);assert.equal(f.state.isUpdateCheckoutInProgress(),true);
 f.success();assert.equal(f.state.isUpdateCheckoutInProgress(),false);
});
test('two retries maximum; stale totals stay rejected and manual refresh can recover',t=>{
 const f=setup(t);let xhr=f.start();f.fail(xhr);f.advance(750);xhr={status:503};f.send(xhr);f.fail(xhr);f.advance(1500);xhr={status:503};f.send(xhr);f.fail(xhr);
 assert.equal(f.updates,3);assert.equal(f.state.hasCheckoutUpdateFailed(),true);assert.equal(f.state.isUpdateCheckoutInProgress(),false);f.advance(99999);assert.equal(f.updates,3);
 f.start({status:200});f.success();assert.equal(f.state.hasCheckoutUpdateFailed(),false);
});
test('hidden pages defer retry; leaving pages never retry; forbidden responses do not retry',t=>{
 const f=setup(t);Object.defineProperty(f.w.document,'hidden',{configurable:true,value:true});f.fail(f.start());f.advance(750);assert.equal(f.updates,1);
 Object.defineProperty(f.w.document,'hidden',{value:false});f.$(f.w.document).trigger('visibilitychange');assert.equal(f.updates,2);
 f.fail(f.start());f.$(f.w).trigger('pagehide');f.advance(9999);assert.equal(f.updates,3);
 const g=setup(t);g.fail(g.start({status:403}));g.advance(9999);assert.equal(g.updates,1);assert.equal(g.state.hasCheckoutUpdateFailed(),true);
});
test('order POST and unrelated/foreign requests are never retried or classified as totals failures',t=>{
 const f=setup(t);for(const url of ['/?wc-ajax=checkout','/?wc-ajax=checkout&x=1','https://other.test/?wc-ajax=update_order_review','/?action=anything']){
 const xhr={status:503};f.$(f.w.document).trigger('ajaxSend',[xhr,{url}]);f.fail(xhr,{url});}
 f.advance(9999);assert.equal(f.updates,0);assert.equal(f.events.length,0);
});
test('totals recovery does not run during native order processing; checkout error can resume it',t=>{
 const f=setup(t);f.$('form').addClass('checkout processing');f.fail(f.start());f.advance(750);assert.equal(f.updates,1);
 f.$('form').removeClass('processing');f.$(f.w.document.body).trigger('checkout_error');assert.equal(f.updates,2);assert.equal(f.submits,0);
});
test('returning from navigation cache refreshes an interrupted calculation',t=>{
 const f=setup(t);f.fail(f.start());f.$(f.w).trigger('pagehide');f.advance(9999);assert.equal(f.updates,1);
 f.$(f.w).trigger(f.$.Event('pageshow',{originalEvent:{persisted:true}}));assert.equal(f.updates,2);f.success();assert.equal(f.state.isUpdateCheckoutInProgress(),false);
});
test('final submit wait fails immediately on failed totals, even after gate timed out',t=>{
 const vm=require('node:vm'),source=fs.readFileSync('assets/js/address-ml-modal.js','utf8');
 const start=source.indexOf('      function getFinalSubmitSyncState()'),end=source.indexOf('      function resetFinalSubmitControls()',start),events=[];
 const state={hasCheckoutUpdateFailed:()=>true,isUpdateCheckoutInProgress:()=>false,__ctwpmlReviewGate:{active:false,pendingWooUpdate:true},checkpoint:(...e)=>events.push(e)};
 const context={state,Date,setTimeout:()=>assert.fail('Failed totals must not poll forever')};vm.createContext(context);vm.runInContext(source.slice(start,end),context);
 let calls=0;context.waitForFinalSubmitSync((ready,current)=>{calls++;assert.equal(ready,false);assert.equal(current.updateFailed,true);});assert.equal(calls,1);assert.ok(events.some(e=>e[0]==='CHK_FINAL_SUBMIT_WAIT_FAILED'));
});
