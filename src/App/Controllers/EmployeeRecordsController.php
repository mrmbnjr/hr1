<?php

namespace App\Controllers;

use App\Models\EmployeeRecords;
use App\Services\Auth;

class EmployeeRecordsController
{
    private EmployeeRecords $employeeRecords;

    public function __construct()
    {
        $this->employeeRecords = new EmployeeRecords();
    }


    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE RECORDS — LIST
    |--------------------------------------------------------------------------
    */

    public function employeeRecords()
    {
        // Get employee records
        $employees = $this->employeeRecords->getAllEmployees();

        // Get departments for the filter
        $departments = $this->employeeRecords->getDepartments();

        // Load employee records list
        require BASE_PATH . '/resources/views/employee-records/index.php';
    }


    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE RECORD — VIEW
    |--------------------------------------------------------------------------
    */

    public function view()
    {
        $employeeId = $_GET['id'] ?? null;

        if (!$employeeId) {
            header("Location: " . url("?page=employee-records"));
            exit;
        }

        // Get selected employee
        $employee = $this->employeeRecords->getEmployeeById($employeeId);
        $activities = $employee
            ? $this->employeeRecords->getEmployeeActivity((int) $employeeId)
            : [];
        $canViewPrivateEmployeeDetails = Auth::hasAnyRole(['ADMIN', 'HR']);
        $emergencyContacts = $employee && $canViewPrivateEmployeeDetails
            ? $this->employeeRecords->getEmployeeEmergencyContacts((int) $employeeId)
            : [];
        $employeeDocuments = $employee && $canViewPrivateEmployeeDetails
            ? $this->employeeRecords->getEmployeeDocuments((int) $employeeId)
            : [];
        $employmentHistory = $employee && $canViewPrivateEmployeeDetails
            ? $this->employeeRecords->getEmploymentHistory((int) $employeeId)
            : [];

        $canManageEmployment = $employee !== null && $canViewPrivateEmployeeDetails;
        $employeeRecordsCsrf = '';
        if ($canManageEmployment) {
            if (empty($_SESSION['employee_records_csrf_token'])) {
                $_SESSION['employee_records_csrf_token'] = bin2hex(random_bytes(32));
            }
            $employeeRecordsCsrf = (string) $_SESSION['employee_records_csrf_token'];
        }

        $flash = $_SESSION['employee_records_flash'] ?? null;
        unset($_SESSION['employee_records_flash']);

        // Load employee record view
        require BASE_PATH . '/resources/views/employee-records/view.php';
    }


    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE RECORD — RECORD EMPLOYMENT STATUS CHANGE / SEPARATION
    |--------------------------------------------------------------------------
    | HR/Admin only. Writes the employee update and employment_history row
    | atomically so the outbound employment-events API publishes the change.
    */

    public function updateEmploymentLifecycle(): void
    {
        Auth::requireRole(['ADMIN', 'HR']);

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Method not allowed.';
            return;
        }

        $employeeId = filter_var($_POST['employee_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$employeeId || $employeeId < 1) {
            $this->flash('error', 'Select a valid employee record.');
            header('Location: ' . url('?page=employee-records'));
            exit;
        }

        $backUrl = url('?page=view&id=' . (int) $employeeId);

        $sessionToken = (string) ($_SESSION['employee_records_csrf_token'] ?? '');
        $postedToken = (string) ($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || !hash_equals($sessionToken, $postedToken)) {
            $this->flash('error', 'Your session expired. Refresh the page and try again.');
            header('Location: ' . $backUrl . '#employment');
            exit;
        }

        $action = trim((string) ($_POST['action'] ?? ''));
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        $effectiveDate = trim((string) ($_POST['effective_date'] ?? ''));
        $remarks = trim((string) ($_POST['remarks'] ?? ''));

        try {
            $this->employeeRecords->updateEmploymentLifecycle(
                (int) $employeeId,
                $action,
                $newStatus !== '' ? $newStatus : null,
                $effectiveDate,
                $remarks !== '' ? $remarks : null,
                Auth::userId() !== null ? (int) Auth::userId() : null
            );

            $this->flash(
                'success',
                $action === 'separation'
                    ? 'Separation recorded. The employment-events API will publish this event.'
                    : 'Employment status updated. The employment-events API will publish this event.'
            );
        } catch (\Throwable $exception) {
            $this->flash('error', $exception->getMessage());
        }

        header('Location: ' . $backUrl . '#employment');
        exit;
    }


    private function flash(string $type, string $message): void
    {
        $_SESSION['employee_records_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}