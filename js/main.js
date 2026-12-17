import { getMedia, getCurriculum, submitContact } from './data.js';
import { initChrome, esc } from './ui.js';

initChrome();
initHeroVideo();
renderPortfolio();
renderCurriculumTeaser();
initContactForm();

function initHeroVideo() {
  const video = document.getElementById('hero-video');
  const btn = document.getElementById('hero-pause');
  if (!video || !btn) return;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  const pauseIcon = btn.innerHTML;
  const playIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5v14l12-7z"/></svg>';
  const sync = () => {
    btn.innerHTML = video.paused ? playIcon : pauseIcon;
    btn.setAttribute('aria-label', video.paused ? 'Play background video' : 'Pause background video');
  };
  if (reduce.matches) video.pause();
  video.addEventListener('play', sync);
  video.addEventListener('pause', sync);
  btn.addEventListener('click', () => (video.paused ? video.play() : video.pause()));
  sync();
}

async function renderPortfolio() {
  const videoGrid = document.getElementById('video-grid');
  const trackList = document.getElementById('track-list');
  try {
    const { videos: allVideos, tracks } = await getMedia();
    const videos = shuffle(allVideos); // new order on every page load

    videoGrid.innerHTML = videos.map((v) => `
      <article class="video-card">
        <div class="frame">
          <video controls preload="none" playsinline poster="${esc(v.poster)}" aria-label="${esc(v.title)}">
            <source src="${esc(v.url)}" type="video/mp4">
          </video>
        </div>
        <div class="meta">
          <h4>${esc(v.title)}</h4>
          <div class="sub">${esc(v.subtitle)}</div>
        </div>
      </article>`).join('');

    // Large videos live outside Git (see README). Until a file is uploaded,
    // show its poster and a note instead of a broken player.
    videos.forEach((v, i) => {
      if (!v.external) return;
      fetch(v.url, { method: 'HEAD' })
        .then((res) => { if (!res.ok) throw new Error(String(res.status)); })
        .catch(() => {
          const frame = videoGrid.children[i]?.querySelector('.frame');
          if (frame) frame.innerHTML = `<img src="${esc(v.poster)}" alt="" loading="lazy"><div class="unavailable">Full video coming soon</div>`;
        });
    });

    // Only one player at a time.
    document.addEventListener('play', (e) => {
      document.querySelectorAll('#portfolio video, #portfolio audio').forEach((m) => {
        if (m !== e.target) m.pause();
      });
    }, true);

    trackList.innerHTML = tracks.map((t) => `
      <article class="track">
        <img src="${esc(t.cover)}" alt="Cover art for ${esc(t.title)}" width="96" height="96">
        <div>
          <h4>${esc(t.title)}</h4>
          <div class="sub">${esc(t.subtitle)}</div>
          <audio controls preload="none" src="${esc(t.url)}"></audio>
        </div>
      </article>`).join('');
  } catch (err) {
    console.error(err);
    const msg = '<p class="load-error">The portfolio could not be loaded right now. Please refresh the page.</p>';
    videoGrid.innerHTML = msg;
    trackList.innerHTML = '';
  }
}

async function renderCurriculumTeaser() {
  const box = document.getElementById('curriculum-parts');
  try {
    const { modules } = await getCurriculum();
    const parts = new Map();
    modules.forEach((m) => {
      if (!parts.has(m.part)) parts.set(m.part, []);
      parts.get(m.part).push(m);
    });
    box.innerHTML = [...parts].map(([part, mods], i) => `
      <div class="part">
        <h3>Part ${i + 1}: ${esc(part)}</h3>
        <ol>
          ${mods.map((m) => `<li><a href="curriculum.html#${esc(m.id)}"><span class="num">${m.number}</span><span>${esc(m.title)}</span></a></li>`).join('')}
        </ol>
      </div>`).join('');
  } catch (err) {
    console.error(err);
    box.innerHTML = '<p class="load-error">The curriculum could not be loaded right now.</p>';
  }
}

function initContactForm() {
  const form = document.getElementById('contact-form');
  const status = document.getElementById('form-status');
  if (!form) return;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(form));
    if (data.website) return; // spam trap
    status.className = 'form-status';
    if (!data.name?.trim() || !data.message?.trim() || !/^\S+@\S+\.\S+$/.test(data.email || '')) {
      status.textContent = 'Please add your name, a valid email and a message.';
      status.classList.add('err');
      return;
    }
    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const { stored } = await submitContact({
        name: data.name.trim(), email: data.email.trim(), topic: data.topic, message: data.message.trim(),
      });
      status.textContent = stored
        ? 'Thanks! Your message was sent. We will be in touch soon.'
        : 'Your email app should open with the message ready to send.';
      status.classList.add('ok');
      if (stored) form.reset();
    } catch (err) {
      console.error(err);
      status.textContent = 'Sorry, the message could not be sent. Please email contact@bradfordcomm.com.';
      status.classList.add('err');
    } finally {
      btn.disabled = false;
    }
  });
}

/** Returns a randomly ordered copy (Fisher-Yates). */
function shuffle(items) {
  const a = [...items];
  for (let i = a.length - 1; i > 0; i -= 1) {
    const j = Math.floor(Math.random() * (i + 1));
    [a[i], a[j]] = [a[j], a[i]];
  }
  return a;
}
