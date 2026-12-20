/**
 * Data layer. Every page reads content through these functions only.
 *
 * Today they read the static JSON in /data. When SITE_CONFIG.firebase is set,
 * they read the same shapes from Firestore instead and contact messages are
 * saved to Firestore. Pages never need to know which backend is in use.
 */
import { SITE_CONFIG } from './config.js';

let firestorePromise = null;

function firebaseEnabled() {
  return Boolean(SITE_CONFIG.firebase && SITE_CONFIG.firebase.projectId);
}

async function firestore() {
  if (!firestorePromise) {
    const v = SITE_CONFIG.firebaseSdkVersion;
    firestorePromise = (async () => {
      const appMod = await import(`https://www.gstatic.com/firebasejs/${v}/firebase-app.js`);
      const fs = await import(`https://www.gstatic.com/firebasejs/${v}/firebase-firestore.js`);
      const app = appMod.initializeApp(SITE_CONFIG.firebase);
      return { db: fs.getFirestore(app), fs };
    })();
  }
  return firestorePromise;
}

async function readCollection(name, orderField) {
  const { db, fs } = await firestore();
  const q = orderField
    ? fs.query(fs.collection(db, name), fs.orderBy(orderField))
    : fs.collection(db, name);
  const snap = await fs.getDocs(q);
  return snap.docs.map((d) => ({ id: d.id, ...d.data() }));
}

async function readJson(path) {
  const res = await fetch(path, { cache: 'no-cache' });
  if (!res.ok) throw new Error(`Could not load ${path} (${res.status})`);
  return res.json();
}

function resolveMediaUrl(item) {
  if (!item.external) return item.src;
  const base = SITE_CONFIG.externalMediaBaseUrl.replace(/\/$/, '');
  return `${base}/${item.src}`;
}

/** @returns {Promise<{videos: object[], tracks: object[]}>} */
export async function getMedia() {
  let data;
  if (firebaseEnabled()) {
    const c = SITE_CONFIG.collections;
    const [videos, tracks] = await Promise.all([
      readCollection(c.videos, 'order'),
      readCollection(c.tracks, 'order'),
    ]);
    data = { videos, tracks };
  } else {
    data = await readJson('data/media.json');
  }
  return {
    videos: data.videos.map((v) => ({ ...v, url: resolveMediaUrl(v) })),
    tracks: data.tracks.map((t) => ({ ...t, url: resolveMediaUrl(t) })),
    hero: (data.hero || []).map((h) => ({ ...h, url: resolveMediaUrl(h) })),
  };
}

/** @returns {Promise<{title: string, modules: object[]}>} */
export async function getCurriculum() {
  if (firebaseEnabled()) {
    const modules = await readCollection(SITE_CONFIG.collections.modules, 'number');
    return { title: 'Synthetic Intelligence & Human Integration', modules };
  }
  return readJson('data/curriculum.json');
}

/**
 * Saves a contact message. With Firebase it is stored in Firestore and the
 * promise resolves to { stored: true }. Without it, it opens the visitor's
 * email app and resolves to { stored: false }.
 */
export async function submitContact({ name, email, topic, message }) {
  if (firebaseEnabled()) {
    const { db, fs } = await firestore();
    await fs.addDoc(fs.collection(db, SITE_CONFIG.collections.contactMessages), {
      name, email, topic, message,
      createdAt: fs.serverTimestamp(),
      source: location.hostname,
    });
    return { stored: true };
  }
  const subject = encodeURIComponent(`[Website] ${topic || 'Inquiry'} from ${name}`);
  const body = encodeURIComponent(`${message}\n\n${name}\n${email}`);
  window.location.href = `mailto:${SITE_CONFIG.contactEmail}?subject=${subject}&body=${body}`;
  return { stored: false };
}
