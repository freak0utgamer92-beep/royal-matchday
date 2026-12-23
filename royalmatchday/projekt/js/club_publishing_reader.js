(function(){
    'use strict';
    const article=document.getElementById('cps-public-document');
    if(!article)return;
    const nav=document.getElementById('cps-page-nav');
    const pages=[...article.querySelectorAll('.cps-doc-page')];
    let current=0;
    if(nav&&pages.length>1){
        nav.hidden=false;
        const show=()=>{
            pages.forEach((page,index)=>page.classList.toggle('cps-hidden-page',index!==current));
            article.querySelectorAll('.cps-pagebreak').forEach((marker,index)=>marker.hidden=index+1!==current);
            const title=pages[current].previousElementSibling?.classList.contains('cps-pagebreak')?pages[current].previousElementSibling.textContent.trim():'';
            document.getElementById('cps-page-number').textContent=(current+1)+' / '+pages.length+(title?' · '+title:'');
            document.getElementById('cps-page-prev').disabled=current===0;
            document.getElementById('cps-page-next').disabled=current===pages.length-1;
        };
        document.getElementById('cps-page-prev').onclick=()=>{if(current>0){current--;show();}};
        document.getElementById('cps-page-next').onclick=()=>{if(current<pages.length-1){current++;show();}};
        show();
        let start=null;
        article.addEventListener('touchstart',e=>{start=e.changedTouches[0].clientX;},{passive:true});
        article.addEventListener('touchend',e=>{if(start===null)return;const distance=e.changedTouches[0].clientX-start;start=null;if(Math.abs(distance)<80)return;if(distance<0&&current<pages.length-1){current++;show();}if(distance>0&&current>0){current--;show();}},{passive:true});
    }

    async function embeddedImage(url){
        const res=await fetch(url,{credentials:'same-origin'});
        if(!res.ok)throw Error('Bild konnte nicht geladen werden.');
        const blob=await res.blob();
        if(!blob.type.startsWith('image/'))throw Error('Ungültige Bilddatei.');
        return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsDataURL(blob);});
    }

    async function exportImage(type){
        const clone=article.cloneNode(true), source=[article,...article.querySelectorAll('*')], target=[clone,...clone.querySelectorAll('*')];
        const bounds=article.getBoundingClientRect();
        const width=Math.ceil(bounds.width),height=Math.ceil(bounds.height);
        if(!width||!height||width*height>16000000)throw Error('Das Dokument ist zu groß für den Bildexport.');
        for(let i=0;i<source.length;i++){
            const element=source[i], copy=target[i], style=getComputedStyle(element);
            for(const property of style){
                if(property.startsWith('--'))continue;
                copy.style.setProperty(property,style.getPropertyValue(property));
            }
            if(element.tagName==='IMG'){
                if(element.currentSrc||element.src){
                    try{copy.setAttribute('src',await embeddedImage(element.currentSrc||element.src));}catch(e){copy.removeAttribute('src');}
                }
            }
            if(element.tagName==='IFRAME')copy.remove();
        }
        clone.removeAttribute('id');
        clone.style.margin='0';
        clone.style.width=width+'px';
        clone.style.height=height+'px';
        clone.style.maxWidth='none';
        clone.style.boxSizing='border-box';
        const wrapper=document.createElementNS('http://www.w3.org/1999/xhtml','div');
        wrapper.style.width=width+'px';wrapper.style.height=height+'px';wrapper.append(clone);
        const markup=new XMLSerializer().serializeToString(wrapper);
        const svg='<svg xmlns="http://www.w3.org/2000/svg" width="'+width+'" height="'+height+'"><foreignObject width="100%" height="100%">'+markup+'</foreignObject></svg>';
        const image=new Image();
        image.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);
        await image.decode();
        const canvas=document.createElement('canvas'),scale=Math.min(2,Math.max(1,1080/width));
        canvas.width=Math.ceil(width*scale);canvas.height=Math.ceil(height*scale);
        const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(image,0,0,canvas.width,canvas.height);
        const blob=await new Promise(resolve=>canvas.toBlob(resolve,type,.94));
        if(!blob)throw Error('Bildexport fehlgeschlagen.');
        const url=URL.createObjectURL(blob),link=document.createElement('a');
        link.download='vereinsankuendigung.'+(type==='image/png'?'png':'jpg');link.href=url;link.click();setTimeout(()=>URL.revokeObjectURL(url),2000);
    }
    for(const [id,type] of [['cps-export-png','image/png'],['cps-export-jpeg','image/jpeg']]){
        const button=document.getElementById(id);if(!button)continue;
        button.onclick=async()=>{button.disabled=true;try{await exportImage(type);}catch(error){alert(error.message||'Bildexport fehlgeschlagen.');}finally{button.disabled=false;}};
    }
})();
(function(){const btn=document.getElementById('cps-share');if(!btn)return;btn.addEventListener('click',async()=>{const status=document.getElementById('cps-share-status');try{if(navigator.clipboard&&navigator.clipboard.writeText){await navigator.clipboard.writeText(location.href);}else{const input=document.createElement('textarea');input.value=location.href;input.style.position='fixed';input.style.left='-9999px';document.body.append(input);input.select();const copied=document.execCommand('copy');input.remove();if(!copied)throw Error('Kopieren nicht verfügbar');}const form=new FormData();form.set('operation','share');form.set('newsid',btn.dataset.id);form.set('csrf',btn.dataset.token);const response=await fetch(btn.dataset.url,{method:'POST',body:form});if(!response.ok)throw Error('Erfassung fehlgeschlagen');const result=await response.json();if(!result.ok)throw Error('Erfassung fehlgeschlagen');status.textContent='Link kopiert.';}catch(e){status.textContent='Link konnte nicht vollständig verarbeitet werden.';}});})();
