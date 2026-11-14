<?php

use App\Services\Auth;
use App\Services\PipelineService;

$pageTitle       = "Applicant Management";
$pageCSS         = "applicants.css";
$pageJS          = "applicants.js";
$pageDescription = "Review applicants, monitor AI screening, and manage the hiring pipeline.";

/*
 * Fixed rejection reason categories, shared with the server-side
 * validation so the form can never offer an invalid value.
 */
$rejectionReasons = PipelineService::REJECTION_REASONS;

/*
 * HR-only actions use $isHrOrAdmin; interview and final-selection
 * decisions are also available to managers assigned the MGR role.
 */
$isHrOrAdmin = in_array(Auth::role(), ['ADMIN', 'HR'], true);
$isHrOrManager = in_array(Auth::role(), ['ADMIN', 'HR', 'MGR'], true);

/*
 * Pipeline data loaded by ApplicantController::review(); defaults
 * keep this view safe if it is ever included without them.
 */
$evaluations                    = $evaluations ?? [];
$requirements                   = $requirements ?? [];
$offer                          = $offer ?? null;
$repeatableSelectionRequirements = $repeatableSelectionRequirements ?? [];
$interviews                     = $interviews ?? [];
$academicDocuments              = $academicDocuments ?? [];
$managers                       = $managers ?? [];
$allInterviewRoundsEvaluated    = $allInterviewRoundsEvaluated ?? false;

if (!isset($_SESSION['user_id'])) {
    header("Location: " . url("?page=login"));
    exit;
}

$applicant = $applicant ?? [];

if (!$applicant) {
    header("Location: ?page=applicants");
    exit;
}

/*
 * Applicants still in the screening stages are qualified or rejected
 * here; the interview stage (and its schedule) only opens once they
 * are qualified.
 */
$isScreeningStage = in_array(
    $applicant['application_status'],
    ['Submitted', 'Under Review'],
    true
);

$statusMeta = [
    "Submitted"    => ["label" => "Submitted", "class" => "badge-gray"],
    "Under Review" => ["label" => "Under Review", "class" => "badge-blue"],
    "Interview"    => ["label" => "Interview", "class" => "badge-orange"],
    "Selection"    => ["label" => "Selection", "class" => "badge-purple"],
    "Offer"        => ["label" => "Offer", "class" => "badge-teal"],
    "Hired"        => ["label" => "Hired", "class" => "badge-green"],
    "Rejected"     => ["label" => "Rejected", "class" => "badge-red"],
    "Withdrawn"    => ["label" => "Withdrawn", "class" => "badge-gray"],
];

/*
 * Resolved once so an unexpected status can never trigger a PHP
 * warning or render an empty badge.
 */
$currentStatusMeta = $statusMeta[$applicant['application_status']]
    ?? ["label" => (string) $applicant['application_status'], "class" => "badge-gray"];

$statusIcons = [
    "Submitted"    => "fa-file-arrow-up",
    "Under Review" => "fa-magnifying-glass",
    "Interview"    => "fa-calendar-days",
    "Selection"    => "fa-clipboard-check",
    "Offer"        => "fa-file-signature",
    "Hired"        => "fa-user-check",
    "Rejected"     => "fa-user-xmark",
    "Withdrawn"    => "fa-arrow-right-from-bracket",
];

/** Renders a "label" + "value" pair for the info grids below. */
function infoField(string $label, string $value, bool $fullWidth = false): void
{
    $class = $fullWidth ? 'full-width' : '';
    echo "<div class=\"{$class}\">";
    echo "<span class=\"info-label\">" . htmlspecialchars($label) . "</span>";
    echo "<span class=\"info-value\">" . htmlspecialchars($value) . "</span>";
    echo "</div>";
}

function getMatchClass(int $score): string
{
    if ($score >= 85) return "high";
    if ($score >= 70) return "medium";
    return "low";
}

/**
 * Builds an ordered "File N" reference for every credential document so
 * combined values can point back at the file they came from.
 */
function credentialFileRefs(array $documents): array
{
    $refs = [];

    foreach ($documents as $index => $document) {
        $refs[(int) ($document['evaluation_id'] ?? 0)] = [
            'number' => $index + 1,
            'name'   => (string) (
                $document['original_file_name']
                ?? basename((string) ($document['file_name'] ?? 'Document'))
            ),
        ];
    }

    return $refs;
}

/** Only the documents the AI has actually assessed. */
function credentialAssessedDocuments(array $documents): array
{
    return array_values(
        array_filter(
            $documents,
            static fn (array $document): bool =>
                strtolower(trim((string) ($document['evaluation_status'] ?? ''))) === 'evaluated'
        )
    );
}

/**
 * Merges the credential fields across every assessed document.
 *
 * Returns [label => list of ['value' => ..., 'number' => ..., 'source' => ...]]
 * so a single field can show the value contributed by each file.
 */
function credentialCombinedFields(array $documents, array $fileRefs): array
{
    $columns = [
        'Document Type'             => 'document_type',
        'Issuing Organization'      => 'institution',
        'Credential or Achievement' => 'degree',
        'Skills or Competencies'    => 'field_of_study',
        'Year Earned'               => 'graduation_year',
        'Assessment Summary'        => 'ai_summary',
    ];

    $fields = [];

    foreach ($columns as $label => $column) {

        $entries = [];

        foreach ($documents as $document) {

            $value = trim((string) ($document[$column] ?? ''));

            if ($value === '') {
                continue;
            }

            $ref = $fileRefs[(int) ($document['evaluation_id'] ?? 0)] ?? [];

            $entries[] = [
                'value'  => $value,
                'number' => $ref['number'] ?? null,
                'source' => $ref['name'] ?? '',
            ];
        }

        $fields[$label] = $entries;
    }

    return $fields;
}

/**
 * Renders one combined credential field: every value stacked with the
 * file it was extracted from.
 */
function combinedField(string $label, array $entries, bool $fullWidth = false): void
{
    $class = $fullWidth ? 'full-width' : '';

    echo "<div class=\"{$class}\">";
    echo '<span class="info-label">' . htmlspecialchars($label) . '</span>';

    if ($entries === []) {
        echo '<span class="info-value">—</span>';
        echo '</div>';
        return;
    }

    echo '<ul class="credential-value-list">';

    foreach ($entries as $entry) {

        echo '<li>';
        echo '<span class="credential-value">'
            . htmlspecialchars($entry['value'])
            . '</span>';

        $source = (string) ($entry['source'] ?? '');

        if ($entry['number'] !== null) {
            $source = 'File ' . $entry['number'] . ' · ' . $source;
        }

        if ($source !== '') {
            echo '<span class="credential-source">'
                . htmlspecialchars($source)
                . '</span>';
        }

        echo '</li>';
    }

    echo '</ul>';
    echo '</div>';
}

/**
 * Renders a hiring-requirements checklist table for one stage
 * (Selection or Pre-employment). Mark buttons are HR/ADMIN-only and
 * feed the shared requirement modal.
 */
function requirementsTable(array $stageRequirements, bool $showActions): void
{
    if ($stageRequirements === []) {
        echo '<p class="file-note">No requirements recorded for this stage.</p>';
        return;
    }

    $requirementCount = count($stageRequirements);
    $clearedCount = count(array_filter(
        $stageRequirements,
        static fn (array $requirement): bool => ($requirement['status'] ?? '') === 'Cleared'
    ));
    $clearedPercent = (int) round(($clearedCount / $requirementCount) * 100);

    $statusClass = [
        'Pending' => ['class' => 'badge-orange', 'icon' => 'fa-clock'],
        'Cleared' => ['class' => 'badge-green', 'icon' => 'fa-circle-check'],
        'Failed'  => ['class' => 'badge-red', 'icon' => 'fa-circle-xmark'],
    ];

    echo '<section class="table-card">';
    echo '<div class="requirements-progress">';
    echo '<div class="requirements-progress__label"><strong>'
        . $clearedCount . ' of ' . $requirementCount . ' cleared</strong><span>'
        . $clearedPercent . '%</span></div>';
    echo '<div class="requirements-progress__track" role="progressbar" aria-label="Requirements cleared" '
        . 'aria-valuemin="0" aria-valuemax="' . $requirementCount . '" '
        . 'aria-valuenow="' . $clearedCount . '" '
        . 'aria-valuetext="' . $clearedCount . ' of ' . $requirementCount . ' cleared">'
        . '<span style="width: ' . $clearedPercent . '%"></span></div>';
    echo '</div><div class="table-scroll requirements-table-scroll">';
    echo '<table class="applicant-table requirements-table"><thead><tr>';
    echo '<th>Requirement</th><th>Status</th><th>Verified by</th><th>Notes</th>';
    if ($showActions) {
        echo '<th class="col-actions">Action</th>';
    }
    echo '</tr></thead><tbody>';

    foreach ($stageRequirements as $requirement) {

        $status = (string) $requirement['status'];

        $verifiedBy = trim((string) ($requirement['verified_by_name'] ?? ''));

        echo '<tr>';

        echo '<td data-label="Requirement"><strong>'
            . htmlspecialchars((string) $requirement['requirement_type'])
            . '</strong></td>';

        $statusMeta = $statusClass[$status] ?? ['class' => 'badge-gray', 'icon' => 'fa-circle-question'];
        echo '<td data-label="Status"><span class="badge requirement-status-badge '
            . htmlspecialchars($statusMeta['class'])
            . '"><i class="fa-solid ' . htmlspecialchars($statusMeta['icon']) . '" aria-hidden="true"></i> '
            . htmlspecialchars($status)
            . '</span></td>';

        echo '<td data-label="Verified by"><span class="requirement-verified">';
        if (!empty($requirement['verified_at'])) {
            echo htmlspecialchars($verifiedBy !== '' ? $verifiedBy : 'HR');
            echo '<small>'
                . date('M d, Y', strtotime((string) $requirement['verified_at']))
                . '</small>';
        } else {
            echo '&mdash;';
        }
        echo '</span></td>';

        echo '<td data-label="Notes"><span class="requirement-note">';
        if (!empty($requirement['notes'])) {
            echo nl2br(htmlspecialchars((string) $requirement['notes']));
        } else {
            echo '&mdash;';
        }
        echo '</span></td>';

        if ($showActions) {
            echo '<td class="col-actions" data-label="Action"><button type="button" '
                . 'class="btn-outline requirement-mark-btn" '
                . 'data-requirement-id="' . (int) $requirement['requirement_id'] . '" '
                . 'data-requirement-type="' . htmlspecialchars((string) $requirement['requirement_type']) . '" '
                . 'data-requirement-status="' . htmlspecialchars($status) . '" '
                . 'data-requirement-note="' . htmlspecialchars((string) ($requirement['notes'] ?? '')) . '">'
                . '<i class="fa-solid fa-pen"></i> '
                . ($requirement['stage'] === 'Pre-employment' ? 'Mark Cleared' : 'Update')
                . '</button></td>';
        }

        echo '</tr>';
    }

    echo '</tbody></table></div></section>';
}
?>

<?php require BASE_PATH . '/resources/views/includes/header.php'; ?>
<?php require BASE_PATH . '/resources/views/includes/sidebar.php'; ?>

<div class="main-content">

    <?php require BASE_PATH . '/resources/views/includes/navbar.php'; ?>

    <div class="applicant-review-page">

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="alert alert-success" role="status" aria-live="polite">
            <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['error'])): ?>
        <div class="alert alert-error" role="alert" aria-live="assertive">
            <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <?php
    $applicantName = trim((string) ($applicant['fullname'] ?? ''));
    $applicantName = $applicantName !== '' ? $applicantName : 'Applicant';
    $nameParts = preg_split('/\s+/u', $applicantName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $nameInitialParts = count($nameParts) > 1
        ? [$nameParts[0], $nameParts[count($nameParts) - 1]]
        : $nameParts;
    $applicantInitials = '';
    foreach ($nameInitialParts as $namePart) {
        if (preg_match('/^\X/u', $namePart, $initialMatch) === 1) {
            $initial = $initialMatch[0];
            $applicantInitials .= function_exists('mb_strtoupper')
                ? mb_strtoupper($initial, 'UTF-8')
                : strtoupper($initial);
        }
    }
    $applicantInitials = $applicantInitials !== '' ? $applicantInitials : 'A';

    $appliedTimestamp = !empty($applicant['applied_at'])
        ? strtotime((string) $applicant['applied_at'])
        : false;
    $appliedDate = $appliedTimestamp !== false
        ? date('F d, Y', $appliedTimestamp)
        : '—';
    $applicantPosition = trim((string) ($applicant['position'] ?? ''));
    $applicantEmail = trim((string) ($applicant['email'] ?? ''));
    $applicantPhone = trim((string) ($applicant['phone'] ?? ''));
    $aiScoreValue = $applicant['ai_score'] ?? null;
    $hasAiScore = $aiScoreValue !== null && trim((string) $aiScoreValue) !== '';
    $summaryAiScore = $hasAiScore
        ? max(0, min(100, (float) $aiScoreValue))
        : null;
    $summaryAiScoreClass = $hasAiScore
        ? 'tier-' . getMatchClass((int) round($summaryAiScore))
        : 'tier-empty';
    $summaryRecommendation = trim((string) ($applicant['recommendation'] ?? ''));
    $summaryRecommendationClass = match ($summaryRecommendation) {
        'Highly Recommended', 'Recommended' => 'rec-high',
        'Consider' => 'rec-mid',
        'Not Recommended' => 'rec-low',
        default => 'rec-review',
    };
    if (!$hasAiScore) {
        $summaryRecommendation = 'Not screened yet';
        $summaryRecommendationClass = 'rec-review';
    } elseif ($summaryRecommendation === '') {
        $summaryRecommendation = 'No recommendation';
    }
    ?>

    <section class="applicant-summary" aria-labelledby="applicant-summary-name">
        <div class="applicant-summary__identity">
            <div class="applicant-summary__avatar" aria-hidden="true">
                <?= htmlspecialchars($applicantInitials) ?>
            </div>
            <div class="applicant-summary__primary">
                <p class="applicant-summary__eyebrow">Applicant review</p>
                <div class="applicant-summary__title-row">
                    <h1 id="applicant-summary-name"><?= htmlspecialchars($applicantName) ?></h1>
                    <span
                        class="applicant-summary__score-ring <?= htmlspecialchars($summaryAiScoreClass) ?>"
                        style="--score: <?= $hasAiScore ? number_format($summaryAiScore, 2, '.', '') : '0' ?>"
                        role="img"
                        aria-label="<?= $hasAiScore
                            ? 'AI match score ' . number_format($summaryAiScore, 2) . ' percent'
                            : 'AI screening not completed' ?>"
                    >
                        <span><?= $hasAiScore ? number_format($summaryAiScore, 0) . '%' : '—' ?></span>
                    </span>
                    <span class="rec-badge <?= htmlspecialchars($summaryRecommendationClass) ?>">
                        <?= htmlspecialchars($summaryRecommendation) ?>
                    </span>
                </div>
                <p class="applicant-summary__position">
                    <i class="fa-solid fa-briefcase" aria-hidden="true"></i>
                    <?= htmlspecialchars($applicantPosition !== '' ? $applicantPosition : 'Position not specified') ?>
                </p>
            </div>
            <span class="badge <?= htmlspecialchars($currentStatusMeta['class']) ?>">
                <i class="fa-solid <?= htmlspecialchars($statusIcons[$applicant['application_status']] ?? 'fa-circle-question') ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($currentStatusMeta['label']) ?>
            </span>
        </div>

        <dl class="applicant-summary__facts">
            <div class="applicant-summary__fact">
                <dt><i class="fa-regular fa-calendar" aria-hidden="true"></i> Applied</dt>
                <dd><?= htmlspecialchars($appliedDate) ?></dd>
            </div>
            <div class="applicant-summary__fact">
                <dt><i class="fa-regular fa-envelope" aria-hidden="true"></i> Email</dt>
                <dd>
                    <?php if ($applicantEmail !== ''): ?>
                        <a href="mailto:<?= htmlspecialchars($applicantEmail) ?>"><?= htmlspecialchars($applicantEmail) ?></a>
                    <?php else: ?>
                        Not provided
                    <?php endif; ?>
                </dd>
            </div>
            <div class="applicant-summary__fact">
                <dt><i class="fa-solid fa-phone" aria-hidden="true"></i> Phone</dt>
                <dd>
                    <?php if ($applicantPhone !== ''): ?>
                        <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $applicantPhone)) ?>"><?= htmlspecialchars($applicantPhone) ?></a>
                    <?php else: ?>
                        Not provided
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
    </section>

    <?php
    /*
     * Pipeline tracker: the five hiring phases, with the applicant's
     * current phase highlighted and the earlier ones checked.
     */
    $pipelineSteps = [
        1 => ['label' => 'Application Review',  'icon' => 'fa-file-lines'],
        2 => ['label' => 'Interview',           'icon' => 'fa-calendar-days'],
        3 => ['label' => 'Selection',           'icon' => 'fa-clipboard-check'],
        4 => ['label' => 'Offer',               'icon' => 'fa-file-signature'],
        5 => ['label' => 'Hiring Confirmation', 'icon' => 'fa-user-check'],
    ];

    $statusStep = [
        'Submitted'    => 1,
        'Under Review' => 1,
        'Interview'    => 2,
        'Selection'    => 3,
        'Offer'        => 4,
        'Hired'        => 5,
        'Rejected'     => 1,
        'Withdrawn'    => 1,
    ];

    $currentStep   = $statusStep[$applicant['application_status']] ?? 1;
    $isRejectedApp = in_array($applicant['application_status'], ['Rejected', 'Withdrawn'], true);
    $phaseStates = [];
    foreach ($pipelineSteps as $stepNumber => $step) {
        $phaseStates[$stepNumber] = $isRejectedApp
            ? ($stepNumber === $currentStep ? 'rejected' : 'dimmed')
            : ($stepNumber < $currentStep || $applicant['application_status'] === 'Hired'
                ? 'completed'
                : ($stepNumber === $currentStep ? 'current' : 'upcoming'));
    }
    $phaseLabels = [
        'completed' => 'Completed',
        'current' => 'In progress',
        'upcoming' => 'Upcoming',
        'dimmed' => 'Not reached',
        'rejected' => $applicant['application_status'],
    ];
    ?>
    <section class="detail-section pipeline-tracker" aria-label="Hiring pipeline progress">
        <ol class="pipeline-steps" role="tablist" aria-label="Recruitment phases">
            <?php foreach ($pipelineSteps as $stepNumber => $step): ?>
                <?php
                $stepState = $phaseStates[$stepNumber];
                ?>
                <li class="pipeline-step <?= $stepState ?>" role="presentation">
                    <button
                        type="button"
                        role="tab"
                        class="pipeline-step-button"
                        id="phase-tab-<?= $stepNumber ?>"
                        data-phase-target="phase-panel-<?= $stepNumber ?>"
                        aria-controls="phase-panel-<?= $stepNumber ?>"
                        aria-selected="<?= $stepNumber === $currentStep ? 'true' : 'false' ?>"
                        tabindex="<?= $stepNumber === $currentStep ? '0' : '-1' ?>"
                    >
                        <span class="pipeline-step-marker">
                            <i class="fa-solid <?= $stepState === 'completed' ? 'fa-check' : $step['icon'] ?>"></i>
                        </span>
                        <span class="pipeline-step-label"><?= htmlspecialchars($step['label']) ?></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="pipeline-scroll-hint"><i class="fa-solid fa-arrows-left-right" aria-hidden="true"></i> Swipe to view all phases</p>
        <?php if ($isRejectedApp): ?>
            <p class="pipeline-rejected-note">This application is <?= strtolower(htmlspecialchars($applicant['application_status'])) ?>.</p>
        <?php endif; ?>
    </section>

    <div class="details-body">

        <section class="pipeline-phase pipeline-phase-1" id="phase-panel-1" role="tabpanel" aria-labelledby="phase-tab-1"<?= $currentStep !== 1 ? ' hidden' : '' ?>>
        <div class="pipeline-phase-heading <?= $phaseStates[1] ?>">
            <span>Phase 1</span>
            <h3>Application Review</h3>
            <p>Applicant details, submitted documents, and AI screening findings.</p>
            <strong class="pipeline-phase-status"><?= htmlspecialchars($phaseLabels[$phaseStates[1]]) ?></strong>
        </div>

        <!-- Applicant Achievements & Credentials -->
        <section class="detail-section credential-section">
            <div class="ai-actions">
                <div class="section-heading-copy">
                    <div class="section-heading-row">
                        <h3>
                            <i class="fa-solid fa-award"></i>
                            Achievements &amp; Credentials
                        </h3>

                        <?php if (!empty($academicDocuments)): ?>
                            <button
                                type="button"
                                class="btn-primary"
                                id="evaluateAcademicDocumentBtn"
                                data-application-id="<?= (int) $applicant['application_id'] ?>"
                            >
                                <i class="fa-solid fa-clipboard-check"></i>
                                Assess All Credentials
                            </button>
                        <?php endif; ?>
                    </div>
                    <p>
                        Every certificate, diploma, and transcript the applicant submitted is
                        assessed together as one set. The values below are combined across all
                        documents, with the file each one came from.
                    </p>
                </div>
            </div>

            <?php if (!empty($academicDocuments)): ?>

                <?php
                /*
                 * Every credential document is assessed together, so the
                 * summary below merges the values from all of them instead
                 * of surfacing a single document.
                 */
                $credentialFileRefs = credentialFileRefs($academicDocuments);
                $assessedDocuments  = credentialAssessedDocuments($academicDocuments);

                $documentCount = count($academicDocuments);
                $assessedCount = count($assessedDocuments);

                $validCount    = 0;
                $confidenceSum = 0.0;

                foreach ($assessedDocuments as $document) {
                    if (!empty($document['document_valid'])) {
                        $validCount++;
                    }

                    $confidenceSum += (float) ($document['confidence_score'] ?? 0);
                }

                $averageConfidence = $assessedCount > 0
                    ? $confidenceSum / $assessedCount
                    : 0.0;

                if ($assessedCount === 0) {
                    $overallClass = 'rec-review';
                    $overallLabel = 'Not Assessed';
                } elseif ($validCount === $assessedCount) {
                    $overallClass = 'rec-high';
                    $overallLabel = 'All Documents Valid';
                } elseif ($validCount > 0) {
                    $overallClass = 'rec-review';
                    $overallLabel = 'Partially Verified';
                } else {
                    $overallClass = 'rec-low';
                    $overallLabel = 'Needs Review';
                }
                ?>

                <div class="credential-list">

                    <?php foreach ($academicDocuments as $document): ?>
                        <?php
                        $reference  = $credentialFileRefs[(int) $document['evaluation_id']] ?? null;
                        $isAssessed = strtolower(trim((string) ($document['evaluation_status'] ?? ''))) === 'evaluated';
                        ?>

                        <div class="resume-row document-file-row">

                            <div class="resume-file">
                                <i class="fa-solid fa-certificate"></i>

                                <div>
                                    <span class="document-file-name">
                                        <?= htmlspecialchars(
                                            $document['original_file_name']
                                            ?? basename($document['file_name'] ?? 'Document')
                                        ) ?>
                                    </span>

                                    <?php if ($reference): ?>
                                        <span class="credential-file-index">File <?= (int) $reference['number'] ?></span>
                                    <?php endif; ?>

                                    <?php if (!empty($document['is_primary'])): ?>
                                        <span class="rec-badge">Primary</span>
                                    <?php endif; ?>

                                    <span class="rec-badge <?= $isAssessed ? 'rec-high' : 'rec-review' ?>">
                                        <?= $isAssessed ? 'Assessed' : 'Not Assessed' ?>
                                    </span>
                                </div>
                            </div>

                            <div class="resume-actions">
                                <a
                                    href="?page=download-academic-document&id=<?= (int) $applicant['application_id'] ?>&document_id=<?= (int) $document['evaluation_id'] ?>"
                                    target="_blank"
                                    class="btn-outline"
                                >
                                    <i class="fa-solid fa-eye"></i>
                                    View Document
                                </a>

                                <a
                                    href="?page=download-academic-document&id=<?= (int) $applicant['application_id'] ?>&document_id=<?= (int) $document['evaluation_id'] ?>&download=1"
                                    class="btn-outline"
                                >
                                    <i class="fa-solid fa-download"></i>
                                    Download
                                </a>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <?php if ($assessedCount > 0): ?>

                    <div class="credential-combined">
                        <div class="ai-score-row">
                            <div
                                class="ai-score-circle"
                                style="--score: <?= number_format($averageConfidence, 2, '.', '') ?>;"
                            >
                                <span><?= number_format($averageConfidence, 2) ?>%</span>
                            </div>

                            <div class="ai-recommendation">
                                <span class="info-label">
                                    Combined Credential Status
                                </span>

                                <span class="rec-badge <?= $overallClass ?>">
                                    <?= htmlspecialchars($overallLabel) ?>
                                </span>

                                <span class="credential-meta-note">
                                    Combined from <?= $assessedCount ?>
                                    of <?= $documentCount ?> document(s)
                                </span>
                            </div>
                        </div>

                        <div class="info-grid">
                            <?php
                            $combinedFields = credentialCombinedFields(
                                $assessedDocuments,
                                $credentialFileRefs
                            );

                            foreach ($combinedFields as $label => $entries) {
                                combinedField(
                                    $label,
                                    $entries,
                                    $label === 'Assessment Summary'
                                );
                            }
                            ?>
                        </div>
                    </div>

                <?php else: ?>

                    <p class="file-note">
                        None of the submitted documents have been assessed yet.
                        Use <strong>Assess All Credentials</strong> to evaluate them together.
                    </p>

                <?php endif; ?>

                <?php if ($assessedCount > 0 && $assessedCount < $documentCount): ?>

                    <p class="file-note">
                        <?= $documentCount - $assessedCount ?> document(s) have not been assessed yet
                        and are not included in the combined values above.
                    </p>

                <?php endif; ?>

            <?php else: ?>

                <p class="file-note">
                    No credential documents were submitted with this application.
                </p>

            <?php endif; ?>
        </section>

        <!-- AI Screening -->
        <section class="detail-section">
            <div class="ai-actions">
                <div class="section-heading-copy">
                    <div class="section-heading-row">
                        <h3><i class="fa-solid fa-robot"></i> AI Screening Results</h3>
                        <button type="button" class="btn-primary" id="evaluateResumeBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                            <i class="fa-solid fa-robot"></i>
                            <?= !empty($applicant['ai_score']) ? 'Re-run AI Screening' : 'Evaluate Resume' ?>
                        </button>
                    </div>
                    <p>
                        AI screening compares the applicant's resume with the position requirements.
                        Use these results as decision-support information; they do not determine the
                        hiring outcome.
                    </p>
                </div>
            </div>

            <div class="resume-row document-file-row">
                <div class="resume-file">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span class="document-file-name"><?= htmlspecialchars(basename($applicant['resume_file'])) ?></span>
                </div>
                <div class="resume-actions resume-actions-right">
                    <a href="?page=download-resume&id=<?= (int) $applicant['application_id'] ?>" target="_blank" class="btn-outline">
                        <i class="fa-solid fa-eye"></i> View Resume
                    </a>
                    <a href="?page=download-resume&id=<?= (int) $applicant['application_id'] ?>&download=1" class="btn-outline">
                        <i class="fa-solid fa-download"></i> Download
                    </a>
                </div>
            </div>

            <?php
            $score      = (float) ($applicant['ai_score'] ?? 0);
            $skills     = (float) ($applicant['skills_score'] ?? 0);
            $experience = (float) ($applicant['experience_score'] ?? 0);
            $education  = (float) ($applicant['education_score'] ?? 0);
            $keywords   = (float) ($applicant['keyword_score'] ?? 0);

            $strengths = json_decode($applicant['strengths'] ?? '[]', true);
            $concerns  = json_decode($applicant['concerns'] ?? '[]', true);
            $summary   = $applicant['ai_summary'] ?? 'No AI summary available.';

            if (!is_array($strengths)) $strengths = [];
            if (!is_array($concerns))  $concerns  = [];

            $matchRows = [
                'Skills Match'     => $skills,
                'Experience Match' => $experience,
                'Education Match'  => $education,
                'Keyword Match'    => $keywords,
            ];
            ?>

            <div class="ai-screening-results">
                <div class="ai-score-row">
                    <div class="ai-score-circle" style="--score: <?= number_format($score, 2, '.', '') ?>;">
                        <span><?= number_format($score, 2) ?>%</span>
                    </div>
                    <div class="ai-recommendation">
                        <span class="info-label">Recommendation</span>
                        <span class="rec-badge"><?= htmlspecialchars($applicant['recommendation']) ?></span>
                    </div>
                </div>

                <div class="match-bars">
                    <?php foreach ($matchRows as $label => $value): ?>
                        <div class="match-row">
                            <span class="match-label"><?= htmlspecialchars($label) ?></span>
                            <div
                                class="progress-track"
                                role="progressbar"
                                aria-label="<?= htmlspecialchars($label) ?>"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="<?= number_format($value, 2, '.', '') ?>"
                                aria-valuetext="<?= htmlspecialchars($label) ?>: <?= number_format($value, 2) ?>%"
                            >
                                <div class="progress-fill" style="width:<?= number_format($value, 2) ?>%"></div>
                            </div>
                            <span class="match-value"><?= number_format($value, 2) ?>%</span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="ai-analysis-grid">
                    <div class="analysis-card">
                        <h4><i class="fa-solid fa-circle-check"></i> Key Strengths</h4>
                        <ul>
                            <?php foreach ($strengths as $item): ?>
                                <li><?= htmlspecialchars($item) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="analysis-card">
                        <h4><i class="fa-solid fa-triangle-exclamation"></i> Areas for Review</h4>
                        <ul>
                            <?php foreach ($concerns as $item): ?>
                                <li><?= htmlspecialchars($item) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <div class="ai-summary">
                    <span class="info-label">AI Summary</span>
                    <p><?= htmlspecialchars($summary) ?></p>
                </div>
            </div>
        </section>

        <?php if ($isScreeningStage && $isHrOrAdmin): ?>
            <section class="detail-section decision-section">
                <h3><i class="fa-solid fa-gavel"></i> Application Review Decision</h3>
                <p class="file-note">Review the application and screening evidence, then qualify the applicant for interviews or record a decision.</p>
                <div class="decision-bar">
                    <button type="button" class="btn-primary btn-block decision-bar__primary" id="qualifyBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>">
                        <i class="fa-solid fa-user-check"></i> Qualify for Interviews
                    </button>
                    <button type="button" class="btn-outline btn-block decision-bar__reject rejectBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>">
                        <i class="fa-solid fa-user-xmark"></i> Reject / Record Withdrawal
                    </button>
                </div>
            </section>
        <?php endif; ?>

        </section>

        <section class="pipeline-phase pipeline-phase-2" id="phase-panel-2" role="tabpanel" aria-labelledby="phase-tab-2"<?= $currentStep !== 2 ? ' hidden' : '' ?>>
        <div class="pipeline-phase-heading <?= $phaseStates[2] ?>">
            <span>Phase 2</span>
            <h3>Interview &amp; Assessment</h3>
            <p>Scheduled rounds, interviewer assignments, outcomes, and evaluations.</p>
            <strong class="pipeline-phase-status"><?= htmlspecialchars($phaseLabels[$phaseStates[2]]) ?></strong>
        </div>

        <!-- Round information remains visible throughout the application history. -->
            <section class="detail-section">
                <div class="ai-actions">
                    <h3><i class="fa-solid fa-calendar-days"></i> Interview &amp; Assessment Rounds</h3>
                    <?php if ($applicant['application_status'] === 'Interview'): ?>
                        <button type="button" class="btn-primary" id="openScheduleModal">
                            <i class="fa-solid fa-calendar-plus"></i> Schedule Another Round
                        </button>
                    <?php endif; ?>
                </div>
                <?php if (empty($interviews)): ?>
                    <p class="file-note">
                        <?= $isScreeningStage
                            ? 'Interview and assessment rounds will be available after the applicant qualifies.'
                            : 'No interview or assessment rounds have been scheduled.' ?>
                    </p>
                <?php else: ?>
                <div class="round-timeline">
                        <?php foreach ($interviews as $roundNumber => $round): ?>
                            <?php
                            $roundTimestamp = !empty($round['interview_date'])
                                ? strtotime((string) $round['interview_date'])
                                : false;
                            $interviewType = trim((string) ($round['interview_type'] ?? ''));
                            $interviewTypeIcon = match (strtolower($interviewType)) {
                                'phone' => 'fa-phone',
                                'online', 'video', 'virtual' => 'fa-video',
                                'face-to-face', 'in-person', 'in person', 'onsite', 'on-site' => 'fa-building',
                                default => 'fa-clipboard-check',
                            };
                            $interviewerName = trim((string) ($round['interviewer_name'] ?? ''));
                            $interviewerName = $interviewerName !== '' ? $interviewerName : 'Recruitment Team';
                            $resultClass = match ($round['result']) {
                                'Passed' => 'badge-green',
                                'Failed' => 'badge-red',
                                default => 'badge-orange'
                            };
                            ?>
                            <article class="round-timeline__item">
                                <div class="round-timeline__date" aria-label="<?= $roundTimestamp !== false
                                    ? date('F j, Y g:i A', $roundTimestamp)
                                    : 'Interview date not set' ?>">
                                    <span><?= $roundTimestamp !== false ? date('M', $roundTimestamp) : 'TBD' ?></span>
                                    <strong><?= $roundTimestamp !== false ? date('d', $roundTimestamp) : '—' ?></strong>
                                    <small><?= $roundTimestamp !== false ? date('g:i A', $roundTimestamp) : 'Time TBD' ?></small>
                                </div>
                                <div class="round-timeline__content">
                                    <span class="round-timeline__marker" aria-hidden="true">
                                        <i class="fa-solid <?= $interviewTypeIcon ?>"></i>
                                    </span>
                                    <div class="round-timeline__header">
                                        <div class="round-timeline__title">
                                            <span>Round <?= (int) ($roundNumber + 1) ?></span>
                                            <h4><?= htmlspecialchars((string) ($round['round_type'] ?? 'Interview')) ?></h4>
                                        </div>
                                    <span class="badge <?= $resultClass ?>"><?= htmlspecialchars($round['result']) ?></span>
                                    </div>
                                    <p class="round-timeline__interviewer">
                                        <i class="fa-solid fa-user-tie" aria-hidden="true"></i>
                                        <span><?= htmlspecialchars($interviewerName) ?></span>
                                        <span class="round-timeline__type">
                                            <i class="fa-solid <?= $interviewTypeIcon ?>" aria-hidden="true"></i>
                                            <?= htmlspecialchars($interviewType !== '' ? $interviewType : 'Type not specified') ?>
                                        </span>
                                    </p>
                                    <div class="info-grid">
                                    <?php
                                    if (!empty($round['location'])) infoField('Location', (string) $round['location']);
                                    if (!empty($round['latest_recommendation'])) infoField('Latest Recommendation', $round['latest_recommendation']);
                                    if (!empty($round['remarks'])) infoField('Notes', $round['remarks']);
                                    ?>
                                    </div>
                                    <?php if ($applicant['application_status'] === 'Interview' && $round['result'] === 'Pending' && (int) $round['interviewer_id'] === (int) Auth::userId()): ?>
                                        <button type="button" class="btn-primary open-round-evaluation" data-interview-id="<?= (int) $round['interview_id'] ?>">
                                            <i class="fa-solid fa-clipboard-check"></i> Evaluate This Round
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        <!-- Round evaluation history stays visible after the interview phase. -->
            <section class="detail-section">
                <div class="ai-actions">
                    <div class="section-heading-copy">
                        <h3><i class="fa-solid fa-clipboard-list"></i> Round Evaluations</h3>
                        <p>
                            The latest evaluation is marked Current and expanded. Earlier
                            evaluations stay available to expand when you need them.
                        </p>
                    </div>

                </div>

                <?php if ($evaluations === []): ?>
                    <p class="file-note">
                        <?= $isScreeningStage
                            ? 'Evaluations will appear here after interview or assessment rounds are completed.'
                            : 'No round evaluations have been submitted.' ?>
                    </p>
                <?php else: ?>
                    <div class="evaluation-list">
                        <?php foreach ($evaluations as $evaluationIndex => $evaluation): ?>
                            <?php
                            $isCurrentEvaluation = $evaluationIndex === 0;
                            $evaluatorName = trim((string) ($evaluation['evaluator_name'] ?? ''));

                            $recommendationClass = match ($evaluation['recommendation']) {
                                'Recommend'           => 'rec-high',
                                'Further Assessment'  => 'rec-review',
                                'Do Not Recommend'    => 'rec-low',
                                default               => 'rec-review'
                            };
                            $evaluationRatingValues = [];
                            $evaluationRatingTotal = 0;
                            foreach (PipelineService::RATING_CRITERIA as $criterionKey => $criterionLabel) {
                                $ratingValue = max(0, min(5, (int) ($evaluation[$criterionKey] ?? 0)));
                                $evaluationRatingValues[$criterionKey] = $ratingValue;
                                $evaluationRatingTotal += $ratingValue;
                            }
                            $evaluationAverage = $evaluationRatingValues !== []
                                ? $evaluationRatingTotal / count($evaluationRatingValues)
                                : 0;
                            ?>
                            <details class="evaluation-card<?= $isCurrentEvaluation ? ' current' : '' ?>"<?= $isCurrentEvaluation ? ' open' : '' ?>>
                                <summary class="evaluation-head">
                                    <span class="evaluation-head-left">
                                        <span class="evaluation-evaluator">
                                            <?= htmlspecialchars(($evaluation['round_type'] ?? 'Interview') . ' · ' . ($evaluation['interview_type'] ?? '') . ' · ' . date('M j, Y', strtotime($evaluation['interview_date']))) ?>
                                        </span>
                                        <span class="evaluation-evaluator">
                                            <?= htmlspecialchars($evaluatorName !== '' ? $evaluatorName : 'System account') ?>
                                        </span>
                                        <?php if (!empty($evaluation['evaluator_role_code'])): ?>
                                            <span class="badge badge-gray"><?= htmlspecialchars($evaluation['evaluator_role_code']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($isCurrentEvaluation): ?>
                                            <span class="badge badge-blue">Current</span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="evaluation-summary-side">
                                        <span class="evaluation-date">
                                            <?= date('F d, Y g:i A', strtotime((string) $evaluation['created_at'])) ?>
                                        </span>
                                        <i class="fa-solid fa-chevron-down evaluation-toggle-icon" aria-hidden="true"></i>
                                    </span>
                                </summary>

                                <div class="evaluation-card__body">
                                <div class="evaluation-ratings">
                                    <?php foreach (PipelineService::RATING_CRITERIA as $criterionKey => $criterionLabel): ?>
                                        <div class="evaluation-rating">
                                            <?php $ratingValue = $evaluationRatingValues[$criterionKey]; ?>
                                            <span class="evaluation-rating__head">
                                                <span class="match-label"><?= htmlspecialchars($criterionLabel) ?></span>
                                                <span class="evaluation-score"><?= $ratingValue ?>/5</span>
                                            </span>
                                            <span class="evaluation-rating__meter" role="img" aria-label="<?= htmlspecialchars($criterionLabel) ?>: <?= $ratingValue ?> out of 5">
                                                <?php for ($segment = 1; $segment <= 5; $segment++): ?>
                                                    <span class="<?= $segment <= $ratingValue ? 'is-filled' : '' ?>" aria-hidden="true"></span>
                                                <?php endfor; ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="evaluation-average">
                                    <span>Average rating</span>
                                    <strong><?= number_format($evaluationAverage, 1) ?>/5</strong>
                                    <span
                                        class="evaluation-average__meter"
                                        style="--average-score: <?= number_format(($evaluationAverage / 5) * 100, 2, '.', '') ?>%"
                                        role="img"
                                        aria-label="Average rating <?= number_format($evaluationAverage, 1) ?> out of 5"
                                    ></span>
                                </div>

                                <div class="evaluation-rec">
                                    <span class="info-label">Recommendation</span>
                                    <span class="rec-badge <?= $recommendationClass ?>">
                                        <?= htmlspecialchars($evaluation['recommendation']) ?>
                                    </span>
                                </div>

                                <?php if (!empty($evaluation['strengths'])): ?>
                                    <div class="analysis-card">
                                        <h4><i class="fa-solid fa-circle-check"></i> Strengths</h4>
                                        <p><?= nl2br(htmlspecialchars((string) $evaluation['strengths'])) ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($evaluation['weaknesses'])): ?>
                                    <div class="analysis-card">
                                        <h4><i class="fa-solid fa-triangle-exclamation"></i> Weaknesses</h4>
                                        <p><?= nl2br(htmlspecialchars((string) $evaluation['weaknesses'])) ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($evaluation['remarks'])): ?>
                                    <div class="remarks-box">
                                        <span class="info-label">Remarks</span>
                                        <p class="remarks-text"><?= nl2br(htmlspecialchars((string) $evaluation['remarks'])) ?></p>
                                    </div>
                                <?php endif; ?>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        <?php if ($applicant['application_status'] === 'Interview'): ?>
            <section class="detail-section decision-section">
                <h3><i class="fa-solid fa-gavel"></i> Interview &amp; Assessment Decision</h3>
                <?php if ($isHrOrManager): ?>
                    <div class="decision-bar">
                        <div class="decision-action decision-bar__item<?= !$allInterviewRoundsEvaluated ? ' has-disabled-reason' : '' ?>">
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="advanceBtn" data-application-id="<?= (int) $applicant['application_id'] ?>"<?= !$allInterviewRoundsEvaluated ? ' disabled aria-describedby="advanceDisabledReason"' : '' ?>>
                                <i class="fa-solid fa-forward"></i> Advance to Selection
                            </button>
                            <?php if (!$allInterviewRoundsEvaluated): ?>
                                <small class="decision-action__reason" id="advanceDisabledReason">Schedule and evaluate every round first.</small>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn-outline btn-block decision-bar__reject rejectBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>">
                            <i class="fa-solid fa-user-xmark"></i> Reject / Record Withdrawal
                        </button>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        </section>

        <section class="pipeline-phase pipeline-phase-3" id="phase-panel-3" role="tabpanel" aria-labelledby="phase-tab-3"<?= $currentStep !== 3 ? ' hidden' : '' ?>>
        <div class="pipeline-phase-heading <?= $phaseStates[3] ?>">
            <span>Phase 3</span>
            <h3>Final Selection &amp; Verification</h3>
            <p>Finalist credential, reference, and background check records.</p>
            <strong class="pipeline-phase-status"><?= htmlspecialchars($phaseLabels[$phaseStates[3]]) ?></strong>
        </div>

        <?php
            $selectionRequirements = array_values(
                array_filter(
                    $requirements,
                    static fn (array $requirement): bool =>
                        $requirement['stage'] === 'Selection'
                )
            );
            $repeatableSelectionRequirements = array_values(
                array_filter(
                    $selectionRequirements,
                    static fn (array $requirement): bool =>
                        $requirement['status'] !== 'Pending'
                )
            );

            $selectionOutstanding = array_filter(
                $selectionRequirements,
                static fn (array $requirement): bool =>
                    $requirement['status'] !== 'Cleared'
            );

            $allSelectionCleared =
                $selectionRequirements !== []
                && $selectionOutstanding === [];
            ?>
            <section class="detail-section">
                <div class="ai-actions">
                    <div class="section-heading-copy">
                        <h3><i class="fa-solid fa-clipboard-check"></i> Selection</h3>
                        <p>
                            Credential, reference, and background checks. The AI assessment
                            supports HR's review but does not clear a required check. Every
                            check must be cleared before approving for offer.
                        </p>
                    </div>
                </div>

                <?php if ($selectionRequirements === []): ?>
                    <p class="file-note">
                        <?= $currentStep >= 3
                            ? 'No selection requirements were recorded for this application.'
                            : 'Selection checks will appear here after the interview and assessment decision.' ?>
                    </p>
                <?php else: ?>
                    <?php requirementsTable($selectionRequirements, $isHrOrManager && $applicant['application_status'] === 'Selection'); ?>
                <?php endif; ?>
            </section>

            <?php if ($isHrOrManager && $applicant['application_status'] === 'Selection'): ?>
                <section class="detail-section decision-section">
                    <h3><i class="fa-solid fa-gavel"></i> Decision</h3>

                    <div class="decision-bar">
                        <div class="decision-action decision-bar__item<?= !$allSelectionCleared ? ' has-disabled-reason' : '' ?>">
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="approveOfferBtn" data-application-id="<?= (int) $applicant['application_id'] ?>"<?= $allSelectionCleared ? '' : ' disabled aria-describedby="approveOfferDisabledReason"' ?>>
                                <i class="fa-solid fa-file-signature"></i> Approve for Offer
                            </button>
                            <?php if (!$allSelectionCleared): ?>
                                <small class="decision-action__reason" id="approveOfferDisabledReason">Record and clear the required selection checks first.</small>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn-outline btn-block decision-bar__secondary" id="requestVerificationBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                            <i class="fa-solid fa-rotate-left"></i> Additional Verification
                        </button>
                        <button type="button" class="btn-outline btn-block decision-bar__reject rejectBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>">
                            <i class="fa-solid fa-user-xmark"></i> Reject / Record Withdrawal
                        </button>
                    </div>
                </section>
            <?php endif; ?>

        </section>

        <section class="pipeline-phase pipeline-phase-4" id="phase-panel-4" role="tabpanel" aria-labelledby="phase-tab-4"<?= $currentStep !== 4 ? ' hidden' : '' ?>>
        <div class="pipeline-phase-heading <?= $phaseStates[4] ?>">
            <span>Phase 4</span>
            <h3>Job Offer &amp; Pre-employment</h3>
            <p>Offer terms and the pre-employment requirements recorded after acceptance.</p>
            <strong class="pipeline-phase-status"><?= htmlspecialchars($phaseLabels[$phaseStates[4]]) ?></strong>
        </div>

        <!-- Offer information remains visible after the offer phase. -->
            <?php
            $offerStatusClass = [
                'Draft'    => 'badge-gray',
                'Sent'     => 'badge-orange',
                'Accepted' => 'badge-green',
                'Declined' => 'badge-red'
            ];

            $offerExpiryTimestamp = $offer !== null && !empty($offer['offer_expires_on'])
                ? strtotime((string) $offer['offer_expires_on'])
                : false;
            $offerIsExpired =
                $offer !== null
                && $offer['status'] === 'Sent'
                && $offerExpiryTimestamp !== false
                && $offerExpiryTimestamp < strtotime('today');

            $preEmploymentRequirements = array_values(
                array_filter(
                    $requirements,
                    static fn (array $requirement): bool =>
                        $requirement['stage'] === 'Pre-employment'
                )
            );

            $preEmploymentOutstanding = array_filter(
                $preEmploymentRequirements,
                static fn (array $requirement): bool =>
                    $requirement['status'] !== 'Cleared'
            );

            $allPreEmploymentCleared =
                $preEmploymentRequirements !== []
                && $preEmploymentOutstanding === [];
            $preEmploymentRequirementCount = count($preEmploymentRequirements);
            $preEmploymentClearedCount = $preEmploymentRequirementCount - count($preEmploymentOutstanding);
            $preEmploymentClearedPercent = $preEmploymentRequirementCount > 0
                ? (int) round(($preEmploymentClearedCount / $preEmploymentRequirementCount) * 100)
                : 0;
            ?>
            <section class="detail-section">
                <div class="ai-actions">
                    <div class="section-heading-copy">
                        <h3><i class="fa-solid fa-file-signature"></i> Offer</h3>
                        <p>
                            Prepare and send the job offer, then record the candidate's
                            response. Pre-employment checks begin after acceptance and must
                            be cleared before the hire can be confirmed.
                        </p>
                    </div>
                    <?php if ($offer === null): ?>
                        <span class="badge badge-gray">Offer not prepared</span>
                    <?php endif; ?>
                </div>

                <?php if ($offer === null): ?>
                    <p class="file-note">
                        <?php if ($applicant['application_status'] === 'Offer'): ?>
                            No offer has been prepared yet. HR can prepare one during this phase.
                        <?php else: ?>
                            Offer details will appear here when the finalist is approved for an offer.
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <?php
                    $offerStatus = (string) $offer['status'];
                    $draftStepState = $offerStatus === 'Draft' ? 'current' : 'completed';
                    $sentStepState = match ($offerStatus) {
                        'Draft' => 'upcoming',
                        'Sent' => $offerIsExpired ? 'expired' : 'current',
                        default => 'completed',
                    };
                    $outcomeStepState = match ($offerStatus) {
                        'Accepted' => 'accepted',
                        'Declined' => 'declined',
                        default => 'upcoming',
                    };
                    $outcomeStepLabel = match ($offerStatus) {
                        'Accepted' => 'Accepted',
                        'Declined' => 'Declined',
                        default => 'Accepted / Declined',
                    };
                    ?>
                    <div class="offer-card">
                        <?php if ($offerIsExpired): ?>
                            <div class="offer-expired-banner" role="alert" aria-live="assertive">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <div>
                                    <strong>Offer expired</strong>
                                    <span>
                                        This offer expired on <?= date('F d, Y', $offerExpiryTimestamp) ?>.
                                        Revise and resend it with a new expiry date if it is still open.
                                    </span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="offer-summary__header">
                            <div class="offer-salary">
                                <span>Offered salary</span>
                                <strong>PHP <?= number_format((float) $offer['offered_salary'], 2) ?></strong>
                            </div>
                            <span class="badge <?= $offerStatusClass[$offerStatus] ?? 'badge-gray' ?>">
                                Offer <?= htmlspecialchars($offerStatus) ?>
                            </span>
                        </div>

                        <ol class="offer-stepper" aria-label="Offer progression">
                            <li class="offer-step is-<?= $draftStepState ?>"<?= $draftStepState === 'current' ? ' aria-current="step"' : '' ?>>
                                <span class="offer-step__marker"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
                                <span class="offer-step__label">Draft</span>
                            </li>
                            <li class="offer-step is-<?= $sentStepState ?>"<?= in_array($sentStepState, ['current', 'expired'], true) ? ' aria-current="step"' : '' ?>>
                                <span class="offer-step__marker"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></span>
                                <span class="offer-step__label">Sent</span>
                            </li>
                            <li class="offer-step is-<?= $outcomeStepState ?>"<?= in_array($outcomeStepState, ['accepted', 'declined'], true) ? ' aria-current="step"' : '' ?>>
                                <span class="offer-step__marker">
                                    <i class="fa-solid <?= $outcomeStepState === 'accepted'
                                        ? 'fa-circle-check'
                                        : ($outcomeStepState === 'declined' ? 'fa-circle-xmark' : 'fa-envelope-open-text') ?>" aria-hidden="true"></i>
                                </span>
                                <span class="offer-step__label"><?= htmlspecialchars($outcomeStepLabel) ?></span>
                            </li>
                        </ol>

                        <div class="info-grid">
                            <?php
                            infoField('Offered Position', (string) $offer['offered_position']);
                            infoField('Employment Type', (string) $offer['employment_type']);
                            infoField(
                                'Proposed Start Date',
                                date('F d, Y', strtotime((string) $offer['start_date']))
                            );
                            if (!empty($offer['offer_expires_on'])) {
                                infoField(
                                    'Offer Expires On',
                                    $offerExpiryTimestamp !== false
                                        ? date('F d, Y', $offerExpiryTimestamp)
                                        : 'Date unavailable'
                                );
                            }
                            infoField(
                                'Sent',
                                !empty($offer['sent_at'])
                                    ? date('F d, Y g:i A', strtotime((string) $offer['sent_at']))
                                    : 'Not sent yet'
                            );
                            if (!empty($offer['responded_at'])) {
                                infoField(
                                    'Responded',
                                    date('F d, Y g:i A', strtotime((string) $offer['responded_at']))
                                );
                            }
                            ?>
                        </div>

                        <?php if (!empty($offer['terms'])): ?>
                            <div class="remarks-box">
                                <span class="info-label">Terms</span>
                                <p class="remarks-text"><?= nl2br(htmlspecialchars((string) $offer['terms'])) ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($offer['response_note']) && $offer['status'] === 'Declined'): ?>
                            <div class="remarks-box">
                                <span class="info-label">Candidate Response Note</span>
                                <p class="remarks-text"><?= nl2br(htmlspecialchars((string) $offer['response_note'])) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Pre-employment requirements remain visible after acceptance. -->
            <?php if ($preEmploymentRequirements !== []): ?>
                <section class="detail-section">
                    <div class="ai-actions">
                        <div class="section-heading-copy">
                            <h3><i class="fa-solid fa-clipboard-list"></i> Pre-employment Requirements</h3>
                            <p>
                                Clear the outstanding pre-employment requirements before confirming the hire.
                            </p>
                        </div>
                    </div>
                    <?php requirementsTable(
                        $preEmploymentRequirements,
                        $isHrOrAdmin
                            && $applicant['application_status'] === 'Offer'
                            && $offer !== null
                            && $offer['status'] === 'Accepted'
                    ); ?>
                </section>
            <?php else: ?>
                <section class="detail-section">
                    <h3><i class="fa-solid fa-clipboard-list"></i> Pre-employment Requirements</h3>
                    <p class="file-note">
                        <?= $offer !== null && $offer['status'] === 'Accepted'
                            ? 'No pre-employment requirements were recorded for this application.'
                            : 'Pre-employment requirements will be recorded after the candidate accepts an offer.' ?>
                    </p>
                </section>
            <?php endif; ?>

            <?php if ($isHrOrAdmin && $applicant['application_status'] === 'Offer'): ?>
                <section class="detail-section decision-section">
                    <h3><i class="fa-solid fa-gavel"></i> Decision</h3>

                    <?php if (!$allPreEmploymentCleared): ?>
                        <p class="file-note">
                            Every pre-employment requirement must be cleared before the hire
                            can be confirmed.
                        </p>
                    <?php endif; ?>

                    <div class="decision-bar">
                        <?php if ($offer === null || $offer['status'] === 'Draft'): ?>
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="sendOfferBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                                <i class="fa-solid fa-paper-plane"></i> Send Offer
                            </button>
                        <?php endif; ?>

                        <?php if ($offer !== null && $offer['status'] === 'Sent'): ?>
                            <button type="button" class="btn-outline btn-block decision-bar__secondary" id="reviseOfferBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                                <i class="fa-solid fa-pen"></i> Revise &amp; Resend Offer
                            </button>
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="recordAcceptBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                                <i class="fa-solid fa-check"></i> Record Acceptance
                            </button>
                            <button type="button" class="btn-outline btn-block decision-bar__secondary" id="recordDeclineBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">
                                <i class="fa-solid fa-xmark"></i> Record Decline
                            </button>
                        <?php endif; ?>

                        <?php if ($offer !== null && $offer['status'] === 'Accepted' && $allPreEmploymentCleared): ?>
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="proceedToHiringBtn">
                                <i class="fa-solid fa-arrow-right"></i> Proceed
                            </button>
                        <?php endif; ?>

                        <button type="button" class="btn-outline btn-block decision-bar__reject rejectBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>">
                            <i class="fa-solid fa-user-xmark"></i> Reject / Record Withdrawal
                        </button>

                    </div>
                </section>
            <?php endif; ?>

        </section>

        <section class="pipeline-phase pipeline-phase-5" id="phase-panel-5" role="tabpanel" aria-labelledby="phase-tab-5"<?= $currentStep !== 5 ? ' hidden' : '' ?>>
        <div class="pipeline-phase-heading <?= $phaseStates[5] ?>">
            <span>Phase 5</span>
            <h3>Hiring Confirmation</h3>
            <p>Final hire decision and the start date recorded for the employee.</p>
            <strong class="pipeline-phase-status"><?= htmlspecialchars($phaseLabels[$phaseStates[5]]) ?></strong>
        </div>

        <section class="detail-section">
            <h3><i class="fa-solid fa-user-check"></i> Hire Status</h3>
            <?php if ($applicant['application_status'] === 'Hired'): ?>
                <div class="info-grid">
                    <?php
                    infoField('Status', 'Hired');
                    if (!empty($offer['start_date'])) {
                        infoField('Hire Date', date('F d, Y', strtotime((string) $offer['start_date'])));
                    }
                    ?>
                </div>
                <p class="file-note">The hire is confirmed. Employee account and onboarding information are available in their HR records.</p>
            <?php elseif ($applicant['application_status'] === 'Offer' && $offer !== null && $offer['status'] === 'Accepted'): ?>
                <section class="hire-checklist-summary" aria-label="Pre-confirmation checklist">
                    <div class="hire-checklist-summary__header">
                        <div>
                            <h4><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Pre-confirmation checklist</h4>
                            <p>
                                <?= $preEmploymentRequirementCount > 0
                                    ? $preEmploymentClearedCount . ' of ' . $preEmploymentRequirementCount . ' checks cleared'
                                    : 'No pre-employment checks recorded' ?>
                            </p>
                        </div>
                        <span class="badge <?= $allPreEmploymentCleared ? 'badge-green' : 'badge-orange' ?>">
                            <?= $allPreEmploymentCleared ? 'Ready' : 'Incomplete' ?>
                        </span>
                    </div>

                    <?php if ($preEmploymentRequirementCount > 0): ?>
                        <div
                            class="hire-checklist-summary__track"
                            role="progressbar"
                            aria-label="Pre-employment checks cleared"
                            aria-valuemin="0"
                            aria-valuemax="<?= $preEmploymentRequirementCount ?>"
                            aria-valuenow="<?= $preEmploymentClearedCount ?>"
                            aria-valuetext="<?= $preEmploymentClearedCount ?> of <?= $preEmploymentRequirementCount ?> checks cleared"
                        >
                            <span style="width: <?= $preEmploymentClearedPercent ?>%"></span>
                        </div>
                        <ul class="hire-checklist-summary__list">
                            <?php foreach ($preEmploymentRequirements as $requirement): ?>
                                <?php
                                $checkStatus = (string) ($requirement['status'] ?? 'Pending');
                                [$checkIcon, $checkBadge] = match ($checkStatus) {
                                    'Cleared' => ['fa-circle-check', 'badge-green'],
                                    'Failed' => ['fa-circle-xmark', 'badge-red'],
                                    default => ['fa-clock', 'badge-orange'],
                                };
                                ?>
                                <li>
                                    <span class="hire-checklist-summary__name">
                                        <i class="fa-solid <?= $checkIcon ?>" aria-hidden="true"></i>
                                        <?= htmlspecialchars((string) $requirement['requirement_type']) ?>
                                    </span>
                                    <span class="badge <?= $checkBadge ?>">
                                        <i class="fa-solid <?= $checkIcon ?>" aria-hidden="true"></i>
                                        <?= htmlspecialchars($checkStatus) ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="hire-checklist-summary__empty">
                            Add the required pre-employment checks before confirming the hire.
                        </p>
                    <?php endif; ?>
                </section>
                <p class="file-note">
                    <?= $allPreEmploymentCleared
                        ? 'The accepted offer and required pre-employment checks are complete. The hire can now be confirmed.'
                        : 'Confirm the hire after every required pre-employment check is cleared.' ?>
                </p>
                <?php if ($isHrOrAdmin): ?>
                    <div class="decision-bar">
                        <div class="decision-action decision-bar__item<?= !$allPreEmploymentCleared ? ' has-disabled-reason' : '' ?>">
                            <button type="button" class="btn-primary btn-block decision-bar__primary" id="hireBtn" data-application-id="<?= (int) $applicant['application_id'] ?>" data-applicant-id="<?= (int) $applicant['applicant_id'] ?>"<?= $allPreEmploymentCleared ? '' : ' disabled aria-describedby="hireDisabledReason"' ?>>
                                <i class="fa-solid fa-user-check"></i> Confirm Hire
                            </button>
                            <?php if (!$allPreEmploymentCleared): ?>
                                <small class="decision-action__reason" id="hireDisabledReason">Add and clear the required pre-employment checks first.</small>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php elseif (in_array($applicant['application_status'], ['Rejected', 'Withdrawn'], true)): ?>
                <p class="file-note">Hiring confirmation is not applicable because this application is <?= strtolower(htmlspecialchars($applicant['application_status'])) ?>.</p>
            <?php else: ?>
                <p class="file-note">Hiring confirmation will be available after an offer is accepted and pre-employment requirements are complete.</p>
            <?php endif; ?>
        </section>

        </section>

    </div>

    </div>

    <!-- Schedule Interview Modal -->
    <div class="modal-overlay" id="scheduleModal" aria-hidden="true">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="scheduleModalTitle">
            <div class="modal-header">
                <h3 id="scheduleModalTitle"><i class="fa-solid fa-calendar-days"></i> Schedule Interview or Assessment Round</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="scheduleModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form id="scheduleForm" class="modal-body" method="POST" action="?page=scheduleInterview">
                <input type="hidden" name="application_id" value="<?= $applicant['application_id']; ?>">
                <input type="hidden" name="applicant_id" value="<?= $applicant['applicant_id']; ?>">

                <label>Interviewer
                    <select name="interviewer_id" id="scheduleManager" required>
                        <option value="" hidden>Select Interviewer</option>
                        <?php if (empty($managers)): ?>
                            <option disabled>No Staff Available</option>
                        <?php else: ?>
                            <?php foreach ($managers as $manager): ?>
                        <option value="<?= (int) $manager['user_id']; ?>">
                                    <?= htmlspecialchars($manager['fullname'] ?? ''); ?> (<?= htmlspecialchars($manager['role_name'] ?? ''); ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </label>

                <label>Round Type
                    <select name="round_type" required>
                        <option value="Interview">Interview</option>
                        <option value="Assessment">Assessment</option>
                    </select>
                </label>

                <label>Interview Type
                    <select name="interview_type" id="scheduleType" required>
                        <option value="" hidden>Select Type</option>
                        <?php foreach (['Phone', 'Online', 'Face-to-Face'] as $type): ?>
                            <option value="<?= $type ?>">
                                <?= $type ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div class="form-row">
                    <label>Interview Date
                        <input type="date" name="interview_date" id="scheduleDate" min="<?= date('Y-m-d') ?>"
                               required>
                    </label>
                    <label>Interview Time
                        <input type="time" name="interview_time" id="scheduleTime"
                               required>
                    </label>
                </div>

                <label>Location
                    <input type="text" name="location" minlength="3" maxlength="64" id="scheduleLocation"
                           placeholder="e.g. HR Conference Room, Google Meet link" required>
                </label>

                <label>Notes
                    <textarea name="notes" minlength="3" maxlength="500" id="scheduleNotes" rows="3"
                              placeholder="Additional notes for the interview"></textarea>
                </label>

                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="scheduleModal">Cancel</button>
                    <button type="submit" class="btn-primary">Schedule Round</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Hire Confirmation Modal -->
    <div class="modal-overlay" id="hireModal" aria-hidden="true">
        <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="hireModalTitle">
            <div class="modal-header">
                <h3 id="hireModalTitle"><i class="fa-solid fa-user-check"></i> Confirm Hiring</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="hireModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <p class="confirm-text">
                    You are about to hire <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>. This will:
                </p>
                <ul class="confirm-list">
                    <?php if ($offer !== null && !empty($offer['start_date'])): ?>
                        <li><i class="fa-solid fa-check"></i> Set the employee start date to <strong><?= date('F d, Y', strtotime((string) $offer['start_date'])) ?></strong> (employment begins then)</li>
                    <?php endif; ?>
                    <li><i class="fa-solid fa-check"></i> Change application status to <strong>Hired</strong></li>
                    <li><i class="fa-solid fa-check"></i> Create an employee record</li>
                    <li><i class="fa-solid fa-check"></i> Create an employee system account</li>
                    <li><i class="fa-solid fa-check"></i> Send a hiring email with login credentials</li>
                    <li><i class="fa-solid fa-check"></i> Automatically start New Hire Onboarding</li>
                </ul>
                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="hireModal">Cancel</button>
                    <button type="button" class="btn-success" id="confirmHireBtn">Confirm Hire</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Qualify Confirmation Modal -->
    <div class="modal-overlay" id="qualifyModal" aria-hidden="true">
        <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="qualifyModalTitle">
            <div class="modal-header">
                <h3 id="qualifyModalTitle"><i class="fa-solid fa-user-check"></i> Qualify Applicant</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="qualifyModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <p class="confirm-text">
                    You are about to qualify <strong><?= htmlspecialchars($applicant['fullname']) ?></strong> for the next stage. This will:
                </p>
                <ul class="confirm-list">
                    <li><i class="fa-solid fa-check"></i> Change application status to <strong>Interview</strong></li>
                    <li><i class="fa-solid fa-check"></i> Unlock interview scheduling for this applicant</li>
                </ul>
                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="qualifyModal">Cancel</button>
                    <button type="button" class="btn-success" id="confirmQualifyBtn">Confirm Qualification</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Round Evaluation Modal -->
    <div class="modal-overlay" id="evaluationModal" aria-hidden="true">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="evaluationModalTitle">
            <div class="modal-header">
                <h3 id="evaluationModalTitle"><i class="fa-solid fa-clipboard-list"></i> Round Evaluation</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="evaluationModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form id="evaluationForm" class="modal-body">
                <input type="hidden" name="application_id" value="<?= (int) $applicant['application_id'] ?>">
                <input type="hidden" name="interview_id" id="evaluationInterviewId" value="">

                <p class="confirm-text">
                    One fixed rating form is used for every applicant of a position.
                    Rate all four criteria from 1 to 5.
                </p>

                <div class="form-row">
                    <?php foreach (PipelineService::RATING_CRITERIA as $criterionKey => $criterionLabel): ?>
                        <label><?= htmlspecialchars($criterionLabel) ?>
                            <select name="<?= $criterionKey ?>" required>
                                <option value="" hidden>Select</option>
                                <?php for ($rating = PipelineService::RATING_MIN; $rating <= PipelineService::RATING_MAX; $rating++): ?>
                                    <option value="<?= $rating ?>"><?= $rating ?></option>
                                <?php endfor; ?>
                            </select>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label>Strengths
                    <textarea name="strengths" rows="2" maxlength="2000"
                              placeholder="Key strengths observed during the interview"></textarea>
                </label>

                <label>Weaknesses
                    <textarea name="weaknesses" rows="2" maxlength="2000"
                              placeholder="Areas for improvement"></textarea>
                </label>

                <label>Remarks
                    <textarea name="remarks" rows="2" maxlength="2000"
                              placeholder="Additional remarks for HR"></textarea>
                </label>

                <label>Recommendation
                    <select name="recommendation" required>
                        <option value="" hidden>Select</option>
                        <?php foreach (PipelineService::RECOMMENDATIONS as $recommendationOption): ?>
                            <option value="<?= htmlspecialchars($recommendationOption) ?>">
                                <?= htmlspecialchars($recommendationOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="evaluationModal">Cancel</button>
                    <button type="submit" class="btn-primary">Submit Evaluation</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Advance to Selection Confirmation Modal -->
    <div class="modal-overlay" id="advanceModal" aria-hidden="true">
        <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="advanceModalTitle">
            <div class="modal-header">
                <h3 id="advanceModalTitle"><i class="fa-solid fa-forward"></i> Advance to Selection</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="advanceModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <p class="confirm-text">
                    You are about to move <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>
                    to the selection stage. Every evaluation on file is listed below.
                </p>

                <?php if ($evaluations !== []): ?>
                    <ul class="confirm-list">
                        <?php foreach ($evaluations as $evaluationIndex => $evaluation): ?>
                            <li>
                                <i class="fa-solid fa-clipboard-check"></i>
                                <?= htmlspecialchars(
                                    trim((string) ($evaluation['evaluator_name'] ?? '')) !== ''
                                        ? (string) $evaluation['evaluator_name']
                                        : 'System account'
                                ) ?>
                                &mdash; <strong><?= htmlspecialchars($evaluation['recommendation']) ?></strong>
                                <?= $evaluationIndex === 0 ? '(current)' : '' ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <p class="file-note">
                    Moving to Selection seeds the credential, reference, and background
                    checks for this applicant.
                </p>

                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="advanceModal">Cancel</button>
                    <button type="button" class="btn-success" id="confirmAdvanceBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">Confirm Advance</button>
                </div>
            </div>
        </div>
    </div>

    <?php /* The requirement modal serves both the Selection and Offer stage checklists. */ ?>
    <?php if (in_array($applicant['application_status'], ['Selection', 'Offer'], true)): ?>
        <!-- Mark Requirement Modal -->
        <div class="modal-overlay" id="requirementModal" aria-hidden="true">
            <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="requirementModalTitle">
                <div class="modal-header">
                    <h3><i class="fa-solid fa-clipboard-check"></i> <span id="requirementModalTitle">Mark Requirement</span></h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="requirementModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form id="requirementForm" class="modal-body">
                    <input type="hidden" name="application_id" value="<?= (int) $applicant['application_id'] ?>">
                    <input type="hidden" name="requirement_id" id="requirementIdField" value="">

                    <label>Requirement
                        <input type="text" id="requirementTypeField" value="" disabled>
                    </label>

                    <label>Status
                        <select name="status" id="requirementStatusField" required>
                            <option value="Cleared">Cleared</option>
                            <option value="Failed">Failed</option>
                        </select>
                    </label>

                    <label>Note (optional)
                        <textarea name="note" id="requirementNoteField" rows="2" maxlength="500"
                                  placeholder="Internal verification note for HR records"></textarea>
                    </label>

                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="requirementModal">Cancel</button>
                        <button type="submit" class="btn-primary">Save Requirement</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($applicant['application_status'] === 'Selection'): ?>
        <!-- Approve for Offer Confirmation Modal -->
        <div class="modal-overlay" id="approveModal" aria-hidden="true">
            <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="approveModalTitle">
                <div class="modal-header">
                    <h3 id="approveModalTitle"><i class="fa-solid fa-file-signature"></i> Approve for Offer</h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="approveModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="modal-body">
                    <p class="confirm-text">
                        You are about to approve <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>
                        for a job offer. This will:
                    </p>
                    <ul class="confirm-list">
                        <li><i class="fa-solid fa-check"></i> Move the application to the <strong>Offer</strong> stage</li>
                        <li><i class="fa-solid fa-check"></i> Start pre-employment checks after the candidate accepts</li>
                    </ul>
                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="approveModal">Cancel</button>
                        <button type="button" class="btn-success" id="confirmApproveBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">Confirm Approval</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Request Additional Verification Confirmation Modal -->
        <div class="modal-overlay" id="verifyModal" aria-hidden="true">
            <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="verifyModalTitle">
                <div class="modal-header">
                    <h3 id="verifyModalTitle"><i class="fa-solid fa-rotate-left"></i> Request Additional Verification</h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="verifyModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="modal-body">
                    <p class="confirm-text">
                        Select only the completed checks that need to be repeated for
                        <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>.
                    </p>
                    <?php if ($repeatableSelectionRequirements !== []): ?>
                        <div class="verification-options">
                            <?php foreach ($repeatableSelectionRequirements as $requirement): ?>
                                <label>
                                    <input type="checkbox" name="requirement_ids[]" value="<?= (int) $requirement['requirement_id'] ?>">
                                    <?= htmlspecialchars((string) $requirement['requirement_type']) ?>
                                    (<?= htmlspecialchars((string) $requirement['status']) ?>)
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="verifyModal">Cancel</button>
                        <span class="decision-action--modal">
                            <button type="button" class="btn-primary" id="confirmVerifyBtn" data-application-id="<?= (int) $applicant['application_id'] ?>"<?= $repeatableSelectionRequirements === [] ? ' disabled aria-describedby="verifyDisabledReason"' : '' ?>>Request Verification</button>
                            <?php if ($repeatableSelectionRequirements === []): ?>
                                <small class="decision-action__reason" id="verifyDisabledReason">No completed selection checks are available.</small>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($applicant['application_status'] === 'Offer'): ?>
        <!-- Offer Modal: send or revise & resend -->
        <div class="modal-overlay" id="offerModal" aria-hidden="true">
            <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="offerModalTitle">
                <div class="modal-header">
                    <h3><i class="fa-solid fa-file-signature"></i> <span id="offerModalTitle">Send Offer</span></h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="offerModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form id="offerForm" class="modal-body">
                    <input type="hidden" name="application_id" value="<?= (int) $applicant['application_id'] ?>">

                    <div class="form-row">
                        <label>Offered Position
                            <input type="text" name="offered_position" id="offerPositionField"
                                   maxlength="150" required
                                   value="<?= htmlspecialchars((string) ($offer['offered_position'] ?? $applicant['position'])) ?>">
                        </label>
                        <label>Offered Salary (PHP)
                            <input type="number" name="offered_salary" id="offerSalaryField"
                                   min="0" step="0.01" required
                                   value="<?= $offer !== null ? htmlspecialchars((string) $offer['offered_salary']) : '' ?>">
                        </label>
                    </div>

                    <div class="form-row">
                        <label>Employment Type
                            <select name="employment_type" id="offerEmploymentTypeField" required>
                                <?php
                                $employmentTypes = ['Full-Time', 'Part-Time', 'Contract', 'Internship'];
                                $selectedType = $offer['employment_type'] ?? 'Full-Time';
                                ?>
                                <?php foreach ($employmentTypes as $employmentType): ?>
                                    <option value="<?= $employmentType ?>"<?= $selectedType === $employmentType ? ' selected' : '' ?>>
                                        <?= $employmentType ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Proposed Start Date
                            <input type="date" name="start_date" id="offerStartDateField" required
                                   value="<?= $offer !== null ? htmlspecialchars((string) $offer['start_date']) : '' ?>">
                        </label>
                    </div>

                    <label>Offer Expires On (optional)
                        <input type="date" name="offer_expires_on" id="offerExpiryField"
                               value="<?= htmlspecialchars((string) ($offer['offer_expires_on'] ?? '')) ?>">
                    </label>

                    <label>Terms
                        <textarea name="terms" id="offerTermsField" rows="4" maxlength="5000"
                                  placeholder="Offer terms shared with the candidate"><?= htmlspecialchars((string) ($offer['terms'] ?? '')) ?></textarea>
                    </label>

                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="offerModal">Cancel</button>
                        <button type="submit" class="btn-primary" id="offerSubmitBtn">Send Offer</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Record Acceptance Confirmation Modal -->
        <div class="modal-overlay" id="acceptModal" aria-hidden="true">
            <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="acceptModalTitle">
                <div class="modal-header">
                    <h3 id="acceptModalTitle"><i class="fa-solid fa-check"></i> Record Acceptance</h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="acceptModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="modal-body">
                    <p class="confirm-text">
                        You are about to record that <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>
                        has accepted the offer. The hire can be confirmed once every
                        pre-employment requirement is cleared.
                    </p>
                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="acceptModal">Cancel</button>
                        <button type="button" class="btn-success" id="confirmAcceptBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">Confirm Acceptance</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Record Decline Confirmation Modal -->
        <div class="modal-overlay" id="declineModal" aria-hidden="true">
            <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="declineModalTitle">
                <div class="modal-header">
                    <h3 id="declineModalTitle"><i class="fa-solid fa-xmark"></i> Record Decline</h3>
                    <button type="button" class="close-btn" aria-label="Close dialog" data-close="declineModal"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="modal-body">
                    <p class="confirm-text">
                        You are about to record that <strong><?= htmlspecialchars($applicant['fullname']) ?></strong>
                        declined the offer. This will:
                    </p>
                    <ul class="confirm-list">
                        <li><i class="fa-solid fa-check"></i> Mark the offer as <strong>Declined</strong></li>
                        <li><i class="fa-solid fa-check"></i> Reject the application with the reason <strong>Offer Declined</strong></li>
                        <li><i class="fa-solid fa-check"></i> Send <strong>no email</strong> - the candidate ended the process</li>
                    </ul>
                    <label>Counter-request or note (optional)
                        <textarea name="note" id="declineNoteField" rows="2" maxlength="1000"
                                  placeholder="Any counter-request the candidate mentioned"></textarea>
                    </label>
                    <div class="modal-actions">
                        <button type="button" class="btn-outline" data-close="declineModal">Cancel</button>
                        <button type="button" class="btn-danger" id="confirmDeclineBtn" data-application-id="<?= (int) $applicant['application_id'] ?>">Confirm Decline</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Reject Modal -->
    <div class="modal-overlay" id="rejectModal" aria-hidden="true">
        <div class="modal-box modal-small" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle">
            <div class="modal-header">
                <h3 id="rejectModalTitle"><i class="fa-solid fa-user-xmark"></i> Reject Applicant</h3>
                <button type="button" class="close-btn" aria-label="Close dialog" data-close="rejectModal"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form id="rejectForm" class="modal-body">
                <label>
                    <p>Choose whether to reject this application or record the applicant’s withdrawal.</p>
                </label>
                <label>Reason (optional)
                    <select name="reason_category" id="rejectReason">
                        <option value="">Select a reason (optional)</option>
                        <?php foreach ($rejectionReasons as $reason): ?>
                            <option value="<?= htmlspecialchars($reason) ?>"><?= $reason === 'Withdrew' ? 'Applicant withdrew' : htmlspecialchars($reason) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Note (optional, HR-internal)
                    <textarea name="reason_note" id="rejectNote" rows="2" maxlength="500"
                              placeholder="Internal note kept out of any candidate email"></textarea>
                </label>
                <div class="modal-actions">
                    <button type="button" class="btn-outline" data-close="rejectModal">Cancel</button>
                    <button type="submit" class="btn-danger">Confirm Decision</button>
                </div>
            </form>
        </div>
    </div>

    <?php require BASE_PATH . '/resources/views/includes/footer.php'; ?>
</div>

<?php require BASE_PATH . '/resources/views/includes/scripts.php'; ?>
