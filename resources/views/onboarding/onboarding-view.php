<?php

$pageTitle       = "Onboarding Details";
$pageCSS         = "onboarding.css";
$pageJS          = "onboarding.js";
$pageDescription = "Manage employee onboarding tasks and phases.";

if (!isset($_SESSION['user_id'])) {
    header("Location: " . url("?page=login"));
    exit;
}


/*
|--------------------------------------------------------------------------
| DATA PROVIDED BY CONTROLLER
|--------------------------------------------------------------------------
|
| The controller provides:
|
| $employee
| $onboardingTaskPhases
| $activities
|
*/

$employee = $employee ?? [];

$onboardingTaskPhases = $onboardingTaskPhases ?? [];

$activities = $activities ?? [];

$canManageOnboarding = $canManageOnboarding ?? false;
$showApplicationSummary = $showApplicationSummary ?? false;
$applicationSummary = $applicationSummary ?? null;
$canCompleteOnboarding = $canCompleteOnboarding ?? false;


/*
|--------------------------------------------------------------------------
| EMPLOYEE DISPLAY DATA
|--------------------------------------------------------------------------
*/

$fullname = trim(
    ($employee['first_name'] ?? '') . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    ($employee['last_name'] ?? '')
);

$fullname = preg_replace('/\s+/', ' ', $fullname);

if ($fullname === '') {
    $fullname = 'Unknown Employee';
}


$employeeId =
    $employee['employee_id'] ?? 'N/A';


$jobTitle =
    $employee['job_title'] ?? 'No Position';


$department =
    $employee['department_name'] ?? 'No Department';


$email =
    $employee['email'] ?? '';


$phone =
    $employee['phone'] ?? '';


$employmentType =
    $employee['employment_type']
    ?? $employee['employment_status']
    ?? '';


$status = trim(
    (string) ($employee['onboarding_status'] ?? '')
);

if ($status === '') {
    $status = 'Pending';
}


$statusSlug = strtolower(
    str_replace(' ', '-', $status)
);


/*
|--------------------------------------------------------------------------
| START DATE
|--------------------------------------------------------------------------
*/

$startDate = 'Not available';

if (!empty($employee['start_date'])) {

    $timestamp = strtotime(
        $employee['start_date']
    );

    if ($timestamp !== false) {

        $startDate = date(
            'F d, Y',
            $timestamp
        );
    }
}

$orientationDate = '';

if (!empty($employee['orientation_date'])) {

    $orientationTimestamp = strtotime(
        $employee['orientation_date']
    );

    if ($orientationTimestamp !== false) {

        $orientationDate = date(
            'M d, Y',
            $orientationTimestamp
        );
    }
}


/*
|--------------------------------------------------------------------------
| AVATAR INITIAL
|--------------------------------------------------------------------------
*/

$avatarInitial = $fullname !== ''
    ? mb_strtoupper(mb_substr($fullname, 0, 1))
    : '—';


/*
|--------------------------------------------------------------------------
| ONBOARDING ID
|--------------------------------------------------------------------------
*/

$onboardingId =
    (int) ($employee['onboarding_id'] ?? 0);

?>

<?php require BASE_PATH . '/resources/views/includes/header.php'; ?>

<?php require BASE_PATH . '/resources/views/includes/sidebar.php'; ?>


<div class="main-content">

    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>


    <div class="onboarding-view-page">

        <a class="onboarding-back-link" href="<?= url('?page=onboarding&section=candidates') ?>">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            Back to Candidates
        </a>


        <section class="onboarding-view-header">

            <div class="header-left">

                <div class="title-row">

                    <div class="avatar-large">
                        <?= htmlspecialchars($avatarInitial) ?>
                    </div>

                    <div>

                        <span class="eyebrow">
                            Onboarding Details
                        </span>

                        <h1>
                            <?= htmlspecialchars($fullname) ?>
                        </h1>

                        <p class="employee-position">
                            <?= htmlspecialchars($jobTitle) ?>
                            <span>•</span>
                            <?= htmlspecialchars($department) ?>
                        </p>

                    </div>

                    <span class="onboarding-status-badge <?= htmlspecialchars($statusSlug) ?>">
                        <span class="status-dot" aria-hidden="true"></span>
                        <span class="status-label">
                            <?= htmlspecialchars($status) ?>
                        </span>
                    </span>

                </div>

            </div>

            <?php if ($canManageOnboarding): ?>

                <div class="header-actions">
                    <form
                        method="POST"
                        action="<?= url('?page=onboarding-complete') ?>"
                        class="complete-onboarding-form">

                        <input
                            type="hidden"
                            name="onboarding_id"
                            value="<?= (int) $onboardingId ?>">

                        <button
                            type="submit"
                            class="complete-onboarding-btn"
                            <?= $canCompleteOnboarding ? '' : 'disabled' ?>
                            title="<?= $canCompleteOnboarding
                                ? 'Mark this onboarding as complete'
                                : 'All required tasks must be completed or waived first' ?>">

                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                            Mark Onboarding Complete

                        </button>

                    </form>
                </div>

            <?php endif; ?>

        </section>


        <section class="employee-header-card">

            <div class="employee-header-item">
                <span class="info-label">Employee ID</span>
                <strong>
                    <?= htmlspecialchars((string) $employeeId) ?>
                </strong>
            </div>

            <div class="employee-header-item">
                <span class="info-label">Email</span>
                <strong>
                    <?= htmlspecialchars($email !== '' ? $email : '—') ?>
                </strong>
            </div>

            <div class="employee-header-item">
                <span class="info-label">Phone</span>
                <strong>
                    <?= htmlspecialchars($phone !== '' ? $phone : '—') ?>
                </strong>
            </div>

            <div class="employee-header-item">
                <span class="info-label">Employment</span>
                <strong>
                    <?= htmlspecialchars($employmentType !== '' ? $employmentType : '—') ?>
                </strong>
            </div>

            <div class="employee-header-item">
                <span class="info-label">Start Date</span>
                <strong>
                    <?= htmlspecialchars($startDate) ?>
                </strong>
            </div>

            <div class="employee-header-item">
                <span class="info-label">Orientation</span>
                <strong>
                    <?= htmlspecialchars($orientationDate !== '' ? $orientationDate : 'Not scheduled') ?>
                </strong>
            </div>

        </section>


        <?php if ($showApplicationSummary): ?>

            <section class="detail-card application-summary-card">

                <div class="card-header">
                    <div>
                        <h2>Application Summary</h2>
                        <p>Read-only snapshot captured during hiring.</p>
                    </div>

                    <?php if (!empty($applicationSummary['applicant_id'])): ?>

                        <a
                            class="application-record-link"
                            href="<?= url('?page=review&id=' . (int) $applicationSummary['applicant_id']) ?>">

                            View Applicant Record
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>

                        </a>

                    <?php endif; ?>
                </div>

                <div class="application-summary-grid">

                    <div class="application-summary-item">
                        <span class="info-label">Screening Score</span>
                        <strong>
                            <?= !empty($applicationSummary['screening_score'])
                                ? htmlspecialchars(number_format((float) $applicationSummary['screening_score'], 2))
                                : '—' ?>
                        </strong>
                    </div>

                    <div class="application-summary-item application-summary-item--wide">
                        <span class="info-label">Test Remarks</span>
                        <strong>
                            <?= !empty($applicationSummary['test_remarks'])
                                ? nl2br(htmlspecialchars((string) $applicationSummary['test_remarks']))
                                : '—' ?>
                        </strong>
                    </div>

                    <div class="application-summary-item">
                        <span class="info-label">Applied Role</span>
                        <strong>
                            <?= !empty($applicationSummary['applied_role'])
                                ? htmlspecialchars((string) $applicationSummary['applied_role'])
                                : '—' ?>
                        </strong>
                    </div>

                    <div class="application-summary-item">
                        <span class="info-label">Recommended Role</span>
                        <strong>
                            <?= !empty($applicationSummary['recommended_role'])
                                ? htmlspecialchars((string) $applicationSummary['recommended_role'])
                                : '—' ?>
                        </strong>
                    </div>

                    <div class="application-summary-item">
                        <span class="info-label">Hired Role</span>
                        <strong>
                            <?= !empty($applicationSummary['hired_role'])
                                ? htmlspecialchars((string) $applicationSummary['hired_role'])
                                : '—' ?>
                        </strong>
                    </div>

                </div>

            </section>

        <?php endif; ?>


        <div class="onboarding-detail-grid">


            <?php
            $tasksByPhase = [];
            foreach ($onboardingTasks as $task) {
                $tasksByPhase[(int) ($task['task_phase_id'] ?? 0)][] = $task;
            }

            $phaseProgressById = [];
            $taskPhaseCount = count($onboardingTaskPhases);
            $completedTaskPhaseCount = 0;
            $lastActionablePhaseIndex = -1;

            foreach ($onboardingTaskPhases as $phaseIndex => $phase) {
                $phaseId = (int) ($phase['task_phase_id'] ?? 0);
                $phaseTasks = $tasksByPhase[$phaseId] ?? [];
                $requiredPhaseTasks = array_filter(
                    $phaseTasks,
                    static fn($task) => !empty($task['is_required'])
                );
                $completedRequiredPhaseTasks = count(array_filter(
                    $requiredPhaseTasks,
                    static fn($task) => in_array(
                        $task['status'] ?? '',
                        ['completed', 'waived'],
                        true
                    )
                ));
                $phaseIsComplete = $requiredPhaseTasks
                    ? $completedRequiredPhaseTasks === count($requiredPhaseTasks)
                    : ($phase['status'] ?? '') === 'completed';
                $phaseHasActionableTasks = in_array(
                    $phase['status'] ?? '',
                    ['in-progress', 'completed'],
                    true
                ) && (bool) array_filter(
                    $phaseTasks,
                    static fn($task) => in_array(
                        $task['status'] ?? '',
                        ['not-started', 'in-progress', 'submitted', 'needs-revision'],
                        true
                    )
                );

                if ($phaseIsComplete) {
                    $completedTaskPhaseCount++;
                }

                if ($phaseHasActionableTasks) {
                    $lastActionablePhaseIndex = $phaseIndex;
                }

                $phaseProgressById[$phaseId] = [
                    'required_tasks' => $requiredPhaseTasks,
                    'completed_required_tasks' => $completedRequiredPhaseTasks,
                    'is_complete' => $phaseIsComplete,
                    'has_actionable_tasks' => $phaseHasActionableTasks,
                ];
            }

            $taskPhasePercent = $taskPhaseCount > 0
                ? (int) round($completedTaskPhaseCount * 100 / $taskPhaseCount)
                : 0;

            $upcomingTaskPhaseId = null;
            foreach ($onboardingTaskPhases as $phaseIndex => $phase) {
                $phaseId = (int) ($phase['task_phase_id'] ?? 0);
                if (
                    $phaseIndex > $lastActionablePhaseIndex
                    && empty($phaseProgressById[$phaseId]['is_complete'])
                ) {
                    $upcomingTaskPhaseId = $phaseId;
                    break;
                }
            }
            ?>

            <section class="detail-card progress-card">
                <div class="card-header">
                    <div>
                        <div>
                            <h2>Onboarding Progress</h2>
                            <p>Progress through the employee's onboarding task phases.</p>
                        </div>
                    </div>
                    <span class="progress-count">
                        <?= $completedTaskPhaseCount ?> of <?= $taskPhaseCount ?>
                    </span>
                </div>

                <div class="overall-progress">
                    <div class="progress-label">
                        <span>Task phases completed</span>
                        <strong><?= $taskPhasePercent ?>%</strong>
                    </div>
                    <div
                        class="progress-track"
                        role="progressbar"
                        aria-label="Onboarding task phase progress"
                        aria-valuenow="<?= $taskPhasePercent ?>"
                        aria-valuemin="0"
                        aria-valuemax="100">
                        <div class="progress-fill" style="width: <?= $taskPhasePercent ?>%;"></div>
                    </div>
                </div>

                <div class="progress-timeline">
                    <?php if ($onboardingTaskPhases): ?>
                        <?php foreach ($onboardingTaskPhases as $phase): ?>
                            <?php
                            $phaseId = (int) ($phase['task_phase_id'] ?? 0);
                            $phaseProgress = $phaseProgressById[$phaseId];
                            $phaseStatus = $phaseProgress['is_complete']
                                ? 'completed'
                                : ($phaseProgress['has_actionable_tasks']
                                    ? 'in-progress'
                                    : ($upcomingTaskPhaseId === $phaseId ? 'upcoming' : 'locked'));
                            $phaseStatusLabels = [
                                'completed' => 'Completed',
                                'in-progress' => 'In Progress',
                                'locked' => 'Locked',
                                'upcoming' => 'Upcoming',
                            ];
                            $phaseDate = $phaseStatusLabels[$phaseStatus] ?? 'Upcoming';
                            if ($phaseStatus === 'completed' && !empty($phase['completed_at'])) {
                                $phaseTimestamp = strtotime((string) $phase['completed_at']);
                                if ($phaseTimestamp !== false) {
                                    $phaseDate = date('M d, Y', $phaseTimestamp);
                                }
                            }
                            ?>
                            <div class="progress-step <?= htmlspecialchars($phaseStatus) ?>">
                                <div class="step-marker">
                                    <?php if ($phaseStatus === 'completed'): ?>
                                        <i class="fa-solid fa-check"></i>
                                    <?php elseif ($phaseStatus === 'in-progress'): ?>
                                        <i class="fa-solid fa-circle"></i>
                                    <?php else: ?>
                                        <i class="fa-regular fa-circle"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="step-content">
                                    <div class="step-top">
                                        <h3><?= htmlspecialchars($phase['phase_name'] ?? '') ?></h3>
                                        <span><?= htmlspecialchars($phaseDate) ?></span>
                                    </div>
                                    <p><?= htmlspecialchars($phase['phase_description'] ?? '') ?></p>
                                    <span class="step-task-progress">
                                        <?php if ($phaseProgress['required_tasks']): ?>
                                            <?= $phaseProgress['completed_required_tasks'] ?> of <?= count($phaseProgress['required_tasks']) ?> required tasks complete
                                        <?php else: ?>
                                            No required tasks
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <p>No onboarding task phases have been assigned yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>


            <?php
            $taskTotalCount = count($onboardingTasks);
            $completedTaskCount = count(array_filter(
                $onboardingTasks,
                static fn($task) => in_array($task['status'] ?? '', ['completed', 'waived'], true)
            ));
            $taskPercent = $taskTotalCount > 0
                ? (int) round($completedTaskCount * 100 / $taskTotalCount)
                : 0;
            $pendingTasks = array_values(array_filter(
                $onboardingTasks,
                static fn($task) => !in_array(
                    $task['status'] ?? '',
                    ['completed', 'waived', 'locked'],
                    true
                )
            ));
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
            ?>

            <section class="detail-card tasks-card">
                <div class="card-header">
                    <div>
                        <div>
                            <h2>Onboarding Tasks</h2>
                            <p>Progress across the employee's onboarding checklist.</p>
                        </div>
                    </div>
                    <span class="progress-count">
                        <?= count($pendingTasks) ?> pending
                    </span>
                </div>

                <div class="overall-progress">
                    <div class="progress-label">
                        <span>Tasks completed</span>
                        <strong><?= $taskPercent ?>%</strong>
                    </div>
                    <div
                        class="progress-track"
                        role="progressbar"
                        aria-label="Onboarding task progress"
                        aria-valuenow="<?= $taskPercent ?>"
                        aria-valuemin="0"
                        aria-valuemax="100">
                        <div class="progress-fill" style="width: <?= $taskPercent ?>%;"></div>
                    </div>
                </div>

                <div class="task-overview-list">
                    <?php if ($pendingTasks): ?>
                        <?php foreach (array_slice($pendingTasks, 0, 5) as $task): ?>
                            <?php
                            $taskStatus = (string) ($task['status'] ?? 'not-started');
                            $taskStatusLabel = ucwords(str_replace('-', ' ', $taskStatus));
                            $taskIcon = $taskTypeIcons[$task['task_type'] ?? ''] ?? 'fa-list-check';
                            ?>
                            <div class="task-overview-item">
                                <span class="task-overview-icon" aria-hidden="true">
                                    <i class="fa-solid <?= htmlspecialchars($taskIcon) ?>"></i>
                                </span>
                                <div class="task-overview-info">
                                    <h3><?= htmlspecialchars($task['title'] ?? 'Untitled task') ?></h3>
                                    <span>
                                        <?= htmlspecialchars($task['phase_name'] ?? 'Onboarding') ?>
                                        ·
                                        <?= htmlspecialchars($task['task_type'] ?? 'Task') ?>
                                    </span>
                                </div>
                                <span class="task-overview-status <?= htmlspecialchars($taskStatus) ?>">
                                    <?= htmlspecialchars($taskStatusLabel) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (count($pendingTasks) > 5): ?>
                            <div class="task-overview-info">
                                <span>
                                    And <?= count($pendingTasks) - 5 ?> more pending task<?= count($pendingTasks) - 5 === 1 ? '' : 's' ?>.
                                </span>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                            <p><?= $taskTotalCount > 0 ? 'No pending tasks.' : 'No onboarding tasks have been assigned yet.' ?></p>
                        </div>
                    <?php endif; ?>
                </div>

                <a class="task-overview-link" href="<?= url($taskChecklistUrl) ?>">
                    View onboarding tasks
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
            </section>

            <section class="detail-card activity-card">

                <div class="card-header">

                    <div>
                        <div>
                            <h2>Activity Log</h2>
                            <p>Recent onboarding activities.</p>
                        </div>
                    </div>
                </div>

                <div class="activity-list">

                    <?php if (!empty($activities)): ?>

                        <?php foreach ($activities as $activity): ?>

                            <?php

                            $activityText = trim(
                                ((string) ($activity['actor'] ?? 'System')) .
                                ' — ' .
                                ((string) ($activity['action'] ?? ''))
                            );

                            if (!empty($activity['remarks'])) {
                                $activityText .= ' — ' . trim((string) $activity['remarks']);
                            }

                            $activityDate = !empty($activity['created_at'])
                                ? date(
                                    'M d, Y — g:i A',
                                    strtotime((string) $activity['created_at'])
                                )
                                : '';

                            ?>

                            <div class="activity-item">

                                <span class="activity-dot"></span>

                                <div class="activity-content">

                                    <p>
                                        <?= htmlspecialchars($activityText) ?>
                                    </p>

                                    <span>
                                        <?= htmlspecialchars($activityDate) ?>
                                    </span>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-state">
                            <p>No onboarding activity yet.</p>
                        </div>

                    <?php endif; ?>

                </div>

            </section>


        </div>

    </div>


    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>


</div>



<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>