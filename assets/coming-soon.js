'use strict';
document.addEventListener('submit',function(event){
  const form=event.target;
  if(!form.matches('[data-coming-soon-form]'))return;
  const previous=form.elements.coming_soon_previous.value==='1';
  const control=form.elements.coming_soon_enabled;
  const next=control.type==='checkbox'?control.checked:control.value==='1';
  if(previous===next)return;
  if(!window.confirm(next?'Tem certeza de que deseja ativar o modo manutenção?':'Tem certeza de que deseja desativar o modo manutenção?')){
    event.preventDefault();
    if(control.type==='checkbox')control.checked=previous;
    return;
  }
  form.elements.coming_soon_confirmed.value='1';
});
