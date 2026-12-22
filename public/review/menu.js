const menu = document.querySelector('#toggle');
const nav = document.querySelector('#navigation');
function expand(open) {
    nav.classList.toggle('open',open);
    menu.setAttribute('aria-expanded',String(open));
}
menu.onclick=()=>expand(!nav.classList.contains('open'));
nav.onclick=()=>expand(false);
document.addEventListener('keydown',event=>{
    if(event.key==='Escape' && nav.classList.contains('open')) {
        expand(false);
        menu.focus();
    }
});document.querySelector('a[href="#departments"]').addEventListener('click',()=>{
    document.querySelector('#departments').open=true;
});
