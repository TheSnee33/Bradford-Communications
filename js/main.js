import { getMedia, getCurriculum, submitContact } from './data.js?v=20261220e';
import { initChrome, esc } from './ui.js?v=20261220e';
import { renderPayments } from './payments.js?v=20261220e';

const mediaPromise = getMedia();

initChrome();
initHeroVideo();
renderPortfolio();
renderCurriculumTeaser();
renderPayments();
initContactForm();

/**
 * Cover video. data/media.json "heroReels" lists several reels, each made of
 * short scenes from across all the music videos. A visitor gets a random reel
 * starting at a random scene; when it ends, a different reel cross-fades in,
 * so the cover keeps changing. The bar names the scene on screen, jumps to a
 * scene when its step is pressed, and pauses the cover.
 */
async function initHeroVideo() {
  const hero = document.getElementById('hero');
  const first = document.getElementById('hero-video');
  const btn = document.getElementById('hero-pause');
  const stepsBox = document.getElementById('hero-steps');
  const nowTitle = document.getElementById('hero-title-now');
  const nowSub = document.getElementById('hero-sub-now');
  if (!hero || !first || !btn) return;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const pauseIcon = btn.innerHTML;
  const playIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5v14l12-7z"/></svg>';

  let reels = [];
  try { reels = (await mediaPromise).heroReels || []; } catch (e) { /* fall back below */ }
  if (!reels.length) reels = [{ src: 'media/video/hero/cover-reel-1.mp4', poster: 'media/video/hero/cover-reel-1.jpg', clips: [] }];

  const second = document.createElement('video');
  second.muted = true;
  second.playsInline = true;
  second.preload = 'auto';
  second.setAttribute('muted', '');
  second.setAttribute('playsinline', '');
  first.after(second);
  const players = [first, second];
  let active = 0;
  let reelIdx = Math.floor(Math.random() * reels.length);
  let nextIdx = -1;
  let userPaused = reduce;
  let inView = true;
  let steps = [];
  let shown = -1;
  let fading = false;

  const pickOther = (i) => {
    if (reels.length < 2) return i;
    let j;
    do { j = Math.floor(Math.random() * reels.length); } while (j === i);
    return j;
  };
  const clipsOf = (i) => reels[i].clips || [];

  const buildSteps = () => {
    stepsBox.innerHTML = clipsOf(reelIdx).map((c, i) =>
      `<button type="button" data-i="${i}" aria-label="Show ${esc(c.title)}"><i></i></button>`).join('');
    steps = [...stepsBox.children];
    shown = -1;
  };

  const load = (video, i) => {
    video.poster = reels[i].poster || '';
    video.src = reels[i].src;
    video.load();
  };

  const sync = () => {
    const paused = userPaused || !inView;
    hero.classList.toggle('paused', userPaused);
    btn.innerHTML = userPaused ? playIcon : pauseIcon;
    btn.setAttribute('aria-label', userPaused ? 'Play background video' : 'Pause background video');
    const v = players[active];
    if (paused) v.pause(); else v.play().catch(() => {});
  };

  // Preload the next reel in the hidden player, then fade to it near the end.
  const prepareNext = () => {
    nextIdx = pickOther(reelIdx);
    if (nextIdx !== reelIdx) load(players[1 - active], nextIdx);
  };
  const swap = () => {
    if (fading) return;
    const cur = players[active];
    if (nextIdx === reelIdx || nextIdx < 0) { cur.currentTime = 0; return; }
    fading = true;
    const nxt = players[1 - active];
    nxt.currentTime = 0;
    nxt.play().catch(() => {});
    nxt.classList.add('is-on');
    cur.classList.remove('is-on');
    active = 1 - active;
    reelIdx = nextIdx;
    buildSteps();
    setTimeout(() => { cur.pause(); fading = false; prepareNext(); }, 1200);
  };

  const update = () => {
    const v = players[active];
    const clips = clipsOf(reelIdx);
    if (v.duration && v.duration - v.currentTime < 0.9 && !v.paused) swap();
    if (!clips.length) return;
    const t = v.currentTime;
    let i = 0;
    clips.forEach((c, k) => { if (t + 0.3 >= c.start) i = k; });
    const end = clips[i + 1]?.start ?? (v.duration || clips[i].start + 4);
    const pct = Math.min(1, Math.max(0, (t - clips[i].start) / (end - clips[i].start)));
    steps.forEach((s, k) => s.firstChild.style.setProperty('--p', k < i ? 1 : k === i ? pct : 0));
    if (i !== shown) {
      shown = i;
      nowTitle.textContent = clips[i].title;
      nowSub.textContent = clips[i].subtitle || '';
      steps.forEach((s, k) => s.setAttribute('aria-current', k === i ? 'true' : 'false'));
    }
  };
  const tick = () => { update(); requestAnimationFrame(tick); };

  players.forEach((v) => v.addEventListener('ended', () => { if (v === players[active]) swap(); }));
  stepsBox.addEventListener('click', (e) => {
    const b = e.target.closest('button[data-i]');
    if (!b) return;
    players[active].currentTime = clipsOf(reelIdx)[Number(b.dataset.i)].start + 0.3;
    update();
  });
  btn.addEventListener('click', () => { userPaused = !userPaused; sync(); });
  new IntersectionObserver((entries) => { inView = entries[0].isIntersecting; sync(); }).observe(hero);

  // Start on a random reel at a random scene.
  const clips = clipsOf(reelIdx);
  const startAt = clips.length ? clips[Math.floor(Math.random() * clips.length)].start + 0.3 : 0;
  first.addEventListener('loadedmetadata', () => { first.currentTime = startAt; }, { once: true });
  load(first, reelIdx);
  buildSteps();
  sync();
  prepareNext();
  requestAnimationFrame(tick);
}

async function renderPortfolio() {
  const videoGrid = document.getElementById('video-grid');
  const trackList = document.getElementById('track-list');
  try {
    const { videos: allVideos, tracks } = await mediaPromise;
    const videos = shuffle(allVideos); // new order on every page load

    videoGrid.innerHTML = videos.map((v) => `
      <article class="video-card">
        <div class="frame">
          <video controls preload="none" playsinline controlslist="nodownload nofullscreen" disablepictureinpicture
            poster="${esc(v.poster)}" aria-label="${esc(v.title)}" data-index="${videos.indexOf(v)}">
            <source src="${esc(v.url)}" type="video/mp4">
          </video>
          <button class="expand-btn" type="button" data-index="${videos.indexOf(v)}" aria-label="Watch ${esc(v.title)} in widescreen">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>
          </button>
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

    initTheater(videoGrid, videos);

    // Discourage saving media: no right-click "Save video/audio as" menu.
    document.addEventListener('contextmenu', (e) => {
      if (e.target.closest('video, audio, .video-card, .track, .theater')) e.preventDefault();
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
          <audio controls preload="none" controlslist="nodownload" src="${esc(t.url)}"></audio>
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
        <h3><small>Part ${i + 1}</small>${esc(part)}</h3>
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

/**
 * Widescreen "theater" view. The expand button opens the video in a large
 * in-page player across the width of the site, instead of browser fullscreen.
 */
function initTheater(grid, videos) {
  const theater = document.createElement('div');
  theater.className = 'theater';
  theater.hidden = true;
  theater.innerHTML = `
    <div class="theater-backdrop" data-close></div>
    <div class="theater-panel" role="dialog" aria-modal="true" aria-labelledby="theater-title">
      <div class="theater-head">
        <h3 id="theater-title"></h3>
        <button class="icon-btn" type="button" data-close aria-label="Close widescreen video">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
      </div>
      <video class="theater-video" controls playsinline controlslist="nodownload nofullscreen" disablepictureinpicture></video>
    </div>`;
  document.body.appendChild(theater);
  const player = theater.querySelector('video');
  const title = theater.querySelector('#theater-title');
  let source = null; // the card video that opened the theater
  let opener = null;

  const open = (index, trigger) => {
    const v = videos[index];
    source = grid.querySelector(`video[data-index="${index}"]`);
    opener = trigger || null;
    const startAt = source ? source.currentTime : 0;
    if (source) source.pause();
    title.textContent = v.title;
    player.poster = v.poster;
    player.src = v.url;
    theater.hidden = false;
    document.body.classList.add('theater-open');
    player.addEventListener('loadedmetadata', () => { player.currentTime = startAt; }, { once: true });
    player.play().catch(() => {});
    theater.querySelector('[data-close].icon-btn').focus();
  };

  const close = () => {
    if (theater.hidden) return;
    if (source) source.currentTime = player.currentTime || 0;
    player.pause();
    player.removeAttribute('src');
    player.load();
    theater.hidden = true;
    document.body.classList.remove('theater-open');
    opener?.focus();
  };

  grid.addEventListener('click', (e) => {
    const btn = e.target.closest('.expand-btn');
    if (btn) open(Number(btn.dataset.index), btn);
  });
  theater.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });

  // Browsers that ignore controlslist (e.g. Firefox) still show a fullscreen
  // button. If a card video goes fullscreen, switch to the theater instead.
  document.addEventListener('fullscreenchange', () => {
    const el = document.fullscreenElement;
    if (el && el.matches('#video-grid video')) {
      document.exitFullscreen().catch(() => {});
      open(Number(el.dataset.index));
    }
  });
}
