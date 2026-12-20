<?php
// This file is loaded by WP-CLI only in the disposable integration environment.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'JMPAI_DB_VERSION' ) ) { throw new RuntimeException( 'Isolated WordPress plugin boot required' ); }
global $wpdb;
foreach ( array( 'history', 'queue', 'links', 'content_versions', 'gsc_reports' ) as $suffix ) {
    $table = JMPAI_DB::table( $suffix );
    if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { throw new RuntimeException( 'Table missing: ' . $suffix ); }
    echo "PASS: table $suffix exists\n";
}
if ( JMPAI_DB_VERSION !== get_option( 'jmpai_db_version' ) ) { throw new RuntimeException( 'Wrong DB schema version' ); }
if ( JMPAI_GSC_Monitor::enabled() || wp_next_scheduled( JMPAI_GSC_Monitor::HOOK ) ) { throw new RuntimeException( 'Monitor should be disabled by default' ); }
$id = wp_insert_post( array( 'post_title' => 'Fixture', 'post_content' => '<p>Fixture content.</p>', 'post_status' => 'draft' ), true );
if ( is_wp_error( $id ) ) { throw new RuntimeException( 'Fixture write failed' ); }
$result = JMPAI_Optimizer::apply( $id, array( 'title' => 'Fixture edited' ) );
if ( is_wp_error( $result ) || empty( $result['version_id'] ) ) { throw new RuntimeException( 'Audit write failed' ); }
$row = JMPAI_Content_Versions::get( $result['version_id'] );
if ( ! $row || 'changed' !== $row->status ) { throw new RuntimeException( 'Audit verification failed' ); }
echo "PASS: real WordPress edit and content version snapshot\n";
