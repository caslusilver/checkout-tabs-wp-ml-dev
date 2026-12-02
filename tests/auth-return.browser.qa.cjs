// Actual authentication handler, isolated transports, no account/customer mutation.
const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),assert=require('node:assert/strict');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
 for(const mode of ['create','login'])for(const width of [390,1280]){
  const context=await browser.newContext({viewport:{width,height:844}}),page=await context.newPage(),requests=[],errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('https://shop.example.test/**',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/ajax'){requests.push(new URLSearchParams(route.request().postData()));return route.fulfill({json:{success:true,data:{checkout_url:'https://shop.example.test/checkout/'}}});}
   if(u.searchParams.has('ctwpml_session_refresh'))return route.fulfill({contentType:'text/html',body:'<h1 id="arrived">Checkout recuperado</h1>'});
   return route.fulfill({contentType:'text/html',body:`<meta name="viewport" content="width=device-width,initial-scale=1"><div id="ctwpml-view-auth"><form id="ctwpml-auth-form" data-ctwpml-auth-mode="${mode}"><input id="ctwpml-login-email" value="fixture@example.test"><input id="ctwpml-create-email" value="fixture@example.test"><input id="ctwpml-login-password" value="fixture-password" type="password"><button id="ctwpml-auth-submit">Continuar</button><p id="ctwpml-auth-msg"></p></form></div><script>${readFileSync(require.resolve('jquery'),'utf8')}</script><script>window.cc_params={ajax_url:'/ajax',auth_email_nonce:'fixture',login_nonce:'fixture',recaptcha_enabled:0,checkout_url:'https://shop.example.test/checkout/'};window.ctwpmlPasswordConfig={checkout:'https://shop.example.test/',resetPage:false};sessionStorage.setItem('ctwpml_auth_resume_v1',JSON.stringify({termsChecked:true,selectedShipping:'flat_rate:3',selectedPaymentMethod:'pix'}));</script><script>${readFileSync('assets/js/login-auth-v2.js','utf8')}</script>`});
  });
  // Embedded checkout on home must also return to the real checkout, never reload home.
  await page.goto('https://shop.example.test/');await page.locator('#ctwpml-auth-submit').click();await page.waitForURL(u=>u.pathname==='/checkout/'&&u.searchParams.has('ctwpml_session_refresh'));
  assert.equal(requests.length,1);assert.equal(requests[0].get('ctwpml_context'),'checkout-final');assert.equal(requests[0].get('action'),mode==='login'?'ctwpml_login':'ctwpml_auth_email');
  assert.equal(await page.evaluate(()=>JSON.parse(sessionStorage.getItem('ctwpml_auth_resume_v1')).termsChecked),true);assert.deepEqual(errors,[]);await context.close();
 }
}finally{await browser.close();}console.log('New account/password login 390/1280: one request, canonical checkout navigation from home embedding, preserved checkout intent passed.');})().catch(e=>{console.error(e);process.exitCode=1;});
