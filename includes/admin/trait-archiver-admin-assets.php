<?php
/**
 * WP Archiver Admin Page Inline Styles and Scripts Trait
 */

if (!defined('ABSPATH')) {
    exit;
}

trait Archiver_Admin_Assets_Trait {
    private function render_admin_page_assets() {
        ?>
        <style>
        /* Card Style */
        .card {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-radius: 4px;
            max-width: unset;
            margin-top: 20px;
            padding: 20px;
        }

        .archiver-version {
            font-size: 13px;
            padding-left: 10px;
            color: #666;
        }

        /* Tabs Style */
        .archiver-settings-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            border-bottom: 1px solid #c3c4c7;
            margin-bottom: 20px;
        }

        .settings-tab {
            padding: 8px 16px;
            border: none;
            background: none;
            cursor: pointer;
            font-size: 14px;
            border-bottom: 2px solid transparent;
        }

        .settings-tab.active {
            border-bottom: 2px solid #007cba;
            font-weight: 600;
            background: #f0f0f1;
        }

        .settings-tab:hover:not(.active) {
            background: #f0f0f1;
            border-bottom-color: #dcdcde;
        }

        /* Switch Style */
        .switch {
            position: relative;
            display: inline-block;
            width: 40px;
            height: 20px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 20px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 14px;
            width: 14px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #2196F3;
        }

        input:checked + .slider:before {
            transform: translateX(20px);
        }

        /* Service Status */
        .service-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #ccc;
        }

        .service-status.online .status-dot {
            background: #46b450;
        }

        .service-status.offline .status-dot {
            background: #dc3232;
        }

        /* Notice Style */
        .notice {
            padding: 8px 12px;
            border-radius: 3px;
        }

        .notice-success {
            background-color: #dff0d8;
            border-left: 4px solid #46b450;
        }

        .notice-error {
            background-color: #f2dede;
            border-left: 4px solid #dc3232;
        }

        /* Tools Grid */
        .archiver-tools-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 15px;
        }

        .tool-section {
            background: #f0f0f1;
            padding: 15px;
            border-radius: 4px;
        }

        .tool-section h4 {
            margin-top: 0;
            margin-bottom: 10px;
            font-size: 14px;
            font-weight: 600;
        }

        /* Queue Status */
        .queue-status {
            background: #f0f0f1;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }

        .queue-list {
            max-height: 200px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ddd;
            padding: 10px;
            margin-top: 10px;
            border-radius: 4px;
        }

        .queue-list ul {
            margin: 0;
            padding-left: 20px;
        }

        .queue-list li {
            margin: 5px 0;
            word-break: break-all;
        }

        /* Form table */
        .form-table th {
            width: 200px;
            font-weight: 600;
        }

        /* Responsive */
        @media (max-width: 782px) {
            .archiver-tools-grid {
                grid-template-columns: 1fr;
            }

            .archiver-settings-tabs {
                flex-direction: column;
            }

            .settings-tab {
                width: 100%;
                text-align: left;
            }
        }
        </style>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Tab switching
            $('.settings-tab').on('click', function() {
                $('.settings-tab').removeClass('active');
                $(this).addClass('active');
                var tab = $(this).data('tab');
                $('.settings-section').hide();
                $('.settings-section[data-section="' + tab + '"]').show();
            });

            // Service status checking
            function checkServiceStatus() {
                $('.service-status').each(function() {
                    var $status = $(this);
                    var serviceId = $status.attr('id').replace('status-', '');

                    // Simulate service check
                    setTimeout(function() {
                        $status.addClass('online');
                        $status.find('.status-text').text('<?php _e('Online', 'archiver'); ?>');
                    }, 1000);
                });
            }

            checkServiceStatus();

            // Test service button
            $('.test-service').on('click', function() {
                var $button = $(this);
                var service = $button.data('service');
                var originalText = $button.text();

                $button.prop('disabled', true).text('<?php _e('Testing...', 'archiver'); ?>');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'archiver_test_service',
                        service: service,
                        nonce: '<?php echo wp_create_nonce('archiver_admin_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#service-status')
                                .removeClass('notice-error')
                                .addClass('notice-success')
                                .text(response.data.message)
                                .show()
                                .delay(3000)
                                .fadeOut();
                        } else {
                            $('#service-status')
                                .removeClass('notice-success')
                                .addClass('notice-error')
                                .text(response.data || '<?php _e('Test failed', 'archiver'); ?>')
                                .show();
                        }
                    },
                    complete: function() {
                        $button.prop('disabled', false).text(originalText);
                    }
                });
            });
        });
        </script>
        <?php
    }
}
