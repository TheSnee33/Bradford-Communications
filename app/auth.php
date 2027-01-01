<?php
/**
 * Create account, sign in and two-step verification.
 *
 * Admin and customer accounts are separate: they have their own pages, cookies
 * and rows, even for the same email. Both always need a password and a code.
 * Nobody is signed in until the second step is done.
 */
require_once __DIR__ . '/totp.php';

const STEP_MINUTES = 20;
// Setting up the authenticator app can mean installing it first.
const SETUP_MINUTES = 60;

function step_cookie(string $role): string { return 'bc_step_' . $role; }

/** Remembers a half-finished sign-in or sign-up in this browser. */
function start_step(string $role, string $email, string $kind, array $data = []): void {
  $t = bin2hex(random_bytes(24));
  q('DELETE FROM pending WHERE expires < ?', [time()]);
  q('INSERT INTO pending (hash, email, role, kind, data, expires) VALUES (?, ?, ?, ?, ?, ?)',
    [hash('sha256', $t), $email, $role, $kind, json_encode($data), time() + ($kind === 'code' ? STEP_MINUTES : SETUP_MINUTES) * 60]);
  setcookie(step_cookie($role), $t, ['expires' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
}

function get_step(string $role): ?array {
  $t = $_COOKIE[step_cookie($role)] ?? '';
  if (!is_string($t) || $t === '') return null;
  $p = q('SELECT * FROM pending WHERE hash = ? AND role = ? AND expires > ?', [hash('sha256', $t), $role, time()])->fetch();
  if (!$p) return null;
  $p['data'] = json_decode($p['data'], true);
  return $p;
}

function end_step(string $role): void {
  $t = $_COOKIE[step_cookie($role)] ?? '';
  if (is_string($t)) q('DELETE FROM pending WHERE hash = ?', [hash('sha256', $t)]);
  setcookie(step_cookie($role), '', ['expires' => 1, 'path' => '/']);
}

function clean_phone(string $v): ?string {
  $digits = preg_replace('/\D/', '', $v);
  if (strlen($digits) < 10 || strlen($digits) > 15 || preg_match('/[^\d\s().+\-]/', $v)) return null;
  if (strlen($digits) === 11 && $digits[0] === '1') $digits = substr($digits, 1);
  return strlen($digits) === 10 ? sprintf('(%s) %s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6)) : '+' . $digits;
}

/** Full address for the next page, keeping a checkout or invite in play. */
function auth_url(string $role, array $params = []): string {
  $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
  return HOME[$role] . ($params ? '?' . http_build_query($params) : '');
}

/** Runs the whole signed-out experience for one role, then exits. */
function auth_page(string $role): never {
  $post = $_SERVER['REQUEST_METHOD'] === 'POST';
  $do = $post ? field('auth') : '';
  $email = norm_email(field('email', 200));
  $checkout = field('session_id', 220, $_REQUEST);
  // The owner can paste either the setup code or the whole setup link.
  $invite = preg_match('/[0-9a-f]{48}/', field($role === 'admin' ? 'setup' : 'invite', 400, $_REQUEST), $m) ? $m[0] : '';
  $carry = ['session_id' => $checkout, ($role === 'admin' ? 'setup' : 'invite') => $invite];
  $error = $ok = null;

  $token = $invite !== '' ? find_token($invite, $role) : null;
  if (!$token && ($invite !== '' || field('setup', 400, $_GET) !== '')) {
    $error = 'That link has expired or was already used. If you already made a password, sign in below.';
    $carry = ['session_id' => $checkout];
  }
  $exists = fn(string $e) => (bool) q("SELECT 1 FROM users WHERE email = ? AND role = ? AND pass != ''", [$e, $role])->fetchColumn();

  if ($do === 'restart') { end_step($role); redirect(HOME[$role]); }

  if ($do === 'signin') {
    $u = check_password($email, field('password', 200), $role);
    if (is_string($u)) $error = $u;
    else {
      $next = auth_url($role, $carry);
      if ($u['secret'] !== '') start_step($role, $email, 'code', ['next' => $next]);
      else start_step($role, $email, 'enroll', ['secret' => new_secret(), 'name' => $u['name'], 'phone' => $u['phone']]);
      redirect(HOME[$role] . '?step=1');
    }
  }

  // Create an account. Admins need the one-time setup code, which fixes the email.
  $paid = null;
  if ($role === 'student' && $checkout !== '') {
    if (allowed('checkout', client_ip(), 30, 3600)) { attempt('checkout', client_ip()); $paid = paid_course_checkout($checkout); }
    if (!$paid) $ok = 'We could not match your payment automatically yet. Create your account or sign in, and we will match it for you.';
  }
  $fixed = $token['email'] ?? '';
  if ($do === 'create') {
    if ($fixed !== '') $email = $fixed;
    $name = field('name', 100);
    $phone = clean_phone(field('phone', 40));
    if ($role === 'admin' && !$token) $error ??= 'Enter the setup code from your project thread.';
    elseif (!allowed('create', client_ip(), 15, 3600)) $error = 'Too many tries. Please wait an hour and try again.';
    elseif ($name === '') $error = 'Please enter your name.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a valid email.';
    elseif (!$phone) $error = 'Please enter a phone number with its area code.';
    elseif ($error = password_problem(field('password', 200))) { /* shown below */ }
    elseif (!$token && $exists($email)) $error = 'There is already an account for this email. Sign in instead.';
    else {
      attempt('create', client_ip());
      start_step($role, $email, 'create', ['secret' => new_secret(), 'name' => $name, 'phone' => $phone,
        'pass' => password_hash(field('password', 200), PASSWORD_DEFAULT), 'token' => $invite, 'checkout' => $paid['id'] ?? '']);
      redirect(HOME[$role] . '?step=1');
    }
  }

  // An approved customer who already has an account: new password, same authenticator.
  if ($do === 'reset' && $role === 'student' && $token && $exists($fixed)) {
    $error = password_problem(field('password', 200));
    if (!$error) {
      set_password($fixed, $role, field('password', 200));
      if ($token['grants']) q("UPDATE users SET enrolled = 1 WHERE email = ? AND role = 'student'", [$fixed]);
      q('DELETE FROM tokens WHERE hash = ?', [$token['hash']]);
      redirect(HOME[$role] . '?reset=1');
    }
  }

  if ($do === 'help' && $role === 'student') {
    $name = field('name', 100);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter your name and account email.';
    elseif (!allowed('request', client_ip(), 5, 86400)) $error = 'Too many requests today. Please email contact@bradfordcomm.com.';
    else {
      attempt('request', client_ip());
      q("INSERT INTO requests (email, name, created, kind) VALUES (?, ?, ?, 'reset') ON CONFLICT (email) DO UPDATE SET name = excluded.name, created = excluded.created, kind = 'reset'", [$email, $name, time()]);
      $ok = 'Thank you. If there is an account for that email, you will be sent a link to get back in.';
    }
  }

  $step = get_step($role);
  if ($step && ($do === 'confirm' || $do === 'code')) {
    if ($step['tries'] >= 8) { end_step($role); $step = null; $error = 'Too many wrong codes. Please start again.'; }
    elseif ($do === 'code' && $step['kind'] === 'code') {
      if (check_second_step($step['email'], $role, field('code', 40))) {
        end_step($role);
        q('DELETE FROM attempts WHERE what = ? AND who = ?', ['login-' . $role, $step['email']]);
        start_session($step['email'], $role);
        redirect($step['data']['next']);
      }
      $error = 'That code did not work. Wait for a new one and try again.';
    } elseif ($do === 'confirm' && $step['kind'] !== 'code') {
      if (totp_step($step['data']['secret'], preg_replace('/\s+/', '', field('code', 40)))) {
        [$codes, $error] = finish_enrollment($step);
        end_step($role);
        if ($codes) backup_codes_page($role, $step, $codes);
        $step = null;
      } else $error = 'That code did not match. Check that you scanned the picture above, then type the newest code.';
    }
    if ($step) q('UPDATE pending SET tries = tries + 1 WHERE hash = ?', [$step['hash']]);
  }

  if ($step && ($do === 'confirm' || $do === 'code' || isset($_GET['step']))) {
    $step['kind'] === 'code' ? code_view($role, $step, $error) : enroll_view($role, $step, $error);
  }
  if (isset($_GET['step']) && !$error) $error = 'That took too long, so please start again.';
  if (isset($_GET['reset'])) $ok = 'Your new password is saved. Sign in to continue.';

  if ($role === 'student' && $token && $exists($fixed) && !isset($_GET['signin']) && $do !== 'signin') reset_view($fixed, $invite, $error);
  if ($do === 'create' || ($token && !isset($_GET['signin']) && $do !== 'signin') || isset($_GET['create']) || ($paid && $do !== 'signin' && !$exists($paid['email']))) {
    create_view($role, $fixed, $fixed ?: ($email ?: ($paid['email'] ?? '')), $paid, $carry, $error, $ok);
  }
  sign_in_view($role, $email ?: ($paid['email'] ?? ''), $carry, $error, $ok);
}

/** Saves the account once its first code is confirmed. @return array{0: ?array, 1: ?string} */
function finish_enrollment(array $p): array {
  [$email, $role, $d] = [$p['email'], $p['role'], $p['data']];
  [$codes, $hashes] = new_backup_codes();
  if ($p['kind'] === 'create') {
    $token = $d['token'] !== '' ? find_token($d['token'], $role) : null;
    $taken = q("SELECT 1 FROM users WHERE email = ? AND role = ? AND pass != ''", [$email, $role])->fetchColumn();
    if (($d['token'] !== '' || $role === 'admin') && (!$token || $token['email'] !== $email)) return [null, 'That link has expired or was already used.'];
    if (!$token && $taken) return [null, 'There is already an account for this email. Sign in instead.'];
    q("INSERT INTO users (email, role, name, phone, pass, secret, recovery, enrolled, source, created) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
       ON CONFLICT (email, role) DO UPDATE SET name = excluded.name, phone = excluded.phone, pass = excluded.pass, secret = excluded.secret,
         recovery = excluded.recovery, last_step = 0, enrolled = MAX(enrolled, excluded.enrolled)",
      [$email, $role, $d['name'], $d['phone'], $d['pass'], $d['secret'], $hashes,
        (int) ($role === 'student' && $token && $token['grants']), $token ? 'Invited' : 'Signed up', time()]);
    if ($token) q('DELETE FROM tokens WHERE hash = ?', [$token['hash']]);
    if ($d['checkout'] !== '') claim_checkout($email, $d['checkout']);
  } else { // Two-step added to, or moved for, an existing account.
    q('UPDATE users SET secret = ?, recovery = ?, last_step = 0 WHERE email = ? AND role = ?', [$d['secret'], $hashes, $email, $role]);
    if ($p['kind'] === 'enroll') {
      $phone = clean_phone(field('phone', 40));
      q('UPDATE users SET name = ?, phone = ? WHERE email = ? AND role = ?', [field('name', 100) ?: $d['name'], $phone ?? $d['phone'], $email, $role]);
    }
  }
  q('DELETE FROM sessions WHERE email = ? AND role = ?', [$email, $role]);
  return [$codes, null];
}

/* ---------- Screens ---------- */

function auth_top(string $role, string $title, int $at = 0): void {
  page_top($title);
  $admin = $role === 'admin';
  echo '<div class="container auth-wrap"><div class="auth"><aside class="auth-side"><p class="kicker">' . ($admin ? 'Owner access' : 'Your account') . '</p><p class="auth-big">'
    . ($admin ? 'Run the business from one place.' : 'Your course, your sessions, one sign-in.') . '</p><ul>'
    . implode('', array_map(fn($t) => '<li>' . $t . '</li>', $admin
      ? ['Curriculum and customers', 'Payments and invoices', 'Google Meet appointments'] : ['All 21 lessons in 8 parts', 'Intro sessions over Google Meet', 'Protected with two-step sign-in']))
    . '</ul></aside><div class="auth-main">';
  if ($at) {
    echo '<ol class="steps">';
    foreach (['Your details', 'Two-step', 'Backup codes'] as $i => $label) {
      echo '<li class="' . ($i + 1 < $at ? 'done' : ($i + 1 === $at ? 'now' : '')) . '"' . ($i + 1 === $at ? ' aria-current="step"' : '') . '><b>' . ($i + 1) . '</b>' . $label . '</li>';
    }
    echo '</ol>';
  }
}

function auth_bottom(): never { echo '</div></div></div>'; page_bottom('account.js?v=20261226a'); exit; }

function hidden(array $fields): string {
  $out = '';
  foreach ($fields as $k => $v) if ($v !== '') $out .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
  return $out;
}

function code_input(string $label = '6-digit code'): string {
  return '<div class="field"><label for="code">' . $label . '</label><input id="code" name="code" class="code" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="14" required autofocus></div>';
}

function password_input(bool $new, string $label = 'Password'): string {
  return '<div class="field"><label for="password">' . $label . '</label><span class="pw"><input id="password" name="password" type="password" autocomplete="' . ($new ? 'new-password' : 'current-password') . '"'
    . ($new ? ' minlength="' . MIN_PASSWORD . '" maxlength="72" aria-describedby="pw-help"' : '') . ' required><button type="button" data-show="password" aria-pressed="false">Show</button></span>'
    . ($new ? '<small id="pw-help">At least ' . MIN_PASSWORD . ' characters. In Chrome, click the box and choose "Use strong password" to have Google make and save one.</small>' : '') . '</div>';
}

function sign_in_view(string $role, string $email, array $carry, ?string $error, ?string $ok): never {
  auth_top($role, $role === 'admin' ? 'Admin sign-in' : 'Sign in');
  $create = auth_url($role, ['create' => '1'] + $carry); ?>
    <h1><?= $role === 'admin' ? 'Admin sign-in' : 'Sign in' ?></h1>
    <?= notice($error) . notice($ok, 'ok') ?>
    <?php if ($role === 'student' && $error): ?><p class="hint">Are you the site owner? Your sign-in is separate: <a href="<?= HOME['admin'] ?>">go to the admin sign-in</a>.</p><?php endif ?>
    <form class="stack" method="post" action="<?= HOME[$role] ?>">
      <?= hidden($carry) ?>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" value="<?= h($email) ?>" required></div>
      <?= password_input(false) ?>
      <button class="btn btn-primary wide" name="auth" value="signin">Continue</button>
      <p class="hint">Next, you will enter a code from your authenticator app.</p>
    </form>
    <div class="auth-alt"><span>First time here?</span><a class="btn btn-ghost wide" href="<?= h($create) ?>"><?= $role === 'admin' ? 'Create your admin account' : 'Create an account' ?></a></div>
    <?php if ($role === 'student'): ?>
    <details class="quiet"><summary>Forgot your password or lost your phone?</summary>
      <form method="post" class="stack" action="<?= HOME[$role] ?>">
        <div class="field"><label for="h-name">Name</label><input id="h-name" name="name" autocomplete="name" maxlength="100" required></div>
        <div class="field"><label for="h-email">Account email</label><input id="h-email" name="email" type="email" autocomplete="email" required></div>
        <div><button class="btn btn-ghost" name="auth" value="help">Ask for help</button></div>
      </form></details>
    <p class="hint">Site owner? <a href="<?= HOME['admin'] ?>">Go to the admin sign-in</a></p>
    <?php else: ?>
    <p class="hint">Password not working, or lost your phone? Ask for a new setup link. It replaces both your password and your authenticator.</p>
    <?php endif;
  auth_bottom();
}

function create_view(string $role, string $fixed, string $email, ?array $paid, array $carry, ?string $error, ?string $ok): never {
  auth_top($role, 'Create your account', 1);
  $admin = $role === 'admin';
  if ($admin && $fixed === '') { ?>
    <h1>Create your admin account</h1>
    <?= notice($error) ?>
    <p>Only the owner can make an admin account. Paste the setup link from your project, or its code.</p>
    <form class="stack" method="get" action="<?= HOME[$role] ?>">
      <div class="field"><label for="setup">Setup link or code</label><input id="setup" name="setup" autocomplete="off" required></div>
      <button class="btn btn-primary wide">Continue</button>
    </form>
    <p class="hint">Already have an account? <a href="<?= HOME[$role] ?>">Sign in</a></p>
  <?php auth_bottom(); } ?>
    <h1><?= $admin ? 'Create your admin account' : 'Create your account' ?></h1>
    <?= notice($error) . notice($paid ? 'Payment received. Create your account to open the course.' : $ok, 'ok') ?>
    <form class="stack" method="post" action="<?= HOME[$role] ?>">
      <?= hidden($carry) ?>
      <div class="form-row">
        <div class="field"><label for="name">Full name</label><input id="name" name="name" autocomplete="name" maxlength="100" value="<?= h(field('name', 100) ?: ($paid['name'] ?? '')) ?>" required></div>
        <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="<?= h(field('phone', 40)) ?>" required></div>
      </div>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" value="<?= h($email) ?>" <?= $fixed !== '' ? 'readonly' : '' ?> required></div>
      <?= password_input(true) ?>
      <button class="btn btn-primary wide" name="auth" value="create">Continue to two-step</button>
    </form>
    <p class="hint">Already have an account? <a href="<?= h(auth_url($role, $admin ? [] : $carry)) ?>">Sign in</a></p>
<?php auth_bottom(); }

function reset_view(string $email, string $invite, ?string $error): never {
  auth_top('student', 'Choose a new password'); ?>
    <h1>Choose a new password</h1>
    <?= notice($error) ?>
    <form class="stack" method="post" action="<?= HOME['student'] ?>">
      <?= hidden(['invite' => $invite]) ?>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" value="<?= h($email) ?>" readonly></div>
      <?= password_input(true, 'New password') ?>
      <button class="btn btn-primary wide" name="auth" value="reset">Save password</button>
    </form>
    <p class="hint">Remember it after all? <a href="<?= h(auth_url('student', ['invite' => $invite, 'signin' => '1'])) ?>">Sign in</a></p>
<?php auth_bottom(); }

function enroll_view(string $role, array $p, ?string $error): never {
  $d = $p['data'];
  $uri = 'otpauth://totp/' . rawurlencode('Bradford Communications' . ($role === 'admin' ? ' Admin' : '') . ':' . $p['email'])
    . '?' . http_build_query(['secret' => $d['secret'], 'issuer' => 'Bradford Communications' . ($role === 'admin' ? ' Admin' : '')], '', '&', PHP_QUERY_RFC3986);
  auth_top($role, 'Set up two-step sign-in', 2); ?>
    <h1>Set up two-step sign-in</h1>
    <?= notice($error) ?>
    <ol class="how">
      <li>Get <strong>Google Authenticator</strong> on your phone: <a target="_blank" rel="noopener" href="https://apps.apple.com/app/google-authenticator/id388497605">iPhone</a> or <a target="_blank" rel="noopener" href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2">Android</a>. It is free. Any authenticator app works.</li>
      <li>In the app, tap <strong>+</strong>, then <strong>Scan a QR code</strong>, and point it here.</li>
      <li>Type the 6 digits the app shows.</li>
    </ol>
    <div class="qr-row"><div class="qr" data-qr="<?= h($uri) ?>"></div>
      <div><p>On your phone right now? <a href="<?= h($uri) ?>">Open in your authenticator app</a>.</p>
        <p class="hint">Can't scan? Enter this key by hand:<br><code><?= h(trim(chunk_split($d['secret'], 4, ' '))) ?></code></p></div></div>
    <form class="stack" method="post" action="<?= HOME[$role] ?>">
      <?php if ($p['kind'] === 'enroll' && ($d['name'] === '' || $d['phone'] === '')): ?><div class="form-row">
        <div class="field"><label for="name">Full name</label><input id="name" name="name" autocomplete="name" maxlength="100" value="<?= h($d['name']) ?>" required></div>
        <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="<?= h($d['phone']) ?>" required></div></div><?php endif ?>
      <?= code_input('6-digit code from the app') ?>
      <button class="btn btn-primary wide" name="auth" value="confirm">Confirm code</button>
    </form>
    <?= restart_form($role) ?>
<?php auth_bottom(); }

function code_view(string $role, array $p, ?string $error): never {
  auth_top($role, 'Enter your code'); ?>
    <h1>Enter your code</h1>
    <p>Open your authenticator app and type the 6 digits for Bradford Communications<?= $role === 'admin' ? ' Admin' : '' ?>. Signing in as <strong><?= h($p['email']) ?></strong>.</p>
    <?= notice($error) ?>
    <form class="stack" method="post" action="<?= HOME[$role] ?>">
      <?= code_input() ?>
      <button class="btn btn-primary wide" name="auth" value="code">Sign in</button>
    </form>
    <p class="hint">No phone? Type one of your backup codes instead.</p>
    <?= restart_form($role) ?>
<?php auth_bottom(); }

function restart_form(string $role): string {
  return '<form method="post" action="' . HOME[$role] . '"><button class="link-btn" name="auth" value="restart">Start over</button></form>';
}

function backup_codes_page(string $role, array $p, array $codes): never {
  auth_top($role, 'Save your backup codes', 3); ?>
    <h1>Save your backup codes</h1>
    <?= notice($p['kind'] === 'create' ? 'Your account is ready.' : 'Two-step sign-in is set up.', 'ok') ?>
    <p>If you lose your phone, each of these gets you in once. Keep them somewhere safe. This is the only time they are shown.</p>
    <ul class="codes" id="codes"><?php foreach ($codes as $c) echo "<li><code>$c</code></li>" ?></ul>
    <div class="cta-row left"><button type="button" class="btn btn-ghost" data-copy="codes">Copy</button><button type="button" class="btn btn-ghost" data-save="codes">Download</button></div>
    <label class="check"><input type="checkbox" id="saved"> I saved my backup codes</label>
    <a class="btn btn-primary wide" id="onward" href="<?= HOME[$role] ?>">Go to sign in</a>
<?php auth_bottom(); }

/* ---------- Your details and security, for signed-in people ---------- */

/** Handles the forms in security_panel(). @return array{0: ?string, 1: ?string} error, success */
function security_actions(array $me, string $do): array {
  [$email, $role] = [$me['email'], $me['role']];
  if ($do === 'details') {
    $phone = clean_phone(field('phone', 40));
    if (field('name', 100) === '' || !$phone) return ['Enter your name and a phone number with its area code.', null];
    q('UPDATE users SET name = ?, phone = ? WHERE email = ? AND role = ?', [field('name', 100), $phone, $email, $role]);
    return [null, 'Your details are saved.'];
  }
  if (!in_array($do, ['password', 'newphone', 'newcodes'], true)) return [null, null];
  if ($do === 'password' && ($bad = password_problem(field('password', 200)))) return [$bad, null];
  $u = check_password($email, field('current', 200), $role);
  if (is_string($u)) return [$u === 'That email and password do not match.' ? 'Your current password is not right.' : $u, null];
  if (!check_second_step($email, $role, field('code', 40))) return ['That code did not work. Wait for a new one and try again.', null];
  if ($do === 'password') {
    set_password($email, $role, field('password', 200));
    start_session($email, $role);
    return [null, 'Password changed. Your other devices have been signed out.'];
  }
  if ($do === 'newcodes') {
    [$codes, $hashes] = new_backup_codes();
    q('UPDATE users SET recovery = ? WHERE email = ? AND role = ?', [$hashes, $email, $role]);
    backup_codes_page($role, ['kind' => 'codes'], $codes);
  }
  end_session($role);
  start_step($role, $email, 'move', ['secret' => new_secret()]);
  redirect(HOME[$role] . '?step=1');
}

function security_panel(array $me, string $csrf): void { $left = count(json_decode($me['recovery'], true)); ?>
      <div class="panel"><h2>Your details</h2>
        <form method="post" class="stack"><?= $csrf ?><div class="form-row">
          <div class="field"><label for="d-name">Full name</label><input id="d-name" name="name" autocomplete="name" maxlength="100" value="<?= h($me['name']) ?>" required></div>
          <div class="field"><label for="d-phone">Phone</label><input id="d-phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="<?= h($me['phone']) ?>" required></div></div>
          <p class="hint">Email: <?= h($me['email']) ?></p>
          <div><button class="btn btn-primary" name="do" value="details">Save</button></div></form></div>
      <div class="panel"><h2>Password and two-step</h2>
        <p>Two-step sign-in is <strong>on</strong>. You have <?= $left ?> backup code<?= $left === 1 ? '' : 's' ?> left.</p>
        <form method="post" class="stack"><?= $csrf ?>
          <input class="visually-hidden" type="email" name="email" value="<?= h($me['email']) ?>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
          <div class="form-row">
            <div class="field"><label for="current">Current password</label><input id="current" name="current" type="password" autocomplete="current-password" required></div>
            <div class="field"><label for="code">Code from your app</label><input id="code" name="code" autocomplete="one-time-code" maxlength="14" required></div></div>
          <div class="field"><label for="password">New password (only if you are changing it)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="<?= MIN_PASSWORD ?>" maxlength="72"></div>
          <div class="cta-row left"><button class="btn btn-primary" name="do" value="password">Change password</button>
            <button class="btn btn-ghost" name="do" value="newphone">Move to a new phone</button>
            <button class="btn btn-ghost" name="do" value="newcodes">New backup codes</button></div></form></div>
<?php }
