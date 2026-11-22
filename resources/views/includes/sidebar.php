<?php

use App\Services\Auth;

$currentPage = $_GET['page'] ?? 'dashboard';
$userRole    = Auth::role();

$isAdmin    = $userRole === 'ADMIN';
$isHR       = $userRole === 'HR';
$isMgr      = $userRole === 'MGR';
$isEmployee = $userRole === 'EMP';
$isStaff    = $isAdmin || $isHR || $isMgr;

// Helper for active navigation state
$activeClass = static fn(string $page): string => $currentPage === $page ? 'active' : '';

// Onboarding submenu state
$isOnboardingPage  = in_array($currentPage, ['onboarding', 'onboarding-view'], true);
$validSections     = ['new-hires', 'tasks', 'document-review', 'setup'];
$onboardingSection = in_array($_GET['section'] ?? '', $validSections, true)
    ? $_GET['section']
    : 'new-hires';
?>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="ramyumSidebar">
    <div class="sidebar-header">
        <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close menu">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <img src="<?= asset('images/logo.png') ?>" alt="RAM-YUM Logo" class="sidebar-logo">

        <div class="sidebar-header-text">
            <h2 class="brand" id="brandTitle">RAM-YUM <span>Store</span></h2>
            <p>Korean &amp; Japanese Store</p>
        </div>
    </div>

    <nav class="sidebar-menu">
        <!-- Dashboard (All Roles) -->
        <a href="?page=dashboard" class="<?= $activeClass('dashboard') ?>">
            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>
        </a>

        <!-- Employee Self-Service -->
        <?php if ($isEmployee): ?>
            <p class="sidebar-title">Self-Service</p>

            <a href="?page=my-requests" class="<?= $activeClass('my-requests') ?>">
                <i class="fa-solid fa-file-circle-plus"></i>
                <span>My Requests</span>
            </a>

            <a href="?page=assigned-requests" class="<?= $activeClass('assigned-requests') ?>">
                <i class="fa-solid fa-clipboard-check"></i>
                <span>Task Approvals</span>
            </a>

            <a href="?page=profile" class="<?= $activeClass('profile') ?>">
                <i class="fa-solid fa-circle-user"></i>
                <span>Profile</span>
            </a>
        <?php endif; ?>

        <!-- Recruitment, Onboarding & Core HR (Admin, HR, Manager) -->
        <?php if ($isStaff): ?>
            <p class="sidebar-title">Recruitment &amp; Onboarding</p>

            <?php if ($isAdmin || $isHR): ?>
                <a href="?page=recruitment" class="<?= $activeClass('recruitment') ?>">
                    <i class="fa-solid fa-briefcase"></i>
                    <span>Job Postings</span>
                </a>
            <?php endif; ?>

            <a href="?page=applicants" class="<?= $activeClass('applicants') ?>">
                <i class="fa-solid fa-file-lines"></i>
                <span>Applicants</span>
            </a>

            <details id="onboardingSubmenu" class="sidebar-submenu" <?= $isOnboardingPage ? 'open' : '' ?>>
                <summary>
                    <i class="fa-solid fa-user-check"></i>
                    <span>Onboarding</span>
                    <i class="fa-solid fa-chevron-right sidebar-submenu-chevron" aria-hidden="true"></i>
                </summary>

                <div class="sidebar-submenu-items">
                    <a
                        href="?page=onboarding&section=new-hires"
                        class="<?= $currentPage === 'onboarding' && $onboardingSection === 'new-hires' ? 'active' : '' ?>"
                    >
                        <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                        <span>New Hires</span>
                    </a>

                    <a
                        href="?page=onboarding&section=tasks"
                        class="<?= $isOnboardingPage && $onboardingSection === 'tasks' ? 'active' : '' ?>"
                    >
                        <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                        <span>Tasks</span>
                    </a>

                    <a
                        href="?page=onboarding&section=document-review"
                        class="<?= $isOnboardingPage && $onboardingSection === 'document-review' ? 'active' : '' ?>"
                    >
                        <i class="fa-solid fa-file-circle-check" aria-hidden="true"></i>
                        <span>Document Review</span>
                    </a>

                    <a
                        href="?page=onboarding&section=setup"
                        class="<?= $isOnboardingPage && $onboardingSection === 'setup' ? 'active' : '' ?>"
                    >
                        <i class="fa-solid fa-gear" aria-hidden="true"></i>
                        <span>Setup</span>
                    </a>
                </div>
            </details>

            <p class="sidebar-title">Employee Management</p>

            <?php if ($isAdmin || $isHR): ?>
                <a href="?page=human-capital" class="<?= $activeClass('human-capital') ?>">
                    <i class="fa-solid fa-id-card"></i>
                    <span>Organization</span>
                </a>
            <?php endif; ?>

            <a href="?page=employee-records" class="<?= $activeClass('employee-records') ?>">
                <i class="fa-solid fa-address-book"></i>
                <span>Employee Records</span>
            </a>

            <a href="?page=employee-requests" class="<?= $activeClass('employee-requests') ?>">
                <i class="fa-solid fa-user"></i>
                <span>Request Management</span>
            </a>
        <?php endif; ?>

        <!-- Administration (Admin Only) -->
        <?php if ($isAdmin): ?>
            <p class="sidebar-title">Administration</p>

            <a href="?page=user-management" class="<?= $activeClass('user-management') ?>">
                <i class="fa-solid fa-users"></i>
                <span>User Accounts</span>
            </a>

            <a href="?page=system-settings" class="<?= $activeClass('system-settings') ?>">
                <i class="fa-solid fa-gear"></i>
                <span>System Settings</span>
            </a>

            <a href="?page=reports" class="<?= $activeClass('reports') ?>">
                <i class="fa-solid fa-chart-column"></i>
                <span>Reports &amp; Analytics</span>
            </a>

            <a href="?page=profile" class="<?= $activeClass('profile') ?>">
                <i class="fa-solid fa-circle-user"></i>
                <span>Profile</span>
            </a>
        <?php endif; ?>

        <!-- Account (HR & Manager) -->
        <?php if ($isHR || $isMgr): ?>
            <p class="sidebar-title">Account</p>

            <a href="?page=profile" class="<?= $activeClass('profile') ?>">
                <i class="fa-solid fa-circle-user"></i>
                <span>Profile</span>
            </a>
        <?php endif; ?>

        <!-- Logout -->
        <a href="?page=logout" class="sidebar-logout <?= $activeClass('logout') ?>">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </nav>
</aside>