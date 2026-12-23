(() => {
  'use strict';
  const calculator=document.getElementById('fmtv-estimate');
  if(!calculator)return;
  const number=new Intl.NumberFormat('de-DE',{maximumFractionDigits:2});
  const units=(mb)=>mb>=1000?number.format(mb/1000)+' GB':number.format(mb)+' MB';
  const inputs=[...calculator.querySelectorAll('[data-factor]')];
  function update(){
    if(inputs.some(input=>!input.validity.valid||!Number.isFinite(input.valueAsNumber))){
      for(const output of calculator.querySelectorAll('output'))output.value='–';
      return;
    }
    const {clips,seconds,bitrate,viewers,minutes}=Object.fromEntries(inputs
      .map(input=>[input.dataset.factor,input.valueAsNumber]));
    calculator.querySelector('[data-metric=storage]').value=units(clips*seconds*bitrate/8);
    calculator.querySelector('[data-metric=transfer]').value=units(minutes*60*bitrate*viewers/8);
    calculator.querySelector('[data-metric=bandwidth]').value=number.format(bitrate*viewers)+' Mbit/s';
  }
  calculator.addEventListener('input',update);
  update();
})();