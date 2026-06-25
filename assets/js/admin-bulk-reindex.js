(function($) {
    'use strict';

    var BulkReindex = {
        ajaxUrl: searchjetBulkReindex.ajaxUrl,
        nonce: searchjetBulkReindex.nonce,
        strings: searchjetBulkReindex.strings,
        currentTaskUid: null,
        progressInterval: null,

        init: function() {
            this.bindEvents();
            this.initScopeCards();
        },

        bindEvents: function() {
            var self = this;

            $('#start-reindex-btn').on('click', function() {
                if (!confirm(self.strings.confirm)) {
                    return;
                }
                self.startReindex();
            });
        },

        initScopeCards: function() {
            var scopeOptions = $('.sj-scope-option');
            
            scopeOptions.each(function() {
                var card = $(this);
                var input = card.find('input[type="radio"]');
                var select = card.find('select');
                var dateInput = card.find('input[type="date"]');

                function updateState() {
                    var isChecked = input.prop('checked');
                    
                    if (isChecked) {
                        card.addClass('active');
                    } else {
                        card.removeClass('active');
                    }

                    if (select.length) {
                        select.prop('disabled', !isChecked);
                    }
                    if (dateInput.length) {
                        dateInput.prop('disabled', !isChecked);
                    }
                }

                input.on('change', updateState);
                card.on('click', function(e) {
                    if (e.target !== input[0] && e.target.tagName !== 'SELECT' && e.target.tagName !== 'INPUT') {
                        input.prop('checked', true);
                        updateState();
                    }
                });

                updateState();
            });
        },

        startReindex: function() {
            var self = this;
            var mode = $('input[name="reindex_mode"]:checked').val();
            var forceFull = $('#force-full').is(':checked');

            var data = {
                action: 'searchjet_start_bulk_reindex',
                nonce: this.nonce,
                mode: mode,
                force_full: forceFull ? 'true' : 'false',
            };

            if (mode === 'type') {
                data.post_type = $('#post-type-select').val();
            } else if (mode === 'date') {
                data.date_from = $('#date-from').val();
            }

            var btn = $('#start-reindex-btn');
            btn.prop('disabled', true).addClass('loading');

            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: data,
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.data) {
                        self.currentTaskUid = response.data.task_uid;
                        self.showProgress(response.data);
                        self.startProgressPolling();
                    } else {
                        self.showError(response.data.message || self.strings.error);
                        btn.prop('disabled', false).removeClass('loading');
                    }
                },
                error: function() {
                    self.showError(self.strings.error);
                    btn.prop('disabled', false).removeClass('loading');
                }
            });
        },

        showProgress: function(data) {
            $('#reindex-form-card').hide();
            $('#progress-card').show();

            $('#task-uid').text(this.currentTaskUid);
            $('#records-processed').text('0 / ' + data.total_posts);
            $('#progress-status-text').text(this.strings.processing);
            $('#progress-percent').text('0%');
            $('#progress-bar').css('width', '0%');
            $('#result-message').addClass('hidden').hide();
        },

        startProgressPolling: function() {
            var self = this;

            this.progressInterval = setInterval(function() {
                $.ajax({
                    url: self.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'searchjet_bulk_reindex_progress',
                        nonce: self.nonce,
                        task_uid: self.currentTaskUid,
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success && response.data) {
                            var data = response.data;
                            self.updateProgress(data);

                            if (data.finished) {
                                clearInterval(self.progressInterval);
                                self.showResult(data);
                            }
                        }
                    }
                });
            }, 3000);
        },

        updateProgress: function(data) {
            var percentage = Math.min(data.progress || 0, 100);

            $('#progress-bar').css('width', percentage + '%');
            $('#progress-percent').text(percentage + '%');
            $('#progress-status-text').text(data.message || this.strings.processing);

            var processed = Math.floor((percentage / 100) * parseInt($('#records-processed').text().split('/')[1] || 0));
            var total = parseInt($('#records-processed').text().split('/')[1] || 0);
            if (total > 0) {
                $('#records-processed').text(processed + ' / ' + total);
            }
        },

        showResult: function(data) {
            var resultDiv = $('#result-message');
            var btn = $('#start-reindex-btn');
            
            btn.hide();

            resultDiv.removeClass('hidden').show();

            if (data.status === 'completed') {
                resultDiv.html(
                    '<div class="sj-result-success">' +
                    '<svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
                    '<div>' +
                    '<strong>Reindex Completed</strong>' +
                    '<span>' + this.escapeHtml(this.strings.success) + '</span>' +
                    '</div>' +
                    '</div>' +
                    '<a href="' + window.location.href + '" class="sj-btn-secondary mt-4">' + this.escapeHtml('Start Another Reindex') + '</a>'
                );
            } else if (data.status === 'failed') {
                resultDiv.html(
                    '<div class="sj-result-error">' +
                    '<svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
                    '<div>' +
                    '<strong>Reindex Failed</strong>' +
                    '<span>' + this.escapeHtml(data.message || this.strings.error) + '</span>' +
                    '</div>' +
                    '</div>' +
                    '<a href="' + window.location.href + '" class="sj-btn-secondary mt-4">' + this.escapeHtml('Try Again') + '</a>'
                );
            }
        },

        showError: function(message) {
            $('#progress-card').show();
            $('#reindex-form-card').hide();
            
            $('#result-message').removeClass('hidden').show().html(
                '<div class="sj-result-error">' +
                '<svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' +
                '<div>' +
                '<strong>Error</strong>' +
                '<span>' + this.escapeHtml(message) + '</span>' +
                '</div>' +
                '</div>' +
                '<a href="' + window.location.href + '" class="sj-btn-secondary mt-4">' + this.escapeHtml('Try Again') + '</a>'
            );
        },

        escapeHtml: function(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    $(document).ready(function() {
        BulkReindex.init();
    });

})(jQuery);
