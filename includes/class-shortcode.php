<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * [faq] / [sqg_faq] ショートコード
 *
 * メタボックス（_sqg_faqs）を唯一の出所として、「見える FAQ」をその位置に描画する。
 * 見出し（<h2> 等）は出さない。<details>/<summary> ベースで、JS 無効でも中身は常に
 * DOM 上に存在する（Google 原則を満たす）。アニメーション（高さ）と ＋／− マークは
 * 追加ファイルを読み込まず、インライン CSS/JS で付与する（1リクエスト1回）。
 *
 * 属性:
 *   id   … 描画対象の投稿 ID（省略時は現在の投稿）
 *   open … 初期オープン。'first'＝先頭を開く／数値＝その項目(1始まり)／'none'（既定）＝全閉
 */
class SQG_Shortcode {

    /** 本文の [faq] / [sqg_faq]（[[faq]] のように文字として見せる書き方は除く）。1 = 属性の文字列 */
    const PATTERN = '/(?<!\[)\[(?:faq|sqg_faq)(?=[\s\]\/])([^\]]*)\](?!\])/i';

    /** テンプレートやウィジェットから呼ばれたとき、インライン CSS/JS を本リクエストで出力済みか */
    private static bool $assets_done = false;

    /** <head> に CSS/JS を出力済みか */
    private static bool $head_done = false;

    /** このリクエストで CSS/JS を <head> に出すか（null = まだ決めていない） */
    private static ?bool $head_mode = null;

    public function __construct() {
        add_shortcode( 'faq', [ $this, 'render' ] );
        add_shortcode( 'sqg_faq', [ $this, 'render' ] );
        add_action( 'wp_head', [ $this, 'head_assets' ] );
    }

    /**
     * 本文の中の [faq] / [sqg_faq] の属性の文字列を返す。
     * HTML コメントの中は WordPress がショートコードを動かさないので数えない。
     */
    public static function find_in_content( string $content ): array {
        $content = (string) preg_replace( '/<!--.*?-->/s', '', $content );
        return preg_match_all( self::PATTERN, $content, $m ) ? $m[1] : [];
    }

    /**
     * 本文に中身のある [faq] がある個別ページでは、CSS/JS を <head> に1回出す。
     *
     * 目次プラグインや SEO プラグインは、本物の本文より先に（wp_head の途中でも）本文のフィルタを
     * 裏で回すことがある（その出力は捨てられる）。「最初に描画したときに出す」だけだと、その裏の描画で
     * 1回分を使い切り、本物の本文に CSS/JS が付かない。そこで <head> に出すかどうかは本文から決め、
     * そのページでは描画のたびに CSS/JS を付けない。
     * オフのページ・FAQ が空のページ・パスワード保護中のページは中身が出ないので、何も出さない。
     */
    public function head_assets(): void {
        if ( self::$head_done || ! $this->head_mode() ) return;
        self::$head_done = true;
        echo self::assets_html();
    }

    /**
     * このリクエストで CSS/JS を <head> に出すか。本文の [faq] から一度だけ決めて覚える。
     * テーマのテンプレートやウィジェットから呼ぶ場合（本文に [faq] が無い）は false で、従来どおり最初の描画で出す。
     */
    private function head_mode(): bool {
        if ( self::$head_mode !== null ) return self::$head_mode;
        if ( ! did_action( 'wp' ) ) return false; // 表示するページがまだ決まっていない（覚えずに、後でもう一度決める）
        self::$head_mode = false;
        if ( sqg_get_opt( 'disable_assets' ) || ! is_singular() ) return false;
        $post = get_queried_object();
        if ( ! $post instanceof WP_Post || post_password_required( $post ) ) return false;
        foreach ( self::find_in_content( (string) $post->post_content ) as $attrs ) {
            if ( $this->markup( (array) shortcode_parse_atts( $attrs ), (int) $post->ID ) !== '' ) {
                return self::$head_mode = true;
            }
        }
        return false;
    }

    /**
     * ショートコールバック。対象投稿の FAQ を描画して返す。
     * CSS/JS は、<head> に出すページでは付けず、それ以外のページでは最初の描画に1回だけ付ける。
     */
    public function render( $atts ): string {
        $markup = $this->markup( (array) $atts );
        if ( $markup === '' ) return '';
        if ( sqg_get_opt( 'disable_assets' ) || self::$assets_done || $this->head_mode() ) return $markup;

        self::$assets_done = true;
        return self::assets_html() . $markup;
    }

    /**
     * ショートコードの属性から FAQ のマークアップを返す（出すものが無ければ空文字）。
     */
    private function markup( array $atts, int $current_id = 0 ): string {
        $atts = shortcode_atts( [ 'id' => '', 'open' => 'none' ], $atts, 'faq' );

        // 対象投稿 ID の決定（id 未指定なら $current_id、それも無ければ現投稿）
        $explicit_id = absint( $atts['id'] );
        $post_id     = $explicit_id ?: $current_id;
        if ( ! $post_id ) {
            $post_id = (int) get_the_ID();
            if ( ! $post_id ) {
                $cur     = get_post();
                $post_id = $cur ? (int) $cur->ID : 0;
            }
        }
        if ( ! $post_id ) return '';

        $post = get_post( $post_id );
        if ( ! $post ) return '';

        // id で別投稿を明示指定した場合は、公開済み・非パスワード保護のみ描画する。
        // （現投稿＝id 省略時はページ本体のアクセス制御に委ねる。id 経路だけが
        //   非公開/下書き/保護投稿の FAQ を素通しで露出させるのを防ぐ。）
        if ( $explicit_id ) {
            if ( get_post_status( $post ) !== 'publish' || post_password_required( $post ) ) {
                return '';
            }
        }

        // 使わない投稿タイプ・ページごとのスイッチがオフの投稿は空。
        // その場合は下のインライン CSS/JS にも進まないので、何も出力しない。
        $faqs = sqg_get_faqs( $post_id );
        if ( empty( $faqs ) ) return '';

        // open の正規化: 'first'→'1' / 数値はそのまま / その他→'none'
        $open = strtolower( trim( (string) $atts['open'] ) );
        if ( $open === 'first' ) {
            $open = '1';
        } elseif ( ! ctype_digit( $open ) ) {
            $open = 'none';
        }

        return self::render_faqs( $faqs, [ 'open' => $open ] );
    }

    /**
     * FAQ 配列から「見える FAQ」マークアップを返す（純粋関数・見出しなし）。
     *
     * @param array $faqs [ ['question'=>string,'answer'=>string], ... ]
     * @param array $atts [ 'open' => 'none' もしくは 1始まりの番号文字列 ]
     */
    public static function render_faqs( array $faqs, array $atts = [] ): string {
        $open_raw   = isset( $atts['open'] ) ? (string) $atts['open'] : 'none';
        $open_index = ctype_digit( $open_raw ) ? (int) $open_raw : 0; // 0 = 全閉。範囲外は結果的に全閉。

        $items = '';
        $n     = 0;
        foreach ( $faqs as $row ) {
            if ( ! is_array( $row ) ) continue;
            $q = isset( $row['question'] ) ? trim( (string) $row['question'] ) : '';
            $a = isset( $row['answer'] )   ? trim( (string) $row['answer'] )   : '';
            // 質問か回答のどちらかが空の行は描画しない（自動 JSON-LD 側の採用条件と一致させ、
            // 「表示と構造化データのズレ」を防ぐ）。
            if ( $q === '' || $a === '' ) continue;
            $n++;

            $is_open   = ( $n === $open_index );
            $cls       = 'sqg-faq__item' . ( $is_open ? ' is-open' : '' );
            $open_attr = $is_open ? ' open' : '';

            // 質問はエスケープ。回答は保存時に wp_kses_post 済みのため HTML のまま出し、
            // 入力した改行は wpautop で <br>／段落にする（ショートコードは本文の wpautop の後に動くため）。
            $items .= '<details class="' . esc_attr( $cls ) . '"' . $open_attr . '>'
                    . '<summary class="sqg-faq__q">'
                    . '<span class="sqg-faq__qtext">' . esc_html( $q ) . '</span>'
                    . '<span class="sqg-faq__mark" aria-hidden="true"></span>'
                    . '</summary>'
                    . '<div class="sqg-faq__panel">'
                    . '<div class="sqg-faq__a">' . wpautop( $a ) . '</div>'
                    . '</div>'
                    . '</details>';
        }

        if ( $items === '' ) return '';

        return '<div class="sqg-faq" data-sqg-faq>' . $items . '</div>';
    }

    /**
     * ベース CSS（レイアウト・＋／−マーク・高さアニメーション）とトグル JS を返す。
     * 追加ファイルは読み込まず、すべてインライン。各サイトは CSS で上書き可能。
     */
    public static function assets_html(): string {
        $css = <<<CSS
.sqg-faq{margin:1.5em 0}
.sqg-faq__item{border:1px solid #e2e2e2;border-radius:6px;margin:0 0 .5em;background:#fff}
.sqg-faq__item+.sqg-faq__item{margin-top:.5em}
.sqg-faq__q{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:.9em 1em;font-weight:700;line-height:1.5}
.sqg-faq__q::-webkit-details-marker{display:none}
.sqg-faq__qtext{flex:1 1 auto}
.sqg-faq__mark{position:relative;flex:0 0 auto;width:14px;height:14px;color:#888}
.sqg-faq__mark::before,.sqg-faq__mark::after{content:"";position:absolute;background:currentColor;transition:transform .3s ease}
.sqg-faq__mark::before{top:50%;left:0;width:100%;height:2px;transform:translateY(-50%)}
.sqg-faq__mark::after{left:50%;top:0;width:2px;height:100%;transform:translateX(-50%) scaleY(1)}
.sqg-faq__item.is-open .sqg-faq__mark::after{transform:translateX(-50%) scaleY(0)}
.sqg-faq__panel{overflow:hidden;transition:height .3s ease}
.sqg-faq__item:not([open]) .sqg-faq__panel{height:0}
.sqg-faq__item[open] .sqg-faq__panel{height:auto}
.sqg-faq__a{padding:0 1em 1em;line-height:1.7}
.sqg-faq__a>:first-child{margin-top:0}
.sqg-faq__a>:last-child{margin-bottom:0}
CSS;

        $js = <<<JS
(function(){
  function init(){
    var items = document.querySelectorAll('.sqg-faq__item');
    for(var i=0;i<items.length;i++){ setup(items[i]); }
  }
  function setup(item){
    var summary = item.querySelector('.sqg-faq__q');
    var panel   = item.querySelector('.sqg-faq__panel');
    if(!summary || !panel || item.getAttribute('data-sqg-ready')) return;
    item.setAttribute('data-sqg-ready','1');
    if(item.open){ item.classList.add('is-open'); }
    summary.addEventListener('click', function(e){
      e.preventDefault();
      if(item.classList.contains('is-open')){ close(item, panel); }
      else { open(item, panel); }
    });
  }
  function open(item, panel){
    item.open = true;
    item.classList.add('is-open');
    var target = panel.scrollHeight;
    panel.style.height = '0px';
    requestAnimationFrame(function(){ panel.style.height = target + 'px'; });
    once(panel, function(){ panel.style.height = 'auto'; });
  }
  function close(item, panel){
    var h = panel.scrollHeight;
    panel.style.height = h + 'px';
    requestAnimationFrame(function(){ panel.style.height = '0px'; });
    item.classList.remove('is-open');
    once(panel, function(){ item.open = false; panel.style.height = ''; });
  }
  function once(el, fn){
    var handler = function(){ el.removeEventListener('transitionend', handler); fn(); };
    el.addEventListener('transitionend', handler);
  }
  if(document.readyState === 'loading'){ document.addEventListener('DOMContentLoaded', init); }
  else { init(); }
})();
JS;

        return "<style>{$css}</style>\n<script>{$js}</script>\n";
    }
}
