import { getMedia, getCurriculum, submitContact } from './data.js?v=20261220m';
import { initChrome, esc } from './ui.js?v=20261220m';
import { renderPayments } from './payments.js?v=20261220m';

const mediaPromise = getMedia();

initChrome();
initHeroVideo();
renderPortfolio();
renderCurriculumTeaser();
renderPayments();
initContactForm();

/**
 * Cover video. Plays a random music video from a random point (inside the
 * ranges in data/media.json "hero", which skip title cards) for sceneSeconds
 * seconds, then cross-fades to a different video at another random point.
 * The next scene is loaded in a second, hidden player while the current one
 * plays, so there is no black gap. The bar names the video on screen, has a
 * step per video to jump to it, and a pause button.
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

  let media;
  try { media = await mediaPromise; } catch (e) { return; }
  const cfg = media.hero || {};
  const LEN = cfg.sceneSeconds || 10;
  const byId = new Map(media.videos.map((v) => [v.id, v]));
  const scenes = (cfg.scenes || []).filter((s) => byId.has(s.video))
    .map((s) => ({ ...s, info: byId.get(s.video) }));
  if (!scenes.length) return;

  const second = document.createElement('video');
  second.muted = true;
  second.playsInline = true;
  second.preload = 'auto';
  second.setAttribute('muted', '');
  second.setAttribute('playsinline', '');
  first.after(second);
  const players = [first, second];
  let active = 0;
  let cur = null;      // { i, t } scene on screen
  let next = null;     // scene loading in the hidden player
  let userPaused = reduce;
  let inView = true;
  let fading = false;

  // Remember which moments each visitor has already seen (in this browser),
  // so a scene is picked as far as possible from anything shown before,
  // including on earlier visits.
  const lenOf = (i) => scenes[i].seconds || LEN;
  const SEEN_KEY = 'heroSeen';
  let seen = {};
  try { seen = JSON.parse(localStorage.getItem(SEEN_KEY) || '{}') || {}; } catch (e) { seen = {}; }
  const remember = (i, t) => {
    const id = scenes[i].video;
    seen[id] = [...(seen[id] || []), Math.round(t)].slice(-40);
    try { localStorage.setItem(SEEN_KEY, JSON.stringify(seen)); } catch (e) { /* private mode */ }
  };
  const randomStart = (i) => {
    const ranges = scenes[i].ranges || [[0, LEN]];
    const len = lenOf(i);
    const used = seen[scenes[i].video] || [];
    let best = 0;
    let bestGap = -1;
    for (let k = 0; k < 24; k += 1) {
      const [a, b] = ranges[Math.floor(Math.random() * ranges.length)];
      const t = a + Math.random() * Math.max(0, b - a - len);
      const gap = used.length ? Math.min(...used.map((u) => Math.abs(u - t))) : Infinity;
      if (gap > bestGap) { best = t; bestGap = gap; }
      if (gap === Infinity) break;
    }
    remember(i, best);
    return best;
  };

  // Each round plays every video once, shuffled. Videos that look alike
  // (same "group" in data/media.json, e.g. the two DJ videos) never play back
  // to back, and a visit never opens on the video the last visit opened on.
  const group = (i) => scenes[i].group || scenes[i].video;
  let lastFirst = null;
  try { lastFirst = localStorage.getItem('heroFirst'); } catch (e) { /* ignore */ }
  let bag = [];
  let prev = -1;
  const fillBag = () => {
    const ids = scenes.map((_, k) => k);
    for (let tries = 0; tries < 50; tries += 1) {
      for (let k = ids.length - 1; k > 0; k -= 1) {
        const j = Math.floor(Math.random() * (k + 1));
        [ids[k], ids[j]] = [ids[j], ids[k]];
      }
      const seq = prev >= 0 ? [prev, ...ids] : ids;
      const ok = seq.every((x, k) => k === 0 || group(x) !== group(seq[k - 1]))
        && (prev >= 0 || scenes[ids[0]].video !== lastFirst);
      if (ok) break;
    }
    bag = ids;
  };
  const pickIndex = () => {
    if (scenes.length < 2) return 0;
    if (!bag.length) fillBag();
    prev = bag.shift();
    return prev;
  };

  // Load scene i into a player, seeked to a random start.
  const cue = (video, i) => {
    const t = randomStart(i);
    video.src = scenes[i].info.url;
    video.addEventListener('loadedmetadata', () => { video.currentTime = t; }, { once: true });
    video.load();
    return { i, t };
  };

  stepsBox.innerHTML = scenes.map((s, i) =>
    `<button type="button" data-i="${i}" aria-label="Show ${esc(s.info.title)}"><i></i></button>`).join('');
  const steps = [...stepsBox.children];

  const label = () => {
    nowTitle.textContent = scenes[cur.i].info.title;
    nowSub.textContent = scenes[cur.i].info.subtitle || '';
    steps.forEach((s, k) => s.setAttribute('aria-current', k === cur.i ? 'true' : 'false'));
  };

  const sync = () => {
    const paused = userPaused || !inView;
    hero.classList.toggle('paused', userPaused);
    btn.innerHTML = userPaused ? playIcon : pauseIcon;
    btn.setAttribute('aria-label', userPaused ? 'Play background video' : 'Pause background video');
    const v = players[active];
    if (paused) v.pause(); else v.play().catch(() => {});
  };

  const swap = () => {
    const nxt = players[1 - active];
    if (fading || !next || nxt.readyState < 3) return false; // not buffered yet: keep playing
    fading = true;
    const old = players[active];
    if (!(userPaused || !inView)) nxt.play().catch(() => {});
    nxt.classList.add('is-on');
    old.classList.remove('is-on');
    active = 1 - active;
    cur = next;
    next = null;
    label();
    setTimeout(() => {
      old.pause();
      fading = false;
      next = cue(old, pickIndex());
    }, 1200);
    return true;
  };

  const tick = () => {
    const v = players[active];
    if (cur) {
      const p = Math.min(1, Math.max(0, (v.currentTime - cur.t) / lenOf(cur.i)));
      steps.forEach((s, k) => s.firstChild.style.setProperty('--p', k === cur.i ? p : 0));
      if (v.currentTime >= cur.t + lenOf(cur.i) - 1 || v.ended) swap();
    }
    requestAnimationFrame(tick);
  };

  stepsBox.addEventListener('click', (e) => {
    const b = e.target.closest('button[data-i]');
    if (!b || fading) return;
    const i = Number(b.dataset.i);
    const hidden = players[1 - active];
    next = cue(hidden, i);
    hidden.addEventListener('canplay', () => swap(), { once: true });
  });
  btn.addEventListener('click', () => { userPaused = !userPaused; sync(); });
  new IntersectionObserver((entries) => { inView = entries[0].isIntersecting; sync(); }).observe(hero);

  cur = cue(first, pickIndex());
  try { localStorage.setItem('heroFirst', scenes[cur.i].video); } catch (e) { /* ignore */ }
  label();
  sync();
  first.addEventListener('seeked', () => sync(), { once: true });
  next = cue(second, pickIndex());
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
          <video controls preload="none" playsinline controlslist="nodownload" disablepictureinpicture
            poster="${esc(v.poster)}" aria-label="${esc(v.title)}" data-index="${videos.indexOf(v)}">
            <source src="${esc(v.url)}" type="video/mp4">
          </video>
          <button class="expand-btn" type="button" data-index="${videos.indexOf(v)}" aria-label="Watch ${esc(v.title)} full screen">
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
      <video class="theater-video" controls playsinline controlslist="nodownload" disablepictureinpicture></video>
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

  // The expand button puts the video across the whole screen (monitor or
  // phone). Browsers without the Fullscreen API fall back to the theater.
  const goFullscreen = (index, trigger) => {
    const video = grid.querySelector(`video[data-index="${index}"]`);
    if (!video) return open(index, trigger);
    const req = video.requestFullscreen || video.webkitRequestFullscreen;
    if (req) {
      Promise.resolve(req.call(video)).then(() => video.play().catch(() => {}))
        .catch(() => open(index, trigger));
    } else if (video.webkitEnterFullscreen) {
      // iPhone Safari: only the video element itself can go fullscreen.
      video.play().catch(() => {});
      try { video.webkitEnterFullscreen(); } catch { open(index, trigger); }
    } else {
      open(index, trigger);
    }
  };

  grid.addEventListener('click', (e) => {
    const btn = e.target.closest('.expand-btn');
    if (btn) goFullscreen(Number(btn.dataset.index), btn);
  });
  theater.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}
