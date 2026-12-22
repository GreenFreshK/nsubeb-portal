const r=await (await fetch('http://127.0.0.1:9496/json/version')).json();
const ws=new WebSocket(r.webSocketDebuggerUrl);
ws.onopen=()=>{ws.send(JSON.stringify({id:1,method:'Browser.close'}));ws.close()};