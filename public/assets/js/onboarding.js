/*
|--------------------------------------------------------------------------
| NEW HIRE ONBOARDING
|--------------------------------------------------------------------------
|
| Handles:
| - Employee filtering
| - Sorting
| - Pagination
| - Request Document modal
| - Document request submission
| - Document verification
|
|--------------------------------------------------------------------------
*/

(function () {

    const rows = Array.from(
        document.querySelectorAll(
            '#onboardingTable tbody tr.employee-row'
        )
    );

    const employeeSearch =
        document.getElementById('employeeSearch');

    const departmentFilter =
        document.getElementById('departmentFilter');

    const statusFilter =
        document.getElementById('statusFilter');

    const sortFilter =
        document.getElementById('sortFilter');

    const resultsCount =
        document.getElementById('resultsCount');

    const pageNumbers =
        document.getElementById('pageNumbers');

    const prevPageBtn =
        document.getElementById('prevPage');

    const nextPageBtn =
        document.getElementById('nextPage');

    const isOnboardingListPage =
        document.getElementById('onboardingTable');


    const PAGE_SIZE = 8;

    let currentPage = 1;


    /*
    |--------------------------------------------------------------------------
    | TABLE FILTERING + PAGINATION
    |--------------------------------------------------------------------------
    */

    if (isOnboardingListPage) {

        rows.forEach(row => {
            const openRow = event => {
                if (event.target.closest('a, button, input, select, textarea')) {
                    return;
                }

                if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }

                if (event.type === 'keydown') {
                    event.preventDefault();
                }

                window.location.href = row.dataset.rowHref;
            };

            row.addEventListener('click', openRow);
            row.addEventListener('keydown', openRow);
        });

        function applyFilters() {

            const searchTerm =
                (employeeSearch?.value ?? '').trim().toLowerCase();

            const department =
                departmentFilter?.value ?? 'All';

            const status =
                statusFilter?.value ?? 'All';

            const sort =
                sortFilter?.value ?? 'newest';


            /*
            |--------------------------------------------------------------------------
            | FILTER
            |--------------------------------------------------------------------------
            */

            let visible = rows.filter(row => {
                const rowName = (row.dataset.fullname || '').toLowerCase();
                const rowEmail = (row.querySelector('.sub-text')?.textContent || '').toLowerCase();

                const matchesSearch =
                    !searchTerm ||
                    rowName.includes(searchTerm) ||
                    rowEmail.includes(searchTerm);

                const matchesDepartment =
                    department === 'All' ||
                    row.dataset.department === department;


                const matchesStatus =
                    status === 'All' ||
                    row.dataset.status === status;


                return (
                    matchesSearch &&
                    matchesDepartment &&
                    matchesStatus
                );

            });


            /*
            |--------------------------------------------------------------------------
            | SORT
            |--------------------------------------------------------------------------
            */

            visible.sort((a, b) => {

                switch (sort) {

                    case 'due-soon':
                        const aDue = a.dataset.nextDue ? parseDate(a.dataset.nextDue) : Number.MAX_SAFE_INTEGER;
                        const bDue = b.dataset.nextDue ? parseDate(b.dataset.nextDue) : Number.MAX_SAFE_INTEGER;

                        return aDue - bDue;


                    case 'oldest':

                        return (
                            parseDate(a.dataset.startDate) -
                            parseDate(b.dataset.startDate)
                        );


                    case 'name-az':

                        return (
                            a.dataset.fullname || ''
                        ).localeCompare(
                            b.dataset.fullname || ''
                        );


                    case 'name-za':

                        return (
                            b.dataset.fullname || ''
                        ).localeCompare(
                            a.dataset.fullname || ''
                        );


                    case 'newest':

                    default:

                        return (
                            parseDate(b.dataset.startDate) -
                            parseDate(a.dataset.startDate)
                        );

                }

            });


            /*
            |--------------------------------------------------------------------------
            | REORDER TABLE
            |--------------------------------------------------------------------------
            */

            const tbody =
                document.querySelector(
                    '#onboardingTable tbody'
                );


            visible.forEach(row => {
                tbody.appendChild(row);
            });


            /*
            |--------------------------------------------------------------------------
            | HIDE ALL ROWS
            |--------------------------------------------------------------------------
            */

            rows.forEach(row => {
                row.style.display = 'none';
            });


            /*
            |--------------------------------------------------------------------------
            | PAGINATION
            |--------------------------------------------------------------------------
            */

            const totalPages =
                Math.max(
                    1,
                    Math.ceil(
                        visible.length / PAGE_SIZE
                    )
                );


            if (currentPage > totalPages) {
                currentPage = totalPages;
            }


            const start =
                (currentPage - 1) * PAGE_SIZE;


            const pageRows =
                visible.slice(
                    start,
                    start + PAGE_SIZE
                );


            pageRows.forEach(row => {
                row.style.display = '';
            });


            /*
            |--------------------------------------------------------------------------
            | RESULT COUNT
            |--------------------------------------------------------------------------
            */

            if (resultsCount) {
                if (visible.length === 0) {
                    resultsCount.textContent = 'No employees found';
                } else {
                    const from = start + 1;
                    const to = Math.min(start + PAGE_SIZE, visible.length);
                    resultsCount.textContent = `Showing ${from}-${to} of ${visible.length} employees`;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | PAGINATION UI
            |--------------------------------------------------------------------------
            */

            renderPagination(totalPages);
        }


        /*
        |--------------------------------------------------------------------------
        | DATE HELPER
        |--------------------------------------------------------------------------
        */

        function parseDate(value) {

            if (!value) {
                return 0;
            }


            const timestamp =
                Date.parse(value);


            return Number.isNaN(timestamp)
                ? 0
                : timestamp;
        }


        /*
        |--------------------------------------------------------------------------
        | PAGINATION BUTTONS
        |--------------------------------------------------------------------------
        */

        function renderPagination(totalPages) {
            window.renderTablePagination({
                pageNumbers,
                prevPageBtn,
                nextPageBtn,
                totalPages,
                currentPage,
                onSelect: (page) => {
                    currentPage = page;
                    applyFilters();
                },
            });
        }


        /*
        |--------------------------------------------------------------------------
        | PREVIOUS PAGE
        |--------------------------------------------------------------------------
        */

        prevPageBtn?.addEventListener(
            'click',
            () => {

                if (currentPage > 1) {

                    currentPage--;

                    applyFilters();

                }

            }
        );


        /*
        |--------------------------------------------------------------------------
        | NEXT PAGE
        |--------------------------------------------------------------------------
        */

        nextPageBtn?.addEventListener(
            'click',
            () => {
                const totalPages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
                const filtered = rows.filter(row => {
                    const department = departmentFilter?.value ?? 'All';
                    const status = statusFilter?.value ?? 'All';
                    const searchTerm = (employeeSearch?.value ?? '').trim().toLowerCase();
                    const rowName = (row.dataset.fullname || '').toLowerCase();
                    const rowEmail = (row.querySelector('.sub-text')?.textContent || '').toLowerCase();
                    const matchesSearch = !searchTerm || rowName.includes(searchTerm) || rowEmail.includes(searchTerm);
                    const matchesDepartment = department === 'All' || row.dataset.department === department;
                    const matchesStatus = status === 'All' || row.dataset.status === status;
                    return matchesSearch && matchesDepartment && matchesStatus;
                });

                const totalFilteredPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));

                if (currentPage < totalFilteredPages) {
                    currentPage++;
                    applyFilters();
                }
            }
        );


        /*
        |--------------------------------------------------------------------------
        | FILTER EVENTS
        |--------------------------------------------------------------------------
        */

        employeeSearch?.addEventListener(
            'input',
            () => {
                currentPage = 1;
                applyFilters();
            }
        );

        departmentFilter?.addEventListener(
            'change',
            () => {

                currentPage = 1;

                applyFilters();

            }
        );


        statusFilter?.addEventListener(
            'change',
            () => {

                currentPage = 1;

                applyFilters();

            }
        );


        sortFilter?.addEventListener(
            'change',
            () => {

                currentPage = 1;

                applyFilters();

            }
        );


        /*
        |--------------------------------------------------------------------------
        | INITIAL LOAD
        |--------------------------------------------------------------------------
        */

        applyFilters();
    }

})();


document.addEventListener("DOMContentLoaded", function () {
    document.querySelector(".complete-onboarding-form")?.addEventListener("submit", function (event) {
        if (!window.confirm("Mark this onboarding as complete?")) {
            event.preventDefault();
        }
    });
});