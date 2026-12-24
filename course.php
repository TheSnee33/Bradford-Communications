<?php
/**
 * The paid course. Served at COURSE_URL (see .htaccess).
 * Lessons are only ever sent to a signed-in student or to Rick.
 */
require __DIR__ . '/app/core.php';
require __DIR__ . '/app/layout.php';

$error = $ok = null;
$checkout = field('session_id', 220, $_REQUEST);
$invite = field('invite', 100, $_REQUEST);
$email = norm_email(field('email', 200));
$do = $_SERVER['REQUEST_METHOD'] === 'POST' ? field('do') : '';
$user = current_user('student') ?? current_user('admin');

if ($do === 'signout' && $user) {
  check_csrf($user);
  end_session('student');
  redirect(COURSE_URL);
}

if ($do === 'signin') {
  $error = sign_in($email, field('password', 200), 'student');
  if (!$error) redirect(COURSE_URL);
}

if ($do === 'request') {
  $name = field('name', 100);
  if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter your name and the email you paid with.';
  elseif (!allowed('request', client_ip(), 5, 86400)) $error = 'Too many requests today. Please email contact@bradfordcomm.com.';
  else {
    attempt('request', client_ip());
    q('INSERT INTO requests VALUES (?, ?, ?) ON CONFLICT (email) DO UPDATE SET name = excluded.name, created = excluded.created', [$email, $name, time()]);
    $ok = 'Thank you. Once your payment is matched, you will get a personal link to open the course.';
  }
}

// Just paid: Stripe adds ?session_id= and the payment is checked with Stripe.
// Invited: Rick approved this person and sent a one-time link.
$new = null;
if ($checkout !== '' && !$user) {
  if (!allowed('checkout', client_ip(), 30, 3600)) $error = 'Too many tries. Please wait an hour and try again.';
  else {
    attempt('checkout', client_ip());
    $paid = paid_course_checkout($checkout);
    $existing = $paid ? q("SELECT * FROM users WHERE email = ? AND role = 'student'", [$paid['email']])->fetch() : null;
    if ($paid && $existing && ($existing['pass'] !== '' || !$existing['active'])) {
      $ok = 'You already have an account. Sign in below.';
      $email = $paid['email'];
    } elseif ($paid) $new = $paid;
    else $error = 'We could not confirm this payment automatically. Use "Just paid?" below and we will match it for you.';
  }
} elseif ($invite !== '') {
  $t = find_token($invite, 'student');
  if ($t) $new = ['email' => $t['email'], 'name' => '', 'id' => null];
  else $error = 'This link has expired or was already used. Ask for a new one below.';
}

if ($new && $do === 'create') {
  $error = password_problem(field('p1', 200), field('p2', 200));
  if (!$error) {
    q("INSERT INTO users (email, role, name, source, stripe_session, created) VALUES (?, 'student', ?, ?, ?, ?)
       ON CONFLICT (email, role) DO UPDATE SET stripe_session = COALESCE(users.stripe_session, excluded.stripe_session)",
      [$new['email'], $new['name'], $new['id'] ? 'Stripe' : 'Invited', $new['id'], time()]);
    set_password($new['email'], 'student', field('p1', 200));
    q("DELETE FROM tokens WHERE email = ? AND role = 'student'", [$new['email']]);
    q('DELETE FROM requests WHERE email = ?', [$new['email']]);
    start_session($new['email'], 'student');
    redirect(COURSE_URL);
  }
}

page_top($user ? 'Your course' : 'Course sign-in');

if ($user && !$new): ?>
    <section class="page-hero"><div class="container">
      <p class="kicker"><?= $user['role'] === 'admin' ? 'Owner view' : 'Your course' ?></p>
      <h1>Synthetic Intelligence &amp; Human Integration</h1>
      <form method="post" class="signed-in"><span>Signed in as <?= h($user['email']) ?></span>
        <?php if ($user['role'] === 'admin'): ?><a class="btn btn-ghost" href="/admin/">Admin portal</a>
        <?php else: ?><input type="hidden" name="csrf" value="<?= h($user['csrf']) ?>"><button class="btn btn-ghost" name="do" value="signout">Sign out</button><?php endif ?>
      </form>
    </div></section>
    <?= course_view() ?>
<?php page_bottom('course-full.js?v=20261224a'); exit; endif;

if ($new): ?>
    <div class="container narrow">
      <h1>Create your sign-in</h1>
      <p>Welcome to the course. Choose a password for <strong><?= h($new['email']) ?></strong>. You will use it to open the lessons from any device.</p>
      <?= notice($error) ?>
      <form class="form" method="post" action="<?= COURSE_URL ?>">
        <input type="hidden" name="session_id" value="<?= h($checkout) ?>"><input type="hidden" name="invite" value="<?= h($invite) ?>">
        <input type="hidden" name="email" value="<?= h($new['email']) ?>" autocomplete="username">
        <?= password_fields() ?>
        <div><button class="btn btn-primary" name="do" value="create">Open the course</button></div>
      </form>
    </div>
<?php else: ?>
    <div class="container narrow">
      <h1>The lessons are for enrolled students</h1>
      <p>Sign in to open the full course, or <a href="/curriculum.html">see the overview and enroll</a>.</p>
      <?= notice($error) . notice($ok, 'ok') ?>
      <form class="form" method="post" action="<?= COURSE_URL ?>">
        <?= sign_in_fields($email) ?>
        <div><button class="btn btn-primary" name="do" value="signin">Sign in</button></div>
      </form>
      <details class="panel" <?= $checkout !== '' || $do === 'request' ? 'open' : '' ?>>
        <summary>Just paid, or forgot your password?</summary>
        <p>Enter the email you paid with. We will match your payment and send you a personal link.</p>
        <form method="post" action="<?= COURSE_URL ?>" class="stack">
          <div class="field"><label for="r-name">Name</label><input id="r-name" name="name" autocomplete="name" maxlength="100" required></div>
          <div class="field"><label for="r-email">Email you paid with</label><input id="r-email" name="email" type="email" autocomplete="email" required></div>
          <div><button class="btn btn-ghost" name="do" value="request">Request access</button></div>
        </form>
      </details>
    </div>
<?php endif;
page_bottom();
