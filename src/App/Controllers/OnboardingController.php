<?php

namespace App\Controllers;

use App\Models\Onboarding;
use App\Models\OnboardingTasks;
use App\Services\Auth;

class OnboardingController
{
    /*
    |--------------------------------------------------------------------------
    | ONBOARDING SECTIONS
    |--------------------------------------------------------------------------
    */

    public function onboarding()
    {
        $section = $_GET['section'] ?? 'candidates';

        switch ($section) {
            case 'tasks':
                $this->tasks();
                break;

            case 'task-review':
                $this->taskReview();
                break;

            case 'inbox':
                $this->taskReview();
                break;

            case 'new-hires':
                $this->candidates();
                break;

            case 'candidates':
                $this->candidates();
                break;

            default:
                $this->candidates();
                break;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CANDIDATES
    |--------------------------------------------------------------------------
    */

    public function candidates()
    {
        $model = new Onboarding();

        $employees = $model->getAllOnboarding();

        $totalNewHires = $model->countAll();

        $pending = $model->countStatus("Pending");

        $ongoing = $model->countStatus("In Progress");

        $completed = $model->countStatus("Completed");

        $overdue = $model->countStatus("Overdue");


        require BASE_PATH . '/resources/views/onboarding/candidates.php';
    }

    /*
    |--------------------------------------------------------------------------
    | ONBOARDING REQUESTS
    |--------------------------------------------------------------------------
    | This alias keeps the dedicated onboarding URL working without
    | duplicating the employee detail page.
    */

    public function onboardingRequests()
    {
        $this->onboardingView();
    }

    /*
    |--------------------------------------------------------------------------
    | TASKS
    |--------------------------------------------------------------------------
    */

    public function tasks()
    {
        Auth::requireRole(['ADMIN', 'HR', 'MGR', 'EMP']);
        $tasksModel = new OnboardingTasks();
        $role = Auth::role() ?? '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleTaskAction($tasksModel, $role);
        }

        $csrfToken = $this->taskCsrfToken();
        $flash = $_SESSION['onboarding_tasks_flash'] ?? null;
        unset($_SESSION['onboarding_tasks_flash']);

        if ($role === 'EMP') {
            $employeeId = Auth::employeeId();
            if (!$employeeId) {
                http_response_code(403);
                exit('Your account is not connected to an employee record.');
            }
            $employeeTasks = $tasksModel->getEmployeeTasks($employeeId);
            $taskHistoryById = $tasksModel->getEmployeeTaskHistory($employeeId);
            require BASE_PATH . '/resources/views/onboarding/onboarding-checklist.php';
            return;
        }

        $hireProgress = $tasksModel->getHireProgress();
        $selectedEmployeeId = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT) ?: 0;
        $selectedHire = null;
        foreach ($hireProgress as $hire) {
            if ((int) ($hire['employee_id'] ?? 0) === $selectedEmployeeId) {
                $selectedHire = $hire;
                break;
            }
        }
        $selectedHirePhases = $selectedHire
            ? $tasksModel->getPhases((int) $selectedHire['onboarding_id'])
            : [];
        $selectedHireTasks = $selectedHire
            ? $tasksModel->getOnboardingTasks((int) $selectedHire['onboarding_id'])
            : [];
        $taskTypes = [
            'Document Upload', 'Form / Information', 'Acknowledgment', 'Orientation / Event',
            'Training', 'Quiz / Assessment', 'Account Setup', 'HR / Internal Action', 'Evaluation',
        ];

        if ($selectedHire) {
            $templates = $tasksModel->getTemplates();
            $staffUsers = $tasksModel->getAvailableStaff();
            require BASE_PATH . '/resources/views/onboarding/manage-tasks.php';
            return;
        }

        $selectedTemplateId = filter_input(INPUT_GET, 'template_id', FILTER_VALIDATE_INT) ?: 0;
        $selectedTemplate = $selectedTemplateId > 0
            ? $tasksModel->getTemplate($selectedTemplateId)
            : null;
        $overview = $tasksModel->getOverview();
        $taskQueue = $tasksModel->getTaskQueue((int) Auth::userId(), $role);
        $reviewQueue = $tasksModel->getTaskQueue((int) Auth::userId(), $role, 'submitted');
        $templates = $tasksModel->getTemplates();
        $positions = $tasksModel->getPositions();
        $staffUsers = $tasksModel->getAvailableStaff();
        require BASE_PATH . '/resources/views/onboarding/onboarding-checklist.php';
    }

    public function downloadTaskSubmission(): void
    {
        Auth::requireRole(['ADMIN', 'HR', 'MGR', 'EMP']);
        $submissionId = filter_input(INPUT_GET, 'submission_id', FILTER_VALIDATE_INT);
        if (!$submissionId) {
            http_response_code(404);
            exit('Submission not found.');
        }

        $submission = (new OnboardingTasks())->getSubmissionForDownload((int) $submissionId);
        if (!$submission) {
            http_response_code(404);
            exit('Submission not found.');
        }

        $role = Auth::role();
        $authorized = $role === 'ADMIN'
            || ($role === 'EMP' && Auth::employeeId() === (int) $submission['employee_id'])
            || ($role === 'HR' && $submission['verified_by'] === 'HR Staff')
            || ($role === 'MGR' && $submission['verified_by'] === 'Manager'
                && ((int) ($submission['assigned_user_id'] ?? 0) === 0
                    || (int) $submission['assigned_user_id'] === (int) Auth::userId()));
        if (!$authorized) {
            http_response_code(403);
            exit('Access denied.');
        }

        $allowedStorageRoots = [
            realpath(BASE_PATH . '/storage/uploads/onboarding-tasks'),
            realpath(BASE_PATH . '/storage/uploads/assigned-requests'),
        ];
        $file = realpath(BASE_PATH . '/' . (string) $submission['file_path']);
        $isAllowedStorageFile = false;
        if ($file !== false && is_file($file)) {
            foreach ($allowedStorageRoots as $storageRoot) {
                if (
                    $storageRoot !== false
                    && strpos(strtolower($file), strtolower($storageRoot . DIRECTORY_SEPARATOR)) === 0
                ) {
                    $isAllowedStorageFile = true;
                    break;
                }
            }
        }
        if (!$isAllowedStorageFile) {
            http_response_code(404);
            exit('Submission file not found.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
        $filename = preg_replace('/[\r\n"]+/', '', basename((string) $submission['original_filename']));
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($filename ?: 'onboarding-submission'));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($file);
        exit;
    }

    private function handleTaskAction(OnboardingTasks $model, string $role): void
    {
        if (!hash_equals($this->taskCsrfToken(), (string) ($_POST['_token'] ?? ''))) {
            http_response_code(403);
            exit('Invalid form token. Refresh the page and try again.');
        }

        $action = trim((string) ($_POST['action'] ?? ''));
        $userId = (int) Auth::userId();
        $tab = trim((string) ($_POST['tab'] ?? 'progress'));
        $templateId = (int) ($_POST['template_id'] ?? 0);
        $employeeId = (int) ($_POST['employee_id'] ?? 0);

        try {
            switch ($action) {
                case 'create-template':
                    $this->requireTaskManager($role);
                    $templateId = $model->createTemplate(
                        (string) ($_POST['template_name'] ?? ''),
                        (int) ($_POST['position_id'] ?? 0) ?: null,
                        $userId
                    );
                    $tab = 'templates';
                    break;

                case 'deactivate-template':
                    $this->requireTaskManager($role);
                    $model->deactivateTemplate($templateId);
                    $templateId = 0;
                    $tab = 'templates';
                    break;

                case 'add-phase':
                    $this->requireTaskManager($role);
                    $model->addPhase(
                        $templateId,
                        (string) ($_POST['phase_name'] ?? ''),
                        (string) ($_POST['phase_description'] ?? '')
                    );
                    $tab = 'templates';
                    break;

                case 'save-template-phase':
                    $this->requireTaskManager($role);
                    $model->updateTemplatePhase(
                        $templateId,
                        (int) ($_POST['template_phase_id'] ?? 0),
                        (string) ($_POST['phase_name'] ?? ''),
                        (string) ($_POST['phase_description'] ?? '')
                    );
                    $tab = 'templates';
                    break;

                case 'delete-template-phase':
                    $this->requireTaskManager($role);
                    $model->deleteTemplatePhase(
                        $templateId,
                        (int) ($_POST['template_phase_id'] ?? 0)
                    );
                    $tab = 'templates';
                    break;

                case 'save-template-task':
                    $this->requireTaskManager($role);
                    $model->saveTemplateTask($_POST, (int) ($_POST['template_task_id'] ?? 0) ?: null);
                    $tab = 'templates';
                    break;

                case 'delete-template-task':
                    $this->requireTaskManager($role);
                    $model->deleteTemplateTask(
                        (int) ($_POST['template_task_id'] ?? 0),
                        $templateId
                    );
                    $tab = 'templates';
                    break;

                case 'move-template-task':
                    $this->requireTaskManager($role);
                    $model->moveTemplateTask(
                        (int) ($_POST['template_task_id'] ?? 0),
                        $templateId,
                        (string) ($_POST['direction'] ?? '')
                    );
                    $tab = 'templates';
                    break;

                case 'add-task':
                    $this->requireTaskManager($role);
                    $model->addCustomTask(
                        (int) ($_POST['onboarding_id'] ?? 0),
                        $_POST,
                        $userId
                    );
                    $tab = 'progress';
                    break;

                case 'remove-task':
                    $this->requireTaskManager($role);
                    $model->removeTask(
                        (int) ($_POST['task_id'] ?? 0),
                        (int) ($_POST['onboarding_id'] ?? 0)
                    );
                    $tab = 'progress';
                    break;

                case 'edit-task':
                    $this->requireTaskManager($role);
                    $model->updateTaskDetails(
                        (int) ($_POST['task_id'] ?? 0),
                        (int) ($_POST['onboarding_id'] ?? 0),
                        $_POST
                    );
                    $tab = 'progress';
                    break;

                case 'task-action':
                    $model->updateTaskStatus(
                        (int) ($_POST['task_id'] ?? 0),
                        (string) ($_POST['task_action'] ?? ''),
                        $userId,
                        $role,
                        (string) ($_POST['remark'] ?? '')
                    );
                    break;

                case 'unlock-phase':
                    $this->requireTaskManager($role);
                    $model->unlockPhase(
                        (int) ($_POST['onboarding_id'] ?? 0),
                        (int) ($_POST['phase_number'] ?? 0),
                        $userId,
                        (string) ($_POST['reason'] ?? '')
                    );
                    $tab = 'progress';
                    break;

                case 'update-due-date':
                    $this->requireTaskManager($role);
                    $model->updateTaskDueDate(
                        (int) ($_POST['task_id'] ?? 0),
                        (int) ($_POST['onboarding_id'] ?? 0),
                        (string) ($_POST['due_date'] ?? '')
                    );
                    $tab = 'progress';
                    break;

                case 'assign-template':
                    $this->requireTaskManager($role);
                    $model->assignTemplate(
                        (int) ($_POST['onboarding_id'] ?? 0),
                        (int) ($_POST['template_id'] ?? 0)
                    );
                    $tab = 'progress';
                    break;

                case 'submit-task':
                    if ($role !== 'EMP') {
                        throw new \RuntimeException('Only the assigned candidate can submit this task.');
                    }
                    $employeeId = Auth::employeeId();
                    if (!$employeeId) {
                        throw new \RuntimeException('Your account is not connected to an employee record.');
                    }
                    $model->submitTask(
                        (int) ($_POST['task_id'] ?? 0),
                        $employeeId,
                        (string) ($_POST['response_text'] ?? ''),
                        $_FILES['task_file'] ?? null,
                        isset($_POST['acknowledged'])
                    );
                    $tab = 'progress';
                    break;

                case 'start-task':
                    if ($role !== 'EMP' || !Auth::employeeId()) {
                        throw new \RuntimeException('Only the assigned candidate can start this task.');
                    }
                    $model->startTask(
                        (int) ($_POST['task_id'] ?? 0),
                        (int) Auth::employeeId()
                    );
                    $employeeId = (int) Auth::employeeId();
                    $tab = 'progress';
                    break;

                default:
                    throw new \RuntimeException('Unsupported onboarding task action.');
            }
            $_SESSION['onboarding_tasks_flash'] = ['type' => 'success', 'message' => 'Task changes saved.'];
        } catch (\PDOException $e) {
            error_log('Onboarding task database action failed: ' . $e->getMessage());
            $_SESSION['onboarding_tasks_flash'] = [
                'type' => 'error',
                'message' => 'The task action could not be completed because of a database error. Please try again or contact an administrator.'
            ];
        } catch (\RuntimeException $e) {
            $_SESSION['onboarding_tasks_flash'] = ['type' => 'error', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('Onboarding task action failed: ' . $e->getMessage());
            $_SESSION['onboarding_tasks_flash'] = [
                'type' => 'error',
                'message' => 'The task action could not be completed. Please try again or contact an administrator.'
            ];
        }

        $query = '?page=onboarding&section=tasks&tab=' . rawurlencode($tab);
        if ($templateId > 0) {
            $query .= '&template_id=' . $templateId;
        }
        if ($employeeId > 0) {
            $query .= '&employee_id=' . $employeeId;
        }
        header('Location: ' . url($query));
        exit;
    }

    private function requireTaskManager(string $role): void
    {
        if (!in_array($role, ['ADMIN', 'HR'], true)) {
            throw new \RuntimeException('Only HR can manage onboarding templates and task assignments.');
        }
    }

    private function taskCsrfToken(): string
    {
        if (empty($_SESSION['onboarding_tasks_token'])) {
            $_SESSION['onboarding_tasks_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['onboarding_tasks_token'];
    }

    /*
    |--------------------------------------------------------------------------
    | TASK REVIEW
    |--------------------------------------------------------------------------
    */

    public function taskReview()
    {
        Auth::requireRole(['ADMIN', 'HR', 'MGR']);
        $tasksModel = new OnboardingTasks();
        $role = Auth::role() ?? '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($this->taskCsrfToken(), (string) ($_POST['_token'] ?? ''))) {
                http_response_code(403);
                exit('Invalid form token. Refresh the page and try again.');
            }

            try {
                $tasksModel->updateTaskStatus(
                    (int) ($_POST['task_id'] ?? 0),
                    (string) ($_POST['task_action'] ?? ''),
                    (int) Auth::userId(),
                    $role,
                    (string) ($_POST['remark'] ?? '')
                );
                $_SESSION['onboarding_tasks_flash'] = [
                    'type' => 'success',
                    'message' => 'Task review saved.'
                ];
            } catch (\PDOException $e) {
                error_log('Onboarding task review database action failed: ' . $e->getMessage());
                $_SESSION['onboarding_tasks_flash'] = [
                    'type' => 'error',
                    'message' => 'The review could not be saved because of a database error. Please try again.'
                ];
            } catch (\RuntimeException $e) {
                $_SESSION['onboarding_tasks_flash'] = [
                    'type' => 'error',
                    'message' => $e->getMessage()
                ];
            } catch (\Throwable $e) {
                error_log('Onboarding task review action failed: ' . $e->getMessage());
                $_SESSION['onboarding_tasks_flash'] = [
                    'type' => 'error',
                    'message' => 'The task review could not be completed. Please try again.'
                ];
            }

            header('Location: ' . url('?page=onboarding&section=task-review'));
            exit;
        }

        $csrfToken = $this->taskCsrfToken();
        $flash = $_SESSION['onboarding_tasks_flash'] ?? null;
        unset($_SESSION['onboarding_tasks_flash']);
        $reviewQueue = $tasksModel->getTaskQueue((int) Auth::userId(), $role, 'submitted');
        $latestSubmissions = [];
        foreach ($reviewQueue as $task) {
            $submission = $tasksModel->getLatestSubmission((int) $task['task_id']);
            $latestSubmissions[(int) $task['task_id']] = $submission;
        }

        require BASE_PATH . '/resources/views/onboarding/task-review.php';
    }

    /*
    |--------------------------------------------------------------------------
    | ONBOARDING DETAILS
    |--------------------------------------------------------------------------
    */

    public function onboardingView()
    {
        if (!isset($_SESSION['user_id'])) {
            header("Location: " . url("?page=login"));
            exit;
        }


        $model = new Onboarding();


        /*
         * Get employee ID from URL.
         *
         * Example:
         *
         * ?page=onboarding-view&employee_id=5
         */
        $employeeId = filter_input(
            INPUT_GET,
            'employee_id',
            FILTER_VALIDATE_INT
        );


        if (!$employeeId) {
            header("Location: " . url("?page=onboarding"));
            exit;
        }


        /*
         * Get employee + onboarding information.
         */
        $employee = $model->getOnboardingDetails(
            (int) $employeeId
        );


        if (!$employee) {
            header("Location: " . url("?page=onboarding"));
            exit;
        }


        /*
         * Get onboarding ID.
         */
        $onboardingId = (int) $employee['onboarding_id'];


        $taskModel = new OnboardingTasks();
        $onboardingTasks = $taskModel->getOnboardingTasks($onboardingId);
        $onboardingTaskPhases = $taskModel->getPhases($onboardingId);

        $taskChecklistUrl = Auth::role() === 'EMP'
            ? '?page=onboarding&section=tasks'
            : '?page=onboarding&section=tasks&employee_id=' . (int) $employeeId;


        /*
         |--------------------------------------------------------------------------
         | ACTIVITY LOG, COMPLETION STATE, APPLICATION SNAPSHOT
         |--------------------------------------------------------------------------
         */

        $activities = $model->getActivity($onboardingId);

        $canCompleteOnboarding = $taskModel->areRequiredTasksComplete($onboardingId);

        $canManageOnboarding = Auth::hasAnyRole(['ADMIN', 'HR']);
        $showApplicationSummary = $canManageOnboarding;

        $applicationSummary = null;

        if ($showApplicationSummary && !empty($employee['application_id'])) {
            $applicationSummary = $model->getApplicationSummary(
                (int) $employee['application_id']
            );
        }


        /*
         |--------------------------------------------------------------------------
         | VIEW
         |--------------------------------------------------------------------------
         */

        require BASE_PATH . '/resources/views/onboarding/onboarding-view.php';
    }


    /*
    |--------------------------------------------------------------------------
    | COMPLETE ONBOARDING
    |--------------------------------------------------------------------------
    */

    public function completeOnboarding()
    {
        $this->requireLogin();

        if (!Auth::hasAnyRole(['ADMIN', 'HR'])) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Unauthorized.'
            ], 403);
        }

        $onboardingId = filter_input(
            INPUT_POST,
            'onboarding_id',
            FILTER_VALIDATE_INT
        );

        if (!$onboardingId) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Invalid onboarding record.'
            ]);
        }

        $model = new Onboarding();

        $result = $model->completeOnboarding(
            (int) $onboardingId,
            $this->actorName()
        );

        $this->jsonResponse($result);
    }

    /*
    |--------------------------------------------------------------------------
    | AUTH GUARD
    |--------------------------------------------------------------------------
    */

    private function requireLogin(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Unauthorized.'
            ], 401);
        }
    }

    private function actorName(): string
    {
        $actor = trim((string) ($_SESSION['username'] ?? ''));

        return $actor !== '' ? $actor : 'HR';
    }

    /*
    |--------------------------------------------------------------------------
    | JSON RESPONSE
    |--------------------------------------------------------------------------
    */

    private function jsonResponse(
        array $data,
        int $statusCode = 200
    ): void {

        http_response_code($statusCode);

        header(
            'Content-Type: application/json; charset=utf-8'
        );

        echo json_encode($data);

        exit;
    }

}
