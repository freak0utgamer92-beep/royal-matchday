/* Bounded BBCode document tree. Rendering uses DOM APIs and an explicit tag/attribute allowlist. */
(() => {
  'use strict';
  const tags=new Set('b i u s p h2 h3 color size align list * quote code spoiler url img attach table tr th td mention smiley'.split(' '));
  const node=(tag,attrs={},children=[])=>({tag,attrs,children});
  function parse(value,aliases=window.KonzeptForumBBCode?.aliases||{}){
    const root=node('root'),stack=[root],parts=String(value||'').split(/(\[\/?(?:[a-z][a-z0-9]*|\*)(?:[^\]\r\n]{0,400})\])/gi);let literal=false;
    for(const part of parts){if(!part)continue;let parent=stack.at(-1);
      if(literal&&part.toLowerCase()!=='[/code]'){parent.children.push(part);continue;}
      const m=part.match(/^\[(\/)?([a-z][a-z0-9_]*|\*)(.*)\]$/i);let tag=m?.[2].toLowerCase();tag=aliases[tag]||tag;
      if(!m||!tags.has(tag)){parent.children.push(part);continue;}
      if(m[1]){if(tag==='list'&&parent.tag==='*'){stack.pop();parent=stack.at(-1);}if(stack.length>1&&parent.tag===tag){stack.pop();literal=false;}else parent.children.push(part);continue;}
      if(tag==='*'&&parent.tag==='*'){stack.pop();parent=stack.at(-1);}if(tag==='*'&&parent.tag!=='list'){parent.children.push(part);continue;}
      if(stack.length>=16){parent.children.push(part);continue;}
      const attrs={};let tail=m[3].trim();const a=tail.match(/^=\s*("[^"]*"|'[^']*'|[^\s]+)(.*)$/s);
      if(a){attrs.value=a[1].replace(/^['"]|['"]$/g,'');tail=a[2];}
      for(const p of tail.matchAll(/([a-z_]+)\s*=\s*("[^"]*"|'[^']*'|[^\s]+)/gi))attrs[p[1].toLowerCase()]=p[2].replace(/^['"]|['"]$/g,'');
      const child=node(tag,attrs);parent.children.push(child);if(!['attach','smiley'].includes(tag)){stack.push(child);literal=tag==='code';}
    }return root;
  }
  const text=n=>typeof n==='string'?n:n.children.map(text).join('');
  const url=value=>{const s=String(value||'').trim();if(/[\u0000-\u0020]/.test(s))return '';return /^(https?:\/\/|\/(?!\/)|\?|#)/i.test(s)?s:'';};
  const imageUrl=value=>{try{const u=new URL(value);if(u.protocol!=='https:'||u.username||u.password||(u.port&&u.port!=='443'))return '';if(!u.hostname.includes('.')||/(^|\.)(localhost|local|internal|test|invalid)$/i.test(u.hostname)||/^(127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.)/.test(u.hostname)||u.hostname.includes(':'))return '';return u.href;}catch(e){return '';}};
  const attrText=s=>String(s).replace(/["\]\r\n]/g,'');
  function encode(n){if(typeof n==='string')return n;const a=n.attrs||{};let head='['+n.tag;if(a.value!==undefined)head+='="'+attrText(a.value)+'"';for(const [key,value] of Object.entries(a))if(key!=='value'&&/^[a-z_]+$/.test(key))head+=' '+key+'="'+attrText(value)+'"';head+=']';return n.tag==='root'?n.children.map(encode).join(''):head+n.children.map(encode).join('')+(['attach','smiley'].includes(n.tag)?'':'[/'+n.tag+']');}
  function render(documentNode,ctx={}){
    const make=(tag,cls)=>{const n=document.createElement(tag);if(cls)n.className=cls;return n;};
    function draw(n){if(typeof n==='string'){
        if(!ctx.convert_smileys)return document.createTextNode(n);const fragment=document.createDocumentFragment(),short={':D':'😃',':)':'😊',';)':'😉',':heart:':'❤️'};
        for(const part of n.split(/(:[a-z0-9_-]+:|:D|:\)|;\))/gi)){const custom=ctx.smileys?.find(s=>s.text_code.toLowerCase()===part.toLowerCase());if(custom){const image=make('img','fe-smiley');image.src=(ctx.root||'')+'/'+custom.image_path;image.alt=custom.text_code;fragment.append(image);}else fragment.append(document.createTextNode(short[part]||part));}return fragment;
      }
      const a=n.attrs||{},simple={root:'div',b:'strong',i:'em',u:'u',s:'s',p:'p',h2:'h2',h3:'h3',list:a.value==='1'?'ol':'ul','*':'li',table:'table',tr:'tr',td:'td',th:'th',code:'pre'};
      let out=make(simple[n.tag]||'span');
      if(n.tag==='root')out.className='fe-document';
      if(n.tag==='color'){out.style.color=/^#[a-f0-9]{6}$/i.test(a.value)?a.value:'';}
      if(n.tag==='size'){out.style.fontSize=Math.max(10,Math.min(36,parseInt(a.value)||14))+'px';}
      if(n.tag==='align'){out=make('div');out.style.textAlign=['left','center','right'].includes(a.value)?a.value:'left';}
      if(n.tag==='url'){out=make('a');out.href=url(a.value)||'#';out.target='_blank';out.rel='noopener noreferrer';}
      if(n.tag==='quote'){out=make('blockquote');const label=make('a','fe-quote-author');label.textContent=(a.value||'Zitat')+' schrieb:';label.contentEditable='false';if(!ctx.edit&&+a.post>0&&+a.thread>0)label.href=(ctx.root||'')+'/?page=home#forum-topic='+Number(a.thread)+'&forum-post='+Number(a.post);out.append(label);}
      if(n.tag==='spoiler'){out=make('details');const title=make('summary');title.textContent=a.value||'Spoiler';out.append(title);}
      if(n.tag==='mention'){out=make('a','fe-mention');out.href=(ctx.root||'')+'/?page=user&id='+Math.max(0,Number(a.value)||0);out.textContent='@'+(ctx.mentions?.[a.value]||text(n));out.contentEditable='false';out.dataset.feTag='mention';out.dataset.feAttrs=JSON.stringify(a);return out;}
      if(n.tag==='smiley'){const s=ctx.smileys?.find(s=>Number(s.id)===Number(a.value));if(!s)return document.createTextNode(':smiley:');out=make('img','fe-smiley');out.src=(ctx.root||'')+'/'+s.image_path;out.alt=s.text_code;}
      if(n.tag==='img'||n.tag==='attach'){
        const file=n.tag==='attach'?ctx.attachments?.find(f=>Number(f.id)===Number(a.value)):null;
        const src=file?(ctx.root||'')+'/community-forum-file.php?id='+Number(file.id)+(a.thumb==='1'?'&thumb=1':''):n.tag==='img'?imageUrl(text(n)):'';
        if(n.tag==='attach'&&!file){out=make('span','fe-missing-attachment');out.textContent='Anhang #'+Math.max(0,Number(a.value)||0);}
        else if(file&&!(file.mime||file.mime_type||'').startsWith('image/')){out=make('a','fe-file-link');out.href=src;out.textContent='📎 '+(file.name||file.original_name||'Datei');out.target='_blank';out.rel='noopener';}
        else{out=make('img','fe-inline-image');if(src)out.src=src;out.alt=a.alt||file?.name||'Bild';out.loading='lazy';out.referrerPolicy='no-referrer';if(+a.width)out.style.width=Math.min(1600,Math.max(24,+a.width))+'px';if(a.align==='center'){out.style.display='block';out.style.margin='12px auto';}if(a.align==='right'){out.style.display='block';out.style.marginLeft='auto';}if(a.thumb==='1')out.style.maxWidth='220px';}
        out.dataset.feTag=n.tag;out.dataset.feAttrs=JSON.stringify(a);if(n.tag==='img')out.dataset.feSource=text(n);
        if(a.link&&url(a.link)&&!ctx.edit){const link=make('a');link.href=url(a.link);link.target='_blank';link.rel='noopener noreferrer';link.append(out);return link;}return out;
      }
      if(n.tag==='code')out.textContent=text(n);else if(n.tag!=='smiley')for(const child of n.children)out.append(draw(child));
      out.dataset.feTag=n.tag;out.dataset.feAttrs=JSON.stringify(a);return out;
    }return draw(documentNode);
  }
  function fromDOM(element){
    function read(n){if(n.nodeType===3)return n.textContent;if(n.nodeType!==1)return '';
      const tag=n.tagName.toLowerCase();if(['script','style','iframe','object','svg','math'].includes(tag))return '';
      let children=Array.from(n.childNodes).map(read),kind=n.dataset.feTag,attrs={};try{attrs=JSON.parse(n.dataset.feAttrs||'{}');}catch(e){}
      if(kind&&tags.has(kind)){
        if(kind==='mention')children=[n.textContent.replace(/^@/,'')];if(kind==='img')children=[n.dataset.feSource||n.getAttribute('src')||''];if(['attach','smiley'].includes(kind))children=[];
        // UI labels of quotes and spoiler summaries are not part of the quoted content.
        if(kind==='quote')children=Array.from(n.childNodes).filter(c=>!c.classList?.contains('fe-quote-author')).map(read);
        if(kind==='spoiler')children=Array.from(n.childNodes).filter(c=>c.tagName!=='SUMMARY').map(read);
        return node(kind,attrs,children);
      }
      const pairs={strong:'b',b:'b',em:'i',i:'i',u:'u',s:'s',strike:'s',blockquote:'quote',pre:'code',ul:'list',ol:'list',li:'*',table:'table',tr:'tr',th:'th',td:'td',h2:'h2',h3:'h3'};
      if(pairs[tag])return node(pairs[tag],tag==='ol'?{value:'1'}:{},children);
      if(tag==='a'&&url(n.getAttribute('href')))return node('url',{value:url(n.getAttribute('href'))},children);
      if(tag==='br')return '\n';if(tag==='img')return '';
      let out=node('root',{},children);if(n.style.color){const rgb=n.style.color.match(/\d+/g),color=/^#[a-f0-9]{6}$/i.test(n.style.color)?n.style.color:rgb?.length>=3?'#'+rgb.slice(0,3).map(x=>(+x).toString(16).padStart(2,'0')).join(''):'';if(color)out=node('color',{value:color},[out]);}
      if(n.style.fontSize&&/px$/.test(n.style.fontSize))out=node('size',{value:String(parseInt(n.style.fontSize))},[out]);
      if(n.style.textAlign&&['left','center','right'].includes(n.style.textAlign))out=node('align',{value:n.style.textAlign},[out]);
      if(tag==='font'){if(/^#[a-f0-9]{6}$/i.test(n.color))out=node('color',{value:n.color},[out]);}
      if(['div','p'].includes(tag)&&!n.classList.contains('fe-document')&&!n.classList.contains('fe-visual'))out.children.push('\n');return out;
    }return node('root',{},Array.from(element.childNodes).map(read));
  }
  const html=(value,ctx={})=>render(parse(value),ctx).innerHTML;
  window.KonzeptForumBBCode={parse,encode,render,fromDOM,html,url,imageUrl,text};
})();
