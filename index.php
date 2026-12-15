<?php

use App\Controllers\AuthController;
use App\Controllers\PasswordResetController;
use App\Controllers\DashboardController;
use App\Controllers\RecruitmentController;
use App\Controllers\ApplicantController;
use App\Controllers\PipelineController;
use App\Controllers\OnboardingController;
use App\Controllers\HumanCapitalController;
use App\Controllers\EmployeeRecordsController;
use App\Controllers\EmployeeRequestsController;
use App\Controllers\AssignedRequestsController;
use App\Controllers\UserManagementController;
use App\Controllers\ProfileController;
use App\Controllers\IntegrationApiController;
use App\Services\ActivityLogger;

/*
|--------------------------------------------------------------------------
| BOOTSTRAP
|--------------------------------------------------------------------------
| index.php lives in the project root (the subdomain document root). The
| bootstrap loads Composer, .env, helpers, PHP settings and the session.
*/

define('BASE_PATH', __DIR__);

require BASE_PATH . '/src/bootstrap.php';

$page = $_GET['page'] ?? 'home';

if (isset($_SESSION['user_id']) && $page !== 'login' && $page !== 'api-v1-employment-events') {
    $activityAction = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
        ? 'Submitted ' . $page . ' action'
        : 'Opened ' . $page . ' page';

    ActivityLogger::log($activityAction, $page);
}


/*
|--------------------------------------------------------------------------
| ROUTING
|--------------------------------------------------------------------------
*/

switch ($page) {

    case 'api-v1-employment-events':

        (new IntegrationApiController())->employmentEvents();

        break;

    case 'home':

        $recruitment = new \App\Models\Recruitment();
        $landingJobs = [];
        $today = strtotime('today');

        foreach ($recruitment->getAllJobs() as $job) {
            $deadline = strtotime((string) ($job['application_deadline'] ?? '') . ' 23:59:59');
            $vacancies = (int) ($job['vacancies'] ?? 0);
            $hired = (int) ($job['hired'] ?? 0);

            if (
                ($job['status'] ?? '') !== 'Open'
                || (int) ($job['applicants'] ?? 0) >= (int) ($job['max_applicants'] ?? 0)
                || $hired >= $vacancies
                || $deadline === false
                || $deadline < $today
            ) {
                continue;
            }

            $landingJobs[] = [
                'id' => $job['posting_id'],
                'title' => $job['title'],
                'department' => $job['department_name'],
                'type' => $job['employment_type'],
                'slots' => $vacancies - $hired,
                'deadline' => $job['application_deadline'],
                'application_token' => $job['application_token'],
                'benefits' => $job['benefits'] ?? '',
            ];
        }

        $landing = ['jobs' => array_slice($landingJobs, 0, 3)];
        require BASE_PATH . '/resources/views/public/landing.php';

        break;

    /*
    |--------------------------------------------------------------------------
    | LOGIN
    |--------------------------------------------------------------------------
    */

    case 'login':

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            (new AuthController())->login();

        } else {

            (new AuthController())->showLogin();

        }

        break;

    case 'reset-password':

        (new PasswordResetController())->show();

        break;


    /*
    |--------------------------------------------------------------------------
    | PASSWORD RESET — self-service
    |--------------------------------------------------------------------------
    |
    | Backs resources/views/reset-password/index.php. Each endpoint answers
    | with JSON (see PasswordResetController).
    |
    */

    case 'reset-send-code':

        (new PasswordResetController())->sendCode();

        break;

    case 'reset-verify-code':

        (new PasswordResetController())->verifyCode();

        break;

    case 'reset-by-username':

        (new PasswordResetController())->resetByUsername();

        break;

    case 'reset-hr-request':

        (new PasswordResetController())->requestHr();

        break;


    /*
    |--------------------------------------------------------------------------
    | OTP VERIFICATION
    |--------------------------------------------------------------------------
    */

    case 'verify-otp':

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            (new AuthController())->verifyOtp();

        } else {

            /*
            * OTP uses the same authentication page.
            * Direct GET requests simply return to the login page.
            */
            (new AuthController())->showVerifyOtp();

        }

        break;


    /*
    |--------------------------------------------------------------------------
    | RESEND OTP
    |--------------------------------------------------------------------------
    */

    case 'resend-otp':

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            (new AuthController())->resendOtp();

        } else {

            header('Content-Type: application/json');

            http_response_code(405);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid request method.'
            ]);

            exit;
        }

        break;

    /*
    |--------------------------------------------------------------------------
    | DASHBOARD
    |--------------------------------------------------------------------------
    */

    case 'dashboard':

        (new DashboardController())->index();

        break;


    case 'dashboard-growth':

        (new DashboardController())->growthData();

        break;

    /*
    |--------------------------------------------------------------------------
    | APPLICANTS
    |--------------------------------------------------------------------------
    */

    case 'applicants':

        (new ApplicantController())->index();

        break;


    case 'apply':
        (new ApplicantController())->apply();
        break;

    case 'submit-application':

        (new ApplicantController())->submitApplication();

        break;

    case 'application-success':

        require BASE_PATH . '/resources/views/public/application-success.php';

        break;

    /*
     * Applicant Privacy Notice. Opened in a new tab from the consent
     * checkbox on the job application form.
     */

    case 'privacy-notice':

        require BASE_PATH . '/resources/views/public/privacy-notice.php';

        break;

    case 'careers':
        $recruitment = new \App\Models\Recruitment();
        $jobs = $recruitment->getAllJobs();

        // Map database columns to the format expected by job-list.php
        $formattedJobs = [];
        foreach ($jobs as $job) {
            if (
                ($job['status'] ?? '') !== 'Open'
                || (int) ($job['applicants'] ?? 0) >= (int) ($job['max_applicants'] ?? 0)
                || (int) ($job['hired'] ?? 0) >= (int) ($job['vacancies'] ?? 0)
            ) {
                continue;
            }

            $formattedJobs[] = [
                'id' => $job['posting_id'],
                'application_token' => $job['application_token'],
                'title' => $job['title'],
                'department' => $job['department_name'],
                'location' => 'Quezon City', // Database doesn't have location in getAllJobs, defaulting to QC
                'employment_type' => $job['employment_type'],
                'vacancies' => $job['vacancies'],
                'applied_count' => $job['applicants'],
                'applicant_limit' => $job['max_applicants'],
                'closing_date' => $job['application_deadline'],
                // Used by the details modal in job-list.php
                'description' => $job['description'] ?? '',
                'requirements' => $job['requirements'] ?? '',
                'benefits' => $job['benefits'] ?? '',
                'position_name' => $job['position_name'] ?? '',
                'role_name' => $job['role_name'] ?? '',
                // Salary range entered by HR; jobSalary() falls back to
                // house defaults when it is empty.
                'salary_range' => $job['salary_range'] ?? null,
            ];
        }

        // Use $jobs variable so the view picks it up
        $jobs = $formattedJobs;

        require BASE_PATH . '/resources/views/public/job-list.php';
        break;

    case 'review':

        (new ApplicantController())->review();

        break;

    case 'download-resume':

        (new ApplicantController())->downloadResume();

        break;

    case 'download-academic-document':

        (new ApplicantController())->downloadAcademicDocument();

        break;

    case 'evaluate-resume':

        (new ApplicantController())->evaluateResume();

        break;

    case 'evaluate-academic-document':

        (new ApplicantController())->evaluateAcademicDocument();

        break;


    case 'scheduleInterview':

        (new ApplicantController())->scheduleInterview();

        break;


    case 'hire-applicant':

        (new ApplicantController())->hire();

        break;

    case 'reject-applicant':

        (new ApplicantController())->reject();

        break;

    case 'qualify-applicant':

        (new ApplicantController())->qualify();

        break;

    case 'submit-interview-evaluation':

        (new PipelineController())->submitEvaluation();

        break;

    case 'advance-to-selection':

        (new PipelineController())->advanceToSelection();

        break;

    case 'update-hiring-requirement':

        (new PipelineController())->updateRequirement();

        break;

    case 'request-additional-verification':

        (new PipelineController())->requestAdditionalVerification();

        break;

    case 'approve-for-offer':

        (new PipelineController())->approveForOffer();

        break;

    case 'send-offer':

        (new PipelineController())->sendOffer();

        break;

    case 'revise-offer':

        (new PipelineController())->reviseOffer();

        break;

    case 'record-offer-response':

        (new PipelineController())->recordOfferResponse();

        break;

    /*
    |--------------------------------------------------------------------------
    | RECRUITMENT
    |--------------------------------------------------------------------------
    */

    case 'recruitment':

        (new RecruitmentController())->recruitment();

        break;

    case 'create':

        (new RecruitmentController())->create();

        break;

    case 'store':

        (new RecruitmentController())->store();

        break;

    case 'close':

        (new RecruitmentController())->close();

        break;

    case 'delete':

        (new RecruitmentController())->delete();

        break;

    case 'update':

        (new RecruitmentController())->update();

        break;

    case 'edit':

        (new RecruitmentController())->edit();

        break;

    /*
    |--------------------------------------------------------------------------
    | RECRUITMENT STATISTICS
    |--------------------------------------------------------------------------
    */

    case 'statistics':

        (new RecruitmentController())->statistics();

        break;

    /*
    |--------------------------------------------------------------------------
    | ONBOARDING
    |--------------------------------------------------------------------------
    */

    case 'onboarding':

        (new OnboardingController())->onboarding();

        break;

    case 'onboarding-task-file':

        (new OnboardingController())->downloadTaskSubmission();

        break;


    case 'onboarding-view':

        (new OnboardingController())->onboardingView();

        break;

    case 'onboarding-requests':

        (new OnboardingController())->onboardingRequests();

        break;

    case 'onboarding-request-document':

        (new OnboardingController())->requestDocument();

        break;

    case 'onboarding-update-document':

        (new OnboardingController())->updateDocument();

        break;

    case 'onboarding-delete-document':

        (new OnboardingController())->deleteDocument();

        break;

    case 'onboarding-verify-document':

        (new OnboardingController())->verifyDocument();

        break;

    case 'onboarding-reject-document':

        (new OnboardingController())->rejectDocument();

        break;

    case 'onboarding-complete':

        (new OnboardingController())->completeOnboarding();

        break;

    /*
    |--------------------------------------------------------------------------
    | HUMAN CAPITAL
    |--------------------------------------------------------------------------
    */

    case 'human-capital':

        (new HumanCapitalController())->index();

        break;

    case 'department-statistics':

        (new HumanCapitalController())->statistics();

        break;

    case 'position-statistics':

        (new HumanCapitalController())->positionStatistics();

        break;

    case 'save-department':

        (new HumanCapitalController())->saveDepartment();

        break;

    case 'delete-department':

        (new HumanCapitalController())->deleteDepartment();

        break;

    case 'create-position':

        (new HumanCapitalController())->createPosition();

        break;

    case 'save-position':

        (new HumanCapitalController())->savePosition();

        break;

    case 'delete-position':

        (new HumanCapitalController())->deletePosition();

        break;

    case 'get-department':

        (new HumanCapitalController())->getDepartment();

        break;

    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE RECORDS
    |--------------------------------------------------------------------------
    */

    case 'employee-records':

        (new EmployeeRecordsController())->employeeRecords();

        break;


    case 'view':

        (new EmployeeRecordsController())->view();

        break;

    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE REQUESTS — HR / ADMIN / MANAGER
    |--------------------------------------------------------------------------
    */

    case 'employee-requests':

        (new EmployeeRequestsController())->employeeRequests();

        break;

    /*
     * Finalize an employee request (status + HR remarks).
     * The page's JavaScript posts here; without it the Save button 404s.
     */

    case 'employee-requests-update':

        (new EmployeeRequestsController())->update();

        break;

    /*
     * Password reset requests ("Contact HR") — HR / Admin only.
     * Marks a request Resolved or reopens it.
     */

    case 'password-reset-request-update':

        (new EmployeeRequestsController())->updatePasswordResetRequest();

        break;

    /*
    |--------------------------------------------------------------------------
    | USER MANAGEMENT
    |--------------------------------------------------------------------------
    */

    case 'user-management':

        (new UserManagementController())->index();

        break;

    case 'edit-user-profile':

        (new UserManagementController())->editProfile();

        break;

    case 'user-management-profile-update':

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            (new UserManagementController())->updateProfile();
        } else {
            http_response_code(405);
            header('Allow: POST');
            echo 'Method not allowed.';
        }

        break;

    case 'user-management-action':

        (new UserManagementController())->action();

        break;

    /*
    |--------------------------------------------------------------------------
    | PROFILE — EVERY SIGNED-IN ROLE
    |--------------------------------------------------------------------------
    */

    case 'profile':

        (new ProfileController())->index();

        break;

    case 'profile-action':

        (new ProfileController())->update();

        break;

    /*
     * First-login password change. AuthController redirects here after a user
     * with `must_change_password = 1` signs in; it opens the profile page on
     * the Account & Security tab.
     */

    case 'change-password':

        (new ProfileController())->changePassword();

        break;

    case 'my-requests-update':

        (new EmployeeRequestsController())->updateMyRequest();

        break;


    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE — MY REQUESTS
    |--------------------------------------------------------------------------
    */

    case 'my-requests':

        (new EmployeeRequestsController())->myRequests();

        break;

    case 'my-requests-create':

        (new EmployeeRequestsController())->createMyRequest();

        break;

    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE — ASSIGNED REQUESTS
    |--------------------------------------------------------------------------
    |
    | Requests / required actions created by HR or Admin and assigned to
    | the signed-in employee. Distinct from My Requests above.
    |
    | Backed by HR's onboarding document requests, so HR creates, verifies
    | and rejects them from the existing Onboarding module — there is no
    | separate HR page for this feature.
    |
    */

    case 'assigned-requests':

        (new AssignedRequestsController())->index();

        break;

    case 'assigned-requests-submit':

        (new AssignedRequestsController())->submit();

        break;

    case 'assigned-requests-download':

        (new AssignedRequestsController())->download();

        break;

    /*
    |--------------------------------------------------------------------------
    | LOGOUT
    |--------------------------------------------------------------------------
    */

    case 'logout':

        (new AuthController())->logout();

        break;

    /*
    |--------------------------------------------------------------------------
    | DEFAULT
    |--------------------------------------------------------------------------
    */

    default:

        http_response_code(404);

        require BASE_PATH . '/resources/views/misc/soon.php';

        break;
}