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
        if ( post_password_required( $post ) ) return; // パスワード保護中はFAQを出力しない

        // 使わない投稿タイプ・ページごとのスイッチがオフの投稿は空（＝出力しない）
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
     * タグの属性の文字列から、名前が $name の属性の値を返す（無ければ null）。
     * 属性を前から順に読むので、data-href や、ほかの属性の値に書かれた href= を取り違えない。
     */
    private static function attr( string $attrs, string $name ): ?string {
        preg_match_all( '#([^\s="\'/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?#', $attrs, $mm, PREG_SET_ORDER );
        foreach ( $mm as $a ) {
            if ( strtolower( $a[1] ) !== $name ) continue;
            foreach ( [ 2, 3, 4 ] as $i ) {
                if ( isset( $a[ $i ] ) && $a[ $i ] !== '' ) return $a[ $i ];
            }
            return '';
        }
        return null;
    }

    /** サイトのスキームとホスト（とポート）。サブフォルダに置いたサイトでもパスは付けない */
    private static function site_origin(): string {
        $p = wp_parse_url( home_url() );
        if ( empty( $p['host'] ) ) return '';
        return ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
    }

    /**
     * 回答テキストを Google 構造化データ用に整形。
     *   - \r\n / \r を \n に統一
     *   - Google が表示に使うタグだけ残す: <h1>-<h6> <br> <ol> <ul> <li> <a> <p> <div> <b> <strong> <i> <em>
     *     （画像は外し、span などはタグだけ外して中の文字を残す。属性は a の href だけ残す）
     *   - <ul>/<li>/<p> 等ブロック要素の前後の改行は詰める（余計な改行・不正防止）
     *   - 残りのプレーンな改行のみ <br> に変換
     * ページの表示（[faq]）は入力した HTML のまま。ここで外すのは構造化データ側だけ。
     */
    private function format_answer( string $text ): string {
        $s = str_replace( [ "\r\n", "\r" ], "\n", $text );

        // 表はセルや行がくっつかないように区切ってからタグを外す
        $s = preg_replace( '#</t[dh]\s*>#i', ' ', $s );
        $s = preg_replace( '#</tr\s*>#i', "\n", $s );
        $s = strip_tags( $s, '<h1><h2><h3><h4><h5><h6><br><ol><ul><li><a><p><div><b><strong><i><em>' );

        // 属性を外す（a は href だけ残し、/ 始まりにはサイトの URL を付ける）
        $s = preg_replace_callback( '#<(/?)([a-z][a-z0-9]*)\b([^>]*)>#i', function ( $m ) {
            $tag = strtolower( $m[2] );
            if ( $m[1] === '/' || $tag !== 'a' ) return '<' . $m[1] . $tag . '>';
            $href = self::attr( $m[3], 'href' );
            if ( $href === null ) return '<a>';
            $href = wp_kses_bad_protocol( $href, wp_allowed_protocols() );
            if ( preg_match( '#^/(?!/)#', $href ) ) $href = self::site_origin() . $href;
            return '<a href="' . str_replace( '"', '&quot;', $href ) . '">';
        }, $s );

        // 中身の無い飾り（アイコンの <i class> など）を外す。入れ子も残さない
        do {
            $before = $s;
            $s      = preg_replace( '#<(i|b|em|strong|a)\b[^>]*>\s*</\1>#i', '', $s );
        } while ( $s !== $before );

        $block = 'ul|ol|li|p|div|h[1-6]|br';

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
