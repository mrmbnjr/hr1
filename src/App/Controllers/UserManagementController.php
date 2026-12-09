<?php

namespace App\Controllers;

use App\Models\User;
use App\Models\Profile;
use App\Services\Auth;
use Core\Database;
use PDOException;
use RuntimeException;

class UserManagementController
{
    private User $users;

    public function __construct()
    {
        $this->users = new User();
    }

    public function index(): void
    {
        Auth::requireRole(['ADMIN']);

        $users = $this->users->getManagementData();
        $roles = $this->users->getRoles();
        $departments = $this->users->getDepartments();

        require BASE_PATH . '/resources/views/user-management/index.php';
    }

    public function editProfile(): void
    {
        Auth::requireRole(['ADMIN']);

        if (empty($_SESSION['user_management_csrf_token'])) {
            $_SESSION['user_management_csrf_token'] = bin2hex(random_bytes(32));
        }
        $csrfToken = (string) $_SESSION['user_management_csrf_token'];

        $userId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$userId || $userId < 1) {
            $this->flash('error', 'Select a valid user profile to edit.');
            header('Location: ' . url('?page=user-management'));
            exit;
        }

        $profile = (new Profile())->getProfile((int) $userId);
        if ($profile === null || empty($profile['employee_id'])) {
            $this->flash('error', 'This user is not linked to an employee profile.');
            header('Location: ' . url('?page=user-management'));
            exit;
        }

        // Editable fields (posted back) + read-only context (never posted).
        // Password values are intentionally never loaded into the view.
        $user = [
            'id' => (int) $profile['user_id'],
            'badge_id' => $profile['employee_number'] ?? '',
            'first_name' => $profile['first_name'] ?? '',
            'middle_name' => $profile['middle_name'] ?? '',
            'last_name' => $profile['last_name'] ?? '',
            'email' => $profile['personal_email'] ?? '',
            'phone' => $profile['phone'] ?? '',
            'address' => $profile['address'] ?? '',
            'birth_date' => $profile['birth_date'] ?? '',
            'sex' => $profile['sex'] ?? '',
            'civil_status' => $profile['civil_status'] ?? '',
            // Editable account details.
            'username' => $profile['username'] ?? '',
            'account_email' => $profile['account_email'] ?? '',
            'role_id' => (int) ($profile['role_id'] ?? 0),
            'account_status' => $profile['status'] ?? 'Active',
            // Read-only context.
            'role_name' => $profile['role_name'] ?? '',
            'role_code' => $profile['role_code'] ?? '',
            'department_name' => $profile['department_name'] ?? '',
            'position_name' => $profile['position_name'] ?? '',
            'employment_status' => $profile['employment_status'] ?? '',
            'hire_date' => $profile['hire_date'] ?? '',
            'must_change_password' => $profile['must_change_password'] ?? 0,
            'email_verified_at' => $profile['email_verified_at'] ?? '',
            'created_at' => $profile['created_at'] ?? '',
        ];

        // Roles power the account "Role" dropdown.
        $roles = $this->users->getRoles();

        require BASE_PATH . '/resources/views/employee-records/edit-profile.php';
    }

    public function updateProfile(): void
    {
        Auth::requireRole(['ADMIN']);

        $sessionToken = (string) ($_SESSION['user_management_csrf_token'] ?? '');
        $postedToken = (string) ($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || !hash_equals($sessionToken, $postedToken)) {
            $this->jsonResponse(403, ['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
        }

        $userId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$userId || $userId < 1) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Select a valid user profile.']);
        }

        $db = Database::connection();

        try {
            $profiles = new Profile();
            $profile = $profiles->getProfile((int) $userId);
            if ($profile === null || empty($profile['employee_id'])) {
                $this->jsonResponse(404, ['success' => false, 'message' => 'This user is not linked to an employee profile.']);
            }

            $employeeId = (int) $profile['employee_id'];

            /* ---------- Personal details ---------- */
            $firstName = trim((string) ($_POST['first_name'] ?? ''));
            $lastName = trim((string) ($_POST['last_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $address = trim((string) ($_POST['address'] ?? ''));
            $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
            $sex = trim((string) ($_POST['sex'] ?? ''));
            $civilStatus = trim((string) ($_POST['civil_status'] ?? ''));

            if ($firstName === '' || mb_strlen($firstName) > 100) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a first name of no more than 100 characters.', 'errors' => ['first_name' => 'Enter a valid first name.']]);
            }
            if ($lastName === '' || mb_strlen($lastName) > 100) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a last name of no more than 100 characters.', 'errors' => ['last_name' => 'Enter a valid last name.']]);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a valid contact email address.', 'errors' => ['email' => 'Enter a valid email address.']]);
            }
            if (!preg_match('/^[0-9+()\\-\\s]{7,30}$/', $phone)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a valid phone number.', 'errors' => ['phone' => 'Enter a valid phone number.']]);
            }
            if (mb_strlen($address) > 500) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'The address is too long (maximum 500 characters).']);
            }
            if ($birthDate !== '') {
                $parsedBirthDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (
                    $parsedBirthDate === false
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                    || $parsedBirthDate->format('Y-m-d') !== $birthDate
                    || $parsedBirthDate > new \DateTimeImmutable('today')
                ) {
                    $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a valid birth date that is not in the future.', 'errors' => ['birth_date' => 'Enter a valid birth date.']]);
                }
            }
            if (mb_strlen($sex) > 30 || mb_strlen($civilStatus) > 30) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Sex and civil status must be no more than 30 characters.']);
            }
            if ($profiles->personalEmailExists($email, $employeeId)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'That contact email is already used by another record.', 'errors' => ['email' => 'That email is already in use.']]);
            }
            if ($profiles->phoneExists($phone, $employeeId)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'That phone number is already used by another record.', 'errors' => ['phone' => 'That phone number is already in use.']]);
            }

            /* ---------- Account details ---------- */
            $username = trim((string) ($_POST['username'] ?? ''));
            $accountEmail = trim((string) ($_POST['account_email'] ?? ''));
            $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');

            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Username must be 3–50 characters: letters, numbers, dots, dashes or underscores.', 'errors' => ['username' => 'Enter a valid username.']]);
            }
            if ($profiles->usernameExists($username, (int) $userId)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'That username is already in use.', 'errors' => ['username' => 'That username is already in use.']]);
            }
            if (!filter_var($accountEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($accountEmail) > 150) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Enter a valid sign-in email address.', 'errors' => ['account_email' => 'Enter a valid email address.']]);
            }
            if ($profiles->accountEmailExists($accountEmail, (int) $userId)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'That sign-in email is already in use.', 'errors' => ['account_email' => 'That email is already in use.']]);
            }

            $validRoleIds = array_map(static fn (array $role): int => (int) $role['role_id'], $this->users->getRoles());
            if (!$roleId || !in_array((int) $roleId, $validRoleIds, true)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Select a valid role.', 'errors' => ['role_id' => 'Select a valid role.']]);
            }
            if (!in_array($status, ['Active', 'Inactive'], true)) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'Select a valid account status.', 'errors' => ['status' => 'Select a valid status.']]);
            }
            if ($status === 'Inactive' && (int) $userId === (int) Auth::userId()) {
                $this->jsonResponse(422, ['success' => false, 'message' => 'You cannot disable your own account.']);
            }

            /* ---------- Optional administrator password reset ---------- */
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            $passwordHash = null;

            if ($newPassword !== '' || $confirmPassword !== '') {
                $passwordErrors = [];
                if ($newPassword === '') {
                    $passwordErrors['new_password'] = 'Enter a new password.';
                } elseif (strlen($newPassword) < 8) {
                    $passwordErrors['new_password'] = 'Use at least 8 characters.';
                } elseif (strlen($newPassword) > 4096) {
                    $passwordErrors['new_password'] = 'The password is too long.';
                } elseif (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/\d/', $newPassword)) {
                    $passwordErrors['new_password'] = 'Include at least one letter and one number.';
                }

                if ($confirmPassword === '') {
                    $passwordErrors['confirm_password'] = 'Confirm the new password.';
                } elseif ($newPassword !== $confirmPassword) {
                    $passwordErrors['confirm_password'] = 'The passwords do not match.';
                }

                if ($passwordErrors !== []) {
                    $this->jsonResponse(422, [
                        'success' => false,
                        'message' => 'Correct the password fields and try again.',
                        'errors' => $passwordErrors,
                    ]);
                }

                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                if ($passwordHash === false) {
                    throw new RuntimeException('The password could not be secured. Please try again.');
                }
            }

            $emailChanged = strcasecmp($accountEmail, (string) ($profile['account_email'] ?? '')) !== 0;

            /* ---------- Persist (account + personal in one transaction) ---------- */
            $db->beginTransaction();

            if (!$this->users->updateAccountFull((int) $userId, $username, $accountEmail, (int) $roleId, $status, $emailChanged, $passwordHash)) {
                throw new RuntimeException('The account update did not complete.');
            }

            if ($passwordHash !== null && !$this->users->invalidatePasswordResetCodes((int) $userId)) {
                throw new RuntimeException('The password reset could not be completed.');
            }

            if (!$profiles->updatePersonalInfo($employeeId, [
                'first_name' => $firstName,
                'middle_name' => $profile['middle_name'] ?? null,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone,
                'address' => $address !== '' ? $address : null,
                'birth_date' => $birthDate !== '' ? $birthDate : null,
                'sex' => $sex !== '' ? $sex : null,
                'civil_status' => $civilStatus !== '' ? $civilStatus : null,
            ])) {
                throw new RuntimeException('The profile update did not complete.');
            }

            $db->commit();

            // Keep the live session in step when an admin edits their own row.
            if ((int) $userId === (int) Auth::userId()) {
                $_SESSION['username'] = $username;
            }
        } catch (PDOException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('User profile update failed: ' . $exception->getMessage());
            $this->jsonResponse(500, ['success' => false, 'message' => 'The profile could not be saved. Please try again.']);
        } catch (RuntimeException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->jsonResponse(500, ['success' => false, 'message' => $exception->getMessage()]);
        }

        $message = 'Profile and account updated successfully.';
        if ($emailChanged) {
            $message .= ' The new sign-in email must be verified before the next sign-in code is trusted.';
        }
        if ($passwordHash !== null) {
            $message .= ' The user must choose a new password at their next sign-in.';
        }

        $this->jsonResponse(200, [
            'success' => true,
            'message' => $message,
            'redirect' => url('?page=user-management'),
        ]);
    }

    public function action(): void
    {
        Auth::requireRole(['ADMIN']);

        $action = $_POST['action'] ?? '';
        $users = $this->users->getManagementData();

        try {
            if ($action === 'update') {
                $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
                $roleId = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);
                $username = trim($_POST['username'] ?? '');
                $status = $_POST['status'] ?? '';

                if (!$userId || !$roleId || $username === '' || !in_array($status, ['Active', 'Inactive'], true)) {
                    throw new \InvalidArgumentException('Enter a valid username, role, and account status.');
                }

                foreach ($users as $user) {
                    if ((int) $user['user_id'] !== $userId && strcasecmp($user['username'], $username) === 0) {
                        throw new \InvalidArgumentException('That username is already in use.');
                    }
                }

                $this->users->updateAccount($userId, $username, $roleId, $status);
                $this->flash('success', 'User account updated.');
            } elseif ($action === 'toggle-status') {
                $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
                $status = $_POST['status'] ?? '';

                if (!$userId || !in_array($status, ['Active', 'Inactive'], true)) {
                    throw new \InvalidArgumentException('Invalid account status request.');
                }

                if ((int) $userId === (int) Auth::userId()) {
                    throw new \InvalidArgumentException('You cannot disable your own account.');
                }

                $this->users->setStatus($userId, $status);
                $this->flash('success', $status === 'Active' ? 'Account enabled.' : 'Account disabled.');
            } else {
                throw new \InvalidArgumentException('Unknown user-management action.');
            }
        } catch (PDOException $exception) {
            $this->flash('error', 'The account could not be saved. Check for duplicate values and try again.');
        } catch (\Throwable $exception) {
            $this->flash('error', $exception->getMessage());
        }

        header('Location: ' . url('?page=user-management'));
        exit;
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['user_management_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    private function jsonResponse(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
