(function ($) {
    'use strict';

    var IndexHealth = {
        ajaxUrl: searchjetIndexHealth.ajaxUrl,
        nonce: searchjetIndexHealth.nonce,
        strings: searchjetIndexHealth.strings,

        init: function () {
            this.bindEvents();
        },

        bindEvents: function () {
            $('#run-diagnostics-btn').on('click', this.runDiagnostics.bind(this));
        },

        runDiagnostics: function () {
            var self = this;
            var btn = $('#run-diagnostics-btn');

            btn.prop('disabled', true).addClass('loading');
            $('#health-empty').addClass('hidden');
            $('#health-loading').removeClass('hidden');
            $('#health-results').addClass('hidden').html('');

            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'searchjet_run_index_health',
                    nonce: this.nonce,
                },
                dataType: 'json',
                success: function (response) {
                    if (response.success && response.data && response.data.checks) {
                        self.renderResults(response.data.checks);
                    } else {
                        self.showError(self.strings.error);
                    }
                },
                error: function () {
                    self.showError(self.strings.error);
                },
                complete: function () {
                    $('#health-loading').addClass('hidden');
                    btn.prop('disabled', false).removeClass('loading');
                }
            });
        },

        renderResults: function (checks) {
            var self = this;
            var html = '';
            var hasErrors = false;
            var hasWarnings = false;

            $.each(checks, function (idx, check) {
                if (check.status === 'error') hasErrors = true;
                if (check.status === 'warning') hasWarnings = true;
            });

            var bannerClass = hasErrors ? 'error' : (hasWarnings ? 'warning' : 'success');
            var bannerTitle = hasErrors ? 'Issues Found' : (hasWarnings ? 'Warnings Found' : 'All Systems OK');
            var bannerMsg = hasErrors ? 'Critical issues found in your search index.' : 
                           (hasWarnings ? 'Some aspects of your index require attention.' : 
                           'Your search index is properly synchronized.');

            // Status Banner
            html += '<div class="sj-card sj-result-card ' + bannerClass + '">';
            html += '  <div class="sj-result-icon ' + bannerClass + '">';
            if (bannerClass === 'success') {
                html += '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
            } else if (bannerClass === 'warning') {
                html += '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
            } else {
                html += '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
            }
            html += '  </div>';
            html += '  <div class="sj-result-content">';
            html += '    <h3 class="sj-result-title">' + bannerTitle + '</h3>';
            html += '    <p class="sj-result-message">' + bannerMsg + '</p>';
            html += '  </div>';
            html += '</div>';

            // Individual Checks
            html += '<div class="sj-results-grid">';
            $.each(checks, function (idx, check) {
                var statusClass = check.status;
                var iconSvg = '';
                
                if (statusClass === 'success') {
                    iconSvg = '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
                } else if (statusClass === 'warning') {
                    iconSvg = '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
                } else {
                    iconSvg = '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
                }

                html += '<div class="sj-result-card ' + statusClass + '">';
                html += '  <div class="sj-result-icon ' + statusClass + '">' + iconSvg + '</div>';
                html += '  <div class="sj-result-content">';
                html += '    <h4 class="sj-result-title">' + self.escapeHtml(check.title) + '</h4>';
                html += '    <p class="sj-result-message">' + self.escapeHtml(check.message) + '</p>';
                html += '  </div>';
                html += '</div>';
            });
            html += '</div>';

            $('#health-empty').addClass('hidden');
            $('#health-results').html(html).removeClass('hidden');
        },

        showError: function (message) {
            var html = '<div class="sj-card sj-result-card error">';
            html += '  <div class="sj-result-icon error">';
            html += '<svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
            html += '  </div>';
            html += '  <div class="sj-result-content">';
            html += '    <h4 class="sj-result-title">Scan Failed</h4>';
            html += '    <p class="sj-result-message">' + this.escapeHtml(message) + '</p>';
            html += '  </div>';
            html += '</div>';

            $('#health-empty').addClass('hidden');
            $('#health-results').html(html).removeClass('hidden');
        },

        escapeHtml: function (text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    $(document).ready(function () {
        IndexHealth.init();
    });

})(jQuery);
