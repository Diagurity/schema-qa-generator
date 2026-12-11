<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 設定画面（設定 → Schema Q&A）
 *
 * 見た目は他の Diagurity 製プラグイン（Private Page Magic Link など）と同じ型：
 * グラデーションのヒーロー → 3 ステップの説明 → 設定カード → 使い方カード。
 * CSS/JS はこの画面でだけ読み込む（assets/css/settings.css, assets/js/settings.js）。
 */
class SQG_Settings {

    /** 設定画面のスラッグ（options-general.php?page=...） */
    const PAGE_SLUG = 'schema-qa-generator';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'menu' ] );
        add_action( 'admin_init', [ $this, 'register' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        // プラグイン一覧の行に「設定」リンク
        add_filter( 'plugin_action_links_' . plugin_basename( SQG_FILE ), [ $this, 'action_links' ] );
    }

    public function menu(): void {
        add_options_page(
            'Schema Q&A Generator',
            'Schema Q&A',
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'render' ]
        );
    }

    public function register(): void {
        register_setting( 'sqg_settings_group', SQG_OPTION_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize' ],
            'default'           => [ 'post_types' => [ 'post', 'page' ], 'per_page' => [] ],
        ] );
    }

    /**
     * 設定画面でだけ CSS/JS を読み込む。版はファイル更新時刻付き（更新時にブラウザが取り直す）。
     */
    public function enqueue( $hook ): void {
        if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) return;
        wp_enqueue_style( 'sqg-settings', SQG_URL . 'assets/css/settings.css', [ 'dashicons' ], sqg_asset_version( 'assets/css/settings.css' ) );
        wp_enqueue_script( 'sqg-settings', SQG_URL . 'assets/js/settings.js', [], sqg_asset_version( 'assets/js/settings.js' ), true );
        wp_localize_script( 'sqg-settings', 'SQG_SETTINGS', [
            'copied'      => __( 'Copied', 'schema-qa-generator' ),
            'copy_failed' => __( 'Could not copy', 'schema-qa-generator' ),
        ] );
    }

    /**
     * プラグイン一覧の行に「設定」リンクを足す。
     */
    public function action_links( array $links ): array {
        $links[] = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
            esc_html__( 'Settings', 'schema-qa-generator' )
        );
        return $links;
    }

    /**
     * 画面からは mode[投稿タイプ] = off|all|per_page が来る。
     * 保存する形は post_types（使う投稿タイプ）と per_page（そのうちページごとに選ぶもの）。
     * 初回保存では WP がこの関数を2回通す（2回目は保存する形のまま来る）ので、その形も受け付ける。
     */
    public function sanitize( $input ): array {
        $input = is_array( $input ) ? $input : [];
        $use   = [];
        $per   = [];
        $valid = function ( $pt ): string {
            $pt = sanitize_key( (string) $pt );
            return ( $pt && post_type_exists( $pt ) ) ? $pt : '';
        };

        if ( isset( $input['mode'] ) && is_array( $input['mode'] ) ) {
            foreach ( $input['mode'] as $pt => $mode ) {
                $pt = $valid( $pt );
                if ( ! $pt || ! in_array( $mode, [ 'all', 'per_page' ], true ) ) continue;
                $use[] = $pt;
                if ( $mode === 'per_page' ) $per[] = $pt;
            }
        } else {
            foreach ( (array) ( $input['post_types'] ?? [] ) as $pt ) {
                if ( $pt = $valid( $pt ) ) $use[] = $pt;
            }
            foreach ( (array) ( $input['per_page'] ?? [] ) as $pt ) {
                if ( $pt = $valid( $pt ) ) $per[] = $pt;
            }
        }

        if ( empty( $use ) ) {
            $use = [ 'post', 'page' ];
            $per = [];
        }
        $use = array_values( array_unique( $use ) );
        return [
            'post_types'     => $use,
            'per_page'       => array_values( array_unique( array_intersect( $per, $use ) ) ),
            'disable_assets' => ! empty( $input['disable_assets'] ),
        ];
    }

    public function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $opt        = get_option( SQG_OPTION_KEY, [] );
        $selected   = (array) ( $opt['post_types'] ?? [ 'post', 'page' ] );
        $per_page   = (array) ( $opt['per_page'] ?? [] );
        $disable    = ! empty( $opt['disable_assets'] );
        $modes      = [
            'off'      => __( 'Off', 'schema-qa-generator' ),
            'all'      => __( 'All pages', 'schema-qa-generator' ),
            'per_page' => __( 'Per page', 'schema-qa-generator' ),
        ];
        $post_types = get_post_types( [ 'public' => true ], 'objects' );
        unset( $post_types['attachment'] );
        $name = esc_attr( SQG_OPTION_KEY );
        $faq  = '<code>[faq]</code>';

        $shortcodes = [
            [ '[faq]',              __( 'Shows all Q&As registered on the post. This is usually all you need.', 'schema-qa-generator' ) ],
            [ '[faq open="first"]', __( 'Shows the list with the first item open.', 'schema-qa-generator' ) ],
            [ '[faq open="2"]',     __( 'Shows the list with the item of that number open.', 'schema-qa-generator' ) ],
            [ '[faq id="123"]',     __( 'Shows the Q&As of another post (ID 123), for reusing a shared FAQ. Only published posts are shown.', 'schema-qa-generator' ) ],
        ];

        $theme_shortcode = <<<'CODE'
<?php
if ( shortcode_exists( 'faq' ) ) {
	echo do_shortcode( '[faq open="first"]' );
}
?>
CODE;

        $theme_custom = strtr( <<<'CODE'
<?php
$faqs = function_exists( 'sqg_get_faqs' ) ? sqg_get_faqs( get_the_ID() ) : [];
// {{COMMENT}}
$faqs = array_filter( $faqs, function ( $faq ) {
	return trim( $faq['question'] ) !== '' && trim( $faq['answer'] ) !== '';
} );
if ( $faqs ) : ?>
	<section class="faq">
		<h2>{{HEADING}}</h2>
		<?php foreach ( $faqs as $faq ) : ?>
			<details>
				<summary><?php echo esc_html( $faq['question'] ); ?></summary>
				<div><?php echo wpautop( wp_kses_post( $faq['answer'] ) ); ?></div>
			</details>
		<?php endforeach; ?>
	</section>
<?php endif; ?>
CODE
        , [
            '{{COMMENT}}' => __( 'Skip rows whose question or answer is empty (the same rule as the structured data)', 'schema-qa-generator' ),
            '{{HEADING}}' => __( 'FAQ', 'schema-qa-generator' ),
        ] );

        $copy_button = '<span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="sqg-copy-label">' . esc_html__( 'Copy', 'schema-qa-generator' ) . '</span>';
        ?>
        <div class="wrap sqg-settings">
            <div class="sqg-hero">
                <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
                <div class="sqg-hero-text">
                    <h1>Schema Q&amp;A Generator</h1>
                    <p><?php
                        /* translators: %s: [faq] shortcode */
                        printf( esc_html__( 'Outputs the Q&As you register on each post as structured data for search engines (FAQPage JSON-LD), automatically. With the %s shortcode you can also show the same content on the page as an accordion.', 'schema-qa-generator' ), $faq );
                    ?></p>
                </div>
                <span class="sqg-badge">v<?php echo esc_html( SQG_VERSION ); ?></span>
            </div>
            <hr class="wp-header-end">

            <div class="sqg-steps">
                <div class="sqg-card sqg-howto">
                    <span class="sqg-step">1</span>
                    <strong><?php esc_html_e( 'Choose where to use it', 'schema-qa-generator' ); ?></strong>
                    <p><?php esc_html_e( 'In the settings below, choose for each post type: all pages, or only the pages you turn on.', 'schema-qa-generator' ); ?></p>
                </div>
                <div class="sqg-card sqg-howto">
                    <span class="sqg-step">2</span>
                    <strong><?php esc_html_e( 'Enter Q&As', 'schema-qa-generator' ); ?></strong>
                    <p><?php esc_html_e( 'Enter questions and answers in the “Q&A structured data” box on the post edit screen.', 'schema-qa-generator' ); ?></p>
                </div>
                <div class="sqg-card sqg-howto">
                    <span class="sqg-step">3</span>
                    <strong><?php esc_html_e( 'Publish, and it is output automatically', 'schema-qa-generator' ); ?></strong>
                    <p><?php
                        /* translators: %s: [faq] shortcode */
                        printf( esc_html__( 'The structured data is output automatically. To also show the Q&As on the page, put %s in the content or display them from your theme.', 'schema-qa-generator' ), $faq );
                    ?></p>
                </div>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields( 'sqg_settings_group' ); ?>

                <div class="sqg-card">
                    <h2 class="sqg-card-title"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Post types', 'schema-qa-generator' ); ?></h2>
                    <p class="sqg-desc"><?php esc_html_e( 'Choose how each post type uses Q&As.', 'schema-qa-generator' ); ?></p>
                    <ul class="sqg-tips sqg-mode-tips">
                        <li><?php
                            /* translators: %s: "All pages" */
                            printf( esc_html__( '%s: every edit screen has the Q&A box, and pages with Q&As output structured data.', 'schema-qa-generator' ), '<strong>' . esc_html( $modes['all'] ) . '</strong>' );
                        ?></li>
                        <li><?php
                            /* translators: %s: "Per page" */
                            printf( esc_html__( '%s: the edit screen shows only a switch, and the Q&A box opens on the pages where you turn it on. Pages with the switch off output nothing, and what you entered is kept.', 'schema-qa-generator' ), '<strong>' . esc_html( $modes['per_page'] ) . '</strong>' );
                        ?></li>
                        <li><?php esc_html_e( 'If you save with every type off, Posts and Pages are used on all pages.', 'schema-qa-generator' ); ?></li>
                    </ul>
                    <div class="sqg-modes">
                        <?php foreach ( $post_types as $pt ) :
                            $current = ! in_array( $pt->name, $selected, true ) ? 'off' : ( in_array( $pt->name, $per_page, true ) ? 'per_page' : 'all' );
                            ?>
                            <fieldset class="sqg-mode-row">
                                <legend class="sqg-mode-name" title="<?php echo esc_attr( $pt->name ); ?>"><?php echo esc_html( $pt->labels->singular_name ?? $pt->label ); ?></legend>
                                <div class="sqg-seg">
                                    <?php foreach ( $modes as $value => $label ) : ?>
                                        <label>
                                            <input type="radio" name="<?php echo $name; ?>[mode][<?php echo esc_attr( $pt->name ); ?>]" value="<?php echo esc_attr( $value ); ?>"<?php checked( $current, $value ); ?>>
                                            <span><?php echo esc_html( $label ); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="sqg-card">
                    <h2 class="sqg-card-title"><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span><?php
                        /* translators: %s: [faq] shortcode */
                        printf( esc_html__( '%s appearance (CSS/JS)', 'schema-qa-generator' ), $faq );
                    ?></h2>
                    <p class="sqg-desc"><?php
                        /* translators: %s: [faq] shortcode */
                        printf( esc_html__( 'The accordion styling and script (CSS/JS) are output only on pages that contain %1$s, and only once. Pages without %1$s get nothing.', 'schema-qa-generator' ), $faq );
                    ?></p>
                    <label class="sqg-switch">
                        <input type="checkbox" name="<?php echo $name; ?>[disable_assets]" value="1"<?php checked( $disable ); ?>>
                        <span class="sqg-switch-ui" aria-hidden="true"></span>
                        <span class="sqg-switch-label"><?php esc_html_e( 'Do not output the plugin’s CSS/JS', 'schema-qa-generator' ); ?></span>
                    </label>
                    <p class="sqg-desc sqg-desc-after"><?php
                        /* translators: 1: [faq] shortcode, 2: CSS class name */
                        printf( esc_html__( 'For sites whose theme provides its own FAQ styling and toggle. When this is on, %1$s outputs only the HTML and classes (such as %2$s). Normally, leave it off.', 'schema-qa-generator' ), $faq, '<code>sqg-faq</code>' );
                    ?></p>
                </div>

                <?php submit_button( __( 'Save settings', 'schema-qa-generator' ), 'primary large' ); ?>
            </form>

            <div class="sqg-card">
                <h2 class="sqg-card-title"><span class="dashicons dashicons-shortcode" aria-hidden="true"></span><?php esc_html_e( 'Show with a shortcode', 'schema-qa-generator' ); ?></h2>
                <p class="sqg-desc"><?php esc_html_e( 'Shows the post’s Q&As as an accordion anywhere in the content. No heading is added, so put one just before it if you need one.', 'schema-qa-generator' ); ?></p>
                <div class="sqg-codes">
                    <?php foreach ( $shortcodes as $row ) : ?>
                        <div class="sqg-code-row">
                            <code><?php echo esc_html( $row[0] ); ?></code>
                            <button type="button" class="button sqg-copy" data-copy="<?php echo esc_attr( $row[0] ); ?>"><?php echo $copy_button; ?></button>
                            <p><?php echo esc_html( $row[1] ); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <ul class="sqg-tips">
                    <li><?php esc_html_e( 'The display and the structured data come from the same data, so they always match.', 'schema-qa-generator' ); ?></li>
                    <li><?php
                        /* translators: 1: [sqg_faq] shortcode, 2: [faq] shortcode */
                        printf( esc_html__( '%1$s works the same way (use it when another plugin also uses the name %2$s).', 'schema-qa-generator' ), '<code>[sqg_faq]</code>', $faq );
                    ?></li>
                </ul>
            </div>

            <div class="sqg-card">
                <h2 class="sqg-card-title"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><?php esc_html_e( 'Writing it in a theme template', 'schema-qa-generator' ); ?></h2>
                <p class="sqg-desc"><?php
                    /* translators: %s: single.php */
                    printf( esc_html__( 'How to show the FAQ from templates such as %s. Either way, the plugin outputs the structured data (JSON-LD) automatically, so the theme does not need to.', 'schema-qa-generator' ), '<code>single.php</code>' );
                ?></p>

                <div class="sqg-example">
                    <h3><?php esc_html_e( 'A. Use the plugin’s look as it is', 'schema-qa-generator' ); ?></h3>
                    <p class="sqg-desc"><?php
                        /* translators: %s: shortcode_exists() */
                        printf( esc_html__( 'Calls the shortcode from the template. It checks %s first, so that “[faq]” is not printed as text when the plugin is deactivated.', 'schema-qa-generator' ), '<code>shortcode_exists()</code>' );
                    ?></p>
                    <div class="sqg-codeblock">
                        <button type="button" class="button sqg-copy"><?php echo $copy_button; ?></button>
                        <pre><code><?php echo esc_html( $theme_shortcode ); ?></code></pre>
                    </div>
                </div>

                <div class="sqg-example">
                    <h3><?php esc_html_e( 'B. Build the HTML and look in your theme', 'schema-qa-generator' ); ?></h3>
                    <p class="sqg-desc"><?php esc_html_e( 'Takes the Q&A data and shows it with your theme’s HTML, so the theme decides the design and how it opens and closes.', 'schema-qa-generator' ); ?></p>
                    <div class="sqg-codeblock">
                        <button type="button" class="button sqg-copy"><?php echo $copy_button; ?></button>
                        <pre><code><?php echo esc_html( $theme_custom ); ?></code></pre>
                    </div>
                    <ul class="sqg-tips">
                        <li><?php
                            /* translators: 1: function call, 2: shape of the returned array */
                            printf( esc_html__( '%1$s returns an array shaped like %2$s.', 'schema-qa-generator' ), '<code>sqg_get_faqs( $post_id )</code>', '<code>[ [ \'question\' =&gt; …, \'answer\' =&gt; … ], … ]</code>' );
                        ?></li>
                        <li><?php esc_html_e( 'On a page whose switch is off (Per page), it returns an empty array, so the FAQ disappears from the theme too.', 'schema-qa-generator' ); ?></li>
                        <li><?php
                            /* translators: 1: esc_html(), 2: wp_kses_post() */
                            printf( esc_html__( 'The question is plain text, so output it through %1$s. The answer can contain line breaks and some HTML, so output it through %2$s.', 'schema-qa-generator' ), '<code>esc_html()</code>', '<code>wp_kses_post()</code>' );
                        ?></li>
                        <li><?php
                            /* translators: %s: function_exists() */
                            printf( esc_html__( 'Because it checks %s, the theme keeps working if the plugin is deactivated (the FAQ simply disappears).', 'schema-qa-generator' ), '<code>function_exists()</code>' );
                        ?></li>
                        <li><?php
                            /* translators: %s: [faq] shortcode */
                            printf( esc_html__( 'Do not put %1$s on pages where your theme shows the FAQ (it would appear twice). Without %1$s, the plugin’s CSS/JS is not output either, so the “Do not output” setting above can stay off.', 'schema-qa-generator' ), $faq );
                        ?></li>
                    </ul>
                </div>
            </div>
        </div>
        <?php
    }
}
