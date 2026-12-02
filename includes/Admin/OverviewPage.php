<?php
/**
 * SearchJet > Overview: the first screen after activation.
 *
 * @package SearchJet
 * @since 2.4.0
 */

namespace SearchJet\Admin;

use SearchJet\Helpers\Mode;
use SearchJet\Services\PlanManager;

/**
 * Says in plain words whether search is live and how, lets the owner try it without leaving the screen, and offers
 * the free Cloud account as an upgrade (never as a requirement).
 */
class OverviewPage {

	const ACTION = 'searchjet_overview_save';

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	public static function enqueue( $hook ): void {
		if ( 'toplevel_page_searchjet' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'searchjet-admin-overview', SEARCHJET_PLUGIN_URL . 'assets/css/admin-overview.css', array(), SEARCHJET_VERSION );
		if ( Mode::is_local() || Mode::is_cloud() ) {
			$info = get_option( 'searchjet_client_info', array() );
			$key  = Mode::is_cloud() && is_array( $info ) && ! empty( $info['public_key'] ) ? (string) $info['public_key'] : '';
			wp_enqueue_script( 'searchjet-admin-overview', SEARCHJET_PLUGIN_URL . 'assets/js/admin-overview.js', array(), SEARCHJET_VERSION, true );
			wp_localize_script(
				'searchjet-admin-overview',
				'SearchJetOverview',
				array(
					// Cloud Mode: the same public key and address the storefront uses. WordPress Mode: this site's own route.
					'url'     => Mode::is_cloud() ? SEARCHJET_API_BASE_URL . '/api/v1/search' : Mode::local_search_url(),
					'key'     => $key,
					'noMatch' => __( 'Nothing found for that. SearchJet looks for whole words and the start of words in titles, SKUs and categories.', 'searchjet-instant-search' ),
					'failed'  => __( 'The test search did not answer. Check that the site can reach its own REST API.', 'searchjet-instant-search' ),
					'product' => __( 'Product', 'searchjet-instant-search' ),
				)
			);
		}
	}

	/** Saves the two WordPress Mode switches. */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'searchjet-instant-search' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		if ( 'enabled' === $what ) {
			update_option( Mode::OPTION_LOCAL_ENABLED, isset( $_POST['value'] ) && '1' === $_POST['value'] ? 1 : 0, false );
		} elseif ( 'types' === $what ) {
			// Post types the owner leaves out of search: every public searchable type that was not ticked.
			$public = array_keys( get_post_types( array( 'public' => true, 'exclude_from_search' => false ) ) );
			$public = array_diff( $public, array( 'attachment' ) );
			$ticked = isset( $_POST['types'] ) && is_array( $_POST['types'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['types'] ) ) : array();
			update_option( 'searchjet_exclude_post_types', implode( ',', array_values( array_diff( $public, $ticked ) ) ) );
			update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
			wp_safe_redirect( admin_url( 'admin.php?page=searchjet-settings&updated=1' ) );
			exit;
		} elseif ( 'extra_fields' === $what ) {
			// 2.11.0: custom fields that visitors can search (WordPress Mode; Cloud Mode after a reindex).
			$ticked = isset( $_POST['extra_keys'] ) && is_array( $_POST['extra_keys'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['extra_keys'] ) ) : array();
			$typed  = isset( $_POST['extra_other'] ) ? sanitize_textarea_field( wp_unslash( $_POST['extra_other'] ) ) : '';
			$keys   = \SearchJet\Local\ExtraFields::normalize( array_merge( $ticked, array( $typed ) ) );
			if ( \SearchJet\Local\ExtraFields::keys() !== $keys ) {
				update_option( \SearchJet\Local\ExtraFields::OPTION, implode( ',', $keys ), false );
				update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
				if ( '' !== \SearchJet\Local\LocalIndex::state() && \SearchJet\Local\LocalIndex::supported() ) {
					\SearchJet\Local\LocalIndex::start_build(); // the stored text changed: build it again in the background
				}
			}
			wp_safe_redirect( admin_url( 'admin.php?page=searchjet-settings&updated=1' ) );
			exit;
		} elseif ( 'tuning' === $what ) {
			// 2.6.0: synonyms and ranking weights for this site's own search.
			$syn = isset( $_POST['synonyms'] ) ? sanitize_textarea_field( wp_unslash( $_POST['synonyms'] ) ) : '';
			update_option( \SearchJet\Local\Synonyms::OPTION, $syn, false );
			if ( isset( $_POST['reset_weights'] ) ) {
				delete_option( \SearchJet\Local\Weights::OPTION );
			} else {
				$posted = isset( $_POST['weights'] ) && is_array( $_POST['weights'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['weights'] ) ) : array();
				update_option( \SearchJet\Local\Weights::OPTION, \SearchJet\Local\Weights::normalize( $posted ), false );
			}
			update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
			wp_safe_redirect( admin_url( 'admin.php?page=searchjet-settings&updated=1' ) );
			exit;
		} elseif ( in_array( $what, array( 'stats_on', 'stats_off', 'stats_clear', 'add_synonym' ), true ) ) {
			// 2.8.0: basic search statistics (WordPress Mode).
			if ( 'stats_on' === $what ) {
				update_option( \SearchJet\Local\Stats::OPTION, 1, false );
			} elseif ( 'stats_off' === $what ) {
				update_option( \SearchJet\Local\Stats::OPTION, 0, false );
			} elseif ( 'stats_clear' === $what ) {
				\SearchJet\Local\Stats::delete_all();
			} else {
				$added = \SearchJet\Local\Stats::add_synonym(
					isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '',
					isset( $_POST['word'] ) ? sanitize_text_field( wp_unslash( $_POST['word'] ) ) : ''
				);
				update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
				wp_safe_redirect( admin_url( 'admin.php?page=searchjet-analytics&' . ( $added ? 'synonym=added' : 'synonym=none' ) ) );
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=searchjet-analytics&updated=1' ) );
			exit;
		} elseif ( 'checklist_hide' === $what ) {
			update_option( 'searchjet_checklist_hidden', 1, false );
		} elseif ( 'check_box' === $what ) {
			self::check_search_box();
		} elseif ( 'delete_data' === $what ) {
			update_option( 'searchjet_delete_data_on_uninstall', isset( $_POST['value'] ) && '1' === $_POST['value'] ? 1 : 0 );
			update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
			wp_safe_redirect( admin_url( 'admin.php?page=searchjet-settings&updated=1' ) );
			exit;
		} elseif ( 'revalidate' === $what ) {
			// Ask the service about the saved key again (the answer is stored; the Overview then says what it found).
			delete_transient( 'searchjet_validate_retry_at' );
			\SearchJet\Admin\EnhancedSettingsPage::refreshFromApi();
		} elseif ( 'reindex' === $what ) {
			\SearchJet\Local\LocalIndex::start_build();
		} elseif ( 'results' === $what ) {
			update_option( Mode::OPTION_LOCAL_RESULTS, isset( $_POST['value'] ) && '1' === $_POST['value'] ? 1 : 0, false );
		}
		update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false ); // drop cached answers
		wp_safe_redirect( admin_url( 'admin.php?page=searchjet&updated=1' ) );
		exit;
	}

	/** SearchJet > Settings: which content types visitors can find. Works in both modes. */
	public static function render_types_card(): void {
		$excluded = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'searchjet_exclude_post_types', '' ) ) ) );
		$types    = get_post_types( array( 'public' => true, 'exclude_from_search' => false ), 'objects' );
		unset( $types['attachment'] );
		?>
		<section class="sj-card sj-card--wide">
			<h2><?php esc_html_e( 'What visitors can find', 'searchjet-instant-search' ); ?></h2>
			<p><?php esc_html_e( 'Only published, public content that is not password-protected is ever searchable. Untick a type to leave it out.', 'searchjet-instant-search' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="what" value="types">
				<?php wp_nonce_field( self::ACTION ); ?>
				<div class="sj-checks">
					<?php foreach ( $types as $type ) : ?>
						<label>
							<input type="checkbox" name="types[]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( ! in_array( $type->name, $excluded, true ) ); ?>>
							<?php echo esc_html( $type->labels->name ); ?>
						</label>
					<?php endforeach; ?>
				</div>
				<?php if ( Mode::is_cloud() ) : ?>
					<p class="sj-fine"><?php esc_html_e( 'In Cloud Mode, run a reindex (SearchJet > Indexing) after changing this so the index matches.', 'searchjet-instant-search' ); ?></p>
				<?php endif; ?>
				<p class="sj-actions"><button type="submit" class="button"><?php esc_html_e( 'Save', 'searchjet-instant-search' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/** SearchJet > Settings: custom fields visitors can search (2.11.0). Works in both modes. */
	public static function render_extra_fields_card(): void {
		$chosen   = \SearchJet\Local\ExtraFields::keys();
		$detected = \SearchJet\Local\ExtraFields::detect();
		$typed    = array_diff( $chosen, array_keys( $detected ) );
		?>
		<section class="sj-card sj-card--wide" id="sj-extra-fields">
			<h2><?php esc_html_e( 'Search extra fields', 'searchjet-instant-search' ); ?></h2>
			<p><?php esc_html_e( 'Let visitors find items by the custom fields you choose, such as a job title, a location, a model number or a brand name saved by Team Manager, ACF, Meta Box or a similar plugin. The values are only searched, never shown in results. Do not tick private data such as email addresses or phone numbers unless you want people to find items by them.', 'searchjet-instant-search' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="what" value="extra_fields">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php if ( $detected ) : ?>
					<div class="sj-checks">
						<?php foreach ( $detected as $key => $count ) : ?>
							<label>
								<input type="checkbox" name="extra_keys[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $chosen, true ) ); ?>>
								<code><?php echo esc_html( $key ); ?></code>
								<span class="sj-fine"><?php /* translators: %d: number of items that have this field */ echo esc_html( sprintf( _n( '%d item', '%d items', $count, 'searchjet-instant-search' ), $count ) ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="sj-fine"><?php esc_html_e( 'No custom fields were found on your published content. You can still type a field name below.', 'searchjet-instant-search' ); ?></p>
				<?php endif; ?>
				<p>
					<label for="sj-extra-other"><?php esc_html_e( 'Other field names (separate with commas)', 'searchjet-instant-search' ); ?></label><br>
					<input type="text" id="sj-extra-other" name="extra_other" class="large-text code" value="<?php echo esc_attr( implode( ', ', $typed ) ); ?>" placeholder="tm_jtitle, tm_location">
				</p>
				<p class="sj-fine">
					<?php
					if ( Mode::is_cloud() ) {
						esc_html_e( 'In Cloud Mode, run a reindex (SearchJet > Indexing) after changing this so the service gets the new text. Search on your own site is rebuilt in the background.', 'searchjet-instant-search' );
					} else {
						esc_html_e( 'After you save, the search index is rebuilt in the background. Results that match only an extra field rank like a category match.', 'searchjet-instant-search' );
					}
					?>
				</p>
				<p class="sj-actions"><button type="submit" class="button"><?php esc_html_e( 'Save', 'searchjet-instant-search' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/** SearchJet > Settings: synonyms and ranking weights for this site's own search (WordPress Mode, and Cloud Mode's fallback). */
	public static function render_tuning_card(): void {
		$weights = \SearchJet\Local\Weights::get();
		$labels  = array(
			'title'   => __( 'Title', 'searchjet-instant-search' ),
			'sku'     => __( 'SKU', 'searchjet-instant-search' ),
			'terms'   => __( 'Categories, tags and extra fields', 'searchjet-instant-search' ),
			'content' => __( 'Description and content', 'searchjet-instant-search' ),
		);
		?>
		<section class="sj-card sj-card--wide">
			<h2><?php esc_html_e( 'Tune the search on this site', 'searchjet-instant-search' ); ?></h2>
			<p><?php esc_html_e( 'These two settings shape the search that runs on your own site: WordPress Mode, and Cloud Mode while it is using your site because the service cannot answer.', 'searchjet-instant-search' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="what" value="tuning">
				<?php wp_nonce_field( self::ACTION ); ?>
				<h3><?php esc_html_e( 'Synonyms', 'searchjet-instant-search' ); ?></h3>
				<p><?php esc_html_e( 'One group per line, separated by commas. Searching for any word in a group also finds the others. Whole words only.', 'searchjet-instant-search' ); ?></p>
				<textarea name="synonyms" rows="5" class="large-text code" placeholder="<?php echo esc_attr( "mobile, smartphone, cell phone
sofa, couch" ); ?>"><?php echo esc_textarea( (string) get_option( \SearchJet\Local\Synonyms::OPTION, '' ) ); ?></textarea>
				<h3><?php esc_html_e( 'What counts most', 'searchjet-instant-search' ); ?></h3>
				<p><?php esc_html_e( 'How much a match in each place counts when results are ordered. 100 is the normal order, 200 counts twice as much, 0 puts matches found only there last.', 'searchjet-instant-search' ); ?></p>
				<div class="sj-checks">
					<?php foreach ( $labels as $key => $label ) : ?>
						<label>
							<?php echo esc_html( $label ); ?>
							<input type="number" name="weights[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $weights[ $key ] ); ?>" min="<?php echo (int) \SearchJet\Local\Weights::MIN; ?>" max="<?php echo (int) \SearchJet\Local\Weights::MAX; ?>" step="10" class="small-text"> %
						</label>
					<?php endforeach; ?>
				</div>
				<p class="sj-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'searchjet-instant-search' ); ?></button>
					<button type="submit" name="reset_weights" value="1" class="button"><?php esc_html_e( 'Save and reset the four numbers to 100', 'searchjet-instant-search' ); ?></button>
				</p>
			</form>
		</section>
		<?php
	}

	/** One row: a title, a sentence, and a switch. The switch is a submit button, so it works without JavaScript. */
	private static function switch_row( string $what, bool $on, string $title, string $text, string $label_on, string $label_off ): void {
		?>
		<div class="sj-switchrow">
			<div class="sj-switchrow__text"><strong><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $text ); ?></span></div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="what" value="<?php echo esc_attr( $what ); ?>">
				<input type="hidden" name="value" value="<?php echo $on ? '0' : '1'; ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<button type="submit" class="sj-switch" role="switch" data-what="<?php echo esc_attr( $what ); ?>" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $on ? $label_off : $label_on ); ?>" title="<?php echo esc_attr( $on ? $label_off : $label_on ); ?>"></button>
			</form>
		</div>
		<?php
	}

	/** How many items visitors can find right now, by type label. */
	private static function searchable_counts(): array {
		$out = array();
		foreach ( \SearchJet\Helpers\IndexScope::post_types() as $type ) {
			$obj = get_post_type_object( $type );
			if ( ! $obj || in_array( $type, array( 'attachment', 'product_variation' ), true ) ) {
				continue;
			}
			$n = (int) ( wp_count_posts( $type )->publish ?? 0 );
			if ( $n > 0 ) {
				$out[ 1 === $n ? $obj->labels->singular_name : $obj->labels->name ] = $n;
			}
		}
		return $out;
	}

	/**
	 * Look at the home page the way a visitor's browser gets it and note whether it has a search box. Run by a button,
	 * never on page load. The answer is kept so the checklist can show it.
	 */
	private static function check_search_box(): void {
		$res   = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'   => 8,
				'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$found = null;
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$html  = (string) wp_remote_retrieve_body( $res );
			$found = (bool) preg_match( '/<input[^>]+(type=["\']search["\']|name=["\']s["\'])/i', $html );
		}
		update_option( 'searchjet_box_check', array( 'ts' => time(), 'found' => $found ), false );
	}

	/** The first-run checklist (WordPress Mode). */
	private static function render_checklist( bool $enabled ): void {
		if ( get_option( 'searchjet_checklist_hidden', 0 ) ) {
			return;
		}
		$index = \SearchJet\Local\LocalIndex::status();
		$box   = get_option( 'searchjet_box_check', array() );
		$box   = is_array( $box ) ? $box : array();
		$steps = array(
			array(
				'done'  => $enabled,
				'title' => __( 'Instant search is on', 'searchjet-instant-search' ),
				'note'  => $enabled ? '' : __( 'Turn it on with the switch below.', 'searchjet-instant-search' ),
			),
			array(
				'done'  => ! $index['supported'] || 'ready' === $index['state'],
				'title' => __( 'Your search list is ready', 'searchjet-instant-search' ),
				'note'  => ! $index['supported']
					? __( 'Your host uses the simple search, which needs no list.', 'searchjet-instant-search' )
					: ( 'ready' === $index['state'] ? '' : __( 'Still being built. It finishes by itself.', 'searchjet-instant-search' ) ),
			),
			array(
				'done'   => ! empty( $box['found'] ),
				'title'  => __( 'There is a search box on your home page', 'searchjet-instant-search' ),
				'note'   => empty( $box['ts'] )
					? __( 'Not checked yet.', 'searchjet-instant-search' )
					: ( null === ( $box['found'] ?? null ) ? __( 'We could not read your home page. Open it yourself and look for a search box.', 'searchjet-instant-search' ) : ( ! empty( $box['found'] ) ? '' : __( 'None found. Add one: the "SearchJet search" block, the widget (Appearance > Widgets), the menu item (Appearance > Menus), or tick "Use SearchJet\'s search box in my theme" in Search UI.', 'searchjet-instant-search' ) ) ),
				'button' => array( 'check_box', __( 'Check my home page', 'searchjet-instant-search' ) ),
			),
			array(
				'done'  => (bool) get_option( 'searchjet_first_search', 0 ),
				'title' => __( 'A search has found something', 'searchjet-instant-search' ),
				'note'  => get_option( 'searchjet_first_search', 0 ) ? '' : __( 'Type in the "Try it" box on this page, or in your site\'s search box.', 'searchjet-instant-search' ),
			),
		);
		$left = count( array_filter( $steps, static function ( $s ) { return empty( $s['done'] ); } ) );
		?>
		<section class="sj-card sj-card--wide sj-checklist" aria-labelledby="sj-checklist-title">
			<h2 id="sj-checklist-title">
				<?php
				echo $left
					? esc_html( sprintf( /* translators: %d: steps left */ _n( 'Getting started: %d step left', 'Getting started: %d steps left', $left, 'searchjet-instant-search' ), $left ) )
					: esc_html__( 'Everything is set up', 'searchjet-instant-search' );
				?>
			</h2>
			<ol class="sj-steps">
				<?php foreach ( $steps as $step ) : ?>
					<li class="<?php echo ! empty( $step['done'] ) ? 'is-done' : 'is-todo'; ?>">
						<span class="sj-step__mark" aria-hidden="true"><?php echo ! empty( $step['done'] ) ? '&#10003;' : '&#9675;'; ?></span>
						<span class="sj-step__text">
							<strong><?php echo esc_html( $step['title'] ); ?></strong>
							<span class="screen-reader-text"><?php echo ! empty( $step['done'] ) ? esc_html__( '(done)', 'searchjet-instant-search' ) : esc_html__( '(to do)', 'searchjet-instant-search' ); ?></span>
							<?php if ( ! empty( $step['note'] ) ) : ?>
								<span class="sj-step__note"><?php echo esc_html( $step['note'] ); ?></span>
							<?php endif; ?>
						</span>
						<?php if ( ! empty( $step['button'] ) && empty( $step['done'] ) ) : ?>
							<?php self::mini_form( $step['button'][0], $step['button'][1] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php self::mini_form( 'checklist_hide', $left ? __( 'Hide this checklist', 'searchjet-instant-search' ) : __( 'Done, hide this', 'searchjet-instant-search' ), 'button-link' ); ?>
		</section>
		<?php
	}

	/** A one-button POST form for the admin-post handler. */
	private static function mini_form( string $what, string $label, string $class = 'button', array $extra = array() ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="what" value="<?php echo esc_attr( $what ); ?>">
			<?php foreach ( $extra as $k => $v ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
			<?php endforeach; ?>
			<?php wp_nonce_field( self::ACTION ); ?>
			<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/** SearchJet > Analytics in WordPress Mode: the basic, private statistics. */
	private static function render_local_stats(): void {
		$on = \SearchJet\Local\Stats::enabled();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$syn = isset( $_GET['synonym'] ) ? sanitize_key( wp_unslash( $_GET['synonym'] ) ) : '';
		// phpcs:enable
		?>
		<section class="sj-card sj-card--wide sj-stats">
			<h2><?php esc_html_e( 'Search health', 'searchjet-instant-search' ); ?></h2>
			<?php if ( 'added' === $syn ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Synonym added. It works for the next search.', 'searchjet-instant-search' ); ?></p></div>
			<?php elseif ( 'none' === $syn ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Nothing was added: type a different word, or that synonym already exists.', 'searchjet-instant-search' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $on ) : ?>
				<p class="sj-lead"><?php esc_html_e( 'See what visitors search for and what they do not find, so you can fix it. It is off now, and nothing is recorded.', 'searchjet-instant-search' ); ?></p>
				<p class="sj-fine"><?php esc_html_e( 'When on, SearchJet keeps only the words searched and how often, on your site, for 30 days. No visitor address or identity is saved, and nothing is sent anywhere. You can delete it at any time.', 'searchjet-instant-search' ); ?></p>
				<?php self::mini_form( 'stats_on', __( 'Turn on basic search statistics', 'searchjet-instant-search' ), 'button button-primary' ); ?>
			<?php else : ?>
				<?php $sum = \SearchJet\Local\Stats::summary( 7, 10 ); ?>
				<div class="sj-tiles sj-tiles--stats">
					<div class="sj-tile"><span class="sj-tile__label"><?php esc_html_e( 'Searches, last 7 days', 'searchjet-instant-search' ); ?></span><span class="sj-tile__value" id="sj-stat-searches"><?php echo esc_html( number_format_i18n( $sum['searches'] ) ); ?></span></div>
					<div class="sj-tile"><span class="sj-tile__label"><?php esc_html_e( 'Found nothing', 'searchjet-instant-search' ); ?></span><span class="sj-tile__value" id="sj-stat-zero"><?php echo esc_html( number_format_i18n( $sum['zero'] ) ); ?></span></div>
				</div>
				<div class="sj-stats-cols">
					<div>
						<h3><?php esc_html_e( 'Top searches', 'searchjet-instant-search' ); ?></h3>
						<?php if ( ! $sum['top'] ) : ?>
							<p class="sj-fine"><?php esc_html_e( 'Nothing yet. Searches appear here as visitors search.', 'searchjet-instant-search' ); ?></p>
						<?php else : ?>
							<table class="widefat striped sj-table" id="sj-top-searches"><tbody>
								<?php foreach ( $sum['top'] as $row ) : ?>
									<tr><td><?php echo esc_html( $row['q'] ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( $row['n'] ) ); ?></td></tr>
								<?php endforeach; ?>
							</tbody></table>
						<?php endif; ?>
					</div>
					<div>
						<h3><?php esc_html_e( 'Searches that found nothing', 'searchjet-instant-search' ); ?></h3>
						<?php if ( ! $sum['lost'] ) : ?>
							<p class="sj-fine"><?php esc_html_e( 'None. Every recent search found something.', 'searchjet-instant-search' ); ?></p>
						<?php else : ?>
							<table class="widefat striped sj-table" id="sj-lost-searches"><tbody>
								<?php foreach ( $sum['lost'] as $row ) : ?>
									<tr>
										<td><?php echo esc_html( $row['q'] ); ?> <span class="sj-fine">(<?php echo esc_html( number_format_i18n( $row['n'] ) ); ?>)</span></td>
										<td>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form sj-syn-form">
												<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
												<input type="hidden" name="what" value="add_synonym">
												<input type="hidden" name="q" value="<?php echo esc_attr( $row['q'] ); ?>">
												<?php wp_nonce_field( self::ACTION ); ?>
												<label class="screen-reader-text" for="sj-syn-<?php echo esc_attr( md5( $row['q'] ) ); ?>"><?php esc_html_e( 'Also find', 'searchjet-instant-search' ); ?></label>
												<input type="text" id="sj-syn-<?php echo esc_attr( md5( $row['q'] ) ); ?>" name="word" maxlength="60" placeholder="<?php esc_attr_e( 'also find…', 'searchjet-instant-search' ); ?>">
												<button type="submit" class="button"><?php esc_html_e( 'Add synonym', 'searchjet-instant-search' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody></table>
						<?php endif; ?>
					</div>
				</div>
				<p class="sj-actions">
					<?php self::mini_form( 'stats_clear', __( 'Delete the statistics', 'searchjet-instant-search' ) ); ?>
					<?php self::mini_form( 'stats_off', __( 'Turn off', 'searchjet-instant-search' ), 'button-link' ); ?>
				</p>
				<p class="sj-fine"><?php esc_html_e( 'Basic and private: words only, 30 days, on your site. Connected search has the full analytics: trends, clicks, and searches nobody clicked.', 'searchjet-instant-search' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'searchjet-instant-search' ) );
		}
		$mode = Mode::current();
		?>
		<div class="wrap sj-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'SearchJet', 'searchjet-instant-search' ); ?></h1>
			<?php if ( 'cloud' === $mode ) : ?>
				<span class="sj-pill sj-pill--live"><?php esc_html_e( 'Live · Cloud Mode', 'searchjet-instant-search' ); ?></span>
			<?php elseif ( 'wordpress' === $mode ) : ?>
				<span class="sj-pill sj-pill--live"><?php esc_html_e( 'Live · WordPress Mode', 'searchjet-instant-search' ); ?></span>
			<?php else : ?>
				<span class="sj-pill sj-pill--off"><?php esc_html_e( 'Paused', 'searchjet-instant-search' ); ?></span>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'searchjet-instant-search' ); ?></p></div>
			<?php endif; ?>
			<?php Connect::renderNotice(); ?>

			<?php
			if ( 'cloud' === $mode ) {
				self::render_cloud();
			} else {
				self::render_wordpress( 'wordpress' === $mode );
			}
			?>
		</div>
		<?php
	}

	private static function render_wordpress( bool $enabled ): void {
		$results = Mode::local_results_page();
		$counts  = self::searchable_counts();
		$total   = array_sum( $counts );
		?>
		<div class="sj-grid">
			<?php self::render_checklist( $enabled ); ?>
			<section class="sj-card sj-card--wide sj-hero">
				<div>
					<span class="sj-eyebrow"><?php esc_html_e( 'WordPress Mode', 'searchjet-instant-search' ); ?></span>
					<h2><?php echo $enabled ? esc_html__( 'Your search is live', 'searchjet-instant-search' ) : esc_html__( 'Search is paused', 'searchjet-instant-search' ); ?></h2>
					<p class="sj-lead"><?php echo $enabled ? esc_html__( 'Visitors who type in your site\'s search box now see instant results. No account, nothing to set up.', 'searchjet-instant-search' ) : esc_html__( 'SearchJet is not changing your site\'s search. Turn instant search back on below.', 'searchjet-instant-search' ); ?></p>
					<ul class="sj-facts">
						<li><?php esc_html_e( 'Runs on your site', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Nothing is sent anywhere', 'searchjet-instant-search' ); ?></li>
						<?php if ( $total ) : ?>
							<li><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong> <?php esc_html_e( 'items searchable', 'searchjet-instant-search' ); ?></li>
						<?php endif; ?>
						<?php
						$index = \SearchJet\Local\LocalIndex::status();
						if ( $index['supported'] ) :
							?>
							<li>
								<?php
								if ( 'ready' === $index['state'] ) {
									/* translators: %s: number of items in the search index */
									echo esc_html( sprintf( __( 'Fast search index: %s items', 'searchjet-instant-search' ), number_format_i18n( $index['indexed'] ) ) );
								} else {
									esc_html_e( 'Building the fast search index…', 'searchjet-instant-search' );
								}
								?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form" style="display:inline;margin-left:6px">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
									<input type="hidden" name="what" value="reindex">
									<?php wp_nonce_field( self::ACTION ); ?>
									<button type="submit" class="button-link"><?php esc_html_e( 'Rebuild', 'searchjet-instant-search' ); ?></button>
								</form>
							</li>
						<?php endif; ?>
					</ul>
				</div>
				<div>
					<?php if ( $enabled ) : ?>
						<label class="sj-try">
							<span class="screen-reader-text"><?php esc_html_e( 'Try a search', 'searchjet-instant-search' ); ?></span>
							<input type="search" id="sj-try-input" placeholder="<?php esc_attr_e( 'Try it: a product, a SKU or a page title', 'searchjet-instant-search' ); ?>" autocomplete="off" maxlength="100">
						</label>
						<ul id="sj-try-results" class="sj-try-results" aria-live="polite"></ul>
						<p class="sj-try-hint"><?php esc_html_e( 'This is what visitors get as they type in your search box.', 'searchjet-instant-search' ); ?></p>
					<?php endif; ?>
					<?php
					self::switch_row(
						'enabled',
						$enabled,
						__( 'Instant search', 'searchjet-instant-search' ),
						__( 'Results as visitors type, in every search box on your site.', 'searchjet-instant-search' ),
						__( 'Turn on instant search', 'searchjet-instant-search' ),
						__( 'Pause instant search', 'searchjet-instant-search' )
					);
					self::switch_row(
						'results',
						$results,
						__( 'Search results page', 'searchjet-instant-search' ),
						$results ? __( 'SearchJet shows the page after pressing Enter.', 'searchjet-instant-search' ) : __( 'Your theme still shows the page after pressing Enter.', 'searchjet-instant-search' ),
						__( 'Use SearchJet on the results page', 'searchjet-instant-search' ),
						__( 'Go back to my theme\'s results page', 'searchjet-instant-search' )
					);
					?>
				</div>
			</section>

			<div class="sj-modes">
				<section class="sj-mode is-current">
					<span class="sj-mode__tag"><?php esc_html_e( 'You are here', 'searchjet-instant-search' ); ?></span>
					<h3><?php esc_html_e( 'WordPress Mode', 'searchjet-instant-search' ); ?></h3>
					<p class="sj-mode__sub"><?php esc_html_e( 'Free, on your own site.', 'searchjet-instant-search' ); ?></p>
					<ul class="sj-ticks">
						<li><?php esc_html_e( 'Instant dropdown with photo, price and stock', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Finds titles, SKUs, categories and attributes', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Nothing leaves your site', 'searchjet-instant-search' ); ?></li>
						<li class="is-no"><?php esc_html_e( 'Typo tolerance', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Basic search statistics (optional)', 'searchjet-instant-search' ); ?></li>
					</ul>
				</section>
				<section class="sj-mode sj-mode--cloud">
					<span class="sj-mode__tag"><?php esc_html_e( 'Free account', 'searchjet-instant-search' ); ?></span>
					<h3><?php esc_html_e( 'Cloud Mode', 'searchjet-instant-search' ); ?></h3>
					<p class="sj-mode__sub"><?php esc_html_e( 'Everything above, plus:', 'searchjet-instant-search' ); ?></p>
					<ul class="sj-ticks">
						<li><?php esc_html_e( 'Typo tolerance: "hoddie" finds hoodies', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Searches that found nothing, and what nobody clicked', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Search runs on our servers, not yours', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Semantic search on paid plans', 'searchjet-instant-search' ); ?></li>
					</ul>
					<p class="sj-actions">
						<a class="button button-primary button-hero" href="<?php echo esc_url( Connect::startUrl() ); ?>"><?php esc_html_e( 'Connect a free account', 'searchjet-instant-search' ); ?></a>
						<a class="sj-link" href="<?php echo esc_url( Connect::settingsUrl() ); ?>"><?php esc_html_e( 'I already have a key', 'searchjet-instant-search' ); ?></a>
					</p>
					<p class="sj-fine"><?php esc_html_e( 'No credit card. Your search keeps working either way. Connecting sends your public content and visitors\' searches to the SearchJetEngine service. You can disconnect at any time.', 'searchjet-instant-search' ); ?></p>
				</section>
			</div>

			<div class="sj-tiles">
				<a class="sj-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-settings' ) ); ?>">
					<span class="sj-tile__label"><?php esc_html_e( 'Searchable', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__value"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
					<span class="sj-tile__sub"><?php echo esc_html( $counts ? implode( ' · ', array_map( static function ( $n, $l ) { return number_format_i18n( $n ) . ' ' . strtolower( $l ); }, $counts, array_keys( $counts ) ) ) : __( 'Nothing published yet', 'searchjet-instant-search' ) ); ?></span>
				</a>
				<a class="sj-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-search-ui' ) ); ?>">
					<span class="sj-tile__label"><?php esc_html_e( 'Appearance', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__value"><?php esc_html_e( 'Search UI', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__sub"><?php esc_html_e( 'Colors, thumbnails, what each result shows', 'searchjet-instant-search' ); ?></span>
				</a>
				<div class="sj-tile">
					<span class="sj-tile__label"><?php esc_html_e( 'Add a search box', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__value"><code>[searchjet_form]</code></span>
					<span class="sj-tile__sub"><?php esc_html_e( 'Theme search boxes work by themselves', 'searchjet-instant-search' ); ?></span>
				</div>
				<a class="sj-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-analytics' ) ); ?>">
					<span class="sj-tile__label"><?php esc_html_e( 'Statistics', 'searchjet-instant-search' ); ?></span>
					<?php if ( \SearchJet\Local\Stats::enabled() ) : ?>
						<?php $tile = \SearchJet\Local\Stats::summary( 7, 1 ); ?>
						<span class="sj-tile__value"><?php echo esc_html( number_format_i18n( $tile['searches'] ) ); ?></span>
						<span class="sj-tile__sub">
							<?php
							/* translators: %s: number of searches that found nothing */
							echo esc_html( sprintf( __( 'searches in 7 days, %s found nothing', 'searchjet-instant-search' ), number_format_i18n( $tile['zero'] ) ) );
							?>
						</span>
					<?php else : ?>
						<span class="sj-tile__value"><?php esc_html_e( 'Turn on', 'searchjet-instant-search' ); ?></span>
						<span class="sj-tile__sub"><?php esc_html_e( 'See what visitors search for and miss', 'searchjet-instant-search' ); ?></span>
					<?php endif; ?>
				</a>
			</div>
		</div>
		<?php
	}

	/** SearchJet > Analytics when no account is connected. */
	public static function renderAnalyticsPromo(): void {
		wp_enqueue_style( 'searchjet-admin-overview', SEARCHJET_PLUGIN_URL . 'assets/css/admin-overview.css', array(), SEARCHJET_VERSION );
		?>
		<div class="wrap sj-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Analytics', 'searchjet-instant-search' ); ?></h1>
			<hr class="wp-header-end">
			<div class="sj-grid">
				<?php self::render_local_stats(); ?>
				<section class="sj-card sj-card--wide sj-card--cloud">
					<h2><?php esc_html_e( 'Want the full picture?', 'searchjet-instant-search' ); ?></h2>
					<p class="sj-lead"><?php esc_html_e( 'The statistics above are the basic, private version. With a free SearchJetEngine account you get:', 'searchjet-instant-search' ); ?></p>
					<ul class="sj-ticks">
						<li><?php esc_html_e( 'Top searches, and searches that found nothing, grouped by what shoppers wanted', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'Searches that found results nobody clicked', 'searchjet-instant-search' ); ?></li>
						<li><?php esc_html_e( 'A weekly email with the top lost searches', 'searchjet-instant-search' ); ?></li>
					</ul>
					<p class="sj-actions">
						<a class="button button-primary" href="<?php echo esc_url( Connect::startUrl() ); ?>"><?php esc_html_e( 'Connect a free account', 'searchjet-instant-search' ); ?></a>
						<a class="sj-link" href="<?php echo esc_url( Connect::settingsUrl() ); ?>"><?php esc_html_e( 'I already have a key', 'searchjet-instant-search' ); ?></a>
					</p>
					<p class="sj-fine"><?php esc_html_e( 'No credit card. Connecting sends your public content and visitors\' searches to the SearchJetEngine service. Your search keeps working either way.', 'searchjet-instant-search' ); ?></p>
				</section>
			</div>
		</div>
		<?php
	}

	/** A line on the Cloud Overview while a background reindex is running, paused or has just stopped. */
	private static function render_reindex_notice(): void {
		$st = \SearchJet\Services\ReindexJob::status();
		if ( ! in_array( $st['state'], array( 'running', 'paused', 'failed' ), true ) ) {
			return;
		}
		$class = 'failed' === $st['state'] ? 'notice-error' : 'notice-info';
		if ( 'failed' === $st['state'] ) {
			$text = '' !== $st['error'] ? $st['error'] : __( 'The reindex stopped. Search was left as it was.', 'searchjet-instant-search' );
		} else {
			/* translators: 1: pages sent so far, 2: pages in all */
			$text = sprintf( __( 'Reindexing: %1$s of %2$s pages', 'searchjet-instant-search' ), number_format_i18n( $st['sent'] ), number_format_i18n( $st['total'] ) );
			if ( 'paused' === $st['state'] ) {
				$text .= ' - ' . __( 'paused', 'searchjet-instant-search' );
			}
		}
		?>
		<div class="notice <?php echo esc_attr( $class ); ?> inline sj-reindex-notice"><p><?php echo esc_html( $text ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-indexing' ) ); ?>"><?php esc_html_e( 'Open the Indexing page', 'searchjet-instant-search' ); ?></a></p></div>
		<?php
	}

	private static function render_cloud(): void {
		self::render_reindex_notice();
		$info     = get_option( 'searchjet_client_info', array() );
		$plan     = is_array( $info ) && ! empty( $info['plan'] ) ? ucfirst( strtolower( (string) $info['plan'] ) ) : __( 'Free', 'searchjet-instant-search' );
		// The service answered for this key once (the reply is stored when a key is saved or re-checked). Without it the key may be
		// mistyped, revoked, or the service could not be reached: do not claim search is live.
		$verified = is_array( $info ) && ! empty( $info );
		$features = PlanManager::get_all_features();
		$tiles    = array();
		foreach ( array( 'search_queries' => __( 'Searches this month', 'searchjet-instant-search' ), 'indexed_pages' => __( 'Indexed pages', 'searchjet-instant-search' ) ) as $key => $label ) {
			if ( empty( $features[ $key ]['available'] ) ) {
				continue;
			}
			$f     = $features[ $key ];
			$limit = isset( $f['limit'] ) ? (int) $f['limit'] : 0;
			$used  = isset( $f['used'] ) ? (int) $f['used'] : 0;
			$tiles[] = array( 'label' => $label, 'used' => $used, 'limit' => $limit, 'pct' => $limit > 0 ? min( 100, (int) round( $used / $limit * 100 ) ) : 0 );
		}
		?>
		<div class="sj-grid">
			<section class="sj-card sj-card--wide sj-hero">
				<div>
					<span class="sj-eyebrow"><?php esc_html_e( 'Cloud Mode', 'searchjet-instant-search' ); ?></span>
					<?php if ( ! $verified ) : ?>
					<h2><?php esc_html_e( 'SearchJet could not confirm your key', 'searchjet-instant-search' ); ?></h2>
					<p class="sj-lead sj-keywarn">
						<?php esc_html_e( 'The key may be mistyped or revoked, or the service could not be reached just now. Until it is confirmed, visitors may see your own site\'s search instead of SearchJet.', 'searchjet-instant-search' ); ?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sj-inline-form">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<input type="hidden" name="what" value="revalidate">
						<?php wp_nonce_field( self::ACTION ); ?>
						<p class="sj-actions">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Check the key again', 'searchjet-instant-search' ); ?></button>
							<a class="button" href="<?php echo esc_url( Connect::settingsUrl() ); ?>"><?php esc_html_e( 'Change the key', 'searchjet-instant-search' ); ?></a>
						</p>
					</form>
					<?php else : ?>
					<h2><?php esc_html_e( 'Your search is live', 'searchjet-instant-search' ); ?></h2>
					<p class="sj-lead">
						<?php
						/* translators: %s: plan name, for example Free */
						printf( esc_html__( 'Search runs on the SearchJetEngine service, with typo tolerance. Plan: %s.', 'searchjet-instant-search' ), '<strong>' . esc_html( $plan ) . '</strong>' );
						?>
					</p>
					<?php endif; ?>
					<p class="sj-try-hint">
						<?php
						echo \SearchJet\Local\LocalIndex::ready()
							? esc_html__( 'If the monthly searches run out or the service cannot answer, search continues from your own site, without typo tolerance.', 'searchjet-instant-search' )
							: esc_html__( 'If the monthly searches run out or the service cannot answer, visitors see your theme\'s own search until it can.', 'searchjet-instant-search' );
						?>
					</p>
					<?php if ( $verified ) : ?>
					<p class="sj-actions">
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-analytics' ) ); ?>"><?php esc_html_e( 'See what visitors search', 'searchjet-instant-search' ); ?></a>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-indexing' ) ); ?>"><?php esc_html_e( 'Reindex my content', 'searchjet-instant-search' ); ?></a>
					</p>
					<?php endif; ?>
				</div>
				<div>
					<label class="sj-try">
						<span class="screen-reader-text"><?php esc_html_e( 'Try a search', 'searchjet-instant-search' ); ?></span>
						<input type="search" id="sj-try-input" placeholder="<?php esc_attr_e( 'Try it: search your own site, the way visitors do', 'searchjet-instant-search' ); ?>" autocomplete="off" maxlength="100">
					</label>
					<ul id="sj-try-results" class="sj-try-results" aria-live="polite"></ul>
					<p class="sj-try-hint"><?php esc_html_e( 'This searches your real index, the same way the storefront does.', 'searchjet-instant-search' ); ?></p>
				</div>
			</section>

			<div class="sj-tiles">
				<?php foreach ( $tiles as $t ) : ?>
					<div class="sj-tile">
						<span class="sj-tile__label"><?php echo esc_html( $t['label'] ); ?></span>
						<span class="sj-tile__value"><?php echo esc_html( number_format_i18n( $t['used'] ) ); ?></span>
						<?php if ( $t['limit'] > 0 ) : ?>
							<span class="sj-tile__sub"><?php echo esc_html( sprintf( /* translators: %s: plan limit */ __( 'of %s on your plan', 'searchjet-instant-search' ), number_format_i18n( $t['limit'] ) ) ); ?></span>
							<div class="sj-bar"><span style="width:<?php echo (int) $t['pct']; ?>%" class="<?php echo $t['pct'] >= 90 ? 'is-hot' : ''; ?>"></span></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<a class="sj-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-search-ui' ) ); ?>">
					<span class="sj-tile__label"><?php esc_html_e( 'Appearance', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__value"><?php esc_html_e( 'Search UI', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__sub"><?php esc_html_e( 'Colors, thumbnails, what each result shows', 'searchjet-instant-search' ); ?></span>
				</a>
				<a class="sj-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=searchjet-settings' ) ); ?>">
					<span class="sj-tile__label"><?php esc_html_e( 'Connection', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__value"><?php esc_html_e( 'Settings', 'searchjet-instant-search' ); ?></span>
					<span class="sj-tile__sub"><?php esc_html_e( 'Key, content types, disconnect', 'searchjet-instant-search' ); ?></span>
				</a>
			</div>
		</div>
		<?php
	}
}
