(function () {
    'use strict';

    const hireSearch = document.querySelector('[data-task-filter="hires"]');
    const hirePosition = document.querySelector('[data-task-filter="hire-position"]');
    const filterHires = function () {
        const query = hireSearch ? hireSearch.value.trim().toLowerCase() : '';
        const position = hirePosition ? hirePosition.value : '';
        document.querySelectorAll('[data-hire-search]').forEach(function (row) {
            const matchesQuery = query === '' || row.dataset.hireSearch.includes(query);
            const matchesPosition = position === '' || row.dataset.hirePosition === position;
            row.hidden = !matchesQuery || !matchesPosition;
        });
    };
    hireSearch?.addEventListener('input', filterHires);
    hirePosition?.addEventListener('change', filterHires);

    const queuePosition = document.querySelector('[data-task-filter="queue-position"]');
    const queuePhase = document.querySelector('[data-task-filter="queue-phase"]');
    const queueDue = document.querySelector('[data-task-filter="queue-due"]');
    const filterQueue = function () {
        const position = queuePosition ? queuePosition.value : '';
        const phase = queuePhase ? queuePhase.value : '';
        const due = queueDue ? queueDue.value : '';
        document.querySelectorAll('[data-task-position]').forEach(function (card) {
            const matchesPosition = position === '' || card.dataset.taskPosition === position;
            const matchesPhase = phase === '' || card.dataset.taskPhase === phase;
            const matchesDue = due === '' || card.dataset.taskDue === due;
            card.hidden = !matchesPosition || !matchesPhase || !matchesDue;
        });
    };
    [queuePosition, queuePhase, queueDue].forEach(function (filter) {
        filter?.addEventListener('change', filterQueue);
    });

    document.querySelectorAll('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-require-remark]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            const form = button.closest('form');
            const remark = form ? form.querySelector('textarea[name="remark"]') : null;
            if (remark && remark.value.trim() === '') {
                event.preventDefault();
                remark.setCustomValidity('Add a remark before returning this task.');
                remark.reportValidity();
                remark.addEventListener('input', function clearRemarkError() {
                    remark.setCustomValidity('');
                    remark.removeEventListener('input', clearRemarkError);
                });
            }
        });
    });

    document.querySelectorAll('.task-assignee-select').forEach(function (assigneeSelect) {
        const form = assigneeSelect.closest('form');
        const roleSelect = form ? form.querySelector('select[name="assigned_to"]') : null;
        if (!roleSelect) {
            return;
        }

        const applyRoleFilter = function () {
            const role = roleSelect.value;
            const allowedRole = role === 'Manager' ? ['MGR'] : (role === 'HR Staff' ? ['HR', 'ADMIN'] : []);
            Array.from(assigneeSelect.options).forEach(function (option) {
                if (!option.value) {
                    option.hidden = false;
                    return;
                }
                option.hidden = !allowedRole.includes(option.dataset.role);
                if (option.selected && option.hidden) {
                    assigneeSelect.value = '';
                }
            });
        };

        roleSelect.addEventListener('change', applyRoleFilter);
        applyRoleFilter();
    });

    document.querySelectorAll('.task-type-select').forEach(function (typeSelect) {
        const form = typeSelect.closest('form');
        const verifierSelect = form ? form.querySelector('.task-verifier-select') : null;
        if (!verifierSelect) {
            return;
        }

        const syncVerifier = function () {
            if (typeSelect.value === 'Acknowledgment') {
                verifierSelect.value = 'Automatic';
            } else if (verifierSelect.value === 'Automatic') {
                verifierSelect.value = 'HR Staff';
            }
        };
        typeSelect.addEventListener('change', syncVerifier);
        syncVerifier();
    });
})();
