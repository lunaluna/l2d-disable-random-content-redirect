# L2D disable random content redirect

WordPress 7.2 で追加された「ランダムな投稿へのリダイレクト」(`/random/` など)を無効化するプラグインです。URL に付いた `?random` も無視し、7.1 までと同じ表示にします。

- バージョン: 1.0.0
- プラグインのスラッグ: `l2d-disable-random-content-redirect`
- 動作確認: WordPress 7.2-RC6(シングルサイト・サブディレクトリ型とサブドメイン型のマルチサイト)、7.1.5(シングルサイト)。いずれも wp-env。1.0.0 は 7.2-RC3 でも確認

## 何をするか

WordPress 7.2 では、次のような URL にアクセスすると、ランダムに選ばれた投稿へ 302 でリダイレクトされます。この機能は既定で有効です。

- `/random/`
- `/random/category/{ターム}/`、`/random/author/{ユーザー}/` などのアーカイブ
- アーカイブの URL に `?random` を付けたもの(例: `/category/news/?random`)

このプラグインは、コアのフィルター `wp_enable_random_content_redirect` に `false` を返し、これらをまとめて無効化します。有効化すると次のようになります。

| URL | 有効化前 | 有効化後 |
| --- | --- | --- |
| `/random/` | 302(ランダムな投稿へ) | 404 |
| `/random/category/news/` | 302 | 404 |
| `/random/author/admin/` | 302 | 404 |
| `/category/news/?random` | 302 | 200(普通のカテゴリーアーカイブ) |
| `/?s=hello&random` | 301(`/?s=hello` へ) | 200(普通の検索結果) |

### `?random` のクエリ文字列を無視する(1.1.0 から)

WordPress 7.2 では、`random` が公開クエリ変数になりました。このため、リダイレクトを止めていても、URL に `?random` が付くと表示が 7.1 までと変わります。特に「ホームページの表示」を固定ページにしているサイトで、`/?random=1` が固定ページではなく投稿一覧になります(`random` の値は関係ありません)。

このプラグインは、リダイレクトを止めているとき、`query_vars` フィルターで `random` を公開クエリ変数から外します。`?random` は無視され、7.1 までと同じ表示になります。リダイレクトはしません(`?random` を付けたままの URL で表示します)。

| URL(ホームページに固定ページを表示する設定) | 7.2 + 1.0.0 | 7.2 + 1.1.0(7.1 と同じ) |
| --- | --- | --- |
| `/?random=1`、`/?random`、`/?random=0` | 200(投稿一覧) | 200(固定ページ) |
| `/category/news/?random` | 200(`is_random()` が `true`) | 200(`is_random()` が `false`) |

7.1.5 と、7.2-RC6 + 1.1.0 で、`?random` を付けた URL やパスに `random` を含む URL など 16 の URL を比べ、すべて同じ結果になることを確かめました。`/?random=`(値が空)は 301 で `/?random` に転送されますが、これはトップページでのコアの転送で、7.1.5 でも同じです。

次のときは `random` を外しません。

- 独自フィルター `l2ddrcr_disable_random_redirect` で `false` を返したとき(コアの挙動に戻す)
- このプラグインが止めていても、ほかのプラグインが後の優先度で `wp_enable_random_content_redirect` に `true` を返し、リダイレクトが有効に戻ったとき。外すと、`/random/` のルールが効かなくなるためです
- ほかのプラグインだけが `wp_enable_random_content_redirect` で止めているとき(そのプラグインの判断に任せます)
- `random` をクエリ変数に使う投稿タイプ・タクソノミーがあるとき(例: スラッグが `random` のカスタム投稿タイプ)。外すと、その個別ページなどが表示できなくなるためです。この場合は 7.1 でも `random` がクエリ変数なので、外さないほうが 7.1 と同じになります

`new WP_Query( array( 'random' => 1 ) )` のように、コードから直接 `random` を渡す場合には影響しません。

## 使い方

有効化するだけです。設定画面はありません。

- 有効化したとき、リライトルールを消します。次のアクセスで、`/random/` のルールが無い状態で作り直されます。
- 無効化したとき、リライトルールを消します。次のアクセスで、`/random/` のルールが元に戻ります。
- WordPress 7.2 未満では何もしません。7.2 に上げると、次のアクセスからそのまま効きます。

### マルチサイト

プラグインのヘッダーに `Network: true` を付けているので、マルチサイトでは**ネットワーク単位でしか有効化・無効化できません**。ネットワーク管理者が、すべてのサイトについてまとめて決めます。各サイトの管理画面には「有効化」のリンクが出ず、WP-CLI などで 1 つのサイトから有効化しても、ネットワーク単位の有効化になります(`wp-admin/includes/plugin.php` の `activate_plugin()`)。

ネットワークで有効化・無効化したときは、ネットワーク内のすべてのサイトのリライトルールを消します。各サイトのルールは、そのサイトへの次のアクセスで作り直されます。

| 操作 | 結果 |
| --- | --- |
| ネットワークで有効化 | すべてのサイトで無効化される |
| ネットワーク有効化中にサイトを追加 | 追加したサイトも無効化される |
| ネットワークで無効化 | すべてのサイトでコアの挙動に戻る |
| 1 つのサイトから有効化しようとする | ネットワーク単位の有効化になる |

一部のサイトだけコアの挙動に戻したいときは、そのサイトで独自フィルター `l2ddrcr_disable_random_redirect` に `false` を返してください(下の「フィルター」)。

### ルールの自動の作り直し

どの状態でリライトルールを作ったかを、サイトごとにオプション `l2ddrcr_rules_state` に記録しています。記録するのは、このプラグインの設定ではなく、コアの `wp_is_random_content_redirect_enabled()` の最終結果(ほかのプラグインがコアのフィルター `wp_enable_random_content_redirect` で変えた値も含む)です。アクセスがあったとき(`wp_loaded`)に今の状態と食い違っていれば、ルールを作り直します。このため、次の場面でパーマリンク設定を保存する必要はありません。

- 独自フィルター `l2ddrcr_disable_random_redirect` の値を変えたとき
- ほかのプラグインが `wp_enable_random_content_redirect` の値を変えたとき(そのプラグインを入れた・外した・設定を変えた など)
- ネットワークで有効化したあとの各サイト
- WordPress を 7.2 に上げたとき

記録は、プラグインを無効化したときに消します。

## `random` スラッグの既存コンテンツとの関係

`random` スラッグのページなどがあっても、無効化します。無効化しても、それらは自分のリライトルールで表示されるので、表示できなくなることはありません(7.2-RC3 で確認)。

| 既存のコンテンツ | 有効化後の表示 |
| --- | --- |
| トップレベルの固定ページ `/random/` | 固定ページが表示される |
| 投稿 `random`(パーマリンクが `/%postname%/`) | 投稿が表示される |
| カスタム投稿タイプ(スラッグ `random`)のアーカイブ・個別投稿 | そのまま表示される |
| 子ページ(例: `/about/random/`) | 影響なし |

なお、コアは `random` スラッグのトップレベルの固定ページがあると `/random/` のルールだけを省きますが、`/random/category/…` などは有効なまま残します。このプラグインは、それらもまとめて無効化します。

## フィルター

### `l2ddrcr_disable_random_redirect`

無効化するかを返します。既定は `true`(無効化する)です。`false` を返すと、このプラグインは何もせず、コアの挙動に戻ります(`random` も公開クエリ変数から外しません)。

```php
// 例: このサイトでは /random/ を使う.
add_filter( 'l2ddrcr_disable_random_redirect', '__return_false' );
```

値を変えると、次のアクセスでリライトルールが自動で作り直され、切り替わります。パーマリンク設定を保存する必要はありません。マルチサイトでは、サイトごとに別の値を返せます。

**リクエストによって変わる値を返さないでください。** たとえば、ログインしているかどうかや、管理画面かどうかで値を変えると、値が変わるたびにルールを作り直すため、アクセスのたびに作り直しが起きてしまいます。ほかのプラグインが `wp_enable_random_content_redirect` に返す値も同じです。

### ほかのプラグインとの関係

このプラグインは、コアのフィルター `wp_enable_random_content_redirect` に優先度 10 で登録しています。

- ほかのプラグインが**後の優先度**(11 以上)で `true` を返すと、そちらが優先され、ランダムな投稿へのリダイレクトは有効になります。
- このプラグインを無効化しない設定(独自フィルターが `false`)のときは、受け取った値をそのまま返します。先にほかのプラグインが `false` にしていれば、無効のままです。

どちらの場合も、リライトルールは最終結果に合わせて自動で作り直されます。`random` を公開クエリ変数から外すかも、最終結果で決まります(最終的にリダイレクトが有効なら外しません)。

## 注意

- **`/random/` が 404 にならず、別のページへ 301 でリダイレクトされることがあります。** スラッグが `random` で**始まる**公開済みの投稿・ページ(例: `random-notes`、子ページ `/about/random/`)があると、404 の URL から投稿を推測して転送するコアの機能(`redirect_guess_404_permalink()`)が働くためです。コアは `post_name LIKE 'random%'` で探すので、`my-random-post` のように途中に `random` を含むだけのスラッグは対象外です。候補が複数あるときにどれへ転送されるかは決まっていません。
  - これは 404 の URL 全般に対するコアの挙動で、WordPress 7.2 より前と同じです。このプラグインでは止めません。
  - 止めたいときは `add_filter( 'do_redirect_guess_404_permalink', '__return_false' );` を使います(サイト全体の推測リダイレクトが止まります)。
  - 確認したパーマリンク構造は `/%postname%/` だけです。
- 1.0.0 では `random` が公開クエリ変数のまま残り、`/category/news/?random` で `is_random()` が `true` を返していました。1.1.0 からは `random` を外すので、`false` になります(上の「`?random` のクエリ文字列を無視する」)。ただし、上に書いた「外さない」場合は、今も `true` になります。
- ほかのプラグインが `random_rewrite_rules` フィルターで `/random/` のルールを足した場合、ルールには一致しますが、リダイレクトはされません。

## 今後の課題

- **サイト数がとても多いネットワークでの、ネットワーク有効化・無効化の処理時間。** ネットワークで有効化・無効化すると、すべてのサイトを順に切り替えてリライトルールと記録を消します(`get_sites()` で全サイトの ID を一度に取得)。サイト数が多いと、PHP の最大実行時間を超えたり、途中で止まって一部のサイトだけ処理された状態になったりする可能性があります。現状は子サイトが 100 を超える使い方を想定していないため対応していません。必要になったら、想定する最大のサイト数で処理時間を測り、サイトを分けて取得・処理する方法などを検討します。

## 開発

### コーディング規約のチェック

PHPCS(WordPress Coding Standards)と PHPCompatibilityWP を Composer の開発用の依存で入れています。設定は `phpcs.xml.dist` です。

```sh
composer install
composer lint                # PHPCS(WordPress)
vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 7.4- --extensions=php --ignore='*/vendor/*' .
```

### CI(GitHub Actions)

`.github/workflows/ci.yml` が、main への push と PR で次をチェックします。

- PHP の構文チェック(PHP 7.4 と 8.4)
- PHPCS(WordPress)
- PHPCompatibilityWP(PHP 7.4 以降)
- シェルスクリプトの構文チェックと、配布用の ZIP を作れるか

PHPUnit と HTTP の通しテストは、WordPress 7.2 以降と wp-env(Docker)が要るため、CI では動かしていません。下の「テスト」の手順で手元で実行してください。

### リリース

1. プラグインのヘッダーの `Version:` と、この README の「バージョン」を新しいバージョンにする
2. `CHANGELOG.md` に `## [x.y.z] - 日付` の節を書く(この節がリリースノートになる)
3. main にマージしてから、**`v` を付けない**タグ(例: `1.0.0`)を push する
4. `.github/workflows/release.yml` が配布用の ZIP を作り、**下書き(draft)**の GitHub Release を作る
5. Release に添付された ZIP の中身を確かめてから、`gh release edit <タグ> --draft=false` で公開する

配布用の ZIP は、手元でも `bash bin/build-zip.sh` で作れます。ZIP に入れないファイルは `.distignore` に書きます。リリースのワークフローは [lunaluna/l2d-wp-github-update-lib](https://github.com/lunaluna/l2d-wp-github-update-lib) の再利用ワークフロー(`plugin-release.yml` 1.3.1)を使っています。

## テスト

wp-env(Docker)を使います。動作確認したのは wp-env 8.4.0 と 10.39.0 です。

wp-env 10.39.0 の tests-cli コンテナには PHPUnit 10.5 だけが入っていて、WordPress のテストに必要な Yoast PHPUnit Polyfills がありません(2026-12-08 に確認)。そのままでは「The PHPUnit Polyfills library is a requirement」で止まるので、最初に一度だけ、コンテナに PHPUnit 9.6 と Polyfills を入れてください。

```sh
wp-env run tests-cli -- bash -c 'composer global require --dev -W --no-interaction "phpunit/phpunit:^9.6" "yoast/phpunit-polyfills:^1.1 || ^2.0 || ^3.0 || ^4.0"'
```

### PHPUnit の統合テスト

`tests/phpunit/` にあります。wp-env の tests-cli コンテナに入っている PHPUnit・WordPress のテスト用ライブラリ・Yoast PHPUnit Polyfills を使うので、このリポジトリで `composer install` をする必要はありません。WordPress 7.2 以降の環境で実行してください(7.2 未満ではスキップされます)。

```sh
# このプラグインを wp-content/plugins/l2d-disable-random-content-redirect にマウントした wp-env の環境で
wp-env run tests-cli --env-cwd=wp-content/plugins/l2d-disable-random-content-redirect -- bash -c 'phpunit -c phpunit.xml.dist'
wp-env run tests-cli --env-cwd=wp-content/plugins/l2d-disable-random-content-redirect -- bash -c 'phpunit -c phpunit-multisite.xml.dist'
```

- `phpunit.xml.dist` はシングルサイト、`phpunit-multisite.xml.dist` はマルチサイト(サブディレクトリ型)です。コアのテスト用ライブラリはサブドメイン型のマルチサイトを作れないため、サブドメイン型は次の HTTP の通しテストで確かめます。
- `phpunit` は `bash -c` を通して実行します(直接 `wp-env run tests-cli phpunit` とすると、PATH に見つからないことがありました)。

### HTTP の通しテスト

`tests/e2e/` にあります。実際に URL にアクセスして、応答(ステータスコード・転送先・表示されたページ)と、保存されたリライトルールの状態を期待値と照らし合わせます。Node.js が必要です。

```sh
# 1. 環境を作る(<型> は single / subdir / subdomain)
tests/e2e/setup.sh <型> <WordPress 7.2 以降の zip> <作業ディレクトリ> <ポート>

# 2. テストを流す(何度流しても同じ結果になります)
tests/e2e/test-single.sh <作業ディレクトリ> <ポート>
tests/e2e/test-multisite.sh subdir <作業ディレクトリ> <ポート>
tests/e2e/test-multisite.sh subdomain <作業ディレクトリ> <ポート>
```

- 環境ごとに、ポートは `<ポート>` と `<ポート>+1`(wp-env のテスト用のサイト)を使います。
- テスト専用の MU プラグイン `tests/e2e/mu-plugins/l2ddrcr-e2e.php` を読み込みます。本番のサイトには入れないでください。
- 終わったら、作業ディレクトリの `env/` で `wp-env destroy` を実行し、作業ディレクトリを消してください。

## 参考

- [Your content is going to get more random](https://make.wordpress.org/core/2026/11/05/your-content-is-going-to-get-more-random/)(Make WordPress Core)

## ライセンス

GPL-2.0-or-later
