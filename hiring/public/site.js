const form = document.getElementById('apply');
if (form && form.tagName === 'FORM') {
  const button = form.querySelector('button');
  const label = button.textContent;
  form.addEventListener('submit', () => { button.disabled = true; button.textContent = form.dataset.sending; });
  // Coming back with the browser's Back button restores a disabled button.
  addEventListener('pageshow', () => { button.disabled = false; button.textContent = label; });
  form.querySelector('[aria-invalid]')?.focus();
}
