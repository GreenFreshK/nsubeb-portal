document.querySelectorAll('input[type=file]').forEach(input=>{
 if(!input.closest('form')?.querySelector('[name=document]'))return;
 const preview=document.createElement('canvas');
 preview.width=132;preview.alt='Selected image preview';preview.hidden=true;
 input.after(preview);
 input.addEventListener('change',()=>{
  preview.hidden=true;
  const file=input.files[0];
  if(file&&['image/jpeg','image/png'].includes(file.type)&&file.size<=2097152){
   createImageBitmap(file,{resizeWidth:132}).then(bitmap=>{
     preview.height=bitmap.height;
     preview.getContext('2d').drawImage(bitmap,0,0);
     bitmap.close();preview.hidden=false;
   }).catch(()=>preview.hidden=true);
  }
 });
});

for(const select of document.querySelectorAll('select[name="unit"]')){
 const sync=()=>{for(const label of select.form.querySelectorAll('[data-scope]')){
 label.hidden=!(select.selectedOptions[0]?.dataset.path||'').split(',').includes(label.dataset.scope);
 for(const el of label.querySelectorAll('input,select,textarea'))el.disabled=label.hidden;
 }};
 select.addEventListener('change',sync);sync();
}
document.getElementById('addline')?.addEventListener('click',()=>{
 const list=document.getElementById('lines'), i=list.children.length;
 if(i>=30)return;
 const row=document.createElement('div');
 row.className='grid';
 row.innerHTML='<label>Section<input name="fields[X][section]"></label><label>Order<input name="fields[X][position]" type="number" value="X"></label><label>Label<input name="fields[X][label]"></label><label>Type<select name="fields[X][type]"><option>text</option><option>date</option><option>number</option></select></label><label><input type="checkbox" name="fields[X][required]" value="1"> Required</label>'.replaceAll('X',String(i));
 list.append(row);
});
// A form that shows only the fields of the chosen kind (e-library). Without this script every field stays visible.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('select[data-kinds]').forEach(function (s) {
    var show = function () { s.form.querySelectorAll('[data-kind]').forEach(function (x) { x.hidden = x.getAttribute('data-kind').split(' ').indexOf(s.value) < 0; }); };
    s.addEventListener('change', show); show();
  });
});
