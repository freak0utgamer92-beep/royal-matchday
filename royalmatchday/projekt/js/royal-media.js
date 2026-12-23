document.querySelectorAll('.mc-pref-form').forEach((form) => {
  form.addEventListener('submit', () => {
    form.querySelectorAll('[data-rm-preference-options]').forEach((group) => {
      group.querySelector('input[type="hidden"]').value = Array.from(
        group.querySelectorAll('input[type="checkbox"]:checked'),
        (input) => input.value
      ).join(',');
    });
  });
});
