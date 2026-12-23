const {chromium}=require('playwright'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const read=p=>fs.readFileSync(p,'utf8'),php=process.env.VAULT_PHP||'C:/Users/Dell/AppData/Local/Temp/ctwpml-3141-php-aa65435dc1ee49e7abe4d581f68a6d71/php.exe';
const markup=execFileSync(php,['tests/product-grammage.test.php','markup'],{encoding:'utf8'});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [320,390,768,1280]){
 const page=await browser.newPage({viewport:{width,height:900},isMobile:width<700,hasTouch:true}),errors=[];page.on('pageerror',e=>errors.push(e.message));let calls=0,orders=0,fields='',mode='ok';
 await page.route('https://fixture.example.test/**',async route=>{
  const req=route.request(),url=new URL(req.url());if(url.searchParams.get('wc-ajax')==='checkout'){orders++;throw new Error('No order POST allowed');}
  if(url.pathname==='/admin-ajax.php'){
   calls++;fields=req.postData();await new Promise(r=>setTimeout(r,100));
   if(mode==='offline')return route.abort();
   if(mode==='conflict')return route.fulfill({status:409,contentType:'application/json',body:JSON.stringify({success:false,data:{replace_required:true,message:'Trocar gramagem?'}})});
   return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{message:'Seleção no carrinho.',checkout_url:mode==='foreign'?'https://evil.example.test/':'https://fixture.example.test/checkout/',fragments:{},cart_hash:'fixture'}})});
  }
  if(url.pathname==='/checkout/')return route.fulfill({contentType:'text/html',body:'<h1>Checkout configurado da loja</h1>'});
  if(url.pathname.endsWith('.svg'))return route.fulfill({contentType:'image/svg+xml',body:read('assets/images/add-shopping-cart.svg')});
  return route.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f5f7fa}</style><style>'+read('assets/css/product-grammage.css')+'</style>'+markup+'<style>body.kit :is(button,span,strong,label,select,option){color:white!important;-webkit-text-fill-color:white!important}body.kit button{background:pink!important}body.kit select{background:black!important}</style><script>'+read(require.resolve('jquery'))+'</script><script>document.body.className="kit";jQuery(document.body).on("added_to_cart",()=>sessionStorage.setItem("drawer",Number(sessionStorage.getItem("drawer")||0)+1))</script><script>'+read('assets/js/product-grammage.js')+'</script>'});
 });
 await page.goto('https://fixture.example.test/product-test/');await page.waitForTimeout(420);
 const buy=page.locator('[data-buy]'),add=page.locator('[data-add]'),units=page.locator('[data-quantity]');assert.equal(await units.locator('option').count(),6);
 await page.locator('.cg-ruler').focus();await page.keyboard.press('Home');for(let i=0;i<3;i++)await page.keyboard.press('ArrowRight');await units.selectOption('6');assert.equal(calls,0);assert.equal(await page.locator('[data-weight]').textContent(),'72 g');assert.match(await page.locator('[data-bonus]').textContent(),/60 g comprados/);assert.match(await page.locator('[data-price]').textContent(),/720,00/);
 assert.ok(await page.locator('.cg-price-row').evaluate(n=>[...n.children].every(c=>c.getBoundingClientRect().right<=n.getBoundingClientRect().right+1)),'Price and quantity must fit');
 for(const button of [buy,add])for(const action of ['normal','hover','focus']){if(action==='hover')await button.hover();if(action==='focus')await button.focus();const expected=button===buy?['rgb(52, 131, 250)','rgb(255, 255, 255)']:['rgb(227, 237, 251)','rgb(41, 104, 200)'];assert.deepEqual(await button.evaluate(n=>[getComputedStyle(n).backgroundColor,getComputedStyle(n).webkitTextFillColor]),expected);}
 assert.equal(await units.evaluate(n=>getComputedStyle(n).color),'rgb(23, 36, 45)');
 mode='offline';await buy.click();await page.locator("[data-confirm]").click();await page.waitForTimeout(180);assert.equal(await buy.isEnabled(),true);assert.equal(await units.isEnabled(),true);assert.equal(new URL(page.url()).pathname,'/product-test/');
 mode='foreign';await buy.click();await page.locator("[data-confirm]").click();await page.waitForTimeout(180);assert.match(await page.locator('[data-feedback]').textContent(),/carrinho/);assert.equal(new URL(page.url()).hostname,'fixture.example.test');
 mode='ok';const beforeAdd=calls;await page.evaluate(()=>{document.querySelector('[data-add]').click();document.querySelector('[data-buy]').click();});await page.locator('[data-confirm]').click();await page.waitForTimeout(180);assert.equal(calls,beforeAdd+1,'Both buttons share the same single-flight guard');assert.equal(await page.evaluate(()=>sessionStorage.getItem('drawer')),'1');assert.equal(new URL(page.url()).pathname,'/product-test/');
 if(process.env.GRAMMAGE_QA_OUTPUT&&(width===390||width===1280)){await page.screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/grammage-buy-now-'+width+'.png',fullPage:true});await page.locator('.cg-checkout').screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/grammage-buy-actions-'+width+'.png'});}
 mode='conflict';await buy.click();await page.locator("[data-confirm]").click();await page.locator('[data-replace]').waitFor();const before=calls;mode='ok';
 await Promise.all([page.waitForURL('**/checkout/'),page.locator('[data-replace]').click()]);assert.equal(calls,before+1);assert.match(fields,/name="quantity"\r\n\r\n6/);assert.match(fields,/name="replace"\r\n\r\n1/);
 assert.equal(await page.evaluate(()=>sessionStorage.getItem('drawer')),'1','Buy now must not open the mini cart');assert.equal(orders,0);assert.deepEqual(errors,[]);await page.close();
}
console.log('Edge 320/390/768/1280: multiplier 1..6 updates native totals/bonus without writes; both actions single-flight; buy now uses configured checkout, no drawer/order POST; replace intent, offline recovery, foreign redirect rejection and late-theme contrast passed.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1});
