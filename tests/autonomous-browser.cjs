const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{spawn}=require('node:child_process');
const {createHash}=require('node:crypto');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'runtime/autonomous'),out=path.join(root,'browser');fs.mkdirSync(out,{recursive:true});
async function start(directory){
 const child=spawn(process.env.PYTHON||'python',[path.join(__dirname,'static-fixture-server.py'),directory],{stdio:['ignore','pipe','pipe'],windowsHide:true});
 let errors='';child.stderr.on('data',chunk=>errors+=chunk);
 const port=await new Promise((resolve,reject)=>{let text='';child.stdout.on('data',chunk=>{text+=chunk;if(text.includes('\n'))resolve(JSON.parse(text.split('\n')[0]).port);});child.on('error',reject);child.on('exit',code=>reject(new Error('Fixture server exited '+code+' '+errors)));});
 return {child,base:'http://127.0.0.1:'+port};
}
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_EXECUTABLE?{executablePath:process.env.CHROMIUM_EXECUTABLE}:{})});
 const evidence=[];
 try{
  for(const mode of ['relative','offline'])for(const name of ['alpha','beta']){
   const server=await start(path.join(root,name+'-'+mode));
   try{
    const context=await browser.newContext(),page=await context.newPage(),errors=[],blocked=[],requests=[];
    page.on('pageerror',e=>errors.push(e.message));page.on('request',request=>requests.push(request.url()));
    await context.route('**/*',route=>{if(new URL(route.request().url()).origin!==server.base){blocked.push(route.request().url());return route.abort();}return route.continue();});
    for(const width of [1440,768,390]){
     await page.setViewportSize({width,height:900});const response=await page.goto(server.base+'/release/');assert.equal(response.status(),200);
     await page.waitForFunction(expected=>window.fixtureReady===expected,name);
     if(width===1440){
      for(const [selector,urlAttribute] of [['link[rel=stylesheet]','href'],['script[src]:not(#gamb-static-search)','src']]){
       const resource=page.locator(selector).first();
       const url=new URL(await resource.getAttribute(urlAttribute),page.url());
       const file=await context.request.get(url.href);
       assert.equal(file.status(),200);
       assert.equal(await resource.getAttribute('integrity'),'sha384-'+createHash('sha384').update(await file.body()).digest('base64'));
       assert.equal(await resource.getAttribute('crossorigin'),'anonymous');
      }
      assert.equal(await page.locator('body').evaluate(node=>getComputedStyle(node).fontSize),name==='alpha'?'16px':'18px');
     }
     await page.waitForFunction(()=>Array.from(document.images).every(image=>image.complete&&image.naturalWidth>0));
     assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Reflow '+name+' '+width);
     if(name==='alpha'){
      assert.equal(await page.locator('#gamb-static-search').count(),1);
      const input=page.locator('input[type=search]');await input.fill('educacao');await page.locator('#gamb-search-results-0 a').waitFor();
      assert.equal(await page.locator('#gamb-search-results-0 img').count(),0,'Resultados são texto.');
      assert.ok((await page.locator('#gamb-search-results-0').textContent()).includes('<img'));
      assert.equal(await page.evaluate(()=>window.injected),undefined);
      await input.press('ArrowDown');assert.equal(await page.locator('#gamb-search-results-0 a').evaluate(e=>document.activeElement===e),true);
      await page.keyboard.press('Escape');assert.equal(await input.evaluate(e=>document.activeElement===e),true);
     }else{assert.equal(await page.locator('#gamb-static-search').count(),0);assert.equal(requests.some(url=>url.includes('search-index.json')),false);}
     await page.screenshot({path:path.join(out,name+'-'+mode+'-'+width+'.png'),fullPage:true});
    }
    if(name==='alpha'){
     await page.goto(server.base+'/release/news/deep/');await page.locator('input[type=search]').fill('educacao');await page.locator('#gamb-search-results-0 a').waitFor();
     assert.ok(['/release/news/deep/','/release/news/deep/index.html'].includes(new URL(await page.locator('#gamb-search-results-0 a').getAttribute('href')).pathname),'Resolver resultados relativamente ao índice em páginas aninhadas.');
     const css=await context.request.get(server.base+'/release/v/layout.css');assert.equal(css.status(),200);assert.match(css.headers()['content-type'],/text\/css/);
     const pdf=await context.request.get(server.base+'/release/documents/guide.pdf');assert.equal(pdf.status(),200);assert.match(pdf.headers()['content-type'],/application\/pdf/);
     await page.route('**/search-index.json',route=>route.fulfill({contentType:'application/json',body:'{"invalid":"index"}'}));await page.goto(server.base+'/release/');await page.locator('input[type=search]').fill('educacao');await page.getByText('Busca indisponível. Tente novamente.',{exact:true}).first().waitFor();
    }
    if(mode==='relative'){
     await page.route('**/error-preview',route=>route.fulfill({status:503,contentType:'text/html',body:fs.readFileSync(path.join(root,'error-layout-'+name+'.html'),'utf8')}));
     const waiting=await page.goto(server.base+'/release/error-preview');assert.equal(waiting.status(),503);
     assert.ok((await page.locator('body').textContent()).includes('Aguardando primeira'));
     assert.equal(await page.locator('body').evaluate(node=>getComputedStyle(node).fontSize),name==='alpha'?'16px':'18px','CSS do layout mantido na página personalizada.');
     assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
     await page.screenshot({path:path.join(out,'waiting-'+name+'-390.png'),fullPage:true});
    }
    const missing=await page.goto(server.base+'/release/does-not-exist/');assert.equal(missing.status(),404,'404 real '+name);
    assert.equal(blocked.length,0,'Nenhuma tentativa de acessar a origem '+name);assert.deepEqual(errors,[]);
    evidence.push({fixture:name,mode,widths:[1440,768,390],real404:true,originRequests:blocked.length,pageErrors:errors,search:name==='alpha'});await context.close();
   }finally{server.child.kill();}
  }
  fs.writeFileSync(path.join(out,'results.json'),JSON.stringify(evidence,null,2));console.log('Duas saídas executadas sem origem, com e sem busca; nested search, MIME, 404 real, teclado e reflow aprovados.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
