<?php
/**
 * Admin screens: the Archive links and bulk actions in the lists, the Archived column, and the settings.
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin side.
 */
final class TDKACA_Admin {

	const PAGE = 'tdkaca';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'load-edit.php', array( __CLASS__, 'list_hooks' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_tdkaca_archive', array( __CLASS__, 'handle_row_action' ) );
		add_action( 'admin_post_tdkaca_unarchive', array( __CLASS__, 'handle_row_action' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TDKACA_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register_setting() {
		register_setting(
			self::PAGE,
			TDKACA_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'TDKACA_Settings', 'sanitize' ),
				'default'           => TDKACA_Settings::defaults(),
			)
		);
	}

	/**
	 * Settings → Archived Content.
	 */
	public static function menu() {
		add_options_page(
			__( 'Archived Content', 'tedasuke-archived-content-area' ),
			__( 'Archived Content', 'tedasuke-archived-content-area' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'tedasuke-archived-content-area' ) . '</a>' );
		return $links;
	}

	/**
	 * Hooks for the list screen of a post type that can be archived.
	 */
	public static function list_hooks() {
		$screen = get_current_screen();
		$type   = $screen ? $screen->post_type : '';
		if ( ! in_array( $type, TDKACA_Settings::post_types(), true ) ) {
			return;
		}
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( "views_edit-{$type}", array( __CLASS__, 'add_view' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_list' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		$object = get_post_type_object( $type );
		if ( $object && current_user_can( $object->cap->edit_others_posts ) ) {
			add_filter( "bulk_actions-edit-{$type}", array( __CLASS__, 'add_bulk_actions' ) );
			add_filter( "handle_bulk_actions-edit-{$type}", array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
			add_filter( 'wp_list_table_show_post_checkbox', array( __CLASS__, 'show_checkbox' ), 10, 2 );
		}
	}

	/**
	 * Adds the Archived column.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function add_column( $columns ) {
		$columns['tdkaca'] = __( 'Archived', 'tedasuke-archived-content-area' );
		return $columns;
	}

	/**
	 * Shows when an item was archived and whether it has changed since.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'tdkaca' !== $column ) {
			return;
		}
		$at = TDKACA_Archive::archived_at( $post_id );
		if ( ! $at ) {
			echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Not archived', 'tedasuke-archived-content-area' ) . '</span>';
			return;
		}
		$user = get_userdata( (int) get_post_meta( $post_id, TDKACA_Archive::META_BY, true ) );
		echo esc_html( wp_date( get_option( 'date_format' ), $at ) );
		if ( $user ) {
			/* translators: %s: name of the user who archived the item. */
			echo ' ' . esc_html( sprintf( __( 'by %s', 'tedasuke-archived-content-area' ), $user->display_name ) );
		}
		echo '<br>';
		if ( TDKACA_Archive::is_unchanged( $post_id ) ) {
			echo esc_html__( 'Unchanged since archiving', 'tedasuke-archived-content-area' );
		} else {
			echo '<strong>' . esc_html__( 'Changed after archiving', 'tedasuke-archived-content-area' ) . '</strong>';
		}
	}

	/**
	 * Adds "Archived (n)" above the list.
	 *
	 * @param string[] $views Views.
	 * @return string[]
	 */
	public static function add_view( $views ) {
		$type = get_current_screen()->post_type;
		// No post_status: WordPress then counts private items only for users who can read them, as in the list itself.
		$count = ( new WP_Query(
			array(
				'post_type'      => $type,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => TDKACA_Archive::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only posts that have the archived mark.
			)
		) )->found_posts;
		$url     = add_query_arg(
			array(
				'post_type'       => $type,
				'tdkaca_archived' => 1,
			),
			admin_url( 'edit.php' )
		);
		$current = self::showing_archived() ? ' class="current" aria-current="page"' : '';
		$views['tdkaca'] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html__( 'Archived', 'tedasuke-archived-content-area' ) . ' <span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span></a>';
		return $views;
	}

	/**
	 * Whether the list is filtered to archived items.
	 *
	 * @return bool
	 */
	private static function showing_archived() {
		return ! empty( $_GET['tdkaca_archived'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only changes which items are listed.
	}

	/**
	 * Lists only archived items when "Archived" is chosen.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_list( $query ) {
		if ( $query->is_main_query() && self::showing_archived() ) {
			$query->set( 'meta_key', TDKACA_Archive::META_AT ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only posts that have the archived mark.
		}
	}

	/**
	 * Archive / Unarchive links under each title.
	 *
	 * @param string[] $actions Actions.
	 * @param WP_Post  $post    Post.
	 * @return string[]
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! in_array( $post->post_type, TDKACA_Settings::post_types(), true ) || ! TDKACA_Archive::current_user_can_manage( $post ) ) {
			return $actions;
		}
		if ( TDKACA_Archive::is_archived( $post ) ) {
			$actions['tdkaca_unarchive'] = '<a href="' . esc_url( self::action_url( 'unarchive', $post->ID ) ) . '">' . esc_html__( 'Unarchive', 'tedasuke-archived-content-area' ) . '</a>';
		} elseif ( true === TDKACA_Archive::can_archive( $post ) ) {
			$actions['tdkaca_archive'] = '<a href="' . esc_url( self::action_url( 'archive', $post->ID ) ) . '">' . esc_html__( 'Archive', 'tedasuke-archived-content-area' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * URL of a row action.
	 *
	 * @param string $what    archive or unarchive.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	private static function action_url( $what, $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'tdkaca_' . $what,
					'post'   => (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			'tdkaca_' . $what . '_' . (int) $post_id
		);
	}

	/**
	 * Handles an Archive / Unarchive link.
	 */
	public static function handle_row_action() {
		$what    = ( isset( $_GET['action'] ) && 'tdkaca_unarchive' === $_GET['action'] ) ? 'unarchive' : 'archive'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below with the post ID.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line.
		check_admin_referer( 'tdkaca_' . $what . '_' . $post_id );
		if ( ! TDKACA_Archive::current_user_can_manage( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'tedasuke-archived-content-area' ), 403 );
		}
		$result = self::apply( $what, array( $post_id ) );
		$type   = get_post_type( $post_id );
		$back   = wp_get_referer();
		if ( ! $back ) {
			$back = add_query_arg( 'post_type', $type ? $type : 'post', admin_url( 'edit.php' ) );
		}
		wp_safe_redirect( self::result_url( $back, $what, $result ) );
		exit;
	}

	/**
	 * Shows the checkbox on archived items, so the Unarchive bulk action can be used
	 * (WordPress hides it because nobody can edit an archived item).
	 *
	 * @param bool    $show Whether WordPress shows the checkbox.
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function show_checkbox( $show, $post ) {
		return $show || ( TDKACA_Archive::is_archived( $post ) && TDKACA_Archive::current_user_can_manage( $post ) );
	}

	/**
	 * Adds the bulk actions.
	 *
	 * @param string[] $actions Actions.
	 * @return string[]
	 */
	public static function add_bulk_actions( $actions ) {
		$actions['tdkaca_archive']   = __( 'Archive', 'tedasuke-archived-content-area' );
		$actions['tdkaca_unarchive'] = __( 'Unarchive', 'tedasuke-archived-content-area' );
		return $actions;
	}

	/**
	 * Handles the bulk actions (WordPress has already checked the list's nonce; apply() checks each item).
	 *
	 * @param string $sendback Where to go back to.
	 * @param string $action   Action.
	 * @param int[]  $post_ids Selected posts.
	 * @return string
	 */
	public static function handle_bulk_action( $sendback, $action, $post_ids ) {
		if ( ! in_array( $action, array( 'tdkaca_archive', 'tdkaca_unarchive' ), true ) ) {
			return $sendback;
		}
		$what = 'tdkaca_unarchive' === $action ? 'unarchive' : 'archive';
		return self::result_url( $sendback, $what, self::apply( $what, $post_ids ) );
	}

	/**
	 * Archives or unarchives posts and counts the results.
	 *
	 * @param string $what     archive or unarchive.
	 * @param int[]  $post_ids Post IDs.
	 * @return array{done:int,skipped:int,reason:string}
	 */
	private static function apply( $what, $post_ids ) {
		$done    = 0;
		$skipped = 0;
		$reason  = '';
		foreach ( array_map( 'absint', (array) $post_ids ) as $post_id ) {
			if ( ! TDKACA_Archive::current_user_can_manage( $post_id ) ) {
				++$skipped;
				$reason = $reason ? $reason : 'cap';
				continue;
			}
			$result = 'unarchive' === $what ? TDKACA_Archive::unarchive( $post_id ) : TDKACA_Archive::archive( $post_id, get_current_user_id() );
			if ( is_wp_error( $result ) ) {
				++$skipped;
				$reason = $reason ? $reason : $result->get_error_code();
			} else {
				++$done;
			}
		}
		return compact( 'done', 'skipped', 'reason' );
	}

	/**
	 * Adds the results to the URL the user goes back to.
	 *
	 * @param string $url    URL.
	 * @param string $what   archive or unarchive.
	 * @param array  $result Result of apply().
	 * @return string
	 */
	private static function result_url( $url, $what, $result ) {
		$url = remove_query_arg( array( 'tdkaca_done', 'tdkaca_count', 'tdkaca_skipped', 'tdkaca_reason' ), $url );
		return add_query_arg(
			array(
				'tdkaca_done'    => $what,
				'tdkaca_count'   => $result['done'],
				'tdkaca_skipped' => $result['skipped'],
				'tdkaca_reason'  => $result['reason'],
			),
			$url
		);
	}

	/**
	 * Says what happened after an action.
	 */
	public static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows counts passed back by this plugin.
		if ( empty( $_GET['tdkaca_done'] ) ) {
			return;
		}
		$what    = 'unarchive' === $_GET['tdkaca_done'] ? 'unarchive' : 'archive';
		$count   = isset( $_GET['tdkaca_count'] ) ? absint( $_GET['tdkaca_count'] ) : 0;
		$skipped = isset( $_GET['tdkaca_skipped'] ) ? absint( $_GET['tdkaca_skipped'] ) : 0;
		$reason  = isset( $_GET['tdkaca_reason'] ) ? sanitize_key( wp_unslash( $_GET['tdkaca_reason'] ) ) : '';
		// phpcs:enable
		if ( 'unarchive' === $what ) {
			/* translators: %s: number of items. */
			$text = sprintf( _n( '%s item unarchived. It can be edited again and is back at its own address.', '%s items unarchived. They can be edited again and are back at their own addresses.', $count, 'tedasuke-archived-content-area' ), number_format_i18n( $count ) );
		} else {
			/* translators: %s: number of items. */
			$text = sprintf( _n( '%s item archived.', '%s items archived.', $count, 'tedasuke-archived-content-area' ), number_format_i18n( $count ) );
		}
		if ( $skipped ) {
			/* translators: 1: number of items, 2: the reason for the first one. */
			$text .= ' ' . sprintf( _n( '%1$s item was skipped: %2$s', '%1$s items were skipped. The first one: %2$s', $skipped, 'tedasuke-archived-content-area' ), number_format_i18n( $skipped ), TDKACA_Archive::message( $reason ) );
		}
		$class = $skipped ? 'notice-warning' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The settings screen.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = TDKACA_Settings::get();
		$name  = TDKACA_Settings::OPTION;
		global $wp_rewrite;
		$plain = '' === (string) get_option( 'permalink_structure' ) || $wp_rewrite->using_index_permalinks();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Archived Content', 'tedasuke-archived-content-area' ); ?></h1>
			<p><?php esc_html_e( 'Archive old posts and pages from the Posts and Pages lists (the Archive link under a title, or the Archive bulk action). Archived content stays public, moves under the archive page\'s address, shows a dated notice, is listed on the archive page, and cannot be edited or get new comments until it is unarchived. The Archived column shows whether the text of each item is unchanged since it was archived.', 'tedasuke-archived-content-area' ); ?></p>
			<p><?php esc_html_e( 'This plugin helps you keep archived content in one place and unchanged. It does not make content accessible, and it is not legal advice. Whether content may be treated as archived is your decision.', 'tedasuke-archived-content-area' ); ?></p>
			<?php self::render_status(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tdkaca-archive-page"><?php esc_html_e( 'Archive page', 'tedasuke-archived-content-area' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'tdkaca_settings[archive_page]',
									'id'                => 'tdkaca-archive-page',
									'selected'          => (int) $s['archive_page'],
									'show_option_none'  => esc_html__( '— None —', 'tedasuke-archived-content-area' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'Create a page such as "Archived content" and choose it here. Archived items then move under its address (for example /archived-content/2019/05/water-report/), their old addresses redirect there (301), and the page lists them.', 'tedasuke-archived-content-area' ); ?></p>
							<?php if ( $plain ) : ?>
								<p class="description"><strong><?php esc_html_e( 'The archive area needs pretty permalinks (Settings → Permalinks: anything other than "Plain" that does not start with /index.php/). Until then, archived items keep their addresses.', 'tedasuke-archived-content-area' ); ?></strong></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'tedasuke-archived-content-area' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'tedasuke-archived-content-area' ); ?></legend>
								<?php foreach ( TDKACA_Settings::available_post_types() as $type ) : ?>
									<?php $object = get_post_type_object( $type ); ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $object ? $object->labels->name : $type ); ?></label><br>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Notice', 'tedasuke-archived-content-area' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[banner]" value="1" <?php checked( ! empty( $s['banner'] ) ); ?>> <?php esc_html_e( 'Show a notice with the archive date above archived content', 'tedasuke-archived-content-area' ); ?></label>
							<p><label for="tdkaca-banner-text"><?php esc_html_e( 'Notice text (leave empty for the default; {date} is replaced with the archive date)', 'tedasuke-archived-content-area' ); ?></label><br>
							<textarea id="tdkaca-banner-text" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[banner_text]"><?php echo esc_textarea( $s['banner_text'] ); ?></textarea></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tdkaca-contact"><?php esc_html_e( 'Contact for another format', 'tedasuke-archived-content-area' ); ?></label></th>
						<td>
							<input type="text" id="tdkaca-contact" class="regular-text" name="<?php echo esc_attr( $name ); ?>[contact]" value="<?php echo esc_attr( $s['contact'] ); ?>">
							<p class="description"><?php esc_html_e( 'An email address or the address of a contact page. When it is set, the notice tells visitors to ask there if they need the content in another format.', 'tedasuke-archived-content-area' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tdkaca-before-date"><?php esc_html_e( 'Archive only content published before', 'tedasuke-archived-content-area' ); ?></label></th>
						<td>
							<input type="date" id="tdkaca-before-date" name="<?php echo esc_attr( $name ); ?>[before_date]" value="<?php echo esc_attr( $s['before_date'] ); ?>">
							<p class="description"><?php esc_html_e( 'Optional. When a date is set, items published on or after it cannot be archived.', 'tedasuke-archived-content-area' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Counts of archived items, and how many changed after archiving.
	 */
	private static function render_status() {
		$types = TDKACA_Settings::post_types();
		if ( ! $types ) {
			return;
		}
		// No post_status: private items are counted only for users who can read them.
		$ids     = ( new WP_Query(
			array(
				'post_type'      => $types,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => TDKACA_Archive::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only posts that have the archived mark.
			)
		) )->posts;
		$changed = count( array_filter( $ids, static function ( $id ) {
			return ! TDKACA_Archive::is_unchanged( $id );
		} ) );
		/* translators: 1: number of archived items, 2: number changed after archiving. */
		$text = sprintf( __( 'Archived items: %1$s. Changed after archiving: %2$s.', 'tedasuke-archived-content-area' ), number_format_i18n( count( $ids ) ), number_format_i18n( $changed ) );
		echo '<p><strong>' . esc_html( $text ) . '</strong></p>';
	}
}
