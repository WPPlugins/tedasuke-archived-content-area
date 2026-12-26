<?php
/**
 * The archive area on the front end: archived content lives under the archive page's URL,
 * shows a dated notice, and is listed on the archive page.
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end side of the archive area.
 */
final class TDKACA_Area {

	/**
	 * ID of the archived item served from its address in the archive area on this request.
	 *
	 * @var int
	 */
	private static $served = 0;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'post_link', array( __CLASS__, 'filter_link' ), 20, 2 );
		add_filter( 'post_type_link', array( __CLASS__, 'filter_link' ), 20, 2 );
		add_filter( 'page_link', array( __CLASS__, 'filter_link' ), 20, 2 );
		add_action( 'parse_request', array( __CLASS__, 'resolve_request' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_to_area' ), 5 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'skip_canonical' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
		add_filter( 'comments_open', array( __CLASS__, 'close_comments' ), 10, 2 );
		add_filter( 'pings_open', array( __CLASS__, 'close_comments' ), 10, 2 );
	}

	/**
	 * Path of the archive area (the archive page's path, such as "archived-content"),
	 * or an empty string when there is no area: no archive page, or plain or index.php permalinks.
	 *
	 * @return string
	 */
	public static function base_path() {
		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof WP_Rewrite || '' === (string) get_option( 'permalink_structure' ) || $wp_rewrite->using_index_permalinks() ) {
			return '';
		}
		$page_id = (int) TDKACA_Settings::value( 'archive_page' );
		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		return trim( (string) get_page_uri( $page_id ), '/' );
	}

	/**
	 * Puts archived posts under the archive area: /2019/05/report/ becomes /archived-content/2019/05/report/.
	 *
	 * @param string      $link Permalink.
	 * @param int|WP_Post $post Post (page_link passes an ID).
	 * @return string
	 */
	public static function filter_link( $link, $post ) {
		$post = get_post( $post );
		if ( ! $post || ! TDKACA_Archive::is_archived( $post ) ) {
			return $link;
		}
		$base = self::base_path();
		if ( '' === $base || (int) $post->ID === (int) TDKACA_Settings::value( 'archive_page' ) ) {
			return $link;
		}
		$home = trailingslashit( home_url() );
		if ( 0 !== strpos( $link, $home ) ) {
			return $link;
		}
		$rest = substr( $link, strlen( $home ) );
		if ( '' === $rest || '?' === $rest[0] || 0 === strpos( $rest, $base . '/' ) ) {
			return $link;
		}
		return $home . $base . '/' . $rest;
	}

	/**
	 * Serves an archived item from its address in the archive area.
	 *
	 * @param WP $wp Current request.
	 */
	public static function resolve_request( $wp ) {
		self::$served = 0;
		$base = self::base_path();
		if ( '' === $base ) {
			return;
		}
		$path = trim( (string) $wp->request, '/' );
		if ( 0 !== strpos( $path, $base . '/' ) ) {
			return;
		}
		// A real page at this address (a child of the archive page) wins.
		if ( ! empty( $wp->query_vars['pagename'] ) && get_page_by_path( $wp->query_vars['pagename'] ) ) {
			return;
		}
		$rest = substr( $path, strlen( $base ) + 1 );
		// Keep the query WordPress builds for the item's own address (page number, comment page, feed, embed).
		$vars  = null;
		$catch = static function ( $q ) use ( &$vars ) {
			$vars = null === $vars ? $q->query : $vars;
		};
		add_action( 'parse_query', $catch, -1000 ); // Before other callbacks, which may run their own queries.
		$post = get_post( url_to_postid( home_url( user_trailingslashit( $rest ) ) ) );
		remove_action( 'parse_query', $catch, -1000 );
		if ( ! $post || ! $vars || ! TDKACA_Archive::is_archived( $post ) || ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return;
		}
		$wp->query_vars = $vars;
		self::$served = (int) $post->ID;
	}

	/**
	 * Sends visitors from an archived item's old address to its address in the archive area (301).
	 */
	public static function redirect_to_area() {
		if ( ! is_singular() || is_preview() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! TDKACA_Archive::is_archived( $post ) || self::$served === (int) $post->ID ) {
			return;
		}
		$base = self::base_path();
		if ( '' === $base ) {
			return;
		}
		$target = (string) get_permalink( $post );
		// Only send visitors into the area, never from inside it (no redirect to the same address).
		if ( 0 !== strpos( $target, trailingslashit( home_url( $base ) ) ) || 0 === strpos( trailingslashit( (string) $GLOBALS['wp']->request ), $base . '/' ) ) {
			return;
		}
		// Browsers keep a 301; after unarchiving, the old address must work again.
		nocache_headers();
		if ( wp_safe_redirect( $target, 301, 'Tedasuke Archived Content Area' ) ) {
			exit;
		}
	}

	/**
	 * WordPress's own "canonical" redirect is not needed for items served from the archive area.
	 *
	 * @param string|false $redirect_url Where WordPress would redirect.
	 * @return string|false
	 */
	public static function skip_canonical( $redirect_url ) {
		return self::$served ? false : $redirect_url;
	}

	/**
	 * Adds the notice to archived items and the list to the archive page.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if ( ! in_the_loop() || ! is_main_query() || ! is_singular() ) {
			return $content;
		}
		$id = (int) get_the_ID();
		if ( TDKACA_Archive::is_archived( $id ) ) {
			return TDKACA_Settings::value( 'banner' ) ? self::banner( $id ) . $content : $content;
		}
		$page = (int) TDKACA_Settings::value( 'archive_page' );
		if ( $page && $page === $id ) {
			return $content . self::listing();
		}
		return $content;
	}

	/**
	 * The notice shown above archived content.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function banner( $post_id ) {
		$date = wp_date( get_option( 'date_format' ), TDKACA_Archive::archived_at( $post_id ) );
		$text = (string) TDKACA_Settings::value( 'banner_text' );
		if ( '' === $text ) {
			/* translators: %s: the date the content was archived. */
			$text = sprintf( __( 'This content was archived on %s. It is kept for reference only and is no longer updated.', 'tedasuke-archived-content-area' ), $date );
		} else {
			$text = str_replace( '{date}', $date, $text );
		}
		$html  = '<div class="tdkaca-banner" role="note">';
		$html .= '<p class="tdkaca-banner-title"><strong>' . esc_html__( 'Archived content', 'tedasuke-archived-content-area' ) . '</strong></p>';
		$html .= '<p>' . nl2br( esc_html( $text ) ) . '</p>';
		$contact = self::contact_link();
		if ( '' !== $contact ) {
			/* translators: %s: a link to the email address or page given in the settings. */
			$html .= '<p>' . sprintf( esc_html__( 'If you need this content in another format, please contact us: %s', 'tedasuke-archived-content-area' ), $contact ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * Link to the contact address from the settings, or an empty string.
	 *
	 * @return string
	 */
	private static function contact_link() {
		$contact = (string) TDKACA_Settings::value( 'contact' );
		if ( '' === $contact ) {
			return '';
		}
		if ( is_email( $contact ) ) {
			return '<a href="' . esc_url( 'mailto:' . $contact ) . '">' . esc_html( $contact ) . '</a>';
		}
		return '<a href="' . esc_url( $contact ) . '">' . esc_html( $contact ) . '</a>';
	}

	/**
	 * The list of published archived items shown on the archive page, newest first.
	 *
	 * @return string
	 */
	public static function listing() {
		$types = TDKACA_Settings::post_types();
		$items = $types ? get_posts(
			array(
				'post_type'   => $types,
				'post_status' => 'publish',
				// shortcut: shows the newest 500; add paging if a site archives more.
				'numberposts' => 500,
				'meta_key'    => TDKACA_Archive::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only posts that have the archived mark.
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		) : array();
		if ( ! $items ) {
			return '<div class="tdkaca-archive-list"><p>' . esc_html__( 'There is no archived content yet.', 'tedasuke-archived-content-area' ) . '</p></div>';
		}
		$html = '<div class="tdkaca-archive-list"><ul>';
		foreach ( $items as $item ) {
			$html .= '<li><a href="' . esc_url( get_permalink( $item ) ) . '">' . esc_html( get_the_title( $item ) ) . '</a> <span class="tdkaca-archive-date">';
			$html .= esc_html(
				sprintf(
					/* translators: 1: date published, 2: date archived. */
					__( '(published %1$s, archived %2$s)', 'tedasuke-archived-content-area' ),
					get_the_date( '', $item ),
					wp_date( get_option( 'date_format' ), TDKACA_Archive::archived_at( $item->ID ) )
				)
			);
			$html .= '</span></li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * No new comments or pings on archived content.
	 *
	 * @param bool $open    Whether they are open.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function close_comments( $open, $post_id ) {
		return $open && ! TDKACA_Archive::is_archived( $post_id );
	}

	/**
	 * A small style for the notice, only on archived items.
	 */
	public static function enqueue_style() {
		if ( ! is_singular() || ! TDKACA_Archive::is_archived( get_queried_object_id() ) ) {
			return;
		}
		wp_register_style( 'tdkaca', false, array(), TDKACA_VERSION );
		wp_enqueue_style( 'tdkaca' );
		wp_add_inline_style( 'tdkaca', '.tdkaca-banner{border:1px solid currentColor;padding:1em 1.25em;margin:0 0 1.5em}.tdkaca-banner p{margin:0 0 .5em}.tdkaca-banner p:last-child{margin:0}' );
	}
}
