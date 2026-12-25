<?php
/** Customer accounts: create, sign in, course access and personal details. */
require __DIR__ . '/../app/core.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/auth.php';

$me = current_user('student');
if (!$me) {
  if (isset($_COOKIE['bc_member'])) { member_hint(1); redirect($_SERVER['REQUEST_URI']); }
  auth_page('student');
}

$error = $ok = null;
$do = $_SERVER['REQUEST_METHOD'] === 'POST' ? field('do') : '';
if ($do !== '') {
  check_csrf($me);
  if ($do === 'signout') { end_session('student'); redirect(HOME['student']); }
  if ($do === 'paid') {
    $with = norm_email(field('paid_with', 200));
    if (!filter_var($with, FILTER_VALIDATE_EMAIL)) $error = 'Enter the email you used at checkout.';
    else {
      q("INSERT INTO requests (email, name, created, kind, paid_with) VALUES (?, ?, ?, 'access', ?)
         ON CONFLICT (email) DO UPDATE SET created = excluded.created, kind = 'access', paid_with = excluded.paid_with", [$me['email'], $me['name'], time(), $with]);
      $ok = 'Thank you. We will match your payment and turn on the course.';
    }
  } else [$error, $ok] = security_actions($me, $do);
  if ($ok) redirect(HOME['student'] . '?saved=' . rawurlencode($ok));
}

// Back from Stripe, or opening an approval link, while signed in.
$checkout = field('session_id', 220, $_GET);
if ($checkout !== '') {
  $paid = allowed('checkout', client_ip(), 30, 3600) ? paid_course_checkout($checkout) : null;
  attempt('checkout', client_ip());
  if ($paid && claim_checkout($me['email'], $paid['id'])) redirect(COURSE_URL);
  $error = $paid ? 'That payment was already used by another account.' : 'We could not match your payment automatically yet. Use "I already paid" below.';
}
$invite = field('invite', 100, $_GET);
if ($invite !== '') {
  $t = find_token($invite, 'student');
  if ($t && $t['email'] === $me['email']) {
    if ($t['grants']) q("UPDATE users SET enrolled = 1 WHERE email = ? AND role = 'student'", [$me['email']]);
    q('DELETE FROM tokens WHERE hash = ?', [$t['hash']]);
    redirect($t['grants'] ? COURSE_URL : HOME['student']);
  }
  $error = $t ? 'That link is for a different account.' : 'That link has expired or was already used.';
}

$csrf = '<input type="hidden" name="csrf" value="' . h($me['csrf']) . '">';
$waiting = q("SELECT 1 FROM requests WHERE email = ? AND kind = 'access'", [$me['email']])->fetchColumn();
$buy = json_decode((string) @file_get_contents(__DIR__ . '/../data/payments.json'), true)['courseLink'] ?? '/curriculum.html';
$first = strtok($me['name'], ' ') ?: 'there';

page_top('My account'); ?>
    <div class="container admin">
      <div class="admin-head"><h1>Hi, <?= h($first) ?></h1>
        <form method="post" class="signed-in"><?= $csrf ?><span><?= h($me['email']) ?></span><button class="btn btn-ghost" name="do" value="signout">Sign out</button></form></div>
      <?= notice($error) . notice(field('saved', 200, $_GET) ?: null, 'ok') ?>
      <div class="cards">
        <div class="panel <?= $me['enrolled'] ? 'good' : '' ?>"><h2>Your course</h2>
          <?php if ($me['enrolled']): ?>
          <p>You have the full course: 21 lessons in 8 parts.</p><a class="btn btn-primary" href="<?= COURSE_URL ?>">Open the lessons</a>
          <?php else: ?>
          <p>The lessons unlock when you enroll.</p>
          <p><a class="btn btn-primary" href="<?= h($buy) ?>">Get the full course · $99.99</a></p>
          <?php if ($waiting): ?><p class="hint">We are matching your payment. The course will open here once that is done.</p>
          <?php else: ?><details class="quiet"><summary>I already paid</summary><form method="post" class="stack"><?= $csrf ?>
            <div class="field"><label for="pw-email">Email you used at checkout</label><input id="pw-email" name="paid_with" type="email" value="<?= h($me['email']) ?>" required></div>
            <div><button class="btn btn-ghost" name="do" value="paid">Match my payment</button></div></form></details><?php endif; endif ?></div>
        <div class="panel"><h2>Intro session</h2>
          <?php if (setting('bookings_open')): ?><p>Meet over Google Meet and get an introduction to the course.</p><a class="btn btn-ghost" href="/book.php">Pick a time</a>
          <?php else: ?><p>Online booking is opening soon. <a href="/#contact">Send a message</a> to arrange a time now.</p><?php endif ?></div>
      </div>
      <?php security_panel($me, $csrf) ?>
    </div>
<?php page_bottom('account.js?v=20261225b');
