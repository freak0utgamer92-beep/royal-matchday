(function () {
    'use strict';

    document.querySelectorAll('canvas[data-evolution-chart]').forEach((canvas) => {
        const points = JSON.parse(canvas.dataset.evolutionChart);
        const chart = canvas.getContext('2d');
        if (!chart || points.length < 2) return;

        const values = points.map((point) => Number(point.value));
        const floor = Math.max(0, Math.floor(Math.min(...values) - 1));
        const ceiling = Math.min(101, Math.ceil(Math.max(...values) + 1));
        const left = 44;
        const right = canvas.width - 22;
        const top = 16;
        const bottom = canvas.height - 32;
        const x = (index) => left + index * (right - left) / (values.length - 1);
        const y = (value) => bottom - (value - floor) * (bottom - top) / (ceiling - floor);
        const format = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

        chart.clearRect(0, 0, canvas.width, canvas.height);
        chart.font = '13px system-ui, sans-serif';
        chart.fillStyle = '#1C2B45';
        chart.strokeStyle = '#D5E0EB';
        for (const value of [floor, (floor + ceiling) / 2, ceiling]) {
            chart.fillText(format.format(value), 1, y(value) + 5);
            chart.beginPath();
            chart.moveTo(left, y(value));
            chart.lineTo(right, y(value));
            chart.stroke();
        }
        chart.fillText(points[0].label, left, bottom + 22);
        chart.textAlign = 'right';
        chart.fillText(points[points.length - 1].label, right, bottom + 22);
        chart.lineWidth = 2.5;
        chart.strokeStyle = '#C8102E';
        chart.beginPath();
        values.forEach((value, index) => {
            if (index === 0) chart.moveTo(x(index), y(value));
            else chart.lineTo(x(index), y(value));
        });
        chart.stroke();
        chart.fillStyle = '#C8102E';
        values.forEach((value, index) => {
            chart.beginPath();
            chart.arc(x(index), y(value), 3, 0, Math.PI * 2);
            chart.fill();
        });
    });
})();
