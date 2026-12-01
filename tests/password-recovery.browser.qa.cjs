// Actual PHP dialog/reset markup and CSS/JS; isolated browser, no email or real account.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const output=process.env.AUTH_QA_OUTPUT;assert.ok(output);mkdirSync(output,{recursive:true});
const php=mode=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-recovery.test.php',mode],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
const dialog=php('--markup'),reset=php('--reset-markup'),footer=php('--footer-markup'),css=readFileSync('assets/css/password-recovery.css','utf8'),js=readFileSync('assets/js/password-recovery.js','utf8');
const hostile='<style>button,input,label,p,h1,h2{color:white;-webkit-text-fill-color:white;background:magenta}button:hover{opacity:.1;color:white}input::placeholder{color:white}</style>';
let calls=[],events=[],fail=false,ready=false;
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{
  for(const viewport of [{width:390,height:844},{width:1280,height:900}]){
   const context=await browser.newContext({viewport}),page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
   await context.route('https://shop.example.test/**',async route=>{
    const url=new URL(route.request().url());if(url.pathname==='/ajax'){
     const body=Object.fromEntries(new URLSearchParams(route.request().postData()));calls.push(body);
     const data=body.action.endsWith('request')?{message:'Se houver uma conta, você receberá o link.',statusNonce:'fixture-status'}:body.action.endsWith('status')?{ready}:{loggedIn:true,sameBrowser:true,message:'Senha salva. Retomando sua compra…'};
     await route.fulfill({status:fail?503:200,contentType:'application/json',body:JSON.stringify({success:!fail,data:fail?{message:'Tente novamente.'}:data})});return;
    }
    if(url.searchParams.has('ctwpml_session_refresh')){await route.fulfill({contentType:'text/html',body:'<h1>Compra retomada</h1>'});return;}
    if(url.pathname==='/footer-order/'){
     await route.fulfill({contentType:'text/html',body:footer+`<style>${css}</style>${hostile}`});return;
    }
    const markup=url.searchParams.has('ctwpml_password')?reset:dialog;
    await route.fulfill({contentType:'text/html',body:markup+`<style>${css}</style>${hostile}<script>window.ctwpmlPasswordConfig={ajax:'/ajax',checkout:'https://shop.example.test/checkout/',requestNonce:'fixture',finishNonce:'fixture'};window.trace=[];window.CTWPMLRecovery={authContext:()=>({ctwpml_recovery_trace:'trace',ctwpml_recovery_proof:'proof'}),flush:()=>{},checkpoint:(name,ok,data)=>window.trace.push({name,ok,data})};</script><script>${js}</script>`});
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
   await page.keyboard.press('Escape');assert.equal(await page.locator('dialog').evaluate(n=>n.open),false);assert.equal(await page.locator('#checkout-kept').inputValue(),'Edited address');
   await page.locator('[data-ctwpml-password-recovery]').click();fail=true;await page.locator('dialog button[type=submit]').click();await page.waitForFunction(()=>document.querySelector('dialog [data-password-feedback]').textContent==='Tente novamente.');
   assert.equal(await page.locator('dialog button[type=submit]').isEnabled(),true);fail=false;
   events.push(...await page.evaluate(()=>window.trace));
   await page.goto('https://shop.example.test/checkout/?ctwpml_password=reset');
   await page.locator('[data-password-finish] [name=password]').fill('fixture-password');await page.locator('[name=confirm]').fill('different-password');
   const previous=calls.length;await page.locator('[data-password-finish] button').click();await page.waitForFunction(()=>document.querySelector('main [data-password-feedback]').textContent.includes('mesma senha'));assert.equal(calls.length,previous);
   await page.screenshot({path:output+`/password-reset-${viewport.width}.png`});
   await page.locator('[name=confirm]').fill('fixture-password');await page.locator('[data-password-finish] button').click();await page.waitForURL('**ctwpml_session_refresh=*');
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
   await context.close();
  }
  assert.ok(events.some(e=>e.name==='AUTH_RESET_CLOSE'));assert.ok(events.some(e=>e.name==='AUTH_REQUEST_ERROR'&&!e.ok));
  assert.ok(events.every(e=>!JSON.stringify(e.data).includes('fixture-password')));
  console.log('Edge 390/1280: actual PHP recovery/reset UI, late hostile CSS, safe errors, duplicate-submit guard, cancellation and canonical checkout return passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
