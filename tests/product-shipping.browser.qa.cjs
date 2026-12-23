const {chromium}=require('playwright'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const php=process.env.VAULT_PHP,read=p=>fs.readFileSync(p,'utf8');
const markup=execFileSync(php,['tests/product-grammage.test.php','markup'],{encoding:'utf8'}),css=read('assets/css/product-grammage.css');
const scripts=read('assets/js/product-grammage.js')+'\n'+read('assets/js/product-shipping.js');
const parse=text=>Object.fromEntries([...String(text).matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)(?=\r\n--)/g)].map(m=>[m[1],m[2]]));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [320,390,768,1280]){
 const context=await browser.newContext({viewport:{width,height:850},hasTouch:true,reducedMotion:width===390?'reduce':'no-preference'}),page=await context.newPage(),errors=[],events=[];let requests=0,cart=0,mode='flash';page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://fixture.example.test/**',async route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.pathname==='/admin-ajax.php'){
   const fields=parse(req.postData());
   if(fields.action==='ctwpml_grammage_add'){cart++;return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{message:'Seleção no carrinho.',checkout_url:'https://fixture.example.test/checkout/'}})});}
   if(fields.command==='events'){events.push(...JSON.parse(fields.events));return route.fulfill({contentType:'application/json',body:'{"success":true,"data":{}}'});}
   if(fields.command==='dispatch')return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{now:Date.now()/1000,dispatch:{today:false,next_at:Date.now()/1000+86400,label:'amanhã, às 15:00',refresh_at:Date.now()/1000+60}}})});
   requests++;await new Promise(r=>setTimeout(r,150));
   if(mode==='rate')return route.fulfill({status:429,contentType:'application/json',body:JSON.stringify({success:false,data:{message:'Muitas consultas. Aguarde um minuto.',retry_after:60}})});
   if(mode==='error')return route.fulfill({status:502,contentType:'application/json',body:JSON.stringify({success:false,data:{message:'Serviço temporariamente indisponível.'}})});
   const methods=[...(mode==='flash'?[{id:'motoboy',price:18.5,deadline:''}]:[]),{id:'sedex',price:28.9,deadline:'2 dias úteis'},{id:'pacmini',price:19.9,deadline:'5 dias úteis'}];
   return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{methods,cache:'provider',now:Date.now()/1000,expires_at:Date.now()/1000+1800,dispatch:{today:true,next_at:Date.now()/1000+3600,label:'hoje, às 15:00',refresh_at:Date.now()/1000+60}}})});
  }
  if(/\.(svg|png)$/.test(url.pathname)){const name=url.pathname.split('/').pop();return route.fulfill({contentType:name.endsWith('.png')?'image/png':'image/svg+xml',body:fs.existsSync('assets/images/'+name)?fs.readFileSync('assets/images/'+name):'<svg xmlns="http://www.w3.org/2000/svg" width="250" height="250"><rect width="250" height="250" fill="#e0e9e4"/></svg>'});}
  return route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f5f7fa} .elementor-frame{max-width:900px;margin:auto;overflow:hidden;transform:translateZ(0);border-radius:24px}</style><style>'+css+'</style><div class="elementor-frame">'+markup+'</div><style>body.kit :is(button,span,strong,label,select,option,small,p,b,input){color:white!important;-webkit-text-fill-color:white!important}body.kit button{background:pink!important}</style><script>document.body.className="kit";</script><script>'+scripts+'</script>'});
 });
 await page.goto('https://fixture.example.test/product/');const dialog=page.locator('[data-quote-dialog]'),input=dialog.locator('input'),submit=dialog.locator('[data-quote-submit]');
 assert.equal(await dialog.isVisible(),true);assert.equal(await page.locator('.ctwpml-grams [data-quote-dialog]').count(),0,'Dialog escapes clipped Elementor root');assert.equal(cart,0);assert.equal(requests,0);
 await submit.click();assert.match(await dialog.locator('[data-quote-error]').textContent(),/8 dígitos/);assert.equal(requests,0);
 await input.fill('01001000');await submit.click();await page.waitForTimeout(20);assert.equal(await submit.isDisabled(),true);await dialog.waitFor({state:'hidden'});
 const overlay=page.locator('.ctwpml-flash-reveal');assert.equal(await overlay.isVisible(),true);
 assert.deepEqual(await overlay.evaluate(n=>{const r=n.getBoundingClientRect();return [Math.round(r.x),Math.round(r.y),Math.round(r.width),Math.round(r.height),getComputedStyle(n).pointerEvents]}),[0,0,width,850,'none'],'Reveal covers viewport beyond Elementor bounds');
 if(width===390){assert.equal(await overlay.locator('.cq-reveal-message').evaluate(n=>getComputedStyle(n).animationName),'none');assert.equal(await overlay.locator('img').isVisible(),false);}
 assert.equal(await page.locator('.cq-methods>div').count(),2);assert.equal(await page.locator('.cq-methods').isVisible(),true);assert.match(await page.locator('[data-quote-results]').textContent(),/Flash.*Sedex.*PAC Mini/s);
  assert.equal(await page.evaluate(()=>window.freteData),undefined,'Product estimate does not publish checkout shipping globals');
 assert.equal(await page.locator('.cq-flash-method strong').evaluate(n=>getComputedStyle(n).color),'rgb(8, 116, 67)');
 await page.locator('[data-buy]').click();assert.equal(await page.locator('.cg-confirm').isVisible(),true);assert.equal(await overlay.isVisible(),false);await page.locator('[data-cancel]').click();assert.equal(cart,0);
 await page.reload();assert.equal(await dialog.isVisible(),false);assert.equal(requests,1);assert.equal(await page.locator('.ctwpml-flash-reveal').count(),0,'Browser cache never replays animation');
 await page.locator('[data-quantity]').selectOption('2');assert.match(await page.locator('[data-equation]').textContent(),/2 × 4 g/);assert.equal(requests,1);assert.equal(cart,0);
 if(process.env.GRAMMAGE_QA_OUTPUT)await page.screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/product-shipping-'+width+'.png',fullPage:true});
  await page.evaluate(()=>{const cfg=JSON.parse(document.querySelector('.ctwpml-grams').dataset.config),key='ctwpml_product_quote_v2:'+cfg.quote.scope,data=JSON.parse(localStorage.getItem(key));data.expires=Date.now()-1;localStorage.setItem(key,JSON.stringify(data));});await page.reload();assert.equal(await dialog.isVisible(),true);assert.equal(await page.locator('[data-quote-brand]').textContent(),'FRETE');assert.equal(requests,1,'Expiry does not silently requery the provider');await dialog.locator('.cq-skip').click();
 mode='postal';await page.locator('[data-quote-open]').click();await input.fill('20040002');await submit.click();await dialog.waitFor({state:'hidden'});assert.equal(await page.locator('[data-quote-brand]').textContent(),'CORREIOS');assert.equal(await page.locator('[data-quote-badge]').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(252, 211, 13)');
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 mode='error';await page.locator('[data-quote-open]').click();await input.fill('30140071');await submit.click();await dialog.locator('[data-quote-error]').waitFor();assert.equal(await submit.isEnabled(),true);assert.equal(await dialog.isVisible(),true);
 mode='rate';await submit.click();await page.waitForTimeout(200);assert.equal(await submit.isDisabled(),true);assert.match(await submit.textContent(),/Aguarde/);
 await page.setViewportSize({width,height:300});await input.focus();const bounds=await dialog.boundingBox();assert.ok(bounds.y>=10&&bounds.y+bounds.height<=295,'Dialog fits reduced usable area with internal scrolling');assert.equal(await input.inputValue(),'30140-071');
 await dialog.locator('.cq-skip').click();assert.equal(await page.locator('[data-buy]').isEnabled(),true,'Rate limit never blocks purchase');
 await page.waitForTimeout(1200);assert.ok(events.some(e=>e.name==='FLASH_SHOWN'));assert.ok(events.some(e=>e.name==='MODAL_DISMISSED'));assert.ok(events.every(e=>e.operation&&e.version&&!('cep' in e)),'Events have operation/version but no contact values');assert.deepEqual(errors,[]);
 console.log(width,'full-viewport portal, all freights, contrast, cache/reload, no cart mutation, error/rate recovery, small viewport and events passed');await context.close();
}
// Late Elementor insertion and blocked browser storage preserve functional controls.
const page=await browser.newPage({viewport:{width:390,height:850},reducedMotion:'reduce'});await page.setContent('<style>'+css+'</style><script>'+scripts+'</script>');await page.evaluate(html=>{Object.defineProperty(window,'localStorage',{get(){throw new Error('blocked');}});document.body.insertAdjacentHTML('beforeend',html);},markup);await page.waitForTimeout(300);assert.equal(await page.locator('[data-selected]').textContent(),'4');assert.equal(await page.locator('[data-quote-dialog]').isVisible(),true);await page.locator('.cq-skip').click();assert.equal(await page.locator('[data-buy]').isEnabled(),true);await page.close();
console.log('Late insertion and blocked browser storage preserve selector and purchase controls.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
