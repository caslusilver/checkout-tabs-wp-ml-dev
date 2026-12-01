// Actual reset/handoff PHP, adapter, processing UI and review continuation; native transports isolated.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),php=(file,flag)=>{const r=spawnSync(process.env.VAULT_PHP,[file,flag],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
const reset=php('tests/password-recovery.test.php','--reset-markup'),handoff=php('tests/password-purchase.test.php','--purchase-markup'),invite=php('tests/passkeys.test.php','--reset-enroll-markup');
const restored=JSON.parse(php('tests/password-purchase.test.php','--automatic-response')),accepted=JSON.parse(php('tests/password-purchase.test.php','--auto-review')),rejected=JSON.parse(php('tests/password-purchase.test.php','--auto-review-rejected'));
const source=read('assets/js/address-ml-modal.js'),jquery=read(require.resolve('jquery'));
const bootstrap=source.slice(source.indexOf('    function readAuthResumeSnapshot()'),source.indexOf('    function saveAuthResumeSnapshot('))+source.slice(source.indexOf('    function resumeAfterAuthIfNeeded()'),source.indexOf('    // NOVO: iniciar fluxo automaticamente'));
const continuation=source.slice(source.indexOf('    function ctwpmlContinueAuthReview('),source.indexOf('    function readConfirmedCheckoutPhoneDetails('));
const submitGuard=source.slice(source.indexOf('      function proceedToCheckoutSubmit()'),source.indexOf('      // Tela integral de processamento; mensagem de sucesso'));
const successBinder=source.slice(source.indexOf('  window.CCCheckoutTabs.bindCheckoutSuccess ='),source.indexOf('  window.CCCheckoutTabs.normalizePhoneForCheckout ='));
const successCallback=source.slice(source.indexOf('    window.CCCheckoutTabs.bindCheckoutSuccess(function (data)'),source.indexOf('    // Tela 2: ao preencher o CEP'));
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{for(const width of [390,1280])for(const mode of ['decline','register','cancel','changed','resume_error']){
  const context=await browser.newContext({viewport:{width,height:844}}),page=await context.newPage();page.setDefaultTimeout(12000);
  const events=[],calls=[],errors=[];let authenticated=false;page.on('pageerror',e=>errors.push(e.message));await page.exposeFunction('qaTrace',e=>events.push(e));
  await page.addInitScript(({cancel})=>{
   window.PublicKeyCredential=function(){};const bytes=()=>new Uint8Array([1,2,3]).buffer;
   Object.defineProperty(navigator,'credentials',{value:{create:async()=>{if(cancel)throw new DOMException('fixture','NotAllowedError');return {id:'fixture',rawId:bytes(),type:'public-key',response:{clientDataJSON:bytes(),attestationObject:bytes()}};}}});
  },{cancel:mode==='cancel'});
  await page.route('https://shop.example.test/**',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname.endsWith('.svg'))return route.fulfill({contentType:'image/svg+xml',body:read('assets/shield-lock.svg')});
   if(u.pathname==='/ajax'){
    const body=new URLSearchParams(route.request().postData()),action=body.get('action');calls.push({action,review:body.get('confirm_review')==='1',ack:body.get('enrollment_done')==='1'});
    let data={};
    if(action==='ctwpml_password_finish'){await new Promise(r=>setTimeout(r,400));authenticated=true;data={loggedIn:true,purchasePending:true,sameBrowser:false,message:'Senha definida.'};}
    else if(action==='ctwpml_password_purchase_resume'){
     assert.equal(authenticated,true);assert.equal(body.get('_ajax_nonce'),'fresh-purchase');
     if(mode==='resume_error')return route.fulfill({status:409,json:{success:false,data:{message:'Confira sua compra e tente novamente.'}}});
     data=body.get('confirm_review')==='1'?(mode==='changed'?rejected:accepted):restored;
    }else if(action==='ctwpml_passkey_context')data={nonce:'fresh-engine',loggedIn:authenticated,canRegister:true,hasPasskeys:false,usedPasskey:false,enrollmentSeen:false};
    else if(action==='secure_passkeys_frontend_get_register_options'){assert.equal(authenticated,true);data={challenge:'AQID',timeout:10000,user:{id:'AQID',name:'fixture',displayName:'Fixture'},rp:{name:'Fixture'},pubKeyCredParams:[{type:'public-key',alg:-7}]};}
    else if(action==='secure_passkeys_frontend_register_passkey'){assert.equal(authenticated,true);data={saved:true};}
    else throw Error('Unexpected action '+action);
    return route.fulfill({json:{success:true,data}});
   }
   const resetPage=u.searchParams.has('ctwpml_password');
   const config=`window.ctwpmlPasswordConfig={ajax:'/ajax',checkout:'https://shop.example.test/checkout/',resetPage:${resetPage},purchaseReady:${resetPage&&authenticated},finishNonce:'reset-proof',purchaseNonce:'fresh-purchase'};window.CTWPMLRecovery={authContext:()=>({}),flush:()=>{},checkpoint:(name,ok,detail)=>{qaTrace({name,ok,detail});}};window.cc_params={};window.CCCheckoutTabs={};`;
   const styles=read('assets/css/password-recovery.css')+read('assets/css/preparing-checkout.css')+read('assets/css/passkeys.css');
   let html=resetPage?(authenticated?handoff+invite:reset):'<main id="review"></main>';
   html+=`<style>${styles}</style><style>body p,body h2,body button{color:#fff!important;-webkit-text-fill-color:#fff!important;background:magenta!important}</style><script>${config}</script><script>${jquery}</script>`;
   if(resetPage&&authenticated)html+=`<script>window.ctwpmlPasskeyConfig={ajax:'/ajax',checkout:true,loggedIn:true};</script><script>${read('assets/js/passkeys.js')}</script>`;
   html+=`<script>${read('assets/js/preparing-checkout.js')}</script>`;
   if(!resetPage)html+=`<form class="checkout"></form><script>${read('assets/js/address-ml-screens.js')}</script><script>
    var $=jQuery,currentView='review',ready=false,orderSubmits=0,CTWPML_AUTH_RESUME_KEY='ctwpml_auth_resume_v1',CTWPML_CONFIRMED_PHONE_KEY='phone';
    var state={selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix',checkpoint:CTWPMLRecovery.checkpoint};window.CCCheckoutTabsState=state;
    window.CTWPMLPasskeys={beforeCheckout:()=>{throw Error('Invitation repeated on checkout');}};
    var isLoggedIn=()=>true,saveFormSnapshot=()=>{};${continuation}
    ${submitGuard}orderSubmits++;CTWPMLPrepare.showPreparingOverlay('Finalizando seu pedido…','checkout');}
    function ctwpmlReviewGateIsReady(){return ready;}
    function openModal(o){document.getElementById('review').innerHTML=CCCheckoutTabs.AddressMlScreens.renderReviewConfirmScreen({items:[{name:'Fixture',quantity:1,price:'R$ 25,00'}],productCount:1,totalText:'R$ 25,00',paymentLabel:'Pix'});$('.ctwpml-review-terms-checkbox').prop('checked',true);$('#ctwpml-review-confirm').prop('disabled',false).on('click',proceedToCheckoutSubmit);setTimeout(()=>ready=true,200);ctwpmlContinueAuthReview(o.resumeSnapshot);}
    var completions=0,completedProgress=-1;function markOrderCompleted(){completions++;}window.CTWPMLCtaAnim={completeSuccess:()=>{completedProgress=Number(document.querySelector('.ctwpml-preparing-spinner').getAttribute('aria-valuenow'));}};
    ${successBinder}${successCallback}${bootstrap}resumeAfterAuthIfNeeded();</script>`;
   html+=`<script>${read('assets/js/password-recovery.js')}</script>`;
   return route.fulfill({contentType:'text/html',body:'<meta charset="utf-8">'+html});
  });
  await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
  await page.locator('[name=password]').fill('fixture-long-password');await page.locator('[name=confirm]').fill('fixture-long-password');await page.locator('[data-password-finish] button[type=submit]').click();
  await page.waitForSelector('#ctwpml-preparing-overlay.is-visible');assert.equal(await page.locator('main').evaluate(n=>n.inert),true);
  assert.equal(await page.locator('.ctwpml-preparing-spinner').getAttribute('aria-valuenow'),'0');
  await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.id),'ctwpml-preparing-overlay');
  if(mode==='resume_error'){
   await page.waitForFunction(()=>document.querySelector('main [data-password-feedback]')?.textContent==='Confira sua compra e tente novamente.');
   assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),false);assert.equal(await page.locator('main').evaluate(n=>n.inert),false);assert.equal(await page.locator('[data-password-resume]').isEnabled(),true);
  }else{
   await page.waitForSelector('#ctwpml-passkey-enroll:not([hidden])');assert.equal(new URL(page.url()).searchParams.get('ctwpml_password'),'reset');
   assert.equal(await page.locator('#ctwpml-passkey-enroll h2').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(23, 36, 45)');assert.equal(await page.locator('[data-ctwpml-passkey-dismiss]').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(0, 99, 206)');
   assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),false);assert.equal(calls.some(c=>c.review),false);
   assert.equal(await page.locator('.ctwpml-preparing-spinner').getAttribute('aria-valuenow'),'2');
   if(process.env.AUTH_QA_OUTPUT&&mode==='register'){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+'/reset-invite-'+width+'.png'});}
   if(mode==='register'||mode==='cancel'){
    await page.locator('[data-ctwpml-passkey-register]').click();
    if(mode==='cancel'){await page.waitForFunction(()=>document.querySelector('.ctwpml-passkey-message').textContent.includes('cancelado'));await page.locator('[data-ctwpml-passkey-dismiss]').click();}
   }else await page.locator('[data-ctwpml-passkey-dismiss]').click();
   await page.waitForURL(u=>!u.searchParams.has('ctwpml_password'));
   if(mode==='changed'){
    await page.waitForFunction(()=>state.__ctwpmlAuthReviewContinuation===null);assert.equal(await page.evaluate(()=>orderSubmits),0);assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),false);assert.equal(await page.locator('main').evaluate(n=>n.inert),false);
    await page.clock.install();await page.evaluate(()=>CTWPMLPrepare.showPreparingOverlay('Conferindo sua compra…','auth'));await page.clock.fastForward(60001);
    assert.equal(await page.evaluate(()=>state.__ctwpmlAuthProcessingExpired),true);assert.equal(await page.locator('main').evaluate(n=>n.inert),false);await page.evaluate(()=>ctwpmlContinueAuthReview(readAuthResumeSnapshot()));assert.equal(await page.evaluate(()=>orderSubmits),0);
   }
   else{await page.waitForFunction(()=>orderSubmits===1);assert.equal(await page.evaluate(()=>state.__ctwpmlAuthResumeInviteHandled),true);assert.equal(await page.locator('#ctwpml-preparing-overlay').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(255, 255, 255)');assert.equal(await page.locator('#ctwpml-preparing-overlay .ctwpml-preparing-title').evaluate(n=>getComputedStyle(n).color),'rgb(0, 117, 255)');assert.equal(await page.locator('.ctwpml-preparing-spinner').getAttribute('aria-valuenow'),'3');}
   assert.equal(calls.filter(c=>c.review).length,1);assert.equal(calls.filter(c=>c.action==='secure_passkeys_frontend_register_passkey').length,mode==='register'?1:0);
   assert.ok(events.some(e=>e.name==='AUTH_RESET_PURCHASE_INVITE_SHOWN'));assert.ok(events.some(e=>e.name==='AUTH_RESET_PURCHASE_INVITE_COMPLETE'));
   if(process.env.AUTH_QA_OUTPUT&&mode==='decline')await page.screenshot({path:process.env.AUTH_QA_OUTPUT+'/reset-processing-'+width+'.png'});
   if(mode==='decline'){
    const fill=page.locator('.ctwpml-auth-fill'),spinner=page.locator('.ctwpml-preparing-spinner');await page.waitForTimeout(750);
    assert.equal(await spinner.evaluate(n=>getComputedStyle(n).animationName),'none');assert.equal(await fill.evaluate(n=>getComputedStyle(n).strokeDashoffset),'25px');
    await page.emulateMedia({reducedMotion:'reduce'});assert.equal(await fill.evaluate(n=>getComputedStyle(n).transitionDuration),'0s');assert.equal(await page.locator('.ctwpml-auth-energy').evaluate(n=>getComputedStyle(n).visibility),'hidden');
    await page.evaluate(()=>CTWPMLPrepare.hidePreparingOverlay('auth'));assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),true);
    await page.evaluate(()=>CTWPMLPrepare.hidePreparingOverlay());assert.equal(await page.locator('#ctwpml-preparing-overlay').isVisible(),false);assert.equal(await page.locator('main').evaluate(n=>n.inert),false);
   }
   if(mode==='register'){
    await page.evaluate(()=>jQuery('form.checkout').triggerHandler('checkout_place_order_success',[{result:'failure'}]));assert.equal(await page.locator('.ctwpml-preparing-spinner').getAttribute('aria-valuenow'),'3');
    await page.evaluate(()=>{window.nativeSuccess={result:'success',redirect:'/order-received/fixture/'};jQuery('form.checkout').triggerHandler('checkout_place_order_success',[nativeSuccess]);jQuery('form.checkout').triggerHandler('checkout_place_order_success',[nativeSuccess]);});
    assert.equal(await page.evaluate(()=>completedProgress),4);assert.equal(await page.evaluate(()=>completions),1);
   }
  }
  assert.deepEqual(errors,[]);assert.ok(!JSON.stringify(events).includes('fixture-long-password'));await context.close();
 }}finally{await browser.close();}
 console.log('Reset 390/1280: native PHP markup/response, blocking processing, invitation before checkout, enrollment/decline/cancel, no duplicate invitation, automatic guarded continuation, changed total and resume failure passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
