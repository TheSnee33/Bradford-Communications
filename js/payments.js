/**
 * Header button. Visitors see "Make an account"; signed-in customers see "Pay"
 * (the bc_member cookie only picks the button, it grants nothing). The Pay
 * button's Stripe Payment Link comes from data/payments.json
 * (JSON is served uncached, so edits there show up right away). Payment
 * happens on Stripe's hosted page, so no card data touches this site.
 */
export async function renderPayments() {
  showBooking();
  const member = document.documentElement.dataset.member === '1';
  if (member) document.querySelectorAll('[data-account]').forEach((a) => { a.textContent = 'My account'; });
  const btn = document.getElementById('pay-btn');
  if (!btn) return;
  const label = btn.querySelector('span');
  btn.addEventListener('click', (e) => {
    if (btn.getAttribute('aria-disabled') === 'true') e.preventDefault();
  });
  try {
    const res = await fetch(new URL('../data/payments.json', import.meta.url), { cache: 'no-cache' });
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
    // "Get the full course" buttons use the fixed-price course checkout
    // (courseLink), falling back to the general payment link. Visitors make an
    // account first (the link in the page), then buy from their account.
    const course = (settings.courseLink || '').trim();
    const courseHref = /^https:\/\//.test(course) ? course : link;
    if (member && /^https:\/\//.test(courseHref)) {
      document.querySelectorAll('[data-pay]').forEach((a) => {
        a.href = courseHref;
        a.target = '_blank';
        a.rel = 'noopener';
      });
    }
  } catch {
    // Leave the button in its "coming soon" state.
  }
}

/** Shows the "Book an intro session" buttons while Rick has bookings open. */
async function showBooking() {
  try {
    const res = await fetch(new URL('../data/booking.json', import.meta.url), { cache: 'no-cache' });
    const open = res.ok && (await res.json()).open;
    document.querySelectorAll('[data-book]').forEach((a) => { a.hidden = !open; });
  } catch {
    // Leave the buttons hidden.
  }
}
