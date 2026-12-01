// Two independent cookie/storage contexts; actual PHP handoff and checkout renderer, mocked native transport.
const {chromium}=require('playwright'),{spawnSync}=require('node:child_process'),{readFileSync,mkdirSync}=require('node:fs'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),php=flag=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-purchase.test.php',flag],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
const markup=php('--purchase-markup'),restored=JSON.parse(php('--response')),js=read('assets/js/password-recovery.js'),source=read('assets/js/address-ml-modal.js'),jquery=read(require.resolve('jquery'));
const reviewRestore='try {\n'+source.slice(source.indexOf('            if (authResumeContext && authResumeContext.resumeAfterAuth)'),source.indexOf('          // Cupons aplicados: render imediato'));
const bootstrap=source.slice(source.indexOf('    function readAuthResumeSnapshot()'),source.indexOf('    function saveAuthResumeSnapshot('))+source.slice(source.indexOf('    function resumeAfterAuthIfNeeded()'),source.indexOf('    // NOVO: iniciar fluxo automaticamente'));
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try {for(const width of [390,1280]){
  const original=await browser.newContext({viewport:{width,height:844}}),email=await browser.newContext({viewport:{width,height:844}});let claims=0,conflict=false,fail=false;const errors=[];
  const route=async r=>{
   const u=new URL(r.request().url());if(u.pathname.endsWith('shield-lock.svg'))return r.fulfill({contentType:'image/svg+xml',body:read('assets/shield-lock.svg')});
   if(u.pathname==='/ajax'){
    const data=Object.fromEntries(new URLSearchParams(r.request().postData()));
    if(data.action==='ctwpml_password_purchase_resume'){claims++;await new Promise(resolve=>setTimeout(resolve,40));return r.fulfill({status:fail?409:200,json:fail?{success:false,data:{message:'Tente novamente.'}}:{success:true,data:conflict&&data.replace_cart!=='1'?{conflict:true,cartRevision:'revision',message:'Existe outro carrinho. Confirme para substituir.'}:restored}});}
    return r.fulfill({json:{success:true,data:{ready:false,state:'resume_elsewhere'}}});
   }
   const config=`window.ctwpmlPasswordConfig={ajax:'/ajax',checkout:'https://shop.example.test/checkout/',purchaseNonce:'fixture',resetPage:${u.searchParams.has('ctwpml_password')},purchaseReady:${u.searchParams.has('ctwpml_password')}};window.trace=[];window.CTWPMLRecovery={flush:()=>{},checkpoint:(name,ok,data)=>trace.push({name,ok,data})};`;
   let body=markup+`<style>${read('assets/css/password-recovery.css')}</style><style>button,p,h1,label{color:white!important;-webkit-text-fill-color:white!important;background:magenta}</style><script>${config}</script>`;
   if(!u.searchParams.has('ctwpml_password'))body=`<input id="native-terms" type="checkbox" hidden><main id="final-review"></main><script>${config}</script><script>${jquery}</script><script>window.cc_params={};window.CCCheckoutTabs={};</script><script>${read('assets/js/address-ml-screens.js')}</script><script>
    var CTWPML_AUTH_RESUME_KEY='ctwpml_auth_resume_v1',CTWPML_CONFIRMED_PHONE_KEY='ctwpml_confirmed_phone_v1';var state={checkpoint:()=>{}},isLoggedIn=()=>true,saveFormSnapshot=()=>{},ctwpmlReviewGateApplyCtaState=()=>{},ctwpmlSyncWooTerms=v=>document.getElementById('native-terms').checked=v;
    var openModal=o=>{window.restoredView=o.resumeSnapshot;document.getElementById('final-review').innerHTML=CCCheckoutTabs.AddressMlScreens.renderReviewConfirmScreen({items:[{name:'Produto de teste',quantity:2,price:'R$ 20,00'}],productCount:2,subtotalText:'R$ 20,00',shippingText:'R$ 5,00',totalText:'R$ 25,00',paymentLabel:'Pix',billingName:'Fixture',addressSubtitle:'Test street, 12'});var authResumeContext=o.resumeSnapshot;${reviewRestore}};
    ${bootstrap};resumeAfterAuthIfNeeded();</script>`;
   await r.fulfill({contentType:'text/html',body:body+`<script>${js}</script>`});
  };
  await email.route('https://shop.example.test/**',route);const page=await email.newPage();page.on('pageerror',e=>errors.push(e.message));
  // No cloned sessionStorage or original cookies: this is the regression from the private-tab test.
  await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');await page.waitForURL('**ctwpml_session_refresh=*');
  assert.equal(claims,1);assert.equal(await page.locator('#ctwpml-review-terms').isChecked(),true);assert.equal(await page.locator('#native-terms').isChecked(),true);assert.equal(await page.evaluate(()=>restoredView.view),'review');assert.equal(await page.evaluate(()=>restoredView.autoSubmit),false);assert.equal(await page.evaluate(()=>restoredView.selectedPaymentMethod),'pix');assert.equal(await page.evaluate(()=>restoredView.selectedShipping.methodId),'flat_rate:3');assert.equal(await page.evaluate(()=>restoredView.addressSnapshot.complement),'A');
  await original.route('https://shop.example.test/**',route);const old=await original.newPage();await old.goto('https://shop.example.test/checkout/');await old.evaluate(()=>sessionStorage.setItem('original-only','kept'));assert.equal(await page.evaluate(()=>sessionStorage.getItem('original-only')),null);
  // Failure stays in the branded page and releases retry; simultaneous clicks cannot duplicate a claim.
  fail=true;await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');await page.waitForFunction(()=>document.querySelector('main [data-password-feedback]').textContent==='Tente novamente.');
  assert.equal(await page.locator('[data-password-resume]').isEnabled(),true);assert.equal(await page.locator('[data-password-resume]').evaluate(n=>getComputedStyle(n).color),'rgb(255, 255, 255)');
  conflict=true;fail=false;const before=claims;await page.locator('[data-password-resume]').evaluate(b=>{b.click();b.click();});await page.waitForFunction(()=>document.querySelector('[data-password-resume]').dataset.replace==='1');assert.equal(claims,before+1);
  if(process.env.AUTH_QA_OUTPUT){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+`/purchase-conflict-${width}.png`});}
  await page.locator('[data-password-resume]').click();await page.waitForURL('**ctwpml_session_refresh=*');assert.equal(await page.evaluate(()=>restoredView.view),'review');assert.deepEqual(errors,[]);
  await email.close();await original.close();
 }}finally{await browser.close();}
 console.log('Edge 390/1280: independent storage contexts, PHP handoff, final review restoration, safe retry, explicit cart conflict and duplicate-click guard passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
