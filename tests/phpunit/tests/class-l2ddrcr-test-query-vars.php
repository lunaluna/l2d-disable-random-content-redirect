<?php
/**
 * 公開クエリ変数から random を外すテスト(1.1.0).
 *
 * シングルサイトとマルチサイトのどちらでも動く.
 *
 * @package L2D_Disable_Random_Content_Redirect
 */

/**
 * L2DDRCR_Test_Query_Vars.
 *
 * プラグインの l2ddrcr_filter_query_vars() で, ?random が付いた URL が 7.1 までと同じ表示になることを確かめる.
 */
class L2DDRCR_Test_Query_Vars extends L2DDRCR_Test_Base {

	/**
	 * 各テストの前に, グローバルの $wp の公開クエリ変数をコアの既定に戻す.
	 *
	 * WP::parse_request() は, query_vars フィルターの結果を $wp->public_query_vars に書き戻す
	 * (class-wp.php). go_to() のあとに残った一覧が次のテストに持ち越されないようにする.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->reset_public_query_vars();
	}

	/**
	 * グローバルの $wp の公開クエリ変数を, コアの既定(WP クラスのプロパティの初期値)に戻す.
	 *
	 * @return void
	 */
	protected function reset_public_query_vars() {
		$wp                               = new WP();
		$GLOBALS['wp']->public_query_vars = $wp->public_query_vars;
	}

	/**
	 * コアの既定の公開クエリ変数に, query_vars フィルターをかけた結果を返す.
	 *
	 * @return mixed フィルターをかけた結果.
	 */
	protected function filtered_core_query_vars() {
		$wp = new WP();
		// コアのフックを, コアと同じ引数で呼ぶ(WP::parse_request() の再現). 接頭辞は付けられない.
		return apply_filters( 'query_vars', $wp->public_query_vars ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * トップページに固定ページを表示する設定にして, その固定ページの ID を返す.
	 *
	 * @return int 固定ページの ID.
	 */
	protected function set_static_front_page() {
		$front = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Front',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		return $front;
	}

	/**
	 * 前提: 7.2 のコアの既定には random が入っている. 入っていなければ, このテストの意味がない.
	 *
	 * @return void
	 */
	public function test_core_has_random_query_var() {
		$wp = new WP();
		$this->assertContains( 'random', $wp->public_query_vars );
	}

	/**
	 * 既定では, 公開クエリ変数から random が外れる. ほかの変数は残る.
	 *
	 * @return void
	 */
	public function test_random_is_removed_by_default() {
		$vars = $this->filtered_core_query_vars();

		$this->assertNotContains( 'random', $vars );
		$this->assertContains( 'p', $vars );
		$this->assertContains( 'paged', $vars );
		$this->assertSame( array_values( $vars ), $vars, 'キーを詰め直している' );
	}

	/**
	 * 独自フィルターで false を返すと, random を外さない(コアの挙動に戻る).
	 *
	 * @return void
	 */
	public function test_custom_filter_false_keeps_random() {
		add_filter( 'l2ddrcr_disable_random_redirect', '__return_false' );

		$this->assertContains( 'random', $this->filtered_core_query_vars() );
	}

	/**
	 * ほかのプラグインだけがコアのフィルターで止めているときは, random を外さない.
	 *
	 * 外すのは, このプラグインが止めているときだけ(2026-12-08 にユーザーが決定).
	 *
	 * @return void
	 */
	public function test_other_plugin_disables_keeps_random() {
		add_filter( 'l2ddrcr_disable_random_redirect', '__return_false' );
		add_filter( 'wp_enable_random_content_redirect', '__return_false', 5 );

		$this->assertFalse( wp_is_random_content_redirect_enabled() );
		$this->assertContains( 'random', $this->filtered_core_query_vars() );
	}

	/**
	 * 配列でない値を受け取ったときは, そのまま返す.
	 *
	 * @return void
	 */
	public function test_non_array_is_returned_as_is() {
		$this->assertSame( 'foo', l2ddrcr_filter_query_vars( 'foo' ) );
		$this->assertNull( l2ddrcr_filter_query_vars( null ) );
	}

	/**
	 * トップページに固定ページを表示する設定で, /?random=1 などが固定ページを表示する(7.1 と同じ).
	 *
	 * 7.2 のコアのままだと, random がクエリに入るので投稿一覧になる(class-wp-query.php の parse_query()).
	 *
	 * @return void
	 */
	public function test_front_page_with_random_shows_static_page() {
		$front = $this->set_static_front_page();

		foreach ( array( '/?random=1', '/?random', '/?random=0', '/?random=&utm_source=x' ) as $path ) {
			$this->reset_public_query_vars();
			$this->go_to( home_url( $path ) );

			$this->assertTrue( is_front_page(), $path . ' はトップページ' );
			$this->assertTrue( is_page( $front ), $path . ' は固定ページを表示する' );
			$this->assertFalse( is_home(), $path . ' は投稿一覧ではない' );
			$this->assertFalse( is_random(), $path . ' は is_random() が false' );
			$this->assertArrayNotHasKey( 'random', $GLOBALS['wp']->query_vars, $path . ' のクエリに random が無い' );
		}
	}

	/**
	 * アーカイブに ?random=1 を付けても, 普通のアーカイブになり, is_random() は false になる.
	 *
	 * 値の無い ?random は HTTP の通しテスト(tests/e2e の S14)で確かめる.
	 *
	 * @return void
	 */
	public function test_archive_with_random_is_not_random() {
		$cat = self::factory()->category->create( array( 'slug' => 'news' ) );
		self::factory()->post->create( array( 'post_category' => array( $cat ) ) );

		// テストの環境ではタームのリンクが ?cat=2 の形になることがあるので, add_query_arg() で付ける.
		$this->go_to( add_query_arg( 'random', '1', get_term_link( $cat ) ) );

		$this->assertTrue( is_category( $cat ) );
		$this->assertFalse( is_random() );
		$this->assertArrayNotHasKey( 'random', $GLOBALS['wp']->query_vars );
	}

	/**
	 * ほかのプラグインが後の優先度で true を返し, リダイレクトが有効に戻ったときは, random を外さない.
	 *
	 * 外すと, 保存されている /random/ のルール(random=1)が効かなくなる(通しテスト S8 で見つかった).
	 *
	 * @return void
	 */
	public function test_other_plugin_enables_keeps_random() {
		add_filter( 'wp_enable_random_content_redirect', '__return_true', 20 );

		$this->assertTrue( wp_is_random_content_redirect_enabled() );
		$this->assertContains( 'random', $this->filtered_core_query_vars() );
	}

	/**
	 * スラッグが random の投稿タイプがあるときは, random を外さない.
	 *
	 * その投稿タイプはクエリ変数 random を使うので, 外すと個別ページが表示できなくなる(通しテスト S12 で見つかった).
	 *
	 * @return void
	 */
	public function test_post_type_using_random_query_var_keeps_random() {
		register_post_type(
			'random',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);

		$this->assertContains( 'random', $this->filtered_core_query_vars() );

		$id = self::factory()->post->create(
			array(
				'post_type' => 'random',
				'post_name' => 'foo',
			)
		);
		// 投稿タイプのルール(/random/foo/)を保存されたルールに入れる.
		flush_rewrite_rules( false );
		$this->go_to( get_permalink( $id ) );

		$this->assertTrue( is_singular( 'random' ) );

		_unregister_post_type( 'random' );
		$this->assertNotContains( 'random', $this->filtered_core_query_vars(), '投稿タイプが無くなれば外す' );
	}

	/**
	 * クエリ変数に random を使うタクソノミーがあるときも, random を外さない.
	 *
	 * @return void
	 */
	public function test_taxonomy_using_random_query_var_keeps_random() {
		register_taxonomy( 'l2ddrcr_tax', 'post', array( 'query_var' => 'random' ) );

		$this->assertContains( 'random', $this->filtered_core_query_vars() );

		_unregister_taxonomy( 'l2ddrcr_tax' );
	}

	/**
	 * ほかのプラグインだけが止めているときは random を外さないので, 7.2 のコアと同じく投稿一覧になる.
	 *
	 * リダイレクトは止まっているので, WP::handle_random() は何もしない(class-wp.php).
	 *
	 * @return void
	 */
	public function test_front_page_with_random_when_only_other_plugin_disables() {
		add_filter( 'l2ddrcr_disable_random_redirect', '__return_false' );
		add_filter( 'wp_enable_random_content_redirect', '__return_false', 5 );
		$this->set_static_front_page();

		$this->go_to( home_url( '/?random=1' ) );

		$this->assertTrue( is_home() );
		$this->assertFalse( is_front_page() );
	}

	/**
	 * コードから WP_Query に直接 random を渡す場合には効かない(リクエストの解析を通らないため).
	 *
	 * @return void
	 */
	public function test_direct_wp_query_is_not_affected() {
		$query = new WP_Query( array( 'random' => 1 ) );

		$this->assertTrue( $query->is_random() );
	}

	/**
	 * プラグインを読み込むと, query_vars フィルターが登録されている.
	 *
	 * @return void
	 */
	public function test_query_vars_filter_is_registered() {
		$this->assertSame( 10, has_filter( 'query_vars', 'l2ddrcr_filter_query_vars' ) );
	}
}
