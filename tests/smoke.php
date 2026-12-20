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
function current_user_can( $cap, $id ) { return in_array( array( $cap, $id ), $GLOBALS['caps'], true ); }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_content' => '<p>original</p>', 'post_type' => 'post' ); }
function get_term( $id ) { return (object) array( 'term_id' => $id, 'description' => 'original', 'taxonomy' => 'category' ); }
function get_post_field( $field, $id, $context ) { return '<p>original</p>'; }
function get_post_meta( $id, $key, $single ) { return ''; }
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
