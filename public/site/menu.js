const menu = document.querySelector('#toggle');
const nav = document.querySelector('#navigation');
function expand(open) {
    nav.classList.toggle('open',open);
    menu.setAttribute('aria-expanded',String(open));
}
menu.onclick=()=>expand(!nav.classList.contains('open'));
nav.onclick=event=>{if(event.target.closest("a"))expand(false);};
document.addEventListener('keydown',event=>{
    if(event.key==='Escape' && nav.classList.contains('open')) {
        expand(false);
        menu.focus();
    }
});
document.querySelectorAll('a.player').forEach(link=>link.addEventListener('click',event=>{
 const url=new URL(link.href);
 if(!['https://www.youtube-nocookie.com','https://player.vimeo.com'].includes(url.origin))return;
 event.preventDefault();
 const frame=document.createElement('iframe');
 frame.title='Approved educational video';
 frame.referrerPolicy='no-referrer';
 frame.allowFullscreen=true;
 frame.src=url.href;
 link.replaceWith(frame);
}));
