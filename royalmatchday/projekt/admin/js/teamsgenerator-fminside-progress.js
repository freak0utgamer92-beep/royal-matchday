(() => {
    const form = document.querySelector('[data-fm-profile-progress]');
    if (!form) return;
    let submitted = false;
    const advance = () => {
        if (submitted || form.closest('[hidden]')) return;
        submitted = true;
        form.requestSubmit();
    };
    const panel = form.closest('[data-teamsgenerator-panel]');
    if (panel) new MutationObserver(advance).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
    window.setTimeout(advance, 350);
})();
