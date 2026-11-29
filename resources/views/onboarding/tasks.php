<?php

$pageTitle = 'Onboarding Tasks';
$pageCSS = 'onboarding.css';
$pageJS = 'onboarding-tasks.js';
$pageDescription = 'Manage onboarding tasks, templates, and new-hire progress.';
$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$tab = in_array($_GET['tab'] ?? '', ['progress', 'review', 'my-tasks', 'templates'], true)
    ? (string) $_GET['tab']
    : 'progress';
$taskStatusLabels = [
    'locked' => 'Locked',
    'not-started' => 'Not Started',
    'in-progress' => 'In Progress',
    'submitted' => 'Submitted',
    'needs-revision' => 'Needs Revision',
    'completed' => 'Completed',
    'waived' => 'Waived',
];

require BASE_PATH . '/resources/views/includes/header.php';
require BASE_PATH . '/resources/views/includes/sidebar.php';
?>

<div class="main-content">
    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <main class="onboarding-page onboarding-tasks-page">
        <?php if (!empty($flash)): ?>
            <div class="task-flash task-flash--<?= $escape($flash['type'] ?? 'success') ?>" role="status">
                <?= $escape($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <?php if (($role ?? '') === 'EMP'): ?>
            <?php
            $doneTasks = count(array_filter($employeeTasks, static fn($task) => in_array($task['status'], ['completed', 'waived'], true)));
            $taskTotal = count($employeeTasks);
            $percent = $taskTotal > 0 ? (int) round($doneTasks * 100 / $taskTotal) : 0;
            $tasksByPhase = [];
            foreach ($employeeTasks as $task) {
                $tasksByPhase[(int) $task['task_phase_id']][] = $task;
            }
            ?>
            <header class="tasks-heading">
                <div>
                    <p class="tasks-eyebrow">EMPLOYEE SELF-SERVICE</p>
                    <h1>My Onboarding Tasks</h1>
                    <p>Complete your assigned steps and check back for updates from HR and your manager.</p>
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
                <div class="employee-phase-list">
                    <?php foreach ($employeeTaskPhases as $phase):
                        $phaseTasks = $tasksByPhase[(int) $phase['task_phase_id']] ?? [];
                        $phaseStatus = $phase['status'];
                        $phaseDone = $phaseStatus === 'completed';
                        ?>
                        <section class="employee-phase <?= $phaseStatus === 'locked' ? 'is-locked' : '' ?>">
                            <header class="employee-phase-header">
                                <span class="phase-number"><?= (int) $phase['phase_number'] ?></span>
                                <div>
                                    <h2><?= $escape($phase['phase_name']) ?></h2>
                                    <p><?= $escape($phase['phase_description'] ?: 'Complete the tasks in this phase.') ?></p>
                                </div>
                                <span class="task-status task-status--<?= $escape($phaseStatus) ?>">
                                    <?= $phaseDone ? 'Completed' : ($phaseStatus === 'locked' ? 'Locked' : 'In Progress') ?>
                                </span>
                            </header>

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
                                    ?>
                                    <article class="employee-task-card">
                                        <div class="employee-task-main">
                                            <div class="employee-task-title-row">
                                                <h3><?= $escape($task['title']) ?></h3>
                                                <span class="task-status task-status--<?= $escape($status) ?>">
                                                    <?= $escape($taskStatusLabels[$status] ?? $status) ?>
                                                </span>
                                            </div>
                                            <div class="employee-task-meta">
                                                <span><i class="fa-regular fa-rectangle-list"></i><?= $escape($task['task_type']) ?></span>
                                                <span class="<?= !empty($task['is_overdue']) ? 'is-overdue' : '' ?>">
                                                    <i class="fa-regular fa-calendar"></i>
                                                    <?= !empty($task['is_overdue']) ? 'Overdue · ' : 'Due · ' ?><?= $escape($dueLabel) ?>
                                                </span>
                                                <?php if (!$newHireAction): ?>
                                                    <span><i class="fa-solid fa-user-shield"></i>Waiting on <?= $escape($task['assigned_to']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($task['instructions'])): ?>
                                                <p class="employee-task-instructions"><?= nl2br($escape($task['instructions'])) ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($task['resource_url'])): ?>
                                                <a class="task-resource-link" href="<?= $escape($task['resource_url']) ?>" target="_blank" rel="noopener noreferrer">
                                                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Open task resource
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($task['schedule_at'])): ?>
                                                <p class="task-event-detail"><i class="fa-regular fa-clock"></i>
                                                    <?= $escape(date('M j, Y g:i A', strtotime($task['schedule_at']))) ?>
                                                    <?php if (!empty($task['location'])): ?> · <?= $escape($task['location']) ?><?php endif; ?>
                                                    <?php if (!empty($task['facilitator'])): ?> · <?= $escape($task['facilitator']) ?><?php endif; ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if (!empty($task['latest_remarks'])): ?>
                                                <p class="task-review-remark"><strong>HR / Manager remark:</strong> <?= $escape($task['latest_remarks']) ?></p>
                                            <?php endif; ?>
                                            <?php if ((int) $task['submission_count'] > 0): ?>
                                                <p class="task-submission-history">Submission history: <?= (int) $task['submission_count'] ?> attempt<?= (int) $task['submission_count'] === 1 ? '' : 's' ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($task['latest_submission_id']) && !empty($task['latest_filename'])): ?>
                                                <a class="task-resource-link" href="?page=onboarding-task-file&submission_id=<?= (int) $task['latest_submission_id'] ?>">
                                                    <i class="fa-solid fa-paperclip"></i><?= $escape($task['latest_filename']) ?>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($taskHistoryById[(int) $task['task_id']])): ?>
                                                <details class="task-submission-history-details">
                                                    <summary>Submission history</summary>
                                                    <?php foreach ($taskHistoryById[(int) $task['task_id']] as $historyItem): ?>
                                                        <p>
                                                            <?= $escape(date('M j, Y g:i A', strtotime($historyItem['submitted_at']))) ?>
                                                            <?php if (!empty($historyItem['review_result'])): ?> · <?= $escape($historyItem['review_result']) ?><?php endif; ?>
                                                            <?php if (!empty($historyItem['reviewer_remarks'])): ?> · <?= $escape($historyItem['reviewer_remarks']) ?><?php endif; ?>
                                                            <?php if (!empty($historyItem['original_filename'])): ?>
                                                                · <a href="?page=onboarding-task-file&submission_id=<?= (int) $historyItem['submission_id'] ?>"><?= $escape($historyItem['original_filename']) ?></a>
                                                            <?php endif; ?>
                                                        </p>
                                                    <?php endforeach; ?>
                                                </details>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($canStart): ?>
                                            <form method="post" class="employee-task-submit">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="start-task">
                                                <input type="hidden" name="tab" value="progress">
                                                <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                <button class="task-button task-button--primary" type="submit">Start task</button>
                                            </form>
                                        <?php elseif ($canSubmit): ?>
                                            <form class="employee-task-submit" method="post" enctype="multipart/form-data">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="submit-task">
                                                <input type="hidden" name="tab" value="progress">
                                                <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                <?php if ($task['task_type'] === 'Document Upload'): ?>
                                                    <label for="task-file-<?= (int) $task['task_id'] ?>">Upload file</label>
                                                    <input id="task-file-<?= (int) $task['task_id'] ?>" type="file" name="task_file" required
                                                        accept="<?= $escape($task['allowed_file_types'] ? '.' . str_replace(',', ',.', $task['allowed_file_types']) : '.pdf,.jpg,.jpeg,.png,.doc,.docx') ?>">
                                                <?php elseif ($task['task_type'] === 'Acknowledgment'): ?>
                                                    <label class="task-acknowledgment">
                                                        <input type="checkbox" name="acknowledged" value="1" required>
                                                        I have read and agree to the policy or information above.
                                                    </label>
                                                <?php elseif ($task['task_type'] === 'Quiz / Assessment'): ?>
                                                    <label for="task-response-<?= (int) $task['task_id'] ?>">Score reported from the assessment (0-100)</label>
                                                    <input id="task-response-<?= (int) $task['task_id'] ?>" type="number" name="response_text" min="0" max="100" step="1" required>
                                                <?php else: ?>
                                                    <label for="task-response-<?= (int) $task['task_id'] ?>">
                                                        Your response
                                                    </label>
                                                    <textarea id="task-response-<?= (int) $task['task_id'] ?>" name="response_text" rows="2" required
                                                        placeholder="Enter your response..."></textarea>
                                                <?php endif; ?>
                                                <button class="task-button task-button--primary" type="submit">
                                                    <?= $task['task_type'] === 'Acknowledgment' ? 'Acknowledge' : 'Submit task' ?>
                                                </button>
                                            </form>
                                        <?php elseif ($status === 'submitted'): ?>
                                            <p class="task-waiting-note"><i class="fa-solid fa-hourglass-half"></i> Submitted and waiting for review</p>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <?php
            $overview = $overview ?? [];
            $hireProgress = $hireProgress ?? [];
            $taskQueue = $taskQueue ?? [];
            $reviewQueue = $reviewQueue ?? [];
            $templates = $templates ?? [];
            $positions = $positions ?? [];
            $taskTypes = $taskTypes ?? [];
            $queuePhases = array_values(array_unique(array_filter(array_map(
                static fn($task) => (string) ($task['phase_name'] ?? ''),
                array_merge($taskQueue, $reviewQueue)
            ))));
            ?>
            <header class="tasks-heading">
                <div>
                    <p class="tasks-eyebrow">RECRUITMENT &amp; ONBOARDING</p>
                    <h1>Onboarding Tasks</h1>
                    <p>Coordinate new-hire checklists, review submissions, and manage reusable templates.</p>
                </div>
                <a class="task-button task-button--primary" href="?page=onboarding&section=new-hires">
                    <i class="fa-solid fa-user-plus"></i> New hires
                </a>
            </header>

            <section class="onboarding-task-stats" aria-label="Onboarding task summary">
                <?php foreach ([
                    ['Active New Hires', $overview['active_hires'] ?? 0, 'fa-users'],
                    ['Pending Review', $overview['pending_review'] ?? 0, 'fa-clipboard-check'],
                    ['Overdue Tasks', $overview['overdue_tasks'] ?? 0, 'fa-triangle-exclamation'],
                    ['Completed Onboarding', $overview['completed_onboarding'] ?? 0, 'fa-circle-check'],
                ] as [$label, $value, $icon]): ?>
                    <article class="onboarding-task-stat">
                        <span class="task-stat-icon"><i class="fa-solid <?= $escape($icon) ?>"></i></span>
                        <div><strong><?= (int) $value ?></strong><span><?= $escape($label) ?></span></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <nav class="onboarding-task-tabs" aria-label="Onboarding task sections">
                <?php foreach (['progress' => 'New Hire Progress', 'review' => 'For Review', 'my-tasks' => 'My Tasks', 'templates' => 'Templates'] as $key => $label): ?>
                    <a href="?page=onboarding&section=tasks&tab=<?= rawurlencode($key) ?>"
                        class="<?= $tab === $key ? 'is-active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>>
                        <?= $escape($label) ?>
                        <?php if ($key === 'review'): ?>
                            <span class="task-tab-count"><?= count($reviewQueue ?? []) ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if ($tab === 'progress'): ?>
                <section class="task-panel">
                    <header class="task-panel-heading">
                        <div><h2>New hire progress</h2><p>Tasks are copied from the position template when a hire is confirmed.</p></div>
                        <label class="task-filter-label">Filter hires
                            <input type="search" data-task-filter="hires" placeholder="Search name or position">
                        </label>
                    </header>
                    <label class="task-filter-label task-position-filter">Position
                        <select data-task-filter="hire-position">
                            <option value="">All positions</option>
                            <?php foreach ($positions as $position): ?><option value="<?= (int) $position['position_id'] ?>"><?= $escape($position['position_name']) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <div class="task-progress-list">
                        <?php if (!$hireProgress): ?>
                            <p class="task-empty-inline">No onboarding records yet.</p>
                        <?php endif; ?>
                        <?php foreach ($hireProgress as $hire):
                            $total = (int) $hire['task_count'];
                            $done = (int) ($hire['done_count'] ?? 0);
                            $hirePercent = $total > 0 ? (int) round($done * 100 / $total) : 0;
                            $employeeHref = '?page=onboarding&section=tasks&tab=progress&employee_id=' . (int) $hire['employee_id'];
                            ?>
                            <article class="task-hire-row" data-hire-search="<?= $escape(strtolower($hire['fullname'] . ' ' . $hire['position_name'])) ?>"
                                data-hire-position="<?= (int) ($hire['position_id'] ?? 0) ?>">
                                <div class="task-hire-identity">
                                    <strong><?= $escape($hire['fullname'] ?: 'New hire') ?></strong>
                                    <span><?= $escape($hire['position_name']) ?></span>
                                </div>
                                <div class="task-hire-phase">
                                    <span>Current phase</span><strong><?= $escape($hire['current_phase']) ?></strong>
                                </div>
                                <div class="task-hire-progress">
                                    <div><span><?= $done ?>/<?= $total ?> tasks</span><strong><?= $hirePercent ?>%</strong></div>
                                    <div class="task-progress-track"><span style="width: <?= $hirePercent ?>%"></span></div>
                                </div>
                                <span class="task-overdue-count <?= (int) $hire['overdue_count'] > 0 ? 'has-overdue' : '' ?>">
                                    <?= (int) $hire['overdue_count'] ?> overdue
                                </span>
                                <a class="task-button task-button--outline" href="<?= $escape($employeeHref) ?>">Manage</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php if (!empty($selectedHire)): ?>
                    <?php
                    $hireTasks = $selectedHireTasks ?? [];
                    ?>
                    <section class="task-panel selected-hire-panel">
                        <header class="task-panel-heading">
                            <div>
                                <p class="tasks-eyebrow">CUSTOMIZE CHECKLIST</p>
                                <h2><?= $escape($selectedHire['fullname']) ?></h2>
                                <p><?= $escape($selectedHire['position_name']) ?> · <?= $escape($selectedHire['current_phase']) ?></p>
                            </div>
                            <a class="task-button task-button--outline" href="?page=onboarding-view&employee_id=<?= (int) $selectedHire['employee_id'] ?>">Open onboarding record</a>
                        </header>

                        <?php if (!$selectedHirePhases): ?>
                            <form method="post" class="task-assign-template">
                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="action" value="assign-template">
                                <input type="hidden" name="tab" value="progress">
                                <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                <input type="hidden" name="position_id" value="<?= (int) $selectedHire['position_id'] ?>">
                                <input type="hidden" name="hire_date" value="<?= $escape($selectedHire['hire_date']) ?>">
                                <label for="assign-template">Assign a template</label>
                                <select id="assign-template" name="template_id" required>
                                    <option value="">Select a template</option>
                                    <?php foreach ($templates as $template): ?>
                                        <?php if (empty($template['position_id']) || (int) $template['position_id'] === (int) $selectedHire['position_id']): ?>
                                            <option value="<?= (int) $template['template_id'] ?>"><?= $escape($template['template_name']) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <button class="task-button task-button--primary" type="submit">Assign checklist</button>
                            </form>
                        <?php else: ?>
                            <div class="task-phase-admin-list">
                                <?php foreach ($selectedHirePhases as $phase): ?>
                                    <article class="task-phase-admin">
                                        <div><strong>Phase <?= (int) $phase['phase_number'] ?> · <?= $escape($phase['phase_name']) ?></strong>
                                            <span><?= ucfirst($escape($phase['status'])) ?></span></div>
                                        <?php if ($phase['status'] === 'locked'): ?>
                                            <form method="post" class="task-inline-form task-unlock-form">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="unlock-phase">
                                                <input type="hidden" name="tab" value="progress">
                                                <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                                <input type="hidden" name="phase_number" value="<?= (int) $phase['phase_number'] ?>">
                                                <input name="reason" required placeholder="Reason for early unlock">
                                                <button class="task-button task-button--outline" type="submit">Unlock early</button>
                                            </form>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <details class="task-details">
                                <summary>Add a custom task for this hire</summary>
                                <form method="post" class="task-form-grid">
                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="add-task">
                                    <input type="hidden" name="tab" value="progress">
                                    <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                    <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                    <label>Title<input name="title" maxlength="180" required></label>
                                    <label>Phase<select name="task_phase_id" required>
                                        <?php foreach ($selectedHirePhases as $phase): ?>
                                            <option value="<?= (int) $phase['task_phase_id'] ?>"><?= $escape($phase['phase_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select></label>
                                    <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                                    <label>Assigned to<select name="assigned_to"><option>New Hire</option><option>HR Staff</option><option>Manager</option></select></label>
                                    <label>Assigned staff member<select name="assigned_user_id" class="task-assignee-select">
                                        <option value="">Role queue</option>
                                        <?php foreach ($staffUsers as $staffUser): ?><option value="<?= (int) $staffUser['user_id'] ?>" data-role="<?= $escape($staffUser['role_code']) ?>"><?= $escape($staffUser['username']) ?> (<?= $escape($staffUser['role_code']) ?>)</option><?php endforeach; ?>
                                    </select></label>
                                    <label>Verified by<select name="verified_by" class="task-verifier-select"><option>HR Staff</option><option>Manager</option><option>Automatic</option></select></label>
                                    <label>Due date<input type="date" name="due_date"></label>
                                    <label class="task-form-wide">Instructions<textarea name="instructions" rows="2"></textarea></label>
                                    <label class="task-form-wide">Attachment or link<input type="url" name="resource_url"></label>
                                    <label>Allowed upload extensions<input name="allowed_file_types" placeholder="pdf,jpg,png"></label>
                                    <label>Max file size (MB)<input type="number" name="max_file_size_mb" min="1" max="100"></label>
                                    <label>Event date and time<input type="datetime-local" name="schedule_at"></label>
                                    <label>Location<input name="location"></label>
                                    <label>Facilitator<input name="facilitator"></label>
                                    <label>Passing score (%)<input type="number" name="passing_score" min="0" max="100"></label>
                                    <label class="task-checkbox"><input type="checkbox" name="is_required" checked> Required</label>
                                    <button class="task-button task-button--primary" type="submit">Add task</button>
                                </form>
                            </details>
                        <?php endif; ?>

                        <?php if ($hireTasks): ?>
                            <div class="task-compact-list">
                                <?php foreach ($hireTasks as $task): ?>
                                    <div class="task-compact-row">
                                        <span><?= $escape($task['title']) ?> · <?= $escape($task['due_date'] ?: 'No due date') ?></span>
                                        <span class="task-status task-status--<?= $escape($task['status']) ?>"><?= $escape($taskStatusLabels[$task['status']] ?? $task['status']) ?></span>
                                        <?php if (in_array($role, ['ADMIN', 'HR'], true)): ?>
                                            <details class="task-row-actions">
                                                <summary>Manage</summary>
                                                <?php if (!in_array($task['status'], ['submitted', 'completed', 'waived'], true) && (int) $task['submission_count'] === 0): ?>
                                                    <form method="post" class="task-form-grid">
                                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="edit-task">
                                                        <input type="hidden" name="tab" value="progress">
                                                        <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                                        <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                        <label>Title<input name="title" maxlength="180" value="<?= $escape($task['title']) ?>" required></label>
                                                        <label>Due date<input type="date" name="due_date" value="<?= $escape($task['due_date']) ?>"></label>
                                                        <label class="task-form-wide">Instructions<textarea name="instructions" rows="2"><?= $escape($task['instructions']) ?></textarea></label>
                                                        <label class="task-form-wide">Resource URL<input type="url" name="resource_url" value="<?= $escape($task['resource_url']) ?>"></label>
                                                        <label class="task-checkbox"><input type="checkbox" name="is_required" <?= !empty($task['is_required']) ? 'checked' : '' ?>> Required</label>
                                                        <button class="task-button task-button--primary" type="submit">Save changes</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if (!in_array($task['status'], ['completed', 'waived'], true)): ?>
                                                    <form method="post" class="task-inline-form">
                                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="update-due-date">
                                                        <input type="hidden" name="tab" value="progress">
                                                        <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                                        <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                        <label>Due date<input type="date" name="due_date" value="<?= $escape($task['due_date']) ?>"></label>
                                                        <button class="task-button task-button--outline" type="submit">Update due date</button>
                                                    </form>
                                                    <form method="post" class="task-inline-form">
                                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="task-action">
                                                        <input type="hidden" name="task_action" value="waive">
                                                        <input type="hidden" name="tab" value="progress">
                                                        <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                        <input name="remark" required placeholder="Reason for waiver">
                                                        <button class="task-button task-button--danger" type="submit">Waive task</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="post" class="task-inline-form" data-confirm="Remove this task from this hire? Its submission history will be retained but hidden from the checklist.">
                                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="remove-task">
                                                    <input type="hidden" name="tab" value="progress">
                                                    <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                                    <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                                    <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                    <button class="task-button task-button--danger" type="submit">Remove from this hire</button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

            <?php elseif ($tab === 'review' || $tab === 'my-tasks'): ?>
                <?php
                $visibleQueue = $tab === 'review'
                    ? ($reviewQueue ?? [])
                    : array_values(array_filter($taskQueue, static fn($task) => in_array($task['status'], ['not-started', 'in-progress'], true)));
                ?>
                <section class="task-panel">
                    <header class="task-panel-heading"><div>
                        <h2><?= $tab === 'review' ? 'Submissions for review' : 'Tasks assigned to your role' ?></h2>
                        <p><?= $tab === 'review' ? 'Approve a submission or return it with a required remark.' : 'Mark assigned internal actions complete or review submitted work.' ?></p>
                    </div></header>
                    <div class="task-queue-filters">
                        <label class="task-filter-label">Position
                            <select data-task-filter="queue-position">
                                <option value="">All positions</option>
                                <?php foreach ($positions as $position): ?><option value="<?= $escape($position['position_name']) ?>"><?= $escape($position['position_name']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="task-filter-label">Phase
                            <select data-task-filter="queue-phase">
                                <option value="">All phases</option>
                                <?php foreach ($queuePhases as $phaseName): ?><option><?= $escape($phaseName) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="task-filter-label">Due date
                            <select data-task-filter="queue-due">
                                <option value="">Any due date</option><option value="overdue">Overdue</option><option value="upcoming">Not overdue</option><option value="none">No due date</option>
                            </select>
                        </label>
                    </div>
                    <div class="task-review-list">
                        <?php if (!$visibleQueue): ?><p class="task-empty-inline">Nothing to show here right now.</p><?php endif; ?>
                        <?php foreach ($visibleQueue as $task):
                            $submission = $tasksModel->getLatestSubmission((int) $task['task_id']);
                            ?>
                            <article class="task-review-card" data-task-position="<?= $escape($task['position_name']) ?>"
                                data-task-phase="<?= $escape($task['phase_name']) ?>"
                                data-task-status="<?= $escape($task['status']) ?>"
                                data-task-due="<?= $task['due_date'] ? (!empty($task['is_overdue']) ? 'overdue' : 'upcoming') : 'none' ?>">
                                <div class="task-review-card-heading">
                                    <div><h3><?= $escape($task['title']) ?></h3><span><?= $escape($task['employee_name'] ?: 'New hire') ?> · <?= $escape($task['position_name']) ?> · <?= $escape($task['phase_name']) ?></span></div>
                                    <span class="task-status task-status--<?= $escape($task['status']) ?>"><?= $escape($taskStatusLabels[$task['status']] ?? $task['status']) ?></span>
                                </div>
                                <?php if ($submission): ?>
                                    <?php if (!empty($submission['response_text'])): ?><p class="task-submission-response"><?= nl2br($escape($submission['response_text'])) ?></p><?php endif; ?>
                                    <?php if (!empty($submission['file_path'])): ?>
                                        <a class="task-resource-link" href="?page=onboarding-task-file&submission_id=<?= (int) $submission['submission_id'] ?>">
                                            <i class="fa-solid fa-paperclip"></i><?= $escape($submission['original_filename']) ?>
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($task['status'] === 'submitted'): ?>
                                    <form method="post" class="task-review-form">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="task-action">
                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                        <input type="hidden" name="tab" value="review">
                                        <label>Reviewer remark <textarea name="remark" rows="2" placeholder="Required if returning for revision"></textarea></label>
                                        <div class="task-review-actions">
                                            <button class="task-button task-button--primary" name="task_action" value="approve">Approve</button>
                                            <button class="task-button task-button--outline" name="task_action" value="return" data-require-remark>Return for revision</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="task-review-actions">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="task-action">
                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                        <input type="hidden" name="tab" value="my-tasks">
                                        <?php if ($task['task_type'] === 'Evaluation'): ?>
                                            <label class="task-evaluation-result">Evaluation result
                                                <textarea name="remark" rows="2" required placeholder="Record the performance review result"></textarea>
                                            </label>
                                        <?php endif; ?>
                                        <button class="task-button task-button--primary" name="task_action" value="complete">Mark complete</button>
                                    </form>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

            <?php else: ?>
                <div class="task-template-layout">
                    <section class="task-panel">
                        <header class="task-panel-heading"><div><h2>Templates</h2><p>Position-specific templates take precedence over the standard template.</p></div></header>
                        <div class="task-template-list">
                            <?php foreach ($templates as $template): ?>
                                <a href="?page=onboarding&section=tasks&tab=templates&template_id=<?= (int) $template['template_id'] ?>"
                                    class="<?= (int) ($selectedTemplate['template_id'] ?? 0) === (int) $template['template_id'] ? 'is-selected' : '' ?>">
                                    <strong><?= $escape($template['template_name']) ?></strong>
                                    <span><?= $escape($template['position_name'] ?: 'All positions') ?><?= !empty($template['is_default']) ? ' · Default' : '' ?></span>
                                    <small><?= (int) $template['phase_count'] ?> phases · <?= (int) $template['task_count'] ?> tasks</small>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <details class="task-details">
                            <summary>Create template</summary>
                            <form method="post" class="task-form-grid">
                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="action" value="create-template">
                                <input type="hidden" name="tab" value="templates">
                                <label>Template name<input name="template_name" maxlength="150" required></label>
                                <label>Applies to position<select name="position_id"><option value="">All positions</option>
                                    <?php foreach ($positions as $position): ?><option value="<?= (int) $position['position_id'] ?>"><?= $escape($position['position_name']) ?></option><?php endforeach; ?>
                                </select></label>
                                <button class="task-button task-button--primary" type="submit">Create template</button>
                            </form>
                        </details>
                    </section>

                    <?php if ($selectedTemplate): ?>
                        <section class="task-panel task-template-editor">
                            <header class="task-panel-heading">
                                <div><p class="tasks-eyebrow"><?= $escape($selectedTemplate['position_id'] ? 'POSITION TEMPLATE' : 'ALL-POSITIONS TEMPLATE') ?></p>
                                    <h2><?= $escape($selectedTemplate['template_name']) ?></h2></div>
                            </header>
                            <details class="task-details">
                                <summary>Add phase</summary>
                                <form method="post" class="task-form-grid">
                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="add-phase">
                                    <input type="hidden" name="tab" value="templates">
                                    <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                    <label>Phase name<input name="phase_name" maxlength="100" required></label>
                                    <label>Phase description<input name="phase_description"></label>
                                    <button class="task-button task-button--primary" type="submit">Add phase</button>
                                </form>
                            </details>

                            <?php foreach ($selectedTemplate['phases'] as $phase): ?>
                                <section class="template-phase-block">
                                    <h3>Phase <?= (int) $phase['phase_number'] ?> · <?= $escape($phase['phase_name']) ?></h3>
                                    <p><?= $escape($phase['phase_description']) ?></p>
                                    <?php foreach ($selectedTemplate['tasks'] as $templateTask): ?>
                                        <?php if ((int) $templateTask['template_phase_id'] !== (int) $phase['template_phase_id']) { continue; } ?>
                                        <details class="template-task-editor">
                                            <summary><span><?= $escape($templateTask['title']) ?></span><small><?= $escape($templateTask['task_type']) ?> · <?= $escape($templateTask['assigned_to']) ?></small></summary>
                                            <form method="post" class="template-task-order">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="move-template-task">
                                                <input type="hidden" name="tab" value="templates">
                                                <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                                <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                                <button class="task-button task-button--outline" name="direction" value="up" type="submit" aria-label="Move task up">Move up</button>
                                                <button class="task-button task-button--outline" name="direction" value="down" type="submit" aria-label="Move task down">Move down</button>
                                            </form>
                                            <form method="post" class="task-form-grid">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="save-template-task">
                                                <input type="hidden" name="tab" value="templates">
                                                <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                                <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                                <input type="hidden" name="template_phase_id" value="<?= (int) $phase['template_phase_id'] ?>">
                                                <label>Title<input name="title" maxlength="180" value="<?= $escape($templateTask['title']) ?>" required></label>
                                                <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option <?= $type === $templateTask['task_type'] ? 'selected' : '' ?>><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                                                <label>Assigned to<select name="assigned_to"><?php foreach (['New Hire', 'HR Staff', 'Manager'] as $value): ?><option <?= $value === $templateTask['assigned_to'] ? 'selected' : '' ?>><?= $escape($value) ?></option><?php endforeach; ?></select></label>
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
                                                            <option value="<?= (int) $prerequisite['template_task_id'] ?>" <?= (int) ($templateTask['prerequisite_template_task_id'] ?? 0) === (int) $prerequisite['template_task_id'] ? 'selected' : '' ?>>
                                                                <?= $escape($prerequisite['title']) ?>
                                                            </option>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </select></label>
                                                <label>Relative due date (days from start)<input type="number" name="due_days_offset" min="-3650" max="3650" value="<?= $escape($templateTask['due_days_offset']) ?>"></label>
                                                <label>Resource URL<input type="url" name="resource_url" value="<?= $escape($templateTask['resource_url']) ?>"></label>
                                                <label>Allowed upload extensions<input name="allowed_file_types" value="<?= $escape($templateTask['allowed_file_types']) ?>" placeholder="pdf,jpg,png"></label>
                                                <label>Max file size (MB)<input type="number" name="max_file_size_mb" min="1" max="100" value="<?= $escape($templateTask['max_file_size_mb']) ?>"></label>
                                                <label>Event date and time<input type="datetime-local" name="schedule_at" value="<?= !empty($templateTask['schedule_at']) ? $escape(date('Y-m-d\TH:i', strtotime($templateTask['schedule_at']))) : '' ?>"></label>
                                                <label>Location<input name="location" value="<?= $escape($templateTask['location']) ?>"></label>
                                                <label>Facilitator<input name="facilitator" value="<?= $escape($templateTask['facilitator']) ?>"></label>
                                                <label>Passing score (%)<input type="number" name="passing_score" min="0" max="100" value="<?= $escape($templateTask['passing_score']) ?>"></label>
                                                <label class="task-form-wide">Instructions<textarea name="instructions" rows="3"><?= $escape($templateTask['instructions']) ?></textarea></label>
                                                <label class="task-checkbox"><input type="checkbox" name="is_required" <?= !empty($templateTask['is_required']) ? 'checked' : '' ?>> Required</label>
                                                <button class="task-button task-button--primary" type="submit">Save task</button>
                                            </form>
                                            <form method="post" class="task-delete-form" data-confirm="Remove this task from the template? Existing assigned tasks stay unchanged.">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete-template-task">
                                                <input type="hidden" name="tab" value="templates">
                                                <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                                <input type="hidden" name="template_task_id" value="<?= (int) $templateTask['template_task_id'] ?>">
                                                <button class="task-button task-button--danger" type="submit">Remove task from template</button>
                                            </form>
                                        </details>
                                    <?php endforeach; ?>
                                    <details class="task-details">
                                        <summary>Add task to this phase</summary>
                                        <form method="post" class="task-form-grid">
                                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="save-template-task">
                                            <input type="hidden" name="tab" value="templates">
                                            <input type="hidden" name="template_id" value="<?= (int) $selectedTemplate['template_id'] ?>">
                                            <input type="hidden" name="template_phase_id" value="<?= (int) $phase['template_phase_id'] ?>">
                                            <label>Title<input name="title" maxlength="180" required></label>
                                            <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                                            <label>Assigned to<select name="assigned_to"><option>New Hire</option><option>HR Staff</option><option>Manager</option></select></label>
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
                                            <label>Relative due date (days from start)<input type="number" name="due_days_offset" min="-3650" max="3650"></label>
                                            <label>Resource URL<input type="url" name="resource_url"></label>
                                            <label>Allowed upload extensions<input name="allowed_file_types" placeholder="pdf,jpg,png"></label>
                                            <label>Max file size (MB)<input type="number" name="max_file_size_mb" min="1" max="100"></label>
                                            <label>Event date and time<input type="datetime-local" name="schedule_at"></label>
                                            <label>Location<input name="location"></label>
                                            <label>Facilitator<input name="facilitator"></label>
                                            <label>Passing score (%)<input type="number" name="passing_score" min="0" max="100"></label>
                                            <label class="task-form-wide">Instructions<textarea name="instructions" rows="3"></textarea></label>
                                            <label class="task-checkbox"><input type="checkbox" name="is_required" checked> Required</label>
                                            <button class="task-button task-button--primary" type="submit">Add task</button>
                                        </form>
                                    </details>
                                </section>
                            <?php endforeach; ?>
                        </section>
                    <?php else: ?>
                        <section class="task-panel task-template-empty"><p>Select a template to edit its phases and tasks.</p></section>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>
<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>
