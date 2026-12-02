// Actual PHP dialog/reset markup and CSS/JS; isolated browser, no email or real account.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const output=process.env.AUTH_QA_OUTPUT;assert.ok(output);mkdirSync(output,{recursive:true});
const php=(...mode)=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-recovery.test.php',...mode],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
const dialog=php('--markup'),reset=php('--reset-markup','--logo'),footer=php('--footer-markup'),css=readFileSync('assets/css/password-recovery.css','utf8'),js=readFileSync('assets/js/password-recovery.js','utf8');
const hostile='<style>button,input,label,p,h1,h2{color:white;-webkit-text-fill-color:white;background:magenta}button:hover{opacity:.1;color:white}input::placeholder{color:white}</style>';
let calls=[],events=[],fail=false,ready=false,finishLogged=true,pendingPurchase=false,elsewhere=false;
const auth=readFileSync('assets/js/login-auth-v2.js','utf8'),jquery=readFileSync(require.resolve('jquery'),'utf8');
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  for(const viewport of [{width:390,height:844},{width:1280,height:900}]){
   const context=await browser.newContext({viewport}),page=await context.newPage(),errors=[];await page.clock.install();ready=false;page.on('pageerror',e=>errors.push(e.message));
   await context.route('https://shop.example.test/**',async route=>{
    const url=new URL(route.request().url());
    if(url.pathname.endsWith('/shield-lock.svg')){await route.fulfill({contentType:'image/svg+xml',body:readFileSync('assets/shield-lock.svg','utf8')});return;}
    if(url.pathname==='/logo.svg'){await route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 34"><rect width="180" height="34" rx="6" fill="#075abd"/><text x="15" y="24" font-family="Arial" font-size="20" fill="white">Loja exemplo</text></svg>'});return;}
    if(url.pathname==='/ajax'){
     const body=Object.fromEntries(new URLSearchParams(route.request().postData()));calls.push(body);
     const data=body.action.endsWith('request')?{message:'Se houver uma conta, você receberá o link.',statusNonce:'fixture-status',attempt:1,retryAfter:25}:body.action.endsWith('status')?{ready:elsewhere?false:ready,state:elsewhere?'resume_elsewhere':undefined}:{loggedIn:finishLogged,sameBrowser:true,purchasePending:pendingPurchase,message:'Senha salva. Retomando sua compra…'};if(body.action.endsWith('finish'))ready=finishLogged;
     await route.fulfill({status:fail?503:200,contentType:'application/json',body:JSON.stringify({success:!fail,data:fail?{message:'Tente novamente.'}:data})});return;
    }
    if(url.searchParams.has('ctwpml_session_refresh')){await route.fulfill({contentType:'text/html',body:'<h1>Compra retomada</h1>'});return;}
    if(url.pathname==='/footer-order/'){
     await route.fulfill({contentType:'text/html',body:footer+`<style>${css}</style>${hostile}`});return;
    }
    const markup=url.searchParams.has('ctwpml_password')?reset:dialog;
    await route.fulfill({contentType:'text/html',body:markup+`<style>${css}</style>${hostile}<script>window.ctwpmlPasswordConfig={ajax:'/ajax',checkout:'https://shop.example.test/checkout/',requestNonce:'fixture',finishNonce:'fixture',resetPage:${url.searchParams.has('ctwpml_password')}};window.cc_params={ajax_url:'/ajax',login_nonce:'fixture',recaptcha_enabled:0};window.trace=[];window.CTWPMLRecovery={authContext:()=>({ctwpml_recovery_trace:'trace',ctwpml_recovery_proof:'proof'}),flush:()=>{},checkpoint:(name,ok,data)=>window.trace.push({name,ok,data})};</script><script>${js}</script>${url.searchParams.has('ctwpml_password')?'<script>'+jquery+'</script><script>'+auth+'</script>':''}`});
   });
   await page.goto('https://shop.example.test/checkout/');await page.locator('[data-ctwpml-password-recovery]').click();
   assert.equal(await page.locator('dialog').evaluate(n=>n.open),true);
   assert.equal(await page.locator('dialog [name=email]').inputValue(),'fixture@example.test');
   assert.equal(await page.locator('dialog button[type=submit]').evaluate(n=>getComputedStyle(n).color),'rgb(255, 255, 255)');
   assert.equal(await page.locator('dialog button[type=submit]').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(7, 90, 189)');
   // Deliberately late theme CSS must not overwrite text contrast.
   assert.equal(await page.locator('dialog label').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(23, 36, 45)');
   const bounds=await page.locator('dialog').boundingBox();assert.ok(bounds.x>=0&&bounds.x+bounds.width<=viewport.width);
   await page.screenshot({path:output+`/password-request-${viewport.width}.png`});
   const before=calls.length;await page.locator('dialog form').evaluate(f=>{f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));});
   await page.waitForFunction(()=>document.querySelector('[data-password-feedback]').textContent.includes('receberá'));
   assert.equal(calls.length,before+1);assert.equal(calls.at(-1).ctwpml_recovery_trace,'trace');
   assert.equal(await page.locator('dialog button[type=submit]').isDisabled(),true);assert.ok((await page.locator('dialog button[type=submit]').textContent()).includes('25 s'));
   await page.locator('dialog form').evaluate(f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(calls.length,before+1);await page.clock.fastForward(25000);
   await page.keyboard.press('Escape');assert.equal(await page.locator('dialog').evaluate(n=>n.open),false);assert.equal(await page.locator('#checkout-kept').inputValue(),'Edited address');
   await page.locator('[data-ctwpml-password-recovery]').click();fail=true;await page.locator('dialog button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('dialog [data-password-feedback]').textContent==='Tente novamente.');
   assert.equal(await page.locator('dialog button[type=submit]').isDisabled(),true);fail=false;await page.clock.fastForward(25000);
   events.push(...await page.evaluate(()=>window.trace));
   await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
   assert.equal(await page.locator('.ctwpml-password-brand>a>img').evaluate(n=>Math.round(n.getBoundingClientRect().height)),34);assert.equal(await page.locator('.ctwpml-password-brand>a').getAttribute('href'),'https://shop.example.test/');
   await page.locator('[data-password-finish] [name=password]').fill('fixture-password');await page.locator('[name=confirm]').fill('different-password');
   const previous=calls.length;await page.locator('[data-password-finish] button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('main [data-password-feedback]').textContent.includes('mesma senha'));assert.equal(calls.length,previous);
   await page.screenshot({path:output+`/password-reset-${viewport.width}.png`});
   await page.locator('[name=confirm]').fill('fixture-password');await page.locator('[data-password-finish] button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('[data-password-title]').textContent.includes('Senha definida'));
   assert.ok(page.url().includes('ctwpml_password=reset'));await page.locator('[data-password-return]').click();
   assert.equal(new URL(page.url()).pathname,'/checkout/');assert.equal(new URL(page.url()).searchParams.has('ctwpml_password'),false);assert.deepEqual(errors,[]);
   // Execute the actual PHP wp_footer callbacks with WordPress's script priority.
   await page.goto('https://shop.example.test/footer-order/');await page.locator('#ctwpml-view-auth a').click();
   assert.equal(await page.locator('dialog').evaluate(n=>n.open),true);
   assert.equal(await page.locator('dialog [name=email]').inputValue(),'fixture@example.test');
   await page.screenshot({path:output+`/password-footer-order-${viewport.width}.png`});
   await page.locator('dialog button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('dialog [data-password-feedback]').textContent.includes('receberá'));
   assert.equal(calls.at(-1).action,'ctwpml_password_request');await page.locator('[data-password-close]').click();
   await page.waitForFunction(()=>trace.some(e=>e.name==='AUTH_RESET_UI_READY')&&trace.some(e=>e.name==='AUTH_RESET_OPEN')&&trace.some(e=>e.name==='AUTH_RESET_CLOSE'));
   assert.deepEqual(errors,[]);
   // Email opens in another tab: only the original checkout owns the automatic continuation.
   ready=false;await page.evaluate(()=>sessionStorage.clear());await page.goto('https://shop.example.test/footer-order/');
   const snapshot={view:'review',selectedAddressId:'address-12',selectedShipping:{methodId:'flat_rate:3'},selectedPaymentMethod:'pix',termsChecked:true,autoSubmit:true,addressSnapshot:{number:'12',complement:'A'},billingSnapshot:{phone:'fixture-phone'}};
   await page.evaluate(s=>sessionStorage.setItem('ctwpml_auth_resume_v1',JSON.stringify(s)),snapshot);
   await page.locator('#ctwpml-view-auth a').click();await page.locator('dialog button[type=submit]').click();
   await page.waitForFunction(()=>document.querySelector('dialog [data-password-feedback]').textContent.includes('receberá'));
   let resumes=0;page.on('framenavigated',frame=>{if(frame===page.mainFrame()&&frame.url().includes('ctwpml_session_refresh'))resumes++;});
   const emailTab=await context.newPage();await emailTab.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
   await emailTab.locator('[data-password-finish] [name=password]').fill('fixture-password');await emailTab.locator('[name=confirm]').fill('fixture-password');
   await emailTab.locator('[data-password-finish] button[type=submit]').click();await emailTab.waitForFunction(()=>document.querySelector('[data-password-title]').textContent.includes('Senha definida'));
   // The successful reset broadcasts to the original tab even before it becomes foreground.
   // Waiting for that actual navigation avoids evaluating inside the old, unloading document.
   await page.waitForURL('**ctwpml_session_refresh=*');await page.bringToFront();
   assert.equal(resumes,1);assert.deepEqual(await page.evaluate(()=>JSON.parse(sessionStorage.getItem('ctwpml_auth_resume_v1'))),snapshot);
   assert.ok(emailTab.url().includes('ctwpml_password=reset'));await emailTab.close();
   // When a native sign-on policy refuses auto-login, reuse the existing login module in this UI.
   ready=false;finishLogged=false;await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
   await page.locator('[data-password-finish] [name=password]').fill('fixture-password');await page.locator('[name=confirm]').fill('fixture-password');await page.locator('[data-password-finish] button[type=submit]').click();
   await page.waitForSelector('#ctwpml-auth-form:visible');assert.equal(await page.locator('#ctwpml-auth-submit').textContent(),'Entrar e concluir pedido');
   await page.screenshot({path:output+`/password-login-${viewport.width}.png`});
   await page.locator('#ctwpml-login-password').fill('fixture-password');await page.locator('#ctwpml-auth-submit').click();await page.waitForURL('**ctwpml_session_refresh=*');
   assert.equal(calls.at(-1).action,'ctwpml_login');assert.equal(new URL(page.url()).searchParams.has('ctwpml_password'),false);finishLogged=true;assert.deepEqual(errors,[]);
   // A sign-on policy may require the existing login form even with a verified purchase handoff.
   pendingPurchase=true;finishLogged=false;await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
   await page.locator('[data-password-finish] [name=password]').fill('fixture-password');await page.locator('[name=confirm]').fill('fixture-password');await page.locator('[data-password-finish] button[type=submit]').click();
   await page.waitForSelector('#ctwpml-auth-form:visible');assert.equal(await page.evaluate(()=>ctwpmlPasswordConfig.purchasePending),true);
   await page.locator('#ctwpml-login-password').fill('fixture-password');await page.locator('#ctwpml-auth-submit').click();await page.waitForURL('**ctwpml_session_refresh=*');
   assert.equal(new URL(page.url()).searchParams.get('ctwpml_password'),'reset');pendingPurchase=false;finishLogged=true;
   await page.evaluate(()=>sessionStorage.clear());ready=false;elsewhere=false;await page.goto('https://shop.example.test/footer-order/');
   await page.evaluate(()=>sessionStorage.setItem('ctwpml_auth_resume_v1',JSON.stringify({autoSubmit:true,termsChecked:true,selectedAddressId:'fixture-address'})));
   await page.locator('#ctwpml-view-auth a').click();await page.locator('dialog button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('dialog [data-password-feedback]').textContent.includes('Solicitação 1 de 3'));
   elsewhere=true;await page.clock.fastForward(3001);await page.evaluate(()=>dispatchEvent(new Event('focus')));await page.waitForFunction(()=>document.querySelector('dialog h2').textContent.includes('Tudo certo'));
   assert.equal(await page.locator('dialog form').isVisible(),false);assert.equal(await page.locator('dialog button:visible').count(),0);
   assert.equal(await page.locator('dialog h2').isVisible(),true);assert.equal(await page.locator('dialog [data-password-feedback]').isVisible(),true);
   assert.ok((await page.locator('dialog h2').boundingBox()).x>=(await page.locator('dialog').boundingBox()).x+19);
   assert.deepEqual(await page.evaluate(()=>JSON.parse(sessionStorage.getItem('ctwpml_auth_resume_v1'))),{autoSubmit:false,verifyAutoSubmit:false,termsChecked:true,selectedAddressId:'fixture-address'});
   await page.screenshot({path:output+'/previous-tab-complete-'+viewport.width+'.png'});
   const count=calls.filter(c=>c.action==='ctwpml_password_request').length;
   await page.locator('dialog form').dispatchEvent('submit');await page.clock.fastForward(60000);assert.equal(calls.filter(c=>c.action==='ctwpml_password_request').length,count);
   assert.equal(await page.locator('#checkout-kept').inputValue(),'Edited address');elsewhere=false;
   await context.close();
  }
  assert.ok(events.some(e=>e.name==='AUTH_RESET_CLOSE'));assert.ok(events.some(e=>e.name==='AUTH_REQUEST_ERROR'&&!e.ok));
  assert.ok(events.every(e=>!JSON.stringify(e.data).includes('fixture-password')));
  console.log('Edge 390/1280: actual PHP recovery/reset UI, late hostile CSS, safe errors, duplicate-submit guard, cancellation and canonical checkout return passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
