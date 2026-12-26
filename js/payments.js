/**
 * Stripe links. The header has no Pay button (Rick, 2026-12-26); visitors see
 * "Make an account" there. The curriculum page's purple "Get lessons" buttons
 * go straight to the course checkout. Links come from data/payments.json
 * (JSON is served uncached, so edits there show up right away). Payment
 * happens on Stripe's hosted page, so no card data touches this site.
 */
export async function renderPayments() {
  showBooking();
  const member = document.documentElement.dataset.member === '1';
  if (member) document.querySelectorAll('[data-account]').forEach((a) => { a.textContent = 'My account'; });
  try {
    const res = await fetch(new URL('../data/payments.json', import.meta.url), { cache: 'no-cache' });
    if (!res.ok) return;
    const settings = await res.json();
    const link = (settings.paymentLink || '').trim();
    // "Get the full course" buttons use the fixed-price course checkout
    // (courseLink), falling back to the general payment link. Visitors make an
    // account first (the link in the page), then buy from their account.
    const course = (settings.courseLink || '').trim();
    const courseHref = /^https:\/\//.test(course) ? course : link;
    // Curriculum page "Get lessons" buttons go straight to the course checkout.
    if (/^https:\/\//.test(courseHref)) {
      document.querySelectorAll('[data-lessons]').forEach((a) => { a.href = courseHref; });
    }
    if (member && /^https:\/\//.test(courseHref)) {
      document.querySelectorAll('[data-pay]').forEach((a) => {
        a.href = courseHref;
        a.target = '_blank';
        a.rel = 'noopener';
      });
    }
  } catch {
    // Keep the links that are already in the page.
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
