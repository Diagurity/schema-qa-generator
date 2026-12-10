<?php
/**
 * テスト用 WordPress 関数スタブ
 *
 * 本プラグインは WP 環境なしの素の PHP（php tests/run.php）で検証する。
 * ここでは本番コードが呼ぶ最小限の WP 関数・定数・`sqg_*` ヘルパ・WP_Post を
 * スタブ定義する。状態は $GLOBALS['sqg_test'] で制御する。
 *
 * 本番の挙動を厳密に再現するものではなく、対象ロジック（分岐・エスケープ・
 * マークアップ生成）を検証できる最小実装に留める。
 */

if ( ! defined( 'ABSPATH' ) )           define( 'ABSPATH', '/tmp/wp/' );
if ( ! defined( 'HOUR_IN_SECONDS' ) )   define( 'HOUR_IN_SECONDS', 3600 );
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) define( 'MINUTE_IN_SECONDS', 60 );

// 本番プラグインの SQG_* 定数（メインファイルは読み込まないのでここで定義）
if ( ! defined( 'SQG_VERSION' ) )    define( 'SQG_VERSION', '1.1.0' );
if ( ! defined( 'SQG_META_KEY' ) )   define( 'SQG_META_KEY', '_sqg_faqs' );
if ( ! defined( 'SQG_OPTION_KEY' ) ) define( 'SQG_OPTION_KEY', 'sqg_settings' );
if ( ! defined( 'SQG_MAX_ROWS' ) )   define( 'SQG_MAX_ROWS', 50 );
if ( ! defined( 'SQG_MAX_Q_LEN' ) )  define( 'SQG_MAX_Q_LEN', 500 );
if ( ! defined( 'SQG_MAX_A_LEN' ) )  define( 'SQG_MAX_A_LEN', 3000 );
if ( ! defined( 'SQG_FILE' ) )       define( 'SQG_FILE', '/tmp/wp/wp-content/plugins/schema-qa-generator/schema-qa-generator.php' );

if ( ! class_exists( 'WP_Post' ) ) {
    class WP_Post {
        public $ID = 0;
        public $post_type = 'post';
        public $post_title = '';
        public $post_status = 'publish';
        public function __construct( array $props = [] ) {
            foreach ( $props as $k => $v ) { $this->$k = $v; }
        }
    }
}

/** テスト状態を既定へ初期化 */
function sqg_test_reset(): void {
    $GLOBALS['sqg_test'] = [
        'is_singular'       => true,
        'post'              => new WP_Post( [ 'ID' => 1, 'post_type' => 'post', 'post_title' => 'テスト投稿' ] ),
        'password_required' => false,
        'target_post_types' => [ 'post', 'page' ],
        'faqs'              => [],   // post_id => [ [question,answer], ... ] または単純配列
        'opt'               => [],   // sqg_get_opt 用
        'permalink'         => 'https://example.com/?p=1',
        'title'             => 'テスト投稿',
        'deactivated'       => [],   // deactivate_plugins の記録: [ [ $plugins, $silent ], ... ]
        'hooks'             => [],   // add_action / add_filter の記録: [ [ $hook, $callback ], ... ]
        'transients'        => [],   // get/set_transient 用: key => value
        'transient_ttls'    => [],   // set_transient の有効期限の記録（呼んだ順）
        'http'              => null, // wp_remote_get が返す応答（null なら WP_Error 相当）
        'http_requests'     => [],   // wp_remote_get の記録: [ [ $url, $args ], ... ]
        'locale'            => 'en_US', // get_user_locale の値
    ];
}
sqg_test_reset();

/* ---- 汎用エスケープ/サニタイズ ---- */
if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_textarea' ) ) {
    function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $s, $d = 'default' ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( '__' ) ) {
    function __( $s, $d = 'default' ) { return (string) $s; }
}
if ( ! function_exists( 'esc_html_e' ) ) {
    function esc_html_e( $s, $d = 'default' ) { echo htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
    function esc_attr__( $s, $d = 'default' ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr_e' ) ) {
    function esc_attr_e( $s, $d = 'default' ) { echo htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( $s, $remove_breaks = false ) {
        $s = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s );
        $s = strip_tags( $s );
        return trim( $s );
    }
}
if ( ! function_exists( 'wp_kses_post' ) ) {
    // テストでは通し（本番は WP のホワイトリストでサニタイズ）
    function wp_kses_post( $s ) { return (string) $s; }
}
if ( ! function_exists( 'absint' ) ) {
    function absint( $n ) { return abs( (int) $n ); }
}
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
}

/* ---- ショートコード/フック（登録だけ記録し、実行はしない） ---- */
if ( ! function_exists( 'add_action' ) ) {
    function add_action( $hook, $cb = null, ...$a ) { $GLOBALS['sqg_test']['hooks'][] = [ $hook, $cb ]; return true; }
}
if ( ! function_exists( 'add_filter' ) ) {
    function add_filter( $hook, $cb = null, ...$a ) { $GLOBALS['sqg_test']['hooks'][] = [ $hook, $cb ]; return true; }
}
if ( ! function_exists( 'add_shortcode' ) ) { function add_shortcode( ...$a ) { return true; } }
if ( ! function_exists( 'shortcode_atts' ) ) {
    function shortcode_atts( $defaults, $atts, $shortcode = '' ) {
        $atts = (array) $atts;
        return array_merge( $defaults, array_intersect_key( $atts, $defaults ) );
    }
}

/* ---- 投稿/環境 ---- */
if ( ! function_exists( 'is_singular' ) ) {
    function is_singular( $t = '' ) { return (bool) ( $GLOBALS['sqg_test']['is_singular'] ?? true ); }
}
if ( ! function_exists( 'get_post' ) ) {
    function get_post( $id = null ) { return $GLOBALS['sqg_test']['post'] ?? null; }
}
if ( ! function_exists( 'get_the_ID' ) ) {
    function get_the_ID() { $p = $GLOBALS['sqg_test']['post'] ?? null; return $p ? (int) $p->ID : 0; }
}
if ( ! function_exists( 'get_permalink' ) ) {
    function get_permalink( $id = 0 ) { return (string) ( $GLOBALS['sqg_test']['permalink'] ?? 'https://example.com/?p=' . (int) $id ); }
}
if ( ! function_exists( 'get_the_title' ) ) {
    function get_the_title( $id = 0 ) { return (string) ( $GLOBALS['sqg_test']['title'] ?? '' ); }
}
if ( ! function_exists( 'post_password_required' ) ) {
    function post_password_required( $post = null ) { return (bool) ( $GLOBALS['sqg_test']['password_required'] ?? false ); }
}
if ( ! function_exists( 'get_post_status' ) ) {
    function get_post_status( $post = null ) {
        if ( $post instanceof WP_Post ) return (string) $post->post_status;
        $p = $GLOBALS['sqg_test']['post'] ?? null;
        return $p ? (string) $p->post_status : 'publish';
    }
}
if ( ! function_exists( 'post_type_exists' ) ) {
    function post_type_exists( $pt ) { return in_array( $pt, [ 'post', 'page' ], true ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data, $flags = 0, $depth = 512 ) { return json_encode( $data, $flags, $depth ); }
}

/* ---- 設定画面系（レンダリングは最小 no-op） ---- */
if ( ! function_exists( 'get_option' ) ) {
    function get_option( $key, $default = false ) { return $GLOBALS['sqg_test']['opt'] ?: $default; }
}
if ( ! function_exists( 'current_user_can' ) ) { function current_user_can( $c, ...$a ) { return true; } }
if ( ! function_exists( 'plugin_basename' ) ) {
    function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
}
if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . ltrim( (string) $path, '/' ); }
}
if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'get_post_types' ) ) {
    function get_post_types( $args = [], $output = 'names' ) {
        $mk = function ( $name, $label ) {
            return (object) [ 'name' => $name, 'label' => $label, 'labels' => (object) [ 'singular_name' => $label ] ];
        };
        return [ 'post' => $mk( 'post', '投稿' ), 'page' => $mk( 'page', '固定ページ' ) ];
    }
}
if ( ! function_exists( 'settings_fields' ) ) {
    function settings_fields( $group ) { echo '<input type="hidden" name="option_page" value="' . htmlspecialchars( (string) $group ) . '">'; }
}
if ( ! function_exists( 'submit_button' ) ) {
    function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other = null ) {
        echo '<input type="submit" name="submit" class="button button-' . htmlspecialchars( (string) $type ) . '" value="' . htmlspecialchars( (string) ( $text ?? '変更を保存' ) ) . '">';
    }
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
if ( ! function_exists( 'get_transient' ) ) {
    function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['sqg_test']['transients'] ) ? $GLOBALS['sqg_test']['transients'][ $k ] : false; }
}
if ( ! function_exists( 'set_transient' ) ) {
    function set_transient( $k, $v, $ttl = 0 ) {
        $GLOBALS['sqg_test']['transients'][ $k ] = $v;
        $GLOBALS['sqg_test']['transient_ttls'][] = $ttl;
        return true;
    }
}
if ( ! function_exists( 'delete_transient' ) ) {
    function delete_transient( $k ) { unset( $GLOBALS['sqg_test']['transients'][ $k ] ); return true; }
}
if ( ! class_exists( 'WP_Error' ) ) { class WP_Error {} }
if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $x ) { return $x instanceof WP_Error; }
}
if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get( $url, $args = [] ) {
        $GLOBALS['sqg_test']['http_requests'][] = [ $url, $args ];
        return $GLOBALS['sqg_test']['http'] ?? new WP_Error();
    }
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
    function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? (int) ( $r['response']['code'] ?? 0 ) : ''; }
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
    function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? (string) ( $r['body'] ?? '' ) : ''; }
}
if ( ! function_exists( 'get_user_locale' ) ) {
    function get_user_locale( $user = 0 ) { return $GLOBALS['sqg_test']['locale']; }
}
if ( ! function_exists( 'deactivate_plugins' ) ) {
    function deactivate_plugins( $plugins, $silent = false, $network_wide = null ) {
        $GLOBALS['sqg_test']['deactivated'][] = [ $plugins, (bool) $silent ];
    }
}
if ( ! function_exists( 'checked' ) ) {
    function checked( $a, $b = true, $echo = true ) {
        $r = ( (string) $a === (string) $b ) ? ' checked="checked"' : '';
        if ( $echo ) echo $r;
        return $r;
    }
}

/* ---- sqg_* ヘルパのスタブ（本番はメインファイルで定義） ---- */
if ( ! function_exists( 'sqg_get_target_post_types' ) ) {
    function sqg_get_target_post_types(): array { return (array) ( $GLOBALS['sqg_test']['target_post_types'] ?? [ 'post', 'page' ] ); }
}
if ( ! function_exists( 'sqg_get_faqs' ) ) {
    function sqg_get_faqs( int $post_id ): array {
        $f = $GLOBALS['sqg_test']['faqs'] ?? [];
        // post_id キー指定があればそれを、無ければ配列全体を返す
        if ( isset( $f[ $post_id ] ) && is_array( $f[ $post_id ] ) ) return $f[ $post_id ];
        return array_is_list_of_pairs( $f ) ? $f : [];
    }
}
if ( ! function_exists( 'array_is_list_of_pairs' ) ) {
    function array_is_list_of_pairs( $f ): bool {
        if ( ! is_array( $f ) || $f === [] ) return $f === [] ? true : false;
        $first = reset( $f );
        return is_array( $first ) && ( isset( $first['question'] ) || isset( $first['answer'] ) );
    }
}
if ( ! function_exists( 'sqg_get_opt' ) ) {
    function sqg_get_opt( string $key, $default = null ) {
        $opt = $GLOBALS['sqg_test']['opt'] ?? [];
        return $opt[ $key ] ?? $default;
    }
}
