(() => {
    const button = document.getElementById('roadmap-copy');
    const textarea = document.getElementById('roadmap-copy-text');
    const status = document.getElementById('roadmap-copy-status');
    if (!button || !textarea || !status) return;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(textarea.value);
            status.textContent = 'Öffentliche Roadmap kopiert.';
        } catch {
            textarea.focus();
            textarea.select();
            status.textContent = 'Der Text ist markiert. Drücke Strg+C zum Kopieren.';
        }
    });
})();
