for (const overview of document.querySelectorAll('[data-match-overview]')) {
    const form=overview.querySelector('[data-match-form]');
    const period=form.querySelector('[data-match-period]');
    const dependents={
        season:['nation','kind','operation','competition','matchday','round'],
        nation:['competition','matchday','round'],
        kind:['competition','matchday','round'],
        operation:['competition','matchday','round'],
        competition:['matchday','round'],
    };
    for (const [field,reset] of Object.entries(dependents)) {
        form.elements.namedItem(field)?.addEventListener('change',()=>{
            reset.forEach(name=>{form.elements.namedItem(name).value='';});
            form.requestSubmit();
        });
    }
    const sortPastNewest=()=>{
        if(period.value!=='past') return;
        form.elements.namedItem('sort').value='kickoff';
        form.elements.namedItem('dir').value='desc';
    };
    period.addEventListener('change',sortPastNewest);
    for (const anchor of form.querySelectorAll('[data-match-period-button]')) anchor.addEventListener('click',event=>{
        if (event.ctrlKey||event.metaKey||event.shiftKey||event.altKey) return;
        event.preventDefault();
        period.value=anchor.dataset.matchPeriodButton;
        sortPastNewest();
        if(period.value==='custom') form.elements.namedItem('from').focus();
        else form.requestSubmit();
    });
    for(const name of ['from','to']) form.elements.namedItem(name).addEventListener('change',()=>{period.value='custom';});
    overview.querySelector('[data-match-all]')?.addEventListener('change',event=>{
        for(const checkbox of overview.querySelectorAll('[name="del_id[]"]')) checkbox.checked=event.currentTarget.checked;
    });
    for (const native of form.querySelectorAll('[data-match-club]')) {
        const label=native.closest('label').firstChild.textContent.trim();
        const picker=document.createElement('details');
        picker.className='rmd-match-club-picker';
        const summary=document.createElement('summary');
        const popup=document.createElement('div'), input=document.createElement('input'), list=document.createElement('ul');
        const empty=document.createElement('p');
        empty.setAttribute('role','status');
        input.type='search';
        input.placeholder='Vereinsliste durchsuchen';
        input.setAttribute('aria-label',label+' suchen');
        popup.append(input,list,empty);
        picker.append(summary,popup);
        native.after(picker);
        native.hidden=true;
        const current=()=>{summary.textContent=native.selectedOptions[0].textContent;};
        const show=()=>{
            list.replaceChildren();
            const term=input.value.trim().toLocaleLowerCase('de');
            const options=[...native.options].filter(option=>option.textContent.toLocaleLowerCase('de').includes(term));
            const hasClubs=options.some(option=>option.value!=='');
            empty.hidden=hasClubs;
            empty.textContent=hasClubs?'':'Keine passenden Vereine.';
            for(const option of options){
                const item=document.createElement('li'),button=document.createElement('button');
                button.type='button';
                if(option.dataset.logo){
                    const crest=document.createElement('img');
                    crest.src=option.dataset.logo;
                    crest.alt='';
                    crest.loading='lazy';
                    crest.className='rmd-match-logo';
                    button.append(crest);
                }
                button.append(document.createTextNode(option.textContent));
                button.addEventListener('click',()=>{
                    native.value=option.value;
                    current();
                    picker.open=false;
                    summary.focus();
                });
                item.append(button);list.append(item);
            }
        };
        current();
        input.addEventListener('input',show);
        picker.addEventListener('toggle',()=>{if(picker.open){input.value='';show();input.focus();}});
        picker.addEventListener('keydown',event=>{if(event.key==='Escape'){picker.open=false;summary.focus();}});
    }
}
