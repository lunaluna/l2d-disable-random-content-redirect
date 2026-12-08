<?php
/**
 * Plugin Name:       L2D disable random content redirect
 * Plugin URI:        https://github.com/lunaluna/l2d-disable-random-content-redirect
 * Description:       WordPress 7.2 で追加された /random/ などのランダムな投稿へのリダイレクトを無効化し, URL に付いた ?random も無視します.
 * Version:           1.1.0
 * Tested up to:      7.2
 * Network:           true
 * Author:            lunaluna_dev
 * Author URI:        https://profiles.wordpress.org/lunaluna_dev/
 * Update URI:        false
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       l2d-disable-random-content-redirect
 *
 * WordPress 7.2 では /random/ や /random/category/{term}/ にアクセスすると,
 * ランダムに選ばれた投稿へリダイレクトされる. この機能は既定で有効なので,
 * 意図しないアクセスが起きる. このプラグインは, コアのフィルター
 * wp_enable_random_content_redirect に false を返して, 機能をまるごと止める.
 * あわせて, 7.2 で公開クエリ変数になった random を外し, ?random が付いた URL を
 * 7.1 までと同じ表示にする(1.1.0 から. l2ddrcr_filter_query_vars()).
 *
 * Requires at least はあえて付けない. 7.2 未満ではコアのフィルターが呼ばれないので,
 * 有効化しても何も起きない. 7.2 に上げたときに, そのまま効くようにするため.
 *
 * @package L2D_Disable_Random_Content_Redirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * どの状態でリライトルールを作ったかを記録するオプションの名前.
 *
 * 値は 'disabled'(ランダムな投稿へのリダイレクトが無効な状態で作った)か
 * 'enabled'(有効な状態で作った). どちらも, このプラグインの設定ではなく,
 * コアの wp_is_random_content_redirect_enabled() の最終結果で決める.
 * サイトごとに持つ. l2ddrcr_maybe_refresh_rules() が今の状態と比べて,
 * 違えばルールを作り直す.
 */
const L2DDRCR_STATE_OPTION = 'l2ddrcr_rules_state';

/**
 * このプラグインで無効化するかを返す.
 *
 * 独自フィルター l2ddrcr_disable_random_redirect の値で決める.
 * これは「このプラグインが無効化しようとするか」であり, 最終的に無効になるかではない.
 * 最終的な値は, ほかのプラグインも参加するコアのフィルターで決まる(l2ddrcr_maybe_refresh_rules() を参照).
 *
 * @return bool 無効化するなら true.
 */
function l2ddrcr_should_disable() {
	/**
	 * ランダムな投稿へのリダイレクトを無効化するかを絞り込む.
	 *
	 * サイト側で false を返すと, このプラグインは何もせず, コアの挙動に戻る.
	 * 値を変えると, 次のアクセスでリライトルールが自動で作り直される
	 * (l2ddrcr_maybe_refresh_rules()).
	 *
	 * なお, このプラグインより後の優先度でほかのプラグインが wp_enable_random_content_redirect に
	 * true を返すと, そちらが勝つ(このプラグインは優先度 10 で登録している).
	 *
	 * リクエストによって変わる値(ログインしているか, 管理画面か など)を返してはいけない.
	 * 値が変わるたびにルールを作り直すので, 毎回のアクセスで作り直しが起きてしまう.
	 *
	 * @param bool $disable 無効化するなら true. 既定は true.
	 */
	return (bool) apply_filters( 'l2ddrcr_disable_random_redirect', true );
}

/**
 * ランダムな投稿へのリダイレクトを有効にするかを返す.
 *
 * コアのフィルター wp_enable_random_content_redirect に登録する.
 * このフィルターの値は, リライトルールの生成(class-wp-rewrite.php の random_rewrite_rules()),
 * リクエストの処理(class-wp.php の WP::handle_random()),
 * wp_is_random_content_query() のすべてで使われる. なので false を返せば,
 * /random/ だけでなく /random/category/... や /random/author/... などもまとめて止まる.
 *
 * random スラッグの固定ページ・投稿・カスタム投稿タイプがあっても無効化する.
 * 無効化しても, それらは自分のリライトルールで表示されるので壊れない
 * (7.2-RC3 のソースで確認済み. 詳しくは README).
 *
 * @param bool $enabled ランダムな投稿へのリダイレクトを有効にするか. コアの既定は true.
 * @return bool 有効にするなら true.
 */
function l2ddrcr_filter_enable( $enabled ) {
	if ( l2ddrcr_should_disable() ) {
		return false;
	}

	// 無効化しないときは, 受け取った値をそのまま返す. 他のプラグインが付けた値を壊さないため.
	return (bool) $enabled;
}
add_filter( 'wp_enable_random_content_redirect', 'l2ddrcr_filter_enable' );

/**
 * 公開クエリ変数から random を外す.
 *
 * WordPress 7.2 で, random が公開クエリ変数に加わった(class-wp.php の $public_query_vars).
 * このため, リダイレクトを止めていても, URL に ?random が付くと表示が 7.1 までと変わる.
 *
 * - トップページ: /?random=1 が「ホームページに表示する固定ページ」ではなく投稿一覧になる.
 *   class-wp-query.php の parse_query() は, クエリが空(または preview / page / paged / cpage だけ)の
 *   ときにだけ固定ページを表示する. random が入ると, 値に関係なくこの条件から外れる.
 * - アーカイブ: /category/news/?random で is_random() が true になる(class-wp-query.php の parse_query()).
 *
 * query_vars フィルターは WP::parse_request() の中でだけ呼ばれ(7.2-RC6 では class-wp.php 310 行),
 * その一覧にある名前だけが GET / POST とリライトルールの一致結果から拾われる.
 * なので, ここで外せば ?random は無視され, 7.1 までと同じ表示になる.
 * リダイレクトはしない(?random を付けたままの URL で, そのまま 200 を返す).
 *
 * new WP_Query( array( 'random' => 1 ) ) のようにコードから直接渡す場合には効かない.
 * リクエストの解析を通らないため.
 *
 * 外すのは, このプラグインがリダイレクトを止めているときだけ(l2ddrcr_should_random_query_var_be_removed()).
 *
 * @param mixed $public_query_vars 公開クエリ変数の名前の配列.
 * @return mixed random を外した配列. 配列でないときは, 受け取った値をそのまま返す.
 */
function l2ddrcr_filter_query_vars( $public_query_vars ) {
	// ほかのプラグインが配列以外を返したときは, 触らずに返す.
	if ( ! is_array( $public_query_vars ) ) {
		return $public_query_vars;
	}

	if ( ! l2ddrcr_should_random_query_var_be_removed() ) {
		return $public_query_vars;
	}

	// array_diff() はキーを残すので, array_values() で詰め直す.
	return array_values( array_diff( $public_query_vars, array( 'random' ) ) );
}
add_filter( 'query_vars', 'l2ddrcr_filter_query_vars' );

/**
 * 公開クエリ変数から random を外してよいかを返す.
 *
 * 次のすべてを満たすときだけ外す.
 *
 * 1. 7.2 以上である. 7.2 未満のコアには random が無い. その版で random があれば,
 *    ほかのプラグインが自分で足したものなので, 消してはいけない.
 * 2. このプラグインが無効化しようとしている(独自フィルター l2ddrcr_disable_random_redirect が true).
 *    false を返したときは外さず, コアの挙動に戻す.
 * 3. 最終的にもリダイレクトが無効になっている(wp_is_random_content_redirect_enabled() が false).
 *    ほかのプラグインが後の優先度で true を返して有効に戻した場合, /random/ のルール(random=1)は
 *    保存されている. ここで外すと, そのルールに一致しても random が拾われず, /random/ が
 *    トップページなどを表示してしまう(2026-12-08, 7.2-RC6 の通しテスト S8 で確認).
 * 4. random をクエリ変数として使う投稿タイプ・タクソノミーが無い.
 *    スラッグが random の投稿タイプは, 既定でクエリ変数 random を使い, 自分で公開クエリ変数に足す
 *    (class-wp-post-type.php の add_rewrite_rules() の中の $wp->add_query_var()).
 *    外すと, /random/foo/ のような個別ページが表示できなくなる(2026-12-08, 通しテスト S12 で確認).
 *    この場合は 7.1 までも random がクエリ変数だったので, 外さないほうが 7.1 と同じになる.
 *
 * ほかのプラグインだけがコアのフィルター wp_enable_random_content_redirect で止めている場合
 * (2 を満たさない場合)は外さない. そのプラグインの判断に任せる(2026-12-08 にユーザーが決定).
 *
 * @return bool 外してよいなら true.
 */
function l2ddrcr_should_random_query_var_be_removed() {
	if ( ! l2ddrcr_is_supported() || ! l2ddrcr_should_disable() || wp_is_random_content_redirect_enabled() ) {
		return false;
	}

	// query_var は, 使わない投稿タイプ・タクソノミーでは false になる. 文字列のときだけ比べる.
	foreach ( array_merge( get_post_types( array(), 'objects' ), get_taxonomies( array(), 'objects' ) ) as $object ) {
		if ( 'random' === $object->query_var ) {
			return false;
		}
	}

	return true;
}

/**
 * この WordPress にランダムな投稿へのリダイレクトの機能があるかを返す.
 *
 * バージョン番号では判定しない. version_compare( '7.2-RC3', '7.2', '>=' ) は false になり,
 * RC や beta で機能があっても「ない」と判定してしまうため.
 * 代わりに, 7.2 で追加された関数があるかを見る.
 *
 * @return bool 機能があるなら true.
 */
function l2ddrcr_is_supported() {
	return function_exists( 'wp_is_random_content_redirect_enabled' );
}

/**
 * 必要なときだけ, リライトルールを作り直す.
 *
 * /random/ のルールは rewrite_rules オプションに保存されているので,
 * フィルターの値が変わっただけでは消えたり戻ったりしない.
 * そこで, どの状態でルールを作ったかを L2DDRCR_STATE_OPTION に記録しておき,
 * 今の状態と違えば作り直す. 次のような場面で効く.
 *
 * - 有効化した直後(記録が無い).
 * - マルチサイトでネットワーク有効化したあとの各サイト(記録が無い).
 * - 独自フィルター l2ddrcr_disable_random_redirect の値を変えたとき.
 * - ほかのプラグインが wp_enable_random_content_redirect の値を変えたとき
 *   (そのプラグインを入れた・外した・設定を変えた など).
 * - WordPress を 7.2 に上げたとき(7.2 未満では記録しないので, 記録が無い).
 *
 * 状態は, 独自フィルターの値ではなく wp_is_random_content_redirect_enabled() の最終結果で決める.
 * ルールを作るとき(class-wp-rewrite.php の random_rewrite_rules())も同じ関数を見るので,
 * 記録とルールが必ず同じ値にもとづく. 独自フィルターの値で決めていたときは,
 * ほかのプラグインがコアのフィルターで false を返していると, 実際は無効なのに 'enabled' と記録し,
 * そのプラグインを外したあとも作り直しが起きなかった(2026-11-26 のレビューの指摘 1).
 *
 * ルールの中身(random=1 のルールがあるか)では判定しない. 他のプラグインが
 * random_rewrite_rules フィルターで random のルールを空にしていると,
 * 作り直しても食い違ったままになり, 毎回作り直してしまうため.
 *
 * wp_loaded で動かすのは, 投稿タイプやタクソノミーが init で登録し終わってから
 * 作り直すため. flush_rules() も wp_loaded 前だと wp_loaded まで待つ作りになっている
 * (class-wp-rewrite.php の flush_rules()). 同じリクエストのルーティング
 * (WP::parse_request())はこのあとなので, 作り直したルールがすぐ使われる.
 *
 * @return void
 */
function l2ddrcr_maybe_refresh_rules() {
	// 7.2 未満には /random/ のルールが無いので, 何もしない.
	if ( ! l2ddrcr_is_supported() ) {
		return;
	}

	$state = wp_is_random_content_redirect_enabled() ? 'enabled' : 'disabled';

	if ( get_option( L2DDRCR_STATE_OPTION ) === $state ) {
		return;
	}

	// .htaccess は変わらないので, ソフトフラッシュ(false)でよい.
	flush_rewrite_rules( false );

	// 作り直したあとで記録する. 記録はルールを作り直したかどうかに関係なく更新するので,
	// ルールの中身が変わらない場合でも, 次のアクセスで作り直しが繰り返されることはない.
	update_option( L2DDRCR_STATE_OPTION, $state );
}
add_action( 'wp_loaded', 'l2ddrcr_maybe_refresh_rules' );

/**
 * 1 つのサイトのリライトルールと記録を消す.
 *
 * ルールは, そのサイトへの次のアクセスで作り直される
 * (class-wp-rewrite.php の wp_rewrite_rules() は, rewrite_rules が空なら作り直す).
 *
 * その場で flush_rewrite_rules() しないのは, switch_to_blog() で別のサイトに切り替えても
 * $wp_rewrite(パーマリンク構造や, 登録済みの投稿タイプのルール)は切り替わらないため
 * (ms-blogs.php の switch_to_blog() は $wp_rewrite を作り直さない).
 * その場で作ると, 今のサイトの設定で別のサイトのルールを作ってしまう.
 *
 * @return void
 */
function l2ddrcr_reset_site_rules() {
	delete_option( 'rewrite_rules' );
	delete_option( L2DDRCR_STATE_OPTION );
}

/**
 * 有効化・無効化の対象になったサイトで, リライトルールと記録を消す.
 *
 * ネットワーク有効化・無効化のときは, ネットワーク内のすべてのサイトが対象.
 * 有効化・無効化のフックは操作したサイトでしか呼ばれないので, ここで全サイトを回る.
 * 回らないと, 他のサイトには古いルールが残る
 * (2026-11-26, wp-env のマルチサイトで確認. 有効化後も /site2/random/ がホームを表示した).
 *
 * サイト数がとても多いネットワークでの処理時間は未実測.
 *
 * ヘッダーに Network: true を付けているので, マルチサイトでは $network_wide は通常 true になる
 * (activate_plugin() は Network: true のプラグインを必ずネットワーク単位で有効化する).
 * $network_wide が false の分かれ道は, シングルサイトのためのもの.
 *
 * @param bool $network_wide ネットワーク有効化・無効化なら true.
 * @return void
 */
function l2ddrcr_reset_rules( $network_wide ) {
	if ( ! is_multisite() || ! $network_wide ) {
		l2ddrcr_reset_site_rules();
		return;
	}

	// number を 0 にすると件数の上限が外れる(class-wp-site-query.php. 既定は 100 件).
	$site_ids = get_sites(
		array(
			'fields'     => 'ids',
			'number'     => 0,
			'network_id' => get_current_network_id(),
		)
	);

	foreach ( $site_ids as $site_id ) {
		switch_to_blog( $site_id );
		l2ddrcr_reset_site_rules();
		restore_current_blog();
	}
}

/**
 * 有効化したときに, リライトルールを消して, 作り直させる.
 *
 * 消したルールは, 各サイトへの次のアクセスで作り直される.
 * そのときはこのプラグインが読み込まれているので, /random/ のルールが無い状態で作られる.
 * 記録も消すので, l2ddrcr_maybe_refresh_rules() も一度だけ作り直して記録する.
 *
 * @param bool $network_wide ネットワーク有効化なら true.
 * @return void
 */
function l2ddrcr_activate( $network_wide = false ) {
	if ( ! l2ddrcr_is_supported() ) {
		return;
	}

	l2ddrcr_reset_rules( (bool) $network_wide );
}
register_activation_hook( __FILE__, 'l2ddrcr_activate' );

/**
 * 無効化したときに, リライトルールを消して, 作り直させる.
 *
 * 次のアクセスからはこのプラグインが読み込まれないので, コアの /random/ のルールが戻る.
 * 記録も消す. 消さないと, また有効化したときに「記録どおり」と判断されて,
 * コアのルールが残ったままになる.
 *
 * 無効化のフックが呼ばれる時点では, まだ l2ddrcr_filter_enable() が登録されている.
 * このリクエストの中でルールが作り直された場合に, 無効化したルールが保存されないよう,
 * フィルターも外しておく.
 *
 * @param bool $network_wide ネットワーク無効化なら true.
 * @return void
 */
function l2ddrcr_deactivate( $network_wide = false ) {
	if ( ! l2ddrcr_is_supported() ) {
		return;
	}

	remove_filter( 'wp_enable_random_content_redirect', 'l2ddrcr_filter_enable' );
	remove_action( 'wp_loaded', 'l2ddrcr_maybe_refresh_rules' );
	l2ddrcr_reset_rules( (bool) $network_wide );
}
register_deactivation_hook( __FILE__, 'l2ddrcr_deactivate' );
