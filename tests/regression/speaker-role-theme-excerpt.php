<?php
	/**
	 * Regression tests: a theme's "Read More" excerpt link printed as markup in speaker cards.
	 *
	 * The speaker cards (default, smart and horizon layouts) took the role line from
	 * get_the_excerpt(). Many themes filter it to append a "Read More" link (pointing at the
	 * page being viewed), and the cards escaped that link, so visitors saw
	 * `Instructor<a class="more-link" href="...">Read More →</a>` under the speaker's name.
	 * The role is now the speaker's own excerpt (or WordPress's automatic one) as plain text.
	 *
	 * Not loaded by the plugin. Run it explicitly, on a development or staging site:
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/speaker-role-theme-excerpt.php
	 *
	 * A site whose environment type is "production" is refused unless `allow-production` is
	 * passed as an argument. The run creates its own speaker posts and deletes them.
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI: wp eval-file ' . basename( __FILE__ ) );
	}
	if ( ! defined( 'MPWEM_PLUGIN_DIR' ) || ! class_exists( 'MPWEM_Global_Function' ) ) {
		WP_CLI::error( 'Event Booking Manager for WooCommerce must be active.' );
	}
	$mep_srt_args = isset( $args ) && is_array( $args ) ? $args : array();
	if ( 'production' === wp_get_environment_type() && ! in_array( 'allow-production', $mep_srt_args, true ) ) {
		WP_CLI::error( 'This site reports a production environment. Run these tests on a test site, or pass allow-production to override.' );
	}

	final class MEP_SRT_Run {
		public static $results = array();
		public static $posts   = array();

		public static function check( $name, $pass, $detail = '' ) {
			self::$results[] = (bool) $pass;
			WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, ( ! $pass && '' !== $detail ) ? ' - ' . $detail : '' ) );
		}

		/** A speaker whose excerpt is stored as saved (no kses), like a real post. */
		public static function speaker( $title, $excerpt, $content, $password = '' ) {
			global $wpdb;
			$id = wp_insert_post( array( 'post_type' => 'mep_event_speaker', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content, 'post_password' => $password ) );
			$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $excerpt ), array( 'ID' => $id ) );
			clean_post_cache( $id );
			self::$posts[] = (int) $id;
			return (int) $id;
		}

		public static function render( $layout, array $speaker_lists ) {
			$event_id    = 0;
			$event_infos = array();
			ob_start();
			include MPWEM_PLUGIN_DIR . '/templates/layout/' . $layout . '/speakers.php';
			return (string) ob_get_clean();
		}
	}

	// What the reporting site's theme does: a "Read More" link on every excerpt, manual or
	// automatic, pointing at the page being viewed.
	$mep_srt_more = ' <a class="more-link" href="https://example.test/?post_type=mep_events&#038;p=25701">Read More &rarr;</a>';
	$mep_srt_get  = static function ( $excerpt ) use ( $mep_srt_more ) {
		return $excerpt . $mep_srt_more;
	};
	$mep_srt_auto = static function () use ( $mep_srt_more ) {
		return $mep_srt_more;
	};
	add_filter( 'get_the_excerpt', $mep_srt_get, 99 );
	add_filter( 'excerpt_more', $mep_srt_auto, 99 );

	try {
		$long_bio  = 'Jason has been throwing pots on the wheel for twenty years and teaches beginners how to centre clay, open a form, pull walls and trim a foot ring before glazing and firing their first set of bowls in the studio kiln, with plenty of practice time in every session.';
		$manual    = MEP_SRT_Run::speaker( 'Jason Houge', 'Instructor', $long_bio );
		$automatic = MEP_SRT_Run::speaker( 'Auto Excerpt', '', $long_bio );
		$entity    = MEP_SRT_Run::speaker( 'Entity Role', 'Q&amp;A host', 'Short bio.' );
		$markup    = MEP_SRT_Run::speaker( 'Markup Role', '<strong>Glaze</strong> specialist', 'Short bio.' );
		$locked    = MEP_SRT_Run::speaker( 'Locked Speaker', 'Secret role', 'Secret biography words here.', 'pw123' );

		$role = method_exists( 'MPWEM_Functions', 'get_speaker_role' ) ? array( 'MPWEM_Functions', 'get_speaker_role' ) : null;

		WP_CLI::log( 'Role text' );
		MEP_SRT_Run::check( 'manual excerpt is the role, without the theme link', $role && 'Instructor' === call_user_func( $role, $manual ), $role ? call_user_func( $role, $manual ) : 'helper missing' );
		$auto = $role ? call_user_func( $role, $automatic ) : '';
		MEP_SRT_Run::check( 'no excerpt: automatic excerpt from the bio, without the theme link', 0 === strpos( $auto, 'Jason has been throwing pots' ) && false === stripos( $auto, 'Read More' ) && false === strpos( $auto, '<' ), $auto );
		MEP_SRT_Run::check( 'an entity in the excerpt is read once', $role && 'Q&A host' === call_user_func( $role, $entity ) );
		MEP_SRT_Run::check( 'markup in the excerpt is dropped', $role && 'Glaze specialist' === call_user_func( $role, $markup ) );
		MEP_SRT_Run::check( 'a password-protected speaker has no role', $role && '' === call_user_func( $role, $locked ) );

		foreach ( array( 'default', 'smart', 'horizon' ) as $layout ) {
			WP_CLI::log( ucfirst( $layout ) . ' layout' );
			foreach ( array( 'one speaker' => array( $manual ), 'two speakers' => array( $manual, $automatic ) ) as $label => $list ) {
				$html = MEP_SRT_Run::render( $layout, $list );
				MEP_SRT_Run::check(
					"$label: no theme \"Read More\" link, escaped or not",
					false === strpos( $html, 'more-link' ) && false === stripos( $html, 'Read More &rarr;' ) && false === strpos( $html, 'Read More →' ) && false === strpos( $html, 'p=25701' ),
					substr( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ), 0, 160 )
				);
				MEP_SRT_Run::check( "$label: role shown", false !== strpos( $html, 'Instructor' ) );
			}
			$html = MEP_SRT_Run::render( $layout, array( $entity ) );
			MEP_SRT_Run::check( 'entity printed once-escaped', false !== strpos( $html, 'Q&amp;A host' ) && false === strpos( $html, '&amp;amp;' ) );
			$html = MEP_SRT_Run::render( $layout, array( $locked ) );
			MEP_SRT_Run::check( 'password-protected speaker shows no role or bio', false === strpos( $html, 'Secret' ) );
		}
	} finally {
		remove_filter( 'get_the_excerpt', $mep_srt_get, 99 );
		remove_filter( 'excerpt_more', $mep_srt_auto, 99 );
		foreach ( MEP_SRT_Run::$posts as $id ) {
			wp_delete_post( $id, true );
		}
	}

	$mep_srt_failed = count( array_filter( MEP_SRT_Run::$results, static function ( $ok ) {
		return ! $ok;
	} ) );
	if ( $mep_srt_failed ) {
		WP_CLI::error( sprintf( '%d of %d checks failed.', $mep_srt_failed, count( MEP_SRT_Run::$results ) ) );
	}
	WP_CLI::success( sprintf( 'All %d checks passed.', count( MEP_SRT_Run::$results ) ) );
