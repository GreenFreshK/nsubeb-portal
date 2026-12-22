import fs from 'node:fs';
import assert from 'node:assert/strict';

const base='http://127.0.0.1:8013';
const tabs=await (await fetch('http://127.0.0.1:9496/json/list')).json();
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
    setTimeout(()=>{if(pending.delete(id))reject(Error('Timeout '+method))},45000).unref();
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
  fs.writeFileSync('docs/subeb/'+name+'.png',Buffer.from(r.data,'base64'));
}
const size=(width,height)=>send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<500});
const status=path=>run("fetch('"+path+"').then(r=>r.status)");
try{await size(1280,850);await visit('/login');console.log(await run("document.title"));await shot('5b-login')}finally{ws.close()}