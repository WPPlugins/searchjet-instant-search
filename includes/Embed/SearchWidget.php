<?php
/**
 * Classic widget: Appearance > Widgets > "SearchJet search".
 *
 * @package SearchJet
 * @since 2.7.0
 */

namespace SearchJet\Embed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SearchWidget extends \WP_Widget {

	public function __construct() {
		parent::__construct(
			'searchjet_search',
			__( 'SearchJet search', 'searchjet-instant-search' ),
			array( 'description' => __( 'A search box with instant results.', 'searchjet-instant-search' ) )
		);
	}

	/**
	 * @param array $args     Widget area wrappers.
	 * @param array $instance Saved values.
	 */
	public function widget( $args, $instance ) {
		$instance = is_array( $instance ) ? $instance : array();
		$title    = isset( $instance['title'] ) ? (string) $instance['title'] : '';

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput -- registered by the theme.
		if ( '' !== $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo SearchBox::render( $instance ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside render().
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * @param array $new Posted values.
	 * @param array $old Previous values.
	 */
	public function update( $new, $old ) {
		$box = SearchBox::normalize( $new );
		return array(
			'title'         => sanitize_text_field( $new['title'] ?? '' ),
			'placeholder'   => sanitize_text_field( $box['placeholder'] ),
			'show_button'   => ! empty( $new['show_button'] ) ? 1 : 0,
			'products_only' => ! empty( $new['products_only'] ) ? 1 : 0,
		);
	}

	/**
	 * @param array $instance Saved values.
	 */
	public function form( $instance ) {
		$instance = wp_parse_args(
			is_array( $instance ) ? $instance : array(),
			array(
				'title'         => '',
				'placeholder'   => '',
				'show_button'   => 1,
				'products_only' => 0,
			)
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'searchjet-instant-search' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'placeholder' ) ); ?>"><?php esc_html_e( 'Placeholder:', 'searchjet-instant-search' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'placeholder' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'placeholder' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['placeholder'] ); ?>" placeholder="<?php echo esc_attr__( 'Search...', 'searchjet-instant-search' ); ?>">
		</p>
		<p>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'show_button' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show_button' ) ); ?>" value="1" <?php checked( ! empty( $instance['show_button'] ) ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_button' ) ); ?>"><?php esc_html_e( 'Show the search button', 'searchjet-instant-search' ); ?></label>
		</p>
		<p>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'products_only' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'products_only' ) ); ?>" value="1" <?php checked( ! empty( $instance['products_only'] ) ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'products_only' ) ); ?>"><?php esc_html_e( 'Search products only', 'searchjet-instant-search' ); ?></label>
		</p>
		<?php
	}
}
