// Booking page: month calendar and time buttons, shown in the visitor's time zone.
import { initChrome } from './ui.js?v=20261220m';
import { renderPayments } from './payments.js?v=20261225b';

initChrome();
renderPayments();
document.querySelectorAll('[data-local]').forEach((el) => {
  el.textContent = new Date(el.dataset.local * 1000).toLocaleString([], {
    weekday: 'long', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short',
  });
});

const picker = document.getElementById('picker');
const slots = picker ? JSON.parse(picker.dataset.slots) : [];
if (slots.length) start();

function start() {
  const key = (d) => `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
  const days = new Map();
  slots.forEach((s) => {
    const k = key(new Date(s * 1000));
    if (!days.has(k)) days.set(k, []);
    days.get(k).push(s);
  });
  const first = new Date(slots[0] * 1000);
  const last = new Date(slots[slots.length - 1] * 1000);
  let month = new Date(first.getFullYear(), first.getMonth(), 1);
  let day = key(first);
  let time = null;

  picker.innerHTML = `
    <div class="cal"><div class="cal-head">
      <button type="button" class="icon-btn" data-move="-1" aria-label="Previous month">‹</button>
      <strong aria-live="polite"></strong>
      <button type="button" class="icon-btn" data-move="1" aria-label="Next month">›</button></div>
      <div class="cal-grid"></div></div>
    <div class="times"><strong></strong><div class="time-list"></div>
      <small>Times are in your time zone: ${Intl.DateTimeFormat().resolvedOptions().timeZone.replace(/_/g, ' ')}</small></div>
    <input type="hidden" name="start">`;
  const input = picker.querySelector('[name=start]');

  picker.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.move) month = new Date(month.getFullYear(), month.getMonth() + Number(b.dataset.move), 1);
    if (b.dataset.day) { day = b.dataset.day; time = null; }
    if (b.dataset.time) time = b.dataset.time;
    const again = ['move', 'day', 'time'].map((n) => b.dataset[n] && `[data-${n}="${b.dataset[n]}"]`).find(Boolean);
    draw();
    picker.querySelector(again)?.focus();
  });
  document.getElementById('book-form').addEventListener('submit', (e) => {
    if (input.value) return;
    e.preventDefault();
    picker.querySelector('.times strong').textContent = 'Pick a time first';
    picker.scrollIntoView({ block: 'center' });
  });
  draw();

  function draw() {
    input.value = time || '';
    picker.querySelector('.cal-head strong').textContent = month.toLocaleDateString([], { month: 'long', year: 'numeric' });
    picker.querySelector('[data-move="-1"]').disabled = month <= first;
    picker.querySelector('[data-move="1"]').disabled = new Date(month.getFullYear(), month.getMonth() + 1, 1) > last;
    const count = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    let html = ['S', 'M', 'T', 'W', 'T', 'F', 'S'].map((d) => `<span class="dow" aria-hidden="true">${d}</span>`).join('');
    html += '<span></span>'.repeat(month.getDay());
    for (let n = 1; n <= count; n++) {
      const d = new Date(month.getFullYear(), month.getMonth(), n);
      const k = key(d);
      html += `<button type="button" data-day="${k}" ${days.has(k) ? '' : 'disabled'} aria-pressed="${k === day}"
        aria-label="${d.toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric' })}">${n}</button>`;
    }
    picker.querySelector('.cal-grid').innerHTML = html;
    const list = days.get(day);
    picker.querySelector('.times strong').textContent = new Date(list[0] * 1000).toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric' });
    picker.querySelector('.time-list').innerHTML = list.map((s) => `<button type="button" data-time="${s}" aria-pressed="${String(s) === time}">
      ${new Date(s * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}</button>`).join('');
  }
}
