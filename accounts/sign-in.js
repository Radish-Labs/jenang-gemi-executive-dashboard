// The sign-in pages: the eye in each password field, and one try for one press.
const OPEN = 'M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z';
const SHUT = 'M4 4l16 16M9.9 5.7A9.8 9.8 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-3 3.8M6.3 7.3C3.8 9 2.5 12 2.5 12s3.5 6.5 9.5 6.5a9.5 9.5 0 0 0 4.4-1.1M10 10a2.5 2.5 0 0 0 3.6 3.5';
document.querySelectorAll('[data-ac-eye]').forEach((eye) => eye.addEventListener('click', () => {
  const field = document.getElementById(eye.dataset.acEye);
  const show = field.type === 'password';
  field.type = show ? 'text' : 'password';
  eye.setAttribute('aria-pressed', String(show));
  eye.setAttribute('aria-label', show ? 'Hide what I typed' : 'Show what I typed');
  eye.querySelector('path').setAttribute('d', show ? SHUT : OPEN);
  field.focus();
}));

// One press is enough. A second one would only count as a second try.
document.querySelectorAll('form').forEach((form) => form.addEventListener('submit', () => {
  // The browser saves what stands in a password field, also when somebody had a look at it.
  form.querySelectorAll('[data-ac-eye]').forEach((eye) => { document.getElementById(eye.dataset.acEye).type = 'password'; });
  const button = form.querySelector('[type="submit"]');
  setTimeout(() => { button.disabled = true; button.classList.add('is-loading'); }, 0);
}));
addEventListener('pageshow', () => document.querySelectorAll('form [type="submit"]').forEach((button) => { button.disabled = false; button.classList.remove('is-loading'); }));
