<?php

if (!class_exists('Login') || !Login::isAdmin()) {
    return;
}

if (!function_exists('monitorSummaryBuild')) {
    function monitorSummaryBuild(array $rows, int $now)
    {
        $today = (new DateTimeImmutable())->setTimestamp($now)->setTime(0, 0);
        $failures = [];
        for ($i = 6; $i >= 0; $i--) {
            $failures[$today->modify('-' . $i . ' days')->format('Y-m-d')] = 0;
        }

        $doneStatus = defined('Encoder::STATUS_DONE') ? Encoder::STATUS_DONE : 'done';
        $done = 0;
        $times = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $finish = $row['finished'] ?? $row['finished_at'] ?? $row['modified'] ?? null;
            if (!is_string($finish) || strlen($finish) !== 19 || strpos($finish, "\0") !== false) {
                continue;
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $finish);
            if (!$date || $date->format('Y-m-d H:i:s') !== $finish || $date->getTimestamp() > $now) {
                continue;
            }
            $day = $date->format('Y-m-d');
            if (!isset($failures[$day])) {
                continue;
            }
            $status = $row['status'] ?? null;
            if ($status === Encoder::STATUS_ERROR) {
                $failures[$day]++;
            } elseif ($status === $doneStatus) {
                $done++;
                $seconds = $row['seconds'] ?? null;
                if (is_numeric($seconds) && is_finite((float) $seconds) && $seconds >= 0 && $seconds <= PHP_INT_MAX) {
                    $times[] = (int) $seconds;
                }
            }
        }

        $total = $done + array_sum($failures);
        return [
            'total' => $total,
            'rate' => $total ? (int) round(100 * $done / $total) : null,
            'average' => $times ? (int) round(array_sum($times) / count($times)) : null,
            'slowest' => $times ? max($times) : null,
            'failures' => $failures,
        ];
    }
}

if (!function_exists('monitorSummaryRender')) {
    function monitorSummaryRender(array $rows, $tr = null, $esc = null)
    {
        $tr = $tr ?? function ($message) {
            return function_exists('__') ? __($message, true) : $message;
        };
        $esc = $esc ?? function ($value) {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $week = monitorSummaryBuild($rows, time());
        $peak = max(1, max($week['failures']));
        ?>
        <section class="monitor-summary panel panel-default version-card" aria-labelledby="monitorSummaryTitle">
            <div class="version-card-heading">
                <h3 id="monitorSummaryTitle"><?php echo $esc($tr('Last 7 days')); ?></h3>
            </div>
            <?php if (!$week['total']) { ?>
                <p class="text-muted"><?php echo $esc($tr('No finished jobs from the last 7 days are available in Recent history.')); ?></p>
            <?php } else { ?>
                <p class="text-muted small"><?php echo $esc($tr('Based on up to 20 finished jobs shown in Recent history. Deleted jobs are excluded. Durations include queue wait and delivery for successful jobs.')); ?></p>
                <dl>
                    <div><dt><?php echo $esc($tr('Jobs finished')); ?></dt><dd><?php echo $esc($week['total']); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Success rate')); ?></dt><dd><?php echo $esc($week['rate'] . '%'); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Average job duration')); ?></dt><dd><?php echo $esc(monitorHistoryDuration($week['average'])); ?></dd></div>
                    <div><dt><?php echo $esc($tr('Longest job duration')); ?></dt><dd><?php echo $esc(monitorHistoryDuration($week['slowest'])); ?></dd></div>
                </dl>
                <h4><?php echo $esc($tr('Daily failures')); ?></h4>
                <div class="monitor-summary-chart" aria-hidden="true">
                    <?php foreach ($week['failures'] as $day => $count) { ?>
                        <div class="monitor-summary-day" data-day="<?php echo $esc($day); ?>">
                            <strong><?php echo $esc($count); ?></strong>
                            <div class="monitor-summary-track">
                                <div class="monitor-summary-bar<?php echo $count ? ' text-danger' : ''; ?>" style="height: <?php echo $esc(round(100 * $count / $peak, 2)); ?>%"></div>
                            </div>
                            <span class="text-muted"><?php echo $esc($tr(date('D', strtotime($day)))); ?></span>
                        </div>
                    <?php } ?>
                </div>
                <ul class="sr-only">
                    <?php foreach ($week['failures'] as $day => $count) {
                        $label = $tr(date('D', strtotime($day))) . ' ' . date('j', strtotime($day));
                        ?>
                        <li><?php echo $esc(sprintf($count === 1 ? $tr('%s: %d failure') : $tr('%s: %d failures'), $label, $count)); ?></li>
                    <?php } ?>
                </ul>
            <?php } ?>
        </section>
        <?php
    }
}
