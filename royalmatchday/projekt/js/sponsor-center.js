(() => {
    const currency = new Intl.NumberFormat('de-DE', {
        style: 'currency', currency: 'EUR', maximumFractionDigits: 0
    });
    document.querySelectorAll('.sp2-counter input[data-amount]').forEach(input => {
        const output = input.previousElementSibling.querySelector('output');
        const update = () => {
            const amount = Number(input.dataset.amount) * (1 + Number(input.value) / 100);
            const step = amount >= 10000000 ? 100000 : amount >= 1000000 ? 10000 : amount >= 100000 ? 1000 : 100;
            output.value = currency.format(Math.round(amount / step) * step);
        };
        input.addEventListener('input', update);
        update();
    });
})();

