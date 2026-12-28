/**
 * Site configuration.
 *
 * Everything the site needs to know about where its data lives is here, so
 * moving from the bundled JSON files to Firebase (or moving large media to a
 * CDN) is a config change, not a code change.
 */
export const SITE_CONFIG = {
  // Where videos marked `"external": true` in data/media.json are served from.
  // These files are too large for Git, so upload them to this folder on
  // BlueHost (public_html/media/video/) or point this at Firebase Storage/CDN.
  externalMediaBaseUrl: 'media/video',

  // Contact address used for the mailto fallback when Firebase is not set up.
  contactEmail: 'contact@bradfordcomm.com',

  // Firebase web config. Leave as null to use the bundled JSON files in /data.
  // To switch on Firebase, paste the config object from
  // Firebase console > Project settings > Your apps > Web app, e.g.:
  // firebase: { apiKey: '...', authDomain: '...', projectId: '...', storageBucket: '...', appId: '...' },
  firebase: null,

  // Firebase JS SDK version loaded from Google's CDN when firebase is set.
  firebaseSdkVersion: '13.5.1',

  // Firestore collection names used when Firebase is enabled.
  collections: {
    videos: 'videos',
    tracks: 'tracks',
    modules: 'curriculumModules',
    contactMessages: 'contactMessages',
  },
};
