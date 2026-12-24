<?php
/** Public booking page for the introductory course session over Google Meet. */
require __DIR__ . '/app/core.php';
require __DIR__ . '/app/layout.php';

$error = null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$token = field('b', 60, $_REQUEST);
$booking = $token !== '' ? q('SELECT * FROM bookings WHERE token = ?', [$token])->fetch() : null;

if ($booking && isset($_GET['ics'])) {
  $esc = fn($s) => addcslashes($s, ",;\\");
  $f = fn($t) => gmdate('Ymd\THis\Z', $t);
  send_private_headers();
  header('Content-Type: text/calendar; charset=UTF-8');
  header('Content-Disposition: attachment; filename="intro-session.ics"');
  echo implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Bradford Communications//Booking//EN', 'BEGIN:VEVENT',
    'UID:' . $booking['id'] . '-intro@bradfordcomm.com', 'DTSTAMP:' . $f($booking['created']),
    'DTSTART:' . $f($booking['start']), 'DTEND:' . $f($booking['start'] + $booking['minutes'] * 60),
    'SUMMARY:' . $esc('Intro course session with Bradford Communications'),
    'LOCATION:' . $esc($booking['meet_link']), 'URL:' . $booking['meet_link'], 'END:VEVENT', 'END:VCALENDAR', '']);
  exit;
}

if ($post && $booking && field('do') === 'cancel') {
  q("UPDATE bookings SET status = 'cancelled' WHERE id = ?", [$booking['id']]);
  redirect('/book.php?b=' . $token);
}

$open = setting('bookings_open') && setting('meet_link') !== '';
$preview = !$open && current_user('admin');

if ($post && field('do') === 'book') {
  $name = field('name', 100);
  $email = norm_email(field('email', 200));
  if (field('website') !== '') redirect('/book.php'); // spam trap
  if (!$open) $error = 'Booking is not open yet.';
  elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter your name and a valid email.';
  elseif (!ctype_digit(field('start'))) $error = 'Please pick a time.';
  elseif (!allowed('book', client_ip(), 5, 86400)) $error = 'Too many bookings from this connection today. Please email contact@bradfordcomm.com.';
  else {
    attempt('book', client_ip());
    $new = book_slot((int) field('start'), $name, $email, field('phone', 40), field('note', 1000));
    if ($new) redirect('/book.php?b=' . $new);
    $error = 'That time was just taken. Please pick another.';
  }
}

page_top('Book an intro session');
?>
    <div class="container booking">
<?php if ($booking && $booking['status'] === 'booked'): ?>
      <h1>You are booked</h1>
      <div class="panel">
        <p class="big-time"><time data-local="<?= $booking['start'] ?>"><?= h(local_time($booking['start'])) ?></time></p>
        <p><?= $booking['minutes'] ?> minutes on Google Meet, with Bradford Communications.</p>
        <p><a href="<?= h($booking['meet_link']) ?>" rel="noopener"><?= h($booking['meet_link']) ?></a></p>
        <div class="cta-row left">
          <a class="btn btn-primary" target="_blank" rel="noopener" href="<?= h(google_calendar_url($booking, 'Intro course session with Bradford Communications')) ?>">Add to Google Calendar</a>
          <a class="btn btn-ghost" href="/book.php?b=<?= h($token) ?>&amp;ics=1">Other calendars</a>
        </div>
      </div>
      <p>Save this page: it has your Meet link, and you can cancel here if your plans change.</p>
      <form method="post"><input type="hidden" name="b" value="<?= h($token) ?>"><button class="link-btn" name="do" value="cancel">Cancel this session</button></form>
<?php elseif ($booking): ?>
      <h1>Session cancelled</h1>
      <p>Your session has been cancelled. <a href="/book.php">Pick another time</a>.</p>
<?php elseif (!$open && !$preview): ?>
      <h1>Intro sessions are opening soon</h1>
      <p>Online booking is not open yet. <a href="/#contact">Send a message</a> and we will find a time.</p>
<?php else: $slots = open_slots(); ?>
      <h1>Book your intro session</h1>
      <p>Meet over Google Meet for <?= (int) setting('minutes') ?> minutes and get an introduction to the course. Pick a day, then a time.</p>
      <?= $preview ? notice('Only you can see this preview. Turn on booking in the admin portal to open it to visitors.', 'ok') : '' ?>
      <?= notice($error) ?>
      <form class="form" method="post" id="book-form">
        <div class="picker" id="picker" data-slots="<?= h(json_encode($slots)) ?>">
          <?php if (!$slots): ?><p>No times are open in the next <?= (int) setting('horizon_days') ?> days.</p><?php else: ?>
          <noscript><div class="field"><label for="ns">Time (Mountain)</label><select id="ns" name="start"><?php foreach ($slots as $s): ?><option value="<?= $s ?>"><?= h(local_time($s)) ?></option><?php endforeach ?></select></div></noscript>
          <?php endif ?>
        </div>
        <div class="form-row">
          <div class="field"><label for="name">Name</label><input id="name" name="name" autocomplete="name" maxlength="100" required></div>
          <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required></div>
        </div>
        <div class="field"><label for="phone">Phone (optional)</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="40"></div>
        <div class="field"><label for="note">What would you like to learn? (optional)</label><textarea id="note" name="note" maxlength="1000"></textarea></div>
        <label class="hp" aria-hidden="true">Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label>
        <div><button class="btn btn-primary" name="do" value="book" <?= $preview ? 'disabled' : '' ?>>Book this time</button></div>
      </form>
<?php endif ?>
    </div>
<?php page_bottom('booking.js?v=20261224a');
