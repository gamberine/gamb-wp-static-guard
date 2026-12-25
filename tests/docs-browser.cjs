const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'..'),out=path.join(__dirname,'runtime/docs-browser');fs.mkdirSync(out,{recursive:true});
const read=file=>fs.readFileSync(path.join(root,file),'utf8');
const version=read('gamb-wp-static-guard.php').match(/^\s*\* Version: (\d+\.\d+\.\d+(?:-rc\.\d+)?)$/m)[1];
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_EXECUTABLE?{executablePath:process.env.CHROMIUM_EXECUTABLE}:{})});
 try{
  const page=await browser.newPage(),errors=[],results=[];page.on('pageerror',error=>errors.push(error.message));
  await page.route('**/*',route=>{
   const name=new URL(route.request().url()).pathname;
   if(name.includes('manual'))return route.fulfill({contentType:'text/html',body:read('assets/docs/manual.html')});
   if(name.endsWith('gamb-wp-static-guard-logo.svg'))return route.fulfill({contentType:'image/svg+xml',body:read('assets/gamb-wp-static-guard-logo.svg')});
   if(name==='/')return route.fulfill({contentType:'text/html',body:read('docs/pages/index.html')});
   return route.abort();
  });
  for(const width of [1440,768,390]){
   await page.setViewportSize({width,height:900});await page.goto('https://fixture.test/manual/');
   const links=await page.locator('nav a').evaluateAll(nodes=>nodes.map(node=>node.hash));
   for(const hash of links){if(width<=900)await page.locator('.menu-toggle').click();await page.locator('nav a[href="'+hash+'"]').click();assert.equal(await page.locator(hash).isVisible(),true);assert.equal(await page.locator(hash).evaluate(node=>document.activeElement===node),true);assert.equal(await page.evaluate(()=>document.body.classList.contains('menu-open')),false);}
   await page.locator('#modo').click();assert.equal(await page.locator('main section[hidden]').count(),0);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
   assert.ok((await page.locator('footer').textContent()).includes(version));await page.locator('#modo').click();
   if(width<=900)await page.locator('.menu-toggle').click();await page.locator('nav a[href="#publicar"]').click();
   await page.screenshot({path:path.join(out,'manual-'+width+'.png'),animations:'disabled'});
   await page.goto('https://fixture.test/');assert.ok((await page.locator('body').textContent()).includes(version));assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
   await page.screenshot({path:path.join(out,'presentation-'+width+'.png'),fullPage:true});
   const manual=page.locator('a[href*="manual"]');assert.ok(await manual.count());await manual.first().click();assert.ok(page.url().includes('manual'));assert.equal(await page.locator('nav').count(),1);
   results.push({width,topics:links.length,manualNavigation:true,focus:true,reflow:true,presentation:true});
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({results,errors},null,2));
  console.log(`Manual e apresentação ${version}: tópicos, foco, leitura contínua, links e reflow em 1440/768/390 px aprovados.`);
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
