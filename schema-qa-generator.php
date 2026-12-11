<?php
/**
 * Plugin Name: Schema Q&A Generator
 * Plugin URI:  https://diagurity.com/wp-plugins/schema-qa-generator/
 * Description: Register Q&As on posts and pages, and output them automatically as FAQPage JSON-LD structured data. Show them on the page with the [faq] shortcode.
 * Version:     1.2.0
 * Author:      Diagurity
 * Author URI:  https://diagurity.com/wp-plugins/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: schema-qa-generator
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/includes/class-activation.php';

/*
 * 旧・綴りミス版（schema-qa-genelator）がまだ有効なままだと、本体を読み込んだ瞬間に
 * 同名のグローバル関数・クラスを再宣言して「Cannot redeclare」致命的エラーになる。
 * この衝突はファイルの読み込み（コンパイル）時に起きるため、ランタイムの分岐や有効化フック
 * では防げない。唯一確実なのは「本体を読み込まないこと」。
 * そこで旧版が有効な間は本体（includes/bootstrap.php）を require せず、旧版を無効化して待機する。
 * 次リクエストでは旧版が外れ、本体がクリーンに読み込まれる。
 */
if ( SQG_Activation::is_legacy_active() ) {
    SQG_Activation::deactivate_legacy();
    return;
}

define( 'SQG_FILE', __FILE__ );
require_once __DIR__ . '/includes/bootstrap.php';
