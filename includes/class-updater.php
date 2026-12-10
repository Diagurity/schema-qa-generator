<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 更新の知らせ（diagurity.com/wp-plugins/ から配るプラグイン共通の更新チェッカー）
 *
 * 配信元の JSON（version / download_url / sections など）を1日1回読み、WordPress 標準の
 * プラグイン更新（「更新があります」の表示・ワンクリック更新・自動更新）に載せる。
 * wordpress.org には登録しない配り方。
 *
 * 読み先は diagurity.com ではなく、配信用の中継（Cloudflare Worker）の
 *   https://seccheck-fetcher.odd-brook-2273.workers.dev/wp-plugins/updates/schema-qa-generator.json
 * （CoreServer 上の WordPress からは diagurity.com へ直接つながらないため）。
 * 外へ送るのはこの GET 1本だけ。User-Agent を「slug/版」に置き換え、サイトの URL は送らない
 * （WordPress 既定の User-Agent にはサイトの URL が入る）。
 */
class SQG_Updater {

    private string $file;          // メインプラグインファイルのフルパス
    private string $basename;      // 例: schema-qa-generator/schema-qa-generator.php
    private string $slug;          // 例: schema-qa-generator
    private string $metadata_url;  // 読む JSON の URL
    private string $version;       // 今の版（User-Agent に使う）
    private string $cache_key;

    public function __construct( string $file, string $metadata_url, string $version ) {
        $this->file         = $file;
        $this->basename     = plugin_basename( $file );
        $dir                = dirname( $this->basename );
        $this->slug         = ( $dir === '.' || $dir === '' ) ? basename( $file, '.php' ) : $dir;
        $this->metadata_url = $metadata_url;
        $this->version      = $version;
        $this->cache_key    = 'sqg_update_' . md5( $this->metadata_url );

        add_filter( 'pre_set_site_transient_update_plugins', [ $this, 'inject_update' ] );
        add_filter( 'plugins_api', [ $this, 'plugins_api' ], 10, 3 );
        // 「更新を確認」を押したときと、更新が終わったときは取り直す
        add_action( 'load-update-core.php', [ $this, 'flush_cache' ] );
        add_action( 'upgrader_process_complete', [ $this, 'flush_cache' ] );
    }

    /**
     * 配信元の情報を読む。成功も失敗も1日保存する（落ちていても管理画面を遅くしない）。
     */
    private function fetch(): ?object {
        $cached = get_transient( $this->cache_key );
        if ( $cached !== false ) {
            return is_object( $cached ) ? $cached : null;
        }

        $res = wp_remote_get( $this->metadata_url, [
            'timeout'    => 5,
            'user-agent' => $this->slug . '/' . $this->version,
            'headers'    => [ 'Accept' => 'application/json' ],
        ] );

        $data = null;
        if ( ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) === 200 ) {
            $decoded = json_decode( wp_remote_retrieve_body( $res ) );
            if ( is_object( $decoded ) && ! empty( $decoded->version ) && ! empty( $decoded->download_url ) ) {
                $data = $decoded;
            }
        }

        set_transient( $this->cache_key, $data ?? [], DAY_IN_SECONDS );
        return $data;
    }

    /**
     * 更新の一覧に自分の行を載せる
     */
    public function inject_update( $transient ) {
        if ( ! is_object( $transient ) ) {
            return $transient;
        }

        $info = $this->fetch();
        if ( ! $info ) {
            return $transient;
        }

        $installed = isset( $transient->checked[ $this->basename ] )
            ? $transient->checked[ $this->basename ]
            : $this->installed_version();

        if ( ! $installed ) {
            return $transient;
        }

        $payload = (object) [
            'id'           => $this->basename,
            'slug'         => $this->slug,
            'plugin'       => $this->basename,
            'new_version'  => (string) $info->version,
            'url'          => isset( $info->homepage ) ? (string) $info->homepage : '',
            'package'      => (string) $info->download_url,
            'tested'       => isset( $info->tested ) ? (string) $info->tested : '',
            'requires_php' => isset( $info->requires_php ) ? (string) $info->requires_php : '',
        ];

        if ( version_compare( (string) $info->version, (string) $installed, '>' ) ) {
            $transient->response[ $this->basename ] = $payload;
        } else {
            // 最新なら no_update に載せる（一覧に自動更新の切り替えが出る）
            unset( $payload->package );
            $transient->no_update[ $this->basename ] = $payload;
        }

        return $transient;
    }

    /**
     * 「詳細を表示」の中身。説明と変更履歴は、ユーザーの言語が日本語なら日本語、それ以外は英語。
     */
    public function plugins_api( $result, $action, $args ) {
        if ( $action !== 'plugin_information' ) {
            return $result;
        }
        if ( empty( $args->slug ) || $args->slug !== $this->slug ) {
            return $result;
        }

        $info = $this->fetch();
        if ( ! $info ) {
            return $result;
        }

        $lang     = strpos( (string) get_user_locale(), 'ja' ) === 0 ? 'ja' : 'en';
        $sections = [];
        foreach ( [ 'description', 'changelog' ] as $key ) {
            $section          = $info->sections->{$key} ?? '';
            $sections[ $key ] = is_object( $section ) ? (string) ( $section->{$lang} ?? '' ) : (string) $section;
        }

        return (object) [
            'name'          => isset( $info->name ) ? (string) $info->name : $this->slug,
            'slug'          => $this->slug,
            'version'       => (string) $info->version,
            'author'        => '<a href="https://diagurity.com/wp-plugins/">Diagurity</a>',
            'homepage'      => isset( $info->homepage ) ? (string) $info->homepage : '',
            'download_link' => (string) $info->download_url,
            'requires'      => isset( $info->requires ) ? (string) $info->requires : '',
            'tested'        => isset( $info->tested ) ? (string) $info->tested : '',
            'requires_php'  => isset( $info->requires_php ) ? (string) $info->requires_php : '',
            'last_updated'  => isset( $info->last_updated ) ? (string) $info->last_updated : '',
            'sections'      => $sections,
        ];
    }

    public function flush_cache(): void {
        delete_transient( $this->cache_key );
    }

    private function installed_version(): string {
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $data = get_plugin_data( $this->file, false, false );
        return isset( $data['Version'] ) ? (string) $data['Version'] : '';
    }
}
