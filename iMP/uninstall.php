<?php
/**
 * iMP uninstall cleanup.
 * Generated content, settings, history and queue tables are intentionally preserved.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
wp_clear_scheduled_hook( 'jmpai_process_queue' );
delete_transient( 'jmpai_queue_worker_lock' );
