<?php
/**
 * The paid course. Served at COURSE_URL (see .htaccess), where Stripe also
 * sends buyers. Lessons go only to a signed-in, enrolled customer or to Rick.
 */
require __DIR__ . '/app/core.php';
require __DIR__ . '/app/layout.php';

$user = current_user('student');
if (!$user || !$user['enrolled'] || isset($_GET['session_id']) || isset($_GET['invite'])) $user = current_user('admin');
if (!$user) {
  $pass = array_filter(['session_id' => field('session_id', 220, $_GET), 'invite' => field('invite', 100, $_GET)]);
  redirect(HOME['student'] . ($pass ? '?' . http_build_query($pass) : ''));
}

page_top('Your course'); ?>
    <section class="page-hero"><div class="container">
      <p class="kicker"><?= $user['role'] === 'admin' ? 'Owner view' : 'Your course' ?></p>
      <h1>Synthetic Intelligence &amp; Human Integration</h1>
      <p class="signed-in"><span>Signed in as <?= h($user['email']) ?></span><a class="btn btn-ghost" href="<?= HOME[$user['role']] ?>"><?= $user['role'] === 'admin' ? 'Admin portal' : 'My account' ?></a></p>
    </div></section>
    <?= course_view() ?>
<?php page_bottom('course-full.js?v=20261225b');
