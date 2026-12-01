const {chromium}=require('playwright'),{execFileSync}=require('node:child_process'),fs=require('node:fs'),assert=require('node:assert/strict');
const php=process.env.VAULT_PHP||'C:/Users/Dell/AppData/Local/Temp/ctwpml-3141-php-aa65435dc1ee49e7abe4d581f68a6d71/php.exe';
const markup=execFileSync(php,['tests/product-grammage-context.test.php','preview-markup'],{encoding:'utf8'});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
for(const width of [390,1280]){
 const page=await browser.newPage({viewport:{width,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let writes=0;
 await page.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/admin-ajax.php'){writes++;throw Error('Preview should not write cart');}if(u.pathname.endsWith('.svg'))return route.fulfill({contentType:'image/svg+xml',body:fs.readFileSync('assets/images/add-shopping-cart.svg','utf8')});return route.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>'+fs.readFileSync('assets/css/product-grammage.css','utf8')+'</style><div class="elementor-shortcode">'+markup+'</div><script>'+fs.readFileSync('assets/js/product-grammage.js','utf8')+'</script>'});});
 await page.goto('https://fixture.example.test/elementor-preview/');await page.waitForTimeout(450);
 assert.equal(await page.locator('h1').textContent(),'Segundo produto');assert.equal(await page.locator('.ctwpml-grams').evaluate(n=>JSON.parse(n.dataset.config).product),101);assert.equal(await page.locator('[data-selected]').textContent(),'4');assert.equal(await page.locator('[data-add]').isEnabled(),true);assert.match(await page.locator('[data-price]').textContent(),/48,00/);
 await page.locator('[data-add]').click();assert.equal(await page.locator('[data-confirm-total]').textContent(),'4 g');await page.locator('[data-cancel]').click();assert.equal(writes,0);assert.deepEqual(errors,[]);
 if(process.env.GRAMMAGE_QA_OUTPUT)await page.screenshot({path:process.env.GRAMMAGE_QA_OUTPUT+'/grammage-second-preview-'+width+'.png',fullPage:true});await page.close();
}console.log('Edge 390/1280: actual dynamic shortcode with authorized second-product preview adapter renders correct title/ID/price, initializes ruler/confirmation and makes no cart writes.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
