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
    | The document requests are managed on the employee onboarding detail
    | page. This alias keeps the dedicated request URL working without
    | duplicating that page.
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
            $employeeTaskPhases = $tasksModel->getEmployeeTaskPhases($employeeId);
            require BASE_PATH . '/resources/views/onboarding/tasks.php';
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
        require BASE_PATH . '/resources/views/onboarding/tasks.php';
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

        $storageRoot = realpath(BASE_PATH . '/storage/uploads/onboarding-tasks');
        $file = realpath(BASE_PATH . '/' . (string) $submission['file_path']);
        if (
            $storageRoot === false
            || $file === false
            || strpos(strtolower($file), strtolower($storageRoot . DIRECTORY_SEPARATOR)) !== 0
            || !is_file($file)
        ) {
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


        /*
         * Get requested/submitted/accepted documents.
         */
        $documents = $model->getDocuments(
            $onboardingId
        );


        /*
         * Get document statistics.
         */
        $documentProgress = $model->getDocumentProgress(
            $onboardingId
        );


        /*
         |--------------------------------------------------------------------------
         | ONBOARDING PROGRESS (NEW 5-PHASE FLOW)
         |--------------------------------------------------------------------------
         |
         | Phase 1: System & Access Setup
         |    - System automatically checks that the employee account and access
         |      are properly created
         |
         | Phase 2: Orientation & Setup
         |    - System checks the employee's orientation/setup information
         |
         | Phase 3: Document Submission
         |    - System automatically checks whether all required documents have
         |      been submitted
         |
         | Phase 4: Document Verification
         |    - HR/Admin verifies the submitted documents
         |
         | Phase 5: Final Onboarding Completion
         |    - System automatically completes onboarding when everything
         |      required is finished
         |
         */

        // Initialize phases if they don't exist
        $model->initializePhases($onboardingId);

        // Get all phases for this onboarding
        $phases = $model->getOnboardingPhases($onboardingId);

        // Auto-update phase statuses based on onboarding data
        // Phase 1: System & Access Setup - Mark as completed if employee record exists
        if ($employee['employee_id']) {
            $model->updatePhaseStatus($onboardingId, 1, 'completed');
        }

        // Phase 2: Orientation & Setup - Mark as in-progress if orientation date is set
        if (!empty($employee['orientation_date'])) {
            $model->updatePhaseStatus($onboardingId, 2, 'completed');
        } elseif ($employee['employee_id']) {
            $model->updatePhaseStatus($onboardingId, 2, 'in-progress');
        }

        // Phase 3: Document Submission - Check if documents are submitted
        if ($documentProgress['total'] > 0 && $documentProgress['submitted'] > 0) {
            $model->updatePhaseStatus($onboardingId, 3, 'in-progress');
        }
        if ($documentProgress['total'] > 0 && $documentProgress['submitted'] >= $documentProgress['total']) {
            $model->updatePhaseStatus($onboardingId, 3, 'completed');
        } elseif ($documentProgress['total'] > 0) {
            // Documents are pending
            $model->updatePhaseStatus($onboardingId, 3, 'in-progress');
        }

        // Phase 4: Document Verification - Check if all documents are approved
        if ($documentProgress['total'] > 0 && $documentProgress['approved'] > 0) {
            $model->updatePhaseStatus($onboardingId, 4, 'in-progress');
        }
        if ($documentProgress['total'] > 0 && $documentProgress['approved'] >= $documentProgress['total']) {
            $model->updatePhaseStatus($onboardingId, 4, 'completed');
        }

        // Phase 5: Final Onboarding Completion - Only complete once all prior phases are done.
        $phaseRows = $model->getOnboardingPhases($onboardingId);
        $allPriorPhasesComplete = true;

        foreach ($phaseRows as $phaseRow) {
            if ((int) $phaseRow['phase_number'] < 5 && strtolower((string) $phaseRow['status']) !== 'completed') {
                $allPriorPhasesComplete = false;
                break;
            }
        }

        if ($employee['onboarding_status'] === 'Completed' && $allPriorPhasesComplete) {
            $model->updatePhaseStatus($onboardingId, 5, 'completed');
        } elseif ($phaseRows) {
            $model->updatePhaseStatus($onboardingId, 5, 'in-progress');
        }

        // Refresh phases after auto-updates
        $phases = $model->getOnboardingPhases($onboardingId);
        $progressSteps = [];
        foreach ($phases as $phase) {
            $phaseStatus = strtolower($phase['status']);
            
            $progressSteps[] = [
                'title' => $phase['phase_name'],
                'description' => $phase['phase_description'],
                'date' => $phase['completed_at'] 
                    ? date('M d, Y', strtotime($phase['completed_at']))
                    : null,
                'status' => $phaseStatus,
                'phase_number' => $phase['phase_number']
            ];
        }

        // Calculate overall progress from phases
        $progress = $model->calculateProgressFromPhases($onboardingId);


        /*
         |--------------------------------------------------------------------------
         | ACTIVITY LOG, COMPLETION STATE, APPLICATION SNAPSHOT
         |--------------------------------------------------------------------------
         */

        $activities = $model->getActivity($onboardingId);

        $canCompleteOnboarding =
            $documentProgress['total'] > 0
            && $documentProgress['approved'] === $documentProgress['total']
            && (new OnboardingTasks())->areRequiredTasksComplete($onboardingId);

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
    | REQUEST DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function requestDocument()
    {
        if (!isset($_SESSION['user_id'])) {

            header("Location: " . url("?page=login"));
            exit;
        }

        $onboardingId = filter_input(
            INPUT_POST,
            'onboarding_id',
            FILTER_VALIDATE_INT
        );

        $documentName = trim(
            $_POST['document_name'] ?? ''
        );

        $description = trim(
            $_POST['description'] ?? ''
        );

        /*
        |--------------------------------------------------------------------------
        | Optional scheduling / categorisation
        |--------------------------------------------------------------------------
        |
        | These feed the employee Assigned Requests page. Every one of them
        | is optional, so the existing "document name + instructions" flow
        | still works exactly as before.
        |
        */

        $requestType = trim(
            $_POST['request_type'] ?? ''
        );

        $actionType = trim(
            $_POST['action_type'] ?? ''
        );

        $priority = trim(
            $_POST['priority'] ?? ''
        );

        $dueDate = trim(
            $_POST['due_date'] ?? ''
        );

        if (!$onboardingId) {

            die('Invalid onboarding record.');
        }

        if ($documentName === '') {

            die('Please enter a document name.');
        }

        if (mb_strlen($documentName) > 150) {

            die('Document name must not exceed 150 characters.');
        }

        if (
            $requestType !== ''
            && !array_key_exists(
                $requestType,
                Onboarding::REQUEST_TYPES
            )
        ) {

            die('Please select a valid request type.');
        }

        if (!in_array($actionType, Onboarding::ACTION_TYPES, true)) {

            $actionType = 'document';
        }

        if (!in_array($priority, Onboarding::PRIORITIES, true)) {

            $priority = 'Normal';
        }

        if ($dueDate !== '') {

            $parsedDate = \DateTime::createFromFormat(
                'Y-m-d',
                $dueDate
            );

            if (
                $parsedDate === false
                || $parsedDate->format('Y-m-d') !== $dueDate
            ) {

                die('Please enter a valid due date.');
            }
        }

        $model = new Onboarding();

        $result = $model->requestDocument(
            (int) $onboardingId,
            $documentName,
            $description,
            $requestType !== '' ? $requestType : null,
            $actionType,
            $priority,
            $dueDate !== '' ? $dueDate : null,
            (int) $_SESSION['user_id'],
            $this->actorName()
        );

        if (!$result['success']) {

            die($result['message']);
        }

        /*
        * Return to the employee onboarding page.
        */
        header(
            "Location: ?page=onboarding-view&employee_id=" .
            $this->getEmployeeIdFromOnboarding(
                (int) $onboardingId
            )
        );

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function updateDocument()
    {
        $this->requireLogin();

        $documentId = filter_input(
            INPUT_POST,
            'document_id',
            FILTER_VALIDATE_INT
        );

        $documentName = trim(
            $_POST['document_name'] ?? ''
        );

        $description = trim(
            $_POST['description'] ?? ''
        );

        $requestType = trim(
            $_POST['request_type'] ?? ''
        );

        $actionType = trim(
            $_POST['action_type'] ?? ''
        );

        $priority = trim(
            $_POST['priority'] ?? ''
        );

        $dueDate = trim(
            $_POST['due_date'] ?? ''
        );

        if (!$documentId) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Invalid document.'
            ]);
            return;
        }

        if ($documentName === '') {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Document name cannot be empty.'
            ]);
            return;
        }

        if (mb_strlen($documentName) > 150) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Document name must not exceed 150 characters.'
            ]);
            return;
        }

        if (mb_strlen($description) > 500) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Instructions must not exceed 500 characters.'
            ]);
            return;
        }

        if (
            $requestType !== ''
            && !array_key_exists(
                $requestType,
                Onboarding::REQUEST_TYPES
            )
        ) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Please select a valid request type.'
            ]);
            return;
        }

        if (!in_array($actionType, Onboarding::ACTION_TYPES, true)) {
            $actionType = 'document';
        }

        if (!in_array($priority, Onboarding::PRIORITIES, true)) {
            $priority = 'Normal';
        }

        if ($dueDate !== '') {
            $parsedDate = \DateTime::createFromFormat(
                'Y-m-d',
                $dueDate
            );

            if (
                $parsedDate === false
                || $parsedDate->format('Y-m-d') !== $dueDate
            ) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Please enter a valid due date.'
                ]);
                return;
            }
        }

        $model = new Onboarding();
        $result = $model->updateDocumentName(
            (int) $documentId,
            $documentName,
            $description,
            $requestType !== '' ? $requestType : null,
            $actionType,
            $priority,
            $dueDate !== '' ? $dueDate : null,
            $this->actorName()
        );

        $this->jsonResponse($result);
    }
    
    public function deleteDocument()
    {
        $this->requireLogin();

        $documentId = filter_input(
            INPUT_POST,
            'document_id',
            FILTER_VALIDATE_INT
        );

        if (!$documentId) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Invalid document.'
            ]);
            return;
        }

        $model = new Onboarding();
        $result = $model->deleteDocument(
            (int) $documentId,
            $this->actorName()
        );

        $this->jsonResponse($result);
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function verifyDocument()
    {
        $this->requireLogin();

        $documentId = filter_input(
            INPUT_POST,
            'document_id',
            FILTER_VALIDATE_INT
        );

        $remarks = trim(
            $_POST['remarks'] ?? ''
        );

        if (!$documentId) {

            $this->jsonResponse([
                'success' => false,
                'message' => 'Invalid document.'
            ]);

            return;
        }

        if (mb_strlen($remarks) > 1000) {

            $this->jsonResponse([
                'success' => false,
                'message' => 'Remarks must not exceed 1000 characters.'
            ]);

            return;
        }

        $model = new Onboarding();

        $result = $model->verifyDocument(
            (int) $documentId,
            $remarks,
            (int) $_SESSION['user_id'],
            $this->actorName()
        );

        $this->jsonResponse($result);
    }

    /*
    |--------------------------------------------------------------------------
    | REJECT DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function rejectDocument()
    {
        $this->requireLogin();

        $documentId = filter_input(
            INPUT_POST,
            'document_id',
            FILTER_VALIDATE_INT
        );

        $remarks = trim(
            $_POST['remarks'] ?? ''
        );

        if (!$documentId) {

            $this->jsonResponse([
                'success' => false,
                'message' => 'Invalid document.'
            ]);

            return;
        }

        /*
        * Rejection remarks are required.
        */
        if ($remarks === '') {

            $this->jsonResponse([
                'success' => false,
                'message' => 'Rejection remarks are required.'
            ]);

            return;
        }

        if (mb_strlen($remarks) > 1000) {

            $this->jsonResponse([
                'success' => false,
                'message' => 'Remarks must not exceed 1000 characters.'
            ]);

            return;
        }

        $model = new Onboarding();

        $result = $model->rejectDocument(
            (int) $documentId,
            $remarks,
            (int) $_SESSION['user_id'],
            $this->actorName()
        );

        $this->jsonResponse($result);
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

    private function getEmployeeIdFromOnboarding(
        int $onboardingId
    ): int {

        $db = \Core\Database::connection();

        $stmt = $db->prepare("
            SELECT employee_id
            FROM employees
            WHERE application_id = (
                SELECT application_id
                FROM onboarding
                WHERE onboarding_id = ?
                LIMIT 1
            )
            LIMIT 1
        ");

        $stmt->execute([
            $onboardingId
        ]);

        return (int) $stmt->fetchColumn();
    }
}
