(function(){'use strict';
const form=document.getElementById('settingsHubForm');if(!form)return;
const hub=form.closest('.settings-hub'),search=document.getElementById('settingsSearch'),filter=document.getElementById('ac-settings-filter'),count=document.getElementById('settingsSearchCount'),savebar=form.querySelector('.settings-savebar'),dirtyLabel=document.getElementById('settingsDirtyLabel');
let isDirty=false,submitting=false;const initials=new Map(),names=new Set(),recent=JSON.parse(sessionStorage.getItem('ac-settings-recent')||'[]');
const ignore=new Set(['site','show','admincenter_csrf','_ac_patch','cron_job_id','']);
function controls(name){return [...form.elements].filter(e=>e.name===name&&!['submit','button','reset','file'].includes(e.type));}
function value(name){const els=controls(name);if(!els.length)return '';if(els[0].type==='checkbox')return els.some(e=>e.checked)?'1':'0';if(els[0].type==='radio')return (els.find(e=>e.checked)||{}).value||'';if(els[0].multiple)return [...els[0].selectedOptions].map(e=>e.value).join(',');return els[0].value;}
for(const el of form.elements){if(ignore.has(el.name)||el.readOnly||['submit','button','reset','file','search'].includes(el.type))continue;names.add(el.name);}
for(const name of names)initials.set(name,value(name));
function dirty(){let n=0;for(const name of names){const changed=initials.get(name)!==value(name);if(changed)n++;const el=controls(name)[0];el?.closest('.settings-field')?.classList.toggle('ac-field-changed',changed);}isDirty=n>0;savebar?.classList.toggle('is-dirty',isDirty);if(dirtyLabel)dirtyLabel.textContent=n?n+' ungespeicherte Änderungen':'Keine ungespeicherten Änderungen';}
function activateMain(id){for(const el of form.querySelectorAll('[data-settings-main]'))el.classList.toggle('is-active',el.dataset.settingsMain===id);for(const el of form.querySelectorAll('[data-settings-panel]'))el.classList.toggle('is-active',el.dataset.settingsPanel===id);history.replaceState(null,'','#settings-'+id);}
for(const el of form.querySelectorAll('[data-settings-main]'))el.addEventListener('click',()=>{search.value='';filter.value='all';apply();activateMain(el.dataset.settingsMain);});
for(const el of form.querySelectorAll('[data-settings-sub]'))el.addEventListener('click',()=>{const panel=el.closest('[data-settings-panel]');for(const s of panel.querySelectorAll('[data-settings-sub]'))s.classList.toggle('is-active',s===el);for(const s of panel.querySelectorAll('[data-settings-sub-panel]'))s.classList.toggle('is-active',s.dataset.settingsSubPanel===el.dataset.settingsSub);history.replaceState(null,'','#'+el.dataset.settingsSub);});
function favorites(){try{return JSON.parse(document.getElementById('ac-context')?.textContent||'{}').preferences?.settingFavorites||[];}catch{return[];}}
let favs=favorites();
function apply(){const term=search.value.toLocaleLowerCase('de').trim(),mode=filter.value,global=!!term||mode!=='all';hub.classList.toggle('ac-global-filter',global);let n=0;for(const field of form.querySelectorAll('.settings-field')){const id=field.dataset.settingId,el=controls(id)[0];let ok=!term||(field.dataset.settingsSearch||'').includes(term);if(mode==='changed')ok=ok&&field.classList.contains('ac-field-changed');if(mode==='enabled'||mode==='disabled')ok=ok&&field.dataset.settingType==='boolean'&&value(id)===(mode==='enabled'?'1':'0');if(mode==='advanced')ok=ok&&field.dataset.settingAdvanced==='1';if(mode==='warnings')ok=ok&&field.dataset.settingWarning==='1';if(mode==='recent')ok=ok&&recent.includes(id);if(mode==='favorites')ok=ok&&favs.includes(id);field.classList.toggle('ac-field-hidden',!ok);if(ok)n++;}count.textContent=global?n+' Treffer':'';}
search.addEventListener('input',apply);filter.addEventListener('change',apply);
form.addEventListener('input',e=>{if(!names.has(e.target.name))return;dirty();if(filter.value==='changed')apply();});form.addEventListener('change',e=>{if(!names.has(e.target.name))return;dirty();if(filter.value==='changed')apply();});
form.addEventListener('reset',()=>setTimeout(()=>{dirty();apply();},0));
form.addEventListener('submit',event=>{const patch={};for(const name of names)if(initials.get(name)!==value(name))patch[name]=value(name);for(const name of Object.keys(patch)){for(const el of controls(name)){if(el.willValidate&&!el.checkValidity()){event.preventDefault();search.value=name;filter.value='all';apply();el.closest('.settings-card')?.classList.remove('ac-card-folded');el.focus();el.reportValidity();return;}}}const dangerous=Object.keys(patch).some(k=>/^(sim_|simulation_|intcomp_|economy_|board_|transfer_|live_match_)/.test(k));if(dangerous&&!event.submitter?.value?.startsWith('post_test')&&!confirm('Diese Änderungen betreffen Spielregeln, Wirtschaft oder Simulation. Änderungen vor dem nächsten Spieltag überprüfen und jetzt speichern?')){event.preventDefault();return;}
 form.elements._ac_patch.value=JSON.stringify(patch);sessionStorage.setItem('ac-settings-recent',JSON.stringify(Object.keys(patch)));for(const name of names)for(const el of controls(name))el.disabled=true;isDirty=false;submitting=true;
});
window.addEventListener('beforeunload',e=>{if(isDirty&&!submitting){e.preventDefault();e.returnValue='';}});
for(const btn of form.querySelectorAll('[data-setting-favorite]')){btn.classList.toggle('is-on',favs.includes(btn.dataset.settingFavorite));btn.addEventListener('click',async()=>{const id=btn.dataset.settingFavorite;favs=favs.includes(id)?favs.filter(x=>x!==id):[...favs,id];btn.classList.toggle('is-on',favs.includes(id));window.acSavePreference?.({settingFavorites:favs});apply();});}
for(const title of form.querySelectorAll('.settings-card__title')){title.classList.add('ac-fields-collapse');title.tabIndex=0;title.setAttribute('role','button');title.setAttribute('aria-expanded','true');const toggle=()=>{const card=title.closest('.settings-card');card.classList.toggle('ac-card-folded');title.setAttribute('aria-expanded',String(!card.classList.contains('ac-card-folded')));};title.addEventListener('click',toggle);title.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();toggle();}});}
for(const el of form.querySelectorAll('input[type="number"]'))el.addEventListener('wheel',e=>{if(document.activeElement===el){e.preventDefault();el.blur();}},{passive:false});
	var liveDefaults = {
		live_match_output_enabled: 1, live_match_dynamic_clock: 1,
		live_match_seconds_per_minute: 20, live_match_event_gap_seconds: 3,
		live_match_poll_seconds: 2, live_match_halftime_pause_seconds: 60,
		live_match_engine_chunk_minutes: 2, live_match_engine_lead_minutes: 3,
		live_match_extra_time_pause_seconds: 25, live_match_var_duration_seconds: 12,
		live_match_glt_duration_seconds: 7, live_match_shootout_gap_seconds: 11,
		live_match_popups_enabled: 1, live_match_goal_popup_enabled: 1,
		live_match_goal_popup_seconds: 9, live_match_var_popup_enabled: 1,
		live_match_glt_popup_enabled: 1, live_match_cards_popup_enabled: 1,
		live_match_cards_popup_seconds: 5, live_match_injury_popup_enabled: 1,
		live_match_injury_popup_seconds: 8, live_match_substitution_popup_enabled: 1,
		live_match_substitution_popup_seconds: 6, live_match_tactic_popup_enabled: 1,
		live_match_tactic_popup_seconds: 7,
		live_match_formation_popup_enabled: 1, live_match_formation_popup_seconds: 7,
		live_match_stoppage_popup_enabled: 1, live_match_stoppage_popup_seconds: 5,
		live_match_show_sub_preparation: 1,
		live_match_show_position_changes: 1, live_match_auto_scroll: 1
	};
	var liveReset = form.querySelector('[data-live-match-reset]');
	if (liveReset) {
		liveReset.addEventListener('click', function () {
			Object.keys(liveDefaults).forEach(function (name) {
				var field = form.querySelector('[name="' + name + '"]');
				if (!field) return;
				if (field.type === 'checkbox') field.checked = Boolean(liveDefaults[name]);
				else field.value = liveDefaults[name];
				field.dispatchEvent(new Event('change', { bubbles: true }));
			});
		});
	}

	var revealButtons = form.querySelectorAll('.reveal-cron-url');
	for (var r = 0; r < revealButtons.length; r++) {
		revealButtons[r].addEventListener('click', function () {
			var field = this.parentNode.querySelector('.cron-url-field');
			if (!field || !field.value) return;
			field.type = field.type === 'password' ? 'text' : 'password';
			this.querySelector('i').className = field.type === 'password' ? 'fa-regular fa-eye' : 'fa-regular fa-eye-slash';
		});
	}

	var copyButtons = form.querySelectorAll('.copy-cron-url');
	for (var c = 0; c < copyButtons.length; c++) {
		copyButtons[c].addEventListener('click', function () {
			var button = this;
			var field = this.parentNode.querySelector('.cron-url-field');
			if (!field || !field.value) return;
			navigator.clipboard.writeText(field.value).then(function () {
				var oldHtml = button.innerHTML;
				button.innerHTML = '<i class="fa-solid fa-check"></i>';
				window.setTimeout(function () { button.innerHTML = oldHtml; }, 1200);
			});
		});
	}

const hash=location.hash.slice(1);if(hash.startsWith('settings-'))activateMain(hash.slice(9));else if(hash){const button=[...form.querySelectorAll('[data-settings-sub]')].find(e=>e.dataset.settingsSub===hash);if(button){activateMain(button.closest('[data-settings-panel]').dataset.settingsPanel);button.click();}}
const target=new URLSearchParams(location.search).get('ac_setting');if(target){search.value=target;apply();const field=[...form.querySelectorAll('[data-setting-id]')].find(e=>e.dataset.settingId===target);if(field){field.closest('.settings-card')?.classList.remove('ac-card-folded');setTimeout(()=>field.scrollIntoView({block:'center'}),100);}}
})();