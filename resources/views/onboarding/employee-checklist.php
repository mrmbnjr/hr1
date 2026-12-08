<?php
/**
 * Employee onboarding checklist.
 * Included by the onboarding tasks view, so it uses its variables and helpers.
 *
 * @var array<int, array<string, mixed>> $employeeTasks
 * @var array $taskHistoryById
 * @var string $csrfToken
 * @var callable $escape
 * @var callable $taskTypeIcon
 */

$today = new DateTimeImmutable('today');
$doneStatuses = ['completed', 'waived'];
$openStatuses = ['not-started', 'in-progress', 'needs-revision'];

$actionLabels = [
    'Document Upload' => 'Upload',
    'Form / Information' => 'Fill out',
    'Acknowledgment' => 'Acknowledge',
    'Training' => 'Submit completion',
    'Quiz / Assessment' => 'Report score',
    'Account Setup' => 'Submit details',
    'Evaluation' => 'Submit evaluation',
];

// ---------- Group tasks by what the employee can do with them ----------
$groups = ['todo' => [], 'waiting' => [], 'done' => []];
$lockedCount = 0;
$events = [];

foreach ($employeeTasks as $task) {
    $isDone = in_array($task['status'], $doneStatuses, true);
    $isMine = $task['assigned_to'] === 'New Hire';

    if (!$isDone && !empty($task['schedule_at']) && strtotime($task['schedule_at']) >= $today->getTimestamp()) {
        $events[] = $task;
    }

    if ($isDone) {
        $groups['done'][] = $task;
    } elseif ($task['status'] === 'submitted') {
        $groups['waiting'][] = $task;
    } elseif ($task['phase_status'] !== 'in-progress' || !in_array($task['status'], $openStatuses, true)) {
        $lockedCount++;
    } elseif ($isMine) {
        $groups['todo'][] = $task;
    } else {
        $groups['waiting'][] = $task;
    }
}

// Returned tasks first, then overdue, then nearest due date.
$sortKey = static fn(array $task): array => [
    $task['status'] === 'needs-revision' ? 0 : (!empty($task['is_overdue']) ? 1 : 2),
    !empty($task['due_date']) ? strtotime($task['due_date']) : PHP_INT_MAX,
];
usort($groups['todo'], static fn($a, $b) => $sortKey($a) <=> $sortKey($b));
usort($events, static fn($a, $b) => strtotime($a['schedule_at']) <=> strtotime($b['schedule_at']));

$dueText = static function (array $task) use ($today): string {
    if (empty($task['due_date'])) {
        return 'No due date';
    }
    $due = (new DateTimeImmutable($task['due_date']))->setTime(0, 0);
    $days = (int) $today->diff($due)->format('%r%a');

    if ($days < 0) {
        return abs($days) . (abs($days) === 1 ? ' day overdue' : ' days overdue');
    }
    if ($days === 0) {
        return 'Due today';
    }
    if ($days === 1) {
        return 'Due tomorrow';
    }
    return 'Due ' . $due->format('M j');
};

$total = count($employeeTasks);
$done = count($groups['done']);
$percent = $total > 0 ? (int) round($done * 100 / $total) : 0;
$todoCount = count($groups['todo']);

if ($total > 0 && $done === $total) {
    $summary = 'You have finished your onboarding. Welcome to the team!';
} elseif ($todoCount > 0) {
    $summary = 'You have ' . $todoCount . ($todoCount === 1 ? ' task' : ' tasks') . ' to do.';
} else {
    $summary = 'Nothing for you to do right now. Check back for updates.';
}

$tabs = [
    'todo' => ['To do', 'fa-circle-check', "You're all caught up."],
    'waiting' => ['With HR', 'fa-hourglass-half', 'Nothing is waiting on HR or your manager.'],
    'done' => ['Done', 'fa-list-check', 'Finished tasks will appear here.'],
];
?>

<header class="ec-hero">
    <div>
        <p class="tasks-eyebrow">EMPLOYEE SELF-SERVICE</p>
        <h1>Onboarding Checklist</h1>
        <p class="ec-summary"><?= $escape($summary) ?></p>
    </div>
    <?php if ($total > 0): ?>
        <div class="ec-progress">
            <div><span><?= $done ?> of <?= $total ?> done</span><strong><?= $percent ?>%</strong></div>
            <div class="task-progress-track" role="progressbar" aria-label="Onboarding progress" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                <span style="width: <?= $percent ?>%"></span>
            </div>
        </div>
    <?php endif; ?>
</header>

<?php if (!$employeeTasks): ?>
    <section class="task-empty-state">
        <i class="fa-solid fa-list-check" aria-hidden="true"></i>
        <h2>Your checklist is being prepared</h2>
        <p>HR will assign your onboarding tasks. Contact HR if you need help.</p>
    </section>
<?php else: ?>
    <div class="ec-layout <?= $events ? 'has-aside' : '' ?>">
        <section class="ec-card ec-tabs" aria-label="Your tasks">
            <?php foreach ($tabs as $key => [$label]): ?>
                <input class="ec-tab-input" type="radio" name="ec-tab" id="ec-tab-<?= $key ?>" <?= $key === 'todo' ? 'checked' : '' ?>>
            <?php endforeach; ?>

            <div class="ec-tab-bar">
                <?php foreach ($tabs as $key => [$label]): ?>
                    <label for="ec-tab-<?= $key ?>"><?= $label ?> <span><?= count($groups[$key]) ?></span></label>
                <?php endforeach; ?>
            </div>

            <?php foreach ($tabs as $key => [$label, $emptyIcon, $emptyText]): ?>
                <div class="ec-panel ec-panel--<?= $key ?>">
                    <?php if (!$groups[$key]): ?>
                        <p class="ec-empty"><i class="fa-solid <?= $emptyIcon ?>" aria-hidden="true"></i><?= $escape($emptyText) ?></p>
                    <?php endif; ?>

                    <ul class="ec-list">
                        <?php foreach ($groups[$key] as $task):
                            $taskId = (int) $task['task_id'];
                            $status = (string) $task['status'];
                            $type = (string) $task['task_type'];
                            $dialogId = 'task-detail-' . $taskId;
                            $isMine = $task['assigned_to'] === 'New Hire';
                            $canStart = $key === 'todo' && $status === 'not-started';
                            $canSubmit = $key === 'todo' && in_array($status, ['in-progress', 'needs-revision'], true);
                            $isReturned = $status === 'needs-revision';
                            $isLate = $key === 'todo' && !empty($task['is_overdue']);

                            if ($key === 'todo') {
                                $meta = $dueText($task);
                            } elseif ($key === 'waiting') {
                                $meta = $status === 'submitted' ? 'Submitted, waiting for review' : 'Handled by ' . $task['assigned_to'];
                            } else {
                                $meta = $status === 'waived' ? 'Waived' : 'Completed';
                            }
                            ?>
                            <li class="ec-task <?= $isLate ? 'is-late' : '' ?> <?= $isReturned ? 'is-returned' : '' ?>">
                                <span class="task-type-icon" aria-hidden="true"><i class="fa-solid <?= $key === 'done' ? 'fa-check' : $taskTypeIcon($type) ?>"></i></span>

                                <div class="ec-task-main">
                                    <h3><?= $escape($task['title']) ?></h3>
                                    <p class="ec-meta">
                                        <span class="ec-due"><?= $escape($meta) ?></span>
                                        <?php if (empty($task['is_required'])): ?><span class="task-requirement is-optional">Optional</span><?php endif; ?>
                                    </p>
                                    <?php if ($isReturned): ?>
                                        <p class="ec-remark">
                                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                                            <?= $escape($task['latest_remarks'] ?: 'Returned for changes. Please submit again.') ?>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <div class="ec-actions">
                                    <?php if ($canStart): ?>
                                        <button class="btn-outline btn-sm" type="button" data-open-task-dialog="<?= $dialogId ?>">Details</button>
                                        <form method="post">
                                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="start-task">
                                            <input type="hidden" name="tab" value="progress">
                                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                            <button class="btn-primary btn-sm" type="submit">Start</button>
                                        </form>
                                    <?php elseif ($canSubmit): ?>
                                        <button class="btn-primary btn-sm" type="button" data-open-task-dialog="<?= $dialogId ?>">
                                            <?= $escape($isReturned ? 'Fix and resubmit' : ($actionLabels[$type] ?? 'Open')) ?>
                                        </button>
                                    <?php else: ?>
                                        <button class="btn-outline btn-sm" type="button" data-open-task-dialog="<?= $dialogId ?>">View</button>
                                    <?php endif; ?>
                                </div>

                                <dialog class="task-dialog employee-task-dialog" id="<?= $dialogId ?>" aria-labelledby="<?= $dialogId ?>-title">
                                    <header class="task-dialog-header">
                                        <div>
                                            <p class="tasks-eyebrow"><?= $escape($type) ?></p>
                                            <h2 id="<?= $dialogId ?>-title"><?= $escape($task['title']) ?></h2>
                                        </div>
                                        <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task details"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                    </header>
                                    <div class="task-dialog-body">
                                        <?php if (!empty($task['instructions'])): ?>
                                            <p class="ec-instructions"><?= nl2br($escape($task['instructions'])) ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($task['resource_url'])): ?>
                                            <a class="task-resource-link" href="<?= $escape($task['resource_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open task resource</a>
                                        <?php endif; ?>
                                        <?php if (!empty($task['schedule_at'])): ?>
                                            <p class="task-event-detail"><i class="fa-regular fa-clock" aria-hidden="true"></i>
                                                <?= $escape(date('M j, Y g:i A', strtotime($task['schedule_at']))) ?>
                                                <?php if (!empty($task['location'])): ?> · <?= $escape($task['location']) ?><?php endif; ?>
                                                <?php if (!empty($task['facilitator'])): ?> · <?= $escape($task['facilitator']) ?><?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                        <?php if (!empty($task['latest_remarks'])): ?>
                                            <p class="task-review-remark"><strong>HR / Manager remark:</strong> <?= $escape($task['latest_remarks']) ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($task['latest_submission_id']) && !empty($task['latest_filename'])): ?>
                                            <a class="task-resource-link" href="?page=onboarding-task-file&submission_id=<?= (int) $task['latest_submission_id'] ?>"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><?= $escape($task['latest_filename']) ?></a>
                                        <?php endif; ?>

                                        <?php if (!empty($taskHistoryById[$taskId])): ?>
                                            <details class="task-submission-history-details">
                                                <summary>Submission history (<?= (int) $task['submission_count'] ?>)</summary>
                                                <?php foreach ($taskHistoryById[$taskId] as $item): ?>
                                                    <p>
                                                        <?= $escape(date('M j, Y g:i A', strtotime($item['submitted_at']))) ?>
                                                        <?php if (!empty($item['review_result'])): ?> · <?= $escape($item['review_result']) ?><?php endif; ?>
                                                        <?php if (!empty($item['reviewer_remarks'])): ?> · <?= $escape($item['reviewer_remarks']) ?><?php endif; ?>
                                                        <?php if (!empty($item['original_filename'])): ?> · <a href="?page=onboarding-task-file&submission_id=<?= (int) $item['submission_id'] ?>"><?= $escape($item['original_filename']) ?></a><?php endif; ?>
                                                    </p>
                                                <?php endforeach; ?>
                                            </details>
                                        <?php endif; ?>

                                        <?php if ($canSubmit): ?>
                                            <form class="employee-task-submit task-dialog-form" method="post" enctype="multipart/form-data">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="submit-task">
                                                <input type="hidden" name="tab" value="progress">
                                                <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                                <?php if ($type === 'Document Upload'):
                                                    $accept = !empty($task['allowed_file_types'])
                                                        ? '.' . str_replace(',', ',.', $task['allowed_file_types'])
                                                        : '.pdf,.jpg,.jpeg,.png,.doc,.docx';
                                                    ?>
                                                    <label for="task-file-<?= $taskId ?>">Upload file (<?= $escape(str_replace(',', ', ', $accept)) ?>)</label>
                                                    <input id="task-file-<?= $taskId ?>" type="file" name="task_file" accept="<?= $escape($accept) ?>" required>
                                                <?php elseif ($type === 'Acknowledgment'): ?>
                                                    <label class="task-acknowledgment"><input type="checkbox" name="acknowledged" value="1" required> I have read and agree to the policy or information above.</label>
                                                <?php elseif ($type === 'Quiz / Assessment'): ?>
                                                    <label for="task-response-<?= $taskId ?>">Score reported from the assessment (0-100)</label>
                                                    <input id="task-response-<?= $taskId ?>" type="number" name="response_text" min="0" max="100" step="1" required>
                                                <?php else: ?>
                                                    <label for="task-response-<?= $taskId ?>">Your response</label>
                                                    <textarea id="task-response-<?= $taskId ?>" name="response_text" rows="3" required placeholder="Enter your response..."></textarea>
                                                <?php endif; ?>
                                                <button class="btn-primary" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?= $type === 'Acknowledgment' ? 'Acknowledge' : 'Submit task' ?></button>
                                            </form>
                                        <?php elseif ($canStart): ?>
                                            <p class="task-waiting-note">Click "Start" on the checklist to submit this task.</p>
                                        <?php elseif ($key === 'waiting'): ?>
                                            <p class="task-waiting-note"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> <?= $escape($isMine ? 'Submitted and waiting for review.' : $meta . '.') ?></p>
                                        <?php endif; ?>
                                    </div>
                                </dialog>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>

            <?php if ($lockedCount > 0): ?>
                <p class="ec-locked">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <?= $lockedCount ?> more <?= $lockedCount === 1 ? 'task unlocks' : 'tasks unlock' ?> as earlier tasks are completed.
                </p>
            <?php endif; ?>
        </section>

        <?php if ($events): ?>
            <aside class="ec-card ec-schedule">
                <h2>Your schedule</h2>
                <ul>
                    <?php foreach ($events as $event):
                        $time = strtotime($event['schedule_at']);
                        ?>
                        <li>
                            <span class="ec-date"><small><?= date('M', $time) ?></small><strong><?= date('j', $time) ?></strong></span>
                            <div>
                                <h3><?= $escape($event['title']) ?></h3>
                                <p><?= date('g:i A', $time) ?><?php if (!empty($event['location'])): ?> · <?= $escape($event['location']) ?><?php endif; ?></p>
                                <?php if (!empty($event['facilitator'])): ?><p>With <?= $escape($event['facilitator']) ?></p><?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </aside>
        <?php endif; ?>
    </div>
<?php endif; ?>
