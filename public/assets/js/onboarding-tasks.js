(function () {
    'use strict';

    const hireSearch = document.querySelector('[data-task-filter="hires"]');
    const hirePosition = document.querySelector('[data-task-filter="hire-position"]');
    const hirePhase = document.querySelector('[data-task-filter="hire-phase"]');
    const hireOverdue = document.querySelector('[data-task-filter="hire-overdue"]');
    const filterHires = function () {
        const query = hireSearch ? hireSearch.value.trim().toLowerCase() : '';
        const position = hirePosition ? hirePosition.value : '';
        const phase = hirePhase ? hirePhase.value : '';
        const overdue = hireOverdue ? hireOverdue.value : '';
        let visibleCount = 0;
        document.querySelectorAll('[data-hire-search]').forEach(function (row) {
            const matchesQuery = query === '' || row.dataset.hireSearch.includes(query);
            const matchesPosition = position === '' || row.dataset.hirePosition === position;
            const matchesPhase = phase === '' || row.dataset.hirePhase === phase;
            const matchesOverdue = overdue === '' || row.dataset.hireOverdue === overdue;
            row.hidden = !matchesQuery || !matchesPosition || !matchesPhase || !matchesOverdue;
            if (!row.hidden) {
                visibleCount += 1;
            }
        });
        const noMatchRow = document.querySelector('.task-hire-no-match');
        if (noMatchRow) {
            noMatchRow.hidden = visibleCount > 0;
        }
    };
    hireSearch?.addEventListener('input', filterHires);
    hirePosition?.addEventListener('change', filterHires);
    hirePhase?.addEventListener('change', filterHires);
    hireOverdue?.addEventListener('change', filterHires);

    const queuePosition = document.querySelector('[data-task-filter="queue-position"]');
    const queuePhase = document.querySelector('[data-task-filter="queue-phase"]');
    const queueStatus = document.querySelector('[data-task-filter="queue-status"]');
    const queueDue = document.querySelector('[data-task-filter="queue-due"]');
    const filterQueue = function () {
        const position = queuePosition ? queuePosition.value : '';
        const phase = queuePhase ? queuePhase.value : '';
        const status = queueStatus ? queueStatus.value : '';
        const due = queueDue ? queueDue.value : '';
        let visibleCount = 0;
        document.querySelectorAll('[data-task-position]').forEach(function (card) {
            const matchesPosition = position === '' || card.dataset.taskPosition === position;
            const matchesPhase = phase === '' || card.dataset.taskPhase === phase;
            const matchesStatus = status === '' || card.dataset.taskStatus === status;
            const matchesDue = due === '' || card.dataset.taskDue === due;
            card.hidden = !matchesPosition || !matchesPhase || !matchesStatus || !matchesDue;
            if (!card.hidden) {
                visibleCount += 1;
            }
        });
        const noMatch = document.querySelector('.task-filter-no-match');
        if (noMatch) {
            noMatch.hidden = visibleCount > 0;
        }
    };
    [queuePosition, queuePhase, queueStatus, queueDue].forEach(function (filter) {
        filter?.addEventListener('change', filterQueue);
    });

    document.querySelectorAll('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-phase-delete]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            if (button.dataset.hasTasks === 'true') {
                window.alert('Delete the tasks in this phase first, then remove the empty phase.');
                return;
            }

            const form = document.getElementById(button.dataset.phaseDelete);
            if (form) {
                form.requestSubmit();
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

    const autoVerifierTypes = ['Acknowledgment', 'Form / Information', 'Account Setup', 'Training'];

    document.querySelectorAll('.task-type-select').forEach(function (typeSelect) {
        const form = typeSelect.closest('form');
        const verifierSelect = form ? form.querySelector('.task-verifier-select') : null;
        if (!verifierSelect) {
            return;
        }

        const syncVerifier = function () {
            if (typeSelect.value === 'Acknowledgment') {
                verifierSelect.value = 'Automatic';
            } else if (autoVerifierTypes.indexOf(typeSelect.value) !== -1) {
                // Default these to automatic, but keep a deliberate Manager/HR choice.
                if (verifierSelect.value === 'HR Staff') {
                    verifierSelect.value = 'Automatic';
                }
            } else if (verifierSelect.value === 'Automatic') {
                verifierSelect.value = 'HR Staff';
            }
        };
        typeSelect.addEventListener('change', syncVerifier);
    });

    document.querySelectorAll('.task-type-select').forEach(function (typeSelect) {
        const form = typeSelect.closest('form');
        if (!form) {
            return;
        }

        const updateTaskFields = function () {
            const type = typeSelect.value;
            const visibleFields = {
                event: type === 'Orientation / Event',
                upload: type === 'Document Upload',
                quiz: type === 'Quiz / Assessment'
            };

            form.querySelectorAll('[data-task-field]').forEach(function (field) {
                const visible = Boolean(visibleFields[field.dataset.taskField]);
                field.hidden = !visible;
                const input = field.querySelector('input, select, textarea');
                if (input) {
                    input.required = field.dataset.taskField === 'quiz' && visible;
                    input.disabled = !visible;
                }
            });
        };

        typeSelect.addEventListener('change', updateTaskFields);
        updateTaskFields();
    });

    // Reveal the matching checklist tab before a dialog opens from outside it.
    document.querySelectorAll('[data-ec-reveal-tab]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            const tab = document.getElementById(trigger.dataset.ecRevealTab);
            if (tab) {
                tab.checked = true;
            }
        });
    });

    const activeDialogTriggers = new WeakMap();
    document.querySelectorAll('[data-open-task-dialog]').forEach(function (trigger) {
        trigger.addEventListener('click', function (event) {
            const dialog = document.getElementById(trigger.dataset.openTaskDialog);
            if (!dialog || typeof dialog.showModal !== 'function') {
                return;
            }
            if (trigger.closest('summary')) {
                event.preventDefault();
                event.stopPropagation();
            }
            activeDialogTriggers.set(dialog, trigger);
            dialog.showModal();
            const firstField = dialog.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled])');
            if (firstField) {
                firstField.focus();
            }
        });
    });

    document.querySelectorAll('[data-close-task-dialog]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            const dialog = trigger.closest('dialog');
            if (dialog && dialog.open) {
                dialog.close();
            }
        });
    });

    document.querySelectorAll('.task-dialog').forEach(function (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', function () {
            const trigger = activeDialogTriggers.get(dialog);
            if (trigger && trigger.isConnected) {
                trigger.focus();
            }
            activeDialogTriggers.delete(dialog);
        });
    });

    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            const loadingMessage = document.createElement('span');
            loadingMessage.className = 'task-submit-loading';
            loadingMessage.setAttribute('role', 'status');
            loadingMessage.textContent = 'Saving your changes…';
            form.appendChild(loadingMessage);
        });
    });
})();
