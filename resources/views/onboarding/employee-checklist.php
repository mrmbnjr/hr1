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
$locked = [];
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
        $locked[] = $task;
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
$allDone = $total > 0 && $done === $total;

// The to-do list is already ordered by urgency, so the first row is the next step.
$nextTask = $groups['todo'][0] ?? null;
$nextTaskId = $nextTask ? (int) $nextTask['task_id'] : 0;
$nextTaskIsNew = $nextTask !== null && $nextTask['status'] === 'not-started';
$nextTaskReturned = $nextTask !== null && $nextTask['status'] === 'needs-revision';
$nextTaskLate = $nextTask !== null && !empty($nextTask['is_overdue']);

// ---------- Summary figures (all derived from the same task list) ----------
$lockedCount = count($locked);
$waitingCount = count($groups['waiting']);
$overdueCount = count(array_filter($groups['todo'], static fn($t) => !empty($t['is_overdue'])));
$returnedCount = count(array_filter($groups['todo'], static fn($t) => $t['status'] === 'needs-revision'));

$requiredTasks = array_filter($employeeTasks, static fn($t) => !empty($t['is_required']));
$requiredDone = count(array_filter($requiredTasks, static fn($t) => in_array($t['status'], $doneStatuses, true)));

// Latest due date among unfinished tasks = target finish date.
$openDueDates = [];
foreach ($employeeTasks as $t) {
    if (!in_array($t['status'], $doneStatuses, true) && !empty($t['due_date'])) {
        $openDueDates[] = strtotime($t['due_date']);
    }
}
$targetDate = $openDueDates ? date('M j', max($openDueDates)) : null;

// Files the employee has already sent, and links HR attached to open tasks.
$files = [];
$resources = [];
foreach (['todo', 'waiting', 'done'] as $key) {
    foreach ($groups[$key] as $t) {
        if (!empty($t['latest_submission_id']) && !empty($t['latest_filename'])) {
            $files[] = $t;
        }
        if ($key !== 'done' && !empty($t['resource_url'])) {
            $resources[] = $t;
        }
    }
}

$tabs = [
    'todo' => ['To do', 'fa-circle-check', "You're all caught up."],
    'waiting' => ['With HR', 'fa-hourglass-half', 'Nothing is waiting on HR or your manager.'],
    'done' => ['Done', 'fa-list-check', 'Finished tasks will appear here.'],
];

// Open the tab that has something to show instead of an empty checklist.
$defaultTab = $todoCount > 0 ? 'todo' : (!empty($groups['waiting']) ? 'waiting' : 'done');
?>

<?php if ($total > 0): ?>
    <section class="ec-overview" aria-label="Onboarding progress">
        <div class="ec-card ec-focus<?= $nextTaskReturned ? ' is-returned' : ($nextTaskLate ? ' is-late' : '') ?>">
            <?php if ($allDone): ?>
                <p class="ec-eyebrow">All done</p>
                <h2><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Onboarding complete — welcome to the team.</h2>
            <?php elseif ($nextTask): ?>
                <p class="ec-eyebrow"><?= $nextTaskReturned ? 'Returned for changes' : 'Your next step' ?></p>
                <h2><?= $escape($nextTask['title']) ?></h2>
                <p class="ec-focus-meta">
                    <span><i class="fa-solid <?= $taskTypeIcon((string) $nextTask['task_type']) ?>" aria-hidden="true"></i> <?= $escape($nextTask['task_type']) ?></span>
                    <span class="ec-due<?= $nextTaskLate ? ' is-late' : '' ?>"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= $escape($dueText($nextTask)) ?></span>
                </p>
                <?php if ($nextTaskReturned && !empty($nextTask['latest_remarks'])): ?>
                    <p class="ec-focus-note"><?= $escape($nextTask['latest_remarks']) ?></p>
                <?php endif; ?>
                <div class="ec-focus-actions">
                    <?php if ($nextTaskIsNew): ?>
                        <form method="post">
                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                            <input type="hidden" name="action" value="start-task">
                            <input type="hidden" name="tab" value="progress">
                            <input type="hidden" name="task_id" value="<?= $nextTaskId ?>">
                            <button class="btn-primary btn-sm" type="submit">Start task</button>
                        </form>
                        <button class="btn-outline btn-sm" type="button" data-open-task-dialog="task-detail-<?= $nextTaskId ?>" data-ec-reveal-tab="ec-tab-todo">Details</button>
                    <?php else: ?>
                        <button class="btn-primary btn-sm" type="button" data-open-task-dialog="task-detail-<?= $nextTaskId ?>" data-ec-reveal-tab="ec-tab-todo">
                            <?= $nextTaskReturned ? 'Fix and resubmit' : 'Continue' ?>
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="ec-eyebrow">Nothing for you right now</p>
                <h2><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> Check back for updates.</h2>
            <?php endif; ?>
        </div>

        <div class="ec-card ec-progress">
            <div class="ec-ring" style="--ec-percent: <?= $percent ?>" role="progressbar" aria-label="Onboarding progress" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                <strong><?= $percent ?>%</strong>
            </div>
            <dl>
                <div><dt>All tasks</dt><dd><?= $done ?> of <?= $total ?></dd></div>
                <?php if ($requiredTasks): ?>
                    <div><dt>Required</dt><dd><?= $requiredDone ?> of <?= count($requiredTasks) ?></dd></div>
                <?php endif; ?>
                <?php if ($targetDate): ?>
                    <div><dt>Last due date</dt><dd><?= $targetDate ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <ul class="ec-stats">
        <?php foreach ([
            ['To do', $todoCount, 'fa-list-check', $returnedCount > 0 ? $returnedCount . ' returned' : 'Ready for you', ''],
            ['Overdue', $overdueCount, 'fa-triangle-exclamation', $overdueCount > 0 ? 'Do these first' : "You're on time", $overdueCount > 0 ? 'is-alert' : ''],
            ['With HR', $waitingCount, 'fa-hourglass-half', 'No action needed', ''],
            ['Locked', $lockedCount, 'fa-lock', 'Opens later', ''],
        ] as [$statLabel, $statValue, $statIcon, $statHint, $statClass]): ?>
            <li class="ec-card ec-stat <?= $statClass ?>">
                <i class="fa-solid <?= $statIcon ?>" aria-hidden="true"></i>
                <div>
                    <p><strong><?= $statValue ?></strong> <?= $statLabel ?></p>
                    <small><?= $escape($statHint) ?></small>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if (!$employeeTasks): ?>
    <section class="task-empty-state">
        <i class="fa-solid fa-list-check" aria-hidden="true"></i>
        <h2>Your checklist is being prepared</h2>
        <p>HR will assign your onboarding tasks. Contact HR if you need help.</p>
    </section>
<?php else: ?>
    <div class="ec-layout">
        <section class="ec-card ec-tabs" aria-label="Your tasks">
            <?php foreach ($tabs as $key => [$label]): ?>
                <input class="ec-tab-input" type="radio" name="ec-tab" id="ec-tab-<?= $key ?>" <?= $key === $defaultTab ? 'checked' : '' ?>>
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

            <?php if ($locked): ?>
                <details class="ec-locked">
                    <summary>
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        Coming up: <?= $lockedCount ?> locked <?= $lockedCount === 1 ? 'task' : 'tasks' ?>
                    </summary>
                    <ul>
                        <?php foreach ($locked as $task): ?>
                            <li><i class="fa-solid <?= $taskTypeIcon((string) $task['task_type']) ?>" aria-hidden="true"></i><?= $escape($task['title']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p>These open as earlier tasks are completed.</p>
                </details>
            <?php endif; ?>
        </section>

        <aside class="ec-aside">
            <section class="ec-card ec-side ec-schedule">
                <h2>Your schedule</h2>
                <?php if ($events): ?>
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
                <?php else: ?>
                    <p class="ec-side-empty">No upcoming sessions.</p>
                <?php endif; ?>
            </section>

            <?php if ($resources): ?>
                <section class="ec-card ec-side">
                    <h2>Resources</h2>
                    <ul>
                        <?php foreach ($resources as $item): ?>
                            <li><a class="ec-link" href="<?= $escape($item['resource_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span><?= $escape($item['title']) ?></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($files): ?>
                <section class="ec-card ec-side">
                    <h2>Your submitted files</h2>
                    <ul>
                        <?php foreach ($files as $item): ?>
                            <li><a class="ec-link" href="?page=onboarding-task-file&submission_id=<?= (int) $item['latest_submission_id'] ?>"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><span><?= $escape($item['latest_filename']) ?><small><?= $escape($item['title']) ?></small></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <section class="ec-card ec-side">
                <h2>How it works</h2>
                <ol class="ec-steps">
                    <li><strong>Start</strong> a task and read its instructions.</li>
                    <li><strong>Submit</strong> your file, answer or acknowledgment.</li>
                    <li><strong>Review:</strong> some tasks are checked by HR or your manager. Returned ones come back to To do with a remark.</li>
                </ol>
                <p class="ec-side-empty">Stuck on something? Contact HR.</p>
            </section>
        </aside>
    </div>
<?php endif; ?>