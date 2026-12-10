<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SQG_Generator {

    public function __construct() {
        // フッター付近で出力（テーマ側の ld_json.php の近くに並ぶように）
        add_action( 'wp_footer', [ $this, 'output' ], 30 );
    }

    public function output(): void {
        if ( ! is_singular() ) return;
        $post = get_post();
        if ( ! $post ) return;
        if ( ! in_array( $post->post_type, sqg_get_target_post_types(), true ) ) return;
        if ( post_password_required( $post ) ) return; // パスワード保護中はFAQを出力しない

        $faqs = sqg_get_faqs( $post->ID );
        if ( empty( $faqs ) ) return;

        $entities = [];
        foreach ( $faqs as $row ) {
            $q = trim( (string) ( $row['question'] ?? '' ) );
            $a = trim( (string) ( $row['answer'] ?? '' ) );
            if ( $q === '' || $a === '' ) continue;
            $entities[] = [
                '@type'          => 'Question',
                'name'           => wp_strip_all_tags( $q ),
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => $this->format_answer( $a ),
                ],
            ];
        }
        if ( empty( $entities ) ) return;

        // permalink は Yoast の WebPage @id（＝ページ本体）と一致する。
        // @id と mainEntityOfPage でこのFAQを「このページのFAQ」として明示的に紐付ける
        // （孤立した単独FAQPageより検出されやすくなる）。
        $permalink = get_permalink( $post->ID );
        $data = [
            '@context'         => 'https://schema.org',
            '@type'            => 'FAQPage',
            '@id'              => $permalink . '#faqpage',
            'url'              => $permalink,
            'name'             => get_the_title( $post->ID ),
            'mainEntityOfPage' => [ '@id' => $permalink ],
            'mainEntity'       => $entities,
        ];

        // スラッシュ(/)は \/ にエスケープする（UNESCAPED_SLASHES を付けない）。
        // "は json_encode が常に \" にエスケープ。</script> 混入によるタグ閉じ事故も防ぐ。
        $json = wp_json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );
        if ( ! $json ) return;

        echo "\n<script type=\"application/ld+json\">\n" . $json . "\n</script>\n";
    }

    /**
     * 回答テキストを Google 構造化データ用に整形。
     *   - \r\n / \r を \n に統一
     *   - <ul>/<li>/<p> 等ブロック要素の前後の改行は詰める（余計な改行・不正防止）
     *   - 残りのプレーンな改行のみ <br> に変換
     * Google許可タグ: <h1>-<h6> <br> <ol> <ul> <li> <a> <p> <div> <b> <strong> <i> <em>
     */
    private function format_answer( string $text ): string {
        $s     = str_replace( [ "\r\n", "\r" ], "\n", $text );
        $block = 'ul|ol|li|p|div|h[1-6]|table|thead|tbody|tr|td|th|blockquote|br';

        // ブロックタグ直前・直後の改行（＋前後空白）を除去
        $s = preg_replace( '#[ \t]*\n[ \t\n]*(?=</?(?:' . $block . ')\b[^>]*>)#i', '', $s );
        $s = preg_replace( '#(</?(?:' . $block . ')\b[^>]*>)[ \t\n]*#i', '$1', $s );

        // 残りの改行を <br> に
        $s = str_replace( "\n", '<br>', $s );

        // 連続<br>を1つに、両端の<br>/空白を除去
        $s = preg_replace( '#(?:<br>\s*){2,}#i', '<br>', $s );
        $s = preg_replace( '#^(?:\s|<br>)+|(?:\s|<br>)+$#i', '', $s );

        return $s;
    }
}
