// Actual PHP markup/CSS/JS with a simulated VisualViewport; never sends a real email/order.
const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),{spawnSync}=require('node:child_process'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8'),markup=flag=>{const r=spawnSync(process.env.VAULT_PHP,['tests/password-recovery.test.php',flag,'--logo'],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;};
const request=markup('--markup').replace('<meta charset="utf-8">','<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'),reset=markup('--reset-markup');
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 try{for(const width of [320,390,411,1280]){
  const context=await browser.newContext({viewport:{width,height:844},hasTouch:width<768,isMobile:width<768}),page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));let calls=0;
  await page.addInitScript(({width})=>{const v=new EventTarget();Object.assign(v,{width,height:844,offsetTop:0,offsetLeft:0});Object.defineProperty(window,'visualViewport',{value:v,configurable:true});window.resizeVisible=(height,offsetTop=0)=>{Object.assign(v,{height,offsetTop});v.dispatchEvent(new Event('resize'));};},{width});
  await page.route('https://shop.example.test/**',async r=>{
   if(new URL(r.request().url()).pathname.endsWith('.svg'))return r.fulfill({contentType:'image/svg+xml',body:new URL(r.request().url()).pathname==='/logo.svg'?'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 140 34"><text x="0" y="25" font-size="22" font-family="sans-serif" fill="#17242d">Loja de teste</text></svg>':read('assets/shield-lock.svg')});
   if(new URL(r.request().url()).pathname==='/ajax'){calls++;return r.fulfill({json:{success:true,data:{message:'Se houver uma conta, você receberá um link. Seu preenchimento continua salvo.',statusNonce:'fixture',retryAfter:10}}});}
   const isReset=new URL(r.request().url()).pathname==='/new/';
   await r.fulfill({contentType:'text/html',body:(isReset?reset:request)+`<style>${read('assets/css/password-recovery.css')+read('assets/css/email-domains.css')}</style><style>body.kit :is(button,p,h1,h2,label){color:white!important;-webkit-text-fill-color:white!important;background:magenta!important}body.kit button svg path{fill:white!important}</style><script>document.body.classList.add('kit');window.ctwpmlPasswordConfig={ajax:'/ajax',checkout:'https://shop.example.test/checkout/',requestNonce:'fixture',finishNonce:'fixture',resetPage:${isReset}};window.trace=[];window.CTWPMLRecovery={checkpoint:(name,ok,data)=>trace.push({name,ok,data})};</script><script>${read('assets/js/password-recovery.js')+read('assets/js/email-domains.js')}</script>`});
  });
  const fit=async(selector)=>{
   await page.evaluate(()=>resizeVisible(360,30));await page.waitForFunction(()=>document.documentElement.style.getPropertyValue('--ctwpml-password-vheight')==='360px');
   const b=await page.locator(selector).boundingBox();assert.ok(b.y>=30&&b.y+b.height<=390,JSON.stringify({width,selector,b}));
  };
  await page.goto('https://shop.example.test/checkout/');await page.locator('[data-ctwpml-password-recovery]').click();await fit('dialog [type=submit]');await fit('[data-password-close]');
  await page.locator('dialog [name=email]').fill('fixture@');assert.equal(await page.locator('dialog .ctwpml-email-domains button').count(),3);assert.equal(await page.locator('dialog .ctwpml-email-domains button').first().evaluate(n=>getComputedStyle(n).color),'rgb(7, 90, 189)');await page.locator('dialog .ctwpml-email-domains button').first().click();assert.equal(await page.locator('dialog [name=email]').inputValue(),'fixture@gmail.com');assert.equal(calls,0);
  await page.locator('dialog [name=email]').fill('fixture@example.test');await page.locator('dialog [name=email]').focus();await page.waitForTimeout(30);
  const emailBox=await page.locator('dialog [name=email]').boundingBox();assert.ok(emailBox.y>=30&&emailBox.y+emailBox.height<=390);
  if(process.env.AUTH_QA_OUTPUT)await page.screenshot({path:process.env.AUTH_QA_OUTPUT+`/request-before-send-${width}.png`});
  await page.locator('dialog [type=submit]').click();await page.waitForFunction(()=>document.querySelector('dialog [type=submit]').textContent.includes(' s'));
  assert.equal(calls,1);await fit('dialog [type=submit]');await fit('[data-password-close]');assert.equal(await page.locator('#checkout-kept').inputValue(),'Edited address');
  if(process.env.AUTH_QA_OUTPUT){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+`/request-keyboard-${width}.png`});}
  await page.locator('[data-password-close]').click();assert.equal(await page.locator('dialog').isVisible(),false);
  await page.goto('https://shop.example.test/new/');await fit('[data-password-finish] [type=submit]');
  for(const name of ['password','confirm']){
   const field=page.locator(`[data-password-finish] [name=${name}]`);await field.fill('fixture-long-password');await field.focus();await page.waitForTimeout(30);
   const button=page.locator(`[data-password-visibility][aria-controls="${await field.getAttribute('id')}"]`);
   try{await button.click({timeout:3000});}catch(error){console.error(await page.locator('.ctwpml-password-shell,.ctwpml-password-card,[data-password-finish],[data-password-scroll],.ctwpml-password-input').evaluateAll(ns=>ns.map(n=>({class:n.className,box:n.getBoundingClientRect().toJSON(),scroll:n.scrollTop,client:n.clientHeight,height:n.scrollHeight}))));if(process.env.AUTH_QA_OUTPUT)await page.screenshot({path:process.env.AUTH_QA_OUTPUT+'/failed-layout.png'});throw error;}
   assert.equal(await field.getAttribute('type'),'text');assert.equal(await field.inputValue(),'fixture-long-password');assert.equal(await button.getAttribute('aria-pressed'),'true');assert.equal(await button.getAttribute('aria-label'),'Ocultar senha');assert.equal(await button.locator('path').evaluate(n=>getComputedStyle(n).fill),'rgb(7, 90, 189)');
   await fit('[data-password-finish] [type=submit]');assert.equal(await field.evaluate(n=>n===document.activeElement),true);
   await button.click();assert.equal(await field.getAttribute('type'),'password');assert.equal(await button.getAttribute('aria-pressed'),'false');
  }
  await page.locator('[data-password-visibility]').first().click();await page.evaluate(()=>{Object.defineProperty(document,'hidden',{value:true,configurable:true});document.dispatchEvent(new Event('visibilitychange'));});assert.equal(await page.locator('[name=password]').getAttribute('type'),'password');
  await page.evaluate(()=>{Object.defineProperty(document,'hidden',{value:false,configurable:true});document.dispatchEvent(new Event('visibilitychange'));});
  await page.locator('[data-password-visibility]').first().click();await page.locator('[data-password-finish]').evaluate(f=>f.reset());assert.equal(await page.locator('[name=password]').getAttribute('type'),'password');assert.equal(calls,1);
  await page.locator('[name=password]').fill('fixture-long-password');await page.locator('[name=confirm]').fill('different');await page.locator('[name=confirm]').blur();assert.equal(await page.locator('[name=confirm]').getAttribute('aria-invalid'),'true');assert.equal(await page.locator('[name=confirm]').evaluate(n=>getComputedStyle(n).borderColor),'rgb(180, 35, 24)');
  await page.locator('[name=confirm]').fill('fixture-long-password');assert.equal(await page.locator('[name=confirm]').getAttribute('aria-invalid'),'false');assert.equal(await page.locator('[name=confirm]').evaluate(n=>getComputedStyle(n).borderColor),'rgb(20, 119, 70)');assert.equal(await page.locator('[data-password-scroll]').first().evaluate(n=>getComputedStyle(n).overflowY),'visible');await fit('[data-password-finish] [type=submit]');
  await page.locator('[name=password]').fill('another-fixture-password');assert.equal(await page.locator('[name=confirm]').getAttribute('aria-invalid'),'true');await page.locator('[name=password]').fill('fixture-long-password');assert.equal(await page.locator('[name=confirm]').getAttribute('aria-invalid'),'false');
  const logs=await page.evaluate(()=>JSON.stringify(trace));assert.equal(logs.includes('fixture-long-password'),false);assert.ok(logs.includes('AUTH_RESET_PASSWORD_VISIBILITY'));assert.ok(logs.includes('AUTH_RESET_VIEWPORT'));
  if(process.env.AUTH_QA_OUTPUT)await page.screenshot({path:process.env.AUTH_QA_OUTPUT+`/reset-keyboard-${width}.png`});
  await page.evaluate(()=>resizeVisible(innerHeight));await page.waitForFunction(()=>document.documentElement.style.getPropertyValue('--ctwpml-password-vheight')==='844px');
  await page.evaluate(()=>{Object.defineProperty(window,'visualViewport',{value:undefined});window.dispatchEvent(new Event('resize'));});await page.waitForFunction(()=>trace.some(e=>e.name==='AUTH_RESET_VIEWPORT'&&e.data.reason==='layout_viewport'));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);await context.close();
 }}finally{await browser.close();}
 console.log('Recovery 320/390/411/1280: reduced/panned viewport keeps actions visible, email cooldown/close and values work, both password eyes preserve focus/value and mask on reset; late theme contrast and safe diagnostics passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
