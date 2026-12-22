import fs from 'node:fs';
import assert from 'node:assert/strict';
const base='http://127.0.0.1:8013';
const target='../docs/subeb/design-review/';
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
    setTimeout(()=>{if(pending.delete(id))reject(Error('Timeout '+method))},10000).unref();
  });
}
async function run(expression){
  const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
  if(r.exceptionDetails) throw Error('Browser evaluation failed');
  return r.result.value;
}
async function visit(path){
  await send('Page.navigate',{url:base+path});
  for(let i=0;i<80;i++){
    await new Promise(r=>setTimeout(r,130));
    if(await run("location.pathname==='"+path+"' && document.readyState==='complete'"))return;
  }
  throw Error(path);
}
async function size(width,height){
  await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<800});
}
async function capture(name,width,height){
  const {data}=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height,scale:1}});
  const buf=Buffer.from(data,'base64');
  assert.equal(buf.readUInt32BE(16),width);
  assert.equal(buf.readUInt32BE(20),height);
  fs.writeFileSync(target+name+'.png',buf);
}
try{
  await send('Emulation.setScrollbarsHidden',{hidden:true}); await send('Network.enable');
  await send('Network.setCacheDisabled',{cacheDisabled:true});
  for(const c of ['a','b','c']){
    for(const [width,height,device] of [[1440,900,'desktop'],[390,844,'mobile']]){
      await size(width,height);
      await visit('/design-review/'+c);
      await run("Promise.all([...document.images].map(i=>{i.loading='eager';return i.decode()}))");
      await run('document.fonts.ready.then(()=>true)');
      const [w,h,links]=await run("[document.documentElement.scrollWidth,document.documentElement.scrollHeight,[...document.links].filter(a=>a.hash&&!document.getElementById(a.hash.slice(1))).length]");
      console.log(c,device,w,h,links);
      assert.equal(w,width);
      assert.equal(links,0);
      await capture(c+'-'+device,width,height);
      await capture(c+'-'+device+'-full',width,h);
      if(width===390){
        assert(await run("document.querySelector('#toggle').click();document.querySelector('nav').offsetWidth>0"));
        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape'});
        assert(await run("document.querySelector('nav').offsetWidth===0 && document.activeElement.id==='toggle'"));
        await run("document.querySelector('#toggle').click()");
      }
      await run("document.querySelector('nav a[href=\"#services\"]').click()");
      assert.equal(await run("location.hash"),'#services');
      assert.equal(await run("document.querySelector('.login').pathname"),'/login');
      for(const w2 of [320,768,1024,1180]){
        await size(w2,850);
        assert.equal(await run('document.documentElement.scrollWidth'),w2);
      }
    }
  }
  await visit('/login');
  assert(await run("!!document.querySelector('input[type=password]')"));
  console.log('All previews passed');
} finally {ws.close()}

