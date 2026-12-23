<?php

declare(strict_types=1);

use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\View;

/**
 * @var list<User> $users
 * @var string $csrfToken
 */
?>
<p class="notice"><strong>This is a demo identity picker, not authentication.</strong>
There are no passwords, and anyone can choose anyone. The people are made up. Pick one to see what their role can see.</p>

<form method="post" action="/login">
  <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
  <ul class="people">
<?php foreach ($users as $person): ?>
    <li>
      <button type="submit" name="user" value="<?= View::e($person->id) ?>">
        <strong><?= View::e($person->name) ?></strong>
        <span><?= View::e($person->roleLabel() . ($person->team === null ? '' : ", {$person->team} team")) ?></span>
      </button>
    </li>
<?php endforeach; ?>
  </ul>
</form>
