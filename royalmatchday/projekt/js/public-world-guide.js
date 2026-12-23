(() => {
    const euros = new Intl.NumberFormat('de-DE', {style: 'currency', currency: 'EUR', maximumFractionDigits: 0});
    const millions = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 3});
    const number = input => Number.isFinite(input.valueAsNumber) ? input.valueAsNumber : 0;

    for (const calculator of document.querySelectorAll('[data-world-calculator]')) {
        const data = JSON.parse(calculator.dataset.scenario);
        const fields = Object.fromEntries([...calculator.querySelectorAll('[data-field]')].map(field => [field.dataset.field, field]));
        const outputs = Object.fromEntries([...calculator.querySelectorAll('[data-output]')].map(output => [output.dataset.output, output]));
        const show = (name, value) => {
            if (outputs[name].textContent !== value) outputs[name].textContent = value;
        };

        if (calculator.dataset.worldCalculator === 'europe') {
            const update = () => {
                const competition = data[fields.competition.value];
                const matches = competition.matches;
                const wins = Math.max(0, Math.min(matches, Math.trunc(number(fields.wins))));
                const draws = Math.max(0, Math.min(matches - wins, Math.trunc(number(fields.draws))));
                fields.wins.max = matches;
                fields.draws.max = matches - wins;
                for (const [field, value] of [[fields.wins, wins], [fields.draws, draws]]) {
                    if (field.value !== '' && number(field) !== value) field.value = value;
                }

                const placement = Number(fields.placement.value);
                const direct = placement < 2;
                const eliminated = placement > 3;
                show('qualification', eliminated ? 'Ausgeschieden' : (direct ? 'Direkt ins Achtelfinale' : 'Über die Play-offs'));

                const earliestRound = eliminated ? -1 : (direct ? 1 : 0);
                const latestRound = eliminated ? -1 : 5;
                const round = Math.max(earliestRound, Math.min(latestRound, Number(fields.round.value)));
                for (const option of fields.round.options) {
                    const value = Number(option.value);
                    option.disabled = value < earliestRound || value > latestRound;
                }
                fields.round.value = round;

                const match = wins * competition.win + draws * competition.draw;
                const place = competition.places[placement];
                const rounds = competition.rounds.slice(direct ? 1 : 0, round + 1).reduce((sum, award) => sum + award, 0);
                show('losses', String(matches - wins - draws));
                show('entry', euros.format(competition.entry));
                show('match', euros.format(match));
                show('place', euros.format(place));
                show('rounds', euros.format(rounds));
                show('total', euros.format(competition.entry + match + place + rounds));
            };
            calculator.addEventListener('input', update);
            update();
        } else {
            const format = (amount, signed = false) => (signed && amount > 0 ? '+' : '') + millions.format(amount / 1000) + ' Mio. €';
            const amount = input => Math.round(Math.max(0, Math.min(Number(input.max), number(input))) * 1000);
            const update = () => {
                const net = amount(fields.revenue) - amount(fields.cost);
                show('net', format(net, true));
                show('end', format(amount(fields.opening) + net));
            };
            const reset = () => {
                const sample = data[Number(fields.club.value)];
                for (const key of ['opening', 'revenue', 'cost']) fields[key].value = sample[key] / 1000;
                update();
            };
            calculator.addEventListener('input', event => {
                if (event.target === fields.club) reset();
                else update();
            });
            calculator.querySelector('[data-reset]').addEventListener('click', reset);
            reset();
        }
    }
})();
