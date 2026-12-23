<?php

declare(strict_types=1);

use NexteraMatt\SupportDashboard\DashboardData;
use NexteraMatt\SupportDashboard\View;

/**
 * @var DashboardData $data
 * @var string|null $notice
 * @var bool $apcuAvailable
 * @var string $csrfToken
 */

$sourceLabels = array_column($data->sources, 'label', 'name');
$timeLeft = static fn (?int $seconds): string => $seconds === null ? 'Empty' : "{$seconds} s left";
?>
<p>Showing: <?= View::e($data->scope) ?>.</p>

<?php if ($notice !== null): ?>
<p class="notice" role="status"><?= View::e($notice) ?></p>
<?php endif; ?>
<?php if ($data->failedSources() !== []): ?>
<p class="notice warning" role="alert"><strong>Some tickets are missing.</strong>
Could not reach: <?= View::e(implode(', ', $data->failedSources())) ?>. Lists and totals below leave those tickets out.</p>
<?php endif; ?>

<dl class="stats">
  <div><dt>Open tickets</dt><dd><?= count($data->tickets) ?></dd></div>
<?php foreach ($data->byPriority as $priority => $count): ?>
  <div><dt><?= View::e(ucfirst($priority)) ?></dt><dd><?= $count ?></dd></div>
<?php endforeach; ?>
</dl>

<section aria-labelledby="sources-heading">
<h2 id="sources-heading">Where this page's data came from</h2>
<p>Tickets gathered in <strong><?= number_format($data->milliseconds, 1) ?> ms</strong>.
Upstream reads include a simulated network delay.
<?php if (!$apcuAvailable): ?>
APCu is not available, so the L1 memory cache is off and L2 files are used.
<?php endif; ?>
</p>
<div class="table-wrap" role="region" aria-labelledby="sources-heading" tabindex="0">
<table>
<thead><tr><th scope="col">Source</th><th scope="col">Served from</th><th scope="col" class="number">Time</th></tr></thead>
<tbody>
<?php foreach ($data->sources as $source): ?>
<tr>
  <th scope="row"><?= View::e($source->label) ?></th>
  <td><?= View::e($source->tier === null ? 'Unavailable' : $source->tier->value) ?></td>
  <td class="number"><?= number_format($source->milliseconds, 1) ?> ms</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>

<?php if ($data->cacheStatus !== null): ?>
<section aria-labelledby="cache-heading">
<h2 id="cache-heading">Cache</h2>
<div class="table-wrap" role="region" aria-labelledby="cache-heading" tabindex="0">
<table>
<thead><tr><th scope="col">Source</th><th scope="col">L1 memory</th><th scope="col">L2 file</th></tr></thead>
<tbody>
<?php foreach ($data->cacheStatus as $label => $tiers): ?>
<tr>
  <th scope="row"><?= View::e($label) ?></th>
  <td><?= $apcuAvailable ? View::e($timeLeft($tiers['memory'])) : 'Off' ?></td>
  <td><?= View::e($timeLeft($tiers['file'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<form method="post" action="/cache/clear">
  <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
  <button type="submit">Clear cache</button>
</form>
</section>
<?php endif; ?>

<?php if ($data->workload !== null): ?>
<section aria-labelledby="workload-heading">
<h2 id="workload-heading">Workload per engineer</h2>
<div class="table-wrap" role="region" aria-labelledby="workload-heading" tabindex="0">
<table>
<thead><tr><th scope="col">Engineer</th><th scope="col">Team</th><th scope="col" class="number">Open</th><th scope="col" class="number">High or urgent</th></tr></thead>
<tbody>
<?php foreach ($data->workload as $row): ?>
<tr>
  <th scope="row"><?= View::e($row['name']) ?></th>
  <td><?= View::e($row['team'] === '' ? '-' : $row['team']) ?></td>
  <td class="number"><?= $row['open'] ?></td>
  <td class="number"><?= $row['pressing'] ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>
<?php endif; ?>

<section aria-labelledby="tickets-heading">
<h2 id="tickets-heading">Tickets</h2>
<div class="table-wrap" role="region" aria-labelledby="tickets-heading" tabindex="0">
<table>
<thead>
<tr>
  <th scope="col">ID</th><th scope="col">Subject</th><th scope="col">Priority</th><th scope="col">Team</th>
  <th scope="col">Assignee</th><th scope="col">Source</th><th scope="col">Updated (UTC)</th>
</tr>
</thead>
<tbody>
<?php foreach ($data->tickets as $ticket): ?>
<tr>
  <th scope="row" class="nowrap"><?= View::e($ticket->id) ?></th>
  <td><?= View::e($ticket->subject) ?></td>
  <td class="priority-<?= View::e($ticket->priority->value) ?>"><?= View::e(ucfirst($ticket->priority->value)) ?></td>
  <td><?= View::e($ticket->team) ?></td>
  <td><?= View::e($ticket->assigneeId === null ? 'Unassigned' : $data->userNames[$ticket->assigneeId] ?? 'Unknown') ?></td>
  <td class="nowrap"><?= View::e($sourceLabels[$ticket->source] ?? $ticket->source) ?></td>
  <td class="nowrap"><time datetime="<?= View::e($ticket->updatedAt) ?>"><?= View::e(strtr(substr($ticket->updatedAt, 0, 16), 'T', ' ')) ?></time></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>
