<?php

$pageTitle       = "Task Review";
$pageCSS         = "onboarding.css";
$pageDescription = "Review submitted onboarding tasks.";

if (!isset($_SESSION['user_id'])) {
    header("Location: " . url("?page=login"));
    exit;
}

$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$reviewQueue = $reviewQueue ?? [];
$latestSubmissions = $latestSubmissions ?? [];
$csrfToken = $csrfToken ?? '';
$role = $role ?? '';

?>

<?php require BASE_PATH . '/resources/views/includes/header.php'; ?>
<?php require BASE_PATH . '/resources/views/includes/sidebar.php'; ?>

<div class="main-content">

    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <main class="onboarding-page onboarding-task-review-page ot-hr" data-onboarding-section="task-review">
        <?php require BASE_PATH . '/resources/views/components/_alert.php'; ?>

        <header class="ot-hero">
            <div>
                <p class="ot-eyebrow">CANDIDATE ONBOARDING</p>
                <h1>Task Review</h1>
                <p>Review candidate submissions and return tasks that need revision.</p>
            </div>
            <div class="task-review-header-stat">
                <strong><?= (int) count($reviewQueue) ?></strong>
                <span>Pending <?= count($reviewQueue) === 1 ? 'submission' : 'submissions' ?></span>
            </div>
        </header>

        <?php if (!$reviewQueue): ?>
            <section class="task-empty-state task-review-empty">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <h2>No tasks waiting for review</h2>
                <p>Submitted onboarding tasks will appear here.</p>
            </section>
        <?php else: ?>
            <section class="task-review-list" aria-label="Submitted onboarding tasks">
                <?php foreach ($reviewQueue as $task):
                    $taskId = (int) $task['task_id'];
                    $submission = $latestSubmissions[$taskId] ?? null;
                    $dueLabel = !empty($task['due_date'])
                        ? date('M j, Y', strtotime($task['due_date']))
                        : 'No due date';
                    $submittedAt = !empty($submission['submitted_at'])
                        ? date('M j, Y g:i A', strtotime($submission['submitted_at']))
                        : 'Submission date unavailable';
                    ?>
                    <article class="task-review-card <?= !empty($task['is_overdue']) ? 'is-overdue' : '' ?>">
                        <header class="task-review-card-heading">
                            <div class="task-review-identity">
                                <span class="employee-avatar" aria-hidden="true">
                                    <?= $escape(strtoupper(substr((string) ($task['employee_name'] ?: 'N'), 0, 1))) ?>
                                </span>
                                <div>
                                    <h3><?= $escape($task['title']) ?></h3>
                                    <span><?= $escape($task['employee_name'] ?: 'Unassigned candidate') ?> · <?= $escape($task['position_name']) ?></span>
                                </div>
                            </div>
                            <span class="task-status task-status--submitted">
                                <i class="fa-solid fa-clock" aria-hidden="true"></i> Submitted
                            </span>
                        </header>

                        <div class="task-review-meta">
                            <span><i class="fa-solid fa-layer-group" aria-hidden="true"></i><?= $escape($task['phase_name']) ?></span>
                            <span><i class="fa-solid fa-list-check" aria-hidden="true"></i><?= $escape($task['task_type']) ?></span>
                            <span><i class="fa-regular fa-calendar" aria-hidden="true"></i>Due <?= $escape($dueLabel) ?></span>
                            <span><i class="fa-regular fa-clock" aria-hidden="true"></i>Submitted <?= $escape($submittedAt) ?></span>
                            <?php if (!empty($task['is_overdue'])): ?>
                                <span class="task-overdue-flag"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Overdue</span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($task['instructions'])): ?>
                            <p class="employee-task-instructions"><?= nl2br($escape($task['instructions'])) ?></p>
                        <?php endif; ?>

                        <?php if ($submission): ?>
                            <?php if (!empty($submission['original_filename'])): ?>
                                <a class="task-resource-link" href="?page=onboarding-task-file&submission_id=<?= (int) $submission['submission_id'] ?>">
                                    <i class="fa-solid fa-paperclip" aria-hidden="true"></i>
                                    <?= $escape($submission['original_filename']) ?>
                                </a>
                            <?php elseif (!empty($submission['response_text'])): ?>
                                <div class="task-submission-response">
                                    <strong>Candidate response</strong>
                                    <p><?= nl2br($escape($submission['response_text'])) ?></p>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($task['task_type'] === 'Quiz / Assessment'): ?>
                            <p class="task-review-remark">
                                <strong>Passing score:</strong> <?= (int) ($task['passing_score'] ?? 0) ?> / 100
                            </p>
                        <?php endif; ?>

                        <form class="task-review-form" method="post" action="?page=onboarding&section=task-review">
                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                            <input type="hidden" name="action" value="task-action">
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <label for="task-review-remark-<?= $taskId ?>">Review remarks</label>
                            <textarea id="task-review-remark-<?= $taskId ?>" name="remark" rows="3" placeholder="Optional for approval; required when returning for revision"></textarea>
                            <div class="task-review-actions">
                                <button class="btn-danger btn-sm" type="submit" name="task_action" value="return">
                                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Return for revision
                                </button>
                                <button class="btn-primary btn-sm" type="submit" name="task_action" value="approve">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Approve
                                </button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>

<?php require BASE_PATH . '/resources/views/includes/scripts.php' ?>
