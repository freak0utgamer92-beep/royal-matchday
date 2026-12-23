const signingForm = document.querySelector('.sd-sign-form');
signingForm?.addEventListener('submit', () => {
    const button = signingForm.querySelector('button[type="submit"]');
    button.disabled = true;
    button.textContent = 'Transfer wird verarbeitet …';
});

document.querySelectorAll('.sd [data-nc-print]').forEach(button => {
    button.addEventListener('click', () => {
        const documentCard = button.closest('.tn-document');
        document.body.classList.add('tn-print-document');
        documentCard.classList.add('tn-print-selection');
        try {
            window.print();
        } finally {
            documentCard.classList.remove('tn-print-selection');
            document.body.classList.remove('tn-print-document');
        }
    });
});
