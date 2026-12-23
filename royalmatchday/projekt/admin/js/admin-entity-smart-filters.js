(() => {
    const form = document.forms.frmSearch;
    const nation = form?.elements.sf_nation;
    if (!nation) return;
    const league = form.elements.sf_league;
    const club = form.elements.sf_club;
    const search = form.elements.sf_club_search;
    const leagueOptions = [...league.options];
    const clubOptions = [...club.options];

    function restrict(select, options, allowed) {
        const previous = select.value;
        const matching = options.filter(option => option.value === '' || allowed(option));
        select.replaceChildren(...matching);
        select.value = matching.some(option => option.value === previous) ? previous : '';
    }

    function update() {
        restrict(league, leagueOptions, option => !nation.value || !option.dataset.nation || option.dataset.nation === nation.value);
        const name = search.value.trim().toLocaleLowerCase('de');
        restrict(club, clubOptions, option =>
            (!nation.value || option.dataset.nation === nation.value)
            && (!league.value || option.dataset.league === league.value)
            && (!name || option.value === club.value || option.textContent.toLocaleLowerCase('de').includes(name)));
    }

    nation.addEventListener('change', update);
    league.addEventListener('change', update);
    search.addEventListener('input', update);
    form.addEventListener('rmd:restore-filter-options', () => {
        league.replaceChildren(...leagueOptions);
        club.replaceChildren(...clubOptions);
        search.value = '';
    });
    update();
})();
