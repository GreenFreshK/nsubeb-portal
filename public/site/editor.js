const field = document.querySelector('#body');
document.querySelectorAll('[data-format]').forEach((button) => button.onclick = () => {
    const format = button.dataset.format;
    const text = field.value.slice(field.selectionStart, field.selectionEnd) || 'Text';
    field.setRangeText(format + text + (format.startsWith('*') ? format : ''), field.selectionStart, field.selectionEnd, 'end');
    field.focus();
});
// Shows the chosen picture before it is saved.
const photo = document.querySelector('#photo'), view = document.querySelector('#photo-view');
if (photo) photo.onchange = () => {
    if (!photo.files[0]) return;
    view.src = URL.createObjectURL(photo.files[0]);
    view.hidden = false;
    document.querySelector('#photo-none').hidden = true;
};
