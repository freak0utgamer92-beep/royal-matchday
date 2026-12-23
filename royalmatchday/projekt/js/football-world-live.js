(() => {
    const feed = document.getElementById('fw-live-feed');
    if (!feed || !window.fetch) return;

    async function refreshLiveFeed() {
        if (document.hidden || feed.contains(document.activeElement)) return;
        try {
            const response = await fetch(window.location.href, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) return;
            const update = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById(feed.id);
            if (update && update.innerHTML !== feed.innerHTML && !feed.contains(document.activeElement)) {
                feed.replaceChildren(...Array.from(update.childNodes));
            }
        } catch {
            // The refresh link stays available if automatic updates fail.
        }
    }

    window.setInterval(refreshLiveFeed, 60000);
})();
