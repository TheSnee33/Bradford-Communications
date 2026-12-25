// Full course view for signed-in students and the admin portal. The server
// (app/core.php course_view) puts the lessons in the page after checking the sign-in.
// The left-hand menu lists each part; clicking a part shows only that part.
import { initChrome, esc } from './ui.js?v=20261220m';
import { renderPayments } from './payments.js?v=20261225b';

initChrome();
renderPayments();
render();

function render() {
  const nav = document.getElementById('course-nav');
  const body = document.getElementById('course-body');
  try {
    const data = JSON.parse(document.getElementById('course-data').textContent);
    const parts = buildParts(data);

    nav.innerHTML = `
      ${data.edition ? `<p class="course-edition">${esc(data.edition)}</p>` : ''}
      <ol class="course-parts">
        ${parts.map((p) => `
          <li data-part="${p.number}">
            <a class="part-link" href="#part-${p.number}">
              <small>Part ${p.number}</small><span>${esc(p.title)}</span>
            </a>
            <ol class="part-modules">
              ${p.modules.map((m) => `<li><a href="#${esc(m.id)}"><span class="num">${m.number}</span><span>${esc(m.title)}</span></a></li>`).join('')}
            </ol>
          </li>`).join('')}
      </ol>`;

    // Each part is its own panel; only the selected one is shown.
    // bodyHtml is first-party course content that only Rick can publish.
    body.innerHTML = parts.map((p, i) => `
      <section class="course-part" id="part-${p.number}" aria-labelledby="part-${p.number}-title" hidden>
        <header class="course-part-head">
          <p class="part-label">Part ${p.number} of ${parts.length}</p>
          <h2 id="part-${p.number}-title">${esc(p.title)}</h2>
          ${p.intro ? `<p>${esc(p.intro)}</p>` : ''}
          <ol class="part-toc">
            ${p.modules.map((m) => `<li><a href="#${esc(m.id)}"><span class="num">${m.number}</span>${esc(m.title)}</a></li>`).join('')}
          </ol>
        </header>
        ${p.modules.map((m) => `
          <article class="module" id="${esc(m.id)}" aria-labelledby="${esc(m.id)}-title">
            <div class="part-label">Lesson ${m.number}</div>
            <h2 id="${esc(m.id)}-title"><span class="num">${m.number}.</span>${esc(m.title)}</h2>
            ${m.bodyHtml}
          </article>`).join('')}
        <nav class="part-pager" aria-label="Parts">
          ${i > 0 ? `<a href="#part-${parts[i - 1].number}">← Part ${parts[i - 1].number}: ${esc(parts[i - 1].title)}</a>` : '<span></span>'}
          ${i < parts.length - 1 ? `<a class="next" href="#part-${parts[i + 1].number}">Part ${parts[i + 1].number}: ${esc(parts[i + 1].title)} →</a>` : ''}
        </nav>
      </section>`).join('');

    const partOf = new Map();
    parts.forEach((p) => p.modules.forEach((m) => partOf.set(m.id, p.number)));

    const show = (scroll) => {
      const id = decodeURIComponent(location.hash.slice(1));
      let partNo = Number((id.match(/^part-(\d+)$/) || [])[1]) || partOf.get(id) || parts[0].number;
      body.querySelectorAll('.course-part').forEach((el) => { el.hidden = el.id !== `part-${partNo}`; });
      nav.querySelectorAll('[data-part]').forEach((li) => li.classList.toggle('open', Number(li.dataset.part) === partNo));
      nav.querySelectorAll('.part-link').forEach((a) => a.classList.toggle('active', a.hash === `#part-${partNo}`));
      if (!scroll) return;
      const target = partOf.has(id) ? document.getElementById(id) : document.getElementById(`part-${partNo}`);
      target?.scrollIntoView({ block: 'start' });
    };
    show(false);
    if (location.hash) document.fonts.ready.then(() => show(true));
    window.addEventListener('hashchange', () => show(true));

    // Highlight the lesson in view.
    const links = new Map([...nav.querySelectorAll('.part-modules a')].map((a) => [a.hash.slice(1), a]));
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

/** Groups modules by part, using the parts list when the data has one. */
function buildParts(data) {
  const byTitle = new Map();
  (data.parts || []).forEach((p) => byTitle.set(p.title, { ...p, modules: [] }));
  data.modules.forEach((m) => {
    if (!byTitle.has(m.part)) byTitle.set(m.part, { title: m.part, intro: '', modules: [] });
    byTitle.get(m.part).modules.push(m);
  });
  return [...byTitle.values()]
    .filter((p) => p.modules.length)
    .map((p, i) => ({ ...p, number: i + 1 }));
}
