<?php

declare(strict_types=1);

use NexteraMatt\SupportDashboard\Auth\User;
use NexteraMatt\SupportDashboard\View;

/**
 * @var string $title
 * @var string $content
 * @var string $csrfToken
 * @var User|null $user
 */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::e($title) ?> - Support dashboard demo</title>
<link rel="stylesheet" href="/style.css">
</head>
<body>
<header class="site-header">
  <p class="site-name">Support dashboard <span class="tag">Demo, synthetic data</span></p>
<?php if ($user !== null): ?>
  <div class="identity">
    <p>Viewing as <strong><?= View::e($user->name) ?></strong>, <?= View::e($user->roleLabel()) ?></p>
    <form method="post" action="/logout">
      <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
      <button type="submit">Log out</button>
    </form>
  </div>
<?php endif; ?>
</header>
<main>
<h1><?= View::e($title) ?></h1>
<?= $content ?>
</main>
</body>
</html>
