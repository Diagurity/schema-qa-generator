<?php
/**
 * プラグイン本体のブートストラップ。
 *
 * 定数・ヘルパ関数・各クラスの読み込みとフック登録をここで行う。
 * このファイルはメインファイル（schema-qa-generator.php）から、旧・綴りミス版が無効な
 * ときにのみ require される（SQG_Activation::is_legacy_active() を参照）。旧版が有効な間に
 * 読み込むと、同名のグローバル関数・クラスの再宣言で致命的エラーになるため。
 *
 * 呼び出し元で定数 SQG_FILE（＝プラグインのメインファイルの絶対パス）が定義済みであること。
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SQG_VERSION',    '1.2.0' );
define( 'SQG_DIR',        plugin_dir_path( SQG_FILE ) );
define( 'SQG_URL',        plugin_dir_url( SQG_FILE ) );
define( 'SQG_META_KEY',   '_sqg_faqs' );
define( 'SQG_OPTION_KEY', 'sqg_settings' );
define( 'SQG_MAX_ROWS',   50 );
define( 'SQG_MAX_Q_LEN',  500 );
define( 'SQG_MAX_A_LEN',  3000 );

// 更新の知らせの読み先（diagurity.com/wp-plugins/ の配信用の中継。CoreServer からは diagurity.com へ直接つながらない）
define( 'SQG_UPDATE_URL', 'https://seccheck-fetcher.odd-brook-2273.workers.dev/wp-plugins/updates/schema-qa-generator.json' );

require_once SQG_DIR . 'includes/class-scope.php';
require_once SQG_DIR . 'includes/class-settings.php';
require_once SQG_DIR . 'includes/class-metabox.php';
require_once SQG_DIR . 'includes/class-generator.php';
require_once SQG_DIR . 'includes/class-shortcode.php';
require_once SQG_DIR . 'includes/class-activation.php';
require_once SQG_DIR . 'includes/class-updater.php';

// 有効化時: 旧・綴りミス版が有効なら自動で無効化（出力の二重化を防ぐ。
// なお旧版が有効なままこの本体に到達することは無いが、保険として維持する）
register_activation_hook( SQG_FILE, [ 'SQG_Activation', 'on_activate' ] );

/**
 * 設定値の取得ヘルパ
 */
function sqg_get_opt( string $key, $default = null ) {
    $opt = get_option( SQG_OPTION_KEY, [] );
    return $opt[ $key ] ?? $default;
}

/**
 * 対象投稿タイプの取得
 */
function sqg_get_target_post_types(): array {
    $types = (array) sqg_get_opt( 'post_types', [ 'post', 'page' ] );
    $types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
    return $types ?: [ 'post', 'page' ];
}

/**
 * 投稿の Q&A を取得（テーマのテンプレート用の公開関数）。
 * 使わない投稿タイプや、ページごとのスイッチがオフの投稿では空の配列を返す。
 * @return array<int, array{question:string, answer:string}>
 */
function sqg_get_faqs( int $post_id ): array {
    return SQG_Scope::faqs( $post_id );
}

/**
 * 読み込む CSS/JS の版。ファイルの更新時刻を付け、更新したときにブラウザが取り直すようにする。
 */
function sqg_asset_version( string $file ): string {
    $path = SQG_DIR . $file;
    return SQG_VERSION . ( file_exists( $path ) ? '.' . filemtime( $path ) : '' );
}

/**
 * Init
 */
// 画面の文言は英語。日本語は languages/schema-qa-generator-ja.mo（WordPress の言語が日本語のとき）
add_action( 'init', function () {
    load_plugin_textdomain( 'schema-qa-generator', false, dirname( plugin_basename( SQG_FILE ) ) . '/languages' );
} );

add_action( 'plugins_loaded', function () {
    new SQG_Settings();
    new SQG_Metabox();
    new SQG_Generator();
    new SQG_Shortcode();
    new SQG_Updater( SQG_FILE, SQG_UPDATE_URL, SQG_VERSION );
} );
