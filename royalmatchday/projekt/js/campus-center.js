(() => {
    const root = document.querySelector('[data-campus-center]');
    if (!root) return;
    const number = new Intl.NumberFormat('de-DE');
    const money = (amount,currency) => number.format(Math.round(amount)) + ' ' + currency;
    root.querySelectorAll('[data-campus-crest]').forEach(image => {
        const hide = () => { image.hidden = true; };
        image.addEventListener('error',hide);
        if (image.complete && !image.naturalWidth) hide();
    });
    root.addEventListener('click',event => {
        const button=event.target.closest('[data-confirm]');
        if (button && !window.confirm(button.dataset.confirm)) event.preventDefault();
    });
    const filter = [...root.querySelectorAll('[data-gallery-filter]')];
    filter.forEach(button => button.addEventListener('click',() => {
        const type=button.dataset.galleryFilter;
        filter.forEach(item => item.setAttribute('aria-pressed',item===button ? 'true' : 'false'));
        root.querySelectorAll('[data-gallery-type]').forEach(item => {
            item.hidden=Boolean(type && item.dataset.galleryType!==type);
        });
    }));
    root.querySelectorAll('[data-crop-form]').forEach(form => {
        const image=form.querySelector('[data-crop-preview]');
        let blobUrl=null;
        const move=() => {
            image.style.objectPosition=form.elements.crop_x.value+'% '+form.elements.crop_y.value+'%';
        };
        form.elements.picture.addEventListener('change',() => {
            const file=form.elements.picture.files[0];
            if (!file) return;
            if (blobUrl) URL.revokeObjectURL(blobUrl);
            blobUrl=URL.createObjectURL(file);
            image.src=blobUrl;
            image.hidden=false;
        });
        form.addEventListener('input',move);
        move();
    });
    root.querySelectorAll('[data-build-quotes]').forEach(form => {
        const selector=form.querySelector('[data-target]');
        const quotes=JSON.parse(form.dataset.buildQuotes);
        const fields=form.querySelectorAll('.cc-quote dd');
        const update=() => {
            const quote=quotes.find(row=>row.id===Number(selector.value));
            if (!quote) return;
            const {currency,budget}=form.dataset;
            form.querySelector('[data-planned-image]').src=form.dataset.root+'/'+quote.asset;
            form.querySelector('[data-planned-label]').textContent='Ziel · Stufe '+quote.level;
            const values=[money(quote.cost,currency),number.format(quote.days)+' Tage',
                (quote.points>=0?'+':'')+number.format(quote.points)+' Punkte',money(quote.upkeep,currency),
                money(Number(budget)-quote.cost,currency),number.format(quote.premium)];
            fields.forEach((field,index)=>{field.textContent=values[index];});
        };
        selector.addEventListener('change',update);
        update();
    });
    root.querySelectorAll('[data-scenario]').forEach(panel => {
        const moneyText=amount=>money(amount,panel.dataset.currency);
        const update=() => {
            const get=(name,max)=>Math.min(max,Math.max(0,Number(panel.querySelector('[name="'+name+'"]').value)||0));
            const fans=get('fans',100000000),rate=get('rate',100)/100,basket=get('basket',10000);
            const base=Number(panel.dataset.level),investment=Number(panel.dataset.nextCost);
            const target=base+(investment>0||base===0 ? 1 : 0),upkeep=Number(panel.dataset.upkeep);
            const revenue=level=>Math.min(fans,18000*level)*rate*basket;
            const turnover=revenue(target);
            const fixed=target*upkeep;
            const profit=turnover*0.45-fixed;
            const incremental=profit-(revenue(base)*0.45-base*upkeep);
            const payback=investment && incremental>0 ?
                new Intl.NumberFormat('de-DE',{maximumFractionDigits:1}).format(investment/incremental)+' Saisons' : '—';
            const summary=[moneyText(turnover),moneyText(turnover*0.55),moneyText(fixed),moneyText(profit),payback];
            panel.querySelectorAll('dd').forEach((field,i)=>{field.textContent=summary[i];});
        };
        panel.addEventListener('input',update);
        update();
    });
    root.querySelectorAll('[data-facility-scenario]').forEach(panel => {
        const stages=JSON.parse(panel.dataset.stages);
        const parking=['parking','garage'].includes(panel.dataset.type);
        const value=name=>Math.max(0,Number(panel.querySelector('[name="'+name+'"]').value)||0);
        const update=() => {
            const stage=stages[value('level')];
            if (!stage) return;
            const games=Math.min(80,value('games'));
            const occupancy=parking ? Math.min(100,value('occupancy')) : 0;
            if (parking) panel.querySelector('[data-occupancy]').textContent=number.format(occupancy)+' %';
            const used=parking ? stage.capacity*occupancy/100 : Math.min(stage.capacity,value('attendance')*stage.demand/10000);
            const revenue=Math.floor(used)*games*(parking ? Math.min(20,value('price')) : stage.price);
            const costs=stage.upkeep+Math.round(revenue*stage.variable/10000);
            panel.querySelectorAll('dd').forEach((field,i)=>{
                field.textContent=money([revenue,costs,revenue-costs][i],panel.dataset.currency);
            });
        };
        panel.addEventListener('input',update);
        update();
    });
    const line=(ctx,points,stroke,fill) => {
        ctx.beginPath();
        points.forEach(([x,y],index)=>index===0?ctx.moveTo(x,y):ctx.lineTo(x,y));
        if(fill){ctx.closePath();ctx.fillStyle=fill;ctx.fill();}
        ctx.strokeStyle=stroke;
        ctx.stroke();
    };
    root.querySelectorAll('[data-radar]').forEach(canvas=>{
        const ctx=canvas.getContext('2d'),axes=Object.entries(JSON.parse(canvas.dataset.axes));
        const values=JSON.parse(canvas.dataset.radar),cx=260,cy=167,r=112;
        const point=(axis,distance)=>{
            const angle=-Math.PI/2+axis*2*Math.PI/axes.length;
            return [cx+Math.cos(angle)*r*distance,cy+Math.sin(angle)*r*distance];
        };
        for(const fraction of [0.25,0.5,0.75,1]) {
            line(ctx,axes.map((_,i)=>point(i,fraction)),'#b8cce6','#ffffff03');
        }
        axes.forEach(([key,text],i)=>{
            line(ctx,[[cx,cy],point(i,1)],'#b8cce6');
            const [x,y]=point(i,1.43);
            ctx.fillStyle='#1c2b45';
            ctx.font='600 15px system-ui';
            ctx.textAlign='center';
            ctx.fillText(text,x,y+4);
        });
        ctx.lineWidth=3;
        line(ctx,axes.map(([key],i)=>point(i,values[key]/100)),'#2869d8','#2869d842');
    });
    root.querySelectorAll('[data-finance-chart]').forEach(canvas=>{
        const ctx=canvas.getContext('2d'),rows=JSON.parse(canvas.dataset.financeChart);
        const max=Math.max(1,...rows.flatMap(row=>[row.income,row.costs]));
        const width=canvas.width/Math.max(1,rows.length),base=232;
        ctx.font='13px system-ui';
        ctx.textAlign='center';
        rows.forEach((row,index)=>{
            const left=index*width+width*0.17;
            [row.income,row.costs].forEach((value,i)=>{
                const height=200*value/max;
                ctx.fillStyle=i===0?'#2869d8':'#379668';
                ctx.fillRect(left+i*width*0.32,base-height,width*0.29,height);
            });
            ctx.fillStyle='#25314a';
            ctx.fillText(row.name,left+width*0.31,base+21,width*0.94);
        });
    });
    root.querySelectorAll('[data-growth]').forEach(canvas=>{
        const ctx=canvas.getContext('2d');
        const rows=JSON.parse(canvas.dataset.growth).filter(row=>['completed','demolished','level'].includes(row.event));
        if (!rows.length) return;
        const max=Math.max(1,...rows.map(row=>Number(row.points)));
        const points=rows.map((row,i)=>[42+i*490/Math.max(1,rows.length-1),190-165*Number(row.points)/max]);
        ctx.lineWidth=3;
        line(ctx,points,'#2869d8');
        points.forEach(([x,y])=>{ctx.beginPath();ctx.arc(x,y,3,0,Math.PI*2);ctx.fillStyle='#2869d8';ctx.fill();});
    });
})();

