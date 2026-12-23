(() => {
  const root = document.querySelector('.tk');
  if (!root) return;
  const currency = root.dataset.currency;
  root.querySelectorAll('.tk-logo img').forEach(img => {
    img.addEventListener('error', () => { img.hidden = true; }, {once: true});
    if (img.complete && !img.naturalWidth) img.hidden = true;
  });
  const format = (value, decimals = 0, unit = '') => value == null ? '—' :
    new Intl.NumberFormat('de-DE', {minimumFractionDigits: decimals, maximumFractionDigits: decimals}).format(value) +
    (unit ? '\u00a0' + unit : '');
  const set = (parent, selector, value) => {
    const element = parent.querySelector(selector);
    if (element) element.textContent = value;
  };

  root.querySelectorAll('[data-submit-change]').forEach(input =>
    input.addEventListener('change', () => input.form.requestSubmit()));
  root.querySelectorAll('.tk-range-controls input').forEach(input =>
    input.addEventListener('input', () => set(input.parentElement, 'output', input.value + ' %')));
  root.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
    const prompt = event.submitter?.dataset.confirm || form.dataset.confirm;
    if (prompt && !window.confirm(prompt)) event.preventDefault();
  }));

  const form = root.querySelector('[data-prices]');
  if (form) {
    const fields = Array.from(form.querySelectorAll('[data-price-key]'));
    const base = JSON.parse(form.dataset.base);
    const proposal = JSON.parse(form.dataset.proposal);
    const status = form.querySelector('[data-quote-status]');
    let timer, request, generation = 0;

    const render = quote => {
      Object.entries(quote.sectors).forEach(([key, sector]) => {
        const row = form.querySelector('[data-sector="' + key + '"]');
        const meter = row.querySelector('progress');
        if (meter) meter.value = sector.sold;
        set(row, '[data-sector-sold]', format(sector.capacity ? sector.sold : null));
        set(row, '[data-sector-occupancy]', format(sector.capacity ? 100 * sector.sold / sector.capacity : null, 1, '%'));
        set(row, '[data-sector-revenue]', format(sector.capacity ? sector.revenue : null, 0, currency));
      });
      set(form, '[data-total-sold]', format(quote.audience));
      set(form, '[data-home-fans]', format(quote.audience - quote.sectors.guest.sold));
      set(form, '[data-away-fans]', format(quote.sectors.guest.sold));
      set(form, '[data-total-occ]', format(quote.occupancy_pct, 1, '%'));
      set(form, '[data-total-income]', format(quote.revenue, 0, currency));
      const delta = quote.revenue - Number(form.dataset.baseline);
      const relevant = fields.filter(field => !field.readOnly);
      const edit = relevant.some(field => Number(field.value) !== base[field.dataset.priceKey]);
      const swing = relevant.reduce((sum, field) => sum +
        ((Number(field.value) - base[field.dataset.priceKey]) / Math.max(1, base[field.dataset.priceKey])), 0);
      const fan = relevant.length && Math.abs(swing / relevant.length) >= 0.08
        ? (swing > 0 ? ' Die Preissteigerung kann die Fanbeliebtheit senken.' : ' Die Preissenkung kann die Fanbeliebtheit erhöhen.') : '';
      status.textContent = edit ? 'Entwurf · ' + (delta > 0 ? '+' : '') + format(delta, 0, currency) +
        ' gegenüber den gespeicherten Preisen.' + fan : '';
    };
    const refresh = () => {
      generation += 1;
      const sequence = generation;
      clearTimeout(timer);
      request?.abort();
      if (fields.some(field => !field.validity.valid)) {
        status.textContent = 'Bitte prüfe die Preisgrenzen.';
        return;
      }
      status.textContent = 'Berechne Vorschau …';
      timer = setTimeout(async () => {
        request = new AbortController();
        const url = new URL(form.dataset.url, window.location.href);
        fields.forEach(field => url.searchParams.set(field.name, field.value));
        try {
          const response = await fetch(url, {credentials: 'same-origin', signal: request.signal});
          if (!response.ok) throw new Error(String(response.status));
          const quote = await response.json();
          if (sequence === generation) render(quote);
        } catch (error) {
          if (error.name !== 'AbortError' && sequence === generation) {
            status.textContent = 'Die Vorschau ist vorübergehend nicht verfügbar.';
          }
        }
      }, 180);
    };
    const load = values => {
      fields.forEach(field => {
        if (!field.readOnly) field.value = values[field.dataset.priceKey];
      });
      refresh();
    };
    form.addEventListener('input', event => { if (event.target.dataset.priceKey) refresh(); });
    form.querySelector('[data-reset-prices]').addEventListener('click', () => load(base));
    const recommendation = form.querySelector('[data-load-proposal]');
    recommendation?.addEventListener('click', () => load(proposal));
    if (recommendation && new URL(location.href).searchParams.get('recommend') === '1') load(proposal);
  }

  root.querySelectorAll('[data-chart]').forEach(canvas => {
    const data = Object.values(JSON.parse(canvas.dataset.chart));
    const kind = canvas.dataset.kind;
    const season = kind === 'season';
    const isMoney = kind !== 'count';
    const ctx = canvas.getContext('2d');
    const info = canvas.parentElement.querySelector('.tk-chart-info');
    let left = 0, step = 0;

    function draw() {
      const {width, height} = canvas.getBoundingClientRect();
      if (!width || !height || !data.length) return;
      const pixelRatio = window.devicePixelRatio || 1;
      canvas.width = Math.round(width * pixelRatio);
      canvas.height = Math.round(height * pixelRatio);
      ctx.scale(pixelRatio, pixelRatio);
      const top = 12;
      const bottom = height - 25;
      left = width < 280 ? 42 : 56;
      const right = width - (season ? 8 : 38);
      step = (right - left) / data.length;
      const max = Math.max(1, ...data.map(row => Math.max(row.bars || 0, season ? (row.line || 0) : 0)));
      const power = 10 ** Math.floor(Math.log10(max));
      const interval = Math.max(1, Math.ceil(max / (4 * power / 2)) * power / 2);
      const axis = interval * Math.ceil(max / interval);
      const y = value => bottom - (bottom - top) * value / axis;
      const yPercent = value => bottom - (bottom - top) * value / 100;
      const axisLabel = value => new Intl.NumberFormat('de-DE', {notation: 'compact', maximumFractionDigits: 1}).format(value) +
        (isMoney ? ' ' + currency : '');

      ctx.font = '10px system-ui';
      ctx.textBaseline = 'middle';
      ctx.strokeStyle = '#dbe5ee';
      ctx.fillStyle = '#48627a';
      for (let value = 0; value <= axis; value += interval) {
        const pos = y(value);
        ctx.beginPath();
        ctx.moveTo(left, pos);
        ctx.lineTo(right, pos);
        ctx.stroke();
        ctx.textAlign = 'right';
        ctx.fillText(axisLabel(value), left - 5, pos);
      }
      if (!season) {
        ctx.textAlign = 'left';
        [0, 50, 100].forEach(value => ctx.fillText(value + ' %', right + 3, yPercent(value)));
      }
      const barWidth = Math.min(step * 0.7, 62);
      const tickEvery = Math.max(1, Math.ceil(50 / step));
      let previous = null;
      data.forEach((row, index) => {
        const x = left + step * (index + 0.5);
        ctx.fillStyle = '#2564ad';
        ctx.fillRect(x - barWidth / 2, y(row.bars), season && row.line != null ? barWidth / 2 : barWidth, bottom - y(row.bars));
        if (season && row.line != null) {
          ctx.fillStyle = '#21844f';
          ctx.fillRect(x + 1, y(row.line), barWidth / 2, bottom - y(row.line));
        }
        if (index % tickEvery === 0) {
          ctx.textAlign = 'center';
          ctx.fillStyle = '#35506e';
          ctx.fillText(row.label + (kind === 'money' ? ' ' + currency : ''), x, bottom + 13);
        }
      });
      if (!season) data.forEach((row, index) => {
        if (row.line == null) { previous = null; return; }
        const x = left + step * (index + 0.5);
        const sy = yPercent(row.line);
        ctx.strokeStyle = '#bc1735';
        ctx.lineWidth = 2;
        ctx.beginPath();
        if (previous) {
          ctx.moveTo(previous[0], previous[1]);
          ctx.lineTo(x, sy);
          ctx.stroke();
        }
        ctx.beginPath();
        ctx.arc(x, sy, 3, 0, Math.PI * 2);
        ctx.fillStyle = '#fff';
        ctx.fill();
        ctx.stroke();
        previous = [x, sy];
      });
    }

    if (window.ResizeObserver) new ResizeObserver(draw).observe(canvas);
    else window.addEventListener('resize', draw);
    draw();
    const inspect = event => {
      const row = data[Math.floor((event.clientX - canvas.getBoundingClientRect().left - left) / step)];
      if (!row) return;
      info.textContent = (row.detail || row.label) + ' · ' + format(row.bars, 0, isMoney ? currency : '') +
        (row.line == null ? '' : ' · ' + format(row.line, season ? 0 : 1, season ? currency : '%'));
    };
    canvas.addEventListener('pointermove', inspect);
    canvas.addEventListener('click', inspect);
  });

  root.querySelectorAll('[data-donut]').forEach(canvas => {
    const data = JSON.parse(canvas.dataset.donut);
    const sum = data.reduce((value, row) => value + row.revenue, 0);
    const ctx = canvas.getContext('2d');
    const radius = canvas.width / 2;
    const colors = ['#2866ac', '#2e8c66', '#855eaf', '#ba4e2f', '#167689', '#a16b22'];
    let start = -Math.PI / 2;
    data.forEach((row, index) => {
      const end = start + Math.PI * 2 * row.revenue / sum;
      ctx.strokeStyle = colors[index];
      ctx.lineWidth = radius * 0.42;
      ctx.beginPath();
      ctx.arc(radius, radius, radius * 0.71, start, end);
      ctx.stroke();
      const item = canvas.parentElement.querySelectorAll('dt')[index];
      item.style.borderInlineStart = '6px solid ' + colors[index];
      item.style.paddingInlineStart = '6px';
      start = end;
    });
  });
})();

(() => {
    const root = document.querySelector('.tk');
    if (!root) return;
    const count = new Intl.NumberFormat('de-DE');
    const currency = root.dataset.currency;
    const money = value => count.format(value) + ' ' + currency;
    root.querySelectorAll('[data-pass-option]').forEach(card => {
        const quota = card.querySelector('[data-quota]');
        const meter = card.querySelector('progress');
        const share = card.querySelector('[data-quota-share]');
        const price = card.querySelector('[data-pass-price]');
        const refresh = () => {
            const chosen = Math.max(0, Math.min(Number(quota.max), Number(quota.value) || 0));
            meter.value = chosen;
            share.textContent = count.format(Math.round(100 * chosen / Number(quota.dataset.pool))) + ' %';
        };
        quota.addEventListener('input', refresh);
        card.querySelector('[data-use-pass-price]').addEventListener('click', () => {
            price.value = card.dataset.recommended;
        });
        refresh();
    });
    root.querySelectorAll('[data-pass-calculator]').forEach(panel => {
        const field = name => {
            const input = panel.querySelector('[name="' + name + '"]');
            return Math.max(Number(input.min), Math.min(Number(input.max), Number(input.value) || 0));
        };
        const refresh = () => {
            const sold = Math.floor(field('quota') * field('fill') / 100);
            const full = field('daily') * field('matches');
            const price = Math.round(full * (1 - field('discount') / 100));
            const result = {price:money(price),sold:count.format(sold),income:money(sold * price),
                retail:money(sold * full),difference:money(sold * (full - price))};
            Object.entries(result).forEach(([key,value]) => {
                panel.querySelector('[data-calc="' + key + '"]').textContent = value;
            });
        };
        panel.addEventListener('input', refresh);
        refresh();
    });
})();