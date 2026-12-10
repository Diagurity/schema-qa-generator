<?php
/**
 * 素の PHP テストランナー:  php tests/run.php
 * WP 環境なしで本番クラスのロジックを検証する（スタブは wp-stubs.php）。
 */
error_reporting( E_ALL & ~E_DEPRECATED );
require __DIR__ . '/wp-stubs.php';

$GLOBALS['sqg_pass'] = 0;
$GLOBALS['sqg_fail'] = 0;

function sqg_assert( bool $cond, string $label ): void {
    if ( $cond ) {
        $GLOBALS['sqg_pass']++;
        echo "  \033[32mPASS\033[0m $label\n";
    } else {
        $GLOBALS['sqg_fail']++;
        echo "  \033[31mFAIL\033[0m $label\n";
    }
}

function sqg_section( string $name ): void { echo "\n# $name\n"; }

/* ===================================================================== */
/* Task 1: SQG_Generator が FAQPage JSON-LD を出力する（$faqs デグレ回帰） */
/* ===================================================================== */
require __DIR__ . '/../includes/class-generator.php';

sqg_section( 'Task1: generator は singular/FAQあり/非保護 で FAQPage JSON-LD を出力' );
sqg_test_reset();
$GLOBALS['sqg_test']['is_singular'] = true;
$GLOBALS['sqg_test']['post'] = new WP_Post( [ 'ID' => 1, 'post_type' => 'post', 'post_title' => 'テスト投稿' ] );
$GLOBALS['sqg_test']['target_post_types'] = [ 'post', 'page' ];
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => '駐車場は予約できますか？', 'answer' => 'はい、前日まで可能です。' ] ];

$gen = new SQG_Generator();
ob_start();
$gen->output();
$out = (string) ob_get_clean();

sqg_assert( strpos( $out, 'application/ld+json' ) !== false, 'ld+json <script> が出力される' );
sqg_assert( strpos( $out, '駐車場は予約できますか？' ) !== false, '質問テキストが JSON に含まれる' );
sqg_assert( strpos( $out, '"@type": "FAQPage"' ) !== false || strpos( $out, '"@type":"FAQPage"' ) !== false, 'FAQPage 型が含まれる' );

/* ===================================================================== */
/* Task 2: SQG_Shortcode の描画・id/open 属性                              */
/* ===================================================================== */
require __DIR__ . '/../includes/class-shortcode.php';

sqg_section( 'Task2: render_faqs の基本描画（見出しなし・エスケープ・マーク）' );
$faqs2 = [
    [ 'question' => '<script>alert(1)</script>は安全？', 'answer' => 'はい、<strong>エスケープ</strong>されます。' ],
    [ 'question' => '2つ目の質問',                      'answer' => '2つ目の回答。' ],
];
$out = SQG_Shortcode::render_faqs( $faqs2, [ 'open' => 'none' ] );
sqg_assert( substr_count( $out, '<details' ) === 2, 'FAQ 2件で <details> が2つ' );
sqg_assert( strpos( $out, '<h2' ) === false, '見出し <h2> を出力しない' );
sqg_assert( strpos( $out, '&lt;script&gt;' ) !== false && strpos( $out, '<script>alert' ) === false, '質問の HTML はエスケープされる' );
sqg_assert( strpos( $out, 'sqg-faq__mark' ) !== false, '＋／−マーク要素がある' );
sqg_assert( strpos( $out, ' open>' ) === false, 'open=none では開いた項目が無い' );
sqg_assert( SQG_Shortcode::render_faqs( [], [ 'open' => 'none' ] ) === '', 'FAQ 空なら空文字を返す' );

sqg_section( 'Task2: open 属性（先頭を開く／範囲外は全閉）' );
$out1   = SQG_Shortcode::render_faqs( $faqs2, [ 'open' => '1' ] );
$parts1 = explode( '<details', $out1 ); // [0]=前置, [1]=1件目, [2]=2件目
sqg_assert( isset( $parts1[1], $parts1[2] ), 'open=1 でも <details> は2つ' );
sqg_assert( strpos( $parts1[1], ' open>' ) !== false && strpos( $parts1[1], 'is-open' ) !== false, 'open=1 で先頭が開く' );
sqg_assert( strpos( $parts1[2], ' open>' ) === false && strpos( $parts1[2], 'is-open' ) === false, 'open=1 で2件目は閉じたまま' );

$out99 = SQG_Shortcode::render_faqs( $faqs2, [ 'open' => '99' ] );
sqg_assert( substr_count( $out99, ' open>' ) === 0, 'open=99（範囲外）では開いた項目が無い' );

sqg_section( 'Task2: render() の資産出力（1回だけ／抑止）と対象外投稿' );
$sc = new SQG_Shortcode();

// 対象外投稿タイプ → 空文字（Review Focus #3）
sqg_test_reset();
$GLOBALS['sqg_test']['post']              = new WP_Post( [ 'ID' => 5, 'post_type' => 'attachment' ] );
$GLOBALS['sqg_test']['target_post_types'] = [ 'post', 'page' ];
$GLOBALS['sqg_test']['faqs']              = [ [ 'question' => 'Q', 'answer' => 'A' ] ];
sqg_assert( $sc->render( [] ) === '', '対象外の投稿タイプでは空文字' );

// FAQ 空 → 空文字
sqg_test_reset();
$GLOBALS['sqg_test']['faqs'] = [];
sqg_assert( $sc->render( [] ) === '', 'FAQ 0件では空文字' );

// disable_assets=true → インライン <style>/<script> を出さない（Review Focus #5）
sqg_test_reset();
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => 'Q1', 'answer' => 'A1' ] ];
$GLOBALS['sqg_test']['opt']  = [ 'disable_assets' => true ];
$d = $sc->render( [] );
sqg_assert( $d !== '' && strpos( $d, '<style' ) === false && strpos( $d, '<script' ) === false, 'disable_assets=ON ではマークアップのみ（CSS/JS なし）' );

// disable_assets=false → 1回目は資産あり、2回目は出さない（once ガード）
sqg_test_reset();
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => 'Q1', 'answer' => 'A1' ] ];
$first  = $sc->render( [] );
$second = $sc->render( [] );
sqg_assert( strpos( $first, '<style' ) !== false && strpos( $first, '<script' ) !== false, '資産 ON の1回目はインライン CSS/JS を含む' );
sqg_assert( strpos( $second, '<style' ) === false, '2回目は資産を再出力しない（1リクエスト1回）' );

/* ===================================================================== */
/* Task 3: 設定 sanitize（disable_assets）                                 */
/* ===================================================================== */
require __DIR__ . '/../includes/class-settings.php';

sqg_section( 'Task3: SQG_Settings::sanitize は disable_assets を bool 化' );
$settings = new SQG_Settings();
$s_on  = $settings->sanitize( [ 'disable_assets' => '1', 'post_types' => [ 'post' ] ] );
$s_off = $settings->sanitize( [ 'post_types' => [ 'post', 'page' ] ] );
sqg_assert( ( $s_on['disable_assets'] ?? null ) === true, 'disable_assets=1 → true' );
sqg_assert( ( $s_off['disable_assets'] ?? null ) === false, 'キー未指定 → false' );
sqg_assert( $s_off['post_types'] === [ 'post', 'page' ], 'post_types のサニタイズは現状維持' );

sqg_section( '設定画面: 保存値を反映したフォームとテーマ用の書き方例を出す' );
sqg_test_reset();
$GLOBALS['sqg_test']['opt'] = [ 'post_types' => [ 'post' ], 'disable_assets' => true ];
ob_start();
( new SQG_Settings() )->render();
$html = ob_get_clean();
sqg_assert( preg_match( '/name="sqg_settings\[post_types\]\[\]" value="post"[^>]*checked/', $html ) === 1, '保存済みの投稿タイプ（post）はチェック済み' );
sqg_assert( preg_match( '/name="sqg_settings\[post_types\]\[\]" value="page"[^>]*checked/', $html ) === 0, '未選択の投稿タイプ（page）はチェックなし' );
sqg_assert( preg_match( '/name="sqg_settings\[disable_assets\]"[^>]*checked/', $html ) === 1, 'CSS/JS を出さない設定がオンなら反映' );
sqg_assert( strpos( $html, 'class="wrap sqg-settings"' ) !== false, '他の自作プラグインと同じ型のラッパー' );
sqg_assert( strpos( $html, 'shortcode_exists( &#039;faq&#039; )' ) !== false, 'テーマ用例: ショートコードを呼ぶ書き方（無効時のガード付き）' );
sqg_assert( strpos( $html, 'function_exists( &#039;sqg_get_faqs&#039; )' ) !== false, 'テーマ用例: データを取り出して自前HTMLで出す書き方（ガード付き）' );
sqg_assert( strpos( strip_tags( $html ), 'only on pages that contain [faq]' ) !== false, 'CSS/JS は [faq] のあるページだけに出ることを説明（元の文言は英語）' );

sqg_section( '設定リンク: プラグイン一覧に「設定」リンクを足す' );
$links = ( new SQG_Settings() )->action_links( [ '<a href="#">無効化</a>' ] );
sqg_assert( count( $links ) === 2, '既存のリンクを残して1つ追加' );
sqg_assert( strpos( (string) end( $links ), 'options-general.php?page=schema-qa-generator' ) !== false, 'リンク先は設定画面' );
sqg_assert( strpos( (string) end( $links ), '>Settings</a>' ) !== false, 'ラベルは「Settings」（日本語では「設定」）' );

/* ===================================================================== */
/* Task 4: 旧版の自動・非活性化（判定ロジック）                            */
/* ===================================================================== */
require __DIR__ . '/../includes/class-activation.php';

sqg_section( 'Task4: SQG_Activation::legacy_to_deactivate は旧 basename のみ返す' );
$r = SQG_Activation::legacy_to_deactivate( [
    'schema-qa-genelator/schema-qa-genelator.php',
    'akismet/akismet.php',
    'schema-qa-generator/schema-qa-generator.php', // 新版は対象外
] );
sqg_assert( $r === [ 'schema-qa-genelator/schema-qa-genelator.php' ], '旧（綴りミス）版のみを無効化対象に挙げる' );
sqg_assert( SQG_Activation::legacy_to_deactivate( [] ) === [], '有効プラグインが無ければ空配列' );
sqg_assert( SQG_Activation::legacy_to_deactivate( [ 'foo/bar.php' ] ) === [], '無関係なプラグインは対象外' );

sqg_section( 'Fatal回避: is_legacy_active は active_plugins に旧版があれば true' );
sqg_assert(
    SQG_Activation::is_legacy_active( [ 'akismet/akismet.php', 'schema-qa-genelator/schema-qa-genelator.php' ] ) === true,
    '旧（綴りミス）版が有効なら true（本体の読み込みを見送る＝Fatal回避）'
);
sqg_assert(
    SQG_Activation::is_legacy_active( [ 'schema-qa-generator/schema-qa-generator.php', 'akismet/akismet.php' ] ) === false,
    '新版のみ・旧版が無ければ false（本体を通常どおり読み込む）'
);
sqg_assert( SQG_Activation::is_legacy_active( [] ) === false, '有効プラグインが無ければ false' );

sqg_section( 'Fatal回避: deactivate_legacy は旧版をサイレント無効化する' );
sqg_test_reset();
SQG_Activation::deactivate_legacy();
sqg_assert(
    $GLOBALS['sqg_test']['deactivated'] === [ [ 'schema-qa-genelator/schema-qa-genelator.php', true ] ],
    '旧版フルパス basename をサイレント無効化する'
);

/* ===================================================================== */
/* 最終レビュー修正: #1 id= のアクセス制御 / #2 採用条件の一致              */
/* ===================================================================== */
sqg_section( 'Final#1: [faq id=N] は非公開/保護投稿を描画しない（情報漏えい防止）' );
$scF = new SQG_Shortcode();

// 下書きを id 指定 → 空
sqg_test_reset();
$GLOBALS['sqg_test']['post'] = new WP_Post( [ 'ID' => 123, 'post_type' => 'post', 'post_status' => 'draft' ] );
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => 'Q', 'answer' => 'A' ] ];
sqg_assert( $scF->render( [ 'id' => '123' ] ) === '', 'id指定で下書き投稿は描画しない' );

// パスワード保護(公開)を id 指定 → 空
sqg_test_reset();
$GLOBALS['sqg_test']['post'] = new WP_Post( [ 'ID' => 123, 'post_type' => 'post', 'post_status' => 'publish' ] );
$GLOBALS['sqg_test']['password_required'] = true;
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => 'Q', 'answer' => 'A' ] ];
sqg_assert( $scF->render( [ 'id' => '123' ] ) === '', 'id指定でパスワード保護投稿は描画しない' );

// 公開・非保護を id 指定 → 描画する（共通FAQ使い回しは維持）
sqg_test_reset();
$GLOBALS['sqg_test']['post'] = new WP_Post( [ 'ID' => 123, 'post_type' => 'post', 'post_status' => 'publish' ] );
$GLOBALS['sqg_test']['faqs'] = [ [ 'question' => 'Q', 'answer' => 'A' ] ];
sqg_assert( strpos( $scF->render( [ 'id' => '123' ] ), '<details' ) !== false, 'id指定でも公開・非保護投稿は描画する' );

sqg_section( 'Final#2: 片方だけ空の行は可視FAQでも出さない（JSON-LDと採用条件一致）' );
$mixed = [
    [ 'question' => '質問も回答もある', 'answer' => '回答' ],
    [ 'question' => '回答が空',         'answer' => '' ],
    [ 'question' => '',                 'answer' => '質問が空' ],
];
$outMixed = SQG_Shortcode::render_faqs( $mixed, [ 'open' => 'none' ] );
sqg_assert( substr_count( $outMixed, '<details' ) === 1, '質問か回答が空の行は描画しない（generator と同じ採用集合）' );

/* ===================================================================== */
/* 更新チェッカー: diagurity.com/wp-plugins/ の配信仕様                    */
/* （セキュリティチェックツール/docs/wp-plugins-update-json.md）            */
/* ===================================================================== */
require __DIR__ . '/../includes/class-updater.php';

$sqg_basename = 'schema-qa-generator/schema-qa-generator.php';
$sqg_update_json = json_encode( [
    'name'         => 'Schema Q&A Generator',
    'slug'         => 'schema-qa-generator',
    'version'      => '1.2.0',
    'download_url' => 'https://updates.example/schema-qa-generator-1.2.0.zip',
    'homepage'     => 'https://diagurity.com/wp-plugins/schema-qa-generator/',
    'sections'     => [
        'description' => [ 'ja' => '説明', 'en' => 'Description' ],
        'changelog'   => [ 'ja' => '<h4>1.2.0</h4><p>変更</p>', 'en' => '<h4>1.2.0</h4><p>Changed</p>' ],
    ],
] );

sqg_section( '更新チェッカー: 読み先は Worker 経由の wp-plugins/updates/<slug>.json' );
$boot = (string) file_get_contents( __DIR__ . '/../includes/bootstrap.php' );
sqg_assert(
    strpos( $boot, "'https://seccheck-fetcher.odd-brook-2273.workers.dev/wp-plugins/updates/schema-qa-generator.json'" ) !== false,
    'diagurity.com を直接読まず、配信用の Worker を読む（CoreServer からは diagurity.com へつながらない）'
);

sqg_section( '更新チェッカー: 取得の仕方と保存期間' );
sqg_test_reset();
$GLOBALS['sqg_test']['http'] = [ 'response' => [ 'code' => 200 ], 'body' => $sqg_update_json ];
$up = new SQG_Updater( SQG_FILE, 'https://updates.example/schema-qa-generator.json', '1.1.0' );
$tr = $up->inject_update( (object) [ 'checked' => [ $sqg_basename => '1.1.0' ] ] );
$req = $GLOBALS['sqg_test']['http_requests'][0] ?? [ '', [] ];
sqg_assert( $req[0] === 'https://updates.example/schema-qa-generator.json', '渡した URL を読む' );
sqg_assert( ( $req[1]['user-agent'] ?? '' ) === 'schema-qa-generator/1.1.0', 'User-Agent はプラグイン名と版だけ（WP 既定の UA に入るサイトの URL を送らない）' );
sqg_assert( ( $req[1]['timeout'] ?? null ) === 5, 'タイムアウトは5秒' );
sqg_assert( isset( $tr->response[ $sqg_basename ] ) && $tr->response[ $sqg_basename ]->package === 'https://updates.example/schema-qa-generator-1.2.0.zip', '新しい版があれば更新の行に zip を載せる' );
sqg_assert( end( $GLOBALS['sqg_test']['transient_ttls'] ) === DAY_IN_SECONDS, '取得結果は1日保存' );
$up->inject_update( (object) [ 'checked' => [ $sqg_basename => '1.1.0' ] ] );
sqg_assert( count( $GLOBALS['sqg_test']['http_requests'] ) === 1, '保存中は取りに行かない' );

$tr = $up->inject_update( (object) [ 'checked' => [ $sqg_basename => '1.2.0' ] ] );
sqg_assert( empty( $tr->response[ $sqg_basename ] ) && isset( $tr->no_update[ $sqg_basename ] ), '最新なら no_update に載せる（自動更新の切り替えが一覧に出る）' );

sqg_test_reset();
$GLOBALS['sqg_test']['http'] = [ 'response' => [ 'code' => 500 ], 'body' => '' ];
$up = new SQG_Updater( SQG_FILE, 'https://updates.example/schema-qa-generator.json', '1.1.0' );
$tr = $up->inject_update( (object) [ 'checked' => [ $sqg_basename => '1.1.0' ] ] );
sqg_assert( empty( $tr->response ), '取得に失敗したら更新の行を出さない' );
sqg_assert( end( $GLOBALS['sqg_test']['transient_ttls'] ) === DAY_IN_SECONDS, '失敗も1日保存（落ちていても管理画面を遅くしない）' );
$up->inject_update( (object) [ 'checked' => [ $sqg_basename => '1.1.0' ] ] );
sqg_assert( count( $GLOBALS['sqg_test']['http_requests'] ) === 1, '失敗を保存している間も取りに行かない' );

sqg_section( '更新チェッカー: 取り直すタイミング' );
$hooks = array_column( $GLOBALS['sqg_test']['hooks'], 0 );
sqg_assert( in_array( 'load-update-core.php', $hooks, true ), '「更新を確認」を押したら取り直す' );
sqg_assert( in_array( 'upgrader_process_complete', $hooks, true ), '更新の後に取り直す' );

sqg_section( '更新チェッカー: 「詳細を表示」はユーザーの言語で説明を出す' );
sqg_test_reset();
$GLOBALS['sqg_test']['http'] = [ 'response' => [ 'code' => 200 ], 'body' => $sqg_update_json ];
$up = new SQG_Updater( SQG_FILE, 'https://updates.example/schema-qa-generator.json', '1.1.0' );
$GLOBALS['sqg_test']['locale'] = 'ja';
$info = $up->plugins_api( false, 'plugin_information', (object) [ 'slug' => 'schema-qa-generator' ] );
sqg_assert( is_object( $info ) && $info->sections === [ 'description' => '説明', 'changelog' => '<h4>1.2.0</h4><p>変更</p>' ], '日本語のユーザーには日本語の説明と変更履歴' );
$GLOBALS['sqg_test']['locale'] = 'en_US';
$info = $up->plugins_api( false, 'plugin_information', (object) [ 'slug' => 'schema-qa-generator' ] );
sqg_assert( is_object( $info ) && $info->sections === [ 'description' => 'Description', 'changelog' => '<h4>1.2.0</h4><p>Changed</p>' ], 'それ以外の言語には英語' );
sqg_assert( $up->plugins_api( false, 'plugin_information', (object) [ 'slug' => 'other-plugin' ] ) === false, '他のプラグインの問い合わせには答えない' );

/* ===================================================================== */
/* 英語・日本語: 画面の文言は英語で書き、日本語は languages/ の .po で訳す  */
/* ===================================================================== */

/** .po を msgid => msgstr に読む（複数行の "..." の連結に対応。fuzzy は訳なし扱い） */
function sqg_parse_po( string $file ): array {
    $out = [];
    if ( ! is_file( $file ) ) return $out;
    $entries = preg_split( "/\n\s*\n/", (string) file_get_contents( $file ) );
    foreach ( $entries as $e ) {
        if ( strpos( $e, '#, fuzzy' ) !== false ) continue;
        $grab = function ( string $key ) use ( $e ): ?string {
            if ( ! preg_match( '/^' . $key . '\s+((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/m', $e, $m ) ) return null;
            preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $m[1], $parts );
            return stripcslashes( implode( '', $parts[1] ) );
        };
        $id  = $grab( 'msgid' );
        $str = $grab( 'msgstr' );
        if ( $id !== null && $id !== '' ) $out[ $id ] = (string) $str;
    }
    return $out;
}

sqg_section( '英語・日本語: 画面の文言に日本語を直書きしない' );
$sqg_src = array_merge(
    [ __DIR__ . '/../schema-qa-generator.php' ],
    glob( __DIR__ . '/../includes/*.php' ),
    glob( __DIR__ . '/../assets/js/*.js' )
);
$ja_left = [];
foreach ( $sqg_src as $f ) {
    foreach ( file( $f ) as $n => $line ) {
        if ( preg_match( '~^\s*(\*|/\*|#)~', $line ) ) continue;   // 複数行コメント
        $code = preg_replace( '~(^|\s)//.*$~', '', $line );         // 行末コメント
        if ( preg_match( '/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $code ) ) $ja_left[] = basename( $f ) . ':' . ( $n + 1 );
    }
}
sqg_assert( $ja_left === [], '日本語は .po に置き、コードには英語だけを書く（残り: ' . implode( ', ', array_slice( $ja_left, 0, 8 ) ) . '）' );
$main_src = (string) file_get_contents( __DIR__ . '/../schema-qa-generator.php' );
sqg_assert( preg_match( '/^\s*\*\s*Description:\s*([^\n]+)/m', $main_src, $dm ) === 1 && ! preg_match( '/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $dm[1] ), 'プラグイン一覧の説明（ヘッダーの Description）も英語' );
sqg_assert( preg_match( '/^\s*\*\s*Domain Path:\s*\/languages\s*$/m', $main_src ) === 1, 'ヘッダーに Domain Path: /languages' );

sqg_section( '英語・日本語: 文言にはすべて日本語訳がある' );
$po = sqg_parse_po( __DIR__ . '/../languages/schema-qa-generator-ja.po' );
$msgids = [];
foreach ( $sqg_src as $f ) {
    if ( substr( $f, -4 ) !== '.php' ) continue;
    preg_match_all( "/\\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'schema-qa-generator'\\s*\\)/", (string) file_get_contents( $f ), $mm );
    foreach ( $mm[1] as $raw ) $msgids[ str_replace( [ "\\'", '\\\\' ], [ "'", '\\' ], $raw ) ] = true;
}
if ( isset( $dm[1] ) ) $msgids[ trim( $dm[1] ) ] = true; // ヘッダーの Description も WordPress が訳す
sqg_assert( count( $msgids ) >= 40, '文言を拾えている（' . count( $msgids ) . ' 件）' );
$missing = array_values( array_filter( array_keys( $msgids ), fn( $id ) => ( $po[ $id ] ?? '' ) === '' ) );
sqg_assert( $missing === [], '日本語訳の無い文言がない（無いもの: ' . implode( ' | ', array_slice( $missing, 0, 5 ) ) . '）' );
sqg_assert( is_file( __DIR__ . '/../languages/schema-qa-generator-ja.mo' ), '.mo がある（WordPress が読むのは .mo）' );

/* =================== サマリ =================== */
$total = $GLOBALS['sqg_pass'] + $GLOBALS['sqg_fail'];
echo "\n----------------------------------------\n";
echo "{$GLOBALS['sqg_pass']}/{$total} passed, {$GLOBALS['sqg_fail']} failed\n";
exit( $GLOBALS['sqg_fail'] > 0 ? 1 : 0 );
