// Owner-only full course view (unlisted page).
import { getCurriculum } from './data.js?v=20261220i2';
import { initChrome, esc } from './ui.js?v=20261220i2';

initChrome();
render();

async function render() {
  const nav = document.getElementById('course-nav');
  const body = document.getElementById('course-body');
  try {
    const { modules } = await getCurriculum();

    // Sidebar grouped by part.
    let lastPart = null;
    let partNo = 0;
    let navHtml = '';
    modules.forEach((m) => {
      if (m.part !== lastPart) {
        if (lastPart !== null) navHtml += '</ol>';
        partNo += 1;
        navHtml += `<h2>Part ${partNo}: ${esc(m.part)}</h2><ol>`;
        lastPart = m.part;
      }
      navHtml += `<li><a href="#${esc(m.id)}"><span class="num">${m.number}</span><span>${esc(m.title)}</span></a></li>`;
    });
    nav.innerHTML = `${navHtml}</ol>`;

    // Module bodies. bodyHtml is first-party course content (data/curriculum.json
    // or the Firestore collection, which only site admins can write).
    body.innerHTML = modules.map((m) => `
      <article class="module" id="${esc(m.id)}" aria-labelledby="${esc(m.id)}-title">
        <div class="part-label">${esc(m.part)}</div>
        <h2 id="${esc(m.id)}-title"><span class="num">${m.number}.</span>${esc(m.title)}</h2>
        ${m.bodyHtml}
      </article>`).join('');

    // Jump to the module in the URL now that it exists.
    if (location.hash) document.getElementById(location.hash.slice(1))?.scrollIntoView();

    // Highlight the module in view.
    const links = new Map([...nav.querySelectorAll('a')].map((a) => [a.hash.slice(1), a]));
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        links.forEach((a) => a.classList.remove('active'));
        links.get(entry.target.id)?.classList.add('active');
      });
    }, { rootMargin: '-20% 0px -70% 0px' });
    body.querySelectorAll('.module').forEach((el) => observer.observe(el));
  } catch (err) {
    console.error(err);
    nav.innerHTML = '';
    body.innerHTML = '<p class="load-error">The curriculum could not be loaded right now. Please refresh the page.</p>';
  }
}
