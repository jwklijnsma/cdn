// CDN Control: the few things the pages need script for. No framework, no inline script (CSP).
document.addEventListener('submit', (event) => {
  const message = event.target.dataset.confirm;
  if (message && !window.confirm(message)) event.preventDefault();
});

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-copy]');
  if (!button) return;
  const source = document.getElementById(button.dataset.copy);
  if (!source) return;
  navigator.clipboard.writeText(source.textContent.trim()).then(() => {
    const label = button.textContent;
    button.textContent = 'Copied';
    setTimeout(() => { button.textContent = label; }, 1500);
  });
});

// DNS record forms: only address records can be proxied, only MX and SRV have a priority.
function syncRecordForm(form) {
  const type = form.querySelector('[name=type]');
  if (!type) return;
  const proxied = form.querySelector('[data-for-proxy]');
  const priority = form.querySelector('[data-for-priority]');
  if (proxied) proxied.classList.toggle('hidden', !['A', 'AAAA', 'CNAME'].includes(type.value));
  if (priority) priority.classList.toggle('hidden', !['MX', 'SRV'].includes(type.value));
}
document.querySelectorAll('form[data-record]').forEach((form) => {
  syncRecordForm(form);
  form.addEventListener('change', () => syncRecordForm(form));
});

// "Edit" opens the form row below a table row.
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-toggle]');
  if (!button) return;
  const target = document.getElementById(button.dataset.toggle);
  if (target) target.classList.toggle('hidden');
});
