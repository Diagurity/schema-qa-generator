<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 有効化時の移行処理
 *
 * 綴り修正（schema-qa-genelator → schema-qa-generator）で slug が変わるため、
 * WordPress は新版を「別プラグイン」として扱う。新版を有効化したときに旧・綴りミス版が
 * まだ有効だと、FAQPage JSON-LD が二重に出力されてしまう。
 *
 * さらに、両者が同時に有効なまま新版の本体を読み込むと、同名のグローバル関数・クラスの
 * 再宣言で致命的エラーになる。これはファイル読み込み（コンパイル）時に起きるため、新版の
 * メインファイルは is_legacy_active() が true の間は本体を一切 require せず、deactivate_legacy()
 * で旧版を無効化して待機する（次リクエストで旧版が外れ、本体がクリーンに読み込まれる）。
 * 無効化のみで削除やデータ消去は行わない（登録済み FAQ は投稿メタ _sqg_faqs・設定は
 * sqg_settings に残るため、そのまま引き継がれる）。
 */
class SQG_Activation {

    /** 旧（綴りミス）版メインファイル名 */
    const LEGACY_BASENAME = 'schema-qa-genelator.php';

    /** 旧（綴りミス）版のプラグイン basename（deactivate_plugins 指定用） */
    const LEGACY_FULL_BASENAME = 'schema-qa-genelator/schema-qa-genelator.php';

    /**
     * 旧・綴りミス版が現在アクティブか。
     *
     * メインファイルはこの判定が true の間、本体（includes/bootstrap.php）を require しない。
     * 本体を読み込むと、旧版が宣言済みの sqg_get_opt() 等を再宣言して「Cannot redeclare」
     * 致命的エラーになる（この衝突はファイルの読み込み＝コンパイル時に起きるため、ランタイムの
     * 分岐や有効化フックでは防げない。本体自体を読み込まないことだけが確実な回避策）。
     *
     * @param array|null $active_plugins get_option('active_plugins') 相当。null なら実オプションを読む。
     * @return bool 旧（綴りミス）版が有効なら true
     */
    public static function is_legacy_active( ?array $active_plugins = null ): bool {
        if ( null === $active_plugins ) {
            $active_plugins = (array) get_option( 'active_plugins', [] );
        }
        return self::legacy_to_deactivate( $active_plugins ) !== [];
    }

    /**
     * 旧・綴りミス版をサイレント無効化する（削除・データ消去はしない）。
     */
    public static function deactivate_legacy(): void {
        if ( ! function_exists( 'deactivate_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        // サイレント無効化（旧版の deactivation フックは走らせない＝副作用を避ける）
        deactivate_plugins( self::LEGACY_FULL_BASENAME, true );
    }

    /**
     * 有効プラグイン一覧から、無効化すべき旧版の basename を返す（純粋関数）。
     *
     * @param array $active_plugins get_option('active_plugins') 相当の配列
     * @return array 無効化対象の basename（例: schema-qa-genelator/schema-qa-genelator.php）
     */
    public static function legacy_to_deactivate( array $active_plugins ): array {
        $out = [];
        foreach ( $active_plugins as $p ) {
            if ( is_string( $p ) && basename( $p ) === self::LEGACY_BASENAME ) {
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * 有効化フック本体。旧版が有効なら無効化する。
     */
    public static function on_activate(): void {
        if ( ! function_exists( 'deactivate_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $targets = self::legacy_to_deactivate( (array) get_option( 'active_plugins', [] ) );
        if ( $targets ) {
            // サイレント無効化（旧版の deactivation フックは走らせない＝副作用を避ける）
            deactivate_plugins( $targets, true );
        }
    }
}
