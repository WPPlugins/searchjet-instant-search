jQuery(function ($) {

    window.SearchJetUI = window.SearchJetUI || {
        showProgressBar: function () {
            $('#searchjet-progress-container').show();
        },
        updateProgress: function (percent) {
            $('#searchjet-progress-bar')
                .css('width', percent + '%')
                .attr('aria-valuenow', percent)
                .text(Math.round(percent) + '%');
        }
    };

    let offset = 0;
    const batchSize = SearchJetReindex.batchSize;

    function updateProgressBar(percent) {
        if (typeof SearchJetUI !== 'undefined' && SearchJetUI.updateProgress) {
            SearchJetUI.updateProgress(percent);
        }
    }

    function processBatch() {

        $.post(SearchJetReindex.ajax_url, {
            action: 'searchjet_reindex_batch',
            offset: offset,
            limit: batchSize,
            _ajax_nonce: SearchJetReindex.nonce
        }, function (response) {
            if (response.success) {
                offset = response.data.nextOffset;
                const total = response.data.total || 1;
                const progress = Math.min((offset / total) * 100, 100);

                updateProgressBar(progress);
                if (!response.data.done) {
                    processBatch();
                } else {
                    updateProgressBar(100);
                    $('<div class="notice notice-success is-dismissible"><p>Reindexing complete!</p></div>')
                        .insertAfter('#searchjet-progress-container');
                }
            } else {
                //console.error('Reindexing failed:', response);
                $('<div class="notice notice-error is-dismissible"><p>Reindexing failed. Please try again.</p></div>')
                    .insertAfter('#searchjet-progress-container');
            }
        });
    }

    $('#searchjet_reindex').on('click', function (e) {
        e.preventDefault();
        offset = 0;
        if (typeof SearchJetUI !== 'undefined' && SearchJetUI.showProgressBar) {
            SearchJetUI.showProgressBar();
        }
        processBatch();
    });
});

/**
 * Venila Js Script
 */
(()=>{
    /**
     * Host Option
     * @returns 
     */
    const hostedOption = () =>{
        const checkbox = document.querySelector('input[name="searchjet_use_hosted"]');
        if (!checkbox) return;

        const hostedElements = document.querySelectorAll('.searchjet-hosted');
        const selfHostedElements = document.querySelectorAll('.searchjet-self-hosted');

        function toggleHostedOptions() {
            const showHosted = checkbox.checked;

            if (hostedElements.length > 0) {
                hostedElements.forEach(el => {
                    el.style.display = showHosted ? 'table-row' : 'none';
                });
            }

            if (selfHostedElements.length > 0) {
                selfHostedElements.forEach(el => {
                    el.style.display = showHosted ? 'none' : 'table-row';
                });
            }
        }

        // Initial run
        toggleHostedOptions();

        // Watch for checkbox changes
        checkbox.addEventListener('change', toggleHostedOptions);
    }

    document.addEventListener('DOMContentLoaded', function () {
        hostedOption();
    });
})();