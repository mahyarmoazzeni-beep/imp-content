<?php
// Lightweight isolated regression checks: these stubs are not WordPress integration tests.
define( 'ABSPATH', __DIR__ );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
$GLOBALS['caps'] = array();
function current_user_can( $cap, $id = null ) { return in_array( array( $cap, $id ), $GLOBALS['caps'], true ); }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_title' => $GLOBALS['post_write']['post_title'] ?? 'Original', 'post_excerpt' => '', 'post_content' => '<p>original</p>', 'post_type' => 'post' ); }
function get_term( $id ) { return (object) array( 'term_id' => $id, 'name' => $GLOBALS['term_write']['name'] ?? 'Original', 'description' => 'original', 'taxonomy' => 'category' ); }
function get_post_field( $field, $id, $context ) { return '<p>original</p>'; }
function get_post_meta( $id, $key, $single ) { return ''; }
function get_term_meta( $id, $key, $single ) { return ''; }
function get_current_user_id() { return 7; }
function current_time( $type ) { return '2026-01-01 00:00:00'; }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
class Fake_Version_DB {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $rows = array();
    public $fail_insert = false;
    public $fail_update = false;
    public function insert( $table, $data, $formats ) {
        if ( $this->fail_insert ) { return false; }
        $this->insert_id++;
        $this->rows[ $this->insert_id ] = $data + array( 'id' => $this->insert_id );
        return 1;
    }
    public function update( $table, $data, $where, $formats, $where_formats ) {
        if ( $this->fail_update ) { return false; }
        $this->rows[ $where['id'] ] = array_merge( $this->rows[ $where['id'] ], $data );
        return 1;
    }
    public function prepare( $query, $id ) { return $id; }
    public function get_row( $id ) { return isset( $this->rows[ $id ] ) ? (object) $this->rows[ $id ] : null; }
}
$GLOBALS['wpdb'] = new Fake_Version_DB();
require __DIR__ . '/../iMP/includes/class-jmpai-db.php';
require __DIR__ . '/../iMP/includes/class-jmpai-content-versions.php';
function sanitize_text_field( $value ) { return $value; }
function sanitize_textarea_field( $value ) { return $value; }
function update_post_meta( $id, $key, $value ) { throw new RuntimeException( 'Unexpected write to post meta' ); }
function update_term_meta( $id, $key, $value ) { throw new RuntimeException( 'Unexpected write to term meta' ); }
function wp_update_post( $args, $error ) { $GLOBALS['post_write'] = $args; return $args['ID']; }
function wp_update_term( $id, $taxonomy, $args ) { $GLOBALS['term_write'] = $args; return array( 'term_id' => $id ); }
require __DIR__ . '/../iMP/includes/class-jmpai-optimizer.php';
require __DIR__ . '/../iMP/includes/class-jmpai-site-scanner.php';
require __DIR__ . '/../iMP/includes/class-jmpai-scorer.php';
function check( $ok, $name ) {
    if ( ! $ok ) { fwrite( STDERR, "FAIL: $name\n" ); exit( 1 ); }
    echo "PASS: $name\n";
}
$denied = JMPAI_Optimizer::apply( 12, array( 'topic' => 'new' ) );
check( is_wp_error( $denied ) && 'jmpai_forbidden_target' === $denied->get_error_code(), 'Reject post edit without object capability' );
$denied = JMPAI_Optimizer::apply( 'term:12', array( 'topic' => 'new' ) );
check( is_wp_error( $denied ) && 'jmpai_forbidden_target' === $denied->get_error_code(), 'Reject category edit without object capability' );
$invalid = JMPAI_Optimizer::apply( 0, array() );
check( is_wp_error( $invalid ) && 'jmpai_invalid_target' === $invalid->get_error_code(), 'Reject empty target' );
$GLOBALS['caps'] = array( array( 'edit_post', 12 ), array( 'edit_term', 12 ) );
$allowed = JMPAI_Optimizer::apply( 12, array( 'title' => 'Updated' ) );
check( ! is_wp_error( $allowed ) && $allowed['success'] && 'Updated' === $GLOBALS['post_write']['post_title'], 'Authorized post edit still works' );
$allowed = JMPAI_Optimizer::apply( 'term:12', array( 'title' => 'Updated' ) );
check( ! is_wp_error( $allowed ) && $allowed['success'] && 'Updated' === $GLOBALS['term_write']['name'], 'Authorized category edit still works' );
check( 1.0 === JMPAI_Site_Scanner::similarity( 'پمپ صنعتی', 'پمپ صنعتي' ), 'Persian and Arabic Yeh normalize consistently' );
check( 0.0 === JMPAI_Site_Scanner::similarity( '', 'پمپ' ), 'Empty similarity input' );
$score = JMPAI_Scorer::score( array() );
check( $score['total'] >= 0 && $score['total'] <= 100 && ! $score['passed'], 'Empty content score stays bounded and fails quality threshold' );

check( 2 === count( $wpdb->rows ), 'Unauthorized and invalid operations create no audit rows' );
$record = $wpdb->rows[1];
check( 'changed' === $record['status'] && array( 'title' ) === json_decode( $record['changed_fields'], true ), 'Audit identifies actual changed field' );
check( 'Original' === json_decode( $record['before_json'], true )['title'] && 'Updated' === json_decode( $record['after_json'], true )['title'], 'Audit persists before and after stored title' );
check( 'category' === $wpdb->rows[2]['target_type'] && 'changed' === $wpdb->rows[2]['status'], 'Category audit uses its own target type' );
check( null === JMPAI_Content_Versions::get( 1 ), 'Audit detail requires admin capability' );
$GLOBALS['caps'][] = array( 'manage_options', null );
check( 1 === JMPAI_Content_Versions::get( 1 )->id, 'Admin with object capability can read audit' );
$GLOBALS['caps'] = array( array( 'manage_options', null ) );
check( null === JMPAI_Content_Versions::get( 1 ), 'Admin without target capability cannot read audit' );
$GLOBALS['caps'][] = array( 'edit_post', 12 );
$previous = $GLOBALS['post_write'];
$wpdb->fail_insert = true;
$blocked = JMPAI_Optimizer::apply( 12, array( 'title' => 'Blocked' ) );
check( is_wp_error( $blocked ) && 'jmpai_version_save_failed' === $blocked->get_error_code() && $previous === $GLOBALS['post_write'], 'Snapshot write failure blocks mutation' );
$wpdb->fail_insert = false;
$failure = JMPAI_Content_Versions::run( 'post', 12, function() { $GLOBALS['post_write']['post_title'] = 'Partial'; return new WP_Error( 'failed' ); } );
check( is_wp_error( $failure ) && 'failed' === $wpdb->rows[3]['status'] && array( 'title' ) === json_decode( $wpdb->rows[3]['changed_fields'], true ), 'Failure with partial mutation records observed differences' );
$unchanged = JMPAI_Content_Versions::run( 'post', 12, function() { return array( 'success' => true ); } );
check( 'unchanged' === $wpdb->rows[4]['status'], 'Unchanged snapshot is not reported as edited' );
$wpdb->fail_update = true;
$incomplete = JMPAI_Optimizer::apply( 12, array( 'title' => 'Unrecorded after' ) );
check( 'pending' === $wpdb->rows[5]['status'] && ! empty( $incomplete['notice'] ), 'Final snapshot failure preserves pending record and warns operator' );

// Search Console tests use a mocked WordPress HTTP transport; no real credentials or network calls.
require __DIR__ . '/../iMP/includes/class-jmpai-gsc.php';
function wp_remote_retrieve_response_code( $response ) { return $response['status']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }
function wp_remote_post( $url, $args ) {
    $GLOBALS['gsc_requests'][] = array( $url, $args );
    if ( empty( $GLOBALS['gsc_responses'] ) ) { throw new RuntimeException( 'Unexpected network request' ); }
    return array_shift( $GLOBALS['gsc_responses'] );
}
function fake_response( $status, $body ) { return array( 'status' => $status, 'body' => json_encode( $body ) ); }
function gsc_row( $key, $clicks, $impressions, $position ) { return array( 'keys' => array( $key ), 'clicks' => $clicks, 'impressions' => $impressions, 'position' => $position ); }
$dates = JMPAI_GSC::periods( 7, new DateTimeImmutable( '2026-01-10', new DateTimeZone( 'America/Los_Angeles' ) ) );
check( array( 'startDate' => '2026-01-01', 'endDate' => '2026-01-07' ) === $dates['current'] && array( 'startDate' => '2025-12-25', 'endDate' => '2025-12-31' ) === $dates['previous'], 'GSC equal non-overlapping inclusive windows across year boundary' );
check( is_wp_error( JMPAI_GSC::periods( 0 ) ), 'GSC invalid date window rejected' );
check( JMPAI_GSC::valid_page( 'https://example.com/abc?q=a' ) && ! JMPAI_GSC::valid_page( 'file:///etc/passwd' ) && ! JMPAI_GSC::valid_page( 'https://user:pass@example.com/' ), 'GSC validates exact page URL' );
$comparison = JMPAI_GSC::compare( array( gsc_row( 'drop', 20, 200, 8 ), gsc_row( 'missing', 4, 200, 7 ), gsc_row( 'ctr', 1, 200, 7 ) ), array( gsc_row( 'drop', 40, 300, 6 ), gsc_row( 'ctr', 1, 200, 7 ) ) );
check( 'decline' === $comparison[0]['reason'] && -20.0 === $comparison[0]['delta_clicks'], 'GSC decline prioritization uses observed comparable rows' );
check( 'ctr' === $comparison[1]['reason'] && 0.5 === $comparison[1]['current']['ctr'], 'GSC CTR is derived as percentage' );
check( 'missing' === $comparison[2]['reason'] && null === $comparison[2]['delta_clicks'] && null === $comparison[2]['previous'], 'GSC absent rows remain unknown' );
define( 'JMPAI_GSC_CLIENT_ID', 'fixture-client' );
define( 'JMPAI_GSC_CLIENT_SECRET', 'fixture-secret' );
define( 'JMPAI_GSC_REFRESH_TOKEN', 'fixture-refresh' );
define( 'JMPAI_GSC_PROPERTY', 'sc-domain:example.com' );
$GLOBALS['gsc_requests'] = array();
$GLOBALS['caps'] = array();
check( is_wp_error( JMPAI_GSC::report( 7 ) ) && ! $GLOBALS['gsc_requests'], 'GSC denies non-admin before network request' );
$GLOBALS['caps'][] = array( 'manage_options', null );
$GLOBALS['gsc_responses'] = array( fake_response( 200, array( 'access_token' => 'fixture-access', 'scope' => JMPAI_GSC::SCOPE ) ), fake_response( 200, array( 'rows' => array( gsc_row( 'pump', 4, 200, 8 ) ) ) ), fake_response( 200, array() ) );
$report = JMPAI_GSC::report( 28, 'https://example.com/pump/' );
check( ! is_wp_error( $report ) && 3 === count( $GLOBALS['gsc_requests'] ) && 1 === $report['current_count'] && 0 === $report['previous_count'], 'GSC refresh token and two query requests; empty response is valid' );
$req = $GLOBALS['gsc_requests'][1]; $body = json_decode( $req[1]['body'], true );
check( 'https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.com/searchAnalytics/query' === $req[0] && 'Bearer fixture-access' === $req[1]['headers']['Authorization'] && 0 === $req[1]['redirection'] && array( 'query' ) === $body['dimensions'] && 'final' === $body['dataState'] && 'https://example.com/pump/' === $body['dimensionFilterGroups'][0]['filters'][0]['expression'], 'GSC fixed endpoint, no redirects and exact-page query filter' );
$GLOBALS['gsc_requests'] = array();
$GLOBALS['gsc_responses'] = array( fake_response( 200, array( 'access_token' => 'fixture-access', 'scope' => 'https://www.googleapis.com/auth/webmasters' ) ) );
check( is_wp_error( JMPAI_GSC::report( 7 ) ) && 1 === count( $GLOBALS['gsc_requests'] ), 'GSC rejects write scope before analytics requests' );
$GLOBALS['gsc_requests'] = array();
$GLOBALS['gsc_responses'] = array( fake_response( 403, array( 'error_description' => 'fixture-secret' ) ) );
check( is_wp_error( JMPAI_GSC::report( 7 ) ) && 1 === count( $GLOBALS['gsc_requests'] ), 'GSC token error stops query pipeline' );

// Archive tests use an isolated fake table; no MySQL or Google services are called.
require __DIR__ . '/../iMP/includes/class-jmpai-gsc-reports.php';
class Fake_GSC_Archive_DB {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $rows = array();
    public $fail_insert = false;
    public $queries = 0;
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_var( $prepared ) {
        $this->queries++;
        foreach ( $this->rows as $id => $r ) { if ( $r['report_hash'] === $prepared[1][0] && $r['property_hash'] === $prepared[1][1] ) { return $id; } }
        return null;
    }
    public function insert( $table, $data, $formats ) {
        if ( $this->fail_insert ) { return false; }
        $this->insert_id++;
        $this->rows[ $this->insert_id ] = $data + array( 'id' => $this->insert_id );
        return 1;
    }
    public function get_row( $prepared ) {
        $this->queries++;
        $r = $this->rows[ $prepared[1][0] ] ?? null;
        return $r && $r['property_hash'] === $prepared[1][1] ? (object) $r : null;
    }
    public function get_results( $prepared ) {
        $this->queries++;
        return array_values( array_map( function( $row ) { return (object) $row; }, array_filter( $this->rows, function( $row ) use ( $prepared ) { return $row['property_hash'] === $prepared[1][0]; } ) ) );
    }
}
check( 'high' === $comparison[0]['priority'] && 'low' === $comparison[1]['priority'] && 'unknown' === $comparison[2]['priority'], 'GSC review tiers are explicit and unknown rows are unranked' );
$GLOBALS['wpdb'] = new Fake_GSC_Archive_DB();
$archive_report = array( 'periods' => $dates, 'rows' => $comparison, 'current_count' => 3, 'previous_count' => 2 );
$GLOBALS['caps'] = array();
check( is_wp_error( JMPAI_GSC_Reports::save( $archive_report, '', 7 ) ) && ! $wpdb->rows && ! $wpdb->queries, 'Archive denies unauthorized save before DB access' );
check( null === JMPAI_GSC_Reports::get( 1 ) && array() === JMPAI_GSC_Reports::recent(), 'Archive denies unauthorized reads' );
$GLOBALS['caps'][] = array( 'manage_options', null );
$archive_report['raw_response'] = 'fixture-secret-not-allowed';
$saved = JMPAI_GSC_Reports::save( $archive_report, '', 7 );
check( ! is_wp_error( $saved ) && 1 === $saved['id'] && ! $saved['duplicate'], 'Archive stores first report' );
check( false === strpos( $wpdb->rows[1]['report_json'], 'fixture-secret-not-allowed' ), 'Archive excludes raw response fields' );
$same = JMPAI_GSC_Reports::save( $archive_report, '', 7 );
check( $same['duplicate'] && 1 === $same['id'] && 1 === count( $wpdb->rows ), 'Identical archive save is idempotent' );
$archive_report['rows'][0]['delta_clicks'] = -21;
$changed = JMPAI_GSC_Reports::save( $archive_report, '', 7 );
check( ! $changed['duplicate'] && 2 === $changed['id'] && 2 === count( $wpdb->rows ), 'Changed report retains earlier snapshot' );
$request_count = count( $GLOBALS['gsc_requests'] );
$read = JMPAI_GSC_Reports::get( 1 );
check( 1 === $read['id'] && -20 === $read['report']['rows'][0]['delta_clicks'] && $request_count === count( $GLOBALS['gsc_requests'] ), 'Archived report reads persisted values without Google request' );
$wpdb->rows[1]['property_hash'] = hash( 'sha256', 'sc-domain:other.example' );
check( null === JMPAI_GSC_Reports::get( 1 ) && 1 === count( JMPAI_GSC_Reports::recent() ), 'Archive reads isolated by current property' );
$wpdb->fail_insert = true;
$archive_report['rows'][0]['delta_clicks'] = -22;
$failed = JMPAI_GSC_Reports::save( $archive_report, '', 7 );
check( is_wp_error( $failed ) && 'jmpai_gsc_archive_failed' === $failed->get_error_code(), 'Archive write failure returns error without claiming success' );

// Monitor, SERP and editorial audit regression tests; still no real external HTTP requests.
require __DIR__ . '/../iMP/includes/class-jmpai-gsc-monitor.php';
require __DIR__ . '/../iMP/includes/class-jmpai-editorial-audit.php';
require __DIR__ . '/../iMP/includes/class-jmpai-serp-review.php';
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['monitor_options'] = array(); $GLOBALS['monitor_cron'] = false; $GLOBALS['monitor_schedule'] = array(); $GLOBALS['monitor_transients'] = array();
function get_option( $key, $default = false ) { return $GLOBALS['monitor_options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['monitor_options'][ $key ] = $value; return true; }
function wp_doing_cron() { return $GLOBALS['monitor_cron']; }
function wp_next_scheduled( $hook ) { return $GLOBALS['monitor_schedule'][ $hook ] ?? false; }
function wp_schedule_event( $ts, $repeat, $hook ) { $GLOBALS['monitor_schedule'][ $hook ] = $ts; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['monitor_schedule'][ $hook ] ); }
function get_transient( $key ) { return $GLOBALS['monitor_transients'][ $key ] ?? false; }
function set_transient( $key, $v, $ttl ) { $GLOBALS['monitor_transients'][ $key ] = $v; }
function delete_transient( $key ) { unset( $GLOBALS['monitor_transients'][ $key ] ); }
check( ! JMPAI_GSC_Monitor::enabled(), 'Monitor is off by default' );
check( true === JMPAI_GSC_Monitor::configure( true ) && wp_next_scheduled( JMPAI_GSC_Monitor::HOOK ), 'Admin opt-in schedules daily monitor' );
$GLOBALS['gsc_requests'] = array(); $GLOBALS['caps'] = array();
JMPAI_GSC_Monitor::run();
check( ! $GLOBALS['gsc_requests'], 'Monitor refuses ordinary non-cron invocation' );
$GLOBALS['monitor_cron'] = true;
$GLOBALS['wpdb'] = new Fake_GSC_Archive_DB();
$GLOBALS['gsc_responses'] = array( fake_response( 200, array( 'access_token' => 'fixture-access', 'scope' => JMPAI_GSC::SCOPE ) ), fake_response( 200, array( 'rows' => array( gsc_row( 'https://example.com/a', 10, 200, 8 ) ) ) ), fake_response( 200, array( 'rows' => array( gsc_row( 'https://example.com/a', 35, 300, 6 ) ) ) ) );
JMPAI_GSC_Monitor::run();
check( 1 === count( $wpdb->rows ) && ! empty( get_option( 'jmpai_gsc_monitor_last' )['ok'] ), 'Cron records successful read-only report' );
check( ! JMPAI_GSC_Monitor::in_context() && is_wp_error( JMPAI_GSC::report( 7 ) ), 'Cron authorization is confined to monitor callback' );
$GLOBALS['monitor_cron'] = false; $GLOBALS['caps'][] = array( 'manage_options', null );
check( 1 === count( JMPAI_GSC_Monitor::suggestions() ), 'Monitoring produces a read-only prioritized suggestion' );
check( true === JMPAI_GSC_Monitor::configure( false ) && ! wp_next_scheduled( JMPAI_GSC_Monitor::HOOK ), 'Opt-out clears scheduled monitor' );
$organic = JMPAI_Serp_Review::organic( array( 'organic_results' => array( array( 'position' => 2, 'link' => 'https://example.com/b', 'title' => 'B' ), array( 'position' => 1, 'link' => 'https://example.com/a', 'title' => '<b>A</b>' ), array( 'position' => 11, 'link' => 'https://example.com/c', 'title' => 'C' ), array( 'position' => 3, 'link' => 'javascript:alert(1)', 'title' => 'Bad' ) ) ) );
check( 2 === count( $organic ) && 1 === $organic[0]['position'] && 'A' === $organic[0]['title'], 'SERP keeps only valid top-ten organic positions and strips HTML' );
define( 'JMPAI_SERPAPI_KEY', 'fixture-serp-key' );
function wp_remote_get( $url, $args ) { return wp_remote_post( $url, $args ); }
function wp_safe_remote_get( $url, $args ) { return wp_remote_post( $url, $args ); }
function wp_remote_retrieve_header( $r, $key ) { return 'text/html; charset=UTF-8'; }
$GLOBALS['gsc_responses'] = array( fake_response( 200, array( 'organic_results' => array( array( 'position' => 1, 'link' => 'https://example.com/a', 'title' => 'Example' ) ) ) ) );
$GLOBALS['gsc_requests'] = array();
$sr = JMPAI_Serp_Review::search( 'pump', 'ir', 'fa' );
check( ! is_wp_error( $sr ) && 1 === count( $sr['results'] ) && 0 === $GLOBALS['gsc_requests'][0][1]['redirection'] && 0 === strpos( $GLOBALS['gsc_requests'][0][0], 'https://serpapi.com/search.json?' ), 'SERP provider request uses exact endpoint and no redirects' );
$html = '<html><head><title>پمپ صنعتی</title><meta name="description" content="توضیح"><script type="application/ld+json">{"@graph":[{"@type":"Article"}]}</script></head><body><h1>عنوان</h1><p>پاسخ مستقیم</p><h2>کاربرد</h2><img src="a.png"><img src="b.png" alt=""><a href="https://source.example/a">منبع</a></body></html>';
$f = JMPAI_Editorial_Audit::extract( $html, 'https://example.com/a' );
check( ! is_wp_error( $f ) && 'پمپ صنعتی' === $f['title'] && 1 === $f['missing_alt'] && 1 === $f['h1_count'] && array( 'Article' ) === $f['schema_types'] && array( 'source.example' ) === $f['external_domains'], 'HTML audit extracts observed evidence and preserves legitimate empty alt' );
check( is_wp_error( JMPAI_Editorial_Audit::for_post( 12 ) ), 'Editorial audit denies access without object edit capability' );

$urls = implode( "\n", array_map( function( $n ) { return 'https://example.com/result-' . $n; }, range( 1, 10 ) ) );
$manual = JMPAI_Serp_Review::import( $urls, 'pump', 'ir', 'fa' );
check( ! is_wp_error( $manual ) && 'manual' === $manual['source'] && 10 === count( $manual['results'] ) && 10 === $manual['results'][9]['position'], 'Manual SERP imports ten observed URLs in supplied order' );
check( is_wp_error( JMPAI_Serp_Review::import( $urls . "\nhttps://example.com/extra", 'pump', 'ir', 'fa' ) ) && is_wp_error( JMPAI_Serp_Review::import( "https://example.com/a\nhttps://example.com/a", 'pump', 'ir', 'fa' ) ), 'Manual SERP rejects more than ten and duplicate URLs' );
check( is_wp_error( JMPAI_Serp_Review::import( 'file:///etc/passwd', 'pump', 'ir', 'fa' ) ), 'Manual SERP rejects unsafe URL types' );
