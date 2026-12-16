<?php

namespace App\Controllers;

use App\Services\Auth;

class AssignedRequestsController
{
    public function index(): void
    {
        Auth::requireRole(['EMP']);
        $this->redirectToTasks();
    }

    public function submit(): void
    {
        Auth::requireRole(['EMP']);
        $this->redirectToTasks();
    }

    public function download(): void
    {
        Auth::requireLogin();
        $this->redirectToTasks();
    }

    private function redirectToTasks(): void
    {
        header('Location: ' . url('?page=onboarding&section=tasks'), true, 303);
        exit;
    }
}
