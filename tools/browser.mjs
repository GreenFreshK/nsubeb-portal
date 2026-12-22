import fs from 'node:fs';
import assert from 'node:assert/strict';
const users=JSON.parse(fs.readFileSync('storage/demo.json'));
const base='http://127.0.0.1:8013';
const tabs=await (await fetch('http://127.0.0.1:9489/json/list')).json();
const ws=new WebSocket(tabs.find(t=>t.type==='page').webSocketDebuggerUrl);
await new Promise(resolve=>ws.onopen=resolve);
let seq=0;
const pending=new Map();
ws.onmessage=({data})=>{
  const {id,result,error}=JSON.parse(data);
  if(pending.has(id)){
    const {resolve,reject}=pending.get(id);
    pending.delete(id);
    if(error) reject(Error(error.message));else resolve(result);
  }
};
function send(method,params={}){
  return new Promise((resolve,reject)=>{
    const id=++seq;
    pending.set(id,{resolve,reject});
    ws.send(JSON.stringify({id,method,params}));
    setTimeout(()=>{if(pending.delete(id))reject(Error('Timeout '+method))},14000).unref();
  });
}
async function run(expression){
  const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
  if(r.exceptionDetails) throw Error('Browser evaluation failed');
  return r.result.value;
}
async function wait(path){
  for(let i=0;i<80;i++){
    await new Promise(r=>setTimeout(r,160));
    if(await run("location.origin==='"+base+"' && location.pathname==='"+path+"' && document.readyState==='complete'"))return;
  }
  throw Error('Expected '+path+' on '+await run('location.pathname'));
}
async function visit(path,target=path){
  await send('Page.navigate',{url:base+path});
  await wait(target);
}
async function shot(name){
  const r=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
  fs.writeFileSync('../docs/subeb/'+name+'.png',Buffer.from(r.data,'base64'));
}
const size=(width,height)=>send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<500});
const status=path=>run("fetch('"+path+"').then(r=>r.status)");
try {
  await send('Network.clearBrowserCookies');
  await visit('/login');
  assert.equal(await run("fetch('/login',{method:'POST'}).then(r=>r.status)"),419);
  await size(1280,840);
  await visit('/dashboard','/login');
  await shot('login');
  let outside,sibling;
  for(const alias of ['hq','area','school','teacher','platform']){
    await run("document.querySelector('[name=email]').value='"+alias+"@example.invalid';document.querySelector('[name=password]').value='"+users[alias]+"';document.querySelector('main button').click();true");
    await wait('/dashboard');
    const body=await run('document.body.innerText');
    assert(body.includes('Demo School A1'));
    if(alias==='hq'){
      assert(body.includes('Demo School B1'));
      await shot('dashboard');
      const paths=await run("Object.fromEntries([...document.querySelectorAll('.line')].map(a=>[a.firstElementChild.textContent,a.pathname]))");
      outside=paths['Demo School B1'];sibling=paths['Demo School A2'];
      assert(outside && sibling);
      assert.equal(await status(outside),200);
    }
    if(['area','school','teacher'].includes(alias)){
      assert(!body.includes('Demo School B1'));
      assert.equal(await status(outside),404);
      assert.equal(await status(sibling),alias==='area'?200:404);
      assert.equal(await status('/access'),403);
    }
    if(alias==='area'){
      await size(390,844);
      assert(await run('document.documentElement.scrollWidth<=390'));
      await shot('authority-mobile');
      await size(1280,840);
    }
    if(alias==='platform'){
      await visit('/access');
      assert((await run('document.body.innerText')).includes('Active assignments'));
      await shot('access');
    }
    await run("document.querySelector('header button').click(); true");
    await wait('/login');
    console.log(alias,'passed');
  }
  console.log('Browser checks passed');
} finally {ws.close()}
