<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * どの投稿で Q&A を使うか（オン・オフ）の判定。
 *
 * 設定で投稿タイプごとに「使わない／すべてのページ／ページごとに選ぶ」を選ぶ。
 * 「ページごと」の投稿タイプでは、編集画面のスイッチで保存したフラグ（_sqg_enabled）で決める。
 * フラグがまだ無い投稿は、Q&A が入っていればオン（設定を切り替えた途端に出力が消えないように）。
 *
 * オフの投稿でも入力済みの Q&A は消さない。出力（JSON-LD・[faq]・sqg_get_faqs()）だけを止める。
 */
class SQG_Scope {

    /** 投稿メタ: '1' = オン, '0' = オフ（ページごとの投稿タイプでだけ書く） */
    const ENABLED_KEY = '_sqg_enabled';

    /** 「ページごとに選ぶ」にしている投稿タイプ（使う投稿タイプの中だけ） */
    public static function per_page_types(): array {
        $per = array_map( 'sanitize_key', (array) sqg_get_opt( 'per_page', [] ) );
        return array_values( array_intersect( sqg_get_target_post_types(), $per ) );
    }

    public static function is_per_page( string $post_type ): bool {
        return in_array( $post_type, self::per_page_types(), true );
    }

    /**
     * この投稿で Q&A を出力するか。
     * @param WP_Post|int $post
     */
    public static function is_enabled( $post ): bool {
        if ( ! $post instanceof WP_Post ) {
            $post = get_post( (int) $post );
        }
        if ( ! $post ) return false;
        if ( ! in_array( $post->post_type, sqg_get_target_post_types(), true ) ) return false;
        if ( ! self::is_per_page( $post->post_type ) ) return true;

        $flag = (string) get_post_meta( $post->ID, self::ENABLED_KEY, true );
        if ( $flag === '1' ) return true;
        if ( $flag === '0' ) return false;
        return self::saved_faqs( (int) $post->ID ) !== [];
    }

    /**
     * 保存されている Q&A（オン・オフに関係なく）。編集画面はこれを使う。
     * @return array<int, array{question:string, answer:string}>
     */
    public static function saved_faqs( int $post_id ): array {
        $data = get_post_meta( $post_id, SQG_META_KEY, true );
        if ( ! is_array( $data ) ) return [];

        $out = [];
        foreach ( $data as $row ) {
            if ( ! is_array( $row ) ) continue;
            $q = isset( $row['question'] ) ? (string) $row['question'] : '';
            $a = isset( $row['answer'] )   ? (string) $row['answer']   : '';
            if ( $q === '' && $a === '' ) continue;
            $out[] = [ 'question' => $q, 'answer' => $a ];
        }
        return $out;
    }

    /**
     * 出力に使う Q&A。オフの投稿・使わない投稿タイプでは空。
     * @return array<int, array{question:string, answer:string}>
     */
    public static function faqs( int $post_id ): array {
        return self::is_enabled( $post_id ) ? self::saved_faqs( $post_id ) : [];
    }
}
