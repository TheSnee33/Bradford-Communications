/**
 * "Pay online" section: renders the Stripe items from SITE_CONFIG.stripe.
 * Payments are handled entirely on Stripe's hosted pages (Payment Links) or
 * Stripe's Buy Button, so no card data ever touches this site or server.
 */
import { SITE_CONFIG } from './config.js';
import { esc } from './ui.js';

const BUY_BUTTON_SRC = 'https://js.stripe.com/v3/buy-button.js';

export function renderPayments() {
  const grid = document.getElementById('payment-grid');
  if (!grid) return;
  const { publishableKey = '', items = [] } = SITE_CONFIG.stripe || {};
  const key = publishableKey.trim();

  if (key.startsWith('sk_') || key.startsWith('rk_')) {
    console.error('SITE_CONFIG.stripe.publishableKey holds a SECRET key. Remove it now and use the pk_ key.');
  }
  const keyOk = /^pk_(live|test)_/.test(key);
  let needsBuyButton = false;

  grid.innerHTML = items.map((item) => {
    const link = (item.paymentLink || '').trim();
    const btnId = (item.buyButtonId || '').trim();
    let action;
    if (btnId && keyOk) {
      needsBuyButton = true;
      action = `<stripe-buy-button buy-button-id="${esc(btnId)}" publishable-key="${esc(key)}"></stripe-buy-button>`;
    } else if (/^https:\/\//.test(link)) {
      action = `<a class="btn btn-primary" href="${esc(link)}" target="_blank" rel="noopener">Pay now</a>`;
    } else {
      action = '<button class="btn btn-disabled" type="button" disabled>Coming soon</button>';
    }
    return `
      <article class="card pay-card">
        <h3>${esc(item.title)}</h3>
        ${item.price ? `<div class="price">${esc(item.price)}</div>` : ''}
        <p>${esc(item.description)}</p>
        <div class="pay-action">${action}</div>
      </article>`;
  }).join('');

  if (needsBuyButton && !document.querySelector(`script[src="${BUY_BUTTON_SRC}"]`)) {
    const s = document.createElement('script');
    s.src = BUY_BUTTON_SRC;
    s.async = true;
    document.head.appendChild(s);
  }
}
