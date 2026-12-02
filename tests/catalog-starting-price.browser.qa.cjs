const {chromium}=require('playwright'),{readFileSync,mkdirSync}=require('node:fs'),{execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const php=process.env.VAULT_PHP,read=p=>readFileSync(p,'utf8');
const card=execFileSync(php,['tests/product-catalog-starting-price.test.php','card'],{encoding:'utf8'});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
 for(const width of [320,390,768,1280]){
  const page=await browser.newPage({viewport:{width,height:844}});await page.route('**/fixture.svg',r=>r.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="400" height="300" fill="#f5f7fa"/><circle cx="200" cy="140" r="65" fill="#e5dccb"/></svg>'}));
  await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><base href="https://fixture.example.test"><style>body{margin:16px;font:16px system-ui;background:#f5f7fa}ul{list-style:none;padding:0}</style>'+card);
  await page.addStyleTag({content:read('assets/css/product-grammage-catalog.css')});
  await page.addStyleTag({content:'body.kit .price,body.kit .price *{color:white!important;-webkit-text-fill-color:white!important;background:magenta!important;text-decoration:none!important}'});await page.evaluate(()=>document.body.classList.add('kit'));
  const price=page.locator('.price');assert.match(await price.textContent(),/A partir de.*147,00.*110,00/);assert.equal((await price.textContent()).includes('810,00'),false);
  assert.equal(await page.locator('.cg-catalog-before').evaluate(n=>getComputedStyle(n).textDecorationLine),'line-through');
  assert.equal(await page.locator('.cg-catalog-before .amount').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(83, 104, 121)');
  assert.equal(await page.locator('.cg-catalog-current .amount').evaluate(n=>getComputedStyle(n).webkitTextFillColor),'rgb(7, 89, 187)');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  if(process.env.AUTH_QA_OUTPUT){mkdirSync(process.env.AUTH_QA_OUTPUT,{recursive:true});await page.screenshot({path:process.env.AUTH_QA_OUTPUT+'/catalog-starting-'+width+'.png'});}await page.close();
 }
}finally{await browser.close();}console.log('Starting price 320/390/768/1280: no maximum, clear before/current values, strike and contrast resist late Elementor styles, no overflow.');})().catch(e=>{console.error(e);process.exitCode=1;});
