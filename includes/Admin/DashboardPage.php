<?php
namespace SearchJet\Admin;

use SearchJet\API\SearchJetRemoteClient;
use SearchJet\Services\PlanManager;
use SearchJet\Services\TaskStatusTracker;
use SearchJet\Automations\Events;

class DashboardPage {

    public static function init(): void {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_head', [self::class, 'hideSecondaryMenuItems']);

        OverviewPage::init();
    }

    public static function hideSecondaryMenuItems(): void {
        ?>
        <style>
        #adminmenu a[href*="page=searchjet-bulk-reindex"],
        #adminmenu a[href*="page=searchjet-index-settings"],
        #adminmenu a[href*="page=searchjet-index-health"],
        #adminmenu a[href*="page=searchjet-automations"],
        #adminmenu a[href*="page=searchjet-task-history"],
        #adminmenu a[href*="page=searchjet-docs"] {
            display: none;
        }
        </style>
        <?php
    }

    public static function registerMenu(): void {
        add_menu_page(
            'SearchJet',
            'SearchJet',
            'manage_options',
            'searchjet',
            [OverviewPage::class, 'render'],
            'dashicons-search',
            56
        );

        add_submenu_page(
            'searchjet',
            __('Overview', 'searchjet-instant-search'),
            __('Overview', 'searchjet-instant-search'),
            'manage_options',
            'searchjet',
            [OverviewPage::class, 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Settings', 'searchjet-instant-search'),
            __('Settings', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-settings',
            ['\SearchJet\Admin\SettingsPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Search UI', 'searchjet-instant-search'),
            __('Search UI', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-search-ui',
            ['\SearchJet\Admin\SearchUIPage', 'render']
        );

        // Indexing only exists in Cloud Mode: WordPress Mode searches the site's own database and has nothing to index.
        if (\SearchJet\Helpers\Mode::is_cloud()) {
            add_submenu_page(
                'searchjet',
                __('Indexing', 'searchjet-instant-search'),
                __('Indexing', 'searchjet-instant-search'),
                'manage_options',
                'searchjet-indexing',
                ['\SearchJet\Admin\IndexingPage', 'render']
            );
        }

        add_submenu_page(
            'searchjet',
            __('Bulk Re-Index', 'searchjet-instant-search'),
            __('Bulk Re-Index', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-bulk-reindex',
            ['\SearchJet\Admin\BulkReindexPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Index Settings', 'searchjet-instant-search'),
            __('Index Settings', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-index-settings',
            ['\SearchJet\Admin\IndexSettingsPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Index Health', 'searchjet-instant-search'),
            __('Index Health', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-index-health',
            ['\SearchJet\Admin\IndexHealthPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Analytics', 'searchjet-instant-search'),
            __('Analytics', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-analytics',
            ['\SearchJet\Admin\EnhancedSettingsPage', 'renderAnalytics']
        );

        add_submenu_page(
            'searchjet',
            __('Automations', 'searchjet-instant-search'),
            __('Automations', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-automations',
            ['\SearchJet\Admin\AutomationPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Task History', 'searchjet-instant-search'),
            __('Task History', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-task-history',
            ['\SearchJet\Admin\TaskHistoryPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Documentation', 'searchjet-instant-search'),
            __('Documentation', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-docs',
            ['\SearchJet\Admin\DocumentationPage', 'render']
        );
    }
}
