/**
 * WP Archiver Modern Frontend Script
 * Thin orchestrator combining ordered browser modules from window.WpArchiverParts
 */

(function($) {
    'use strict';

    const parts = window.WpArchiverParts || {};

    const Archiver = Object.assign(
        {
            config: {
                checkInterval: 3000,
                maxChecks: 20,
                fadeInDuration: 300,
                cachePrefix: 'archiver_cache_',
                debounceDelay: 300,
                retryDelay: 1000,
                maxRetries: 3
            },

            currentService: null,
            serviceCheckTimers: {},
            loadingCache: {},

            init: function() {
                $(document).ready(() => {
                    this.initMetabox();
                    this.initAdminBar();
                    this.initAdminPage();
                    this.initLazyLoading();
                    this.initServiceChecks();
                    this.addNotificationStyles();
                });
            }
        },
        parts.cacheAndUtils || {},
        parts.snapshotsApi || {},
        parts.uiControllers || {}
    );

    // Global error handling
    $(document).ajaxError(function(event, xhr, settings, error) {
        if (settings.url && settings.url.includes('archiver')) {
            console.error('Archiver AJAX Error:', {
                url: settings.url,
                status: xhr.status,
                error: error,
                response: xhr.responseText
            });
        }
    });

    // Initialize when DOM is ready
    Archiver.init();

    // Expose to global scope
    window.WPArchiver = Archiver;

    // Cleanup on page unload
    $(window).on('beforeunload', function() {
        // Clean old cache entries before leaving
        if (Archiver.isStorageAvailable()) {
            Archiver.cleanOldCache();
        }
    });

})(jQuery);
