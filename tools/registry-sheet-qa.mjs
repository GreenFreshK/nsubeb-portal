import fs from 'node:fs';
import assert from 'node:assert/strict';
const users=JSON.parse(fs.readFileSync('storage/app/private/registry-qa.json'));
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
  fs.writeFileSync('docs/subeb/'+name+'.png',Buffer.from(r.data,'base64'));
}
const size=(width,height)=>send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<500});
const status=path=>run("fetch('"+path+"').then(r=>r.status)");
async function login(alias){
 await send('Network.clearBrowserCookies');
 await visit('/login');
 await run("document.querySelector('[name=email]').value='"+alias+"@example.invalid';document.querySelector('[name=password]').value='"+users[alias]+"';document.querySelector('main button').click();true");
 await wait('/dashboard');
 console.log('signed in',alias);
}
import {execFileSync} from 'node:child_process';
try{
await login('platform');await visit('/registry/staff');
const workbook=await run("fetch('/sheets/staff').then(r=>r.arrayBuffer()).then(a=>btoa(String.fromCharCode(...new Uint8Array(a))))");
fs.writeFileSync('storage/qa-template.xlsx',Buffer.from(workbook,'base64'));
const upload=async(path,file,extra={})=>{
const data=fs.readFileSync(file).toString('base64');
return run("(async()=>{const d=new FormData(); d.append('_token',document.querySelector('[name=_token]').value);d.append('file',new Blob([Uint8Array.from(atob('"+data+"'),c=>c.charCodeAt(0))]),'"+file.split('/').pop()+"');for(const [k,v] of Object.entries("+JSON.stringify(extra)+"))d.append(k,v);let res=await fetch('"+path+"',{method:'POST',body:d});let doc=new DOMParser().parseFromString(await res.text(),'text/html');return [res.status,doc.body.textContent.slice(0,550),doc.querySelector('form[action^=\"/sheets/\"]')?.getAttribute('action')]})()");
};
const make=valid=>execFileSync('php',['tools/registry-workbook.php',valid]);
make('invalid');let res=await upload('/sheets/staff','storage/qa.xlsx');console.log(res[0],res[1].slice(-230));assert(res[1].includes('Download errors'));
make('valid');res=await upload('/sheets/staff','storage/qa.xlsx');assert(res[1].includes('Confirm import'));
assert.equal(await run("fetch('"+res[2]+"',{method:'POST',body:new URLSearchParams({_token:document.querySelector('[name=_token]').value})}).then(r=>r.text()).then(t=>t.includes('1 records imported'))"),true);
await visit('/registry/staff?q=Workbook','/registry/staff');const path=await run("Array.from(document.links).find(x=>x.pathname.match(/^\\/registry\\/staff\\/\\d+$/)).pathname");
res=await upload(path,'docs/subeb/learner-mobile.png',{action:'upload',document:'document-passport'});assert.equal(res[0],200);
await visit(path);assert(await run("!!document.querySelector('a[href^=\"/registry-files/\"]')"));
console.log('preview, confirmation and private upload passed');
}finally{ws.close()}
