const{chromium}=require('playwright'),{readFileSync}=require('node:fs'),assert=require('node:assert/strict');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});try{
const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));let accept=false,logouts=0;page.on('dialog',d=>accept?d.accept():d.dismiss());
await page.route('https://fixture.example.test/**',r=>{if(r.request().url().includes('action=logout')){logouts++;return r.fulfill({body:'Sessão encerrada (fixture)'});}return r.fulfill({body:'fixture'});});
for(const width of [320,390,1280]){await page.setViewportSize({width,height:850});await page.goto('https://fixture.example.test/painel');
await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><style>body.kit a{color:white!important;background:white!important}</style><style>'+readFileSync('assets/css/dispatch-controls.css','utf8')+'</style><body class="kit"><div class="painel-empacotamento"><input value="preservado"><a class="ppwoo-logout-button" data-panel-logout href="https://fixture.example.test/wp-login.php?action=logout&_wpnonce=fixture">Sair</a></div></body>');
await page.addScriptTag({content:readFileSync(require.resolve('jquery'),'utf8')});await page.evaluate(()=>window.PPWOO={debug_enabled:false});await page.addScriptTag({content:readFileSync('packing-panel-woo-dev/assets/js/panel.js','utf8')});
assert.equal(await page.locator('a').evaluate(n=>getComputedStyle(n).color),'rgb(29, 35, 39)');assert.ok(await page.locator('a').evaluate(n=>n.getBoundingClientRect().height)>=44);
accept=false;await page.locator('a').click();assert.equal(await page.locator('input').inputValue(),'preservado');const before=logouts;accept=true;await Promise.all([page.waitForURL('**/*action=logout*'),page.locator('a').click()]);assert.equal(logouts,before+1);
}assert.deepEqual(errors,[]);console.log('Logout Edge: 320/390/1280, contrast, touch target, cancel preserves input and one confirmed native nonce URL passed; transport simulated.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
