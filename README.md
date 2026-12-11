# Schema Q&A Generator

投稿・固定ページに Q&A を登録すると、検索エンジン向けの構造化データ（`FAQPage` の JSON-LD）を自動で出力する WordPress プラグイン。ショートコード `[faq]` を使えば、同じ Q&A をページ上に開閉式で表示することもできる。表示と構造化データは同じデータから出るので、内容がずれない。

## 設置

1. `schema-qa-generator/` フォルダごと `wp-content/plugins/` に置くか、zip を管理画面の **プラグイン → 新規追加 → プラグインのアップロード** で入れて有効化する
2. **設定 → Schema Q&A** で、投稿タイプごとに「使わない／すべてのページ／ページごとに選ぶ」を選ぶ（既定は投稿と固定ページが「すべてのページ」）
3. 記事の編集画面の **Q&A 構造化データ** ボックスに、質問と回答を入れて公開する

旧名（綴りの違う `schema-qa-genelator`）が有効なままでも、新しい版を有効化すると旧版を自動で無効化する（削除はしない）。登録済みの Q&A（投稿メタ `_sqg_faqs`）と設定（`sqg_settings`）はそのまま引き継がれる。

## 動作

- **ページごとに選ぶ**: 編集画面の Q&A 欄はスイッチ1行だけになり、オンにしたページで入力欄が開く。オフのページは構造化データも `[faq]`（CSS/JS も）も `sqg_get_faqs()` も空になる。入力した Q&A は消さないので、オンに戻せば元どおり出る（投稿メタ `_sqg_enabled` が `1`／`0`）。切り替える前から Q&A が入っているページはオンのまま。
- **構造化データ**: 対象の投稿タイプの公開ページで、質問と回答の両方がある行だけを `FAQPage` の JSON-LD としてページの末尾（`wp_footer`）に出す。パスワード保護中の記事には出さない。
- **回答の書き方**: `<br>`・`<ul>`/`<ol>`/`<li>`・`<p>`・`<b>`/`<strong>`・`<a>` などの基本的なタグが使える。改行は自動で `<br>`（ページの表示では段落も）になる。1記事あたり最大 50 行。画像やアイコンはページの表示にだけ出し、構造化データには Google が表示に使うタグ（見出し・改行・リスト・リンク・段落・`div`・太字・斜体）だけを残す（属性は `a` の `href` だけ。`/` 始まりのリンクにはサイトの URL を付ける）。
- **ページ上の表示（`[faq]`）**: 本文の好きな位置に開閉式（`<details>`）で出す。見出しは付かない。

| 書き方 | 動き |
|---|---|
| `[faq]` | その記事の Q&A をすべて表示 |
| `[faq open="first"]` | 最初の1件を開いた状態で表示 |
| `[faq open="2"]` | 指定した番号の1件を開いた状態で表示 |
| `[faq id="123"]` | 別の記事（ID 123）の Q&A を表示。公開中でパスワード保護のない記事だけ |
| `[sqg_faq]` | `[faq]` と同じ（ほかのプラグインと名前がぶつかるとき用） |

- **見た目（CSS/JS）**: `[faq]` を置いたページにだけ、1回だけ出す。本文に `[faq]` があるページでは `<head>` に出す（目次プラグインなどが本文を先に裏で組み立てても、本物の本文に効くように）。テーマで見た目と開閉を作るなら、設定の「プラグインの CSS/JS を出力しない」をオンにすると、HTML とクラス（`sqg-faq` など）だけが出る。

## テーマのテンプレートで表示する

構造化データはどちらの方法でもプラグインが出すので、テーマで書く必要はない。

**A. プラグインの見た目をそのまま使う**（プラグインを止めても `[faq]` の文字が出ないよう確かめてから呼ぶ）

```php
<?php
if ( shortcode_exists( 'faq' ) ) {
	echo do_shortcode( '[faq open="first"]' );
}
?>
```

**B. テーマで HTML と見た目を作る**

```php
<?php
$faqs = function_exists( 'sqg_get_faqs' ) ? sqg_get_faqs( get_the_ID() ) : [];
// 質問か回答が空の行は出さない（構造化データと同じ条件にそろえる）
$faqs = array_filter( $faqs, function ( $faq ) {
	return trim( $faq['question'] ) !== '' && trim( $faq['answer'] ) !== '';
} );
if ( $faqs ) : ?>
	<section class="faq">
		<h2>よくある質問</h2>
		<?php foreach ( $faqs as $faq ) : ?>
			<details>
				<summary><?php echo esc_html( $faq['question'] ); ?></summary>
				<div><?php echo wpautop( wp_kses_post( $faq['answer'] ) ); ?></div>
			</details>
		<?php endforeach; ?>
	</section>
<?php endif; ?>
```

`sqg_get_faqs( $post_id )` は `[ [ 'question' => …, 'answer' => … ], … ]` を返す（使わない投稿タイプや、スイッチがオフのページでは空の配列）。テーマで表示するページには `[faq]` を置かない（FAQ が2つ並ぶ）。

同じ内容は、管理画面の **設定 → Schema Q&A** にもコピーボタン付きで載せている。

## 言語

管理画面の文言は英語で書いてあり、日本語は `languages/schema-qa-generator-ja.po`（`.mo` は `msgfmt` で作る）。ユーザーの言語が日本語なら日本語で、それ以外は英語で出る。

- 文言を変えたら `.po` を直して `msgfmt -o languages/schema-qa-generator-ja.mo languages/schema-qa-generator-ja.po`
- テスト（下）が、コードの文言に日本語を直書きしていないことと、すべての文言に日本語訳があることを確かめる

## 更新の知らせ

diagurity.com/wp-plugins/ の更新 JSON を1日1回見て、新しい版があれば WordPress の更新画面に出す（「詳細を表示」は日本語／英語）。
読むのは `https://seccheck-fetcher.odd-brook-2273.workers.dev/wp-plugins/updates/schema-qa-generator.json` への GET 1本だけで、User-Agent は `schema-qa-generator/<版>`（サイトの URL などは付けない）。

## テスト

WordPress を使わずに、スタブで動かす。

```sh
php tests/run.php
```

## 配布用の zip

`sh bin/zip.sh` で `dist/schema-qa-generator-<版>.zip` ができる。中身はコミット済みのファイルだけ（`.git`・`.gitignore`・`bin/`・`tests/` は入らない）。管理画面の「プラグインを追加 → プラグインのアップロード」にそのまま渡せる。

## ライセンス

Copyright (C) 2026 Diagurity (https://diagurity.com/)

GNU General Public License version 2、またはそれ以降の版（GPL-2.0-or-later）で配布する。全文は `LICENSE`。
