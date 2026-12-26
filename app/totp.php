<?php
/** Six-digit authenticator codes (TOTP, RFC 6238) and one-time backup codes. */
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function new_secret(): string {
  $out = '';
  foreach (str_split(random_bytes(32)) as $c) $out .= B32[ord($c) & 31];
  return $out;
}

function totp(string $secret, int $step): string {
  $bits = '';
  foreach (str_split($secret) as $c) $bits .= str_pad(decbin(strpos(B32, $c)), 5, '0', STR_PAD_LEFT);
  $key = '';
  foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $key .= chr(bindec($b));
  $h = hash_hmac('sha1', pack('J', $step), $key, true);
  $n = unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7fffffff;
  return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** The matching 30-second step, or null. Allows one step of clock drift, and never an already used step. */
function totp_step(string $secret, string $code, int $after = 0): ?int {
  $now = intdiv(time(), 30);
  for ($s = $now - 1; $s <= $now + 1; $s++) {
    if ($s > $after && hash_equals(totp($secret, $s), $code)) return $s;
  }
  return null;
}

/** Accepts an authenticator code or an unused backup code for this account. */
function check_second_step(string $email, string $role, string $code): bool {
  if (!allowed('code-' . $role, $email, 10, 900)) return false;
  $u = q('SELECT secret, last_step, recovery FROM users WHERE email = ? AND role = ?', [$email, $role])->fetch();
  $code = strtolower(preg_replace('/[\s-]+/', '', $code));
  if ($u && $u['secret'] !== '' && preg_match('/^\d{6}$/', $code)) {
    $step = totp_step($u['secret'], $code, $u['last_step']);
    // The condition makes a code single-use even if two requests arrive together.
    if ($step && q('UPDATE users SET last_step = ? WHERE email = ? AND role = ? AND last_step < ?', [$step, $email, $role, $step])->rowCount()) return true;
  } elseif ($u && strlen($code) === 10) {
    $left = array_values(array_diff(json_decode($u['recovery'], true), [hash('sha256', $code)]));
    if (json_encode($left) !== $u['recovery']
      && q('UPDATE users SET recovery = ? WHERE email = ? AND role = ? AND recovery = ?', [json_encode($left), $email, $role, $u['recovery']])->rowCount()) return true;
  }
  attempt('code-' . $role, $email);
  return false;
}

/** @return array{0: string[], 1: string} codes to show once, and their hashes to store */
function new_backup_codes(): array {
  $codes = [];
  for ($i = 0; $i < 8; $i++) {
    $c = '';
    foreach (str_split(random_bytes(10)) as $b) $c .= strtolower(B32[ord($b) & 31]);
    $codes[] = $c;
  }
  return [array_map(fn($c) => substr($c, 0, 5) . '-' . substr($c, 5), $codes), json_encode(array_map(fn($c) => hash('sha256', $c), $codes))];
}
