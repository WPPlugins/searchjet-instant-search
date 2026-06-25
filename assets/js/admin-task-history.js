(function ($) {
    'use strict';

    var TaskHistory = {
        ajaxUrl: searchjetTaskHistory.ajaxUrl,
        nonce: searchjetTaskHistory.nonce,
        strings: searchjetTaskHistory.strings,
        currentTasks: [],

        init: function () {
            this.bindEvents();
            this.loadTasks();
            setInterval(this.loadTasks.bind(this), 30000); // Auto-refresh every 30s
        },

        bindEvents: function () {
            $('#status-filter').on('change', this.loadTasks.bind(this));
            $('#type-filter').on('change', this.loadTasks.bind(this));
            $('#refresh-btn').on('click', this.loadTasks.bind(this));
            $('#cleanup-btn').on('click', this.cleanup.bind(this));
        },

        loadTasks: function () {
            var self = this;
            var statusFilter = $('#status-filter').val();
            var typeFilter = $('#type-filter').val();

            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'searchjet_get_task_history',
                    nonce: this.nonce,
                    status_filter: statusFilter,
                    type_filter: typeFilter,
                },
                dataType: 'json',
                success: function (response) {
                    if (response.success && response.data) {
                        self.renderTasks(response.data);
                    } else {
                        self.showError(self.strings.error);
                    }
                },
                error: function () {
                    self.showError(self.strings.error);
                }
            });
        },

        renderTasks: function (data) {
            this.currentTasks = data.tasks;
            var stats = data.statistics;

            // Update statistics
            var total = stats.total || 0;
            var failed = stats.by_status.failed || 0;
            var successRate = total > 0 ? (((total - failed) / total) * 100).toFixed(1) : '100';

            $('#searchjet-task-stats').html(
                '<div class="sj-task-stat-card">' +
                '<span class="sj-w-stat-label">Accumulated Events</span>' +
                '<div class="sj-w-stat-value">' + total.toLocaleString() + '</div>' +
                '</div>' +
                '<div class="sj-task-stat-card">' +
                '<span class="sj-w-stat-label">Success Rate</span>' +
                '<div class="sj-w-stat-value text-emerald-500">' + successRate + '%</div>' +
                '</div>' +
                '<div class="sj-task-stat-card">' +
                '<span class="sj-w-stat-label">Active Pipelines</span>' +
                '<div class="sj-w-stat-value text-blue-500">' + (stats.total_active || 0) + '</div>' +
                '</div>' +
                '<div class="sj-task-stat-card">' +
                '<span class="sj-w-stat-label">Optimization Errors</span>' +
                '<div class="sj-w-stat-value text-rose-500">' + failed.toLocaleString() + '</div>' +
                '</div>'
            );

            // Hide loading, show content
            $('#task-loading').addClass('hidden');

            if (data.tasks.length === 0) {
                $('#task-content').addClass('hidden');
                $('#no-tasks').removeClass('hidden');
            } else {
                $('#no-tasks').addClass('hidden');
                $('#task-content').removeClass('hidden');
                this.populateTable(data.tasks);
            }
        },

        populateTable: function (tasks) {
            var tbody = $('#task-tbody');
            tbody.empty();

            var self = this;
            $.each(tasks, function (idx, task) {
                var row = $('<tr class="cursor-pointer hover:bg-slate-50 transition-colors">');

                // Signature (UID)
                row.append(
                    $('<td>').append(
                        $('<span class="sj-task-uid">').text(task.uid.substring(0, 12).toUpperCase())
                    )
                );

                // Logic (Type)
                row.append($('<td class="font-bold text-slate-700">').text(task.type.toUpperCase()));

                // State (Status)
                row.append(
                    $('<td>').append(
                        $('<span class="sj-status-chip-v3 ' + task.status + '">').text(task.status.toUpperCase())
                    )
                );

                // Timestamp
                var createdDate = new Date(task.created_at * 1000);
                row.append($('<td class="text-xs text-slate-400">').text(createdDate.toLocaleString()));

                // Latency (Duration)
                var duration = '--';
                if (task.status === 'completed' || task.status === 'failed') {
                    var seconds = (task.updated_at - task.created_at);
                    duration = seconds > 0 ? seconds + 's' : '< 1s';
                }
                row.append($('<td class="font-mono text-[11px] font-bold ' + (duration === '--' ? 'text-slate-200' : 'text-slate-500') + '">').text(duration));

                // Payload (Details)
                var details = '';
                if (task.progress) {
                    details += task.progress + ' nodes';
                }
                row.append($('<td class="text-xs italic text-slate-300">').text(details || '—'));

                tbody.append(row);

                // Diagnostic Row
                if (task.error || (task.status === 'failed')) {
                    var errorRow = $('<tr class="hidden">');
                    var errorContent = task.error ? (typeof task.error === 'string' ? task.error : JSON.stringify(task.error, null, 2)) : 'Unspecified system disruption during execution.';
                    var errorCell = $('<td colspan="6" class="bg-slate-50/50 p-0">').append(
                        $('<div class="sj-task-error-box">').text(errorContent)
                    );
                    errorRow.append(errorCell);

                    row.on('click', function () {
                        errorRow.toggleClass('hidden');
                    });

                    tbody.append(errorRow);
                }
            });
        },

        cleanup: function () {
            if (!confirm(this.strings.cleanupConfirm)) {
                return;
            }

            var self = this;
            var btn = $('#cleanup-btn');
            btn.prop('disabled', true);

            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'searchjet_cleanup_task_history',
                    nonce: this.nonce,
                },
                dataType: 'json',
                success: function (response) {
                    if (response.success) {
                        alert(self.strings.cleanupSuccess);
                        self.loadTasks();
                    } else {
                        alert(response.data.message || self.strings.error);
                    }
                },
                error: function () {
                    alert(self.strings.error);
                },
                complete: function () {
                    btn.prop('disabled', false);
                }
            });
        },

        showError: function (message) {
            $('#task-loading').html(
                '<div class="sj-status-banner error">' +
                '<div class="sj-status-banner-icon"></div>' +
                '<div class="sj-status-banner-content">' +
                '<div class="sj-status-banner-title">' + escapeHtml('Error') + '</div>' +
                '<div class="sj-status-banner-text">' + escapeHtml(message) + '</div>' +
                '</div>' +
                '</div>'
            );
            $('#task-content').hide();
            $('#no-tasks').hide();
        }
    };

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    $(document).ready(function () {
        TaskHistory.init();
    });

})(jQuery);
