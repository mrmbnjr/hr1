<?php

use App\Models\Onboarding;

$pageTitle       = "Onboarding Details";
$pageCSS         = "onboarding.css";
$pageJS          = "onboarding.js";
$pageDescription = "Manage employee onboarding requirements.";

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
                                : 'All required requests must be approved first' ?>">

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



<!-- ==============================================================
    REQUEST DOCUMENT MODAL
=============================================================== -->

<div
    class="document-modal-overlay"
    id="documentModal"
    aria-hidden="true">


    <div
        class="document-modal request-document-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="documentModalTitle">

        <div class="modal-header">

            <div>

                <span class="modal-icon">
                    <i class="fa-solid fa-file-circle-plus"></i>
                </span>

                <div>
                    <h2 id="documentModalTitle">
                        Request Document
                    </h2>
                    <p>
                        Request a document from this employee.
                    </p>
                </div>

            </div>

            <button
                type="button"
                class="modal-close"
                id="closeDocumentModal"
                aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <form
            method="POST"
            action="?page=onboarding-request-document"
            id="requestDocumentForm">

            <input
                type="hidden"
                name="onboarding_id"
                value="<?= (int) $onboardingId ?>">

            <div class="modal-body">

                <div class="form-group">

                    <label for="documentName">
                        Document Type
                    </label>

                    <input
                        type="text"
                        id="documentName"
                        name="document_name"
                        placeholder="e.g. Birth Certificate"
                        maxlength="150"
                        required>

                </div>

                <div class="form-group">

                    <label for="documentDescription">

                        Instructions

                    </label>

                    <textarea
                        id="documentDescription"
                        name="description"
                        rows="3"
                        placeholder="Enter instructions or additional information for the employee..."></textarea>

                </div>

                <div class="form-section-label">
                    Assignment Details
                </div>

                <div class="form-grid-2">

                    <div class="form-group">

                        <label for="documentRequestType">

                            Request Type

                        </label>

                        <select
                            id="documentRequestType"
                            name="request_type">

                            <?php foreach (Onboarding::REQUEST_TYPES as $type => $icon): ?>

                                <option
                                    value="<?= htmlspecialchars($type) ?>"
                                    <?= $type === 'Submit Required Document' ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($type) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="documentActionType">

                            Required From Employee

                        </label>

                        <select
                            id="documentActionType"
                            name="action_type">

                            <option value="document" selected>
                                Upload a document
                            </option>

                            <option value="response">
                                Provide a written response
                            </option>

                            <option value="confirmation">
                                Confirmation only
                            </option>

                        </select>

                    </div>

                </div>

                <div class="form-grid-2">

                    <div class="form-group">

                        <label for="documentPriority">

                            Priority


                        </label>

                        <select
                            id="documentPriority"
                            name="priority">

                            <option value="Normal" selected>
                                Normal
                            </option>

                            <option value="High">
                                High
                            </option>

                            <option value="Urgent">
                                Urgent
                            </option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="documentDueDate">

                            Due Date


                        </label>

                        <input
                            type="date"
                            id="documentDueDate"
                            name="due_date">

                    </div>

                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="modal-cancel"
                    id="cancelDocumentModal">
                    Cancel
                </button>

                <button
                    type="submit"
                    class="modal-submit">
                    <i class="fa-solid fa-paper-plane"></i>
                    Send Request
                </button>

            </div>

        </form>
    </div>
</div>

<!-- ==============================================================
    VERIFY DOCUMENT MODAL
=============================================================== -->

<div
    class="document-modal-overlay"
    id="verifyDocumentModal"
    aria-hidden="true">

    <div
        class="document-modal document-decision-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="verifyDocumentModalTitle">

        <div class="modal-header">

            <div>

                <span class="modal-icon decision-icon-verify">
                    <i class="fa-solid fa-circle-check"></i>
                </span>

                <div>

                    <h2 id="verifyDocumentModalTitle">
                        Verify Document
                    </h2>

                    <p>
                        Confirm that this submitted document is valid.
                    </p>

                </div>

            </div>

            <button
                type="button"
                class="modal-close"
                data-close-document-decision="verifyDocumentModal"
                aria-label="Close">

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>

        <form
            method="POST"
            id="verifyDocumentForm">

            <input
                type="hidden"
                name="document_id"
                id="verifyDocumentId">

            <input
                type="hidden"
                name="document_action"
                value="verify">

            <div class="decision-message">

                <p>
                    Are you sure you want to approve this document?
                </p>

                <span
                    class="decision-document-name"
                    id="verifyDocumentName">
                </span>

            </div>

            <div class="form-group">

                <label for="verifyDocumentRemarks">

                    Remarks

                    <span>Optional</span>

                </label>

                <textarea
                    id="verifyDocumentRemarks"
                    name="remarks"
                    rows="4"
                    placeholder="Add remarks about the document verification, if needed..."></textarea>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="modal-cancel"
                    data-close-document-decision="verifyDocumentModal">

                    Cancel

                </button>

                <button
                    type="submit"
                    class="modal-submit decision-approve-btn">

                    <i class="fa-solid fa-check"></i>
                    Approve Document

                </button>

            </div>

        </form>

    </div>

</div>

<!-- ==============================================================
    REJECT DOCUMENT MODAL
=============================================================== -->

<div
    class="document-modal-overlay"
    id="rejectDocumentModal"
    aria-hidden="true">

    <div
        class="document-modal document-decision-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="rejectDocumentModalTitle">

        <div class="modal-header">

            <div>

                <span class="modal-icon decision-icon-reject">
                    <i class="fa-solid fa-file-circle-xmark"></i>
                </span>

                <div>

                    <h2 id="rejectDocumentModalTitle">
                        Reject Document
                    </h2>

                    <p>
                        Provide a reason for rejecting this document.
                    </p>

                </div>

            </div>

            <button
                type="button"
                class="modal-close"
                data-close-document-decision="rejectDocumentModal"
                aria-label="Close">

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>

        <form
            method="POST"
            id="rejectDocumentForm">

            <input
                type="hidden"
                name="document_id"
                id="rejectDocumentId">

            <input
                type="hidden"
                name="document_action"
                value="reject">

            <div class="decision-message">

                <p>
                    Are you sure you want to reject this document?
                </p>

                <span
                    class="decision-document-name"
                    id="rejectDocumentName">
                </span>

            </div>

            <div class="form-group">

                <label for="rejectDocumentRemarks">

                    Remarks

                    <span class="required-label">Required</span>

                </label>

                <textarea
                    id="rejectDocumentRemarks"
                    name="remarks"
                    rows="4"
                    placeholder="Explain why this document is being rejected..."
                    required></textarea>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="modal-cancel"
                    data-close-document-decision="rejectDocumentModal">

                    Cancel

                </button>

                <button
                    type="submit"
                    class="modal-submit decision-reject-btn">

                    <i class="fa-solid fa-xmark"></i>
                    Reject Document

                </button>

            </div>

        </form>

    </div>

</div>

<!-- ==============================================================
    EDIT DOCUMENT MODAL
=============================================================== -->

<div
    class="document-modal-overlay"
    id="editDocumentModal"
    aria-hidden="true">

    <div
        class="document-modal request-document-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="editDocumentModalTitle">

        <div class="modal-header">

            <div>

                <span class="modal-icon">
                    <i class="fa-solid fa-pen-to-square"></i>
                </span>

                <div>
                    <h2 id="editDocumentModalTitle">
                        Edit Pending Document
                    </h2>
                    <p>
                        Update the document title for this employee.
                    </p>
                </div>

            </div>

            <button
                type="button"
                class="modal-close"  
                id="closeEditDocumentModal"
                aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <form id="editDocumentForm">

            <input type="hidden" name="document_id" id="editDocumentId">

            <div class="modal-body">

                <div class="form-group">

                    <label for="editDocumentName">
                        Document Type
                    </label>

                    <input
                        type="text"
                        id="editDocumentName"
                        name="document_name"
                        maxlength="150"
                        required>

                </div>

                <div class="form-group">

                    <label for="editDocumentDescription">
                        Instructions
                    </label>

                    <textarea
                        id="editDocumentDescription"
                        name="description"
                        rows="3"
                        placeholder="Update instructions or additional details for this employee..."></textarea>

                </div>

                <div class="form-section-label">
                    Assignment Details
                </div>

                <div class="form-grid-2">

                    <div class="form-group">

                        <label for="editDocumentRequestType">
                            Request Type
                        </label>

                        <select
                            id="editDocumentRequestType"
                            name="request_type">

                            <?php foreach (Onboarding::REQUEST_TYPES as $type => $icon): ?>

                                <option value="<?= htmlspecialchars($type) ?>">
                                    <?= htmlspecialchars($type) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="editDocumentActionType">
                            Required From Employee
                        </label>

                        <select
                            id="editDocumentActionType"
                            name="action_type">

                            <option value="document">
                                Upload a document
                            </option>

                            <option value="response">
                                Provide a written response
                            </option>

                            <option value="confirmation">
                                Confirmation only
                            </option>

                        </select>

                    </div>

                </div>

                <div class="form-grid-2">

                    <div class="form-group">

                        <label for="editDocumentPriority">
                            Priority
                        </label>

                        <select
                            id="editDocumentPriority"
                            name="priority">

                            <option value="Normal">
                                Normal
                            </option>

                            <option value="High">
                                High
                            </option>

                            <option value="Urgent">
                                Urgent
                            </option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="editDocumentDueDate">
                            Due Date
                        </label>

                        <input
                            type="date"
                            id="editDocumentDueDate"
                            name="due_date">

                    </div>

                </div>

            </div>

            <div class="modal-footer modal-footer--split">

                <button
                    type="button"
                    class="modal-danger"
                    id="deleteEditDocumentModal">
                    <i class="fa-solid fa-trash" aria-hidden="true"></i>
                    Delete Request
                </button>

                <div class="modal-footer-right">

                    <button
                        type="button"
                        class="modal-cancel"
                        id="cancelEditDocumentModal">
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="modal-submit">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Save Changes
                    </button>

                </div>

            </div>

        </form>
    </div>
</div>

<div
    class="document-modal-overlay"
    id="viewDocumentModal"
    aria-hidden="true">

    <div
        class="document-modal view-document-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="dvModalTitle">

        <div class="dv-head">

            <div class="dv-head__text">

                <span class="dv-eyebrow">
                    Document Request
                </span>

                <h2 id="dvModalTitle">
                    —
                </h2>

                <div class="dv-tags">
                    <span class="dv-type" id="dvModalType">—</span>
                    <span class="ar-priority ar-priority--normal" id="dvModalPriority">Normal</span>
                </div>

            </div>

            <button
                type="button"
                class="modal-close"
                id="closeViewDocumentModal"
                aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <div class="dv-body">

            <section class="ar-section">

                <h3>
                    <i class="fa-solid fa-circle-info"></i>
                    Request Information
                </h3>

                <div class="ar-info-grid">

                    <div class="ar-info">
                        <span class="ar-info__label">Request Type</span>
                        <strong class="ar-info__value" id="dvInfoType">—</strong>
                    </div>

                    <div class="ar-info">
                        <span class="ar-info__label">Required From Employee</span>
                        <strong class="ar-info__value" id="dvInfoAction">—</strong>
                    </div>

                    <div class="ar-info">
                        <span class="ar-info__label">Due Date</span>
                        <strong class="ar-info__value" id="dvInfoDue">—</strong>
                    </div>

                    <div class="ar-info">
                        <span class="ar-info__label">Priority</span>
                        <strong class="ar-info__value" id="dvInfoPriority">—</strong>
                    </div>

                    <div class="ar-info">
                        <span class="ar-info__label">Status</span>
                        <span class="badge badge-gray" id="dvInfoStatus">—</span>
                    </div>

                </div>

            </section>

            <section class="ar-section" id="dvInstructionSection" hidden>

                <h3>
                    <i class="fa-solid fa-list-check"></i>
                    Instructions Given
                </h3>

                <p class="ar-instruction" id="dvInstruction">—</p>

            </section>

            <section class="ar-section" id="dvSubmissionSection" hidden>
                <h3>
                    <i class="fa-solid fa-paperclip"></i>
                    Employee Submission
                </h3>

                <div class="ar-submission">
                    <p
                        class="ar-submission__text"
                        id="dvSubmittedText"
                        hidden>
                    </p>

                    <a
                        class="ar-submission__file"
                        id="dvSubmittedFile"
                        href="#"
                        target="_blank"
                        rel="noopener noreferrer"
                        hidden>
                        <i class="fa-solid fa-file-arrow-down"></i>
                        <span id="dvSubmittedFileName">document</span>
                    </a>
                </div>
            </section>

            <section class="ar-section" id="dvRemarksSection" hidden>

                <h3>
                    <i class="fa-solid fa-comment-dots"></i>
                    Review Remarks
                </h3>

                <p id="dvRemarks">—</p>

                <p class="ar-submission__meta" id="dvReviewMeta"></p>

            </section>

            <section class="ar-section">

                <h3>
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    Activity
                </h3>

                <ul class="ar-timeline" id="dvTimeline"></ul>

            </section>

        </div>
        
        <div class="modal-footer dv-foot">
            <button
                type="button"
                class="modal-cancel"
                id="cancelViewDocumentModal">
                Close
            </button>
        </div>

    </div>
</div>


<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>