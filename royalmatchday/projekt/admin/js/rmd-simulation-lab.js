(() => {
    const root = document.querySelector('[data-rmd-lab]');
    if (!root) return;
    const find = (selector) => root.querySelector(selector);
    const form = find('[data-match-form]');
    const progress = find('[data-progress]');
    const status = find('[data-status]');
    const pause = find('[data-pause]');
    const resume = find('[data-resume]');
    const submit = form.querySelector('[type=submit]');
    const countFormat = new Intl.NumberFormat('de-DE');
    const valueFormat = new Intl.NumberFormat('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const format = (value) => countFormat.format(value);
    let state = JSON.parse(find('[data-lab-state]').textContent);
    const shotZoneLabels = state.shot_zone_labels || {};
    let running = false;
    let paused = false;
    const cancel = find('[data-cancel]');
    const canStart = !submit.disabled;
    const scoreForm = find('[data-score-form]');
    const exportReport = find('[data-export-report]');
    const exportStatus = find('[data-export-status]');
    const archive = find('[data-archive-form]');
    const bench = find('[data-bench-form]');
    let coverageReport, resultRun='', selectedCategory='', scorePage=1, textPage=1, textSearch='';
    const dataFor = (values) => {
        const data = new FormData();
        for (const [key,value] of Object.entries(values)) data.set(key,value);
        return data;
    };

    async function request(action, data = new FormData(), download = false) {
        data.set('csrf', root.dataset.csrf);
        data.set('action', action);
        const response = await fetch('?site=rmd-simulation-lab&lab_ajax=1', {method: 'POST', body: data});
        const contentType = response.headers.get('Content-Type') || '';
        if (download && response.ok && contentType.startsWith(download)) return response.blob();
        if (!contentType.includes('application/json')) throw new Error('Das Simulation Lab ist gerade nicht verfügbar.');
        const payload = await response.json();
        if (!response.ok || payload.error) throw new Error(payload.error || 'Der Testlauf ist gerade nicht verfügbar.');
        return payload;
    }
    function element(tag, value) {
        const node = document.createElement(tag);
        node.textContent = value;
        return node;
    }
    function updateSelection() {
        const selected = form.elements.scenario.selectedOptions[0];
        const custom = form.elements.count.value==='custom';
        form.elements.custom_count.disabled = !custom;
        find('[data-custom-analysis]').hidden = form.elements.mode.value!=='custom';
        find('[data-selection]').textContent = 'Konfigurierte Simulation · ' +
            format(custom?form.elements.custom_count.value:form.elements.count.value) + ' Spiele · ' + selected.textContent;
    }
    function render() {
        const history = find('[data-history]');
        history.replaceChildren();
        for (const entry of state.history) {
            const item = element('li', '');
            const label = element('div', '');
            label.append(element('strong', entry.label), element('span', entry.scope));
            const result = element('span', entry.result);
            result.dataset.result = entry.result;
            item.append(label, result);
            history.append(item);
        }
        if (!state.history.length) history.append(element('li','Für diese Sitzung liegen keine Schnellprüfungen vor.'));
        for (const field of [archive.elements.id,archive.elements.other]) {
            const previous = field.value;
            field.replaceChildren(...(state.archives||[]).map(entry => new Option(
                '#'+entry.id+' · '+format(entry.games)+' Spiele · '+entry.scenario+' · '+entry.mode,entry.id)));
            if ([...field.options].some(option=>option.value===previous)) field.value = previous;
            else if (field===archive.elements.other && field.options.length>1) field.selectedIndex=1;
        }

        const run = state.run;
        find('[data-export-panel]').hidden = !run?.done;
        if (run) {
            progress.hidden = false;
            progress.max = run.target;
            progress.value = run.done;
            const complete = run.status==='complete';
            const active = ['running','paused'].includes(run.status);
            resume.hidden = !active || running;
            pause.hidden = run.status!=='running';
            cancel.hidden = !active;
            find('[data-score-panel]').hidden = !run.done || (!complete && run.status==='running');
            find('[data-detailed-stats]').hidden = !run.done;
            find('[data-tactical-stats]').hidden = !run.analysis.includes('tactics');
            find('[data-coverage-panel]').hidden = !run.coverage_available || (!complete && run.status==='running');
            find('[data-results-caption]').textContent = (complete ? 'Abgeschlossener Testlauf' : 'Zwischenstand')
                + ' · ' + format(run.done) + ' von ' + format(run.target) + ' Spielen · ' + run.strategy + ' · Seed ' + run.seed;
            const reference = state.reference;
            find('[data-reference-note]').textContent = reference.note;
            const distribution = find('[data-result-distribution]');
            distribution.textContent = Object.entries(reference.distribution)
                .map(([label, value]) => label + ' ' + valueFormat.format(value)
                    + (label==='Abstand Heim- und Auswärtssiege'?' Prozentpunkte':' %')).join(' · ');
            distribution.hidden = !distribution.textContent;
            for (const cell of root.querySelectorAll('[data-metric]')) {
                const value = state.metrics[cell.dataset.metric];
                cell.textContent = value == null ? '–' : valueFormat.format(value);
                cell.parentElement.hidden = value == null;
                cell.previousElementSibling.textContent = reference.targets[cell.dataset.metric] ?? '–';
            }
            const bars = find('[data-histogram]');
            bars.replaceChildren();
            const top = Math.max(1, ...run.histogram);
            run.histogram.forEach((value, goal) => {
                const bar = element('div', '');
                const track = element('div', '');
                const fill = element('div', '');
                fill.style.setProperty('--value', (100 * value / top) + '%');
                const percent = run.done ? valueFormat.format(100 * value / run.done) + ' %' : '–';
                track.append(fill);
                bar.append(element('strong', percent), track, element('span', goal === 6 ? '6+' : goal));
                bars.append(bar);
            });
            const events = find('[data-events]');
            events.replaceChildren();
            const comparison = find('[data-team-comparison]');
            const counts = run.team_metrics;
            comparison.hidden = !run.done || !counts;
            if (!comparison.hidden) {
                comparison.textContent = 'Taktikvergleich nach Spielzeit · Heim ' + format(counts.home_wins)
                    + ' Siege, ' + format(counts.home_goals) + ' Tore, ' + format(counts.home_shots)
                    + ' Schüsse · Gast ' + format(counts.away_wins) + ' Siege, ' + format(counts.away_goals)
                    + ' Tore, ' + format(counts.away_shots) + ' Schüsse · ' + format(counts.draws) + ' remis';
            }
            for (const [heading, data] of Object.entries({'Torarten':run.goal_types,'Schusspositionen':run.shot_zones,'Schussentfernungen':run.shot_distances||{},'Ereignisse':run.events,'Taktik je Mannschaft':run.tactics||{}})) {
                if (!Object.keys(data).length) continue;
                const group = element('section', '');
                const list = element('dl', '');
                for (const [key, value] of Object.entries(data).sort((a,b) => b[1] - a[1])) {
                    const label = heading==='Schusspositionen' ? (shotZoneLabels[key]||key) : key.replaceAll('_',' ');
                    list.append(element('dt', label), element('dd', format(value)));
                }
                group.append(element('h4', heading), list);
                events.append(group);
            }
        }
        if (state.development) drawDevelopment(state.development);
    }
    function drawDevelopment(series) {
        const wrapper = find('[data-development-chart]');
        const table = find('[data-development-data]');
        const ctx = wrapper.querySelector('canvas').getContext('2d');
        wrapper.hidden = false;
        const breakdown = series.breakthrough;
        find('[data-breakthrough]').textContent = breakdown ? 'Spiele mit Durchbruchbonus · Regelmäßige Spielpraxis '
            + format(breakdown.regular) + ' · Geringe Spielpraxis ' + format(breakdown.limited) : '';
        table.replaceChildren();
        ctx.clearRect(0,0,840,270);
        ctx.font = '15px system-ui';
        for (const y of [0,25,50,75,100]) {
            const height = 235 - y * 2.1;
            ctx.fillStyle = '#4d617b';
            ctx.fillText(y, 10, height + 5);
            ctx.strokeStyle = '#d9e3ed';
            ctx.beginPath();
            ctx.moveTo(55, height);
            ctx.lineTo(815, height);
            ctx.stroke();
        }
        for (const [key,label,color] of [['regular','Regelmäßige Spielpraxis','#1764ce'],['limited','Geringe Spielpraxis','#8035cd']]) {
            const row = element('tr','');
            const name = element('th',label);
            name.scope = 'row';
            row.append(name);
            ctx.strokeStyle = ctx.fillStyle = color;
            ctx.lineWidth = 3;
            ctx.beginPath();
            series[key].forEach((value,i) => {
                const x = 55 + i * 250;
                const y = 235 - value * 2.1;
                if (i===0) ctx.moveTo(x,y);
                else ctx.lineTo(x,y);
                row.append(element('td',format(value)));
            });
            ctx.stroke();
            table.append(row);
        }
        ['Start','Saison 1','Saison 2','Saison 3'].forEach((label,i) => {
            ctx.fillStyle = '#4d617b';
            ctx.fillText(label, 48+i*245, 260);
        });
    }
    async function run(data) {
        if (running) return;
        running = true;
        paused = false;
        submit.disabled = true;
        status.textContent = data ? 'Der Testlauf wird vorbereitet …' : 'Der Testlauf wird fortgesetzt …';
        try {
            if (data) {
                state = await request('start', data);
                resultRun='';
            } else if (state.run.status==='paused') {
                state = await request('resume',dataFor({id:state.run.id}));
            }
            while (!paused && state.run.status==='running') {
                status.textContent = format(state.run.done) + ' von ' + format(state.run.target) + ' Spielen berechnet.';
                render();
                const step = new FormData();
                step.set('id', state.run.id);
                const before=state.run.done;
                state = await request('step', step);
                if (state.run.done===before && state.run.status==='running') await new Promise(resolve=>setTimeout(resolve,300));
            }
            status.textContent = runStatus(state.run);
        } catch (error) {
            status.textContent = error.message;
        } finally {
            running = false;
            submit.disabled = !canStart;
            render();
            refreshResults();
        }
    }
    form.addEventListener('change', updateSelection);
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        run(new FormData(form));
    });
    resume.addEventListener('click', () => run());
    const runStatus = run => ({
        complete:'Testlauf abgeschlossen.',paused:'Der Testlauf pausiert.',
        cancelled:'Der Testlauf wurde abgebrochen.',failed:'Der Testlauf wurde durch einen Fehler beendet.',
        running:'Der Testlauf läuft im Job-Runner.'
    })[run.status]||'';
    const control = async action => {
        const id=state.run.id;
        paused=true;
        try {
            state=await request(action,dataFor({id}));
            status.textContent=runStatus(state.run);
            render();
            refreshResults();
        } catch(error) { status.textContent=error.message; }
    };
    pause.addEventListener('click', () => control('pause'));
    cancel.addEventListener('click', () => control('cancel'));
    root.querySelectorAll('[data-lab-scenario]').forEach((link) => {
        link.addEventListener('click', () => { form.elements.scenario.value = link.dataset.labScenario; updateSelection(); });
    });
    const checkForm = find('[data-check-form]');
    root.querySelectorAll('[data-lab-area]').forEach((link) => {
        link.addEventListener('click', () => {
            if (link.dataset.labArea === 'youth') find('[data-development-form]').elements.profile.value = 'youth';
            else checkForm.elements.check.value = link.dataset.labArea;
        });
    });
    checkForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const status = find('[data-check-status]');
        const button = checkForm.querySelector('button');
        button.disabled = true;
        try {
            const result = await request('check',new FormData(checkForm));
            state.history = result.history;
            status.textContent = result.history[0].scope + ' · ' + result.history[0].result;
            render();
        } catch (error) { status.textContent = error.message; }
        finally { button.disabled = false; }
    });
    find('[data-development-form]').addEventListener('submit', async (event) => {
        event.preventDefault();
        const developmentStatus = find('[data-development-status]');
        const button = event.currentTarget.querySelector('button');
        const input = new FormData(event.currentTarget);
        button.disabled = true;
        try {
            const result = await request('development', input);
            state.development = result.development;
            state.history = result.history;
            developmentStatus.textContent = 'Entwicklungsverläufe berechnet.';
            render();
        } catch (error) { developmentStatus.textContent = error.message; }
        finally { button.disabled = false; }
    });
    function table(headers,rows) {
        const grid=element('table','');
        grid.className='rmd-lab-table';
        const head=grid.createTHead().insertRow();
        for (const label of headers) {
            const heading=element('th',label);
            heading.scope='col';
            head.append(heading);
        }
        const body=grid.createTBody();
        for (const values of rows) {
            const row=body.insertRow();
            for (const value of values) {
                const cell=row.insertCell();
                if (value instanceof Node) cell.append(value);
                else cell.textContent=value;
            }
        }
        return grid;
    }
    function button(label,handler) {
        const item=element('button',label);
        item.className='btn';
        item.type='button';
        item.addEventListener('click',handler);
        return item;
    }
    function putError(host,error) {
        host.replaceChildren(element('p',error.message));
    }
    const percent=(number,total)=>total?valueFormat.format(100*number/total)+' %':'–';
    async function viewScores(page=1) {
        const run=state.run;
        const data=new FormData(scoreForm);
        data.set('id',run.id);
        data.set('number',page);
        try {
            const result=await request('results',data);
            if (state.run.id!==run.id) return;
            scorePage=result.page;
            const metrics=run.team_metrics;
            find('[data-score-summary]').textContent=
                format(run.totals.goals||0)+' Tore · Ø '+valueFormat.format((run.totals.goals||0)/run.done)+
                ' · Heimsiege '+percent(metrics.home_wins,run.done)+' · Remis '+percent(metrics.draws,run.done)+
                ' · Auswärtssiege '+percent(metrics.away_wins,run.done)+' · '+format(run.totals.goalless)+' torlos'+
                ' · Höchste Siege '+(result.highest_wins.join(', ')||'–')+
                ' · Torreichste Ergebnisse '+(result.highest_scores.join(', ')||'–');
            find('[data-score-frequency]').replaceChildren(table(['Ergebnis','Spiele','Anteil'],
                Object.entries(result.frequency).map(([score,count])=>[score,format(count),percent(count,run.done)])));
            find('[data-score-results]').replaceChildren(table(['Spiel','Heim','Gast','Ergebnis'],
                result.rows.map(([index,home,away])=>['#'+index,'Labor Heim','Labor Gast',home+':'+away])));
            const previous=button('Zurück',()=>viewScores(scorePage-1));
            const next=button('Weiter',()=>viewScores(scorePage+1));
            previous.disabled=scorePage<=1;
            next.disabled=scorePage*25>=result.count;
            find('[data-score-pages]').replaceChildren(previous,element('span',result.count?
                format((scorePage-1)*25+1)+'–'+format(Math.min(scorePage*25,result.count))+' von '+format(result.count):
                'Keine Spiele für diesen Filter'),next);
        } catch(error) {putError(find('[data-score-results]'),error);}
    }
    scoreForm.addEventListener('submit',event=>{event.preventDefault();viewScores();});
    find('[data-score-csv]').addEventListener('click',async ()=>{
        const data=new FormData(scoreForm);
        data.set('id',state.run.id);
        try {
            const id = data.get('id');
            saveDownload(await request('csv',data,'text/csv'),'rmd-lab-'+id+'.csv');
        } catch(error) {putError(find('[data-score-results]'),error);}
    });

    function saveDownload(blob,filename) {
        const file = URL.createObjectURL(blob);
        const link = element('a','');
        link.href = file;
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(file),1000);
    }

    exportReport.addEventListener('click',async () => {
        const run = state.run;
        if (!run?.done) return;
        exportReport.disabled = true;
        exportStatus.textContent = 'Auswertung wird erstellt …';
        try {
            const file = await request('export',dataFor({id:run.id}),'text/html');
            saveDownload(file,'rmd-lab-auswertung-'+run.id+'.html');
            exportStatus.textContent = 'Download gestartet.';
        } catch (error) {
            exportStatus.textContent = error.message;
        } finally {
            exportReport.disabled = false;
        }
    });

    function list(title,entries) {
        const block=element('div','');
        const items=element('ul','');
        for (const entry of entries) items.append(element('li',entry));
        block.append(element('h4',title),items);
        return block;
    }
    const labels={repeat_window:'Wiederholungssperre',family_binding:'Familienbindung',unknown_roles:'Rollen nicht auflösbar',
        offered:'Angeboten',eligible:'Auswählbar',selected:'Ausgewählt',rendered:'Ausgegeben',unproven_final_claim:'Ausgabe fachlich verworfen',
        competition_context:'Wettbewerbs- oder Phasenkontext',composer_replacement:'Durch Szenenbericht ersetzt',
        'context:shootout_outcome':'Text passt nicht zum Ausgang des Schusses im Elfmeterschießen',
        throw_in_report_window:'Abstand zwischen Einwurfmeldungen',
        minute_already_reported:'Minute bereits kommentiert',chain_microevent:'Für mögliche Folgeszene zurückgehalten',
        boundary_contact_waits_for_recorded_restart:'Ausball wartet auf Spielfortsetzung',
        keeper_contact_pending:'Flanke wartet auf Torwartaktion',
        v21_sequence_with_verified_library:'Ausgegeben mit Bibliothekstext',
        v21_recorded_sequence:'Ausgegeben aus dem Spielverlauf',
        routine_fact_retained_for_later_causal_scene:'Für Folgeszene zurückgehalten',
        sprint_retained_until_scene_resolution:'Wartet auf Ausgang des Laufduells',
        independent_routine_cooldown:'Abstand zwischen Routinemeldungen',
        duplicate_event:'Ereignis bereits kommentiert',duplicate_chain_event:'Bereits in einer anderen Szene kommentiert'};
    const reasonLabel = key => labels[key]||key.replace('missing_variable:','Fehlende Variable ').replace('context:hard:','Kontextbedingung ');
    const countsText = counts => Object.entries(counts).map(([key,count])=>reasonLabel(key)+' '+format(count)).join(' · ');
    function categoryRows() {
        if (!coverageReport) return;
        const search=find('[data-category-search]').value.toLocaleLowerCase('de');
        const filter=find('[data-category-filter]').value;
        const sort=find('[data-category-sort]').value;
        const rows=coverageReport.categories.filter(category=>category.name.toLocaleLowerCase('de').includes(search)
            && ({all:true,missing:!category.attempts,active:category.active>0,inactive:category.texts>0&&!category.active,
                errors:category.issues>0,unknown:!category.registered&&!category.attempts})[filter]);
        rows.sort((a,b)=>(sort==='name'?0:b[sort]-a[sort])||a.name.localeCompare(b.name,'de'));
        find('[data-coverage-categories]').replaceChildren(table(['Kategorie','Angeboten','Passend','Spiele','Anteil Spiele','Pro Spiel','Textnutzung','Status'],
            rows.map(category=>[button(category.name,()=>{selectedCategory=category.name;textSearch='';textPage=1;viewCoverage();}),
                format(category.attempts),category.allowed==null?'–':format(category.allowed),format(category.matches),valueFormat.format(category.match_percent)+' %',valueFormat.format(category.per_match),
                (coverageReport.text_measured?category.used:'–')+' / '+category.texts,category.audit.status])));
    }
    for (const selector of ['[data-category-search]','[data-category-filter]','[data-category-sort]']) {
        find(selector).addEventListener('input',categoryRows);
    }
    async function viewCoverage() {
        const run=state.run;
        const host=find('[data-coverage-details]');
        try {
            const report=await request('coverage',dataFor({id:run.id,category:selectedCategory,text_search:textSearch,text_page:textPage}));
            if (state.run.id!==run.id) return;
            coverageReport=report;
            const stats=[
                ['Kategorien angeboten',report.triggered,report.category_count],
                ['Aktive Kategorien angeboten',report.active_triggered,report.active],
                ['Angeboten bei beobachteter Anbindung',report.reached_triggered,report.reached]
            ];
            if (run.analysis.includes('texts') || run.analysis.includes('diagnose')) {
                if (report.published_categories!=null) stats.push(['Kategorien mit Ausgabe',report.published_categories,report.category_count]);
                if (report.eligible_texts!=null) stats.push(['Texte mit passender Szene',report.eligible_texts,report.text_count]);
                stats.push(['Texte ausgegeben',report.used,report.text_count]);
            }
            find('[data-coverage-summary]').replaceChildren(...stats.map(([label,used,total])=>{
                const card=element('div','');
                card.append(element('strong',percent(used,total)),element('p',label),element('span',format(used)+' / '+format(total)));
                return card;
            }));
            const reasons=find('[data-coverage-reasons]');
            reasons.replaceChildren();
            if (report.variant_rotation) reasons.append(element('p','Die Qualitätsprüfung probiert unter passenden Varianten bevorzugt bisher selten ausgewählte Texte.'));
            if (run.analysis.includes('diagnose')) {
                reasons.append(element('h3',format(report.issues)+' Texte mit bestätigten Befunden'),
                    list('Hauptgründe für fehlende Textausgabe',Object.entries(report.reasons).map(([key,value])=>reasonLabel(key)+' · '+format(value))));
            }
            const groups=element('details','');
            groups.append(element('summary','Abdeckung nach beobachtetem Ereignisbereich'),
                table(['Ereignisbereich','Angebotene Kategorien','Anteil'],Object.entries(report.groups).map(([group,value])=>
                    [group,format(value.offered)+' / '+format(value.total),percent(value.offered,value.total)])));
            reasons.append(groups);
            const outputs=element('details','');
            outputs.append(element('summary','Entscheidungen der Liveticker-Pipeline'),
                list('Ausgaben und Ereignisausschlüsse',Object.entries(report.output).map(([key,value])=>reasonLabel(key)+' · '+format(value))),
                list('Physische und redaktionelle Ereignisschlüssel',Object.entries(report.physical).map(([key,value])=>key+' · '+format(value))));
            reasons.append(outputs);
            categoryRows();
            const chosen=report.categories.find(category=>category.name===selectedCategory);
            if (!chosen) return;
            const searchForm=element('form','');
            const search=element('input','');
            search.type='search';
            search.value=textSearch;
            search.placeholder='Text, Befund oder ID';
            search.setAttribute('aria-label','Text, Befund oder ID suchen');
            const submit=element('button','Suchen');
            submit.className='btn';
            searchForm.append(search,submit);
            searchForm.addEventListener('submit',event=>{event.preventDefault();textSearch=search.value;textPage=1;viewCoverage();});
            const lookup=element('a','Liveticker-Textverwaltung');
            lookup.href='?site=matchtext';
            const example=chosen.example;
            const context=element('p',example?'Beispielkontext · Minute '+example.minute+' · '+example.event+' · '+example.outcome:
                'Im Lauf wurde für diese Kategorie kein passender Beispielkontext beobachtet.');
            const audit=chosen.audit;
            const evidence=element('div','');
            evidence.append(element('p',audit.status));
            if (audit.measured) {
                for (const [label,counts] of [
                    ['Verwandte Journalereignisse',audit.related],
                    ['Beobachtete Familienkontexte · Auswahlversuche',audit.sources],
                    ['Ausschlüsse vor der Textauswahl · Auswahlversuche',audit.gates]
                ]) {
                    if (Object.keys(counts).length) evidence.append(element('p',label+' · '+countsText(counts)));
                }
            }
            host.replaceChildren(element('h3',chosen.name),lookup,evidence,context,searchForm,
                table(['Text','Messung','Befund','Aktion'],chosen.entries.map(entry=>{
                    const item=element('details','');
                    item.append(element('summary','#'+entry.id+' · '+(entry.active?'Aktiv':'Deaktiviert')),
                        element('p',entry.text));
                    if (entry.placeholders?.length) item.append(element('p','Platzhalter '+entry.placeholders.join(', ')));
                    if (entry.weight!=null) item.append(element('p','Hinterlegtes Gewicht '+entry.weight));
                    const issues=[...(entry.findings?.error||[]),...(entry.findings?.notice||[])];
                    const edit=element('a','Text bearbeiten');
                    edit.href='?site=manage&entity=matchtext&show=edit&id='+encodeURIComponent(entry.id);
                    item.append(edit);
                    return [item,countsText(entry.metrics)||'–',[reasonLabel(entry.main||''),...issues].filter(Boolean).join(' · ')||'–',
                        button('Gezielt testen',async ()=>{
                            if (!await loadBench()) return;
                            bench.elements.category.value=chosen.name;
                            selectThrowInFixture();
                            bench.elements.text_id.value=entry.id;
                            bench.scrollIntoView({block:'center'});
                            bench.elements.event.focus();
                        })];
                })));
            const previous=button('Zurück',()=>{textPage--;viewCoverage();});
            const next=button('Weiter',()=>{textPage++;viewCoverage();});
            previous.disabled=textPage<=1;
            next.disabled=textPage*30>=chosen.filtered;
            host.append(previous,element('span',' '+format(chosen.filtered)+' Texte · Seite '+textPage+' '),next);
        } catch(error) {putError(host,error);}
    }
    function refreshResults() {
        const run=state.run;
        if (!run?.done || run.status==='running') return;
        const key=run.id+':'+run.done;
        if (key===resultRun) return;
        resultRun=key;
        selectedCategory='';
        find('[data-coverage-details]').replaceChildren();
        viewScores();
        if (run.coverage_available) viewCoverage();
    }
    find('[data-open-archive]').addEventListener('click',async ()=>{
        try {
            if (!archive.elements.id.value || running) return;
            state=await request('load',new FormData(archive));
            status.textContent=runStatus(state.run);
            render();
            refreshResults();
        } catch(error) {putError(find('[data-compare-results]'),error);}
    });
    archive.addEventListener('submit',async event=>{
        event.preventDefault();
        const host=find('[data-compare-results]');
        try {
            const report=await request('compare',new FormData(archive));
            const {first,second}=report;
            const metadata=['strategy','engine','settings','inventory','seed','scenario','target'];
            const differs=metadata.filter(key=>first[key]!==second[key]);
            host.replaceChildren(element('p',differs.length?'Unterschiedliche Testbedingungen · '+differs.join(', '):'Gleiche Testbedingungen'),
                element('p',report.same_scores?'Identische Einzelergebnisse.':'Die Einzelergebnisse unterscheiden sich.'),
                table(['Kennzahl',first.id,second.id],[
                    ['Ausgelöste Kategorien',first.categories??'–',second.categories??'–'],
                    ['Ausgegebene Texte',first.texts??'–',second.texts??'–'],
                    ...[...new Set([...Object.keys(first.frequency),...Object.keys(second.frequency)])].map(score=>
                        [score,percent(first.frequency[score]||0,first.target),percent(second.frequency[score]||0,second.target)])
                ]));
            if (report.diagnostics_comparable) host.append(list('Neue bestätigte Befunde',report.new_errors),list('Im zweiten Lauf nicht mehr vorhanden',report.resolved_errors));
        } catch(error) {putError(host,error);}
    });
    const throwInFixtures={
        Einwurf_Sicher:['throw_in_safe','Einwurf · sicher angenommen'],
        Einwurf_Schnell:['throw_in_quick','Einwurf · schnell ausgeführt'],
        Einwurf_Lang:['throw_in_long','Einwurf · weit geworfen'],
        Einwurf_Ballverlust:['throw_in_lost','Einwurf · abgefangen'],
        Einwurf_Zweikampf_gewonnen:['throw_in_duel_won','Einwurf · Duell gewonnen'],
        Einwurf_Zweikampf_verloren:['throw_in_duel_lost','Einwurf · Duell verloren']
    };
    function selectThrowInFixture() {
        const fixture=throwInFixtures[bench.elements.category.value];
        if (fixture) bench.elements.event.value=fixture[0];
    }
    bench.elements.category.addEventListener('change',selectThrowInFixture);
    async function loadBench() {
        if (bench.elements.category.options.length) return true;
        try {
            const options=await request('bench-options');
            const eventLabels=Object.fromEntries(Object.values(throwInFixtures));
            bench.elements.event.replaceChildren(...options.events.map(key=>new Option(eventLabels[key]||key,key)));
            bench.elements.category.replaceChildren(...options.categories.map(key=>new Option(key,key)));
            return true;
        } catch(error) {
            putError(find('[data-bench-status]'),error);
            return false;
        }
    }
    const inventoryButton=element('button','Alle Kategorien und Platzhalter prüfen');
    inventoryButton.type='button';
    inventoryButton.className='btn btn-secondary';
    bench.after(inventoryButton);
    inventoryButton.addEventListener('click',async ()=>{
        const host=find('[data-bench-results]');
        const status=find('[data-bench-status]');
        inventoryButton.disabled=true;
        status.textContent='Textbestand wird geprüft …';
        try {
            const result=await request('inventory-check');
            status.textContent=format(result.populated)+' von '+format(result.categories.length)+' Kategorien aktiv · '+
                format(result.active)+' aktive Texte · '+format(result.expanded)+' von '+format(result.total)+' Vorlagen mit Testwerten aufgelöst.';
            host.replaceChildren(element('p',''+format(result.bound)+' Kategorien erreichen mit Testereignissen die Familienbindung. Dabei sind auch explizite Szenenvorgaben enthalten. Der Platzhaltertest zählt keine Spielausgaben. Bei '+
                format(result.extended)+' Vorlagen reichen die vorgesehenen Rollen nicht aus. Die betreffenden Spieler müssen in einer realen Szene belegt sein.'),
                table(['Kategorie','Testereignis','Aktiv','Mit Testwerten aufgelöst','Zusatzrollen nötig','Fehlerhafte Text-IDs'],
                result.categories.map(row=>[row.name,row.binding||'–',row.active,row.expanded+' / '+row.total,row.extended,row.errors.join(', ')||'–'])));
        } catch(error) {putError(status,error);}
        finally {inventoryButton.disabled=false;}
    });
    bench.addEventListener('submit',async event=>{
        event.preventDefault();
        const controls=bench.querySelector('button');
        const host=find('[data-bench-results]');
        const state=find('[data-bench-status]');
        if (!await loadBench()) return;
        controls.disabled=true;
        state.textContent='Erzwungene Ereignisse werden geprüft …';
        try {
            const result=await request('bench',new FormData(bench));
            state.textContent=format(result.count)+' erzwungene Durchläufe · '+result.category+' wurde '+format(result.measured.attempts||0)+'-mal angeboten.';
            host.replaceChildren(table(['Minute','Kategorie','Ausgabe oder Entscheidung'],result.examples.map(row=>
                [row.minute,row.category,row.text||reasonLabel(row.reason)])),
                table(['Text-ID','Aktiv','Bindung im Testkontext','Ausgabe im Einzeltext-Test','Grund bei fehlender Ausgabe'],result.variants.map(row=>
                    [row.id,row.active?'Ja':'Nein',row.binding?'Passend':'Nicht passend',row.output,row.findings.map(reasonLabel).join(' · ')||'–'])));
        } catch(error) {putError(state,error);}
        finally {controls.disabled=false;}
    });
    updateSelection();
    render();
    refreshResults();
    if (!bench.closest('section').hidden) loadBench();
    if (state.run?.status==='running') run();
})();
