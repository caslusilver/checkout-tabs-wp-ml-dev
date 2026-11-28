// Actual public controller/CSS, isolated transport. No shop or payment is contacted.
const {chromium}=require('playwright'),{readFileSync}=require('node:fs'),assert=require('node:assert/strict');
const read=p=>readFileSync(p,'utf8');
function form(text){const out={};for(const m of (text||'').matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)(?=\r\n--)/g))out[m[1]]=m[2];return out;}
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [320,390,1280]){
 const page=await browser.newPage({viewport:{width,height:850}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let state='available',chance=0,applications=0,retries=0;
 page.setDefaultTimeout(8000);await page.route('**/*',async route=>{
  const u=new URL(route.request().url());assert.equal(u.hostname,'fixture.example.test');
  if(u.pathname==='/ajax'){
   const f=form(route.request().postData());if(f.operation==='apply'){applications++;chance=1;state='active';}if(f.operation==='retry'){retries++;chance++;state='active';await new Promise(r=>setTimeout(r,40));}
   return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{state,chance,chances_left:3-chance,code:'PURASORTE',deadline:Math.floor(Date.now()/1000)+180,now:Math.floor(Date.now()/1000),duration:180,before:'95',after:'87',saved:'8',currency:'BRL'}})});
  }
  return route.fulfill({contentType:'text/html',body:'<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}[hidden]{display:none!important}.ctwpml-desktop-summary{display:none}@media(min-width:1024px){.ctwpml-desktop-summary{display:block}}</style><style>'+read('assets/css/recovery-offer.css')+'</style><div id="ctwpml-root"><aside class="ctwpml-desktop-summary">Resumo</aside><div id="ctwpml-view-form">Seus dados<input value="preservado"></div><div id="ctwpml-view-shipping" hidden>Frete</div><div id="ctwpml-view-payment" hidden>Pix</div><div class="ctwpml-footer"><button>Continuar</button></div></div><script>ctwpmlRecoveryOffer={url:"/ajax",nonce:"fixture",proof:"fixture"}</script><script>'+read('assets/js/recovery-offer.js')+'</script>'});
 });
 await page.goto('https://fixture.example.test/checkout/');await page.waitForTimeout(120);assert.equal(applications,0);assert.equal(await page.locator('.ctwpml-offer-widget').isVisible(),false);
 await page.evaluate(()=>{document.getElementById('ctwpml-view-form').hidden=true;document.getElementById('ctwpml-view-shipping').hidden=false;});await page.waitForTimeout(120);assert.equal(applications,0);assert.equal(await page.locator('.ctwpml-offer-widget').isVisible(),false);
 await page.evaluate(()=>{window.nativeUpdating=true;window.CCCheckoutTabsState={isUpdateCheckoutInProgress:()=>window.nativeUpdating};document.getElementById('ctwpml-view-shipping').hidden=true;document.getElementById('ctwpml-view-payment').hidden=false;});await page.waitForTimeout(80);assert.equal(applications,0,'Started while Woo was updating');await page.evaluate(()=>{window.nativeUpdating=false;document.dispatchEvent(new Event('visibilitychange'));});await page.locator('.cro-clock').waitFor();assert.equal(applications,1);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 if(width<1024)assert.equal(await page.locator('.ctwpml-offer-widget').evaluate(n=>n.parentElement.className),'ctwpml-footer');
 await page.evaluate(()=>{document.getElementById('ctwpml-view-payment').hidden=true;document.getElementById('ctwpml-view-shipping').hidden=false;});await page.waitForTimeout(80);assert.equal(await page.locator('.ctwpml-offer-widget').isVisible(),false);
 await page.evaluate(()=>{document.getElementById('ctwpml-view-shipping').hidden=true;document.getElementById('ctwpml-view-payment').hidden=false;});await page.locator('.cro-clock').waitFor();assert.equal(applications,1,'Back navigation restarted timer');
 for(const expected of [2,3]){state='expired';await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));const button=page.getByRole('button',{name:expected===3?'Usar minha última chance':'Usar mais uma chance',exact:true});try{await button.click();}catch(e){console.log(await page.locator('.ctwpml-offer-widget').evaluate(n=>n.outerHTML));throw e;}await page.locator('.cro-clock').waitFor();assert.equal(chance,expected);await page.waitForTimeout(100);}
 state='expired';await page.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));await page.getByText(/As três chances terminaram/).waitFor();assert.equal(await page.getByRole('button',{name:/Usar.*chance/}).count(),0);assert.equal(retries,2);assert.equal(await page.locator('#ctwpml-view-form input').inputValue(),'preservado');assert.deepEqual(errors,[]);await page.close();
}
console.log('Edge 320/390/1280: no timer/application during data or shipping; auto start only at Pix, no reset on back, in-page second/last chance and exhaustion passed.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1});
