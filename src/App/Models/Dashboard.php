<?php

namespace App\Models;

use Core\Database;
use PDO;
use DateTime;

class Dashboard
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }


    /*
    |--------------------------------------------------------------------------
    | QUICK STATS
    |--------------------------------------------------------------------------
    */

    public function getQuickStats()
    {
        return [

            'applicants' => $this->db->query("
                SELECT COUNT(*)
                FROM applicants
            ")->fetchColumn(),


            'postings' => $this->db->query("
                SELECT COUNT(*)
                FROM job_postings
                WHERE status = 'Open'
            ")->fetchColumn(),


            'employees' => $this->db->query("
                SELECT COUNT(*)
                FROM employees
            ")->fetchColumn(),


            'requests' => $this->db->query("
                SELECT COUNT(*)
                FROM onboarding
                WHERE onboarding_status = 'Pending'
            ")->fetchColumn()

        ];
    }

    public function getUpcomingInterviewsForUser(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                i.interview_id,
                i.interview_date,
                i.round_type,
                i.interview_type,
                i.location,
                i.remarks,
                CONCAT(a.first_name, ' ', a.last_name) AS applicant_name,
                jp.title AS position_title
            FROM interviews i
            INNER JOIN applications ap
                ON ap.application_id = i.application_id
            INNER JOIN applicants a
                ON a.applicant_id = ap.applicant_id
            INNER JOIN job_postings jp
                ON jp.posting_id = ap.posting_id
            WHERE i.interviewer_id = :user_id
              AND i.interview_date >= NOW()
              AND i.result = 'Pending'
            ORDER BY i.interview_date ASC
            LIMIT 50
        ");
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }



    /*
    |--------------------------------------------------------------------------
    | APPLICATION SUBMISSION CHART
    |--------------------------------------------------------------------------
    */

    public function getApplicantChart(
        string $view,
        int $year,
        ?int $month = null,
        ?string $weekStart = null
    ) {

        switch ($view) {

            case 'month':

                return $this->getMonthChart(
                    $year,
                    $month ?? date('n')
                );


            case 'week':

                return $this->getWeekChart(
                    $weekStart ?? date('Y-m-d')
                );


            case 'year':

            default:

                return $this->getYearChart($year);

        }

    }



    /*
    |--------------------------------------------------------------------------
    | YEAR VIEW
    | January - December
    |--------------------------------------------------------------------------
    */

    private function getYearChart(int $year)
    {
        $sql = "
            SELECT
                MONTH(applied_at) AS month_number,
                COUNT(*) AS total

            FROM applications

            WHERE YEAR(applied_at) = :year

            GROUP BY MONTH(applied_at)

            ORDER BY month_number
        ";


        $stmt = $this->db->prepare($sql);

        $stmt->bindValue(
            ':year',
            $year,
            PDO::PARAM_INT
        );

        $stmt->execute();


        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);


        $data = array_fill(1, 12, 0);


        foreach ($results as $row) {

            $data[(int)$row['month_number']] =
                (int)$row['total'];

        }


        return [

            'labels' => [
                'Jan',
                'Feb',
                'Mar',
                'Apr',
                'May',
                'Jun',
                'Jul',
                'Aug',
                'Sep',
                'Oct',
                'Nov',
                'Dec'
            ],

            'data' => array_values($data),

            'period' => $year,

            'subtitle' =>
                "Applications submitted throughout the year"

        ];
    }




    /*
    |--------------------------------------------------------------------------
    | MONTH VIEW
    | 1 - Last day of month
    |--------------------------------------------------------------------------
    */

    private function getMonthChart(
        int $year,
        int $month
    ) {

        $sql = "
            SELECT
                DAY(applied_at) AS day_number,
                COUNT(*) AS total

            FROM applications

            WHERE YEAR(applied_at) = :year
            AND MONTH(applied_at) = :month

            GROUP BY DAY(applied_at)

            ORDER BY day_number
        ";


        $stmt = $this->db->prepare($sql);


        $stmt->bindValue(
            ':year',
            $year,
            PDO::PARAM_INT
        );


        $stmt->bindValue(
            ':month',
            $month,
            PDO::PARAM_INT
        );


        $stmt->execute();


        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);



        $daysInMonth = cal_days_in_month(
            CAL_GREGORIAN,
            $month,
            $year
        );


        $data = array_fill(
            1,
            $daysInMonth,
            0
        );



        foreach ($results as $row) {

            $data[(int)$row['day_number']] =
                (int)$row['total'];

        }



        $labels = [];

        for ($i = 1; $i <= $daysInMonth; $i++) {

            $labels[] = $i;

        }



        return [

            'labels' => $labels,

            'data' => array_values($data),

            'period' =>
                date(
                    'F Y',
                    strtotime("$year-$month-01")
                ),

            'subtitle' =>
                "Applications submitted this month"

        ];

    }




    /*
    |--------------------------------------------------------------------------
    | WEEK VIEW
    | Monday - Sunday
    |--------------------------------------------------------------------------
    */

    private function getWeekChart(
        string $weekStart
    ) {


        $start = new DateTime($weekStart);


        $start->modify('monday this week');


        $end = clone $start;


        $end->modify('+6 days');



        $sql = "
            SELECT

                DATE(applied_at) AS application_date,

                COUNT(*) AS total


            FROM applications


            WHERE applied_at BETWEEN :start AND :end


            GROUP BY DATE(applied_at)


            ORDER BY application_date

        ";



        $stmt = $this->db->prepare($sql);



        $stmt->bindValue(
            ':start',
            $start->format('Y-m-d')
        );


        $stmt->bindValue(
            ':end',
            $end->format('Y-m-d')
        );


        $stmt->execute();



        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);



        $data = [];


        $labels = [];



        for ($i = 0; $i < 7; $i++) {


            $current = clone $start;


            $current->modify("+$i days");



            $date = $current->format('Y-m-d');


            $labels[] =
                $current->format('D');



            $data[$date] = 0;


        }



        foreach ($results as $row) {

            $data[$row['application_date']] =
                (int)$row['total'];

        }



        return [

            'labels' => $labels,

            'data' => array_values($data),

            'period' =>
                $start->format('M d')
                ." - ".
                $end->format('M d Y'),


            'subtitle' =>
                "Applications submitted this week"

        ];

    }




    /*
    |--------------------------------------------------------------------------
    | RECENT HIRES
    |--------------------------------------------------------------------------
    */

    public function getOnboardingProgress($limit = 5): array
    {
        $sql = "
            SELECT
                e.employee_id,
                CONCAT(
                    ap.first_name,
                    ' ',
                    ap.last_name
                ) AS employee_name,
                p.position_name,
                d.department_name,
                o.onboarding_status,
                o.completed_at,
                COALESCE(task_progress.total, 0) AS task_total,
                COALESCE(task_progress.completed, 0) AS task_completed,
                COALESCE(task_progress.pending, 0) AS pending_tasks,
                (
                    SELECT task.title
                    FROM onboarding_tasks task
                    WHERE task.onboarding_id = o.onboarding_id
                        AND task.is_removed = FALSE
                        AND task.status NOT IN ('completed', 'waived', 'locked')
                    ORDER BY task.due_date IS NULL, task.due_date, task.task_id
                    LIMIT 1
                ) AS current_task

            FROM employees e

            INNER JOIN applications app
                ON e.application_id = app.application_id

            INNER JOIN applicants ap
                ON app.applicant_id = ap.applicant_id

            INNER JOIN positions p
                ON e.position_id = p.position_id

            INNER JOIN departments d
                ON p.department_id = d.department_id

            INNER JOIN onboarding o
                ON app.application_id = o.application_id

            LEFT JOIN (
                SELECT
                    onboarding_id,
                    COUNT(*) AS total,
                    SUM(status IN ('completed', 'waived')) AS completed,
                    SUM(status NOT IN ('completed', 'waived', 'locked')) AS pending
                FROM onboarding_tasks
                WHERE is_removed = FALSE
                GROUP BY onboarding_id
            ) task_progress
                ON o.onboarding_id = task_progress.onboarding_id

            ORDER BY e.hire_date DESC, e.employee_id DESC

            LIMIT ?
        ";


        $stmt = $this->db->prepare($sql);

        $stmt->bindValue(
            1,
            (int)$limit,
            PDO::PARAM_INT
        );

        $stmt->execute();


        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($employees as &$employee) {
            if ($employee['onboarding_status'] === 'Completed') {
                $employee['progress'] = 100;
            } elseif ((int) $employee['task_total'] > 0) {
                $employee['progress'] = (int) round(
                    (int) $employee['task_completed'] / (int) $employee['task_total'] * 100
                );
            } else {
                $employee['progress'] = 0;
            }
        }

        unset($employee);

        return $employees;
    }





    /*
    |--------------------------------------------------------------------------
    | RECENT ACTIVITIES
    |--------------------------------------------------------------------------
    */

    public function getRecentActivities($limit = 10)
    {
        $limit = max(1, min((int) $limit, 50));

        $sql = "
            (
                SELECT
                    'applicant' AS activity_type,
                    'New applicant submitted' AS activity_title,
                    CONCAT(a.first_name, ' ', a.last_name, ' applied for ', jp.title) AS activity_description,
                    app.applied_at AS activity_date

                FROM applications app

                INNER JOIN applicants a
                    ON app.applicant_id = a.applicant_id

                INNER JOIN job_postings jp
                    ON app.posting_id = jp.posting_id
            )

            UNION ALL

            (
                SELECT
                    'job',
                    'Job posting created',
                    CONCAT(jp.title, ' was posted.'),
                    jp.created_at

                FROM job_postings jp
            )


            UNION ALL


            (
                SELECT
                    'employee',
                    'New employee hired',
                    CONCAT(a.first_name, ' ', a.last_name, ' joined as ', jp.title),
                    e.hire_date

                FROM employees e

                INNER JOIN applications app
                    ON e.application_id = app.application_id

                INNER JOIN applicants a
                    ON app.applicant_id = a.applicant_id

                INNER JOIN job_postings jp
                    ON app.posting_id = jp.posting_id
            )


            UNION ALL


            (
                SELECT
                    'onboarding',
                    'Onboarding updated',
                    CONCAT(a.first_name, ' ', a.last_name, ' onboarding is ', o.onboarding_status),
                    o.orientation_date

                FROM onboarding o

                INNER JOIN applications app
                    ON o.application_id = app.application_id

                INNER JOIN applicants a
                    ON app.applicant_id = a.applicant_id
            )

            UNION ALL

            (
                SELECT
                    'request',
                    'New employee request',
                    CONCAT(
                        CONCAT(a.first_name, ' ', a.last_name),
                        ' submitted a ',
                        er.request_type,
                        ': ',
                        er.subject
                    ),
                    er.requested_at

                FROM employee_requests er

                INNER JOIN employees e
                    ON er.employee_id = e.employee_id

                INNER JOIN applicants a
                    ON e.applicant_id = a.applicant_id
            )

            UNION ALL

            (
                SELECT
                    'request',
                    'Password reset requested',
                    CONCAT(prr.full_name, ' requested a password reset.'),
                    prr.created_at

                FROM password_reset_requests prr
            )

            UNION ALL

            (
                SELECT
                    CASE
                        WHEN al.page IN ('login', 'logout') THEN 'auth'
                        ELSE 'system'
                    END,
                    CASE
                        WHEN al.page = 'login' THEN 'User login'
                        WHEN al.page = 'logout' THEN 'User logout'
                        ELSE al.action
                    END,
                    CONCAT(
                        COALESCE(u.username, CONCAT('User #', al.user_id), 'System'),
                        ' performed: ',
                        al.action
                    ),
                    al.created_at

                FROM activity_logs al

                LEFT JOIN users u
                    ON al.user_id = u.user_id

                WHERE al.request_method <> 'GET'
                   OR al.page IN ('login', 'logout')
            )


            ORDER BY activity_date DESC

            LIMIT ?
        ";


        $stmt = $this->db->prepare($sql);

        $stmt->bindValue(
            1,
            $limit,
            PDO::PARAM_INT
        );

        $stmt->execute();


        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getActivityAnalytics(): array
    {
        $sql = "
            SELECT activity_category, COUNT(*) AS total
            FROM (
                SELECT 'Applications' AS activity_category, applied_at AS activity_date
                FROM applications
                WHERE applied_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)

                UNION ALL

                SELECT 'Requests', requested_at
                FROM employee_requests
                WHERE requested_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)

                UNION ALL

                SELECT 'Requests', created_at
                FROM password_reset_requests
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)

                UNION ALL

                SELECT 'Recruitment', created_at
                FROM job_postings
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)

                UNION ALL

                SELECT 'Hiring & onboarding', hire_date
                FROM employees
                WHERE hire_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)

                UNION ALL

                SELECT
                    CASE
                        WHEN page IN ('login', 'logout') THEN 'Logins'
                        ELSE 'System actions'
                    END,
                    created_at
                FROM activity_logs
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                  AND (request_method <> 'GET' OR page IN ('login', 'logout'))
            ) activity_events
            GROUP BY activity_category
            ORDER BY total DESC, activity_category
        ";

        $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $categories = [];
        $total = 0;

        foreach ($rows as $row) {
            $count = (int) $row['total'];
            $categories[] = [
                'label' => $row['activity_category'],
                'total' => $count,
            ];
            $total += $count;
        }

        $todayStmt = $this->db->query("
            SELECT COUNT(*)
            FROM (
                SELECT applied_at AS activity_date FROM applications
                UNION ALL
                SELECT requested_at FROM employee_requests
                UNION ALL
                SELECT created_at FROM password_reset_requests
                UNION ALL
                SELECT created_at FROM job_postings
                UNION ALL
                SELECT hire_date FROM employees
                UNION ALL
                SELECT created_at
                FROM activity_logs
                WHERE request_method <> 'GET' OR page IN ('login', 'logout')
            ) activity_events
            WHERE activity_date >= CURDATE()
        ");

        $loginStmt = $this->db->query("
            SELECT COUNT(DISTINCT user_id)
            FROM activity_logs
            WHERE page = 'login'
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
              AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
              AND user_id IS NOT NULL
        ");

        $applicationsStmt = $this->db->query("
            SELECT COUNT(*)
            FROM applications
            WHERE applied_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
              AND applied_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
        ");

        $applicationTrendStmt = $this->db->query("
            SELECT DAY(applied_at) AS period, COUNT(*) AS total
            FROM applications
            WHERE applied_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
              AND applied_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            GROUP BY DAY(applied_at)
            ORDER BY period
        ");
        $applicationTrendRows = $applicationTrendStmt->fetchAll(PDO::FETCH_ASSOC);
        $applicationTrendByDay = [];
        foreach ($applicationTrendRows as $row) {
            $applicationTrendByDay[(int) $row['period']] = (int) $row['total'];
        }
        $applicationTrend = [];
        $daysElapsed = (int) (new DateTime('today'))->format('j');
        for ($day = 1; $day <= $daysElapsed; $day++) {
            $applicationTrend[] = $applicationTrendByDay[$day] ?? 0;
        }

        $activeUsersStmt = $this->db->query("SELECT COUNT(*) FROM users WHERE status = 'Active'");

        $postingTrendStmt = $this->db->query("
            SELECT DATE_FORMAT(created_at, '%Y-%m') AS period, COUNT(*) AS total
            FROM job_postings
            WHERE status = 'Open'
              AND created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
              AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY period
        ");
        $postingTrendRows = $postingTrendStmt->fetchAll(PDO::FETCH_ASSOC);
        $postingTrendByMonth = [];
        foreach ($postingTrendRows as $row) {
            $postingTrendByMonth[$row['period']] = (int) $row['total'];
        }
        $postingTrend = [];
        $postingTrendStart = new DateTime('first day of this month');
        $postingTrendStart->modify('-5 months');
        for ($month = 0; $month < 6; $month++) {
            $postingTrend[] = $postingTrendByMonth[$postingTrendStart->format('Y-m')] ?? 0;
            $postingTrendStart->modify('+1 month');
        }

        $requestsStmt = $this->db->query("
            SELECT
                COUNT(*) AS total,
                SUM(status = 'Pending') AS pending,
                SUM(status = 'Approved') AS approved,
                SUM(status = 'Rejected') AS rejected,
                SUM(status = 'Completed') AS completed
            FROM employee_requests
        ");
        $requestCounts = $requestsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => $total,
            'today' => (int) $todayStmt->fetchColumn(),
            'logged_in_users' => (int) $loginStmt->fetchColumn(),
            'active_users' => (int) $activeUsersStmt->fetchColumn(),
            'applications_month' => (int) $applicationsStmt->fetchColumn(),
            'application_trend' => $applicationTrend,
            'posting_trend' => $postingTrend,
            'requests_total' => (int) ($requestCounts['total'] ?? 0),
            'pending_requests' => (int) ($requestCounts['pending'] ?? 0),
            'request_status_counts' => [
                'Pending' => (int) ($requestCounts['pending'] ?? 0),
                'Approved' => (int) ($requestCounts['approved'] ?? 0),
                'Rejected' => (int) ($requestCounts['rejected'] ?? 0),
                'Completed' => (int) ($requestCounts['completed'] ?? 0),
            ],
            'categories' => $categories,
        ];
    }

    public function getApplicantsPerJob()
    {
        $sql = "
            SELECT
                jp.title,
                COUNT(a.application_id) AS total_applicants
            FROM job_postings jp
            LEFT JOIN applications a
                ON jp.posting_id = a.posting_id
            GROUP BY jp.posting_id, jp.title
            ORDER BY total_applicants DESC
            LIMIT 5
        ";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRecentApplicants(
        string $view,
        int $year,
        int $month,
        string $weekStart,
        int $page = 1,
        int $limit = 3
    )
    {
        $bounds = $this->getApplicantPeriodBounds(
            $view,
            $year,
            $month,
            $weekStart
        );

        $page = max(1, $page);
        $offset = ($page - 1) * $limit;

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM applications
             WHERE applied_at >= :start
             AND applied_at < :end"
        );
        $countStmt->bindValue(':start', $bounds['start']);
        $countStmt->bindValue(':end', $bounds['end']);
        $countStmt->execute();

        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT
                a.applicant_id,
                CONCAT(a.first_name, ' ', a.last_name) AS fullname,
                a.address,
                jp.title AS position,
                app.application_status,
                app.applied_at

            FROM applications app

            INNER JOIN applicants a
                ON app.applicant_id = a.applicant_id

            INNER JOIN job_postings jp
                ON app.posting_id = jp.posting_id

            WHERE app.applied_at >= :start
            AND app.applied_at < :end

            ORDER BY app.applied_at DESC

            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':start', $bounds['start']);
        $stmt->bindValue(':end', $bounds['end']);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'page' => $page,
            'total' => $total,
            'totalPages' => max(1, (int) ceil($total / $limit))
        ];
    }

    private function getApplicantPeriodBounds(
        string $view,
        int $year,
        int $month,
        string $weekStart
    ): array
    {
        if ($view === 'month') {
            $start = new DateTime(sprintf('%04d-%02d-01', $year, $month));
            $end = clone $start;
            $end->modify('+1 month');
        } elseif ($view === 'week') {
            $start = new DateTime($weekStart);
            $start->modify('monday this week');
            $end = clone $start;
            $end->modify('+7 days');
        } else {
            $start = new DateTime(sprintf('%04d-01-01', $year));
            $end = clone $start;
            $end->modify('+1 year');
        }

        return [
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s')
        ];
    }
}
