/* Real PHP markup and shipped assets, isolated browser: no store/API side effects. */
const {chromium}=require('playwright'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const read=p=>fs.readFileSync(p,'utf8'),markup=execFileSync(process.env.VAULT_PHP,['tests/product-grammage.test.php','markup'],{encoding:'utf8'});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [320,390,736,1280]){
 const context=await browser.newContext({viewport:{width,height:850},hasTouch:true,isMobile:width<681,reducedMotion:'reduce'}),page=await context.newPage(),errors=[];let calls=0;
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://fixture.example.test/**',async route=>{
  if(route.request().url().includes('admin-ajax')){calls++;return route.abort();}
  if(/\.(svg|png)$/.test(new URL(route.request().url()).pathname)){const name=new URL(route.request().url()).pathname.split('/').pop();return route.fulfill({contentType:name.endsWith('.png')?'image/png':'image/svg+xml',body:fs.existsSync('assets/images/'+name)?fs.readFileSync('assets/images/'+name):'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1080"><rect x="10" y="10" width="1060" height="1060" fill="#dbe9e1" stroke="#205d3e" stroke-width="20"/><circle cx="540" cy="540" r="260" fill="#aac7b7"/></svg>'});}
  return route.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f5f7fa}.elementor-frame{max-width:1120px;margin:auto;transform:translateZ(0);overflow:hidden}footer.site{height:1000px}</style><style>'+read('assets/css/product-grammage.css')+'</style><div class="elementor-frame">'+markup+'</div><footer class="site"></footer><style>body.kit img{height:100px!important;object-fit:cover!important}body.kit :is(button,span,strong){color:white!important;-webkit-text-fill-color:white!important}body.kit button{background:pink!important}</style><script>document.body.className="kit"</script><script>'+read('assets/js/product-grammage.js')+'</script>'});
 });
 await page.goto('https://fixture.example.test/product/');await page.waitForTimeout(120);
 const image=page.locator('.cg-image'),mini=page.locator('.cg-mini-portal'),ruler=page.locator('.cg-ruler');
 assert.equal(await mini.isVisible(),false);const img=await image.boundingBox();assert.ok(Math.abs(img.width-img.height)<1,'Full square photo initially');
 assert.equal(await page.locator('.cg-image>.cg-main-image').evaluate(n=>getComputedStyle(n).objectFit),'contain','Late theme cannot crop photo');
 assert.equal(await page.locator('.cg-image>.cg-main-image').evaluate(n=>Math.round(n.getBoundingClientRect().height)),Math.round(img.height));
 await page.locator('[data-quantity]').selectOption('2');
 await page.mouse.move(img.x+img.width/2,Math.min(750,img.y+img.height/2));await page.mouse.wheel(0,img.y+img.height*.85);await page.waitForTimeout(350);
 if(width<681){assert.equal(await mini.isVisible(),true);const m=await mini.boundingBox(),h=await page.locator('.cg-purchase>h2').boundingBox();assert.ok(h.y>=m.y+m.height,'Purchase heading aligned beneath miniature');assert.equal(await mini.locator('img').evaluate(n=>n.getBoundingClientRect().height),52);assert.equal(await mini.locator('strong').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(23, 36, 45)');}
 else assert.equal(await mini.isVisible(),false,'Desktop never minimizes');
 assert.equal(await page.locator('[data-quantity]').inputValue(),'2');
 await ruler.scrollIntoViewIfNeeded();await ruler.focus();await page.keyboard.press('Home');await page.waitForTimeout(200);
 await page.evaluate(()=>window.cells=[...document.querySelectorAll('[data-grams]')]);
 const box=await ruler.boundingBox(),x=box.x+box.width/2,y=box.y+35;
 await page.mouse.move(x+90,y);await page.mouse.down();await page.mouse.move(x-90,y,{steps:12});
 assert.equal(await page.locator('[data-selected]').textContent(),'10');
 const held=await ruler.locator('button').evaluateAll(ns=>ns.map(n=>({y:n.getBoundingClientRect().y,w:n.getBoundingClientRect().width,x:n.getBoundingClientRect().x,t:getComputedStyle(n).transform})));
 assert.ok(held.every(n=>n.w===60&&n.y===held[0].y&&n.t==='none'),'Held cells have fixed pitch, size and vertical alignment');
 assert.ok(held.slice(1).every((n,i)=>Math.abs(n.x-held[i].x-60)<.1));assert.equal(await page.evaluate(()=>cells.every((n,i)=>n===document.querySelectorAll('[data-grams]')[i])),true,'No number DOM replacement');
 await page.mouse.up();await page.waitForTimeout(240);
 const snap=await page.locator('[data-grams="10"]').boundingBox();assert.ok(Math.abs(snap.x+snap.width/2-(box.x+box.width/2))<1,'Exact marker snap after release');
 // Short/incomplete horizontal gestures snap back; vertical gestures do not select another size.
 await page.mouse.move(x,y);await page.mouse.down();await page.mouse.move(x-12,y);await page.mouse.up();await page.waitForTimeout(220);assert.equal(await page.locator('[data-selected]').textContent(),'10');
 const cdp=await context.newCDPSession(page);
 await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});
 await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:x+2,y:y-65}]});
 await page.waitForTimeout(150);await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await page.waitForTimeout(1000);assert.equal(await page.locator('[data-selected]').textContent(),'10');
 await ruler.evaluate(n=>n.scrollIntoView({block:'center'}));await page.waitForTimeout(200);const touchBox=await ruler.boundingBox(),tx=touchBox.x+touchBox.width/2,ty=touchBox.y+35;
 assert.equal(await page.evaluate(({x,y})=>!!document.elementFromPoint(x,y)?.closest('.cg-ruler'),{x:tx-60,y:ty}),true,JSON.stringify(await page.evaluate(({x,y})=>({x,y,hit:document.elementFromPoint(x,y)?.outerHTML.slice(0,160),scroll:scrollY,mini:document.querySelector('.cg-mini-portal').getBoundingClientRect().toJSON()}),{x:tx-60,y:ty})));
 await ruler.evaluate(n=>{window.touchEvents=[];for(const name of ['pointerdown','pointermove','pointerup','pointercancel','lostpointercapture'])n.addEventListener(name,e=>touchEvents.push([name,e.clientX,e.clientY,e.pointerType,document.querySelector('[data-selected]').textContent]));});
 await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:tx-60,y:ty}]});
 for(let step=1;step<=8;step++)await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:tx-60+step*15,y:ty}]});
 await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await page.waitForTimeout(220);assert.equal(await page.locator('[data-selected]').textContent(),'6',JSON.stringify(await page.evaluate(()=>touchEvents)));
 await ruler.focus();await page.keyboard.press('End');assert.equal(await page.locator('[data-selected]').textContent(),'12');await page.keyboard.press('Home');assert.equal(await page.locator('[data-selected]').textContent(),'4');
 await page.locator('[data-grams="6"]').click();assert.equal(await page.locator('[data-selected]').textContent(),'6','Simple click remains available');
 await page.locator('[data-edit]').click();await page.locator('.cg-custom input').fill('34');await page.locator('.cg-custom button').click();assert.equal(await page.locator('[data-selected]').textContent(),'34');assert.match(await page.locator('[data-weight]').textContent(),/72 g/);assert.equal(calls,0,'Photo and gestures never write cart or query provider');
 if(width<681){await page.mouse.wheel(0,-1500);await page.waitForTimeout(200);assert.equal(await mini.isVisible(),false,'Manual upward scroll restores full photo');await page.mouse.move(img.x+50,img.y+50);await page.mouse.wheel(0,img.y+img.height*.9);await page.waitForTimeout(250);await mini.locator('[data-photo-return]').click();await page.waitForTimeout(850);assert.equal(await mini.isVisible(),false);assert.ok(await image.isVisible());assert.equal(await page.locator('[data-selected]').textContent(),'34');}
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
 if(process.env.GRAMMAGE_QA_OUTPUT){await ruler.focus();await page.keyboard.press('Home');await page.locator('[data-quantity]').selectOption('1');await page.evaluate(()=>scrollTo(0,0));await page.waitForTimeout(200);await page.locator('.cg-page').screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/product-photo-'+width+'.png'});if(width<681){await page.evaluate(()=>scrollTo(0,0));await page.mouse.move(100,200);await page.mouse.wheel(0,img.y+img.height);await page.waitForTimeout(300);await page.screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/product-mini-'+width+'.png'});}}
 console.log(width,'full photo, mobile-only summary, stable mouse/touch wheel, partial/vertical gestures, snap, keyboard/custom, selection preservation and late theme passed');await context.close();
}
const late=await browser.newPage({viewport:{width:390,height:850}});await late.setContent('<style>'+read('assets/css/product-grammage.css')+'</style>');await late.addScriptTag({content:read('assets/js/product-grammage.js')});
await late.evaluate(html=>{const temp=document.createElement('div');temp.innerHTML=html;const root=temp.firstElementChild,track=root.querySelector('.cg-ruler-track');track.replaceWith(...track.children);window.savedControls=root.innerHTML;root.innerHTML='';document.body.append(root);},markup);
await late.waitForTimeout(100);assert.equal(await late.locator('.cg-page').getAttribute('data-ready'),null,'Incomplete Elementor wrapper is not marked initialized');
await late.locator('.cg-page').evaluate(root=>root.innerHTML=window.savedControls);await late.waitForTimeout(200);assert.equal(await late.locator('[data-selected]').textContent(),'4');assert.equal(await late.locator('.cg-ruler-track').count(),1,'Previous cached markup receives compatible track');assert.equal(await late.locator('[data-buy]').isEnabled(),true);await late.close();
console.log('Phased Elementor insertion and previous-release markup preserve initialization and purchase controls.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1});
