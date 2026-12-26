<?php
/**
 * One-tap approval for course updates (bradfordcomm.com).
 *
 * The weekly update email links here with ?sha=<commit>&files=<list>&sig=<hmac>.
 * Opening the link shows what will change; pressing "Publish now" (a POST, so
 * email link scanners can't trigger it) downloads those files from GitHub at
 * that exact commit, backs up the live copies and replaces them.
 *
 * Lessons are never written to a public file: a curriculum update goes to
 * ~/bradford-private, and only its titles and summaries are published. Files
 * can also be sent here ahead of time (tools/course-upload-draft.py), so
 * approvals keep working when the GitHub repository is private.
 *
 * The signing key lives outside public_html in ~/.course-approve-secret.
 */
require __DIR__ . '/app/core.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const REPO = 'TheSnee33/bradford-communications';
// Only these site files can ever be changed through this page.
const ALLOWED = [
  'course-content/curriculum.json', 'data/curriculum.json', 'curriculum.html', 'index.html', '404.html', 'js/course-full.js', 'js/curriculum.js', 'css/site.css',
];

$home = dirname(__DIR__);
$secretFile = $home . '/.course-approve-secret';
$logFile = $home . '/course-approve-log.txt';
$backupRoot = $home . '/course-approve-backups';

function page($title, $html, $code = 200) {
  http_response_code($code);
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<meta name="robots" content="noindex, nofollow"><title>' . htmlspecialchars($title) . '</title><style>'
    . 'body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;background:#05070c;color:#e8f6ff;margin:0;padding:2rem 1.25rem;}'
    . 'main{max-width:34rem;margin:0 auto}h1{font-size:1.6rem;color:#22e4ff}code{color:#8fa3c2;word-break:break-all}'
    . 'button,.btn{display:inline-block;background:#22e4ff;color:#05070c;font-weight:700;font-size:1.15rem;border:0;padding:1rem 1.6rem;cursor:pointer;text-decoration:none;margin-top:1rem}'
    . 'li{margin:.3rem 0}.err{color:#ff2d6f}</style></head><body><main><h1>' . htmlspecialchars($title) . '</h1>' . $html . '</main></body></html>';
  exit;
}

const LESSONS = ['course-content/curriculum.json', 'data/curriculum.json'];

function draft_file($sha, $path) { return private_dir() . '/drafts/' . $sha . '/' . str_replace('/', '__', $path); }

function fetch_raw($sha, $path) {
  if (is_file(draft_file($sha, $path))) return file_get_contents(draft_file($sha, $path));
  $url = 'https://raw.githubusercontent.com/' . REPO . '/' . $sha . '/' . str_replace('%2F', '/', rawurlencode($path));
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'course-approve']);
  $body = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  return ($body !== false && $code === 200) ? $body : null;
}

function applied($logFile, $sha) {
  return is_file($logFile) && strpos(file_get_contents($logFile), " $sha ") !== false;
}

if (!is_file($secretFile)) page('Not set up', '<p class="err">The approval key is missing on the server.</p>', 500);
$secret = trim(file_get_contents($secretFile));

// A signed upload of one draft file. It changes nothing until Rick approves.
if (isset($_GET['upload'])) {
  $body = (string) file_get_contents('php://input');
  [$sha, $f] = [field('sha', 40, $_GET), field('file', 100, $_GET)];
  $want = hash_hmac('sha256', "upload|$sha|$f|" . hash('sha256', $body), $secret);
  if (!preg_match('/^[0-9a-f]{40}$/', $sha) || !in_array($f, ALLOWED, true) || !hash_equals($want, field('sig', 64, $_GET))) {
    http_response_code(403);
    exit('refused');
  }
  @mkdir(dirname(draft_file($sha, $f)), 0700, true);
  exit(write_file(draft_file($sha, $f), $body) ? 'saved' : 'failed');
}

$sha = $_REQUEST['sha'] ?? '';
$filesParam = $_REQUEST['files'] ?? '';
$sig = $_REQUEST['sig'] ?? '';
$files = array_values(array_filter(explode(',', $filesParam), 'strlen'));

if (!preg_match('/^[0-9a-f]{40}$/', $sha) || !$files || !hash_equals(hash_hmac('sha256', $sha . '|' . $filesParam, $secret), $sig)) {
  page('Link not valid', '<p class="err">This approval link is not valid. Please use the button in the latest update email.</p>', 403);
}
foreach ($files as $f) {
  if (!in_array($f, ALLOWED, true)) page('Link not valid', '<p class="err">This update includes a file that cannot be published from here.</p>', 403);
}

if (isset($_GET['status'])) {
  header('Content-Type: application/json');
  echo json_encode(['sha' => $sha, 'applied' => applied($logFile, $sha)]);
  exit;
}

$list = '<ul>' . implode('', array_map(fn($f) => '<li><code>' . htmlspecialchars($f) . '</code></li>', $files)) . '</ul>';
$view = '<p><a class="btn" href="/admin/?tab=curriculum">View the course</a></p>';

if (applied($logFile, $sha)) page('Already published', '<p>This update is already live on bradfordcomm.com.</p>' . $view);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  page('Publish this course update?', '<p>Pressing the button replaces these files on bradfordcomm.com with the version you reviewed:</p>' . $list
    . '<p>Version <code>' . substr($sha, 0, 7) . '</code>. The current files are backed up first.</p>'
    . '<form method="post"><input type="hidden" name="sha" value="' . htmlspecialchars($sha) . '">'
    . '<input type="hidden" name="files" value="' . htmlspecialchars($filesParam) . '">'
    . '<input type="hidden" name="sig" value="' . htmlspecialchars($sig) . '">'
    . '<button type="submit">Publish now</button></form>');
}

// Download everything first so a failed download changes nothing.
$new = [];
foreach ($files as $f) {
  $body = fetch_raw($sha, $f);
  if ($body === null) page('Could not publish', '<p class="err">Could not download <code>' . htmlspecialchars($f) . '</code> from GitHub. Nothing was changed. Please try again in a minute.</p>', 502);
  if (substr($f, -5) === '.json' && json_decode($body) === null) page('Could not publish', '<p class="err">The update file is not valid. Nothing was changed.</p>', 422);
  $new[$f] = $body;
}

$stamp = gmdate('Ymd-His');
$backupDir = $backupRoot . '/' . $stamp . '-' . substr($sha, 0, 7);
@mkdir($backupDir, 0750, true);
foreach ($new as $f => $body) {
  if (in_array($f, LESSONS, true)) {
    if (is_file(course_file())) copy(course_file(), $backupDir . '/curriculum.json');
    if (!publish_course($body)) page('Could not publish', '<p class="err">The lessons could not be saved. The previous version is in course-approve-backups.</p>', 500);
    continue;
  }
  $dest = __DIR__ . '/' . $f;
  if (is_file($dest)) {
    @mkdir(dirname($backupDir . '/' . $f), 0750, true);
    copy($dest, $backupDir . '/' . $f);
  }
  @mkdir(dirname($dest), 0755, true);
  $tmp = $dest . '.tmp-' . $stamp;
  if (file_put_contents($tmp, $body) === false || !rename($tmp, $dest)) {
    @unlink($tmp);
    page('Could not publish', '<p class="err">Writing <code>' . htmlspecialchars($f) . '</code> failed. Backups are in course-approve-backups.</p>', 500);
  }
}
file_put_contents($logFile, gmdate('c') . " $sha " . implode(',', $files) . ' ' . ($_SERVER['REMOTE_ADDR'] ?? '') . "\n", FILE_APPEND | LOCK_EX);

page('Published', '<p>The course update is live on bradfordcomm.com.</p>' . $list . $view);
