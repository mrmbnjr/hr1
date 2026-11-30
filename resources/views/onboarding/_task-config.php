<?php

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
