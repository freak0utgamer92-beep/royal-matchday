(() => {
    const page = document.querySelector('#player-evolution');
    if (!page) return;

    const tabs = Array.from(page.querySelectorAll('.pe-tabs a'));
    const sections = Array.from(page.querySelectorAll('.pe-section'));
    const number = new Intl.NumberFormat('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1});
    const renderChart = chart => {
        const canvas = chart.querySelector('canvas');
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        if (!width || !height) return;
        const scale = window.devicePixelRatio || 1;
        canvas.width = width * scale;
        canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        ctx.scale(scale,scale);
        const values = JSON.parse(chart.dataset.chart);
        const min = Math.min(...values);
        const max = Math.max(...values);
        const padding = (max-min || 1)*0.12;
        const low = min-padding;
        const high = max+padding;
        const left = 40, right = width-12, top = 14, bottom = height-16;
        const x = index => left + index*(right-left)/(values.length-1);
        const y = value => bottom-(value-low)*(bottom-top)/(high-low);
        ctx.font = '11px sans-serif';
        ctx.fillStyle = '#52637a';
        ctx.strokeStyle = '#e0e7f1';
        for (let i=0;i<5;i++) {
            const value=low+(high-low)*i/4;
            const line=y(value);
            ctx.beginPath();
            ctx.moveTo(left,line);
            ctx.lineTo(right,line);
            ctx.stroke();
            ctx.fillText(number.format(value),2,line+4);
        }
        ctx.strokeStyle='#2866cf';
        ctx.lineWidth=2.5;
        ctx.beginPath();
        values.forEach((value,i) => i===0 ? ctx.moveTo(x(i),y(value)) : ctx.lineTo(x(i),y(value)));
        ctx.stroke();
        ctx.fillStyle='#2866cf';
        values.forEach((value,i) => {
            ctx.beginPath();
            ctx.arc(x(i),y(value),4,0,Math.PI*2);
            ctx.fill();
        });
    };
    const charts = Array.from(page.querySelectorAll('.pe-chart'));
    const show = () => {
        const target = sections.find(section => '#'+section.id===location.hash) || sections[0];
        sections.forEach(section => { section.hidden = section!==target; });
        tabs.forEach(tab => {
            if (tab.hash==='#'+target.id) tab.setAttribute('aria-current','true');
            else tab.removeAttribute('aria-current');
        });
        charts.forEach(renderChart);
    };
    tabs.forEach(tab => tab.addEventListener('click', event => {
        event.preventDefault();
        if (location.hash!==tab.hash) history.pushState(null,'',tab.hash);
        show();
    }));
    window.addEventListener('hashchange',show);
    window.addEventListener('popstate',show);
    if (window.ResizeObserver) {
        const observer = new ResizeObserver(entries => entries.forEach(entry => renderChart(entry.target)));
        charts.forEach(chart => observer.observe(chart));
    } else window.addEventListener('resize',()=>charts.forEach(renderChart));

    const calculator=page.querySelector('.pe-calculator');
    const matrices=JSON.parse(calculator.dataset.matrices);
    const position=calculator.querySelector('#pe-position');
    const sliders=calculator.querySelector('#pe-sliders');
    const score=calculator.querySelector('#pe-score');
    const scoreBar=calculator.querySelector('#pe-score-bar');
    const values=Object.fromEntries(Object.entries(matrices).map(([name,rows])=>[name,rows.map(row=>row[2])]));
    const update=()=>{
        const result=matrices[position.value].reduce((sum,row,i)=>sum+row[1]*values[position.value][i],0)/100;
        score.textContent=number.format(result);
        scoreBar.style.width=result+'%';
    };
    const render=()=>{
        sliders.replaceChildren();
        matrices[position.value].forEach(([name,weight],index)=>{
            const row=document.createElement('div');
            row.className='pe-slider';
            const label=document.createElement('label');
            const input=document.createElement('input');
            const output=document.createElement('span');
            input.type='range';input.min='1';input.max='100';input.step='1';
            input.id='pe-attribute-'+index;
            input.value=values[position.value][index];
            label.htmlFor=input.id;
            label.append(document.createTextNode(name+' ('+weight+' %) '),output);
            output.textContent=input.value;
            input.addEventListener('input',()=>{
                values[position.value][index]=Number(input.value);
                output.textContent=input.value;
                update();
            });
            row.append(label,input);
            sliders.append(row);
        });
        update();
    };
    position.addEventListener('change',render);
    calculator.querySelector('#pe-reset').addEventListener('click',()=>{
        values[position.value]=matrices[position.value].map(row=>row[2]);
        render();
    });
    render();
    show();
})();
