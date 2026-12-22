// The moving pictures at the top of the home page. They stay still for visitors who asked their device for less motion.
const box = document.querySelector('[data-slides]'), dots = document.querySelector('.dots');
if (box && dots) {
    const all = [...box.querySelectorAll('img')], marks = [...dots.querySelectorAll('button:not(.stop)')], stop = dots.querySelector('.stop');
    let at = 0, timer = null;
    const show = (n) => {
        at = (n + all.length) % all.length;
        all.forEach((img, i) => { img.classList.toggle('on', i === at); img.toggleAttribute('aria-hidden', false); if (i !== at) img.setAttribute('aria-hidden', 'true'); });
        marks.forEach((b, i) => i === at ? b.setAttribute('aria-current', 'true') : b.removeAttribute('aria-current'));
    };
    const run = (on) => {
        clearInterval(timer);
        timer = on ? setInterval(() => { if (!document.hidden) show(at + 1); }, 6500) : null;
        stop.setAttribute('aria-pressed', String(!on));
        stop.setAttribute('aria-label', on ? 'Stop the moving pictures' : 'Start the moving pictures');
    };
    marks.forEach((b, i) => b.onclick = () => { show(i); run(false); });
    stop.onclick = () => run(!timer);
    dots.hidden = false;
    run(!matchMedia('(prefers-reduced-motion:reduce)').matches);
}
