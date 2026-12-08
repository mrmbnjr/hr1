<?php

/** @var array<int, array<string, mixed>> $employeeTasks */
/** @var array<int, array<string, mixed>> $employeeTaskPhases */
/** @var string $csrfToken */
/** @var array $taskHistoryById */

$pageTitle = 'Onboarding Tasks';
$pageCSS = 'onboarding.css';
$pageJS = 'onboarding-tasks.js';
$pageDescription = 'Manage onboarding phases and tasks.';

$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$taskStatusLabels = [
    'locked' => 'Locked',
    'not-started' => 'Not Started',
    'in-progress' => 'In Progress',
    'submitted' => 'Submitted',
    'needs-revision' => 'Needs Revision',
    'completed' => 'Completed',
    'waived' => 'Waived',
];
$taskTypeIcons = [
    'Document Upload' => 'fa-file-arrow-up',
    'Form / Information' => 'fa-rectangle-list',
    'Acknowledgment' => 'fa-file-signature',
    'Orientation / Event' => 'fa-calendar-check',
    'Training' => 'fa-graduation-cap',
    'Quiz / Assessment' => 'fa-clipboard-question',
    'Account Setup' => 'fa-user-gear',
    'HR / Internal Action' => 'fa-user-shield',
    'Evaluation' => 'fa-chart-line',
];
$taskTypeIcon = static fn($type): string => $taskTypeIcons[(string) $type] ?? 'fa-list-check';

require BASE_PATH . '/resources/views/includes/header.php';
require BASE_PATH . '/resources/views/includes/sidebar.php';
?>

<div class="main-content">
    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <main class="onboarding-page onboarding-tasks-page<?= ($role ?? '') !== 'EMP' ? ' ot-hr' : '' ?>">
        <?php require BASE_PATH . '/resources/views/components/_alert.php'; ?>

        <?php if (($role ?? '') === 'EMP'): ?>
            <?php
            $doneTasks = count(array_filter($employeeTasks, static fn($task) => in_array($task['status'], ['completed', 'waived'], true)));
            $taskTotal = count($employeeTasks);
            $percent = $taskTotal > 0 ? (int) round($doneTasks * 100 / $taskTotal) : 0;
            $tasksByPhase = [];
            foreach ($employeeTasks as $task) {
                $tasksByPhase[(int) $task['task_phase_id']][] = $task;
            }
            $nextTask = null;
            $nextTaskPriority = PHP_INT_MAX;
            foreach ($employeeTasks as $candidate) {
                if (
                    $candidate['assigned_to'] === 'New Hire'
                    && in_array($candidate['status'], ['not-started', 'in-progress', 'needs-revision'], true)
                    && $candidate['phase_status'] === 'in-progress'
                ) {
                    $priority = $candidate['status'] === 'needs-revision'
                        ? 0
                        : (!empty($candidate['is_overdue']) ? 1 : 2);
                    if ($priority < $nextTaskPriority) {
                        $nextTask = $candidate;
                        $nextTaskPriority = $priority;
                    }
                }
            }
            ?>
            <header class="tasks-heading employee-welcome-card">
                <div>
                    <p class="tasks-eyebrow">EMPLOYEE SELF-SERVICE</p>
                    <h1>Onboarding Checklist</h1>
                    <p>Complete your assigned steps and check back for updates from HR and your manager.</p>
                    <div class="welcome-next-task">
                        <i class="fa-solid <?= $nextTask ? $taskTypeIcon($nextTask['task_type']) : 'fa-circle-check' ?>" aria-hidden="true"></i>
                        <span>
                            <strong><?= $nextTask ? 'Next task' : "You're all caught up" ?></strong>
                            <span><?= $nextTask ? $escape($nextTask['title']) : 'There are no available tasks in your current phase.' ?></span>
                        </span>
                    </div>
                </div>
                <div class="tasks-progress-summary">
                    <strong><?= $percent ?>%</strong>
                    <span><?= $doneTasks ?> of <?= $taskTotal ?> tasks complete</span>
                    <div class="task-progress-track" role="progressbar" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                        <span style="width: <?= $percent ?>%"></span>
                    </div>
                </div>
            </header>

            <?php if (!$employeeTaskPhases): ?>
                <section class="task-empty-state">
                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                    <h2>Your checklist is being prepared</h2>
                    <p>HR will assign your onboarding tasks. Contact HR if you need help.</p>
                </section>
            <?php else: ?>
                <nav class="employee-phase-stepper" aria-label="Onboarding phase progress">
                    <?php foreach ($employeeTaskPhases as $phase):
                        $stepState = $phase['status'];
                        ?>
                        <div class="employee-phase-step employee-phase-step--<?= $escape($stepState) ?>" aria-current="<?= $stepState === 'in-progress' ? 'step' : 'false' ?>">
                            <span class="employee-phase-step-marker">
                                <?php if ($stepState === 'completed'): ?><i class="fa-solid fa-check" aria-hidden="true"></i>
                                <?php elseif ($stepState === 'locked'): ?><i class="fa-solid fa-lock" aria-hidden="true"></i>
                                <?php else: ?><?= (int) $phase['phase_number'] ?><?php endif; ?>
                            </span>
                            <span class="employee-phase-step-label"><?= $escape($phase['phase_name']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </nav>
                <div class="employee-phase-list">
                    <?php foreach ($employeeTaskPhases as $phase):
                        $phaseTasks = $tasksByPhase[(int) $phase['task_phase_id']] ?? [];
                        $phaseStatus = $phase['status'];
                        $phaseDone = $phaseStatus === 'completed';
                        ?>
                        <details class="employee-phase <?= $phaseStatus === 'locked' ? 'is-locked' : '' ?>" <?= $phaseStatus === 'in-progress' ? 'open' : '' ?>>
                            <summary class="employee-phase-header">
                                <span class="phase-number"><?= (int) $phase['phase_number'] ?></span>
                                <div>
                                    <h2><?= $escape($phase['phase_name']) ?></h2>
                                    <p><?= $escape($phase['phase_description'] ?: 'Complete the tasks in this phase.') ?></p>
                                </div>
                                <span class="task-status task-status--<?= $escape($phaseStatus) ?>">
                                    <?= $phaseDone ? 'Completed' : ($phaseStatus === 'locked' ? 'Locked' : 'In Progress') ?>
                                </span>
                                <i class="fa-solid fa-chevron-down employee-phase-chevron" aria-hidden="true"></i>
                            </summary>
                            <?php if ($phaseStatus === 'locked'): ?>
                                <p class="phase-locked-note"><i class="fa-solid fa-lock" aria-hidden="true"></i>
                                    This phase unlocks after required tasks in the previous phase are complete.
                                </p>
                            <?php endif; ?>

                            <div class="employee-task-list">
                                <?php if (!$phaseTasks): ?><p class="task-empty-inline">No tasks are currently assigned in this phase.</p><?php endif; ?>
                                <?php foreach ($phaseTasks as $task):
                                    $status = (string) $task['status'];
                                    $newHireAction = $task['assigned_to'] === 'New Hire';
                                    $canStart = $newHireAction && $status === 'not-started' && $phaseStatus === 'in-progress';
                                    $canSubmit = $newHireAction
                                        && in_array($status, ['in-progress', 'needs-revision'], true)
                                        && $phaseStatus === 'in-progress';
                                    $dueLabel = !empty($task['due_date']) ? date('M j, Y', strtotime($task['due_date'])) : 'No due date';
                                    $dialogId = 'task-detail-' . (int) $task['task_id'];
                                    $taskActionLabel = [
                                        'Document Upload' => 'Upload',
                                        'Form / Information' => 'Fill out',
                                        'Acknowledgment' => 'Acknowledge',
                                        'Orientation / Event' => 'View schedule',
                                        'Training' => 'Submit completion',
                                        'Quiz / Assessment' => 'Report quiz score',
                                        'Account Setup' => 'Submit setup details',
                                        'HR / Internal Action' => 'View task',
                                        'Evaluation' => 'Submit evaluation',
                                    ][$task['task_type']] ?? 'View task';
                                    ?>
                                    <article class="employee-task-card <?= !empty($task['is_overdue']) ? 'is-overdue' : '' ?> <?= $status === 'needs-revision' ? 'needs-revision' : '' ?>">
                                        <div class="employee-task-main">
                                            <div class="employee-task-title-row">
                                                <span class="task-type-icon" aria-hidden="true"><i class="fa-solid <?= $taskTypeIcon($task['task_type']) ?>"></i></span>
                                                <h3><?= $escape($task['title']) ?></h3>
                                            </div>
                                            <div class="employee-task-meta">
                                                <span><i class="fa-solid <?= $taskTypeIcon($task['task_type']) ?>" aria-hidden="true"></i><?= $escape($task['task_type']) ?></span>
                                                <span><i class="fa-regular fa-calendar" aria-hidden="true"></i><?= $escape($dueLabel) ?></span>
                                                <span class="task-requirement <?= !empty($task['is_required']) ? 'is-required' : 'is-optional' ?>">
                                                    <?= !empty($task['is_required']) ? 'Required' : 'Optional' ?>
                                                </span>
                                                <?php if (!$newHireAction): ?>
                                                    <span class="waiting-on"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>Waiting on <?= $escape($task['assigned_to']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($task['instructions'])): ?>
                                                <p class="employee-task-instructions"><?= $escape($task['instructions']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="employee-task-state">
                                            <span class="task-status task-status--<?= $escape($status) ?>">
                                                <i class="fa-solid <?= $status === 'completed' ? 'fa-check' : ($status === 'locked' ? 'fa-lock' : ($status === 'needs-revision' ? 'fa-rotate-left' : 'fa-clock')) ?>" aria-hidden="true"></i>
                                                <?= $escape($taskStatusLabels[$status] ?? $status) ?>
                                            </span>
                                            <?php if (!empty($task['is_overdue'])): ?><span class="task-overdue-flag"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Overdue</span><?php endif; ?>
                                        </div>
                                        <?php if ($newHireAction): ?>
                                            <?php if ($canStart): ?>
                                                <form method="post" class="employee-task-submit">
                                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="start-task">
                                                    <input type="hidden" name="tab" value="progress">
                                                    <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                    <button class="btn-primary btn-sm" type="submit"><i class="fa-solid fa-play" aria-hidden="true"></i> Start task</button>
                                                </form>
                                            <?php elseif ($canSubmit || in_array($status, ['submitted', 'completed', 'waived', 'needs-revision'], true)): ?>
                                                <button class="btn-outline btn-sm" type="button" data-open-task-dialog="<?= $escape($dialogId) ?>">
                                                    <?= $canSubmit ? '<i class="fa-solid ' . $taskTypeIcon($task['task_type']) . '" aria-hidden="true"></i> ' . $escape($taskActionLabel) : 'View details' ?>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn-outline btn-sm" type="button" disabled><i class="fa-solid fa-lock" aria-hidden="true"></i> Locked</button>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <dialog class="task-dialog employee-task-dialog" id="<?= $escape($dialogId) ?>" aria-labelledby="<?= $escape($dialogId) ?>-title">
                                            <header class="task-dialog-header">
                                                <div>
                                                    <p class="tasks-eyebrow"><?= $escape($task['task_type']) ?></p>
                                                    <h2 id="<?= $escape($dialogId) ?>-title"><?= $escape($task['title']) ?></h2>
                                                </div>
                                                <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task details"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                            </header>
                                            <div class="task-dialog-body">
                                                <?php if (!empty($task['instructions'])): ?><p class="employee-task-instructions"><?= nl2br($escape($task['instructions'])) ?></p><?php endif; ?>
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
                                                <?php if (!empty($task['latest_remarks'])): ?><p class="task-review-remark"><strong>HR / Manager remark:</strong> <?= $escape($task['latest_remarks']) ?></p><?php endif; ?>
                                                <?php if (!empty($task['latest_submission_id']) && !empty($task['latest_filename'])): ?>
                                                    <a class="task-resource-link" href="?page=onboarding-task-file&submission_id=<?= (int) $task['latest_submission_id'] ?>"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><?= $escape($task['latest_filename']) ?></a>
                                                <?php endif; ?>
                                                <?php if (!empty($taskHistoryById[(int) $task['task_id']])): ?>
                                                    <details class="task-submission-history-details">
                                                        <summary>Submission history (<?= (int) $task['submission_count'] ?>)</summary>
                                                        <?php foreach ($taskHistoryById[(int) $task['task_id']] as $historyItem): ?>
                                                            <p>
                                                                <?= $escape(date('M j, Y g:i A', strtotime($historyItem['submitted_at']))) ?>
                                                                <?php if (!empty($historyItem['review_result'])): ?> · <?= $escape($historyItem['review_result']) ?><?php endif; ?>
                                                                <?php if (!empty($historyItem['reviewer_remarks'])): ?> · <?= $escape($historyItem['reviewer_remarks']) ?><?php endif; ?>
                                                                <?php if (!empty($historyItem['original_filename'])): ?> · <a href="?page=onboarding-task-file&submission_id=<?= (int) $historyItem['submission_id'] ?>"><?= $escape($historyItem['original_filename']) ?></a><?php endif; ?>
                                                            </p>
                                                        <?php endforeach; ?>
                                                    </details>
                                                <?php endif; ?>
                                                <?php if ($canSubmit): ?>
                                                    <form class="employee-task-submit task-dialog-form" method="post" enctype="multipart/form-data">
                                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="submit-task">
                                                        <input type="hidden" name="tab" value="progress">
                                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                        <?php if ($task['task_type'] === 'Document Upload'): ?>
                                                            <label for="task-file-<?= (int) $task['task_id'] ?>">Upload file</label>
                                                            <input id="task-file-<?= (int) $task['task_id'] ?>" type="file" name="task_file" required accept="<?= $escape($task['allowed_file_types'] ? '.' . str_replace(',', ',.', $task['allowed_file_types']) : '.pdf,.jpg,.jpeg,.png,.doc,.docx') ?>">
                                                        <?php elseif ($task['task_type'] === 'Acknowledgment'): ?>
                                                            <label class="task-acknowledgment"><input type="checkbox" name="acknowledged" value="1" required> I have read and agree to the policy or information above.</label>
                                                        <?php elseif ($task['task_type'] === 'Quiz / Assessment'): ?>
                                                            <label for="task-response-<?= (int) $task['task_id'] ?>">Score reported from the assessment (0-100)</label>
                                                            <input id="task-response-<?= (int) $task['task_id'] ?>" type="number" name="response_text" min="0" max="100" step="1" required>
                                                        <?php else: ?>
                                                            <label for="task-response-<?= (int) $task['task_id'] ?>">Your response</label>
                                                            <textarea id="task-response-<?= (int) $task['task_id'] ?>" name="response_text" rows="3" required placeholder="Enter your response..."></textarea>
                                                        <?php endif; ?>
                                                        <button class="btn-primary" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?= $task['task_type'] === 'Acknowledgment' ? 'Acknowledge' : 'Submit task' ?></button>
                                                    </form>
                                                <?php elseif (!$newHireAction): ?>
                                                    <p class="task-waiting-note"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> This task is assigned to <?= $escape($task['assigned_to']) ?>.</p>
                                                <?php elseif ($status === 'submitted'): ?>
                                                    <p class="task-waiting-note"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> Submitted and waiting for review.</p>
                                                <?php endif; ?>
                                            </div>
                                        </dialog>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <?php
            $templates = $templates ?? [];
            $positions = $positions ?? [];
            $taskTypes = $taskTypes ?? [];
            $staffUsers = $staffUsers ?? [];
            $hireProgress = $hireProgress ?? [];
            $selectedTemplate = $selectedTemplate ?? null;
            $canManage = in_array($role ?? '', ['ADMIN', 'HR'], true);
            $staffNameById = [];
            foreach ($staffUsers as $staffUser) {
                $staffNameById[(int) $staffUser['user_id']] = (string) $staffUser['username'];
            }
            ?>
            <header class="ot-hero">
                <div>
                    <p class="ot-eyebrow">CANDIDATE ONBOARDING</p>
                    <h1>Onboarding Tasks</h1>
                    <p>Set up the tasks in each phase. Review submissions in Task Review.</p>
                </div>
                <button class="btn-outline btn-sm" type="button" data-open-task-dialog="ot-hire-picker">
                    <i class="fa-solid fa-user-check" aria-hidden="true"></i> Candidate checklists
                </button>
            </header>

            <dialog class="task-dialog ot-small-dialog" id="ot-hire-picker" aria-labelledby="ot-hire-picker-title">
                <header class="task-dialog-header">
                    <div><h2 id="ot-hire-picker-title">Candidate checklists</h2></div>
                    <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </header>
                <div class="task-dialog-body">
                    <?php if (!$hireProgress): ?>
                        <p class="ot-muted">No onboarding records yet.</p>
                    <?php else: ?>
                        <input class="ot-search" type="search" data-task-filter="hires" placeholder="Search name or position" aria-label="Search candidates">
                        <ul class="ot-hire-list">
                            <?php foreach ($hireProgress as $hire): ?>
                                <li data-hire-search="<?= $escape(mb_strtolower($hire['fullname'] . ' ' . $hire['position_name'])) ?>">
                                    <a href="?page=onboarding&section=tasks&employee_id=<?= (int) $hire['employee_id'] ?>">
                                        <span><strong><?= $escape($hire['fullname']) ?></strong><small><?= $escape($hire['position_name']) ?> · <?= $escape($hire['current_phase']) ?></small></span>
                                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="ot-muted task-hire-no-match" hidden>No candidates match your search.</p>
                    <?php endif; ?>
                </div>
            </dialog>

            <nav class="ot-lists" aria-label="Task lists by position">
                <span class="ot-lists-label">Tasks for</span>
                <?php foreach ($templates as $template):
                    $isSelected = (int) ($selectedTemplate['template_id'] ?? 0) === (int) $template['template_id'];
                    ?>
                    <div class="ot-chip-item <?= $isSelected ? 'is-selected' : '' ?>">
                        <a class="ot-chip <?= $isSelected ? 'is-selected' : '' ?>" <?= $isSelected ? 'aria-current="page"' : '' ?>
                            title="<?= $escape($template['template_name']) ?>"
                            href="?page=onboarding&section=tasks&tab=templates&template_id=<?= (int) $template['template_id'] ?>">
                            <?= $escape($template['position_name'] ?: 'All positions') ?>
                            <span><?= (int) $template['task_count'] ?></span>
                        </a>
                        <?php if ($canManage && empty($template['is_default'])): ?>
                            <form method="post" class="ot-chip-remove-form" data-confirm="Remove this task list? Tasks already assigned to candidates will stay unchanged.">
                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="action" value="deactivate-template">
                                <input type="hidden" name="tab" value="templates">
                                <input type="hidden" name="template_id" value="<?= (int) $template['template_id'] ?>">
                                <button class="ot-chip-remove" type="submit" aria-label="Remove <?= $escape($template['position_name'] ?: $template['template_name']) ?> task list" title="Remove task list">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($canManage): ?>
                    <button class="ot-chip ot-chip--add" type="button" data-open-task-dialog="ot-add-list"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add list</button>
                <?php endif; ?>
            </nav>

            <?php if ($canManage): ?>
                <dialog class="task-dialog ot-small-dialog" id="ot-add-list" aria-labelledby="ot-add-list-title">
                    <header class="task-dialog-header">
                        <div><h2 id="ot-add-list-title">Add task list</h2></div>
                        <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </header>
                    <form method="post" class="task-form-grid task-dialog-body">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="create-template">
                        <input type="hidden" name="tab" value="templates">
                        <p class="ot-note task-form-wide">A position's own list is used instead of the All positions list, so include the common tasks too.</p>
                        <label class="task-form-wide">List name<input name="template_name" maxlength="150" required></label>
                        <label class="task-form-wide">Applies to position<select name="position_id"><option value="">All positions</option>
                            <?php foreach ($positions as $position): ?><option value="<?= (int) $position['position_id'] ?>"><?= $escape($position['position_name']) ?></option><?php endforeach; ?>
                        </select></label>
                        <div class="task-dialog-actions"><button class="btn-primary" type="submit">Add task list</button></div>
                    </form>
                </dialog>
            <?php endif; ?>

            <?php if (!$selectedTemplate): ?>
                <section class="ot-empty">
                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                    <h2><?= $templates ? 'Choose a task list' : 'No task lists yet' ?></h2>
                    <p><?= $templates ? 'Select a position above to see its phases and tasks.' : 'Add a list to start setting up onboarding tasks.' ?></p>
                </section>
            <?php else: ?>
                <div class="ot-section-head">
                    <div>
                        <h2><?= $escape($selectedTemplate['template_name']) ?></h2>
                        <p><?= count($selectedTemplate['phases']) ?> phases · <?= count($selectedTemplate['tasks']) ?> tasks</p>
                    </div>
                    <?php if ($canManage): ?>
                        <button class="btn-primary btn-sm" type="button" data-open-task-dialog="ot-add-phase"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add phase</button>
                    <?php endif; ?>
                </div>

                <?php if ($canManage): ?>
                    <dialog class="task-dialog ot-small-dialog" id="ot-add-phase" aria-labelledby="ot-add-phase-title">
                        <header class="task-dialog-header">
                            <div><h2 id="ot-add-phase-title">Add phase</h2></div>
                            <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                        </header>
                        <form method="post" class="task-form-grid task-dialog-body">
                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                            <input type="hidden" name="action" value="add-phase">
                            <input type="hidden" name="tab" value="templates">
                            <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                            <label class="task-form-wide">Phase name<input name="phase_name" maxlength="100" required></label>
                            <label class="task-form-wide">Phase description<input name="phase_description"></label>
                            <div class="task-dialog-actions"><button class="btn-primary" type="submit">Add phase</button></div>
                        </form>
                    </dialog>
                <?php endif; ?>

                <?php if (empty($selectedTemplate['phases'])): ?>
                    <section class="ot-empty"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><h2>No phases yet</h2><p>Add a phase to start adding tasks.</p></section>
                <?php endif; ?>

                <div class="ot-phases">
                    <?php foreach ($selectedTemplate['phases'] as $phase):
                        $phaseTasks = array_values(array_filter($selectedTemplate['tasks'], static fn($row) => (int) $row['template_phase_id'] === (int) $phase['template_phase_id']));
                        ?>
                        <details class="ot-phase" open>
                            <summary>
                                <span class="ot-phase-number"><?= (int) $phase['phase_number'] ?></span>
                                <span class="ot-phase-title">
                                    <strong><?= $escape($phase['phase_name']) ?></strong>
                                    <?php if (!empty($phase['phase_description'])): ?><small><?= $escape($phase['phase_description']) ?></small><?php endif; ?>
                                </span>
                                <span class="ot-count"><?= count($phaseTasks) ?> <?= count($phaseTasks) === 1 ? 'task' : 'tasks' ?></span>
                                <?php if ($canManage): ?>
                                    <span class="ot-phase-actions">
                                        <button class="ot-icon-btn" type="button" data-open-task-dialog="edit-phase-<?= (int) $phase['template_phase_id'] ?>" aria-label="Edit <?= $escape($phase['phase_name']) ?> phase" title="Edit phase"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                        <button class="ot-icon-btn ot-icon-btn--danger" type="button" data-phase-delete="delete-phase-<?= (int) $phase['template_phase_id'] ?>" data-has-tasks="<?= $phaseTasks ? 'true' : 'false' ?>" aria-label="Delete <?= $escape($phase['phase_name']) ?> phase" title="<?= $phaseTasks ? 'Delete the tasks in this phase first' : 'Delete phase' ?>"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                    </span>
                                <?php endif; ?>
                                <i class="fa-solid fa-chevron-down ot-chevron" aria-hidden="true"></i>
                            </summary>

                            <?php if ($canManage): ?>
                                <form id="delete-phase-<?= (int) $phase['template_phase_id'] ?>" method="post" data-confirm="Delete this empty phase?" hidden>
                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete-template-phase">
                                    <input type="hidden" name="tab" value="templates">
                                    <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                    <input type="hidden" name="template_phase_id" value="<?= (int) $phase['template_phase_id'] ?>">
                                </form>
                                <dialog class="task-dialog ot-small-dialog" id="edit-phase-<?= (int) $phase['template_phase_id'] ?>" aria-labelledby="edit-phase-title-<?= (int) $phase['template_phase_id'] ?>">
                                    <header class="task-dialog-header">
                                        <div><h2 id="edit-phase-title-<?= (int) $phase['template_phase_id'] ?>">Edit phase</h2></div>
                                        <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                    </header>
                                    <form method="post" class="task-form-grid task-dialog-body">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="save-template-phase">
                                        <input type="hidden" name="tab" value="templates">
                                        <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                        <input type="hidden" name="template_phase_id" value="<?= (int) $phase['template_phase_id'] ?>">
                                        <label class="task-form-wide">Phase name<input name="phase_name" maxlength="100" value="<?= $escape($phase['phase_name']) ?>" required></label>
                                        <label class="task-form-wide">Phase description<textarea name="phase_description" rows="3"><?= $escape($phase['phase_description'] ?? '') ?></textarea></label>
                                        <div class="task-dialog-actions"><button class="btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save phase</button></div>
                                    </form>
                                </dialog>
                            <?php endif; ?>

                            <?php if (!$phaseTasks): ?><p class="ot-phase-empty">No tasks in this phase yet.</p><?php endif; ?>
                            <?php foreach ($phaseTasks as $taskIndex => $templateTask):
                                $assignedUserId = (int) ($templateTask['assigned_user_id'] ?? 0);
                                $assigneeLabel = $assignedUserId > 0
                                    ? ($staffNameById[$assignedUserId] ?? $templateTask['assigned_to'])
                                    : $templateTask['assigned_to'];
                                $offset = $templateTask['due_days_offset'];
                                if ($offset === null || $offset === '') {
                                    $dueText = '';
                                } elseif ((int) $offset === 0) {
                                    $dueText = 'Due on start date';
                                } else {
                                    $days = abs((int) $offset);
                                    $dueText = 'Due ' . $days . ($days === 1 ? ' day ' : ' days ') . ((int) $offset < 0 ? 'before start' : 'after start');
                                }
                                ?>
                                <article class="ot-row">
                                    <span class="task-type-icon" aria-hidden="true"><i class="fa-solid <?= $taskTypeIcon($templateTask['task_type']) ?>"></i></span>
                                    <div class="ot-row-main">
                                        <h3><?= $escape($templateTask['title']) ?></h3>
                                        <p>
                                            <span><?= $escape($templateTask['task_type']) ?></span>
                                            <span><i class="fa-regular fa-user" aria-hidden="true"></i> <?= $escape($assigneeLabel) ?></span>
                                            <?php if ($dueText !== ''): ?><span><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= $escape($dueText) ?></span><?php endif; ?>
                                        </p>
                                    </div>
                                    <?php if (empty($templateTask['is_required'])): ?><span class="task-requirement is-optional">Optional</span><?php else: ?><span></span><?php endif; ?>
                                    <?php if ($canManage): ?>
                                        <div class="ot-actions">
                                            <form method="post">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="move-template-task">
                                                <input type="hidden" name="tab" value="templates">
                                                <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                                <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                                <button class="ot-icon-btn" name="direction" value="up" type="submit" aria-label="Move task up" title="Move up" <?= $taskIndex === 0 ? 'disabled' : '' ?>><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
                                                <button class="ot-icon-btn" name="direction" value="down" type="submit" aria-label="Move task down" title="Move down" <?= $taskIndex === count($phaseTasks) - 1 ? 'disabled' : '' ?>><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
                                            </form>
                                            <button class="ot-icon-btn" type="button" data-open-task-dialog="template-task-<?= (int) $templateTask['template_task_id'] ?>" aria-label="Edit task" title="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                            <form method="post" data-confirm="Delete this task? Tasks already assigned to candidates will stay unchanged.">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete-template-task">
                                                <input type="hidden" name="tab" value="templates">
                                                <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                                <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                                <button class="ot-icon-btn ot-icon-btn--danger" type="submit" aria-label="Delete task" title="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                        <dialog class="task-dialog task-editor-dialog" id="template-task-<?= (int) $templateTask['template_task_id'] ?>" aria-labelledby="template-task-title-<?= (int) $templateTask['template_task_id'] ?>">
                                        <header class="task-dialog-header">
                                            <div><p class="tasks-eyebrow">TASK</p><h2 id="template-task-title-<?= (int) $templateTask['template_task_id'] ?>">Edit task</h2></div>
                                            <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task form"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                        </header>
                                    <form method="post" class="task-form-grid task-dialog-body">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="save-template-task">
                                        <input type="hidden" name="tab" value="templates">
                                        <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                        <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                        <fieldset class="task-form-group">
                                            <legend>Basic info</legend>
                                        <label>Title<input name="title" maxlength="180" value="<?= $escape($templateTask['title']) ?>" required></label>
                                        <label>Phase<select name="template_phase_id" required><?php foreach ($selectedTemplate['phases'] as $phaseOption): ?><option value="<?= (int) $phaseOption['template_phase_id'] ?>" <?= (int) $phaseOption['template_phase_id'] === (int) $phase['template_phase_id'] ? 'selected' : '' ?>><?= $escape($phaseOption['phase_name']) ?></option><?php endforeach; ?></select></label>
                                        <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option <?= $type === $templateTask['task_type'] ? 'selected' : '' ?>><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                                        <label class="task-form-wide">Instructions<textarea name="instructions" rows="3"><?= $escape($templateTask['instructions']) ?></textarea></label>
                                        </fieldset>
                                        <fieldset class="task-form-group">
                                            <legend>Assignment</legend>
                                        <label>Assigned to<select name="assigned_to"><?php foreach (['New Hire', 'HR Staff', 'Manager'] as $value): ?><option value="<?= $escape($value) ?>" <?= $value === $templateTask['assigned_to'] ? 'selected' : '' ?>><?= $escape($value === 'New Hire' ? 'Candidate' : $value) ?></option><?php endforeach; ?></select></label>
                                        <label>Assigned staff member<select name="assigned_user_id" class="task-assignee-select">
                                            <option value="">Role queue</option>
                                            <?php foreach ($staffUsers as $staffUser): ?>
                                                <option value="<?= (int) $staffUser['user_id'] ?>" data-role="<?= $escape($staffUser['role_code']) ?>"
                                                    <?= (int) ($templateTask['assigned_user_id'] ?? 0) === (int) $staffUser['user_id'] ? 'selected' : '' ?>>
                                                    <?= $escape($staffUser['username']) ?> (<?= $escape($staffUser['role_code']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select></label>
                                        <label>Verified by<select name="verified_by" class="task-verifier-select"><?php foreach (['HR Staff', 'Manager', 'Automatic'] as $value): ?><option <?= $value === $templateTask['verified_by'] ? 'selected' : '' ?>><?= $escape($value) ?></option><?php endforeach; ?></select></label>
                                        <label>Prerequisite task<select name="prerequisite_template_task_id">
                                            <option value="">None</option>
                                            <?php foreach ($selectedTemplate['tasks'] as $prerequisite): ?>
                                                <?php if ((int) $prerequisite['template_phase_id'] === (int) $phase['template_phase_id'] && (int) $prerequisite['template_task_id'] !== (int) $templateTask['template_task_id']): ?>
                                                    <option value="<?= (int) $prerequisite['template_task_id'] ?>" <?= (int) ($templateTask['prerequisite_template_task_id'] ?? 0) === (int) $prerequisite['template_task_id'] ? 'selected' : '' ?>><?= $escape($prerequisite['title']) ?></option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select></label>
                                        </fieldset>
                                        <fieldset class="task-form-group">
                                            <legend>Schedule</legend>
                                        <label>Relative due date (days from start)<input type="number" name="due_days_offset" min="-3650" max="3650" value="<?= $escape($templateTask['due_days_offset']) ?>"></label>
                                        <label>Resource URL<input type="url" name="resource_url" value="<?= $escape($templateTask['resource_url']) ?>"></label>
                                        <label data-task-field="event">Event date and time<input type="datetime-local" name="schedule_at" value="<?= !empty($templateTask['schedule_at']) ? $escape(date('Y-m-d\TH:i', strtotime($templateTask['schedule_at']))) : '' ?>"></label>
                                        <label data-task-field="event">Location<input name="location" value="<?= $escape($templateTask['location']) ?>"></label>
                                        <label data-task-field="event">Facilitator<input name="facilitator" value="<?= $escape($templateTask['facilitator']) ?>"></label>
                                        </fieldset>
                                        <fieldset class="task-form-group">
                                            <legend>Requirements</legend>
                                        <label data-task-field="upload">Allowed upload extensions<input name="allowed_file_types" value="<?= $escape($templateTask['allowed_file_types']) ?>" placeholder="pdf,jpg,png"></label>
                                        <label data-task-field="upload">Max file size (MB)<input type="number" name="max_file_size_mb" min="1" max="100" value="<?= $escape($templateTask['max_file_size_mb']) ?>"></label>
                                        <label data-task-field="quiz">Passing score (%)<input type="number" name="passing_score" min="0" max="100" value="<?= $escape($templateTask['passing_score']) ?>"></label>
                                        <label class="task-checkbox"><input type="checkbox" name="is_required" <?= !empty($templateTask['is_required']) ? 'checked' : '' ?>> Required</label>
                                        </fieldset>
                                        <div class="task-dialog-actions"><button class="btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save task</button></div>
                                    </form>
                                    </dialog>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>

                            <?php if ($canManage): ?>
                                <button class="ot-add-task" type="button" data-open-task-dialog="add-template-task-<?= (int) $phase['template_phase_id'] ?>"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add task</button>
                                <dialog class="task-dialog task-editor-dialog" id="add-template-task-<?= (int) $phase['template_phase_id'] ?>" aria-labelledby="add-template-task-title-<?= (int) $phase['template_phase_id'] ?>">
                                <header class="task-dialog-header">
                                    <div><p class="tasks-eyebrow">PHASE <?= (int) $phase['phase_number'] ?></p><h2 id="add-template-task-title-<?= (int) $phase['template_phase_id'] ?>">Add task</h2></div>
                                    <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task form"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                </header>
                                <form method="post" class="task-form-grid task-dialog-body">
                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="save-template-task">
                                    <input type="hidden" name="tab" value="templates">
                                    <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                    <input type="hidden" name="template_phase_id" value="<?= (int) $phase['template_phase_id'] ?>">
                                    <fieldset class="task-form-group">
                                        <legend>Basic info</legend>
                                    <label>Title<input name="title" maxlength="180" required></label>
                                    <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                                    <label class="task-form-wide">Instructions<textarea name="instructions" rows="3"></textarea></label>
                                    </fieldset>
                                    <fieldset class="task-form-group">
                                        <legend>Assignment</legend>
                                    <label>Assigned to<select name="assigned_to"><option value="New Hire">Candidate</option><option>HR Staff</option><option>Manager</option></select></label>
                                    <label>Assigned staff member<select name="assigned_user_id" class="task-assignee-select">
                                        <option value="">Role queue</option>
                                        <?php foreach ($staffUsers as $staffUser): ?><option value="<?= (int) $staffUser['user_id'] ?>" data-role="<?= $escape($staffUser['role_code']) ?>"><?= $escape($staffUser['username']) ?> (<?= $escape($staffUser['role_code']) ?>)</option><?php endforeach; ?>
                                    </select></label>
                                    <label>Verified by<select name="verified_by" class="task-verifier-select"><option>HR Staff</option><option>Manager</option><option>Automatic</option></select></label>
                                    <label>Prerequisite task<select name="prerequisite_template_task_id">
                                        <option value="">None</option>
                                        <?php foreach ($selectedTemplate['tasks'] as $prerequisite): ?>
                                            <?php if ((int) $prerequisite['template_phase_id'] === (int) $phase['template_phase_id']): ?>
                                                <option value="<?= (int) $prerequisite['template_task_id'] ?>"><?= $escape($prerequisite['title']) ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select></label>
                                    </fieldset>
                                    <fieldset class="task-form-group">
                                        <legend>Schedule</legend>
                                    <label>Relative due date (days from start)<input type="number" name="due_days_offset" min="-3650" max="3650"></label>
                                    <label>Resource URL<input type="url" name="resource_url"></label>
                                    <label data-task-field="event">Event date and time<input type="datetime-local" name="schedule_at"></label>
                                    <label data-task-field="event">Location<input name="location"></label>
                                    <label data-task-field="event">Facilitator<input name="facilitator"></label>
                                    </fieldset>
                                    <fieldset class="task-form-group">
                                        <legend>Requirements</legend>
                                    <label data-task-field="upload">Allowed upload extensions<input name="allowed_file_types" placeholder="pdf,jpg,png"></label>
                                    <label data-task-field="upload">Max file size (MB)<input type="number" name="max_file_size_mb" min="1" max="100"></label>
                                    <label data-task-field="quiz">Passing score (%)<input type="number" name="passing_score" min="0" max="100"></label>
                                    <label class="task-checkbox"><input type="checkbox" name="is_required" checked> Required</label>
                                    </fieldset>
                                    <div class="task-dialog-actions"><button class="btn-primary" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add task</button></div>
                                </form>
                            </dialog>
                            <?php endif; ?>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>
<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>
