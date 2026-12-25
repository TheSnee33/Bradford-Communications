// Create-account, sign-in and two-step screens.
import { initChrome } from './ui.js?v=20261220m';
import qrcode from './vendor/qrcode.js?v=204';
import { renderPayments } from './payments.js?v=20261225b';

initChrome();
renderPayments();

// The QR code is drawn here in the browser, so the secret never goes to another site.
document.querySelectorAll('[data-qr]').forEach((el) => {
  const qr = qrcode(0, 'M');
  qr.addData(el.dataset.qr);
  qr.make();
  el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true, alt: 'QR code for your authenticator app' });
});

document.querySelectorAll('[data-show]').forEach((b) => b.addEventListener('click', () => {
  const input = document.getElementById(b.dataset.show);
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  b.textContent = show ? 'Hide' : 'Show';
  b.setAttribute('aria-pressed', String(show));
}));

const codes = () => [...document.querySelectorAll('#codes code')].map((c) => c.textContent).join('\n');
document.querySelector('[data-copy]')?.addEventListener('click', async (e) => {
  await navigator.clipboard.writeText(codes());
  e.target.textContent = 'Copied';
});
document.querySelector('[data-save]')?.addEventListener('click', () => {
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([`Bradford Communications backup codes\n\n${codes()}\n`], { type: 'text/plain' }));
  a.download = 'bradford-backup-codes.txt';
  a.click();
});
const saved = document.getElementById('saved');
if (saved) {
  const go = document.getElementById('onward');
  const sync = () => { go.setAttribute('aria-disabled', String(!saved.checked)); };
  saved.addEventListener('change', sync);
  go.addEventListener('click', (e) => { if (!saved.checked) { e.preventDefault(); saved.focus(); } });
  sync();
}
