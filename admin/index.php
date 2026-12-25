<?php
/** Rick's admin portal: curriculum, payments, customers, appointments, settings. */
require __DIR__ . '/../app/core.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/auth.php';

const TABS = ['home' => 'Overview', 'curriculum' => 'Curriculum', 'payments' => 'Payments', 'students' => 'Customers', 'appointments' => 'Appointments', 'settings' => 'Settings'];
const ICONS = [
  'home' => '<path d="M3 11l9-8 9 8v10h-6v-6H9v6H3z"/>',
  'curriculum' => '<path d="M4 4h6a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H4zM20 4h-6a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6z"/>',
  'payments' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
  'students' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M16 4a4 4 0 0 1 0 8M18 15c2.5.7 4 2.5 4 6"/>',
  'appointments' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
];
const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

$do = $_SERVER['REQUEST_METHOD'] === 'POST' ? field('do') : '';
$me = current_user('admin');
$error = null;

if (!$me) auth_page('admin');

/* ---------- Actions ---------- */

$tab = field('tab', 20, $_REQUEST);
if (!isset(TABS[$tab])) $tab = 'home';
$link = null; // A one-time student link to show once.

if ($do !== '') {
  check_csrf($me);
  $email = norm_email(field('email', 200));
  $done = null;
  switch ($do) {
    case 'signout':
      end_session('admin');
      redirect('/admin/');
    case 'invite': case 'resetlink':
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $error = 'Enter a valid email.'; break; }
      $grants = $do === 'invite';
      if ($grants) q("INSERT INTO users (email, role, name, source, created) VALUES (?, 'student', ?, 'Invited', ?) ON CONFLICT (email, role) DO NOTHING", [$email, field('name', 100), time()]);
      elseif (!q("SELECT 1 FROM users WHERE email = ? AND role = 'student'", [$email])->fetchColumn()) { $error = 'There is no customer account for that email.'; break; }
      q('DELETE FROM requests WHERE email = ?', [$email]);
      $link = ['email' => $email, 'grants' => $grants, 'url' => SITE_URL . HOME['student'] . '?invite=' . make_token($email, 'student', 14, $grants)];
      break;
    case 'dismiss':
      q('DELETE FROM requests WHERE email = ?', [$email]);
      $done = 'Request removed.';
      break;
    case 'grant': case 'revoke':
      q("UPDATE users SET enrolled = ? WHERE email = ? AND role = 'student'", [(int) ($do === 'grant'), $email]);
      if ($do === 'grant') q('DELETE FROM requests WHERE email = ?', [$email]);
      else q("DELETE FROM tokens WHERE email = ? AND role = 'student'", [$email]);
      $done = $do === 'grant' ? 'The course is on for this customer.' : 'The course is off for this customer.';
      break;
    case 'cleartwostep':
      q("UPDATE users SET secret = '', recovery = '[]' WHERE email = ? AND role = 'student'", [$email]);
      q("DELETE FROM sessions WHERE email = ? AND role = 'student'", [$email]);
      $done = 'Two-step was reset. They will set it up again after their password.';
      break;
    case 'cancel':
      q("UPDATE bookings SET status = 'cancelled' WHERE id = ?", [(int) field('id')]);
      $done = 'Appointment cancelled. Let the visitor know, since they are not emailed automatically.';
      break;
    case 'booking':
      $hours = [];
      foreach (DAYS as $n => $name) {
        if (!isset($_POST["on$n"])) continue;
        [$a, $b] = [field("from$n", 5), field("to$n", 5)];
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $a) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $b) || $a >= $b) { $error = "$name: the end time must be after the start time."; break 2; }
        $hours[(string) $n] = [$a, $b];
      }
      $meet = rtrim(strtok(field('meet_link', 200), '?') ?: '', '/');
      $blocked = preg_split('/[\s,]+/', field('blocked', 2000), -1, PREG_SPLIT_NO_EMPTY);
      $minutes = (int) field('minutes');
      $open = isset($_POST['bookings_open']);
      if ($meet !== '' && !valid_meet_link($meet)) $error = 'The Meet link should look like https://meet.google.com/abc-defg-hij.';
      elseif ($open && $meet === '') $error = 'Add your Google Meet link before opening bookings.';
      elseif (array_filter($blocked, fn($d) => !preg_match('/^\d{4}-\d\d-\d\d$/', $d))) $error = 'Write days off like 2026-12-25, separated by commas.';
      elseif ($minutes < 15 || $minutes > 180) $error = 'Session length must be 15 to 180 minutes.';
      if ($error) break;
      save_setting('hours', $hours ?: new stdClass);
      save_setting('meet_link', $meet);
      save_setting('blocked', $blocked);
      save_setting('minutes', $minutes);
      save_setting('notice_hours', max(0, min(336, (int) field('notice_hours'))));
      save_setting('bookings_open', $open);
      publish_booking_state();
      $done = 'Booking settings saved.';
      break;
    case 'stripe':
      $key = field('stripe_key', 300);
      if (!preg_match('/^rk_(live|test)_[A-Za-z0-9]{10,}$/', $key)) { $error = 'Paste a restricted key. It starts with rk_live_.'; break; }
      foreach (['charges', 'invoices', 'checkout/sessions'] as $path) {
        $r = stripe_get($path, ['limit' => 1], $key);
        if (!$r['ok']) { $error = "Stripe did not accept this key for $path: {$r['error']}"; break 2; }
      }
      save_setting('stripe_key', $key);
      $done = 'Stripe is connected.';
      break;
    case 'stripe-off':
      save_setting('stripe_key', '');
      $done = 'Stripe is disconnected.';
      break;
    default:
      [$error, $done] = security_actions($me, $do);
  }
  if ($done) redirect('/admin/?tab=' . $tab . '&saved=' . rawurlencode($done));
}

/* ---------- Page ---------- */

$csrf = '<input type="hidden" name="csrf" value="' . h($me['csrf']) . '"><input type="hidden" name="tab" value="' . h($tab) . '">';
$badge = fn(string $text, string $kind) => '<span class="badge ' . $kind . '">' . h($text) . '</span>';
$person = fn(string $name, string $mail) => ($name !== '' ? '<strong>' . h($name) . '</strong><br>' : '') . ($mail !== '' ? '<a href="mailto:' . h($mail) . '">' . h($mail) . '</a>' : 'No email');
$stripeOn = setting('stripe_key') !== '';
$upcoming = q("SELECT * FROM bookings WHERE status = 'booked' AND start + minutes * 60 > ? ORDER BY start", [time()])->fetchAll();
$requests = q('SELECT * FROM requests ORDER BY created DESC')->fetchAll();
$course = course();

$nav = '';
$waiting = count($requests);
foreach (TABS as $k => $label) {
  $nav .= '<a href="/admin/?tab=' . $k . '"' . ($k === $tab ? ' aria-current="page"' : '') . '><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . ICONS[$k] . '</svg><span>' . $label . '</span>' . ($k === 'students' && $waiting ? '<b class="count">' . $waiting . '</b>' : '') . '</a>';
}
$first = strtok($me['name'], ' ') ?: 'Rick';
$hour = (int) (new DateTimeImmutable('now', tz()))->format('G');
page_top(TABS[$tab] . ' · Admin', $nav, true);
?>
    <div class="shell"><nav class="side" aria-label="Admin"><?= $nav ?><a class="side-out" href="/" target="_blank">View website</a></nav>
    <div class="shell-main admin">
      <div class="admin-head">
        <h1><?= $tab === 'home' ? 'Good ' . ($hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening')) . ', ' . h($first) : TABS[$tab] ?></h1>
        <form method="post" class="signed-in"><?= $csrf ?><span><?= h($me['email']) ?></span><button class="btn btn-ghost" name="do" value="signout">Sign out</button></form>
      </div>
      <?= notice($error) . notice(field('saved', 200, $_GET) ?: null, 'ok') ?>
<?php

function appointment_rows(array $list, callable $person, string $csrf): void { ?>
      <div class="table-wrap"><table>
        <thead><tr><th>When</th><th>Who</th><th>Notes</th><th></th></tr></thead><tbody>
        <?php foreach ($list as $b): ?><tr>
          <td><strong><?= h(local_time($b['start'])) ?></strong><br><?= $b['minutes'] ?> minutes</td>
          <td><?= $person($b['name'], $b['email']) ?><?= $b['phone'] !== '' ? '<br>' . h($b['phone']) : '' ?></td>
          <td><?= nl2br(h($b['note'])) ?></td>
          <td class="actions">
            <a class="btn btn-primary" target="_blank" rel="noopener" href="<?= h($b['meet_link']) ?>">Join Meet</a>
            <a class="btn btn-ghost" target="_blank" rel="noopener" href="<?= h(google_calendar_url($b, 'Intro course session: ' . $b['name'])) ?>">Add to calendar</a>
            <form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="link-btn" name="do" value="cancel">Cancel</button></form>
          </td></tr><?php endforeach ?>
        </tbody></table></div>
<?php }

function stripe_connect_form(string $csrf): void { ?>
      <div class="panel">
        <h2>Connect Stripe</h2>
        <p>Payments and invoices appear here once you connect Stripe with a read-only key.</p>
        <ol>
          <li>Open <a target="_blank" rel="noopener" href="https://dashboard.stripe.com/apikeys/create">Stripe, create a restricted key</a> and name it "Website portal".</li>
          <li>Set these to <strong>Read</strong>: Charges, Invoices, Checkout Sessions. Leave everything else on None.</li>
          <li>Create the key and paste it here. It is stored outside the public website.</li>
        </ol>
        <form method="post" class="stack"><?= $csrf ?>
          <div class="field"><label for="sk">Restricted key</label><input id="sk" name="stripe_key" type="password" autocomplete="off" placeholder="rk_live_…" required></div>
          <div><button class="btn btn-primary" name="do" value="stripe">Connect</button></div>
        </form>
      </div>
<?php }

if ($tab === 'home'):
  $enrolled = (int) q("SELECT COUNT(*) FROM users WHERE role = 'student' AND enrolled = 1")->fetchColumn();
  $recent = q("SELECT * FROM users WHERE role = 'student' ORDER BY created DESC LIMIT 5")->fetchAll();
  $todo = [
    ['Create your admin account with two-step sign-in', true, ''],
    ['Connect Stripe to see payments and let buyers in automatically', $stripeOn, 'payments'],
    ['Add your Google Meet link and hours, then open bookings', (bool) setting('bookings_open'), 'settings'],
  ]; ?>
      <div class="tiles">
        <a class="tile" href="?tab=appointments"><b><?= count($upcoming) ?></b><span>Upcoming appointments</span></a>
        <a class="tile" href="?tab=students"><b><?= $enrolled ?></b><span>Customers with the course</span></a>
        <a class="tile <?= $waiting ? 'hot' : '' ?>" href="?tab=students"><b><?= $waiting ?></b><span>Requests waiting for you</span></a>
        <a class="tile" href="?tab=curriculum"><b><?= count($course['modules'] ?? []) ?></b><span>Lessons, locked to customers</span></a>
      </div>
      <?php if (array_filter($todo, fn($t) => !$t[1])): ?>
      <div class="panel"><h2>Finish setting up</h2><ul class="todo"><?php foreach ($todo as [$text, $is, $to]): ?>
        <li class="<?= $is ? 'done' : '' ?>"><i aria-hidden="true"><?= $is ? '✓' : '' ?></i><?= $is ? '<span>' . $text . '<span class="visually-hidden"> (done)</span></span>' : '<a href="?tab=' . $to . '">' . $text . '</a>' ?></li><?php endforeach ?></ul></div>
      <?php endif ?>
      <h2>Next appointments</h2>
      <?php $upcoming ? appointment_rows(array_slice($upcoming, 0, 5), $person, $csrf) : print('<p class="empty">Nothing booked yet.</p>') ?>
      <h2>Newest customers</h2>
      <?php if (!$recent): ?><p class="empty">No customer accounts yet.</p><?php else: ?><div class="table-wrap"><table><tbody><?php foreach ($recent as $s): ?>
        <tr><td><?= $person($s['name'], $s['email']) ?></td><td><?= h($s['phone']) ?></td><td><?= $s['enrolled'] ? $badge('Has the course', 'good') : $badge('No course yet', 'off') ?></td><td class="num"><?= h(local_time($s['created'], 'M j, Y')) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>

<?php elseif ($tab === 'curriculum'): ?>
      <p class="sub"><?= h($course['edition'] ?? '') ?>, last updated <?= h($course['updated'] ?? 'unknown') ?>. Only you and enrolled students can open these lessons. Weekly changes arrive by email for your approval.</p>
      <?= course_view() ?>

<?php elseif ($tab === 'payments'):
  if (!$stripeOn) stripe_connect_form($csrf);
  else {
    $charges = stripe_get('charges', ['limit' => 100]);
    $invoices = stripe_get('invoices', ['limit' => 100]); ?>
      <p class="sub">Straight from Stripe, newest first, up to the latest 100 of each. <a target="_blank" rel="noopener" href="https://dashboard.stripe.com/payments">Open Stripe</a></p>
      <h2>Payments</h2>
      <?php if (!$charges['ok']) echo notice($charges['error']);
      elseif (!$charges['data']['data']) echo '<p class="empty">No payments yet.</p>';
      else { ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>Customer</th><th>For</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($charges['data']['data'] as $c):
          $state = $c['refunded'] ? ['Refunded', 'off'] : ($c['amount_refunded'] > 0 ? ['Part refunded', 'warn'] : ($c['status'] === 'succeeded' ? ['Paid', 'good'] : ($c['status'] === 'pending' ? ['Pending', 'warn'] : ['Failed', 'bad']))); ?>
        <tr><td><?= h(local_time($c['created'], 'M j, Y')) ?></td>
          <td><?= $person((string) ($c['billing_details']['name'] ?? ''), (string) ($c['billing_details']['email'] ?? $c['receipt_email'] ?? '')) ?></td>
          <td><?= h($c['description'] ?? '') ?></td>
          <td class="num"><?= h(money($c['amount'], $c['currency'])) ?></td><td><?= $badge(...$state) ?></td>
          <td><?php if (!empty($c['receipt_url'])): ?><a target="_blank" rel="noopener" href="<?= h($c['receipt_url']) ?>">Receipt</a><?php endif ?></td></tr>
        <?php endforeach ?></tbody></table></div><?php } ?>
      <h2>Invoices</h2>
      <?php if (!$invoices['ok']) echo notice($invoices['error']);
      elseif (!$invoices['data']['data']) echo '<p class="empty">No invoices yet. Invoices you create in Stripe show up here.</p>';
      else { $kinds = ['paid' => 'good', 'open' => 'warn', 'draft' => 'off', 'void' => 'off', 'uncollectible' => 'bad']; ?>
      <div class="table-wrap"><table><thead><tr><th>Date</th><th>Number</th><th>Customer</th><th class="num">Total</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($invoices['data']['data'] as $i): $s = (string) ($i['status'] ?? 'draft'); ?>
        <tr><td><?= h(local_time($i['created'], 'M j, Y')) ?></td><td><?= h($i['number'] ?? 'Draft') ?></td>
          <td><?= $person((string) ($i['customer_name'] ?? ''), (string) ($i['customer_email'] ?? '')) ?></td>
          <td class="num"><?= h(money($i['total'], $i['currency'])) ?></td><td><?= $badge(ucfirst($s), $kinds[$s] ?? 'off') ?></td>
          <td><?php if (!empty($i['hosted_invoice_url'])): ?><a target="_blank" rel="noopener" href="<?= h($i['hosted_invoice_url']) ?>">View</a><?php endif ?></td></tr>
        <?php endforeach ?></tbody></table></div><?php }
  } ?>

<?php elseif ($tab === 'students'):
  if ($link): $body = $link['grants']
      ? "Hi,\n\nThank you for enrolling. Open your personal link to start the course:\n\n{$link['url']}\n\nThe link works once and expires in 14 days.\n\nBradford Communications"
      : "Hi,\n\nUse this link to choose a new password:\n\n{$link['url']}\n\nThe link works once and expires in 14 days.\n\nBradford Communications"; ?>
      <div class="panel good"><h2>Send this link to <?= h($link['email']) ?></h2>
        <p><?= $link['grants'] ? 'It opens the course for them once they sign in or create an account.' : 'It lets them choose a new password.' ?> It works once, expires in 14 days, and is shown only now.</p>
        <p><input class="copy" readonly value="<?= h($link['url']) ?>" aria-label="Personal link" data-select></p>
        <a class="btn btn-primary" href="mailto:<?= h($link['email']) ?>?<?= h(http_build_query(['subject' => $link['grants'] ? 'Your course access' : 'Your new password link', 'body' => $body], '', '&', PHP_QUERY_RFC3986)) ?>">Write the email</a></div>
  <?php endif;
  if ($requests): ?>
      <h2>Waiting for you</h2>
      <p class="sub">Customers type their own email, and it is not checked. Find the payment under <a href="?tab=payments">Payments</a> first. If you do not know the person, send the link to the email on the payment, because only its owner can open it.</p>
      <div class="table-wrap"><table><tbody><?php foreach ($requests as $r): $pay = $r['kind'] === 'access'; $to = $pay && $r['paid_with'] !== '' ? $r['paid_with'] : $r['email']; ?><tr>
        <td><?= $person($r['name'], $r['email']) ?></td><td><?= $pay ? 'Says they paid' . ($r['paid_with'] !== '' ? ' as<br>' . h($r['paid_with']) : '') : 'Cannot sign in' ?></td><td><?= h(local_time($r['created'], 'M j, g:i A')) ?></td>
        <td class="actions"><form method="post"><?= $csrf ?><input type="hidden" name="email" value="<?= h($r['email']) ?>"><input type="hidden" name="name" value="<?= h($r['name']) ?>">
          <?php if ($pay): ?><button class="btn btn-primary" name="do" value="grant">Give the course</button>
          <?php else: ?><button class="btn btn-primary" name="do" value="resetlink">Password link</button> <button class="btn btn-ghost" name="do" value="cleartwostep">Reset two-step</button><?php endif ?>
          <button class="link-btn" name="do" value="dismiss">Dismiss</button></form></td></tr><?php endforeach ?></tbody></table></div>
  <?php endif; $list = q("SELECT * FROM users WHERE role = 'student' ORDER BY created DESC")->fetchAll(); ?>
      <h2>Customers</h2>
      <?php if (!$list): ?><p class="empty">No customer accounts yet. People create one at <a href="/account/" target="_blank">bradfordcomm.com/account</a>.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>Customer</th><th>Phone</th><th>Joined</th><th>Two-step</th><th>Course</th><th></th></tr></thead><tbody><?php foreach ($list as $s): ?><tr>
        <td><?= $person($s['name'], $s['email']) ?></td><td><?= $s['phone'] !== '' ? '<a href="tel:' . h(preg_replace('/[^\d+]/', '', $s['phone'])) . '">' . h($s['phone']) . '</a>' : '' ?></td>
        <td><?= h(local_time($s['created'], 'M j, Y')) ?><br><small><?= h($s['source']) ?></small></td>
        <td><?= $s['pass'] === '' ? $badge('Invited', 'warn') : ($s['secret'] === '' ? $badge('Not set up', 'warn') : $badge('On', 'good')) ?></td>
        <td><?= $s['enrolled'] ? $badge('Yes', 'good') : $badge('No', 'off') ?></td>
        <td class="actions"><form method="post"><?= $csrf ?><input type="hidden" name="email" value="<?= h($s['email']) ?>">
          <?php if ($s['enrolled']): ?><button class="link-btn" name="do" value="revoke">Turn course off</button>
          <?php elseif ($s['pass'] !== ''): ?><button class="btn btn-ghost" name="do" value="grant">Give the course</button>
          <?php else: ?><button class="btn btn-ghost" name="do" value="invite">New link</button><?php endif ?></form>
          <?php if ($s['pass'] !== ''): ?><details class="more"><summary>More</summary><form method="post"><?= $csrf ?><input type="hidden" name="email" value="<?= h($s['email']) ?>">
            <button class="link-btn" name="do" value="resetlink">Password link</button> <button class="link-btn" name="do" value="cleartwostep">Reset two-step</button></form></details><?php endif ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
      <div class="panel"><h2>Invite someone to the course</h2><p class="sub">Makes a personal link that opens the full course without paying online.</p>
        <form method="post" class="stack"><?= $csrf ?><div class="form-row">
          <div class="field"><label for="n">Name</label><input id="n" name="name" maxlength="100"></div>
          <div class="field"><label for="e">Email</label><input id="e" name="email" type="email" required></div></div>
          <div><button class="btn btn-primary" name="do" value="invite">Create their link</button></div></form></div>

<?php elseif ($tab === 'appointments'):
  $m = field('m', 7, $_GET);
  $month = new DateTimeImmutable((preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? $m : (new DateTimeImmutable('now', tz()))->format('Y-m')) . '-01', tz());
  $next = $month->modify('+1 month');
  $by = [];
  foreach (q("SELECT * FROM bookings WHERE status = 'booked' AND start >= ? AND start < ? ORDER BY start", [$month->getTimestamp(), $next->getTimestamp()]) as $b) $by[(int) local_time($b['start'], 'j')][] = $b;
  $today = (new DateTimeImmutable('now', tz()))->format('Y-m-d'); ?>
      <p class="sub"><?= setting('bookings_open') ? 'Bookings are open.' : 'Bookings are closed to visitors.' ?> Times are Mountain. <a href="/book.php" target="_blank">See the booking page</a> or <a href="?tab=settings">change your hours</a>.</p>
      <div class="month"><div class="cal-head"><a class="btn btn-ghost" href="?tab=appointments&amp;m=<?= $month->modify('-1 month')->format('Y-m') ?>" aria-label="Previous month">‹</a>
        <h2><?= $month->format('F Y') ?></h2><a class="btn btn-ghost" href="?tab=appointments&amp;m=<?= $next->format('Y-m') ?>" aria-label="Next month">›</a></div>
        <div class="month-grid"><?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d) echo "<span class=\"dow\">$d</span>";
          echo str_repeat('<div class="blank"></div>', (int) $month->format('w'));
          for ($n = 1; $n <= (int) $month->format('t'); $n++):
            $is = $month->format('Y-m-') . sprintf('%02d', $n) === $today; ?>
          <div class="cell<?= $is ? ' today' : '' ?>"><span><?= $n ?></span><?php foreach ($by[$n] ?? [] as $b): ?><i title="<?= h($b['email']) ?>"><?= h(local_time($b['start'], 'g:i A')) ?> <?= h($b['name']) ?></i><?php endforeach ?></div>
          <?php endfor; echo str_repeat('<div class="blank"></div>', (7 - ((int) $month->format('w') + (int) $month->format('t')) % 7) % 7) ?></div></div>
      <h2>Upcoming</h2>
      <?php $upcoming ? appointment_rows($upcoming, $person, $csrf) : print('<p class="empty">Nothing booked yet.</p>') ?>

<?php else: $hours = (array) setting('hours'); $posted = $do === 'booking'; ?>
      <div class="panel"><h2>Intro session booking</h2>
        <form method="post" class="stack"><?= $csrf ?>
          <div class="field"><label for="meet">Your Google Meet link</label>
            <input id="meet" name="meet_link" value="<?= h($posted ? field('meet_link') : setting('meet_link')) ?>" placeholder="https://meet.google.com/abc-defg-hij">
            <small>Open <a target="_blank" rel="noopener" href="https://meet.google.com/">Google Meet</a>, choose New meeting, then "Create a meeting for later", and paste the link. Every session uses it.</small></div>
          <fieldset><legend>Hours (Mountain time)</legend>
            <?php foreach (DAYS as $n => $name): $r = $posted ? (isset($_POST["on$n"]) ? [field("from$n"), field("to$n")] : null) : ($hours[$n] ?? null); ?>
            <div class="hours"><label><input type="checkbox" name="on<?= $n ?>" <?= $r ? 'checked' : '' ?>> <?= $name ?></label>
              <input type="time" name="from<?= $n ?>" value="<?= h($r[0] ?? '10:00') ?>" aria-label="<?= $name ?> from"> to <input type="time" name="to<?= $n ?>" value="<?= h($r[1] ?? '16:00') ?>" aria-label="<?= $name ?> until"></div>
            <?php endforeach ?></fieldset>
          <div class="form-row">
            <div class="field"><label for="min">Session length (minutes)</label><input id="min" name="minutes" type="number" min="15" max="180" step="5" value="<?= (int) ($posted ? field('minutes') : setting('minutes')) ?>"></div>
            <div class="field"><label for="not">Shortest notice (hours)</label><input id="not" name="notice_hours" type="number" min="0" max="336" value="<?= (int) ($posted ? field('notice_hours') : setting('notice_hours')) ?>"></div></div>
          <div class="field"><label for="off">Days off</label><input id="off" name="blocked" value="<?= h($posted ? field('blocked', 2000) : implode(', ', setting('blocked'))) ?>" placeholder="2026-12-25, 2027-01-01"></div>
          <label class="check"><input type="checkbox" name="bookings_open" <?= ($posted ? isset($_POST['bookings_open']) : setting('bookings_open')) ? 'checked' : '' ?>> Open for bookings. This also shows the booking button on the website.</label>
          <div><button class="btn btn-primary" name="do" value="booking">Save</button></div>
        </form></div>
      <?php if ($stripeOn): ?><div class="panel"><h2>Stripe</h2><p>Connected with a read-only key.</p>
        <form method="post"><?= $csrf ?><button class="btn btn-ghost" name="do" value="stripe-off">Disconnect</button></form></div><?php else: stripe_connect_form($csrf); endif ?>
      <?php security_panel($me, $csrf) ?>
<?php endif ?>
    </div></div>
<?php page_bottom($tab === 'curriculum' ? 'course-full.js?v=20261225b' : 'account.js?v=20261225b');
