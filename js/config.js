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

  // Stripe payments (the "Pay online" section on the home page).
  // Nothing here is secret: a publishable key (pk_live_... / pk_test_...) is
  // meant to be public. NEVER paste a secret key (sk_...) into this file.
  //
  // Each item becomes a card. For each one, fill in EITHER:
  //   paymentLink: a Stripe Payment Link URL (https://buy.stripe.com/...),
  //                made in Stripe Dashboard > Payment Links, or
  //   buyButtonId: a Stripe Buy Button id (buy_btn_...), made from a Payment
  //                Link with "Buy button"; this one also needs publishableKey.
  // An item with neither shows a disabled "Coming soon" button.
  stripe: {
    publishableKey: '',
    items: [
      {
        title: 'Music production',
        description: 'Recording, mixing and mastering of your track, ready for release.',
        price: '',
        paymentLink: '',
        buyButtonId: '',
      },
      {
        title: 'Music video & visuals',
        description: 'A cinematic AI-assisted music video or visual package.',
        price: '',
        paymentLink: '',
        buyButtonId: '',
      },
      {
        title: 'AI training & classes',
        description: 'A seat in the Synthetic Intelligence & Human Integration course or a workshop.',
        price: '',
        paymentLink: '',
        buyButtonId: '',
      },
      {
        title: 'Pay an invoice',
        description: 'Already have a quote or invoice from us? Pay any amount securely here.',
        price: 'Any amount',
        paymentLink: '',
        buyButtonId: '',
      },
    ],
  },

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
