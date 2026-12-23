(() => {
  const root = document.querySelector('[data-stadium-center]');
  if (!root) return;
  const integer = new Intl.NumberFormat('de-DE', {maximumFractionDigits:0});
  const element = (tag, text, css) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (css) node.className = css;
    return node;
  };

  root.querySelectorAll('.sz-crest img').forEach(img => {
    const hide = () => { img.hidden = true; };
    img.addEventListener('error',hide,{once:true});
    if (img.complete && !img.naturalWidth) hide();
  });
  root.querySelectorAll('[data-open]').forEach(button => button.addEventListener('click', () =>
    document.getElementById(button.dataset.open).showModal()));
  root.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () =>
    button.closest('dialog').close()));
  root.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
    const message = event.submitter?.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
  }));
  root.querySelector('[data-fullscreen]')?.addEventListener('click', () => {
    if (document.fullscreenElement) document.exitFullscreen();
    else root.querySelector('[data-photo]').requestFullscreen?.().catch(() => {});
  });

  function attachFallback(img,url) {
    const fallback = () => { if (img.getAttribute('src') !== url) img.src = url; };
    img.addEventListener('error',fallback,{once:true});
    if (img.complete && !img.naturalWidth) fallback();
  }

  const photo = root.querySelector('[data-photo]');
  const form = root.querySelector('[data-label-form]');
  if (photo && form) {
    const blocks = JSON.parse(photo.dataset.blocks);
    const markers = JSON.parse(photo.dataset.labels);
    const stage = form.querySelector('[data-label-stage]');
    const pins = form.querySelector('[data-edit-pins]');
    const container = form.querySelector('[data-marker-fields]');
    const payload = form.elements.markers;
    const create = form.querySelector('[data-new-label]');
    let selected = -1;
    [stage.querySelector('img'),photo.querySelector('img')].forEach(img => attachFallback(img,photo.dataset.fallback));
    const position = (pin,marker) => {
      pin.style.left = marker.x + '%';
      pin.style.top = marker.y + '%';
    };
    const bound = value => Math.min(100,Math.max(0,Math.round(value * 100) / 100));

    function drawControls() {
      container.replaceChildren();
      if (selected < 0) return;
      const marker = markers[selected];
      const pin = pins.children[selected];
      const fieldset = element('div',undefined,'sz-marker-fields');
      const labeled = (title,input) => {
        const label = element('label',title);
        label.append(input);
        fieldset.append(label);
      };
      const name = element('input');
      name.type = 'text';
      name.required = true;
      name.maxLength = 65;
      name.value = marker.text;
      name.addEventListener('input', () => {
        marker.text = name.value;
        pin.textContent = marker.text;
      });
      labeled('Beschriftung',name);

      const select = element('select');
      select.append(new Option('Freie Beschriftung',''));
      Object.values(blocks).forEach(block => select.append(new Option(block.name,block.id)));
      select.value = marker.block || '';
      select.addEventListener('change', () => { marker.block = select.value; });
      labeled('Stadionblock',select);

      ['x','y'].forEach(axis => {
        const input = element('input');
        input.type = 'number';
        input.min = '0'; input.max = '100'; input.step = '0.01';
        input.value = marker[axis];
        input.dataset.axis = axis;
        input.addEventListener('input', () => {
          if (input.value !== '' && input.validity.valid) {
            marker[axis] = bound(Number(input.value));
            position(pin,marker);
          }
        });
        labeled(axis === 'x' ? 'Horizontal in %' : 'Vertikal in %',input);
      });
      const remove = element('button','Beschriftung löschen','sz-button sz-negative');
      remove.type = 'button';
      remove.addEventListener('click', () => {
        markers.splice(selected,1);
        selected = markers.length ? Math.min(selected,markers.length-1) : -1;
        draw();
        (pins.children[selected] || create).focus();
      });
      const controls = element('div',undefined,'sz-marker-controls');
      controls.append(fieldset,remove);
      container.append(controls);
    }

    function selectPin(index) {
      if (selected === index) return;
      selected = index;
      Array.from(pins.children).forEach((pin,i) => pin.setAttribute('aria-pressed',String(i===selected)));
      drawControls();
    }

    function draw() {
      pins.replaceChildren();
      create.disabled = markers.length >= 30;
      markers.forEach((marker,index) => {
        const pin = element('button',marker.text,'sz-pin');
        pin.type = 'button';
        pin.dataset.editPin = '1';
        pin.setAttribute('aria-pressed',String(index===selected));
        position(pin,marker);
        pin.addEventListener('focus', () => selectPin(index));
        pin.addEventListener('click', () => selectPin(index));
        let pointer = null;
        pin.addEventListener('pointerdown', event => {
          if (event.button !== 0) return;
          selectPin(index);
          pointer = event.pointerId;
          pin.setPointerCapture(pointer);
        });
        const update = () => {
          position(pin,marker);
          container.querySelector('[data-axis=x]').value = marker.x;
          container.querySelector('[data-axis=y]').value = marker.y;
        };
        pin.addEventListener('pointermove', event => {
          if (event.pointerId !== pointer) return;
          const box = stage.getBoundingClientRect();
          marker.x = bound(100 * (event.clientX - box.left) / box.width);
          marker.y = bound(100 * (event.clientY - box.top) / box.height);
          update();
        });
        pin.addEventListener('lostpointercapture', () => { pointer = null; });
        pin.addEventListener('keydown', event => {
          const direction = {ArrowLeft:['x',-1],ArrowRight:['x',1],ArrowUp:['y',-1],ArrowDown:['y',1]}[event.key];
          if (!direction) return;
          event.preventDefault();
          const [axis,sign] = direction;
          marker[axis] = bound(marker[axis] + sign * (event.shiftKey ? 5 : 1));
          update();
        });
        pins.append(pin);
      });
      drawControls();
    }

    create.addEventListener('click', () => {
      if (markers.length >= 30) return;
      markers.push({text:'Neuer Bereich',block:'',x:50,y:50});
      selected = markers.length-1;
      draw();
      const name = container.querySelector('input[type=text]');
      name.focus();
      name.select();
    });
    form.addEventListener('submit',event => {
      if (markers.some(marker => !marker.text.trim())) { event.preventDefault(); return; }
      payload.value = JSON.stringify(markers);
    });
    if (markers.length) selected = 0;
    draw();
  }

  root.querySelectorAll('[data-block-config]').forEach(form => {
    const fields = Array.from(form.querySelectorAll('[data-count]'));
    const total = form.querySelector('[data-block-total]');
    if (!total) return;
    form.addEventListener('input', () => { total.textContent = integer.format(fields.reduce((sum,field) => sum + (Number(field.value) || 0),0)); });
  });
  root.querySelectorAll('[data-block-prices]').forEach(form => {
    const total = form.querySelector('[data-potential]');
    form.addEventListener('input', () => {
      const sum = Array.from(form.querySelectorAll('[data-base]')).reduce(
        (amount,field) => amount + Number(field.dataset.count) * Number(field.value || field.dataset.base),0);
      total.textContent = integer.format(sum) + ' ' + total.dataset.currency;
    });
  });

  const builder = root.querySelector('#stadium-build-plan');
  if (builder) {
    const area = builder.elements.extend_tribune;
    const seats = builder.elements.extend_seats;
    const stands = builder.elements.extend_standing;
    const stadium = builder.querySelector('#buildTotalNew');
    const original = Number(stadium.textContent.replace(/\D/g,''));
    const update = () => {
      const allowsStanding = !['main_grand','vip'].includes(area.value);
      stands.readOnly = !allowsStanding;
      if (!allowsStanding) stands.value = '0';
      const current = Number(area.selectedOptions[0]?.dataset.current || '0');
      const added = Number(seats.value || 0) + Number(stands.value || 0);
      builder.querySelector('#buildPreviewName').textContent = area.selectedOptions[0]?.textContent || '';
      builder.querySelector('#buildTribuneCurrent').textContent = integer.format(current);
      builder.querySelector('#buildTribuneNew').textContent = integer.format(current + added);
      stadium.textContent = integer.format(original + added);
    };
    builder.addEventListener('input',update);
    update();
  }

  root.querySelectorAll('[data-donut]').forEach(chart => {
    const data = JSON.parse(chart.dataset.donut);
    const total = data.reduce((sum,row)=>sum+row.value,0);
    const palette = ['#306bbb','#239b71','#e39a23','#ba2544','#756dbb','#157a88'];
    let start = 0;
    const segments = data.map((row,index) => {
      const end = start + 100 * row.value / total;
      const segment = palette[index] + ' ' + start + '% ' + end + '%';
      start = end;
      return segment;
    });
    chart.style.background = 'conic-gradient(' + segments.join(',') + ')';
  });
  root.querySelectorAll('[data-bars]').forEach(chart => {
    const rows = JSON.parse(chart.dataset.bars);
    const max = Math.max(1,...rows.map(row=>row.attendance));
    rows.forEach(row => {
      const bar = element('span',undefined,row.full ? 'sz-sold-out' : '');
      bar.style.height = 100 * row.attendance / max + '%';
      bar.title = row.label + ' · ' + integer.format(row.attendance);
      chart.append(bar);
    });
  });
})();
