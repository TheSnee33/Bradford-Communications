import { getCurriculum } from './data.js?v=20261220g2';
import { initChrome, esc } from './ui.js?v=20261220g2';
import { renderPayments } from './payments.js?v=20261220g2';

initChrome();
renderPayments();
render();

/**
 * Course overview: module titles and one-line summaries grouped by part.
 * The full lessons (bodyHtml in the data) are for enrolled students and are
 * not shown on the public page.
 */
async function render() {
  const body = document.getElementById('course-body');
  try {
    const { modules } = await getCurriculum();
    const parts = new Map();
    modules.forEach((m) => {
      if (!parts.has(m.part)) parts.set(m.part, []);
      parts.get(m.part).push(m);
    });
    body.innerHTML = [...parts].map(([part, mods], i) => `
      <div class="ov-part">
        <h3><small>Part ${i + 1}</small>${esc(part)}</h3>
        <ol>
          ${mods.map((m) => `
            <li id="${esc(m.id)}">
              <span class="num">${String(m.number).padStart(2, '0')}</span>
              <div><h4>${esc(m.title)}</h4><p>${esc(shorten(m.summary || ''))}</p></div>
            </li>`).join('')}
        </ol>
      </div>`).join('');
    if (location.hash) document.getElementById(location.hash.slice(1))?.scrollIntoView();
  } catch (err) {
    console.error(err);
    body.innerHTML = '<p class="load-error">The curriculum could not be loaded right now. Please refresh the page.</p>';
  }
}

/** First sentence, capped, so the overview stays an overview. */
function shorten(text) {
  const first = text.split(/(?<=[.!?])\s/)[0];
  return first.length > 180 ? `${first.slice(0, 177).trimEnd()}…` : first;
}
