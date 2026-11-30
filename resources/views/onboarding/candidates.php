<?php

$pageTitle       = "Candidates";
$pageCSS         = "onboarding.css";
$pageJS          = "onboarding.js";
$pageDescription = "Manage newly hired employees and monitor their onboarding progress.";

if (!isset($_SESSION['user_id'])) {
    header("Location: " . url("?page=login"));
    exit;
}

/*
|--------------------------------------------------------------------------
| DATA
|--------------------------------------------------------------------------
| $employees should be provided by OnboardingController.
| Only employees with active onboarding records should be shown.
*/

$employees   = $employees ?? [];
$departments = $departments ?? [];

/*
| Start-date hint shown beneath the hire date.
*/
$startDateHint = static function ($startDate): string {
    $startDate = trim((string) ($startDate ?? ''));

    if ($startDate === '') {
        return 'Start date unavailable';
    }

    try {
        $start = new DateTime($startDate);
        $today = new DateTime('today');
    } catch (Throwable $e) {
        return 'Start date unavailable';
    }

    $days = (int) $today->diff($start)->format('%r%a');

    if ($days > 0) {
        return $days === 1
            ? 'Starts in 1 day'
            : 'Starts in ' . $days . ' days';
    }

    if ($days === 0) {
        return 'Starts today';
    }

    $daysPast = abs($days);

    return $daysPast === 1
        ? 'Started 1 day ago'
        : 'Started ' . $daysPast . ' days ago';
};

$statusMeta = [
    "Pending" => [
        "label" => "Pending",
        "class" => "badge-gray"
    ],

    "In Progress" => [
        "label" => "In Progress",
        "class" => "badge-blue"
    ],

    "Completed" => [
        "label" => "Completed",
        "class" => "badge-green"
    ],

    "Overdue" => [
        "label" => "Overdue",
        "class" => "badge-red"
    ],
];

/*
|--------------------------------------------------------------------------
| SUMMARY METRICS
|--------------------------------------------------------------------------
| The controller already counts each status. The array-derived counts below
| only act as a fallback, so the summary stays correct if the view is ever
| rendered without those variables.
*/

$totalOnboarding = (int) ($totalNewHires ?? count($employees));

$statusCounts = [
    'Pending'     => 0,
    'In Progress' => 0,
    'Completed'   => 0,
    'Overdue'     => 0,
];

foreach ($employees as $onboardingRow) {
    $rowStatus = (string) ($onboardingRow['onboarding_status'] ?? 'Pending');

    $statusCounts[$rowStatus] = ($statusCounts[$rowStatus] ?? 0) + 1;
}

$pendingCount   = (int) ($pending   ?? $statusCounts['Pending']);
$ongoingCount   = (int) ($ongoing   ?? $statusCounts['In Progress']);
$completedCount = (int) ($completed ?? $statusCounts['Completed']);
$overdueCount   = (int) ($overdue   ?? $statusCounts['Overdue']);

$statTiles = [
    [
        'icon'  => 'fa-users',
        'value' => $totalOnboarding,
        'label' => 'In Onboarding',
        'note'  => 'Active onboarding records',
    ],
    [
        'icon'  => 'fa-hourglass-half',
        'value' => $pendingCount,
        'label' => 'Pending',
        'note'  => 'Not yet started',
    ],
    [
        'icon'  => 'fa-arrows-rotate',
        'value' => $ongoingCount,
        'label' => 'In Progress',
        'note'  => 'Currently onboarding',
    ],
    [
        'icon'  => 'fa-circle-check',
        'value' => $completedCount,
        'label' => 'Completed',
        'note'  => 'Finished onboarding',
    ],
    [
        'icon'  => 'fa-triangle-exclamation',
        'value' => $overdueCount,
        'label' => 'Employees Overdue',
        'note'  => 'Needs follow-up',
    ],
];

?>

<?php require BASE_PATH . '/resources/views/includes/header.php'; ?>
<?php require BASE_PATH . '/resources/views/includes/sidebar.php'; ?>

<div class="main-content">

    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <div class="onboarding-page">
        <!-- ==========================================================
            SUMMARY
        ========================================================== -->

        <section class="onboarding-summary-grid" aria-label="Onboarding summary">
            <?php foreach ($statTiles as $tile): ?>

                <div class="onboarding-stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid <?= htmlspecialchars($tile['icon']) ?>"></i>
                    </div>

                    <div class="stat-content">
                        <span><?= htmlspecialchars($tile['label']) ?></span>
                        <strong><?= (int) $tile['value'] ?></strong>
                        <small><?= htmlspecialchars($tile['note']) ?></small>
                    </div>
                </div>

            <?php endforeach; ?>
        </section>

        <!-- ==========================================================
            FILTER BAR
        ========================================================== -->

        <section class="filter-bar">

            <div class="filter-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="employeeSearch" placeholder="Search employee or email..." aria-label="Search employees">
            </div>

            <select id="departmentFilter" aria-label="Filter by department">
                <option value="All">All Departments</option>

                <?php foreach ($departments as $department): ?>

                    <option value="<?= htmlspecialchars($department['department_name']) ?>">
                        <?= htmlspecialchars($department['department_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <select id="statusFilter" aria-label="Filter by status">

                <option value="All">All Status</option>

                <option value="Pending">Pending</option>

                <option value="In Progress">In Progress</option>

                <option value="Completed">Completed</option>

                <option value="Overdue">Overdue</option>

            </select>

            <select id="sortFilter" aria-label="Sort employees">

                <option value="newest">Newest</option>

                <option value="oldest">Oldest</option>

                <option value="due-soon">Due Soon</option>

                <option value="name-az">Employee Name (A-Z)</option>

            </select>

        </section>

        <!-- ==========================================================
            ONBOARDING TABLE
        ========================================================== -->

        <section class="table-card">

            <div class="table-scroll">
                <table class="onboarding-table" id="onboardingTable">
                    <thead>

                    <tr>

                    <th>Employee</th>

                    <th>Onboarding Phase</th>

                    <th>Tasks</th>

                    <th>Next Due</th>

                    <th>Status</th>

                    <th>Start Date</th>

                    </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($employees)): ?>

                    <tr class="empty-row">

                        <td colspan="6">

                            <div class="empty-state">

                                <i class="fa-solid fa-user-check"></i>

                                <p>No employees currently in onboarding.</p>

                            </div>

                        </td>

                    </tr>

                    <?php else: ?>

                    <?php foreach ($employees as $employee):

                        $status = $employee['onboarding_status'] ?? 'Pending';
                        $meta   = $statusMeta[$status] ?? $statusMeta['Pending'];

                        $fullname = (string) ($employee['fullname'] ?? '');
                        $avatarInitial = $fullname !== ''
                            ? mb_strtoupper(mb_substr($fullname, 0, 1))
                            : '—';

                        $startDate = (string) ($employee['start_date'] ?? '');

                        $totalTasks = (int)($employee['phase_tasks_total'] ?? 0);
                        $doneTasks = (int)($employee['phase_tasks_done'] ?? 0);
                        $submittedTasks = (int)($employee['phase_tasks_submitted'] ?? 0);
                        $pendingTasks = (int)($employee['phase_tasks_pending'] ?? 0);
                        $nextDue = (string) ($employee['phase_tasks_next_due'] ?? '');

                        $tasksClass = 'document-neutral';
                        if ($totalTasks > 0 && $doneTasks === $totalTasks) {
                            $tasksClass = 'document-success';
                        } elseif ($doneTasks > 0 || $submittedTasks > 0) {
                            $tasksClass = 'document-progress';
                        }

                        if ($totalTasks === 0) {
                            $tasksHint = 'No tasks in this phase';
                        } elseif ($doneTasks === $totalTasks) {
                            $tasksHint = 'All completed';
                        } else {
                            $tasksHint = $doneTasks . ' completed';

                            if ($submittedTasks > 0) {
                                $tasksHint .= ' · ' . $submittedTasks . ' to review';
                            }

                            if ($pendingTasks > 0) {
                                $tasksHint .= ' · ' . $pendingTasks . ' pending';
                            }
                        }

                    ?>

                    <tr class="employee-row"
                        data-row-href="?page=onboarding-view&employee_id=<?= (int)$employee['employee_id'] ?>"
                        tabindex="0"
                        role="link"

                        data-status="<?= htmlspecialchars($status) ?>"
                        data-department="<?= htmlspecialchars($employee['department_name'] ?? '') ?>"
                        data-next-due="<?= htmlspecialchars($nextDue) ?>"
                        data-start-date="<?= htmlspecialchars($startDate) ?>"
                        data-fullname="<?= htmlspecialchars($fullname) ?>"
                        data-id="<?= (int) ($employee['employee_id'] ?? 0) ?>">

                        <!-- Employee -->

                        <td>
                            <a href="?page=onboarding-view&employee_id=<?= (int)$employee['employee_id'] ?>" class="employee-link">

                                <div class="onboarding-cell">

                                    <div class="avatar-circle">
                                        <?= htmlspecialchars($avatarInitial) ?>
                                    </div>

                                    <div>
                                        <strong><?= htmlspecialchars($fullname) ?></strong>

                                        <span class="sub-text">
                                            <?= htmlspecialchars((string) ($employee['email'] ?? '')) ?>
                                        </span>
                                    </div>

                                </div>

                            </a>
                        </td>

                        <!-- Onboarding Phase -->

                        <td>

                            <?= htmlspecialchars($employee['current_phase'] ?? 'Not Started') ?>

                        </td>

                        <!-- Tasks -->

                        <td>
                            <a
                                href="?page=onboarding-view&employee_id=<?= (int) ($employee['employee_id'] ?? 0) ?>"
                                class="cell-link"
                                aria-label="View tasks for <?= htmlspecialchars($fullname) ?>"
                            >
                                <div class="cell-stack document-summary <?= htmlspecialchars($tasksClass) ?>">
                                    <strong><?= $doneTasks ?> / <?= $totalTasks ?></strong>
                                    <span class="cell-hint"><?= htmlspecialchars($tasksHint) ?></span>
                                </div>
                            </a>
                        </td>

                        <!-- Next Due -->

                        <td>
                            <a
                                href="?page=onboarding-view&employee_id=<?= (int) ($employee['employee_id'] ?? 0) ?>"
                                class="cell-link"
                                aria-label="View onboarding details for <?= htmlspecialchars($fullname) ?>"
                            >
                                <div class="cell-stack">
                                    <?php if ($nextDue !== ''): ?>
                                        <?php
                                            $dueTimestamp = strtotime($nextDue);
                                            $today = strtotime(date('Y-m-d'));
                                            $dueDiff = $dueTimestamp !== false
                                                ? (int) round(($dueTimestamp - $today) / 86400)
                                                : 0;
                                            $dueHint = $dueDiff < 0
                                                ? abs($dueDiff) . ' day' . (abs($dueDiff) === 1 ? '' : 's') . ' overdue'
                                                : ($dueDiff === 0 ? 'Due today' : 'Due in ' . $dueDiff . ' day' . ($dueDiff === 1 ? '' : 's'));
                                        ?>
                                        <strong><?= htmlspecialchars(date('M j, Y', $dueTimestamp)) ?></strong>
                                        <span class="cell-hint"><?= htmlspecialchars($dueHint) ?></span>
                                    <?php else: ?>
                                        <strong>—</strong>
                                        <span class="cell-hint">No due date</span>
                                    <?php endif; ?>
                                </div>
                            </a>
                        </td>

                        <!-- Status -->

                        <td>

                            <span class="badge <?= $meta['class'] ?>">

                                <?= $meta['label'] ?>

                            </span>

                        </td>

                        <!-- Start Date -->

                        <td>
                            <div class="cell-stack">
                                <span>
                                    <?= $startDate !== ''
                                        ? htmlspecialchars($startDate)
                                        : '—' ?>
                                </span>
                                <span class="cell-hint">
                                    <?= htmlspecialchars($startDateHint($startDate)) ?>
                                </span>
                            </div>
                        </td>
                    </tr>

                    <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>
                </table>
            </div>

            <!-- ==========================================
                TABLE FOOTER
            =========================================== -->
            <div class="table-footer">
                <span class="results-count" id="resultsCount"><?= count($employees) ?> employees</span>

                <div class="pagination" aria-label="Pagination">
                    <button class="page-btn" id="prevPage" type="button" aria-label="Previous page">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <div class="page-numbers" id="pageNumbers"></div>
                    <button class="page-btn" id="nextPage" type="button" aria-label="Next page">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </section>

    </div>
    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>

<?php require BASE_PATH . '/resources/views/includes/scripts.php'?>