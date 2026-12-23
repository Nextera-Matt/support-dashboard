<?php

declare(strict_types=1);

use NexteraMatt\SupportDashboard\View;

/** @var string $message */
?>
<p><?= View::e($message) ?></p>
<p><a href="/">Back to the dashboard</a> or <a href="/login">choose a demo user</a></p>
