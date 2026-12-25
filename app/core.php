<?php
/**
 * Shared backend for the locked course, the booking page and the admin portal.
 *
 * Everything private (database, full lessons, Stripe key, admin list) lives in
 * ~/bradford-private, outside public_html, so no web address can reach it.
 */
const SITE_URL = 'https://www.bradfordcomm.com';
const COURSE_URL = '/course-access-826a6350.html'; // Stripe sends buyers here.
const HOME = ['admin' => '/admin/', 'student' => '/account/'];
const COURSE_LINK_ID = 'plink_1UotVU1Kh3jLYgNeWm70e7w9'; // The $99.99 course checkout.
const SESSION_HOURS = ['admin' => 12, 'student' => 168];
const MIN_PASSWORD = 10;

const DEFAULTS = [
  'timezone' => 'America/Denver',
  'hours' => ['1' => ['10:00', '16:00'], '2' => ['10:00', '16:00'], '3' => ['10:00', '16:00'], '4' => ['10:00', '16:00'], '5' => ['10:00', '16:00']],
  'minutes' => 30,
  'notice_hours' => 24,
  'horizon_days' => 30,
  'blocked' => [],
  'meet_link' => '',
  'bookings_open' => false,
  'stripe_key' => '',
];

function private_dir(): string {
  return getenv('BC_PRIVATE') ?: dirname(__DIR__, 2) . '/bradford-private';
}

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function norm_email($v): string { return is_string($v) ? strtolower(trim($v)) : ''; }

/** A request field as text; arrays and other shapes count as empty. */
function field(string $name, int $max = 500, ?array $from = null): string {
  $v = ($from ?? $_POST)[$name] ?? '';
  return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function redirect(string $to): never { header('Location: ' . $to, true, 303); exit; }

function send_private_headers(): void {
  header('Cache-Control: no-store, private');
  header('X-LiteSpeed-Cache-Control: no-cache');
  header('X-Robots-Tag: noindex, nofollow');
  header('Referrer-Policy: same-origin');
}

/* ---------- Database ---------- */

function db(): PDO {
  static $db = null;
  if ($db) return $db;
  $dir = private_dir();
  if (!is_dir($dir)) mkdir($dir, 0700, true);
  $file = $dir . '/portal.sqlite';
  $db = new PDO('sqlite:' . $file, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  @chmod($file, 0600);
  $db->exec('PRAGMA busy_timeout = 5000');
  $db->exec("
    CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS users (
      email TEXT NOT NULL, role TEXT NOT NULL, name TEXT NOT NULL DEFAULT '', pass TEXT NOT NULL DEFAULT '',
      active INTEGER NOT NULL DEFAULT 1, source TEXT NOT NULL DEFAULT '', stripe_session TEXT UNIQUE,
      created INTEGER NOT NULL, PRIMARY KEY (email, role));
    CREATE TABLE IF NOT EXISTS sessions (
      hash TEXT PRIMARY KEY, email TEXT NOT NULL, role TEXT NOT NULL, csrf TEXT NOT NULL, expires INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS tokens (hash TEXT PRIMARY KEY, email TEXT NOT NULL, role TEXT NOT NULL, expires INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS attempts (what TEXT NOT NULL, who TEXT NOT NULL, at INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS attempts_i ON attempts (what, who, at);
    CREATE TABLE IF NOT EXISTS requests (email TEXT PRIMARY KEY, name TEXT NOT NULL, created INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS bookings (
      id INTEGER PRIMARY KEY, token TEXT NOT NULL UNIQUE, name TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL,
      note TEXT NOT NULL, start INTEGER NOT NULL, minutes INTEGER NOT NULL, meet_link TEXT NOT NULL,
      status TEXT NOT NULL DEFAULT 'booked', created INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS bookings_i ON bookings (start);
  ");
  // Two-step sign-in and full customer accounts (2026-12-25).
  if ((int) $db->query('PRAGMA user_version')->fetchColumn() < 2) {
    $db->exec('BEGIN IMMEDIATE');
    if ((int) $db->query('PRAGMA user_version')->fetchColumn() < 2) {
      $db->exec("
        ALTER TABLE users ADD COLUMN phone TEXT NOT NULL DEFAULT '';
        ALTER TABLE users ADD COLUMN secret TEXT NOT NULL DEFAULT '';
        ALTER TABLE users ADD COLUMN last_step INTEGER NOT NULL DEFAULT 0;
        ALTER TABLE users ADD COLUMN recovery TEXT NOT NULL DEFAULT '[]';
        ALTER TABLE users ADD COLUMN enrolled INTEGER NOT NULL DEFAULT 0;
        UPDATE users SET enrolled = active WHERE role = 'student';
        UPDATE users SET active = 1;
        ALTER TABLE tokens ADD COLUMN grants INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE requests ADD COLUMN kind TEXT NOT NULL DEFAULT 'access';
        ALTER TABLE requests ADD COLUMN paid_with TEXT NOT NULL DEFAULT '';
        CREATE TABLE pending (hash TEXT PRIMARY KEY, email TEXT NOT NULL, role TEXT NOT NULL, kind TEXT NOT NULL,
          data TEXT NOT NULL, tries INTEGER NOT NULL DEFAULT 0, expires INTEGER NOT NULL);
        DELETE FROM sessions;
        PRAGMA user_version = 2;
      ");
    }
    $db->exec('COMMIT');
  }
  return $db;
}

function q(string $sql, array $args = []): PDOStatement {
  $s = db()->prepare($sql);
  // Bind integers as integers: SQLite sorts text after every number, so a
  // timestamp sent as text would never compare correctly in an expression.
  foreach (array_values($args) as $i => $v) $s->bindValue($i + 1, $v, is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
  $s->execute();
  return $s;
}

function setting(string $key) {
  $v = q('SELECT v FROM settings WHERE k = ?', [$key])->fetchColumn();
  return $v === false ? DEFAULTS[$key] : json_decode($v, true);
}

function save_setting(string $key, $value): void {
  q('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT (k) DO UPDATE SET v = excluded.v', [$key, json_encode($value)]);
}

/* ---------- Sign-in ---------- */

/** Admin addresses come only from ~/bradford-private/config.json. */
function admin_emails(): array {
  $c = json_decode((string) @file_get_contents(private_dir() . '/config.json'), true);
  return array_map('norm_email', $c['admins'] ?? []);
}

/** True while $who has made fewer than $max attempts in the window. */
function allowed(string $what, string $who, int $max, int $seconds): bool {
  return (int) q('SELECT COUNT(*) FROM attempts WHERE what = ? AND who = ? AND at > ?', [$what, $who, time() - $seconds])->fetchColumn() < $max;
}

function attempt(string $what, string $who): void {
  q('DELETE FROM attempts WHERE at < ?', [time() - 172800]);
  q('INSERT INTO attempts (what, who, at) VALUES (?, ?, ?)', [$what, $who, time()]);
}

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '-'; }

function cookie_name(string $role): string { return $role === 'admin' ? 'bc_admin' : 'bc_student'; }

/** Tells the public pages which header button to show. It is not a sign-in. */
function member_hint(int $expires): void {
  setcookie('bc_member', $expires > time() ? '1' : '', ['expires' => $expires, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
}

function set_session_cookie(string $role, string $value, int $expires): void {
  setcookie(cookie_name($role), $value, [
    'expires' => $expires, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax',
  ]);
  if ($role === 'student') member_hint($expires);
}

function start_session(string $email, string $role): void {
  $token = bin2hex(random_bytes(32));
  $expires = time() + SESSION_HOURS[$role] * 3600;
  q('DELETE FROM sessions WHERE expires < ?', [time()]);
  q('INSERT INTO sessions VALUES (?, ?, ?, ?, ?)', [hash('sha256', $token), $email, $role, bin2hex(random_bytes(16)), $expires]);
  set_session_cookie($role, $token, $expires);
}

/** The signed-in user for this role, re-checked against the live lists on every page. */
function current_user(string $role): ?array {
  $token = $_COOKIE[cookie_name($role)] ?? '';
  if (!is_string($token) || $token === '') return null;
  $s = q('SELECT s.*, u.name, u.phone, u.enrolled, u.recovery FROM sessions s JOIN users u ON u.email = s.email AND u.role = s.role AND u.active = 1
          WHERE s.hash = ? AND s.role = ? AND s.expires > ?', [hash('sha256', $token), $role, time()])->fetch();
  if (!$s) return null;
  if ($role === 'admin' && !in_array($s['email'], admin_emails(), true)) return null;
  return $s;
}

function end_session(string $role): void {
  $token = $_COOKIE[cookie_name($role)] ?? '';
  if (is_string($token)) q('DELETE FROM sessions WHERE hash = ?', [hash('sha256', $token)]);
  set_session_cookie($role, '', 1);
}

function check_csrf(array $user): void {
  if (!hash_equals($user['csrf'], field('csrf'))) {
    http_response_code(403);
    exit('This page has expired. Go back, refresh and try again.');
  }
}

/** Checks an email and password. Returns the account, or an error message. */
function check_password(string $email, string $password, string $role): array|string {
  $what = 'login-' . $role;
  if (!allowed($what, $email, 8, 900) || !allowed($what, client_ip(), 20, 900)) {
    return 'Too many tries. Please wait 15 minutes and try again.';
  }
  $u = q('SELECT * FROM users WHERE email = ? AND role = ?', [$email, $role])->fetch();
  $hash = $u && $u['pass'] !== '' ? $u['pass'] : password_hash('no-such-user', PASSWORD_DEFAULT);
  $ok = password_verify($password, $hash) && $u && $u['pass'] !== '';
  if ($ok && $role === 'admin') $ok = in_array($email, admin_emails(), true);
  if ($ok) return $u;
  attempt($what, $email);
  attempt($what, client_ip());
  return 'That email and password do not match.';
}

function password_problem(string $p): ?string {
  if (strlen($p) < MIN_PASSWORD) return 'Use a password with at least ' . MIN_PASSWORD . ' characters.';
  if (strlen($p) > 72) return 'Use a password with 72 characters or fewer.';
  return null;
}

/** Saves a password and signs every device out of that account. */
function set_password(string $email, string $role, string $password): void {
  q('UPDATE users SET pass = ? WHERE email = ? AND role = ?', [password_hash($password, PASSWORD_DEFAULT), $email, $role]);
  q('DELETE FROM sessions WHERE email = ? AND role = ?', [$email, $role]);
}

/** One-time link. With $grants it also turns on the course. */
function make_token(string $email, string $role, int $days, bool $grants): string {
  $t = bin2hex(random_bytes(24));
  q('DELETE FROM tokens WHERE (email = ? AND role = ?) OR expires < ?', [$email, $role, time()]);
  q('INSERT INTO tokens (hash, email, role, expires, grants) VALUES (?, ?, ?, ?, ?)', [hash('sha256', $t), $email, $role, time() + $days * 86400, (int) $grants]);
  return $t;
}

function find_token(string $token, string $role): ?array {
  import_setup_tokens();
  $t = q('SELECT * FROM tokens WHERE hash = ? AND role = ? AND expires > ?', [hash('sha256', $token), $role, time()])->fetch();
  if (!$t || ($role === 'admin' && !in_array($t['email'], admin_emails(), true))) return null;
  return $t;
}

/**
 * Admin setup and recovery: whoever controls the hosting account can drop
 * admin-setup.json ([{"hash": sha256, "email": "...", "expires": unix}]) into
 * the private folder. It is read once and deleted.
 */
function import_setup_tokens(): void {
  $file = private_dir() . '/admin-setup.json';
  if (!is_file($file)) return;
  foreach (json_decode(file_get_contents($file), true) ?: [] as $t) {
    q('INSERT OR REPLACE INTO tokens (hash, email, role, expires) VALUES (?, ?, ?, ?)', [$t['hash'], norm_email($t['email']), 'admin', (int) $t['expires']]);
  }
  unlink($file);
}

/* ---------- Course ---------- */

function course_file(): string { return private_dir() . '/curriculum.json'; }

function course(): ?array { return json_decode((string) @file_get_contents(course_file()), true); }

function write_file(string $file, string $body): bool {
  $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
  if (file_put_contents($tmp, $body) === false || !rename($tmp, $file)) { @unlink($tmp); return false; }
  return true;
}

/** Stores the full lessons privately and publishes only titles and summaries. */
function publish_course(string $json): bool {
  $data = json_decode($json, true);
  if (empty($data['modules']) || empty($data['modules'][0]['bodyHtml'])) return false;
  if (!write_file(course_file(), $json)) return false;
  @chmod(course_file(), 0600);
  $keep = array_flip(['id', 'number', 'part', 'partNumber', 'title', 'summary']);
  $data['modules'] = array_map(fn($m) => array_intersect_key($m, $keep), $data['modules']);
  return write_file(dirname(__DIR__) . '/data/curriculum.json',
    json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
}

/** Turns the course on for an account. Each Stripe checkout can be used once. */
function claim_checkout(string $email, string $id): bool {
  $owner = q('SELECT email FROM users WHERE stripe_session = ?', [$id])->fetchColumn();
  if ($owner !== false) return $owner === $email;
  q("UPDATE users SET enrolled = 1, source = 'Stripe', stripe_session = ? WHERE email = ? AND role = 'student'", [$id, $email]);
  q('DELETE FROM requests WHERE email = ?', [$email]);
  return true;
}

/** The course menu, lessons and script, for signed-in pages only. */
function course_view(): string {
  $data = json_encode(course(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
  return '<div class="container course"><aside class="course-nav" id="course-nav" aria-label="Lessons"></aside>'
    . '<div id="course-body"><p class="loading">Loading lessons…</p></div></div>'
    . '<script type="application/json" id="course-data">' . $data . '</script>';
}

/* ---------- Stripe (read only) ---------- */

/** @return array{ok: bool, data: array, error: string} */
function stripe_get(string $path, array $query = [], ?string $key = null): array {
  $key ??= setting('stripe_key');
  if ($key === '') return ['ok' => false, 'data' => [], 'error' => 'Stripe is not connected yet.'];
  $c = curl_init('https://api.stripe.com/v1/' . $path . ($query ? '?' . http_build_query($query) : ''));
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key]]);
  $body = curl_exec($c);
  $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
  $data = is_string($body) ? json_decode($body, true) : null;
  if ($code !== 200 || !is_array($data)) {
    return ['ok' => false, 'data' => [], 'error' => $data['error']['message'] ?? 'Stripe could not be reached. Try again in a minute.'];
  }
  return ['ok' => true, 'data' => $data, 'error' => ''];
}

/** A paid checkout for the course, or null. */
function paid_course_checkout(string $id): ?array {
  if (!preg_match('/^cs_[A-Za-z0-9_]{10,200}$/', $id)) return null;
  $r = stripe_get('checkout/sessions/' . $id);
  $s = $r['data'];
  if (!$r['ok'] || ($s['payment_status'] ?? '') !== 'paid' || ($s['payment_link'] ?? '') !== COURSE_LINK_ID) return null;
  $email = norm_email($s['customer_details']['email'] ?? '');
  return $email === '' ? null : ['email' => $email, 'name' => (string) ($s['customer_details']['name'] ?? ''), 'id' => $id];
}

function money(int $minor, string $currency): string {
  $zero = in_array($currency, ['jpy', 'krw', 'vnd', 'clp'], true);
  $n = number_format($zero ? $minor : $minor / 100, $zero ? 0 : 2);
  return $currency === 'usd' ? '$' . $n : $n . ' ' . strtoupper($currency);
}

/* ---------- Appointments ---------- */

function tz(): DateTimeZone { return new DateTimeZone(setting('timezone')); }

function local_time(int $ts, string $format = 'D, M j, Y \a\t g:i A T'): string {
  return (new DateTimeImmutable('@' . $ts))->setTimezone(tz())->format($format);
}

/** Free start times as unix timestamps, earliest first. */
function open_slots(): array {
  $hours = setting('hours');
  $len = (int) setting('minutes') * 60;
  $blocked = setting('blocked');
  $earliest = time() + (int) setting('notice_hours') * 3600;
  $day = new DateTimeImmutable('today', tz());
  $last = (int) setting('horizon_days');
  $taken = q("SELECT start, minutes FROM bookings WHERE status = 'booked' AND start > ?", [time() - 86400])->fetchAll();
  $out = [];
  for ($i = 0; $i <= $last; $i++) {
    $d = $day->modify("+$i day");
    $range = $hours[$d->format('N')] ?? null;
    if (!$range || in_array($d->format('Y-m-d'), $blocked, true)) continue;
    $end = $d->modify($range[1])->getTimestamp();
    for ($t = $d->modify($range[0])->getTimestamp(); $t + $len <= $end; $t += $len) {
      if ($t < $earliest) continue;
      foreach ($taken as $b) {
        if ($t < $b['start'] + $b['minutes'] * 60 && $b['start'] < $t + $len) continue 2;
      }
      $out[] = $t;
    }
  }
  return $out;
}

/** Books a slot if it is still free. Returns the booking's private token, or null. */
function book_slot(int $start, string $name, string $email, string $phone, string $note): ?string {
  $db = db();
  $db->exec('BEGIN IMMEDIATE');
  try {
    if (!in_array($start, open_slots(), true)) { $db->exec('ROLLBACK'); return null; }
    $token = bin2hex(random_bytes(20));
    q('INSERT INTO bookings (token, name, email, phone, note, start, minutes, meet_link, created) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
      [$token, $name, $email, $phone, $note, $start, (int) setting('minutes'), setting('meet_link'), time()]);
    $db->exec('COMMIT');
    return $token;
  } catch (Throwable $e) {
    $db->exec('ROLLBACK');
    throw $e;
  }
}

function google_calendar_url(array $b, string $title): string {
  $f = fn($t) => gmdate('Ymd\THis\Z', $t);
  return 'https://calendar.google.com/calendar/render?' . http_build_query([
    'action' => 'TEMPLATE', 'text' => $title,
    'dates' => $f($b['start']) . '/' . $f($b['start'] + $b['minutes'] * 60),
    'details' => 'Google Meet: ' . $b['meet_link'], 'location' => $b['meet_link'],
  ]);
}

function valid_meet_link(string $v): bool {
  return (bool) preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~', $v);
}

/** Tells the public pages whether to show the "Book an intro session" buttons. */
function publish_booking_state(): void {
  write_file(dirname(__DIR__) . '/data/booking.json', json_encode(['open' => (bool) setting('bookings_open')]) . "\n");
}
