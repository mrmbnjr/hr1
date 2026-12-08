<?php

/** @var string $role */
/** @var array<string, mixed> $selectedHire */
/** @var array<int, array<string, mixed>> $selectedHirePhases */
/** @var string $csrfToken */
/** @var array<int, array<string, mixed>> $templates */
/** @var array<int, string> $taskTypes */
/** @var array<int, array<string, mixed>> $staffUsers */

$pageTitle = 'Manage Onboarding';
$pageCSS = 'onboarding.css';
$pageJS = 'onboarding-tasks.js';
$pageDescription = 'Manage an employee onboarding checklist.';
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
$hireTasks = $selectedHireTasks ?? [];

require BASE_PATH . '/resources/views/includes/header.php';
require BASE_PATH . '/resources/views/includes/sidebar.php';
?>

<div class="main-content">
    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <main class="onboarding-page onboarding-tasks-page ot-hr">
        <?php require BASE_PATH . '/resources/views/components/_alert.php'; ?>

        <?php
        $doneCount = count(array_filter($hireTasks, static fn($row) => in_array($row['status'], ['completed', 'waived'], true)));
        $percent = $hireTasks ? (int) round($doneCount * 100 / count($hireTasks)) : 0;
        $canManage = in_array($role, ['ADMIN', 'HR'], true);
        ?>
        <a class="ot-back" href="?page=onboarding&section=tasks"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to tasks</a>
        <header class="ot-hero">
            <div>
                <p class="ot-eyebrow">CANDIDATE CHECKLIST</p>
                <h1><?= $escape($selectedHire['fullname']) ?></h1>
                <p><?= $escape($selectedHire['position_name']) ?> · <?= $escape($selectedHire['current_phase']) ?></p>
            </div>
            <div class="ot-hero-side">
                <div class="ot-progress">
                    <div><span><?= $doneCount ?> of <?= count($hireTasks) ?> tasks done</span><strong><?= $percent ?>%</strong></div>
                    <div class="task-progress-track" role="progressbar" aria-label="Onboarding progress" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100"><span style="width: <?= $percent ?>%"></span></div>
                </div>
                <a class="btn-outline btn-sm" href="?page=onboarding-view&employee_id=<?= (int) $selectedHire['employee_id'] ?>">Open onboarding record</a>
            </div>
        </header>

        <?php if (!$selectedHirePhases): ?>
            <section class="ot-empty">
                <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                <h2>No checklist yet</h2>
                <p>Assign a task list to this candidate.</p>
                <form method="post" class="task-assign-template">
                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="assign-template">
                    <input type="hidden" name="tab" value="progress">
                    <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                    <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                    <input type="hidden" name="position_id" value="<?= (int) $selectedHire['position_id'] ?>">
                    <input type="hidden" name="hire_date" value="<?= $escape($selectedHire['hire_date']) ?>">
                    <label for="assign-template">Choose a task list</label>
                    <select id="assign-template" name="template_id" required>
                        <option value="">Select a task list</option>
                        <?php foreach ($templates as $template): ?>
                            <?php if (empty($template['position_id']) || (int) $template['position_id'] === (int) $selectedHire['position_id']): ?>
                                <option value="<?= (int) $template['template_id'] ?>"><?= $escape($template['template_name']) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn-primary btn-sm" type="submit">Assign checklist</button>
                </form>
            </section>
        <?php else: ?>
            <div class="ot-section-head">
                <div><h2>Checklist</h2><p>Tasks grouped by phase</p></div>
                <?php if ($canManage): ?>
                    <button class="btn-primary btn-sm" type="button" data-open-task-dialog="custom-task-<?= (int) $selectedHire['employee_id'] ?>"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add task</button>
                <?php endif; ?>
            </div>
            <?php if ($canManage): ?>
                <dialog class="task-dialog task-editor-dialog" id="custom-task-<?= (int) $selectedHire['employee_id'] ?>" aria-labelledby="custom-task-title-<?= (int) $selectedHire['employee_id'] ?>">
                    <header class="task-dialog-header">
                        <div><p class="tasks-eyebrow">CANDIDATE CHECKLIST</p><h2 id="custom-task-title-<?= (int) $selectedHire['employee_id'] ?>">Add a task</h2></div>
                        <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task form"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </header>
                    <form method="post" class="task-form-grid task-dialog-body">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="add-task">
                        <input type="hidden" name="tab" value="progress">
                        <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                        <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                        <fieldset class="task-form-group">
                            <legend>Basic info</legend>
                            <label>Title<input name="title" maxlength="180" required></label>
                            <label>Phase<select name="task_phase_id" required>
                                <?php foreach ($selectedHirePhases as $phase): ?>
                                    <option value="<?= (int) $phase['task_phase_id'] ?>"><?= $escape($phase['phase_name']) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                            <label>Task type<select name="task_type" class="task-type-select"><?php foreach ($taskTypes as $type): ?><option><?= $escape($type) ?></option><?php endforeach; ?></select></label>
                            <label class="task-form-wide">Instructions<textarea name="instructions" rows="2"></textarea></label>
                        </fieldset>
                        <fieldset class="task-form-group">
                            <legend>Assignment</legend>
                            <label>Assigned to<select name="assigned_to"><option value="New Hire">Candidate</option><option>HR Staff</option><option>Manager</option></select></label>
                            <label>Assigned staff member<select name="assigned_user_id" class="task-assignee-select">
                                <option value="">Role queue</option>
                                <?php foreach ($staffUsers as $staffUser): ?><option value="<?= (int) $staffUser['user_id'] ?>" data-role="<?= $escape($staffUser['role_code']) ?>"><?= $escape($staffUser['username']) ?> (<?= $escape($staffUser['role_code']) ?>)</option><?php endforeach; ?>
                            </select></label>
                            <label>Verified by<select name="verified_by" class="task-verifier-select"><option value="HR Staff">HR Staff review</option><option value="Manager">Manager review</option><option value="Automatic">Automatic (no review)</option></select></label>
                        </fieldset>
                        <fieldset class="task-form-group">
                            <legend>Schedule</legend>
                            <label>Due date<input type="date" name="due_date"></label>
                            <label class="task-form-wide">Attachment or link<input type="url" name="resource_url"></label>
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

            <div class="ot-phases">
                <?php foreach ($selectedHirePhases as $phase):
                    $phaseTasks = array_filter($hireTasks, static fn($row) => (int) $row['task_phase_id'] === (int) $phase['task_phase_id']);
                    $phaseStatus = (string) $phase['status'];
                    ?>
                    <details class="ot-phase <?= $phaseStatus === 'locked' ? 'is-locked' : '' ?>" <?= $phaseStatus !== 'completed' ? 'open' : '' ?>>
                        <summary>
                            <span class="ot-phase-number"><?= (int) $phase['phase_number'] ?></span>
                            <span class="ot-phase-title"><strong><?= $escape($phase['phase_name']) ?></strong><small><?= count($phaseTasks) ?> <?= count($phaseTasks) === 1 ? 'task' : 'tasks' ?></small></span>
                            <span class="task-status task-status--<?= $escape($phaseStatus) ?>"><?= $escape($taskStatusLabels[$phaseStatus] ?? ucfirst($phaseStatus)) ?></span>
                            <i class="fa-solid fa-chevron-down ot-chevron" aria-hidden="true"></i>
                        </summary>

                        <?php if ($phaseStatus === 'locked' && $canManage): ?>
                            <div class="ot-unlock">
                                <form method="post" class="task-inline-form task-unlock-form">
                                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="unlock-phase">
                                    <input type="hidden" name="tab" value="progress">
                                    <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                    <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                    <input type="hidden" name="phase_number" value="<?= (int) $phase['phase_number'] ?>">
                                    <input name="reason" required placeholder="Reason for early unlock">
                                    <button class="btn-outline btn-sm" type="submit">Unlock early</button>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if (!$phaseTasks): ?><p class="ot-phase-empty">No tasks in this phase.</p><?php endif; ?>
                        <?php foreach ($phaseTasks as $task):
                            $canEdit = !in_array($task['status'], ['submitted', 'completed', 'waived'], true) && (int) $task['submission_count'] === 0;
                            ?>
                            <article class="ot-row">
                                <span class="task-type-icon" aria-hidden="true"><i class="fa-solid <?= $taskTypeIcon($task['task_type']) ?>"></i></span>
                                <div class="ot-row-main">
                                    <h3><?= $escape($task['title']) ?></h3>
                                    <p>
                                        <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= $escape($task['due_date'] ? 'Due ' . date('M j, Y', strtotime($task['due_date'])) : 'No due date') ?></span>
                                        <?php if (empty($task['is_required'])): ?><span>Optional</span><?php endif; ?>
                                    </p>
                                </div>
                                <div class="ot-badges">
                                    <span class="task-status task-status--<?= $escape($task['status']) ?>"><?= $escape($taskStatusLabels[$task['status']] ?? $task['status']) ?></span>
                                    <?php if (!empty($task['is_overdue'])): ?><span class="task-overdue-flag"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Overdue</span><?php endif; ?>
                                </div>
                                <?php if ($canManage): ?>
                                    <div class="ot-actions">
                                        <?php if ($canEdit): ?>
                                            <button class="ot-icon-btn" type="button" data-open-task-dialog="edit-task-<?= (int) $task['task_id'] ?>" aria-label="Edit task" title="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                                        <?php endif; ?>
                                        <button class="ot-icon-btn" type="button" data-open-task-dialog="manage-task-<?= (int) $task['task_id'] ?>" aria-label="More task options" title="More options"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></button>
                                    </div>
                                    <?php if ($canEdit): ?>
                                        <dialog class="task-dialog task-editor-dialog" id="edit-task-<?= (int) $task['task_id'] ?>" aria-labelledby="edit-task-title-<?= (int) $task['task_id'] ?>">
                                            <header class="task-dialog-header">
                                                <div><p class="tasks-eyebrow">CANDIDATE CHECKLIST</p><h2 id="edit-task-title-<?= (int) $task['task_id'] ?>">Edit task</h2></div>
                                                <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close task form"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                            </header>
                                            <form method="post" class="task-form-grid task-dialog-body">
                                                <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="edit-task">
                                                <input type="hidden" name="tab" value="progress">
                                                <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                                <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                                <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                                <fieldset class="task-form-group">
                                                    <legend>Basic info</legend>
                                                    <label>Title<input name="title" maxlength="180" value="<?= $escape($task['title']) ?>" required></label>
                                                    <label class="task-form-wide">Instructions<textarea name="instructions" rows="2"><?= $escape($task['instructions']) ?></textarea></label>
                                                    <label class="task-form-wide">Resource URL<input type="url" name="resource_url" value="<?= $escape($task['resource_url']) ?>"></label>
                                                </fieldset>
                                                <fieldset class="task-form-group">
                                                    <legend>Schedule &amp; requirements</legend>
                                                    <label>Due date<input type="date" name="due_date" value="<?= $escape($task['due_date']) ?>"></label>
                                                    <label class="task-checkbox"><input type="checkbox" name="is_required" <?= !empty($task['is_required']) ? 'checked' : '' ?>> Required</label>
                                                </fieldset>
                                                <div class="task-dialog-actions"><button class="btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save changes</button></div>
                                            </form>
                                        </dialog>
                                    <?php endif; ?>
                                    <dialog class="task-dialog ot-small-dialog" id="manage-task-<?= (int) $task['task_id'] ?>" aria-labelledby="manage-task-title-<?= (int) $task['task_id'] ?>">
                                        <header class="task-dialog-header">
                                            <div><p class="ot-eyebrow">TASK OPTIONS</p><h2 id="manage-task-title-<?= (int) $task['task_id'] ?>"><?= $escape($task['title']) ?></h2></div>
                                            <button class="task-dialog-close" type="button" data-close-task-dialog aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                        </header>
                                        <div class="task-dialog-body ot-options">
                                    <?php if (!in_array($task['status'], ['completed', 'waived'], true)): ?>
                                        <form method="post" class="task-inline-form">
                                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="update-due-date">
                                            <input type="hidden" name="tab" value="progress">
                                            <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                            <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                            <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                            <label>Due date<input type="date" name="due_date" value="<?= $escape($task['due_date']) ?>"></label>
                                            <button class="btn-outline btn-sm" type="submit">Update due date</button>
                                        </form>
                                        <form method="post" class="task-inline-form">
                                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="task-action">
                                            <input type="hidden" name="task_action" value="waive">
                                            <input type="hidden" name="tab" value="progress">
                                            <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                            <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                            <input name="remark" required placeholder="Reason for waiver">
                                            <button class="btn-outline btn-sm ot-danger" type="submit">Waive task</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" class="task-inline-form" data-confirm="Remove this task from this hire? Its submission history will be retained but hidden from the checklist.">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="remove-task">
                                        <input type="hidden" name="tab" value="progress">
                                        <input type="hidden" name="employee_id" value="<?= (int) $selectedHire['employee_id'] ?>">
                                        <input type="hidden" name="onboarding_id" value="<?= (int) $selectedHire['onboarding_id'] ?>">
                                        <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
                                        <button class="btn-outline btn-sm ot-danger" type="submit">Remove from this hire</button>
                                    </form>
                                        </div>
                                    </dialog>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>
<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>