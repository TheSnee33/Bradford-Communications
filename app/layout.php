<?php
/** Shared page shell for the course, booking and admin pages. */
function page_top(string $title, string $nav = '', bool $shell = false): void {
  send_private_headers();
  header('Content-Type: text/html; charset=UTF-8');
  $default = '<a href="/#services">Services</a><a href="/#portfolio">Portfolio</a><a href="/#contact">Contact</a><a href="/account/" data-account>Sign in</a><a class="nav-cta" href="/curriculum.html">The curriculum</a>';
  ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> | Bradford Communications LLC</title>
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#05070c">
  <link rel="icon" type="image/png" href="/media/img/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Chakra+Petch:wght@500;600;700&display=swap">
  <link rel="stylesheet" href="/css/site.css?v=20261225b">
  <link rel="stylesheet" href="/css/portal.css?v=20261225b">
  <script>
    (function () { try { var t = localStorage.getItem('theme'); if (t) document.documentElement.dataset.theme = t; } catch (e) {} })();
    (function () { if (/(^|; )bc_member=1/.test(document.cookie)) document.documentElement.dataset.member = '1'; })();
  </script>
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/" aria-label="Bradford Communications home">
        <img src="/media/img/logo.png" alt="" width="63" height="46">
        <span class="brand-text">Bradford <span>Communications</span></span>
      </a>
      <div class="header-actions">
        <nav class="nav<?= $shell ? ' phone-only' : '' ?>" id="site-nav" aria-label="Main"><?= $nav ?: $default ?></nav>
        <button class="icon-btn" id="theme-toggle" type="button" aria-label="Switch between light and dark mode">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
        </button>
<?php if (!$shell): ?>
        <a class="pay-btn join-btn" href="/account/?create=1">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="8" r="4"/><path d="M3 21c0-4 3-7 7-7 1.5 0 2.8.4 4 1M18 14v6M15 17h6"/></svg>
          <span>Make an account</span>
        </a>
        <a class="pay-btn" id="pay-btn" href="#" aria-disabled="true" title="Online payments coming soon">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
          <span>Pay</span>
        </a>
<?php endif ?>
        <button class="icon-btn menu-toggle" id="menu-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="site-nav">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>
      </div>
    </div>
  </header>
  <main id="main" class="portal">
<?php }

function page_bottom(string $script = 'page.js?v=20261225b'): void { ?>
  </main>
  <footer class="site-footer">
    <div class="container footer-inner">
      <p class="footer-legal">&copy; <span id="year">2026</span> Bradford Communications LLC. All rights reserved.</p>
    </div>
  </footer>
  <script type="module" src="/js/<?= $script ?>"></script>
</body>
</html>
<?php }

function notice(?string $text, string $kind = 'error'): string {
  return $text ? '<p class="notice ' . $kind . '" role="' . ($kind === 'error' ? 'alert' : 'status') . '">' . h($text) . '</p>' : '';
}
