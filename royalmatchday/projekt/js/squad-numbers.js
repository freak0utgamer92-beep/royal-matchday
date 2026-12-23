(function(){
	function openRow(row){if(row&&row.dataset.selectUrl)window.location.href=row.dataset.selectUrl;}
	document.addEventListener('click',function(event){
		var row=event.target.closest('.sn-player-row');
		if(!row||event.target.closest('a,button,input,select,form'))return;
		openRow(row);
	});
	document.addEventListener('keydown',function(event){
		var row=event.target.closest&&event.target.closest('.sn-player-row');
		if(!row||(event.key!=='Enter'&&event.key!==' '))return;
		event.preventDefault();openRow(row);
	});
	document.addEventListener('change',function(event){
		if(!event.target.classList.contains('sn-number-select'))return;
		var row=event.target.closest('.sn-player-row'),check=row&&row.querySelector('.sn-check');
		if(!check)return;
		if(String(event.target.value)===String(row.dataset.currentNumber||'')){
			check.textContent='✓ Aktuell vergeben';
			check.style.color='#79d27e';
		}else{
			check.textContent='✓ Nummer frei';
			check.style.color='#79d27e';
		}
	});
})();
