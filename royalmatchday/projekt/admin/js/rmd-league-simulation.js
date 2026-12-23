const lab = document.querySelector('[data-league-lab]');
if (lab) {
    const data = JSON.parse(lab.querySelector('[data-league-data]').textContent);
    const select = lab.querySelector('[data-league-select]');
    const factors = [...lab.querySelectorAll('[data-league-factor]')];
    const slider = lab.querySelector('[data-league-weight-slider]');
    const labels = [...lab.querySelectorAll('[data-league-weight]')];
    const values = [...lab.querySelectorAll('[data-league-value]')];
    const status = lab.querySelector('[data-league-feedback]');
    const historyList = lab.querySelector('[data-league-history]');
    const storageKey = 'rmd-league-reputation-tests-v1';
    const formatter = new Intl.NumberFormat('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2});
    const score = (values,weights) => Math.round(values.reduce((sum,value,i)=>sum+value*weights[i],0))/100;
    const selected = () => data.leagues.find(row=>row.key===select.value);
    const weight = () => {
        const first = Number(slider.value);
        const remaining = 100 - data.weights[0];
        return [first,...data.weights.slice(1).map(w=>remaining ? w*(100-first)/remaining : (100-first)/5)];
    };

    function record() {
        const league = selected();
        const draft = factors.map(input=>Number(input.value));
        const weights = weight();
        const result = score(draft,weights);
        return {league:league.league_name,country:league.country,factors:draft,weights,configVersion:data.configVersion,base:league.score,result};
    }

    function render() {
        const row = record();
        labels.forEach((entry,i)=>entry.textContent=formatter.format(row.weights[i])+' %');
        values.forEach((entry,i)=>entry.textContent=formatter.format(row.factors[i]));
        lab.querySelector('[data-league-base]').textContent=formatter.format(row.base);
        lab.querySelector('[data-league-result]').textContent=formatter.format(row.result);
        const delta = row.result-row.base;
        lab.querySelector('[data-league-change]').textContent=(delta>0?'+':'')+formatter.format(delta);
    }

    function reset() {
        selected().factors.forEach((number,i)=>factors[i].value=number);
        slider.value=data.weights[0];
        render();
    }

    function history() {
        try { return JSON.parse(localStorage.getItem(storageKey) || '[]'); }
        catch { return []; }
    }

    function renderHistory() {
        const rows = history().map(row=>{
            const item = document.createElement('li');
            item.textContent = row.country+' · '+row.league+' · '+formatter.format(row.result)+' Punkte · Fassung '+(row.configVersion || 'Standard');
            return item;
        });
        historyList.replaceChildren(...rows);
    }

    lab.addEventListener('input',event=>{
        if (event.target===slider || factors.includes(event.target)) render();
    });
    select.addEventListener('change',reset);
    lab.querySelector('[data-league-reset]').addEventListener('click',reset);
    lab.querySelector('[data-league-copy]').addEventListener('click',async ()=>{
        try {
            await navigator.clipboard.writeText(JSON.stringify(record(),null,2));
            status.textContent='Werte kopiert.';
        } catch { status.textContent='Die Zwischenablage ist in diesem Browser nicht verfügbar.'; }
    });
    lab.querySelector('[data-league-save]').addEventListener('click',()=>{
        try {
            localStorage.setItem(storageKey,JSON.stringify([record(),...history()].slice(0,20)));
            renderHistory();
            status.textContent='Testlauf in diesem Browser gespeichert.';
        } catch { status.textContent='Der Browser konnte den Testlauf nicht speichern.'; }
    });
    reset();
    renderHistory();
}
