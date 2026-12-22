import fs from 'node:fs';
import assert from 'node:assert/strict';
const base='http://127.0.0.1:8013';
const target='../docs/subeb/website/';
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
import {execFileSync} from 'node:child_process';
import {randomBytes} from 'node:crypto';
import {resolve} from 'node:path';
const key=randomBytes(12).toString('hex'),secret=randomBytes(24).toString('hex');
const fixture=action=>execFileSync('php',['tools/website-fixture.php',action],{input:JSON.stringify([key,secret])});
const pause=ms=>new Promise(r=>setTimeout(r,ms));
const waitFor=async expression=>{
  for(let i=0;i<100;i++){
    await pause(170);
    try{if(await run("document.readyState==='complete' && ("+expression+")"))return;}catch{}
  }
  throw Error('Failed at '+await run('location.pathname')+' waiting '+expression);
};
const click=selector=>run('document.querySelector('+JSON.stringify(selector)+').click();true');
const until=selector=>waitFor('!!document.querySelector('+JSON.stringify(selector)+')');
async function login(role){
 await visit('/login');
 assert(await run('location.origin==='+JSON.stringify(base)));
 await run("document.querySelector('[name=email]').value='cmsqa-"+role+"-"+key+"@example.invalid';document.querySelector('[name=password]').value='"+secret+"';true");
 await click('main button'); await until('a[href="/admin/website"]');
 await click('a[href="/admin/website"]');await until('nav.editor'); assert.equal(await run("!!document.querySelector('form[action*=create]')"),role==='content-manager');
}
async function logout(){await click('header button');await until('input[name=password]')}
const status=url=>run("fetch('"+url+"',{credentials:'omit'}).then(r=>r.status)");
async function photo(name,wide,high){
 await run('Promise.all([...document.images].map(i=>{i.loading="eager";return i.decode()}))');
 await pause(200);
 assert.equal(await run('document.documentElement.scrollWidth'),wide);
 await capture(name,wide,high||await run('document.documentElement.scrollHeight'));
}
try{
 await send('Emulation.setScrollbarsHidden',{hidden:true});
 await send('Network.enable');await send('Network.clearBrowserCookies');
 await send('Network.setCacheDisabled',{cacheDisabled:true});
 await size(1440,900);
 await visit('/');
 await photo('homepage',1440,900);
 await photo('homepage-full',1440);
 await click('nav a[href="/news"]');await waitFor("location.pathname==='/news'");
 await click('article a');await waitFor("location.pathname.startsWith('/read/')");
 await until('.copy figure');
 await visit('/programmes');await click('article a');await until('.copy figure');
 await visit('/photos');await click('article a');await until('.copy figure');
 await visit('/publications');await until('h1');await visit('/search');await run("document.querySelector('#q').value='Reading';document.querySelector('.searchform button').click()");await until('.listing article');
 await size(390,844);await visit('/');await photo('mobile',390,844);await photo('mobile-full',390);
 await click('#toggle');await click('nav a[href="/services"]');await until('#services');
 console.log('Public desktop, mobile, navigation, news, programme, gallery and publications passed');
 await size(1440,900);
 fixture('start');
 try{
 await login('content-manager');
 await photo('editor',1440,900);
 await visit('/admin/website/media');await run('Promise.all([...document.images].map(i=>{i.loading="eager";return i.decode()}))');await click('details summary');
 const {root}=await send('DOM.getDocument');
 const {nodeId}=await send('DOM.querySelector',{nodeId:root.nodeId,selector:'input[type=file]'});
 await send('DOM.setFileInputFiles',{nodeId,files:[resolve('public/site/book.webp')]});
 await run("document.querySelector('[name=alt]').value='Demo reading test "+key+"';document.querySelector('[name=rights]').value='Synthetic illustration';true");
 await click('details button');await waitFor("document.querySelector('article a')?.innerText.includes('"+key+"')");

 const file=await run("document.querySelector('article a').pathname.replace('/admin/website','')");
 assert.equal(await status(file),404);
 await visit('/admin/website/create');await photo('create',1440,900);
 const slug='browser-demo-'+key;
 await run("document.querySelector('[name=title]').value='Development sample';document.querySelector('[name=slug]').value='"+slug+"';document.querySelector('[name=cover]').selectedIndex=1;true");
 await click('form.card button:not([type=button])');
 await until('form[action$="/submit"]');
 const path=await run('location.pathname');
 await click('a[href$="/edit"]');await until('#body');
 await run("document.querySelector('[name=title]').value='Edited development sample';true");
 await click('form.card button:not([type=button])');await until('form[action$="/submit"]');
 await click('form[action$="/submit"] button');await waitFor("document.body.innerText.includes('SUBMITTED')");
 assert.equal(await status('/read/'+slug),404);
 await logout();
 console.log('Content Manager upload, edit, submit, draft isolation passed');
 await login('subeb-administrator');
 await visit(path);await photo('review',1440,900);await click('form[action$="/approve"] button');await until('form[action$="/publish"]');
 await click('form[action$="/publish"] button');await until('form[action$="/unpublish"]');
 assert.equal(await status('/read/'+slug),200);assert.equal(await status(file),200);
 await run("document.querySelector('[name=reason]').value='End synthetic QA';true");
 await click('form[action$="/unpublish"] button');await until('form[action$="/archive"]');
 assert.equal(await status('/read/'+slug),404);assert.equal(await status(file),404);
 await click('form[action$="/archive"] button');await waitFor("document.body.innerText.includes('ARCHIVED')");
 await logout();console.log('Approval, publication, media access, withdrawal and archive passed');
 }finally{fixture('end')}
}finally{ws.close()}
