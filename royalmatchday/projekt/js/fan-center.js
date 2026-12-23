(() => {
    'use strict';
    for (const crest of document.querySelectorAll('[data-fan-crest]')) {
        const hide = () => { crest.hidden = true; };
        crest.addEventListener('error', hide, {once: true});
        if (crest.complete && !crest.naturalWidth) hide();
    }
    const number = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 0});
    for (const canvas of document.querySelectorAll('.fcz-line')) {
        const data = JSON.parse(canvas.dataset.series);
        const context = canvas.getContext('2d');
        if (!context || data.length < 2) continue;

        const draw = () => {
            const width = canvas.clientWidth;
            const height = canvas.clientHeight;
            if (!width || !height) return;
            const dpr = Math.min(2, window.devicePixelRatio || 1);
            canvas.width = width * dpr;
            canvas.height = height * dpr;
            context.setTransform(dpr, 0, 0, dpr, 0, 0);
            context.font = '11px system-ui, sans-serif';
            const values = data.map(row => Number(row.value));
            const minimum = Math.min(...values);
            const maximum = Math.max(...values);
            const padding = Math.max(Math.ceil((maximum - minimum) * 0.12), 5);
            const low = Math.max(0, minimum - padding);
            const high = maximum + padding;
            const left = Math.max(43, context.measureText(number.format(high)).width + 8);
            const right = 14;
            const bottom = height - 26;
            const top = 12;
            const plotWidth = width - left - right;
            const y = value => bottom - (value - low) * (bottom - top) / (high - low);
            const x = index => left + index * plotWidth / (values.length - 1);
            context.fillStyle = '#425472';
            context.strokeStyle = '#d5e3f3';
            context.textAlign = 'right';
            for (let n = 0; n <= 4; n++) {
                const value = low + n * (high - low) / 4;
                const level = y(value);
                context.fillText(number.format(value), left - 6, level + 4);
                context.beginPath();
                context.moveTo(left, level);
                context.lineTo(width - right, level);
                context.stroke();
            }
            const line = new Path2D();
            values.forEach((value, index) => {
                if (index === 0) line.moveTo(x(index), y(value));
                else line.lineTo(x(index), y(value));
            });
            const area = new Path2D(line);
            area.lineTo(x(values.length - 1), bottom);
            area.lineTo(left, bottom);
            area.closePath();
            const fill = context.createLinearGradient(0, top, 0, bottom);
            fill.addColorStop(0, '#7ca9f3a6');
            fill.addColorStop(1, '#d7e8ff6b');
            context.fillStyle = fill;
            context.fill(area);
            context.strokeStyle = '#235fca';
            context.lineWidth = 2;
            context.stroke(line);
            context.textAlign = 'center';
            values.forEach((value, index) => {
                const cx = x(index);
                context.beginPath();
                context.arc(cx, y(value), 3.5, 0, 2 * Math.PI);
                context.fillStyle = '#fff';
                context.fill();
                context.stroke();
                if (index % Math.ceil(40 * data.length / Math.max(1,plotWidth)) === 0 || index === data.length - 1) {
                    context.fillStyle = '#263d5f';
                    const label = data[index].label.replace(/^(\d{2})(\d{2})\//, '$2/');
                    const labelX = Math.min(width - 18, cx);
                    context.fillText(label, labelX, height - 6);
                }
            });
        };
        if (typeof ResizeObserver !== 'undefined') new ResizeObserver(draw).observe(canvas);
        draw();
    }
})();

