<?php
/**
 * A "Search form" item you can add to a menu (Appearance > Menus > SearchJet).
 *
 * The item is stored as an ordinary custom link whose address is SearchBox::MENU_MARKER; when the menu is printed the
 * link is replaced by the search box. If SearchJet is switched off the marker link is hidden, never shown as a dead link.
 *
 * @package SearchJet
 * @since 2.7.0
 */

namespace SearchJet\Embed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NavMenuItem {

	public static function init() {
		add_action( 'admin_head-nav-menus.php', array( self::class, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'walker_nav_menu_start_el', array( self::class, 'print_box' ), 10, 2 );
	}

	public static function add_meta_box() {
		self::show_box_once();
		add_meta_box(
			'searchjet-menu-box',
			__( 'SearchJet', 'searchjet-instant-search' ),
			array( self::class, 'render_meta_box' ),
			'nav-menus',
			'side',
			'default'
		);
	}

	/**
	 * WordPress hides a menu box a user has never seen. Show ours the first time, once; after that the user's own choice
	 * in Screen Options is kept.
	 */
	private static function show_box_once() {
		$user_id = get_current_user_id();
		if ( ! $user_id || get_user_meta( $user_id, 'searchjet_menu_box_shown', true ) ) {
			return;
		}
		$hidden = get_user_option( 'metaboxhidden_nav-menus', $user_id );
		if ( is_array( $hidden ) && in_array( 'searchjet-menu-box', $hidden, true ) ) {
			update_user_option( $user_id, 'metaboxhidden_nav-menus', array_values( array_diff( $hidden, array( 'searchjet-menu-box' ) ) ), true );
		}
		update_user_meta( $user_id, 'searchjet_menu_box_shown', 1 );
	}

	public static function render_meta_box() {
		?>
		<div id="searchjet-menu-item-panel">
			<p><?php esc_html_e( 'Add a search box with instant results to this menu.', 'searchjet-instant-search' ); ?></p>
			<p class="button-controls">
				<button type="button" class="button-secondary submit-add-to-menu" id="searchjet-add-to-menu"><?php esc_html_e( 'Add to menu', 'searchjet-instant-search' ); ?></button>
				<span class="spinner"></span>
			</p>
		</div>
		<?php
	}

	/** @param string $hook Admin page. */
	public static function enqueue( $hook ) {
		if ( 'nav-menus.php' !== $hook ) {
			return;
		}
		wp_enqueue_script(
			'searchjet-nav-menu',
			plugin_dir_url( dirname( __DIR__, 2 ) . '/searchjet.php' ) . 'assets/js/admin-nav-menu.js',
			array( 'nav-menu' ),
			defined( 'SEARCHJET_VERSION' ) ? SEARCHJET_VERSION : '1',
			true
		);
		wp_localize_script(
			'searchjet-nav-menu',
			'SearchJetNavMenu',
			array(
				'url'   => SearchBox::MENU_MARKER,
				'title' => __( 'Search form', 'searchjet-instant-search' ),
			)
		);
	}

	/**
	 * @param string   $output Menu item HTML.
	 * @param \WP_Post $item   Menu item.
	 */
	public static function print_box( $output, $item ) {
		if ( ! is_object( $item ) || ! isset( $item->url ) || SearchBox::MENU_MARKER !== $item->url ) {
			return $output;
		}
		if ( 'off' === \SearchJet\Helpers\Mode::current() ) {
			return '';
		}
		return SearchBox::render( array( 'class' => 'searchjet-menu-search' ) );
	}
}
