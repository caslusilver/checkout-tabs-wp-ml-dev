const{test}=require('node:test'),assert=require('node:assert/strict'),{readFileSync}=require('node:fs'),{JSDOM}=require('jsdom'),jquery=require('jquery');
function setup(t){
 const dom=new JSDOM('<div id="ctwpml-root"><div id="review"></div><input id="draft" value="Dados preservados"></div><form class="checkout"></form>',{url:'https://shop.example.test/checkout/',runScripts:'outside-only'});t.after(()=>dom.window.close());const w=dom.window,$=jquery(w);w.jQuery=$;w.cc_params={ajax_url:'/ajax',cart_thumbs_nonce:'fixture',cart_url:'/cart/'};w.eval(readFileSync('assets/js/address-ml-screens.js','utf8'));
 w.document.querySelector('#review').innerHTML=w.CCCheckoutTabs.AddressMlScreens.renderReviewConfirmScreen({items:[{key:'a'.repeat(32),name:'Product <options>',quantity:2,price:'R$ 20,00'}]});
 w.state={params:w.cc_params,checkpoint(){}};w.currentView='review';w.ctwpmlSetReviewCtaEnabled=enabled=>$('#ctwpml-review-confirm').prop('disabled',!enabled);w.ctwpmlReviewGateApplyCtaState=()=>w.ctwpmlSetReviewCtaEnabled(true);w.showNotification=message=>w.lastNotice=message;w.showReviewConfirmScreen=opts=>w.lastReview=opts;
 const calls=[];$.ajax=opts=>calls.push(opts);w.eval(readFileSync('assets/js/address-ml-woo-host.js','utf8'));const src=readFileSync('assets/js/address-ml-modal.js','utf8');w.eval(src.slice(src.indexOf('    // Exact cart line removal;'),src.indexOf('    // Tela 4 (Revise e confirme): termos')));
 return{w,$,calls};
}
test('exact-key removal works before accepting terms, blocks duplicates and reuses review preparation',async t=>{
 const{w,$,calls}=setup(t);$('.ctwpml-review-remove-item').trigger('click').trigger('click');assert.equal(calls.length,1);assert.equal(calls[0].data.key,'a'.repeat(32));assert.equal(calls[0].data._ajax_nonce,'fixture');assert.equal($('#ctwpml-review-confirm').prop('disabled'),true);
 calls[0].success({success:true,data:{item_count:1}});await new Promise(r=>setTimeout(r,0));assert.equal(w.lastReview.preserveTerms,true);assert.equal(w.state.__ctwpmlCartRemoving,false);assert.equal($('#draft').val(),'Dados preservados');
});
test('failed remove preserves data/terms and revalidates an uncertain cart before payment; processing form cannot be mutated',async t=>{
 const{w,$,calls}=setup(t);$('#ctwpml-review-terms').prop('checked',true);$('form').addClass('processing');$('.ctwpml-review-remove-item').trigger('click');assert.equal(calls.length,0);$('form').removeClass('processing');$('.ctwpml-review-remove-item').trigger('click');calls[0].error({},'timeout','timeout');await new Promise(r=>setTimeout(r,0));
 assert.equal(w.state.__ctwpmlCartRemoving,false);assert.equal($('.ctwpml-review-remove-item').prop('disabled'),false);assert.equal($('#ctwpml-review-confirm').prop('disabled'),true);assert.equal($('#ctwpml-review-terms').prop('checked'),true);assert.equal($('#draft').val(),'Dados preservados');assert.equal(w.lastReview.preserveTerms,true);assert.match(w.lastNotice,/Tente novamente/);
});
