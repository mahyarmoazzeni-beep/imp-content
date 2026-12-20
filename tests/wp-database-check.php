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

// Real WP option storage and OAuth property selection; outbound Google responses are fixtures.
$fixture = array( 'refresh' => 'fixture-only-token', 'property' => '' );
$sealed = JMPAI_GSC_OAuth::seal( $fixture );
if ( ! $sealed || false !== strpos( $sealed, 'fixture-only-token' ) || $fixture !== JMPAI_GSC_OAuth::open( $sealed ) || array() !== JMPAI_GSC_OAuth::open( substr( $sealed, 0, -4 ) . 'AAAA' ) ) { throw new RuntimeException( 'OAuth encrypted option verification failed' ); }
update_option( JMPAI_GSC_OAuth::CLIENT, JMPAI_GSC_OAuth::seal( array( 'id' => 'fixture-only-client', 'secret' => 'fixture-only-secret' ) ), false );
update_option( JMPAI_GSC_OAuth::CONNECTION, $sealed, false );
$http = function( $pre, $args, $url ) {
    if ( 'https://oauth2.googleapis.com/token' === $url ) { $data = array( 'access_token' => 'fixture-only-access', 'scope' => JMPAI_GSC::SCOPE ); }
    elseif ( 'https://www.googleapis.com/webmasters/v3/sites' === $url ) { $data = array( 'siteEntry' => array( array( 'siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner' ), array( 'siteUrl' => 'https://example.com/other/', 'permissionLevel' => 'siteUnverifiedUser' ) ) ); }
    else { throw new RuntimeException( 'Unexpected network request in OAuth fixture' ); }
    return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
};
add_filter( 'pre_http_request', $http, 10, 3 );
if ( array( 'sc-domain:example.com' => 'siteOwner' ) !== JMPAI_GSC_OAuth::properties() || ! is_wp_error( JMPAI_GSC_OAuth::select( 'https://example.com/other/' ) ) || true !== JMPAI_GSC_OAuth::select( 'sc-domain:example.com' ) || 'sc-domain:example.com' !== JMPAI_GSC::property() || ! JMPAI_GSC::configured() ) { throw new RuntimeException( 'OAuth property grants verification failed' ); }
if ( true !== JMPAI_GSC_OAuth::disconnect() || JMPAI_GSC::configured() ) { throw new RuntimeException( 'OAuth disconnect failed' ); }
remove_filter( 'pre_http_request', $http, 10 );
delete_option( JMPAI_GSC_OAuth::CLIENT ); delete_option( JMPAI_GSC_OAuth::CONNECTION );
echo "PASS: encrypted OAuth storage, read-only property listing/selection, disconnect (mock Google responses)\n";
foreach ( array( 'render_gsc' => 'اتصال با حساب Google', 'render_serp_review' => 'باز کردن Google', 'render_content_versions' => 'وضعیت ساختار دیتابیس' ) as $method => $marker ) {
    // Configure OAuth fixture so the connect button is rendered without network.
    update_option( JMPAI_GSC_OAuth::CLIENT, JMPAI_GSC_OAuth::seal( array( 'id' => 'fixture-only-client', 'secret' => 'fixture-only-secret' ) ), false );
    ob_start(); JMPAI_Admin::instance()->$method(); $html = ob_get_clean();
    if ( false === strpos( $html, $marker ) || false === strpos( $html, 'jmpai-studio jmpai-module' ) ) { throw new RuntimeException( 'Admin screen missing: ' . $method ); }
}
delete_option( JMPAI_GSC_OAuth::CLIENT );
echo "PASS: new admin templates render on real WordPress\n";
