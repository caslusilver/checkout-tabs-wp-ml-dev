// Render the actual PHP shortcode/template; Woo transport/storage are isolated fixtures.
const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const php=process.env.VAULT_PHP || 'C:/Users/Dell/AppData/Local/Temp/ctwpml-3141-php-aa65435dc1ee49e7abe4d581f68a6d71/php.exe';
const markup=execFileSync(php,['tests/product-grammage.test.php','markup'],{encoding:'utf8'}),css=readFileSync('assets/css/product-grammage.css','utf8'),js=readFileSync('assets/js/product-grammage.js','utf8');
const out=process.env.GRAMMAGE_QA_OUTPUT || process.env.TEMP;
async function select(page,grams){await page.locator('.cg-ruler').focus();await page.keyboard.press('Home');for(let i=4;i<grams;i+=2)await page.keyboard.press('ArrowRight');await page.waitForTimeout(220);}
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [320,390,736,1280]){
 const page=await browser.newPage({viewport:{width,height:900},hasTouch:true,isMobile:width<700}),errors=[];page.on('pageerror',e=>errors.push(e.message));let calls=0,mode='ok',fields='';
 await page.route('**/*',async route=>{
  const url=new URL(route.request().url());assert.equal(url.hostname,'fixture.example.test');
  if(url.pathname==='/admin-ajax.php'){
   calls++;fields=route.request().postData();await new Promise(r=>setTimeout(r,70));
   if(mode==='offline')return route.abort();
   const conflict=mode==='conflict';return route.fulfill({status:conflict?409:200,contentType:'application/json',body:JSON.stringify({success:!conflict,data:conflict?{replace_required:true,message:'Você já tem outra gramagem deste produto no carrinho.'}:{message:'Seleção no carrinho.',fragments:{},cart_hash:'native-hash'}})});
  }
  if(url.pathname==='/fixture.svg')return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400"><rect width="400" height="400" fill="#f3f5f8"/><rect x="105" y="50" width="190" height="300" rx="20" fill="#e8dfd1"/><rect x="115" y="70" width="170" height="8" fill="#cec2b0"/><rect x="130" y="140" width="140" height="120" rx="12" fill="#fff"/><text x="200" y="195" text-anchor="middle" fill="#17242d" font-size="19">PRODUTO 1</text><text x="200" y="225" text-anchor="middle" fill="#506573" font-size="12">Imagem de referência</text></svg>'});
  if(url.pathname.endsWith('.svg'))return route.fulfill({contentType:'image/svg+xml',body:readFileSync('assets/images/add-shopping-cart.svg','utf8')});
  return route.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f6f8fb}</style><style>'+css+'</style>'+markup+'<style>body.elementor-kit-9 :is(button,h1,h2,p,span,strong,label){color:#fff!important;-webkit-text-fill-color:#fff!important}body.elementor-kit-9 button{background:#f9b!important}</style><script>document.body.className="elementor-kit-9";window.events=[];window.jQuery=function(){return {on:function(){},trigger:function(name,args){events.push({name,args})}}}</script><script>'+js+'</script>'});
 });
 await page.goto('https://fixture.example.test/product-test/');await page.waitForTimeout(420);
 const add=page.locator('[data-add]');assert.equal(calls,0,'Initial selection must not write the cart');assert.equal(await page.locator('[data-selected]').textContent(),'4');assert.equal(await page.locator('[data-grams="4"]').getAttribute('aria-pressed'),'true');assert.equal(await page.locator('.cg-header').count(),0);assert.equal(await page.locator('.cg-back').isVisible(),true);
 await select(page,10);await page.waitForTimeout(450);assert.equal(await page.locator('[data-selected]').textContent(),'10');assert.equal(await page.locator('[data-weight]').textContent(),'12 g');assert.equal((await page.locator('[data-price]').textContent()).replace(/\s/g,' '),'R$ 120,00');
 await page.locator('[data-quantity]').selectOption('6');assert.equal(calls,0,'Changing multiplier must not write the cart');assert.equal(await page.locator('[data-weight]').textContent(),'72 g');assert.match((await page.locator('[data-price]').textContent()).replace(/\s/g,' '),/720,00/);
 await add.click();assert.equal(calls,0);assert.equal(await page.locator("[data-confirm-total]").textContent(),"72 g");await page.locator("[data-confirm]").dblclick({force:true});await page.waitForTimeout(200);assert.equal(calls,1,'overlapping clicks sent twice');assert.match(fields,/name="grams"\r\n\r\n10/);assert.match(fields,/name="quantity"\r\n\r\n6/);assert.equal(await page.evaluate(()=>events[0].name),'added_to_cart');await page.locator('[data-quantity]').selectOption('1');
 assert.deepEqual(await add.evaluate(n=>[getComputedStyle(n).backgroundColor,getComputedStyle(n.querySelector('span')).color,getComputedStyle(n.querySelector('span')).webkitTextFillColor]),['rgb(227, 237, 251)','rgb(41, 104, 200)','rgb(41, 104, 200)']);
 assert.equal(await page.locator('.cg-purchase>h2').evaluate(n=>getComputedStyle(n).color),'rgb(23, 36, 45)');
 mode='conflict';await select(page,4);await add.click();await page.locator("[data-confirm]").click();await page.locator('[data-replace]').waitFor();const before=calls;mode='ok';await page.locator('[data-replace]').click();await page.waitForTimeout(160);assert.equal(calls,before+1);assert.match(fields,/name="replace"\r\n\r\n1/);
 await page.locator('[data-edit]').click();await page.getByRole('textbox',{name:'Quantidade em gramas'}).fill('5');await page.locator('.cg-custom button').click();assert.match(await page.locator('[data-feedback]').textContent(),/2 em 2/);
 await page.getByRole('textbox',{name:'Quantidade em gramas'}).fill('34');await page.locator('.cg-custom button').click();assert.equal(await page.locator('[data-weight]').textContent(),'36 g');assert.equal((await page.locator('[data-price]').textContent()).replace(/\s/g,' '),'R$ 408,00');
 mode='offline';await add.click();await page.locator("[data-confirm]").click();await page.waitForTimeout(200);assert.equal(await add.isEnabled(),true);assert.equal(await page.locator('.cg-cart-link').isVisible(),true);mode='ok';
 await select(page,10);await page.waitForTimeout(450);
 // Mechanical track movement is tested with real pointer input, not native scroll offsets.
 await page.locator('.cg-ruler').evaluate(n=>n.scrollIntoView({block:'center'}));
 const held=await page.locator('.cg-ruler').boundingBox();await page.mouse.move(held.x+held.width/2+35,held.y+35);await page.mouse.down();await page.mouse.move(held.x+held.width/2-25,held.y+35,{steps:6});
 assert.equal(await page.locator('.ctwpml-grams.cg-moving').count(),1);const blur=await page.locator('.cg-ruler button[aria-pressed="false"]').first().evaluate(n=>parseFloat(getComputedStyle(n).filter.replace('blur(','')));assert.ok(blur>0&&blur<=.65);
 await page.mouse.up();await page.waitForTimeout(250);assert.equal(await page.locator('[data-selected]').textContent(),'12');assert.equal(await page.locator('.ctwpml-grams.cg-moving').count(),0);
 await page.locator('.cg-ruler').focus();await page.keyboard.press('Home');await page.waitForTimeout(450);assert.equal(await page.locator('[data-selected]').textContent(),'4');await page.keyboard.press('ArrowRight');assert.equal(await page.locator('[data-selected]').textContent(),'6');
 // Real touch capture must move the fixed-pitch track without a cart request.
 await select(page,10);await page.waitForTimeout(450);await page.locator('.cg-ruler').evaluate(n=>n.scrollIntoView({block:'center'}));
 const rect=await page.locator('.cg-ruler').boundingBox(),cx=rect.x+rect.width/2,cy=rect.y+rect.height/2,transport=await page.context().newCDPSession(page),beforeGesture=calls;
 await transport.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:cx+65,y:cy}]});
 for(let i=1;i<=6;i++){await transport.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:cx+65-i*20,y:cy}]});await page.waitForTimeout(35);}
 await transport.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await page.waitForTimeout(650);
 assert.ok(Number(await page.locator('[data-selected]').textContent())>10,'Finger swipe did not select another detent');assert.equal(calls,beforeGesture,'Gesture must not add a product');
 await select(page,6);await page.waitForTimeout(450);const gramsBefore=Number(await page.locator('[data-selected]').textContent()),mouseRect=await page.locator('.cg-ruler').boundingBox(),mx=mouseRect.x+mouseRect.width/2,my=mouseRect.y+35;await page.mouse.move(mx+50,my);await page.mouse.down();await page.mouse.move(mx-40,my,{steps:8});await page.mouse.up();await page.waitForTimeout(450);assert.ok(Number(await page.locator('[data-selected]').textContent())>gramsBefore,'Mouse drag did not advance ruler');
 await select(page,10);await page.waitForTimeout(450);
 const bounds=await page.locator('.cg-purchase').evaluate(n=>{const r=n.getBoundingClientRect();return [r.left,r.right,document.documentElement.scrollWidth,innerWidth];});assert.ok(bounds[0]>=0&&bounds[1]<=width+.5&&bounds[2]<=bounds[3],JSON.stringify(bounds));
 await page.screenshot({path:out+'/produto-gramagem-'+width+'.png',fullPage:true});
 await page.emulateMedia({reducedMotion:'reduce'});await page.locator('.ctwpml-grams').evaluate(n=>n.classList.add('cg-moving'));assert.equal(await page.locator('.cg-ruler button').first().evaluate(n=>getComputedStyle(n).filter),'none');
 assert.deepEqual(errors,[]);await page.close();
}
console.log('Edge: actual shortcode, 320/390/736/1280, ruler scroll/keyboard, subtle blur/reduced-motion, validation, custom >30, purchased/bonus display, AJAX conflict/retry/offline, native cart event and hostile Elementor contrast passed.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1});
