(() => {
    const menu = document.querySelector('.pw-menu');
    const nav = document.querySelector('.pw-nav');
    menu?.addEventListener('click', () => {
        menu.setAttribute('aria-expanded', String(nav.classList.toggle('pw-open')));
    });

    const dialog = document.querySelector('#pw-login');
    if (dialog?.showModal) {
        document.querySelectorAll('[data-login]').forEach((link) => {
            link.addEventListener('click', (event) => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-dialog-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                const bounds = dialog.getBoundingClientRect();
                if (event.clientX < bounds.left || event.clientX > bounds.right
                    || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
            }
        });
    }

    document.querySelectorAll('[data-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.password);
            const display = input.type === 'password';
            input.type = display ? 'text' : 'password';
            button.textContent = display ? 'Verbergen' : 'Anzeigen';
            button.setAttribute('aria-pressed', String(display));
        });
    });

    document.querySelectorAll('[data-share-url]').forEach((button) => {
        button.addEventListener('click',async () => {
            const url = new URL(button.dataset.shareUrl,location.href).href;
            try {
                if (navigator.share) await navigator.share({title:document.title,url});
                else {
                    await navigator.clipboard.writeText(url);
                    document.querySelector('[data-share-status]').textContent = 'Link kopiert.';
                }
            } catch (error) {
                if (error.name!=='AbortError') document.querySelector('[data-share-status]').textContent = url;
            }
        });
    });

    document.querySelectorAll('.pw-carousel').forEach((carousel) => {
        const track = carousel.querySelector('.pw-carousel-track');
        const previous = carousel.querySelector('[data-carousel="-1"]');
        const next = carousel.querySelector('[data-carousel="1"]');
        const sync = () => {
            previous.disabled = track.scrollLeft < 2;
            next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
        };
        const scroll = (direction) => track.scrollBy({
            left: direction * track.clientWidth,
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
        });
        const panel = carousel.closest('.pw-home-clubs');
        const buttons = [...panel.querySelectorAll('[data-club-filter]')];
        const cards = [...track.querySelectorAll('[data-domestic]')];
        if (new Set(cards.map((card) => card.dataset.domestic)).size > 1) {
            panel.querySelector('.pw-carousel-filters').hidden = false;
            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    const filter = button.dataset.clubFilter;
                    buttons.forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
                    cards.forEach((card) => { card.hidden = filter !== 'all' && card.dataset.domestic !== filter; });
                    panel.querySelector('[data-carousel-empty]').hidden = cards.some((card) => !card.hidden);
                    track.scrollLeft = 0;
                    sync();
                });
            });
        }
        previous.addEventListener('click', () => scroll(-1));
        next.addEventListener('click', () => scroll(1));
        track.addEventListener('scroll', sync, {passive: true});
        if (window.ResizeObserver) new ResizeObserver(sync).observe(track);
        sync();
    });
})();


document.querySelectorAll('[data-feature-center]').forEach((center) => {
    const dialogs = new Map(Array.from(center.querySelectorAll('[data-feature-dialog]'),
        (dialog) => [dialog.dataset.featureDialog, dialog]));
    let active;
    let lastLink;
    const sync = () => {
        const requested = dialogs.get(window.location.hash.slice(1));
        if (active && active !== requested) {
            active.close();
            active = undefined;
            document.documentElement.classList.remove('pw-feature-locked');
            if (lastLink && lastLink.offsetWidth) lastLink.focus({ preventScroll: true });
        }
        if (requested && !requested.open) {
            active = requested;
            requested.showModal();
            document.documentElement.classList.add('pw-feature-locked');
        }
    };
    const close = () => {
        if (history.state?.publicFeature) history.back();
        else {
            const url = new URL(window.location.href);
            url.hash = '';
            history.replaceState(history.state, '', url);
            sync();
        }
    };
    center.querySelectorAll('[data-feature-open]').forEach((link) => link.addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !dialogs.has(link.hash.slice(1))) return;
        event.preventDefault();
        lastLink = link;
        history.pushState({ publicFeature: true }, '', link.hash);
        sync();
    }));
    for (const dialog of dialogs.values()) {
        dialog.querySelector('[data-feature-close]').addEventListener('click', close);
        dialog.addEventListener('cancel', (event) => { event.preventDefault(); close(); });
    }
    window.addEventListener('popstate', sync);
    window.addEventListener('hashchange', sync);
    sync();
});
