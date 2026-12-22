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
const post=async(path,fields)=>{
 const res=await run(`(async()=>{let d=new FormData;d.append('_token',document.querySelector('[name=_token]').value);
 for(const [k,v] of Object.entries(${JSON.stringify(fields)}))d.append(k,v);
 const res=await fetch('${path}',{method:'POST',body:d,headers:{Accept:'application/json'}});
 const text=await res.text(); const doc=new DOMParser().parseFromString(text,'text/html');
 return [res.status,new URL(res.url).pathname,doc.body.innerText||doc.body.textContent||text]})()`);
 if(res[0]!==200)throw Error(path+' '+res[0]+' '+res[2].slice(0,160));
 console.log('saved',path,res[1]);return res;
}
const cfg='/registry/configuration',staff='/registry/staff',learner='/registry/learner';
const tag='qa'+Date.now().toString().slice(-6);
const value=async(sel,text)=>run(`Array.from(document.querySelectorAll('${sel} option')).find(o=>o.textContent.includes('${text}'))?.value`);
const ref=async(type,name,extra={})=>post(cfg,{type,name,code:tag+type,active:1,position:3,...extra});
try{
await size(1280,840);await login('platform');
const a=await value('[name=parent_id]','Demo Authority A');
const lga=await value('[name=lga_id]','Lafia');
await ref('classification','Practice combined '+tag);
await visit('/dashboard');
const classification=await value('[name=classification_id]',tag);
await post('/units',{parent_id:a,kind:'school',code:tag,name:'Test school '+tag,lga_id:lga,classification_id:classification});
await ref('session','QA session '+tag,{starts:'2026-01-01',ends:'2026-12-31'});
await ref('group','Fellowship '+tag);
await visit(cfg+'?type=category',cfg);
const parent_id=await value('[name=parent_id]',tag);
await ref('category','Field tutor '+tag,{parent_id});
await visit(staff);
const unit=await value('[name=unit]','Demo School A1');
const dest=await value('[name=unit]','Demo School B1');
const school='/registry/school/'+unit;
await post(school,{action:'class',session:tag+'session',level:'level-primary-1',name:'One '+tag});
const person={unit,first_name:'Synthetic',surname:tag,gender:'gender-female',birth:'1990-01-01',starts:'2026-03-01'};
const employee={...person,official:tag,appointment:'appointment-regular',appointed:'2026-02-01',designation:'designation-class-teacher',employment:'employment-active',posting:'posting-initial',work:'work-teaching',category:tag+'category'};
const [,s]=await post(staff,employee);
await post(staff,{...employee,official:'P'+tag,category:'category-permanent-teaching'});
await post(staff,{...employee,official:'T'+tag,category:'category-contract',expires:'2027-02-01'});
await visit(s);
const class_id=await value('[name=class_id]',tag);
await post(s,{action:'teaching',class_id,subject:'subject-english'});
const [,l]=await post(learner,{...person,birth:'2018-04-02',admission:tag,class_id,enrolment:'enrolment-enrolled'});
await post(l,{action:'guardian',name:'Synthetic guardian',phone:'00000000000',relationship:'relationship-parent',primary_contact:1});
await visit(staff);
assert((await run('document.body.innerText')).includes('Field tutor '+tag));
assert.equal(await status('/sheets/staff'),200);
const cid=await value('[name=category]',tag);
console.log('category present',!!cid);
const categoryId=await run("Array.from(document.querySelectorAll('select[name=category]')).at(-1).querySelectorAll('option').length");
assert(categoryId>2);
const lookup=await run("Array.from(Array.from(document.querySelectorAll('select[name=category]')).at(-1).options).find(o=>o.textContent.includes('"+tag+"')).value");
assert.equal(await status(staff+'?q='+tag+'&category='+lookup+'&export=pdf'),200);
await visit(staff+'?q='+tag+'&category='+lookup,staff);assert((await run('document.body.innerText')).includes('Field tutor '+tag));
await visit(staff);

assert.equal(await status(staff+'?export=xlsx'),200);
await shot('staff-desktop');
await size(390,844);await visit(l);await shot('learner-mobile');await size(1280,840);
await visit(cfg+'?type=category',cfg);
const href=await run(`Array.from(document.links).find(a=>a.textContent.includes('Field tutor ${tag}')).href`);
await post(cfg,{type:'category',id:new URL(href).searchParams.get('edit'),code:tag+'category',name:'Field tutor '+tag,active:0,position:3,parent_id});
await visit(s);assert((await run('document.body.innerText')).includes('Field tutor '+tag));
await login('school');
assert.equal(await status('/registry/school/'+dest),404);
for(const path of [s,l])await post(path,{action:'transfer',destination:dest,reason:'reason-relocation',effective:'2026-05-01'});
await login('hq');
for(const path of [staff,learner]){
await visit(path);
const action=await run("document.querySelector('form[action^=\"/movements/\"]').getAttribute('action')");
await post(action,{stage:'approve',decision:'advance'});
await post(action,{stage:'acknowledge',decision:'advance',posting:'posting-transfer',admission:'B'+tag,enrolment:'enrolment-enrolled'});
}
await login('area');assert.equal(await status(s),404);assert.equal(await status(l),404);
await visit(staff);await shot('area-desktop');
await login('teacher');assert.equal(await status(staff),403);assert.equal(await status(cfg),403);
console.log('passed',tag);
}finally{ws.close()}
