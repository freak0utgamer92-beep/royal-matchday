document.addEventListener('DOMContentLoaded',function(){
 Array.prototype.forEach.call(document.querySelectorAll('.fmh-ai-card form'),function(form){
	var dateInput=form.querySelector('input[name="matchdate"]'),timeInput=form.querySelector('input[name="matchtime"]');
	if(dateInput&&timeInput){
		var minimumDate=form.getAttribute('data-min-date')||'',minimumTime=form.getAttribute('data-min-time')||'';
		function applyMinimumTime(){
			var isEarliestDay=dateInput.value===minimumDate;
			timeInput.min=isEarliestDay?minimumTime:'';
			if(isEarliestDay&&minimumTime&&timeInput.value&&timeInput.value<minimumTime){timeInput.value=minimumTime;}
		}
		dateInput.addEventListener('change',applyMinimumTime);applyMinimumTime();
	}
  form.addEventListener('submit',function(ev){
   if(form.dataset.submitting==='1'){ev.preventDefault();return;}
   form.dataset.submitting='1';
   var button=form.querySelector('button[type="submit"]');
   if(button){button.disabled=true;button.textContent='WIRD GEBUCHT …';}
  });
 });
 var search=document.getElementById('fmh-opponent-search'),select=document.getElementById('fmh-opponent'),preview=document.getElementById('fmh-opponent-preview');
 if(!select)return;
 function show(){var o=select.options[select.selectedIndex];if(!o)return;var logo=o.getAttribute('data-logo'),html=logo?'<img src="'+window.location.pathname.replace(/index\.php$/,'')+'uploads/club/'+logo+'">':'<span class="fmh-logo-placeholder">⚽</span>';preview.innerHTML=html+'<div><b>'+o.text.split(' · ')[0]+'</b><small>Stärke '+(o.getAttribute('data-strength-label') || '–')+' · '+(o.text.split(' · ')[1]||'')+'</small></div>';}
 select.addEventListener('change',show);
 if(search)search.addEventListener('input',function(){var q=this.value.toLowerCase();Array.prototype.forEach.call(select.options,function(o){o.hidden=(o.getAttribute('data-name')+' '+o.getAttribute('data-meta')).indexOf(q)<0;});});
});
