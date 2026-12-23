(function(){
  'use strict';
  const form=document.querySelector('[data-office-ticket-form]');
  if(!form)return;
  const preview=form.querySelector('[data-office-ticket-preview]');
  const motif=form.querySelector('[data-ticket-motif]');
  const variant=form.elements.variant,file=form.elements.ticket_image;
  const stadium=motif.querySelector('[data-preview-stadium]'),originalName=stadium.textContent;
  const [x,y]=[form.elements.focus_x,form.elements.focus_y];
  let objectUrl='';
  function update(){
    if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl='';}
    let path=(variant.value==='custom'&&preview.dataset.custom)||preview.dataset.stadium||preview.dataset.standard;
    if(variant.value==='custom'&&file.files[0]){
      objectUrl=URL.createObjectURL(file.files[0]);path=objectUrl;
    }
    if(preview.dataset.away==='1')path=preview.dataset.background;
    motif.style.backgroundImage='linear-gradient(#0b1730aa,#0b1730cc),url('+JSON.stringify(path)+')';
    const coordinates=preview.dataset.away==='1'?preview.dataset.position:x.value+'% '+y.value+'%';
    motif.style.backgroundPosition='center,'+coordinates;
    for(const field of [x,y])field.parentElement.querySelector('output').textContent=field.value+' %';
    const withoutLogos=form.querySelector('[data-preview-no-logos]').checked;
    motif.querySelectorAll('.oft-preview-teams img').forEach(img=>{
      img.hidden=withoutLogos;
      img.nextElementSibling.hidden=!withoutLogos;
    });
    stadium.textContent=form.querySelector('[data-preview-long-name]').checked
      ? 'Stadion am traditionsreichen Sportpark der Stadt und des Vereins':originalName;
  }
  form.addEventListener('input',update);
  file.addEventListener('change',()=>{if(file.files[0])variant.value='custom';update();});
  window.addEventListener('pagehide',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);});
  update();
})();
