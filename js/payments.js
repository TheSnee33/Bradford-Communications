/**
 * Header "Pay" button. Its Stripe Payment Link comes from data/payments.json
 * (JSON is served uncached, so edits there show up right away). Payment
 * happens on Stripe's hosted page, so no card data touches this site.
 */
export async function renderPayments() {
  const btn = document.getElementById('pay-btn');
  if (!btn) return;
  const label = btn.querySelector('span');
  btn.addEventListener('click', (e) => {
    if (btn.getAttribute('aria-disabled') === 'true') e.preventDefault();
  });
  try {
    const res = await fetch('data/payments.json', { cache: 'no-cache' });
    if (!res.ok) return;
    const settings = await res.json();
    if (settings.label && label) label.textContent = settings.label;
    const link = (settings.paymentLink || '').trim();
    if (/^https:\/\//.test(link)) {
      btn.href = link;
      btn.target = '_blank';
      btn.rel = 'noopener';
      btn.removeAttribute('aria-disabled');
      btn.title = 'Pay securely with Stripe';
    }
  } catch {
    // Leave the button in its "coming soon" state.
  }
}
