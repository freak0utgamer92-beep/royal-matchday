(() => {
	const root = document.querySelector('.fc');
	if (!root) return;

	const currency = root.dataset.currency;
	const format = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
	const compact = new Intl.NumberFormat('de-DE', { notation: 'compact', maximumFractionDigits: 1 });
	const money = value => format.format(value) + ' ' + currency;
	const colors = ['#1474d4', '#e79b13', '#794dd8', '#269253', '#bc3759', '#4d657e'];
	const header = document.querySelector('.wst-home-topbar');
	if (header) {
		const update = () => {
			const fixed = ['sticky', 'fixed'].includes(getComputedStyle(header).position);
			root.style.setProperty('--fc-nav-height', (fixed ? header.offsetHeight : 0) + 'px');
		};
		new ResizeObserver(update).observe(header);
		update();
	}

	root.querySelectorAll('[data-submit-change]').forEach(input => {
		input.addEventListener('change', () => input.form.requestSubmit());
	});
	const rail = root.querySelector('.fc-tabs');
	const active = rail.querySelector('[aria-current]');
	if (active && rail.scrollWidth > rail.clientWidth) rail.scrollLeft = active.offsetLeft - rail.offsetLeft - 12;

	root.querySelectorAll('[data-confirm]').forEach(form => {
		form.addEventListener('submit', event => {
			if (!window.confirm(form.dataset.confirm)) event.preventDefault();
		});
	});

	const planner = root.querySelector('[data-planner]');
	if (planner) {
		const value = key => {
			const input = planner.querySelector('[data-plan="' + key + '"]');
			return input.validity.valid ? (input.valueAsNumber || 0) : 0;
		};
		const calculate = () => {
			const delta = value('revenue') - value('fee') - value('salary') - value('bonus');
			planner.querySelector('[data-plan-delta]').textContent = money(delta);
			planner.querySelector('[data-plan-result]').textContent = money(Number(planner.dataset.baseline) + delta);
		};
		planner.addEventListener('input', calculate);
		calculate();
	}

	const clauses = root.querySelector('[data-clauses]');
	if (clauses) {
		const controls = [...clauses.querySelectorAll('[data-clause-filter]')];
		const cards = [...clauses.querySelectorAll('.fc-clause')];
		clauses.addEventListener('input', () => {
			let visible = 0;
			cards.forEach(card => {
				card.hidden = controls.some(control => {
					const key = control.dataset.clauseFilter;
					const value = control.value.trim();
					if (!value) return false;
					return key === 'player'
						? !card.dataset.player.toLocaleLowerCase('de').includes(value.toLocaleLowerCase('de'))
						: card.dataset[key] !== value;
				});
				if (!card.hidden) visible += 1;
			});
			clauses.querySelector('[data-no-clauses]').hidden = visible > 0;
		});
	}

	const credit = root.querySelector('[data-credit]');
	if (credit) {
		const bank = credit.elements.bank_id;
		const amount = credit.elements.amount;
		const duration = credit.elements.duration_seasons;
		const conditions = credit.querySelector('[data-credit-conditions]');
		const result = credit.querySelector('[data-credit-result]');
		const summary = () => {
			const offer = bank.selectedOptions[0];
			const maximum = Number(offer.dataset.max) || 1000000000;
			const min = Number(offer.dataset.minYears) || 1;
			const max = Number(offer.dataset.maxYears) || 5;
			const rate = Number(offer.dataset.interest) || 0;
			credit.elements.quoted_interest.value = bank.value ? rate.toFixed(2) : '';
			amount.max = String(Math.min(maximum, 1000000000));
			[...duration.options].forEach(option => {
				option.disabled = Number(option.value) < min || Number(option.value) > max;
			});
			if (duration.selectedOptions[0]?.disabled) duration.value = String(min);
			const principal = amount.valueAsNumber || 0;
			const total = Math.max(principal, Math.round(principal * (1 + rate / 100)));
			conditions.textContent = bank.value
				? offer.textContent.trim() + ' · bis ' + money(Number(amount.max)) + ' · ' + rate.toLocaleString('de-DE') + ' % · ' + min + '–' + max + ' Saisons'
				: 'Wähle eine Bank und gib den gewünschten Betrag ein.';
			result.textContent = bank.value && principal > 0
				? 'Fällige Rückzahlung ' + money(total) + ' · davon Zinsen ' + money(total - principal)
				: '';
			return 'Kredit über ' + money(principal) + ' für ' + duration.value + ' Saison(en) aufnehmen? ' + result.textContent;
		};
		credit.addEventListener('input', summary);
		credit.addEventListener('submit', event => {
			if (!credit.reportValidity() || !window.confirm(summary())) event.preventDefault();
		});
		summary();
	}

	function canvasContext(canvas) {
		const width = canvas.clientWidth;
		const height = canvas.clientHeight;
		const ratio = window.devicePixelRatio || 1;
		canvas.width = Math.round(width * ratio);
		canvas.height = Math.round(height * ratio);
		const ctx = canvas.getContext('2d');
		ctx.scale(ratio, ratio);
		return {ctx, width, height};
	}

	root.querySelectorAll('[data-donut]').forEach(canvas => {
		const items = Object.values(JSON.parse(canvas.dataset.donut));
		const total = items.reduce((sum, item) => sum + item.amount, 0);
		const {ctx, width, height} = canvasContext(canvas);
		ctx.lineWidth = 13;
		let start = -Math.PI / 2;
		items.forEach((item, index) => {
			const end = start + 2 * Math.PI * item.amount / total;
			if (end > start) {
				ctx.beginPath();
				ctx.strokeStyle = colors[index % colors.length];
				ctx.arc(width / 2, height / 2, Math.min(width, height) / 2 - 8, start, end);
				ctx.stroke();
			}
			start = end;
		});
		ctx.font = '700 12px system-ui';
		ctx.fillStyle = '#0b1730';
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';
		ctx.fillText(compact.format(total) + ' ' + currency, width / 2, height / 2);
	});

		const projection = root.querySelector('[data-projection]');
	if (projection) {
		const series = Object.values(JSON.parse(projection.dataset.projection));
		const dateFormat = new Intl.DateTimeFormat('de-DE', {day:'2-digit', month:'2-digit'});
		new ResizeObserver(() => {
			const {ctx, width, height} = canvasContext(projection);
			const points = series.flat();
			const values = points.map(point => point.balance);
			const dates = points.map(point => point.date);
			const from = Math.min(...dates);
			const to = Math.max(...dates);
			const low = Math.min(...values);
			const high = Math.max(low + 1, ...values);
			ctx.font = '11px system-ui';
			const ticks = [...new Set([low, (low + high) / 2, Math.max(...values)])];
			const left = 14 + Math.max(...ticks.map(value => ctx.measureText(compact.format(value) + ' ' + currency).width));
			const right = width - 28;
			const x = date => left + ((date - from) / Math.max(1, to - from)) * (right - left);
			const y = value => 13 + ((high - value) / (high - low)) * (height - 40);
			ctx.textBaseline = 'middle';
			ctx.textAlign = 'right';
			for (const value of ticks) {
				const line = y(value);
				ctx.fillStyle = '#425875';
				ctx.fillText(compact.format(value) + ' ' + currency, left - 5, line);
				ctx.strokeStyle = '#d5e3f1';
				ctx.beginPath();
				ctx.moveTo(left, line);
				ctx.lineTo(right, line);
				ctx.stroke();
			}
			ctx.textAlign = 'center';
			for (const date of [from, to]) ctx.fillText(dateFormat.format(date * 1000), x(date), height - 10);
			series.forEach((rows, index) => {
				ctx.strokeStyle = ['#13763d','#1369bf','#b80f2b'][index];
				ctx.lineWidth = 2;
				ctx.beginPath();
				rows.forEach((point, i) => {
					if (i === 0) ctx.moveTo(x(point.date), y(point.balance));
					else ctx.lineTo(x(point.date), y(point.balance));
				});
				ctx.stroke();
				ctx.fillStyle = ctx.strokeStyle;
				for (const point of rows) {
					ctx.beginPath();
					ctx.arc(x(point.date), y(point.balance), 3, 0, Math.PI * 2);
					ctx.fill();
				}
			});
		}).observe(projection);
	}


	const chart = root.querySelector('[data-chart]');
	if (!chart) return;
	const rows = JSON.parse(chart.dataset.chart);
	const balances = rows.map(row => row.balance).filter(value => value !== null);
	const barMax = Math.max(1, ...rows.map(row => Math.max(row.income, row.expense)));
	const balanceMax = Math.max(1, ...balances);
	const balanceMin = Math.min(0, ...balances);
	let positions = [];
	const render = () => {
		const {ctx, width, height} = canvasContext(chart);
		const axis = value => Math.abs(value) >= 1000 && Math.abs(value) < 1000000
			? format.format(value / 1000) + ' Tsd. ' + currency : compact.format(value) + ' ' + currency;
		ctx.font = '10px system-ui';
		const pad = (min, max) => 9 + Math.max(...[0, 0.25, 0.5, 0.75, 1].map(tick => ctx.measureText(axis(min + tick * (max - min))).width));
		const left = pad(0, barMax);
		const right = width - (balances.length ? pad(balanceMin, balanceMax) : 8);
		const top = 9;
		const bottom = height - 23;
		const heightOf = bottom - top;
		const step = (right - left) / rows.length;
		const y = value => bottom - value / barMax * heightOf;
		const yBalance = value => bottom - (value - balanceMin) / (balanceMax - balanceMin) * heightOf;
		ctx.font = '10px system-ui';
		ctx.textBaseline = 'middle';
		for (let tick = 0; tick <= 4; tick += 1) {
			const fraction = tick / 4;
			const line = bottom - fraction * heightOf;
			ctx.strokeStyle = '#d5e3f1';
			ctx.beginPath();
			ctx.moveTo(left, line);
			ctx.lineTo(right, line);
			ctx.stroke();
			ctx.fillStyle = '#425875';
			ctx.textAlign = 'right';
			ctx.fillText(axis(barMax * fraction), left - 4, line);
			if (balances.length) {
				ctx.textAlign = 'left';
				ctx.fillStyle = '#1369bf';
				ctx.fillText(axis(balanceMin + (balanceMax - balanceMin) * fraction), right + 4, line);
			}
		}
		const bar = Math.min(15, step * 0.34);
		positions = rows.map((row, index) => {
			const x = left + step * (index + 0.5);
			ctx.fillStyle = '#218e4f';
			ctx.fillRect(x - bar - 1, y(row.income), bar, bottom - y(row.income));
			ctx.fillStyle = '#d43851';
			ctx.fillRect(x + 1, y(row.expense), bar, bottom - y(row.expense));
			if (index % Math.max(1, Math.ceil(41 / step)) === 0) {
				ctx.fillStyle = '#425875';
				ctx.textAlign = 'center';
				ctx.fillText(row.label, x, height - 9);
			}
			return {x, row, step};
		});
		if (balances.length) {
			ctx.beginPath();
			ctx.strokeStyle = '#1369bf';
			ctx.lineWidth = 2.5;
			positions.forEach(({x, row}, index) => {
				if (index === 0) ctx.moveTo(x, yBalance(row.balance));
				else ctx.lineTo(x, yBalance(row.balance));
			});
			ctx.stroke();
			for (const {x, row} of positions) {
				ctx.beginPath();
				ctx.fillStyle = '#fff';
				ctx.arc(x, yBalance(row.balance), 2.5, 0, Math.PI * 2);
				ctx.fill();
				ctx.stroke();
			}
		}
	};
	new ResizeObserver(render).observe(chart);
	chart.addEventListener('pointermove', event => {
		const match = positions.find(({x, step}) => Math.abs(event.offsetX - x) <= step / 2);
		if (!match) {
			chart.removeAttribute('title');
			return;
		}
		const row = match.row;
		chart.title = row.label + ' · Einnahmen ' + money(row.income) + ' · Ausgaben ' + money(row.expense)
			+ (row.balance === null ? '' : ' · Kontostand ' + money(row.balance));
	});
})();

