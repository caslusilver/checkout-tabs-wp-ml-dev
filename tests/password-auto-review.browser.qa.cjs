// Real renderer/continuation and PHP proof-bound authorization; no real order is created.
const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),source=read('assets/js/address-ml-modal.js'),continuation=source.slice(source.indexOf('    function ctwpmlContinueAuthReview('),source.indexOf('    function readConfirmedCheckoutPhoneDetails('));
const php=flag=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-purchase.test.php',flag],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return JSON.parse(r.stdout);};
const accepted=php('--auto-review'),rejected=php('--auto-review-rejected');assert.equal(accepted.autoSubmit,true);assert.equal(rejected.autoSubmit,false);
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [390,1280])for(const mode of ['accepted','rejected','manual']){
 const page=await browser.newPage({viewport:{width,height:844}}),errors=[];let calls=0;page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://shop.example.test/**',async r=>{
  if(new URL(r.request().url()).pathname==='/ajax'){calls++;const body=new URLSearchParams(r.request().postData());assert.equal(body.get('confirm_review'),'1');assert.equal(body.get('_ajax_nonce'),'bound');await new Promise(resolve=>setTimeout(resolve,250));return r.fulfill({json:{success:true,data:mode==='rejected'?rejected:accepted}});}
  await r.fulfill({contentType:'text/html',body:`<meta name="viewport" content="width=device-width,initial-scale=1"><div id="review"></div><script>${read(require.resolve('jquery'))}</script><script>window.cc_params={};window.CCCheckoutTabs={};</script><script>${read('assets/js/address-ml-screens.js')}</script><script>
   var $=jQuery,currentView='review',ready=false,clicks=0;var state={selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix',checkpoint:()=>{}};window.ctwpmlPasswordConfig={ajax:'/ajax',purchaseNonce:'bound'};
   document.getElementById('review').innerHTML=CCCheckoutTabs.AddressMlScreens.renderReviewConfirmScreen({items:[{name:'Fixture',quantity:1,price:'R$ 25,00'}],productCount:1,totalText:'R$ 25,00',paymentLabel:'Pix'});
   $('.ctwpml-review-terms-checkbox').prop('checked',true);$('#ctwpml-review-confirm').prop('disabled',false).on('click',()=>{clicks++;});
   function ctwpmlReviewGateIsReady(){return ready;}${continuation}
   ctwpmlContinueAuthReview({verifyAutoSubmit:true,selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix'});
  </script>`});
 });
 await page.goto('https://shop.example.test/review/');await page.waitForTimeout(200);assert.equal(calls,0);await page.evaluate(()=>ready=true);await page.waitForFunction(()=>state.__ctwpmlAuthReviewContinuation!==null);for(let i=0;i<40&&!calls;i++)await page.waitForTimeout(20);assert.equal(calls,1);
 if(mode==='manual')await page.locator('#ctwpml-review-confirm').click();await page.waitForFunction(()=>state.__ctwpmlAuthReviewContinuation===null);await page.waitForTimeout(350);assert.equal(await page.evaluate(()=>clicks),mode==='rejected'?0:1);assert.equal(calls,1);assert.equal(await page.locator('.ctwpml-review-terms-checkbox').first().isChecked(),true);assert.deepEqual(errors,[]);await page.close();
}
}finally{await browser.close();}console.log('Automatic review 390/1280: native proof-bound PHP allows unchanged intent once after readiness; real value change and concurrent manual click never duplicate or force an order.');})().catch(e=>{console.error(e);process.exitCode=1;});
