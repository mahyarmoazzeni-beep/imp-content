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
