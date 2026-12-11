<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SQG_Metabox {

    public function __construct() {
        add_action( 'add_meta_boxes',        [ $this, 'register' ] );
        add_action( 'save_post',             [ $this, 'save' ], 10, 2 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
    }

    public function register(): void {
        add_meta_box(
            'sqg_metabox',
            '❓ ' . __( 'Q&A structured data', 'schema-qa-generator' ),
            [ $this, 'render' ],
            sqg_get_target_post_types(),
            'normal',
            'high'
        );
    }

    public function enqueue( string $hook ): void {
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) return;
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->post_type, sqg_get_target_post_types(), true ) ) return;

        // 版にファイルの更新時刻を付ける（更新したときにブラウザが古い JS/CSS を使い続けない）
        wp_enqueue_style( 'sqg-admin', SQG_URL . 'assets/css/admin.css', [], sqg_asset_version( 'assets/css/admin.css' ) );
        wp_enqueue_script( 'sqg-admin', SQG_URL . 'assets/js/admin.js', [ 'jquery' ], sqg_asset_version( 'assets/js/admin.js' ), true );
        wp_localize_script( 'sqg-admin', 'SQG', [
            'max_rows' => SQG_MAX_ROWS,
            'tpl'      => $this->row_html( '__INDEX__', '', '' ),
            /* translators: 1: number of rows, 2: maximum number of rows */
            'count'    => __( '%1$s rows (max %2$s)', 'schema-qa-generator' ),
            /* translators: %s: maximum number of rows */
            'max_msg'  => __( 'You can add up to %s rows.', 'schema-qa-generator' ),
            'kept'     => $this->kept_text(),
        ] );
    }

    /** オフのときの「入力済みの件数」の文（%s に件数） */
    private function kept_text(): string {
        /* translators: %s: number of Q&As entered on this page */
        return __( 'Entered Q&As: %s. They are kept while this is off, and are output again when you turn it on.', 'schema-qa-generator' );
    }

    /**
     * 本文に、このページ自身の Q&A を出す [faq] / [sqg_faq] があるか（id 指定で別ページを指すものは数えない）。
     */
    public static function has_own_faq_shortcode( string $content, int $post_id ): bool {
        foreach ( SQG_Shortcode::find_in_content( $content ) as $attrs ) {
            $atts = shortcode_parse_atts( $attrs );
            $id   = is_array( $atts ) ? absint( $atts['id'] ?? 0 ) : 0;
            if ( ! $id || $id === $post_id ) return true;
        }
        return false;
    }

    public function render( \WP_Post $post ): void {
        wp_nonce_field( 'sqg_save_' . $post->ID, 'sqg_nonce' );
        // オフのページでも入力済みの Q&A を（隠した入力欄に）出す。保存し直しても消えないように。
        $faqs     = SQG_Scope::saved_faqs( $post->ID );
        $per_page = SQG_Scope::is_per_page( $post->post_type );
        $enabled  = ! $per_page || SQG_Scope::is_enabled( $post );
        $count    = count( $faqs );
        $has_faq  = self::has_own_faq_shortcode( (string) $post->post_content, (int) $post->ID );
        ?>
        <div class="sqg-wrap" data-sqg-wrap>
            <?php if ( $per_page ) : ?>
                <div class="sqg-toggle">
                    <input type="hidden" name="sqg_enabled" value="0">
                    <label class="sqg-switch">
                        <input type="checkbox" name="sqg_enabled" value="1" data-sqg-toggle<?php echo $enabled ? ' checked' : ''; ?>>
                        <span class="sqg-switch-ui" aria-hidden="true"></span>
                        <span class="sqg-switch-label"><?php esc_html_e( 'Use Q&As on this page', 'schema-qa-generator' ); ?></span>
                    </label>
                </div>
                <div class="sqg-off-notes" data-sqg-off<?php echo $enabled ? ' hidden' : ''; ?>>
                    <p class="sqg-off-note" data-sqg-kept<?php echo $count ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( $this->kept_text(), $count ) ); ?></p>
                    <?php if ( $has_faq ) : ?>
                        <p class="sqg-off-note"><?php
                            /* translators: %s: [faq] shortcode */
                            printf( esc_html__( 'The content contains %s, but it shows nothing while this is off.', 'schema-qa-generator' ), '<code>[faq]</code>' );
                        ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="sqg-body" data-sqg-body<?php echo $enabled ? '' : ' hidden'; ?>>
            <p class="sqg-intro">
                <?php
                /* translators: %s: FAQPage */
                printf( esc_html__( 'Add question-and-answer pairs. Once a post has at least one Q&A, its published page outputs %s structured data automatically.', 'schema-qa-generator' ), '<code>FAQPage</code>' );
                ?>
            </p>
            <div class="sqg-note">
                <?php
                printf(
                    /* translators: 1: line break tag, 2: list tags, 3: paragraph tag, 4: bold tags, 5: link tag, 6: line break tag */
                    esc_html__( 'Answers can use basic tags such as %1$s (line break), %2$s (lists), %3$s (paragraph), %4$s (bold) and %5$s (link). Line breaks you type become %6$s automatically, so you do not need to add them.', 'schema-qa-generator' ),
                    '<code>&lt;br&gt;</code>',
                    '<code>&lt;ul&gt;</code> <code>&lt;ol&gt;</code> <code>&lt;li&gt;</code>',
                    '<code>&lt;p&gt;</code>',
                    '<code>&lt;b&gt;</code> <code>&lt;strong&gt;</code>',
                    '<code>&lt;a&gt;</code>',
                    '<code>&lt;br&gt;</code>'
                );
                echo '<br>' . esc_html__( 'Images and icons appear on the page only. The structured data keeps the text, links, lists, headings and emphasis.', 'schema-qa-generator' );
                ?>
            </div>

            <div class="sqg-list" data-sqg-list>
                <?php
                if ( empty( $faqs ) ) {
                    echo $this->row_html( 0, '', '' );
                } else {
                    foreach ( $faqs as $i => $row ) {
                        echo $this->row_html( $i, $row['question'] ?? '', $row['answer'] ?? '' );
                    }
                }
                ?>
            </div>

            <div class="sqg-actions">
                <button type="button" class="button button-secondary" data-sqg-add><?php esc_html_e( '+ Add a row', 'schema-qa-generator' ); ?></button>
                <span class="sqg-count" data-sqg-count></span>
            </div>
            </div>
        </div>
        <?php
    }

    private function row_html( $index, string $question, string $answer ): string {
        $idx = is_int( $index ) ? (string) $index : (string) $index;
        ob_start();
        ?>
        <div class="sqg-row" data-sqg-row>
            <div class="sqg-row-head">
                <span class="sqg-row-no">Q&amp;A</span>
                <button type="button" class="button-link sqg-del" data-sqg-del aria-label="<?php esc_attr_e( 'Delete this row', 'schema-qa-generator' ); ?>"><?php esc_html_e( 'Delete', 'schema-qa-generator' ); ?></button>
            </div>
            <label class="sqg-fl"><?php esc_html_e( 'Question (Q)', 'schema-qa-generator' ); ?><span class="sqg-req">*</span></label>
            <input type="text"
                   class="sqg-fi"
                   name="sqg_faqs[<?php echo esc_attr( $idx ); ?>][question]"
                   maxlength="<?php echo (int) SQG_MAX_Q_LEN; ?>"
                   value="<?php echo esc_attr( $question ); ?>"
                   placeholder="<?php esc_attr_e( 'e.g. Can I reserve a parking space?', 'schema-qa-generator' ); ?>">
            <label class="sqg-fl"><?php esc_html_e( 'Answer (A)', 'schema-qa-generator' ); ?><span class="sqg-req">*</span></label>
            <textarea class="sqg-fi"
                      name="sqg_faqs[<?php echo esc_attr( $idx ); ?>][answer]"
                      maxlength="<?php echo (int) SQG_MAX_A_LEN; ?>"
                      rows="3"
                      placeholder="<?php esc_attr_e( 'e.g. Yes. Book through the online form by the day before.', 'schema-qa-generator' ); ?>"><?php echo esc_textarea( $answer ); ?></textarea>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public function save( int $post_id, \WP_Post $post ): void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( wp_is_post_revision( $post_id ) ) return;
        if ( ! in_array( $post->post_type, sqg_get_target_post_types(), true ) ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        $nonce = $_POST['sqg_nonce'] ?? '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'sqg_save_' . $post_id ) ) return;

        // ページごとの投稿タイプだけ、スイッチの状態を保存する。
        // 入力欄はオフでも隠れているだけで送られてくるので、下の Q&A の保存は同じように行う（オフにしても消えない）。
        if ( isset( $_POST['sqg_enabled'] ) && SQG_Scope::is_per_page( $post->post_type ) ) {
            update_post_meta( $post_id, SQG_Scope::ENABLED_KEY, $_POST['sqg_enabled'] === '1' ? '1' : '0' );
        }

        $raw = $_POST['sqg_faqs'] ?? [];
        if ( ! is_array( $raw ) ) {
            delete_post_meta( $post_id, SQG_META_KEY );
            return;
        }

        $clean = [];
        foreach ( $raw as $row ) {
            if ( ! is_array( $row ) ) continue;
            $q = isset( $row['question'] ) ? wp_strip_all_tags( (string) wp_unslash( $row['question'] ) ) : '';
            $a = isset( $row['answer'] )   ? wp_kses_post( (string) wp_unslash( $row['answer'] ) )       : '';
            $q = trim( $q );
            $a = trim( $a );
            if ( $q === '' && $a === '' ) continue;
            if ( mb_strlen( $q, 'UTF-8' ) > SQG_MAX_Q_LEN ) $q = mb_substr( $q, 0, SQG_MAX_Q_LEN, 'UTF-8' );
            if ( mb_strlen( $a, 'UTF-8' ) > SQG_MAX_A_LEN ) $a = mb_substr( $a, 0, SQG_MAX_A_LEN, 'UTF-8' );
            $clean[] = [ 'question' => $q, 'answer' => $a ];
            if ( count( $clean ) >= SQG_MAX_ROWS ) break;
        }

        if ( empty( $clean ) ) {
            delete_post_meta( $post_id, SQG_META_KEY );
        } else {
            update_post_meta( $post_id, SQG_META_KEY, $clean );
        }
    }
}
