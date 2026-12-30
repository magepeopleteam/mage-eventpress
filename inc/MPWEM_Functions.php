<?php
	/*
* @Author 		engr.sumonazma@gmail.com
* Copyright: 	mage-people.com
*/
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	if ( ! class_exists( 'MPWEM_Functions' ) ) {
		class MPWEM_Functions {
			/**
			 * Seats an unlimited ticket type counts as in seat arithmetic.
			 *
			 * Large enough never to be sold through, small enough that sums over every
			 * ticket type stay plain integers. Standing in as a number keeps every
			 * "is anything left?" check working unchanged, theme template overrides and
			 * add-ons included. It must never be printed: displays ask
			 * is_unlimited_ticket() or has_unlimited_capacity() and say "Unlimited".
			 */
			const UNLIMITED_TICKET_QTY = 1000000;
			/**
			 * Version of the date, time and capacity filters below.
			 *
			 * An add-on that reshapes an event's schedule or seat counts checks this before
			 * relying on them, so it can say so instead of saving rules an older free
			 * plugin would silently ignore:
			 *
			 *   mpwem_repeated_event_dates  ( string[] $dates, int $event_id, string $context )
			 *   mpwem_repeated_event_times  ( array $times, int $event_id, string $date, string $context )
			 *   mpwem_event_date_rows       ( array $rows, int $event_id, string $context )
			 *   mpwem_ticket_capacity       ( int $capacity, int $event_id, array $ticket_type, string $date )
			 *
			 * $context is 'bookable' (what the booking form may sell), 'all' (admin
			 * statistics, which must keep listing past and closed dates) or 'calendar'.
			 */
			const SCHEDULE_FILTERS_VERSION = 1;
			/**
			 * Most tickets one booking may hold, across all its ticket types.
			 *
			 * A server-side ceiling for ticket types with no seat limit (unlimited, or a
			 * capacity set very high): one attendee entry is built per ticket, so an
			 * unbounded posted quantity could exhaust memory. Filter:
			 * mpwem_max_tickets_per_booking ( int $max, int $event_id ); 0 removes it.
			 */
			const MAX_TICKETS_PER_BOOKING = 1000;
			public function __construct() { }
			/**
			 * The event date the visitor asked for, as a normalised Y-m-d[ H:i] string.
			 *
			 * Every link this plugin builds puts a unix timestamp in ?date=, and this used to
			 * be handed straight to date() as the timestamp. Anything else arriving in that
			 * query var - a hand-edited or stale link, a crawler, another plugin that also
			 * uses ?date= - was a string where an int was required, which on PHP 8 is a fatal
			 * TypeError that takes the whole event page down rather than an ignored notice.
			 *
			 * A timestamp is read as a timestamp, anything else date-like is accepted on its
			 * own terms rather than thrown away, and anything unparseable means "no date" and
			 * leaves the caller on the event's upcoming date.
			 *
			 * @return string Empty when nothing usable was requested.
			 */
			public static function get_requested_date(): string {
				$url_date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : null;
				$url_date = $url_date ?: ( isset( $_GET['date_time'] ) ? sanitize_text_field( wp_unslash( $_GET['date_time'] ) ) : null );
				if ( ! $url_date || ! is_scalar( $url_date ) ) {
					return '';
				}
				$url_date = (string) $url_date;
				if ( is_numeric( $url_date ) ) {
					$url_date = date( 'Y-m-d H:i', (int) $url_date );
				}
				$timestamp = strtotime( $url_date );
				if ( ! $timestamp ) {
					return '';
				}
				$date_format = MPWEM_Global_Function::check_time_exit_date( $url_date ) ? 'Y-m-d H:i' : 'Y-m-d';
				return date( $date_format, $timestamp );
			}
			public static function details_template_path( $file_name ): string {
				$template_path       = get_stylesheet_directory() . '/mage-event/themes/';
				$default_dir         = MPWEM_PLUGIN_DIR . '/templates/themes/';
				// The name comes from event meta, which core's Custom Fields box and XML-RPC
				// can write without the editor's validation: a "../" path would require any
				// file on the server. Only a PHP file directly inside a themes folder.
				$file_name = basename( (string) $file_name );
				if ( '.php' !== strtolower( substr( $file_name, -4 ) ) ) {
					$file_name = 'default-theme.php';
				}
				$default_path        = $default_dir . $file_name;
				$theme_template_path = $template_path . $file_name;
				if ( file_exists( $theme_template_path ) ) {
					return $theme_template_path;
				} elseif ( file_exists( $default_path ) ) {
					return $default_path;
				} else {
					return $default_dir . 'default-theme.php';
				}
			}
			public static function template_path( $file_name ): string {
				$template_path       = get_stylesheet_directory() . '/mage-event/';
				$default_dir         = MPWEM_PLUGIN_DIR . '/templates/';
				$theme_template_path = $template_path . $file_name;
				if ( file_exists( $theme_template_path ) ) {
					return $theme_template_path;
				}
				return $default_dir . $file_name;
			}
			/**
			 * A speaker's role line (the speaker's excerpt) as plain text, or ''.
			 *
			 * Not get_the_excerpt(): themes filter it to append a "Read More" link, which
			 * points at the page being viewed (the event), and the speaker cards printed
			 * that link escaped, as visible markup. This reads the speaker's own excerpt,
			 * or builds the automatic one from its content the way WordPress does, without
			 * the theme's "more" output.
			 *
			 * @param int $speaker_id Speaker post ID.
			 * @return string
			 */
			public static function get_speaker_role( $speaker_id ) {
				$speaker_id = absint( $speaker_id );
				if ( ! $speaker_id || post_password_required( $speaker_id ) ) {
					return '';
				}
				$text = (string) get_post_field( 'post_excerpt', $speaker_id, 'raw' );
				if ( '' === trim( $text ) ) {
					$text = strip_shortcodes( (string) get_post_field( 'post_content', $speaker_id, 'raw' ) );
					if ( function_exists( 'excerpt_remove_blocks' ) ) {
						$text = excerpt_remove_blocks( $text );
					}
					$text = wp_trim_words( wp_strip_all_tags( $text ), (int) apply_filters( 'excerpt_length', 55 ), '…' );
				}
				return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			}
			/**
			 * Block theme footer rendered by template_header() for template_footer(); null while
			 * the theme's own header.php/footer.php are in use.
			 *
			 * @var string|null
			 */
			private static $block_footer_html = null;
			/**
			 * Opens a plugin page template (speaker, event category/tag, events archive) with the
			 * theme's header. Pair every call with template_footer().
			 *
			 * On a block theme get_header() and get_footer() load WordPress's bare fallback
			 * (theme-compat: the site title, tagline and a rule) instead of the theme's header and
			 * footer. Block themes therefore get their header and footer template parts inside the
			 * document shell core uses for block templates, as single-events.php does. The footer is
			 * rendered here, before wp_head(), so the layout CSS its blocks generate is printed in
			 * <head> like on any other page.
			 */
			public static function template_header(): void {
				self::$block_footer_html = null;
				if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'block_header_area' ) ) {
					ob_start();
					block_header_area();
					$header_html = trim( (string) ob_get_clean() );
					if ( '' !== $header_html ) {
						$footer_html = '';
						if ( function_exists( 'block_footer_area' ) ) {
							ob_start();
							block_footer_area();
							$footer_html = trim( (string) ob_get_clean() );
						}
						self::$block_footer_html = $footer_html;
						?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<header class="wp-block-template-part site-header"><?php echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup. ?></header>
						<?php
						return;
					}
				}
				get_header();
			}
			/**
			 * Closes a template opened with template_header(): the block theme's footer and the
			 * document shell, or the theme's footer.php.
			 */
			public static function template_footer(): void {
				if ( null === self::$block_footer_html ) {
					get_footer();
					return;
				}
				$footer_html             = self::$block_footer_html;
				self::$block_footer_html = null;
				if ( '' !== $footer_html ) {
					echo '<footer class="wp-block-template-part mep-site-footer">' . $footer_html . '</footer>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup.
				}
				?>
</div>
<?php wp_footer(); ?>
</body>
</html>
				<?php
			}
			public static function get_details_template_name($post_id) {
				$global_template   = MPWEM_Global_Function::get_settings( 'single_event_setting_sec', 'mep_global_single_template', 'default-theme.php' );
				$current_template  = MPWEM_Global_Function::get_post_info( $post_id, 'mep_event_template' );
				return $current_template ?: $global_template;
			}
			//==========================//
			public static function get_all_info( $event_id ) {
				$event_infos = [];
				$event_meta  = get_post_custom( $event_id );
				if ( $event_meta ) {
					$url_date = MPWEM_Functions::get_requested_date();
					$all_dates   = MPWEM_Functions::get_dates( $event_id );
					$all_times   = MPWEM_Functions::get_times( $event_id, $all_dates, $url_date );
					$upcoming_date                           = $url_date ?: MPWEM_Functions::get_upcoming_date_time( $event_id, $all_dates, $all_times );
					$single_event_setting_sec=MPWEM_Global_Function::data_sanitize( get_option( 'single_event_setting_sec' ) );
					$icon_setting_sec=MPWEM_Global_Function::data_sanitize( get_option( 'icon_setting_sec' ) );
					$general_setting_sec=MPWEM_Global_Function::data_sanitize( get_option( 'general_setting_sec' ) );
					$event_infos['event_id']                 = $event_id;
					$event_infos['all_date']                 = $all_dates;
					$event_infos['all_time']                 = $all_times;
					$event_infos['upcoming_date']            = $upcoming_date;
					$location                                = self::get_location( $event_id );
					$event_infos['full_address']             = $location;
					$event_infos['mep_city']                 = is_array( $location ) && array_key_exists( 'city', $location ) ? $location['city'] : '';
					$event_infos['mep_state']                = is_array( $location ) && array_key_exists( 'state', $location ) ? $location['state'] : '';
					$event_infos['mep_country']              = is_array( $location ) && array_key_exists( 'country', $location ) ? $location['country'] : '';
					$event_infos['mep_postcode']             = is_array( $location ) && array_key_exists( 'zip', $location ) ? $location['zip'] : '';
					$event_infos['mep_street']               = is_array( $location ) && array_key_exists( 'street', $location ) ? $location['street'] : '';
					$event_infos['mep_location_venue']       = is_array( $location ) && array_key_exists( 'location', $location ) ? $location['location'] : '';
					$event_infos['single_event_setting_sec'] = $single_event_setting_sec ?: [];
					$event_infos['icon_setting_sec']         = $icon_setting_sec ?: [];
					$event_infos['general_setting_sec']      = $general_setting_sec ?: [];
					$event_meta                              = MPWEM_Global_Function::data_sanitize( $event_meta );
					foreach ( $event_meta as $key => $value ) {
						$val = current( $value );
						if ( ! empty( $val ) || ! isset( $event_infos[ $key ] ) ) {
							$event_infos[ $key ] = $val;
						}
					}
				}
				return $event_infos;
			}
			//==========================//
			/**
			 * Whether the Unlimited Ticket Capacity feature is switched on.
			 *
			 * Global Settings > General > Booking Rules, off by default. While it is off
			 * the per-ticket switch is not shown and any saved choice is ignored, so
			 * every capacity behaves exactly as it did before the feature existed.
			 *
			 * @return bool
			 */
			public static function unlimited_tickets_enabled() {
				return 'yes' === MPWEM_Global_Function::get_settings( 'general_setting_sec', 'mep_enable_unlimited_ticket', 'no' );
			}
			/**
			 * Whether a ticket type is sold without a seat limit.
			 *
			 * Set per ticket type by the "Unlimited" switch beside Capacity, saved as
			 * option_qty_t_unlimited = 'yes'. Any other value, or no key at all (every
			 * ticket type saved before the switch existed), means the Capacity applies.
			 * Only honoured while unlimited_tickets_enabled().
			 *
			 * @param array $ticket_type One row of the mep_event_ticket_type meta.
			 * @return bool
			 */
			public static function is_unlimited_ticket( $ticket_type ) {
				return is_array( $ticket_type )
					&& array_key_exists( 'option_qty_t_unlimited', $ticket_type )
					&& 'yes' === $ticket_type['option_qty_t_unlimited']
					&& self::unlimited_tickets_enabled();
			}
			/**
			 * Seats a ticket type can sell in total, before sales and reservations.
			 *
			 * Given the event and the occurrence, the result passes through the
			 * mpwem_ticket_capacity filter so an add-on can give one date or time slot a
			 * different seat count. Without them it is the configured capacity, exactly
			 * as every existing caller has always received it. An unlimited ticket type
			 * is never filtered.
			 *
			 * @param array  $ticket_type One row of the mep_event_ticket_type meta.
			 * @param int    $event_id    Optional event post ID.
			 * @param string $date        Optional occurrence ('Y-m-d' or 'Y-m-d H:i').
			 * @return int UNLIMITED_TICKET_QTY for an unlimited ticket type.
			 */
			public static function get_ticket_capacity( $ticket_type, $event_id = 0, $date = '' ) {
				if ( self::is_unlimited_ticket( $ticket_type ) ) {
					return self::UNLIMITED_TICKET_QTY;
				}
				$capacity = is_array( $ticket_type ) && array_key_exists( 'option_qty_t', $ticket_type ) ? (int) $ticket_type['option_qty_t'] : 0;
				if ( $event_id ) {
					$capacity = (int) apply_filters( 'mpwem_ticket_capacity', $capacity, (int) $event_id, is_array( $ticket_type ) ? $ticket_type : [], (string) $date );
				}
				return $capacity;
			}
			/**
			 * Whether Global Quantity caps this event as a whole.
			 *
			 * While it does, its shared total replaces every per-ticket capacity, an
			 * unlimited ticket type included.
			 *
			 * @param int $event_id Event post ID.
			 * @return bool
			 */
			public static function uses_global_quantity( $event_id ) {
				return 'on' === MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
			}
			/**
			 * Whether one ticket type really is sold without a limit on this event.
			 *
			 * @param int   $event_id    Event post ID.
			 * @param array $ticket_type One row of the mep_event_ticket_type meta.
			 * @return bool False while Global Quantity caps the event.
			 */
			public static function is_unlimited_ticket_on_event( $event_id, $ticket_type ) {
				return self::is_unlimited_ticket( $ticket_type ) && ! self::uses_global_quantity( $event_id );
			}
			/**
			 * Whether the event's seat totals have no upper limit.
			 *
			 * True when at least one ticket type is unlimited and Global Quantity is not
			 * capping the event. Totals then hold UNLIMITED_TICKET_QTY, so displays show
			 * "Unlimited" instead of a total or a remaining count. Disabled ticket types
			 * count, as their capacity always has in get_total_ticket().
			 *
			 * @param int $event_id Event post ID.
			 * @return bool
			 */
			public static function has_unlimited_capacity( $event_id ) {
				if ( self::uses_global_quantity( $event_id ) ) {
					return false;
				}
				$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
				if ( is_array( $ticket_types ) ) {
					foreach ( $ticket_types as $ticket_type ) {
						if ( self::is_unlimited_ticket( $ticket_type ) ) {
							return true;
						}
					}
				}
				return false;
			}
			/**
			 * A posted ticket or extra service quantity as a whole number.
			 *
			 * The booking form only offers whole numbers, but the server used to trust the
			 * value: the price path cast it with (int) while the attendee path compared the
			 * raw string, so '0.9' was priced as 0 and still booked one attendee. Only a
			 * non-negative whole number is accepted - digits only, no sign, decimal point or
			 * exponent. An empty value is 0 (an untouched quantity field).
			 *
			 * @param mixed $value Posted value.
			 * @return int|null The quantity, or null when the value is not a whole number.
			 */
			public static function parse_quantity( $value ) {
				if ( is_int( $value ) ) {
					return $value >= 0 ? $value : null;
				}
				if ( is_float( $value ) ) {
					// JSON payloads (native checkout) decode 2 as int but 2.0 as float.
					return ( $value >= 0 && $value < 1000000000 && floor( $value ) === $value ) ? (int) $value : null;
				}
				if ( ! is_string( $value ) ) {
					return null;
				}
				$value = trim( $value );
				if ( '' === $value ) {
					return 0;
				}
				// Nine digits stay far below PHP_INT_MAX on every platform.
				if ( strlen( $value ) > 9 || ! ctype_digit( $value ) ) {
					return null;
				}
				return (int) $value;
			}
			/**
			 * The days an event can be booked on, as Y-m-d, from the list the booking form uses.
			 *
			 * @param int $event_id Event post ID.
			 * @return string[]
			 */
			public static function get_bookable_days( $event_id, $fresh = false ) {
				static $cache = [];
				$event_id = (int) $event_id;
				if ( $fresh || ! isset( $cache[ $event_id ] ) ) {
					$days = [];
					foreach ( (array) self::get_dates( $event_id ) as $entry ) {
						$value = is_array( $entry ) ? ( isset( $entry['time'] ) ? $entry['time'] : ( isset( $entry['date'] ) ? $entry['date'] : '' ) ) : $entry;
						$time  = is_scalar( $value ) && '' !== (string) $value ? strtotime( (string) $value ) : false;
						if ( $time ) {
							$days[] = date( 'Y-m-d', $time );
						}
					}
					$cache[ $event_id ] = array_values( array_unique( $days ) );
				}
				return $cache[ $event_id ];
			}
			/**
			 * A posted booking date in the one spelling seat counts match, or null when the
			 * event does not offer that day.
			 *
			 * Sold seats are counted with a LIKE on the stored date, and attendees are stored
			 * with "T" turned into a space. A date posted as "2026-12-05T10:00" or with other
			 * spelling therefore counted no sold seats while its attendees still counted
			 * against the real date - and a day the event never runs was accepted as well.
			 * The result is "Y-m-d H:i" (or "Y-m-d" without a time), which is what the booking
			 * form posts. An empty value stays empty, as before.
			 *
			 * @param int    $event_id Event post ID.
			 * @param string $date     Posted date.
			 * @param bool   $fresh    Bypass static cache when true.
			 * @return string|null
			 */
			public static function canonical_booking_date( $event_id, $date, $fresh = false ) {
				$date = trim( str_replace( 'T', ' ', is_scalar( $date ) ? (string) $date : '' ) );
				if ( '' === $date ) {
					return '';
				}
				$time = strtotime( $date );
				if ( ! $time ) {
					return null;
				}
				$day = date( 'Y-m-d', $time );
				if ( ! in_array( $day, self::get_bookable_days( $event_id, $fresh ), true ) ) {
					return null;
				}
				if ( ! preg_match( '/\d{1,2}:\d{2}/', $date ) ) {
					return $day;
				}
				// A start time the day does not have would count its seats on its own. Midnight
				// stays allowed: a date-only link resolves to the day's first start later.
				$hm     = date( 'H:i', $time );
				$starts = self::get_start_times_of_day( $event_id, $day, $fresh );
				if ( '00:00' !== $hm && $starts && ! in_array( $hm, $starts, true ) ) {
					return null;
				}
				return $day . ' ' . $hm;
			}
			/**
			 * Start times ("H:i") an event offers on one day: its time slots and occurrences.
			 *
			 * @param int    $event_id Event post ID.
			 * @param string $day      Y-m-d.
			 * @param bool   $fresh    Bypass static cache when true.
			 * @return string[] Empty when the event lists no time for that day.
			 */
			public static function get_start_times_of_day( $event_id, $day, $fresh = false ) {
				static $cache = [];
				$key = (int) $event_id . '|' . $day;
				if ( ! $fresh && isset( $cache[ $key ] ) ) {
					return $cache[ $key ];
				}
				$starts = [];
				$dates  = self::get_dates( $event_id );
				foreach ( (array) $dates as $entry ) {
					$value = is_array( $entry ) && isset( $entry['time'] ) ? $entry['time'] : '';
					$stamp = is_scalar( $value ) && '' !== (string) $value ? strtotime( (string) $value ) : false;
					if ( $stamp && date( 'Y-m-d', $stamp ) === $day ) {
						$starts[] = date( 'H:i', $stamp );
					}
				}
				foreach ( (array) self::get_times( $event_id, $dates, $day ) as $slot ) {
					$value = is_array( $slot ) && isset( $slot['start']['time'] ) ? $slot['start']['time'] : '';
					$value = is_scalar( $value ) ? (string) $value : '';
					$stamp = '' !== $value ? strtotime( preg_match( '/\d{4}-\d{2}-\d{2}/', $value ) ? $value : $day . ' ' . $value ) : false;
					if ( $stamp ) {
						$starts[] = date( 'H:i', $stamp );
					}
				}
				$cache[ $key ] = array_values( array_unique( $starts ) );
				return $cache[ $key ];
			}
			/**
			 * Ticket type names a visitor may book, decoded the same way posted names are.
			 *
			 * The event page leaves out ticket types the organiser switched off and any that
			 * mpwem_ticket_permission withholds (templates/layout/ticket_type.php). Checking
			 * only that a posted name existed let a switched-off type - typically a 0.00 staff
			 * or complimentary ticket - be booked by posting its name. Every booking path
			 * (WooCommerce cart, native checkout) checks posted names against this one list.
			 *
			 * @param int $post_id Event post ID.
			 * @return string[]
			 */
			public static function get_bookable_ticket_names( $post_id ) {
				$names = [];
				foreach ( self::get_bookable_ticket_types( $post_id ) as $ticket_type ) {
					$names[] = self::decode_ticket_name( $ticket_type['option_name_t'] );
				}
				return $names;
			}
			/**
			 * The ticket type rows the event page offers, in configured order: not
			 * switched off and not withheld by mpwem_ticket_permission.
			 *
			 * @param int $post_id Event post ID.
			 * @return array[] Rows of mep_event_ticket_type with a non-empty name.
			 */
			private static function get_bookable_ticket_types( $post_id ) {
				$types        = [];
				$ticket_types = MPWEM_Global_Function::get_post_info( $post_id, 'mep_event_ticket_type', [] );
				if ( ! is_array( $ticket_types ) ) {
					return $types;
				}
				foreach ( $ticket_types as $ticket_type ) {
					if ( ! is_array( $ticket_type ) ) {
						continue;
					}
					$enabled = array_key_exists( 'option_ticket_enable', $ticket_type ) ? $ticket_type['option_ticket_enable'] : 'yes';
					if ( 'yes' !== $enabled || ! apply_filters( 'mpwem_ticket_permission', true, $ticket_type ) ) {
						continue;
					}
					$name = array_key_exists( 'option_name_t', $ticket_type ) ? (string) $ticket_type['option_name_t'] : '';
					if ( self::decode_ticket_name( $name ) ) {
						$ticket_type['option_name_t'] = $name;
						$types[]                      = $ticket_type;
					}
				}
				return $types;
			}
			/**
			 * A ticket type name with URL and HTML encoding undone, for comparing names.
			 *
			 * @param mixed $name Ticket type name.
			 * @return string
			 */
			private static function decode_ticket_name( $name ) {
				return html_entity_decode( urldecode( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			/**
			 * The configured name of the bookable ticket type a posted name refers to, or ''.
			 *
			 * A posted name is matched after URL and HTML decoding, so "Early+Bird" refers to
			 * "Early Bird". Callers must keep the name returned here, never the posted
			 * spelling: the seat count, the cart hold and the attendee records look the
			 * ticket type up by its configured name, and an encoded spelling matched none of
			 * them, so it was booked with no seat limit at all.
			 *
			 * @param int    $post_id     Event post ID.
			 * @param string $ticket_name Ticket name as posted.
			 * @return string Configured option_name_t, or '' when no bookable type matches.
			 */
			public static function get_bookable_ticket_name( $post_id, $ticket_name ) {
				$ticket_name = (string) $ticket_name;
				if ( '' === $ticket_name ) {
					return '';
				}
				$types = self::get_bookable_ticket_types( $post_id );
				// The exact spelling first, so "A+B" and "A B" stay two ticket types.
				foreach ( $types as $ticket_type ) {
					if ( $ticket_type['option_name_t'] === $ticket_name ) {
						return $ticket_type['option_name_t'];
					}
				}
				$wanted = self::decode_ticket_name( $ticket_name );
				foreach ( $types as $ticket_type ) {
					if ( self::decode_ticket_name( $ticket_type['option_name_t'] ) === $wanted ) {
						return $ticket_type['option_name_t'];
					}
				}
				return '';
			}
			/**
			 * A ticket type's Sale Starts or Sale Ends as 'Y-m-d H:i', or '' when it has none.
			 *
			 * The saved value joins the date and time with a space, so a ticket without a
			 * date stores ' '. get_post_info() trims it, but a raw get_post_meta() read
			 * (the booking calendar) passed ' ' to strtotime(), which is "now": a ticket
			 * with no Sale Ends read as already closed on sites ahead of UTC, and one with
			 * no Sale Starts as not yet open on sites behind it. Blank means no limit.
			 *
			 * @param mixed  $ticket_type Ticket type row from mep_event_ticket_type.
			 * @param string $which       'start' or 'end'.
			 * @return string
			 */
			public static function get_ticket_sale_datetime( $ticket_type, $which ) {
				$key   = 'start' === $which ? 'option_sale_start_date_t' : 'option_sale_end_date_t';
				$value = is_array( $ticket_type ) && isset( $ticket_type[ $key ] ) && is_scalar( $ticket_type[ $key ] ) ? trim( (string) $ticket_type[ $key ] ) : '';
				$stamp = '' !== $value ? strtotime( $value ) : false;
				return false !== $stamp ? date( 'Y-m-d H:i', $stamp ) : '';
			}
			/**
			 * Whether a ticket type is on sale right now under its Sale Starts / Sale Ends.
			 *
			 * The same rule the event page applies (templates/layout/ticket_type.php): sale
			 * periods count only while the event's mep_enable_early_bird_status is on - the
			 * Modern editor switches it on whenever a ticket has a sale date - a ticket is
			 * on sale after its Sale Starts and until its Sale Ends, and a blank date sets
			 * no limit.
			 *
			 * @param int   $event_id    Event post ID.
			 * @param mixed $ticket_type Ticket type row from mep_event_ticket_type.
			 * @return string 'open', 'not_started' or 'ended'.
			 */
			public static function get_ticket_sale_state( $event_id, $ticket_type ) {
				if ( 'on' !== get_post_meta( $event_id, 'mep_enable_early_bird_status', true ) ) {
					return 'open';
				}
				if ( ! apply_filters( 'mpwem_early_date', true, $ticket_type, $event_id ) ) {
					return 'not_started';
				}
				$end = self::get_ticket_sale_datetime( $ticket_type, 'end' );
				if ( '' !== $end && strtotime( current_time( 'Y-m-d H:i' ) ) >= strtotime( $end ) ) {
					return 'ended';
				}
				return 'open';
			}
			/**
			 * The configured ticket type a booked ticket name refers to, or null.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param string $ticket_name Ticket name as posted or stored on a cart line.
			 * @return array|null
			 */
			public static function find_ticket_type( $event_id, $ticket_name ) {
				$ticket_name  = (string) $ticket_name;
				$wanted       = self::decode_ticket_name( $ticket_name );
				$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
				$decoded      = null;
				foreach ( is_array( $ticket_types ) ? $ticket_types : [] as $ticket_type ) {
					$name = is_array( $ticket_type ) && isset( $ticket_type['option_name_t'] ) ? (string) $ticket_type['option_name_t'] : '';
					if ( '' === $name ) {
						continue;
					}
					// The exact spelling wins over a decoded one ("A+B" is not "A B").
					if ( $name === $ticket_name ) {
						return $ticket_type;
					}
					if ( is_null( $decoded ) && self::decode_ticket_name( $name ) === $wanted ) {
						$decoded = $ticket_type;
					}
				}
				return $decoded;
			}
			/**
			 * The configured ticket type a cart line, booking row or attendee names, or null.
			 *
			 * Matched first the way the seat count always matched it (apostrophes stripped,
			 * the last row wins when two share a name), so every name that resolved before
			 * resolves to the same row; then after URL and HTML decoding, so an encoded
			 * spelling such as "Early+Bird" still finds "Early Bird" and its seat limit.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param string $ticket_name Ticket name as stored on the cart line or posted.
			 * @return array|null
			 */
			public static function resolve_ticket_type( $event_id, $ticket_name ) {
				$lookup_name  = str_replace( "'", '', (string) $ticket_name );
				$match        = null;
				$ticket_types = get_post_meta( $event_id, 'mep_event_ticket_type', true );
				if ( '' !== $lookup_name && is_array( $ticket_types ) ) {
					foreach ( $ticket_types as $ticket_type ) {
						$name = is_array( $ticket_type ) && isset( $ticket_type['option_name_t'] ) ? str_replace( "'", '', (string) $ticket_type['option_name_t'] ) : '';
						if ( '' !== $name && $name === $lookup_name ) {
							$match = $ticket_type;
						}
					}
				}
				if ( is_null( $match ) && '' !== (string) $ticket_name ) {
					$match = self::find_ticket_type( $event_id, $ticket_name );
				}
				return is_array( $match ) ? $match : null;
			}
			/**
			 * The configured name of the ticket type a name refers to, or the name unchanged
			 * when no ticket type matches. Used to add up rows that spell one type differently.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param string $ticket_name Ticket name as stored on the cart line or posted.
			 * @return string
			 */
			public static function canonical_ticket_name( $event_id, $ticket_name ) {
				$ticket_type = self::resolve_ticket_type( $event_id, $ticket_name );
				return $ticket_type ? (string) $ticket_type['option_name_t'] : (string) $ticket_name;
			}
			/**
			 * Seats a single ticket type still has on a given date.
			 *
			 * A name that matches no configured ticket type has no seats: it used to return
			 * null, which every caller reads as "unlimited", so an encoded spelling of a real
			 * ticket type (posted as "Early+Bird") was sold past its capacity.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param string $ticket_name Ticket type name as stored on the booking.
			 * @param string $event_date  Event date of the booking.
			 * @return int|null Seats left, 0 or less when sold out or the ticket type does not
			 *                  exist, or null when the ticket type has no seat limit (set
			 *                  to unlimited, or no capacity entered) - nothing is blocked.
			 */
			public static function ticket_type_seats_left( $event_id, $ticket_name, $event_date ) {
				$ticket_type = self::resolve_ticket_type( $event_id, $ticket_name );
				if ( is_null( $ticket_type ) ) {
					return 0;
				}
				if ( self::unlimited_tickets_enabled() && isset( $ticket_type['option_qty_t_unlimited'] ) && 'yes' === $ticket_type['option_qty_t_unlimited'] ) {
					return null;
				}
				$capacity = isset( $ticket_type['option_qty_t'] ) ? $ticket_type['option_qty_t'] : '';
				if ( $capacity === '' || is_null( $capacity ) ) {
					return null;
				}
				// Measure against the seat count this date really has, the same number the
				// event page sold from (see get_ticket_capacity()).
				if ( has_filter( 'mpwem_ticket_capacity' ) ) {
					$capacity = (int) apply_filters( 'mpwem_ticket_capacity', (int) $capacity, (int) $event_id, $ticket_type, (string) $event_date );
				}
				$reserved = isset( $ticket_type['option_rsv_t'] ) ? $ticket_type['option_rsv_t'] : 0;
				// Attendees are stored under the configured name (see get_bookable_ticket_name()).
				$sold = (int) mep_ticket_type_sold( $event_id, (string) $ticket_type['option_name_t'], $event_date );

				return (int) $capacity - ( $sold + (int) $reserved );
			}
			/**
			 * Seats the whole event still has on a given date, for Global Quantity events.
			 *
			 * Keeps the existing seat-count filters so the Global Quantity and seat plan
			 * addons continue to decide the number they always have.
			 *
			 * @param int    $event_id   Event post ID.
			 * @param string $event_date Event date of the booking.
			 * @return int|null
			 */
			public static function event_seats_left( $event_id, $event_date ) {
				$total_seat = apply_filters( 'mep_event_total_seat_counts', mep_event_total_seat( $event_id, 'total' ), $event_id );
				$total_resv = apply_filters( 'mep_event_total_resv_seat_count', mep_event_total_seat( $event_id, 'resv' ), $event_id );
				$total_seat = apply_filters( 'mep_event_total_seat_count_checkout', $total_seat, $event_id, $event_date );
				if ( $total_seat === '' || is_null( $total_seat ) ) {
					return null;
				}
				// An empty ticket type counts every attendee on the event for that date.
				$sold = (int) mep_ticket_type_sold( $event_id, '', $event_date );

				return (int) $total_seat - ( $sold + (int) $total_resv );
			}
			/**
			 * The "not enough tickets" message for a ticket type, or for the whole event.
			 *
			 * @param string $ticket_name Ticket type, or '' when the event is capped as a whole.
			 * @param int    $event_id    Event post ID.
			 * @param string $event_date  Event date of the booking.
			 * @param int    $seats_left  Seats still available.
			 * @param int    $requested   Seats asked for.
			 * @return string
			 */
			public static function get_seat_shortage_message( $ticket_name, $event_id, $event_date, $seats_left, $requested ) {
				$event_name = get_the_title( $event_id );
				$event_when = get_mep_datetime( $event_date, 'date-time-text' );
				$seats_left = max( 0, (int) $seats_left );
				$requested  = (int) $requested;
				if ( $ticket_name === '' ) {
					return sprintf(
					/* translators: 1: event name, 2: event date, 3: tickets left, 4: tickets requested. */
						__( 'Sorry, %1$s on %2$s does not have enough tickets left. Only %3$d remaining, but you selected %4$d. Please change the quantity and try again.', 'mage-eventpress' ),
						$event_name,
						$event_when,
						$seats_left,
						$requested
					);
				}
				return sprintf(
				/* translators: 1: ticket type, 2: event name, 3: event date, 4: tickets left, 5: tickets requested. */
					__( 'Sorry, "%1$s" for %2$s on %3$s does not have enough tickets left. Only %4$d remaining, but you selected %5$d. Please change the quantity and try again.', 'mage-eventpress' ),
					$ticket_name,
					$event_name,
					$event_when,
					$seats_left,
					$requested
				);
			}
			/**
			 * Why one booking's ticket quantities cannot be sold, or '' when they can.
			 *
			 * The booking form caps each quantity at the seats left, but only in the
			 * browser. Rows are summed per ticket type and date first, so posting the same
			 * ticket type in several rows cannot get past the limit. Measured the same way as
			 * the checkout seat check (sold attendees plus reserved seats; cart holds are not
			 * counted), so a booking accepted here is never refused later only for that.
			 * Events with the legacy seat plan keep their own inventory.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param array  $ticket_rows Rows with ticket_name, ticket_qty and optional event_date.
			 * @param string $event_date  Date used for rows that carry none.
			 * @return string Reason for the customer, or ''.
			 */
			public static function get_booking_quantity_rejection( $event_id, $ticket_rows, $event_date = '' ) {
				$requested = [];
				$total     = 0;
				foreach ( (array) $ticket_rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$name = isset( $row['ticket_name'] ) ? (string) $row['ticket_name'] : '';
					$qty  = isset( $row['ticket_qty'] ) ? (int) $row['ticket_qty'] : 0;
					if ( '' === $name || $qty < 1 ) {
						continue;
					}
					// Rows spelling one ticket type differently share its seats.
					$name = self::canonical_ticket_name( $event_id, $name );
					$date = isset( $row['event_date'] ) && '' !== (string) $row['event_date'] ? (string) $row['event_date'] : (string) $event_date;
					$key  = $name . '|' . $date;
					if ( ! isset( $requested[ $key ] ) ) {
						$requested[ $key ] = [ 'name' => $name, 'date' => $date, 'qty' => 0 ];
					}
					$requested[ $key ]['qty'] += $qty;
					$total                    += $qty;
				}
				$max = (int) apply_filters( 'mpwem_max_tickets_per_booking', self::MAX_TICKETS_PER_BOOKING, (int) $event_id );
				if ( $max > 0 && $total > $max ) {
					/* translators: %d: most tickets one booking may hold. */
					return sprintf( __( 'You can book at most %d tickets at a time.', 'mage-eventpress' ), $max );
				}
				$seat_plan = get_post_meta( $event_id, 'mepsp_event_seat_plan_info', true );
				if ( is_array( $seat_plan ) && sizeof( $seat_plan ) > 0 ) {
					return '';
				}
				if ( 'on' === get_post_meta( $event_id, 'enable_global_qty', true ) ) {
					// Global Quantity caps the event as a whole, not each ticket type.
					$per_date = [];
					foreach ( $requested as $line ) {
						$per_date[ $line['date'] ] = ( isset( $per_date[ $line['date'] ] ) ? $per_date[ $line['date'] ] : 0 ) + $line['qty'];
					}
					foreach ( $per_date as $date => $qty ) {
						$seats_left = self::event_seats_left( $event_id, $date );
						if ( ! is_null( $seats_left ) && $qty > $seats_left ) {
							return self::get_seat_shortage_message( '', $event_id, $date, $seats_left, $qty );
						}
					}
					return '';
				}
				foreach ( $requested as $line ) {
					$seats_left = self::ticket_type_seats_left( $event_id, $line['name'], $line['date'] );
					if ( ! is_null( $seats_left ) && $line['qty'] > $seats_left ) {
						return self::get_seat_shortage_message( $line['name'], $event_id, $line['date'], $seats_left, $line['qty'] );
					}
				}
				return '';
			}
			public static function get_total_available_seat( $event_id, $date = '' ) {
				$total_sold    = self::get_total_sold( $event_id, $date );
				$total_ticket  = self::get_total_ticket( $event_id, $date );
				$total_reserve = self::get_reserve_ticket( $event_id, $date );
				return $total_ticket - ( $total_sold + $total_reserve );
			}
			public static function get_total_sold( $event_id, $event_date = '' ) {
				$filter_args['post_id']    = $event_id;
				$filter_args['event_date'] = $event_date;
				return MPWEM_Query::attendee_query( $filter_args )->post_count;
			}
			public static function get_total_ticket( $event_id, $date ) {
				$total_ticket = 0;
				$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$total_ticket += self::get_ticket_capacity( $ticket_type, $event_id, $date );
					}
				}
				return max( apply_filters( 'mpwem_event_total_seat_counts', $total_ticket, $event_id, $date ), 0 );
			}
			public static function get_reserve_ticket( $event_id, $date ) {
				$reserve_ticket = 0;
				$ticket_types   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$reserve_ticket += is_array($ticket_type) && array_key_exists( 'option_rsv_t', $ticket_type ) ? (int) $ticket_type['option_rsv_t'] : 0;
					}
				}
				return max( apply_filters( 'mpwem_event_total_resv_seat_count', $reserve_ticket, $event_id, $date ), 0 );
			}
			public static function get_available_ticket( $event_id, $ticket_name, $date, $ticket_type = [] ) {
				$ticket_name_ = html_entity_decode( urldecode( $ticket_name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$available_ticket = 0;
				if ( is_array( $ticket_type ) && count( $ticket_type ) == 0 ) {
					$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
					if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
						foreach ( $ticket_types as $type ) {
							$name = is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ? $ticket_type['option_name_t'] : '';
							$name = html_entity_decode( urldecode( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
							if ( $name == $ticket_name_ ) {
								$ticket_type = $type;
							}
						}
					}
				}
				if ( is_array( $ticket_type ) && count( $ticket_type ) > 0 ) {
					$filter_args['post_id']    = $event_id;
					$filter_args['event_date'] = date('Y-m-d H:i', strtotime($date));
					$filter_args['ea_ticket_type'] = $ticket_name;
					$ticket_qty       = self::get_ticket_capacity( $ticket_type, $event_id, $filter_args['event_date'] );
					$ticket_r_qty     = is_array($ticket_type) && array_key_exists( 'option_rsv_t', $ticket_type ) ? $ticket_type['option_rsv_t'] : 0;
					$total_sold       = MPWEM_Query::attendee_query( $filter_args )->post_count;
		 			$temp_count 	  = mep_temp_attendee_count( $event_id, $ticket_name, $date );
					// echo '<pre>'; print_r(MPWEM_Query::attendee_query( $filter_args ));echo'</pre>';
					$available_ticket = (int) $ticket_qty - ( ($total_sold + $temp_count) + (int) $ticket_r_qty );
				}
				return $available_ticket;
			}
			public static function get_total_available_ex( $event_id, $date = '' ) {
				$total_sold     = 0;
				$total_ticket   = 0;
				$reserve_ticket = 0;
				$ticket_types   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_events_extra_prices', [] );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$name           = is_array($ticket_type) && array_key_exists( 'option_name', $ticket_type ) ? $ticket_type['option_name'] : '';
						$total_sold     += (int) mep_extra_service_sold( $event_id, $name, $date );
						$total_ticket   += is_array($ticket_type) && array_key_exists( 'option_qty', $ticket_type ) ? (int) $ticket_type['option_qty'] : 0;
						$reserve_ticket += is_array($ticket_type) && array_key_exists( 'option_rsv', $ticket_type ) ? (int) $ticket_type['option_rsv'] : 0;
					}
				}
				$total_ticket  = max( apply_filters( 'mpwem_event_total_ex_counts', $total_ticket, $event_id, $date ), 0 );
				$total_reserve = max( apply_filters( 'mpwem_event_total_resv_ex_count', $reserve_ticket, $event_id, $date ), 0 );
				return $total_ticket - ( $total_sold + $total_reserve );
			}
			public static function get_available_ex_service( $event_id, $ticket_name, $date, $ticket_type = [] ) {
				$available_ticket = 0;
				if ( is_array( $ticket_type ) && count( $ticket_type ) == 0 ) {
					$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_events_extra_prices', [] );
					if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
						foreach ( $ticket_types as $type ) {
							$name = is_array($type) && array_key_exists( 'option_name', $type ) ? $type['option_name'] : '';
							if ( $name == $ticket_name ) {
								$ticket_type = $type;
							}
						}
					}
				}
				if ( is_array( $ticket_type ) && count( $ticket_type ) > 0 ) {
					$ticket_qty       = is_array($ticket_type) && array_key_exists( 'option_qty', $ticket_type ) ? $ticket_type['option_qty'] : 0;
					$total_sold       = (int) mep_extra_service_sold( $event_id, $ticket_name, $date );
					$available_ticket = $ticket_qty - $total_sold;
				}
				return $available_ticket;
			}
			//==========================//
			public static function get_ticket_price_by_name( $ticket_name, $post_id, $ticket_types = [] ) {
				$ticket_types = (is_array( $ticket_types ) && count( $ticket_types ) > 0) ? $ticket_types : MPWEM_Global_Function::get_post_info( $post_id, 'mep_event_ticket_type', [] );
				$price        = 0;
				// The exact spelling first: "A B" must not be charged the price of an "A+B"
				// listed before it just because both decode to the same text.
				if ( is_array( $ticket_types ) ) {
					foreach ( $ticket_types as $ticket_type ) {
						if ( is_array( $ticket_type ) && isset( $ticket_type['option_name_t'] ) && '' !== (string) $ticket_name && (string) $ticket_type['option_name_t'] === (string) $ticket_name ) {
							$ticket_types = array( $ticket_type );
							break;
						}
					}
				}
				$ticket_name = html_entity_decode( urldecode( $ticket_name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$ticket_price = is_array($ticket_type) && array_key_exists( 'option_price_t', $ticket_type ) ? $ticket_type['option_price_t'] : 0;
						$name         = is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ? $ticket_type['option_name_t'] : '';
						$name = html_entity_decode( urldecode( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						if ( $ticket_name == $name ) {
							$price = apply_filters( 'mep_ticket_type_price', $ticket_price, $ticket_name, $post_id, $ticket_type );
							break; // Found match, exit loop
						}
					}
				}
				return MPWEM_Global_Function::get_wc_raw_price( $price );
			}
			/** An amount rounded to the shop's decimals, without binary float noise. */
			public static function round_price( $amount ): float {
				$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
				return round( (float) $amount, max( 2, (int) $decimals ) );
			}
			/**
			 * The price one ticket was sold at, read from the order line.
			 *
			 * Checkout keeps the sold tickets on the line item as _event_ticket_info, so this
			 * stays right after the event's price is edited. A ticket moved to another event
			 * or date is still found by its name.
			 *
			 * @param int|WC_Order $order       Order or order id.
			 * @param int          $event_id    Event of the ticket.
			 * @param string       $ticket_type Ticket type name.
			 * @param string       $event_date  Event date of the ticket.
			 * @return float|null Null when the order does not hold one clear price.
			 */
			public static function get_order_ticket_price( $order, $event_id, $ticket_type, $event_date = '' ) {
				if ( ! function_exists( 'wc_get_order' ) || '' === (string) $ticket_type ) {
					return null;
				}
				$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
				if ( ! $order instanceof WC_Order ) {
					return null;
				}
				$plain = static function ( $name ) {
					return trim( html_entity_decode( urldecode( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				};
				$time  = $event_date ? strtotime( (string) $event_date ) : false;
				// Prices by how well the sold ticket matches: name spelling, event, date.
				$found = array();
				foreach ( $order->get_items() as $item ) {
					$rows = $item->get_meta( '_event_ticket_info', true );
					foreach ( is_array( $rows ) ? $rows : array() as $row ) {
						if ( ! is_array( $row ) || ! isset( $row['ticket_name'], $row['ticket_price'] ) || ! is_scalar( $row['ticket_name'] ) || ! is_numeric( $row['ticket_price'] ) || (int) ( $row['ticket_qty'] ?? 1 ) < 1 ) {
							continue;
						}
						$exact = (string) $row['ticket_name'] === (string) $ticket_type;
						if ( ! $exact && $plain( $row['ticket_name'] ) !== $plain( $ticket_type ) ) {
							continue;
						}
						$score = $exact ? 1 : 0;
						if ( (int) $item->get_meta( 'event_id', true ) === (int) $event_id ) {
							$row_time = empty( $row['event_date'] ) ? false : strtotime( (string) $row['event_date'] );
							$score   += false !== $time && $time === $row_time ? 4 : 2;
						}
						$found[ $score ][ (string) (float) $row['ticket_price'] ] = (float) $row['ticket_price'];
					}
				}
				if ( ! $found ) {
					return null;
				}
				$best = $found[ max( array_keys( $found ) ) ];
				return 1 === count( $best ) ? reset( $best ) : null;
			}
			/**
			 * Comparable form of an extra service name.
			 *
			 * Older editor saves stored names HTML-encoded ("6 St&uuml;ck"), but the
			 * booking form prints them through esc_attr(), so the browser posts the
			 * decoded text ("6 Stück"). Comparing the raw strings silently dropped the
			 * service from the cart; decode both sides before comparing.
			 *
			 * @param string $name Stored or posted extra service name.
			 * @return string
			 */
			public static function normalize_ex_service_name( $name ) {
				$name = html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				return trim( str_replace( "'", "", $name ) );
			}
			public static function get_ex_price_by_name( $ticket_name, $post_id, $ticket_types = [] ) {
				$ticket_types = (is_array( $ticket_types ) && count( $ticket_types ) > 0) ? $ticket_types : MPWEM_Global_Function::get_post_info( $post_id, 'mep_events_extra_prices', [] );
				$price        = 0;
				$ticket_name  = explode( '_', $ticket_name )[0];
				$ticket_name  = self::normalize_ex_service_name( $ticket_name );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$name = is_array($ticket_type) && array_key_exists( 'option_name', $ticket_type ) ? $ticket_type['option_name'] : '';
						$name = self::normalize_ex_service_name( $name );
						if ( $ticket_name == $name ) {
							$price = is_array($ticket_type) && array_key_exists( 'option_price', $ticket_type ) ? $ticket_type['option_price'] : 0;
						}
					}
				}
				return MPWEM_Global_Function::get_wc_raw_price( $price );
			}
			public static function get_min_price( $post_id ) {
				$price        = 0;
				$ticket_types = MPWEM_Global_Function::get_post_info( $post_id, 'mep_event_ticket_type', [] );
				if ( is_array( $ticket_types ) && count( $ticket_types ) > 0 ) {
					foreach ( $ticket_types as $ticket_type ) {
						$ticket_price = is_array($ticket_type) && array_key_exists( 'option_price_t', $ticket_type ) ? $ticket_type['option_price_t'] : 0;
						$ticket_name  = is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ? $ticket_type['option_name_t'] : '';
						$ticket_price = apply_filters( 'mep_ticket_type_price', $ticket_price, $ticket_name, $post_id, $ticket_type );
						$price        = $price > 0 ? min( $price, $ticket_price ) : $ticket_price;
					}
				}
				return $price;
			}
			/**
			 * Paid attendee order statuses (normalised, no "wc-" prefix).
			 *
			 * Both WooCommerce and native (custom-payment) checkout write these to each
			 * attendee's `ea_order_status`, so filtering on them is payment-source agnostic.
			 * Mirrors the configured "Seat Reserved Order Status" plus partially-paid.
			 *
			 * @return string[]
			 */
			public static function paid_order_statuses(): array {
				$set = mep_get_option( 'seat_reserved_order_status', 'general_setting_sec', array( 'processing', 'completed' ) );
				$set = is_array( $set ) && ! empty( $set ) ? array_values( $set ) : array( 'processing', 'completed' );
				$set = array_map( static function ( $s ) {
					return strpos( (string) $s, 'wc-' ) === 0 ? substr( $s, 3 ) : $s;
				}, $set );
				if ( class_exists( 'MPWEM_Deposit' ) && ! empty( MPWEM_Deposit::$on_hold_is_default ) ) {
					$set = array_values( array_diff( $set, array( 'on-hold' ) ) );
				}
				$set[] = 'partially-paid';
				$set[] = 'completed'; // native "completed" bookings.
				return array_values( array_unique( array_filter( $set ) ) );
			}
			/**
			 * Canonical registration + revenue totals, counted uniformly from the
			 * mep_events_attendees records that BOTH WooCommerce and native checkout create.
			 *
			 * This is the single source of truth for the "Total Registrations" / "Revenue"
			 * figures shown on the Event Lists, Analytics and Sales Report screens, so every
			 * page reports the same numbers and always includes custom-payment orders.
			 *
			 *  - tickets  = SUM(ea_ticket_qty)          (a booking of 3 tickets counts as 3)
			 *  - revenue  = SUM(ea_ticket_order_amount) (price x qty per line)
			 *  - lines    = number of attendee/booking rows
			 *
			 * @param string $start_date 'Y-m-d H:i:s' or '' for no lower bound.
			 * @param string $end_date   'Y-m-d H:i:s' or '' for no upper bound.
			 * @param int    $event_id   Limit to one event (ea_event_id), 0 = all events.
			 * @return array{tickets:int,revenue:float,lines:int}
			 */
			public static function registration_stats( $start_date = '', $end_date = '', $event_id = 0 ) {
				global $wpdb;
				$statuses     = self::paid_order_statuses();
				$status_place = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

				$joins  = '';
				$where  = array( "p.post_type = 'mep_events_attendees'", "p.post_status = 'publish'" );
				$params = array();

				$joins   .= " INNER JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = 'ea_order_status' ";
				$where[]  = "st.meta_value IN ($status_place)";
				$params   = array_merge( $params, $statuses );

				if ( $event_id ) {
					$joins   .= " INNER JOIN {$wpdb->postmeta} ev ON ev.post_id = p.ID AND ev.meta_key = 'ea_event_id' ";
					$where[]  = 'ev.meta_value = %d';
					$params[] = $event_id;
				}
				if ( $start_date ) {
					$where[]  = 'p.post_date >= %s';
					$params[] = $start_date;
				}
				if ( $end_date ) {
					$where[]  = 'p.post_date <= %s';
					$params[] = $end_date;
				}

				$sql = "SELECT
						COALESCE( SUM( CAST( qty.meta_value AS DECIMAL(20,2) ) ), 0 ) AS tickets,
						COALESCE( SUM( CAST( amt.meta_value AS DECIMAL(20,2) ) ), 0 ) AS revenue,
						COUNT( DISTINCT p.ID ) AS line_count
					FROM {$wpdb->posts} p
					{$joins}
					LEFT JOIN {$wpdb->postmeta} qty ON qty.post_id = p.ID AND qty.meta_key = 'ea_ticket_qty'
					LEFT JOIN {$wpdb->postmeta} amt ON amt.post_id = p.ID AND amt.meta_key = 'ea_ticket_order_amount'
					WHERE " . implode( ' AND ', $where );

				$row = $wpdb->get_row( $wpdb->prepare( $sql, $params ) );

				return array(
					'tickets' => $row ? (int) $row->tickets : 0,
					'revenue' => $row ? (float) $row->revenue : 0.0,
					'lines'   => $row ? (int) $row->line_count : 0,
				);
			}
			//==========================//
			/**
			 * The event's upcoming datetime, saved to event_upcoming_datetime.
			 *
			 * The event lists select and sort on that meta, so whatever this returns decides
			 * whether the event is listed. Only call it with the bookable date list
			 * (get_dates(), the default). To show a date taken from any other list, such as
			 * get_all_dates() in an admin picker, use calculate_upcoming_date_time(), which
			 * does not save.
			 */
			public static function get_upcoming_date_time( $event_id, $all_dates = [], $all_times = [] ) {
				$up_coming_date = self::calculate_upcoming_date_time( $event_id, $all_dates, $all_times );
				// Deduplicate: only write postmeta once per event per request to prevent
				// N write queries when this function is called inside a list-rendering loop.
				static $mep_updated_upcoming = array();
				if ( ! isset( $mep_updated_upcoming[ $event_id ] ) ) {
					update_post_meta( $event_id, 'event_upcoming_datetime', $up_coming_date );
					$mep_updated_upcoming[ $event_id ] = true;
				}
				return $up_coming_date;
			}
			/**
			 * Same value as get_upcoming_date_time(), without saving it.
			 *
			 * Given get_all_dates(), the first date is the event's first date ever, which is
			 * usually past. Saving that made a recurring event with dates still to come drop
			 * out of every event list. That happened whenever an admin opened a screen that
			 * labels events this way, such as the PRO Attendee List picker.
			 *
			 * @param int   $event_id  Event post ID.
			 * @param array $all_dates Date list to take the first date from; get_dates() when empty.
			 * @param array $all_times Time slots for that list; get_times() when empty.
			 * @return string 'Y-m-d H:i', 'Y-m-d' or '' when the list is empty.
			 */
			public static function calculate_upcoming_date_time( $event_id, $all_dates = [], $all_times = [] ) {
				$up_coming_date='';
				$date_type   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$event_expire_on_old   = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
				$event_expire_on       = $event_expire_on_old == 'event_end_datetime' ? 'event_expire_datetime' : $event_expire_on_old;				
				$all_dates = (is_array( $all_dates ) && count( $all_dates ) > 0) ? $all_dates : self::get_dates( $event_id );
				if ( is_array( $all_dates ) && count( $all_dates ) > 0 ) {
					$all_times = $all_times && is_array( $all_times ) && count( $all_times ) ? $all_times : MPWEM_Functions::get_times( $event_id, $all_dates );
					if ( $date_type == 'no' || $date_type == 'yes' ) {
						$_first_date = current( $all_dates );
						$date = date( 'Y-m-d', strtotime( is_array( $_first_date ) && isset( $_first_date['time'] ) ? $_first_date['time'] : '' ) );
					} else {
						$date = date( 'Y-m-d', strtotime( (string) current( $all_dates ) ) );
					}
					$start_time = '';
					if ( is_array( $all_times ) && count( $all_times ) > 0 ) {
						$all_times  = current( $all_times );
						$start_time = is_array($all_times) && array_key_exists( 'start', $all_times ) ? $all_times['start']['time'] : '';
					}
					$date_time = $date . ' ' . $start_time;
					$up_coming_date= MPWEM_Global_Function::check_time_exit_date( $date_time ) ? date( 'Y-m-d H:i', strtotime( $date_time ) ) : date( 'Y-m-d', strtotime( $date_time ) );
				}
				 // $event_expire_on is already normalized above to either 'event_start_datetime'
				 // or 'event_expire_datetime' — the latter holds the true final expiry (last
				 // recurring/multi-date occurrence), unlike 'event_end_datetime' which is only
				 // the first occurrence's end. Using a hardcoded 'event_end_datetime' here made
				 // "Event End Time" mode show the wrong (too-early) expiry for such events.
				 $event_expire_on_date = $event_expire_on;
				 $up_coming_date = $date_type == 'no' ? get_post_meta( $event_id, $event_expire_on_date, true ) : $up_coming_date;
				 return $up_coming_date;
			}
			/**
			 * Pass a repeated event's day list through mpwem_repeated_event_dates.
			 *
			 * Receives the 'Y-m-d' days left after off days, off dates and special dates
			 * were applied, before sorting and the expiry check, so a day an add-on opens
			 * is sorted, de-duplicated and expired exactly like any other.
			 *
			 * @param string[] $dates    Candidate days.
			 * @param int      $event_id Event post ID.
			 * @param string   $context  'bookable', 'all' or 'calendar'.
			 * @return string[]
			 */
			public static function filter_repeated_dates( $dates, $event_id, $context ) {
				if ( ! has_filter( 'mpwem_repeated_event_dates' ) ) {
					return $dates;
				}
				$filtered = apply_filters( 'mpwem_repeated_event_dates', $dates, (int) $event_id, (string) $context );
				return is_array( $filtered ) ? array_values( array_filter( $filtered, 'is_string' ) ) : $dates;
			}
			/**
			 * Pass a single or particular event's date rows through mpwem_event_date_rows.
			 *
			 * Each row is [ 'time' => start, 'end' => end ] as get_dates() builds it. The
			 * result is re-indexed, because callers read the first row with current().
			 *
			 * @param array  $rows     Date rows.
			 * @param int    $event_id Event post ID.
			 * @param string $context  'bookable', 'all' or 'calendar'.
			 * @return array
			 */
			public static function filter_date_rows( $rows, $event_id, $context ) {
				if ( ! has_filter( 'mpwem_event_date_rows' ) ) {
					return $rows;
				}
				$filtered = apply_filters( 'mpwem_event_date_rows', $rows, (int) $event_id, (string) $context );
				return is_array( $filtered ) ? array_values( $filtered ) : $rows;
			}
			/**
			 * Pass a repeated event's time slots for one day through mpwem_repeated_event_times.
			 *
			 * For the 'bookable' context the expiry check is repeated on the result, so a
			 * slot an add-on adds is held to the same booking cut-off (buffer time
			 * included) as the configured ones. Slots that survived the check before the
			 * filter survive it again.
			 *
			 * The day's slots come back in start-time order, whatever order they were
			 * entered in the admin or added by an add-on.
			 *
			 * @param array  $times    Slots as [ 'start' => [ 'label', 'time' ], 'end' => ... ].
			 * @param int    $event_id Event post ID.
			 * @param string $date     Day ('Y-m-d').
			 * @param string $context  'bookable' or 'all'.
			 * @return array
			 */
			private static function filter_repeated_times( $times, $event_id, $date, $context ) {
				if ( ! has_filter( 'mpwem_repeated_event_times' ) ) {
					return self::sort_times_by_start( $times, $date );
				}
				$filtered = apply_filters( 'mpwem_repeated_event_times', $times, (int) $event_id, (string) $date, (string) $context );
				if ( ! is_array( $filtered ) ) {
					return self::sort_times_by_start( $times, $date );
				}
				if ( 'bookable' === $context ) {
					$buffer_time = MPWEM_Global_Function::get_post_info( $event_id, 'mep_buffer_time', 0 ) * 60;
					$now         = strtotime( current_time( 'Y-m-d H:i:s' ) );
					foreach ( $filtered as $key => $time ) {
						$start = is_array( $time ) && isset( $time['start']['time'] ) ? (string) $time['start']['time'] : '';
						if ( '' !== $start && strtotime( $date . ' ' . $start ) - $buffer_time <= $now ) {
							unset( $filtered[ $key ] );
						}
					}
				}
				return self::sort_times_by_start( $filtered, $date );
			}
			/**
			 * Order one day's time slots by start time, earliest first.
			 *
			 * Slots are saved in the order they were typed in the admin, so a 6 pm slot
			 * entered before a 2 pm one used to be listed (and pre-selected) first. The
			 * sort is stable: slots with the same start, or with no readable start, keep
			 * their saved order, and unreadable ones go last.
			 *
			 * @param array  $times Slots as [ 'start' => [ 'label', 'time' ], 'end' => ... ].
			 * @param string $date  Day ('Y-m-d').
			 * @return array Re-indexed list.
			 */
			private static function sort_times_by_start( $times, $date ) {
				if ( ! is_array( $times ) ) {
					return $times;
				}
				$times = array_values( $times );
				if ( count( $times ) < 2 ) {
					return $times;
				}
				$keys = [];
				foreach ( $times as $index => $time ) {
					$start          = is_array( $time ) && isset( $time['start']['time'] ) ? trim( (string) $time['start']['time'] ) : '';
					$ts             = '' !== $start ? strtotime( $date . ' ' . $start ) : false;
					$keys[ $index ] = false === $ts ? PHP_INT_MAX : $ts;
				}
				$order = array_keys( $times );
				usort( $order, static function ( $a, $b ) use ( $keys ) {
					return $keys[ $a ] <=> $keys[ $b ] ?: $a <=> $b;
				} );
				$sorted = [];
				foreach ( $order as $index ) {
					$sorted[] = $times[ $index ];
				}
				return $sorted;
			}
			public static function get_all_dates( $event_id ) {
				$all_dates = [];
				$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				if ( $date_type == 'no' || $date_type == 'yes' ) {
					$start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
					$start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
					$start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
					$end_date        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_date' );
					$end_time        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_time' );
					$end_date_time   = $end_time ? $end_date . ' ' . $end_time : $end_date;
					$count           = 0;
					if ( $start_date_time && $end_date_time ) {
						$all_dates[ $count ]['time'] = $start_date_time;
						$all_dates[ $count ]['end']  = $end_date_time;
					}
					if($date_type=='yes' || $date_type=='no') {
						// Process additional dates for both 'yes' (recurring) and 'no' (single event with multiple dates)
						$more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
						if ( is_array( $more_dates ) && count( $more_dates ) > 0 ) {
							foreach ( $more_dates as $more_date ) {
								$more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
								$more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
								$more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
								$more_end_date        = is_array($more_date) && array_key_exists( 'event_more_end_date', $more_date ) ? $more_date['event_more_end_date'] : '';
								$more_end_time        = is_array($more_date) && array_key_exists( 'event_more_end_time', $more_date ) ? $more_date['event_more_end_time'] : '';
								$more_end_date_time   = $more_end_time ? $more_end_date . ' ' . $more_end_time : $more_end_date;
								if ( $more_start_date_time && $more_end_date_time ) {
									$count ++;
									$all_dates[ $count ]['time'] = $more_start_date_time;
									$all_dates[ $count ]['end']  = $more_end_date_time;
								}
							}
						}
					}
					if ( count( $all_dates ) >1) {
						usort( $all_dates, "MPWEM_Global_Function::sort_date_array" );
					}
					$all_dates = self::filter_date_rows( $all_dates, $event_id, 'all' );
				} else {
					$start_date = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
					$end_date   = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_date' );
					if ( strtotime( $end_date ) < strtotime( $start_date ) ) {
						$end_date = '';
					}
					$repeated_after = MPWEM_Global_Function::get_post_info( $event_id, 'mep_repeated_periods', 1 );
					if ( $start_date && $end_date ) {
						$dates         = MPWEM_Global_Function::date_separate_period( $start_date, $end_date, $repeated_after );
						$all_off_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_off_dates', [] );
						$off_dates     = [];
						foreach ( $all_off_dates as $off_date ) {
							$off_dates[] = date( 'Y-m-d', strtotime( is_array( $off_date ) ? current( $off_date ) : $off_date ) );
						}
						$all_off_days = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_offdays', [] );
						foreach ( $dates as $date ) {
							$date = $date->format( 'Y-m-d' );
							$day  = strtolower( date( 'D', strtotime( $date ) ) );
							if ( ! in_array( $date, $off_dates ) && ! in_array( $day, $all_off_days ) ) {
								$all_dates[] = $date;
							}
						}
					}
					$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
					if ( is_array( $special_dates ) && count( $special_dates ) > 0 ) {
						foreach ( $special_dates as $special_date ) {
							$start_date = is_array($special_date) && array_key_exists( 'start_date', $special_date ) ? $special_date['start_date'] : '';
							if ( $start_date ) {
								$all_dates[] = $start_date;
							}
						}
					}
					$all_dates = self::filter_repeated_dates( $all_dates, $event_id, 'all' );
					usort( $all_dates, "MPWEM_Global_Function::sort_date" );
					$all_date  = array_unique( $all_dates );
					$all_dates = [];
					foreach ( $all_date as $date ) {
						if ( $date ) {
							$all_dates[] = $date;
						}
					}
				}
				return $all_dates;
			}
			public static function get_all_times( $event_id, $date ) {
				$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$times     = [];
				if ( $date_type == 'everyday' && $date ) {
					$count         = 0;
					$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
					if ( is_array( $special_dates ) && count( $special_dates ) > 0 ) {
						foreach ( $special_dates as $special_date ) {
							$start_date = is_array($special_date) && array_key_exists( 'start_date', $special_date ) ? $special_date['start_date'] : '';
							if ( strtotime( $start_date ) == strtotime( $date ) ) {
								$end_date = is_array($special_date) && array_key_exists( 'end_date', $special_date ) ? $special_date['end_date'] : '';
								if ( $start_date && $end_date && strtotime( $date ) >= strtotime( $start_date ) && strtotime( $date ) <= strtotime( $end_date ) ) {
									$start_times = is_array($special_date) && array_key_exists( 'time', $special_date ) ? $special_date['time'] : [];
									if ( is_array( $start_times ) && count( $start_times ) > 0 ) {
										foreach ( $start_times as $start_time ) {
											$times[ $count ]['start']['label'] = is_array($start_time) && array_key_exists( 'mep_ticket_time_name', $start_time ) ? $start_time['mep_ticket_time_name'] : '';
											$times[ $count ]['start']['time']  = is_array($start_time) && array_key_exists( 'mep_ticket_time', $start_time ) ? $start_time['mep_ticket_time'] : '';
											$count ++;
										}
									}
								}
							}
						}
					}
					$disable_time = MPWEM_Global_Function::get_post_info( $event_id, 'mep_disable_ticket_time', 'no' );
					if ( is_array( $times ) && count( $times ) == 0 ) {
						if ( $disable_time == 'yes' ) {
							$global_times = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_times_global', [] );
							$day_key      = strtolower( date( 'D', strtotime( $date ) ) );
							$day_times    = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_times_' . $day_key, [] );
							$time_lists   = (is_array( $day_times ) && count( $day_times ) > 0) ? $day_times : $global_times;
							if ( is_array( $time_lists ) && count( $time_lists ) > 0 ) {
								foreach ( $time_lists as $time_list ) {
									$times[ $count ]['start']['label'] = is_array($time_list) && array_key_exists( 'mep_ticket_time_name', $time_list ) ? $time_list['mep_ticket_time_name'] : '';
									$times[ $count ]['start']['time']  = is_array($time_list) && array_key_exists( 'mep_ticket_time', $time_list ) ? $time_list['mep_ticket_time'] : '';
									$count ++;
								}
							}
						}
					}
					if ( is_array( $times ) && count( $times ) == 0 ) {
						$start_time = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
						$end_time   = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_time' );
						if ( $start_time ) {
							$times[0]['start']['label'] = '';
							$times[0]['start']['time']  = date( 'H:i', strtotime( $start_time ) );
						}
						if ( $end_time ) {
							$times[0]['end']['label'] = '';
							$times[0]['end']['time']  = date( 'H:i', strtotime( $end_time ) );
						}
					}
					$times = self::filter_repeated_times( $times, $event_id, date( 'Y-m-d', strtotime( $date ) ), 'all' );
				}
				return $times;
			}
			public static function get_dates( $event_id ) {
				$all_dates   = [];
				$date_type   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$buffer_time = MPWEM_Global_Function::get_post_info( $event_id, 'mep_buffer_time', 0 ) * 60;
				$now         = strtotime( current_time( 'Y-m-d H:i:s' ) );
				$expire_on   = MPWEM_Global_Function::get_settings( 'general_setting_sec', 'mep_event_expire_on_datetimes', 'event_start_datetime' );
				if ( $date_type == 'no' || $date_type == 'yes' ) {
					$start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
					$start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
					$start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
					$end_date        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_date' );
					$end_time        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_time' );
					$end_date_time   = $end_time ? $end_date . ' ' . $end_time : $end_date;
					$count           = 0;
					$expire_check    = $expire_on == 'event_start_datetime' ? $start_date_time : $end_date_time;
					$expire_check    = date( 'Y-m-d H:i', strtotime( $expire_check ) - $buffer_time );
					if($date_type=='no'){
						if($expire_on =='event_start_datetime'){
							if ( $start_date_time && $end_date_time && strtotime( $expire_check ) > $now ) {
								$all_dates[ $count ]['time'] = $start_date_time;
								$all_dates[ $count ]['end']  = $end_date_time;
							}
						}else{
							$more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
							if(is_array($more_dates) && count($more_dates) > 0){
								$latest_end_ts = 0;
								$more_end_date_time = '';
								foreach ( $more_dates as $more_row ) {
									if ( ! is_array( $more_row ) ) {
										continue;
									}
									$row_end_date = array_key_exists( 'event_more_end_date', $more_row ) ? $more_row['event_more_end_date'] : '';
									$row_end_time = array_key_exists( 'event_more_end_time', $more_row ) ? $more_row['event_more_end_time'] : '';
									$row_end_dt   = $row_end_time ? $row_end_date . ' ' . $row_end_time : $row_end_date;
									$row_end_ts   = $row_end_dt ? strtotime( $row_end_dt ) : false;
									if ( $row_end_ts && $row_end_ts > $latest_end_ts ) {
										$latest_end_ts      = $row_end_ts;
										$more_end_date_time = $row_end_dt;
									}
								}
								if ( $start_date_time && $more_end_date_time && $latest_end_ts > $now ) {
									$all_dates[ $count ]['time'] = $start_date_time;
									$all_dates[ $count ]['end']  = $more_end_date_time;
									// 'end' spans to the last date (whole-course summary); keep this row's own end
									// so per-date views (date list, time slot) don't show it as a multi-day range.
									$all_dates[ $count ]['occurrence_end'] = $end_date_time;
								}
							}else{
								if ( $start_date_time && $end_date_time && strtotime( $expire_check ) > $now ) {
									$all_dates[ $count ]['time'] = $start_date_time;
									$all_dates[ $count ]['end']  = $end_date_time;
								}
							}
						}
					}else {
						if ( $start_date_time && $end_date_time && strtotime( $expire_check ) > $now ) {
							$all_dates[ $count ]['time'] = $start_date_time;
							$all_dates[ $count ]['end']  = $end_date_time;
						}
					}
					if($date_type=='yes' || $date_type=='no') {
						$more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
						if ( is_array( $more_dates ) && count( $more_dates ) > 0 ) {
							foreach ( $more_dates as $more_date ) {
								$more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
								$more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
								$more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
								$more_end_date        = is_array($more_date) && array_key_exists( 'event_more_end_date', $more_date ) ? $more_date['event_more_end_date'] : '';
								$more_end_time        = is_array($more_date) && array_key_exists( 'event_more_end_time', $more_date ) ? $more_date['event_more_end_time'] : '';
								$more_end_date_time   = $more_end_time ? $more_end_date . ' ' . $more_end_time : $more_end_date;
								$expire_check         = $expire_on == 'event_start_datetime' ? $more_start_date_time : $more_end_date_time;
								$expire_check         = date( 'Y-m-d H:i', strtotime( $expire_check ) - $buffer_time );
								if ( $more_start_date_time && $more_end_date_time && strtotime( $expire_check ) > $now ) {
									$count ++;
									$all_dates[ $count ]['time'] = $more_start_date_time;
									$all_dates[ $count ]['end']  = $more_end_date_time;
								}
							}
						}
						if ( count( $all_dates ) >1 ) {
							usort( $all_dates, "MPWEM_Global_Function::sort_date_array" );
						}
					}
					$all_dates = self::filter_date_rows( $all_dates, $event_id, 'bookable' );
				} else {
					$start_date = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
					$end_date   = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_date' );
					if ( strtotime( $end_date ) < strtotime( $start_date ) ) {
						$end_date = '';
					}
					$repeated_after = MPWEM_Global_Function::get_post_info( $event_id, 'mep_repeated_periods', 1 );
					if ( $start_date && $end_date ) {
						$dates         = MPWEM_Global_Function::date_separate_period( $start_date, $end_date, $repeated_after );
						$all_off_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_off_dates', [] );
						$off_dates     = [];
						foreach ( $all_off_dates as $off_date ) {
							$off_dates[] = date( 'Y-m-d', strtotime( is_array( $off_date ) ? current( $off_date ) : $off_date ) );
						}
						$all_off_days = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_offdays', [] );
						foreach ( $dates as $date ) {
							$date = $date->format( 'Y-m-d' );
							$day  = strtolower( date( 'D', strtotime( $date ) ) );
							if ( ! in_array( $date, $off_dates ) && ! in_array( $day, $all_off_days ) ) {
								$all_dates[] = $date;
							}
						}
					}
					$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
					if ( is_array( $special_dates ) && count( $special_dates ) > 0 ) {
						foreach ( $special_dates as $special_date ) {
							$start_date = is_array($special_date) && array_key_exists( 'start_date', $special_date ) ? $special_date['start_date'] : '';
							if ( $start_date && strtotime( $now ) <= strtotime( $start_date ) ) {
								$all_dates[] = $start_date;
							}
						}
					}
					$all_dates = self::filter_repeated_dates( $all_dates, $event_id, 'bookable' );
					usort( $all_dates, "MPWEM_Global_Function::sort_date" );
					$all_date  = array_unique( $all_dates );
					$all_dates = [];
					$now       = strtotime( current_time( 'Y-m-d H:i:s' ) );
					foreach ( $all_date as $date ) {
						$all_times = MPWEM_Functions::get_times( $event_id, $all_date, $date );
						if ( is_array( $all_times ) && count( $all_times ) > 0 ) {
							foreach ( $all_times as $time ) {
								$time_value   = is_array( $time ) && array_key_exists( 'start', $time ) ? $time['start'] : '';
								$time_value   = is_array( $time_value ) && array_key_exists( 'time', $time_value ) ? $time_value['time'] : '';
								$main_date    = $date . ' ' . $time_value;
								$expire_check = date( 'Y-m-d H:i', strtotime( $main_date ) - $buffer_time );
								if ( strtotime( $expire_check ) > $now ) {
									$all_dates[] = $date;
								}
							}
						} else {
							$expire_check = date( 'Y-m-d H:i', strtotime( $date ) - $buffer_time );
							if ( strtotime( $expire_check ) > $now ) {
								$all_dates[] = $date;
							}
						}
					}
					$all_dates  = array_unique( $all_dates );
					// echo '<pre>'; print_r($all_dates); echo '</pre>';

				}
				return $all_dates;
			}
			public static function get_times( $event_id, $all_dates = [], $date = '' ) {
				if ( is_array( $date ) ) {
					$date = isset( $date['time'] ) ? $date['time'] : current( $date );
				}
				$all_dates = (is_array( $all_dates ) && count( $all_dates ) > 0) ? $all_dates : self::get_dates( $event_id );
				$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$times     = [];

				if ( is_array( $all_dates ) && count( $all_dates ) > 0 ) {
					if ( $date_type == 'no' || $date_type == 'yes' ) {
						$date = $date ? date( 'Y-m-d', strtotime( $date ) ) : date( 'Y-m-d', strtotime( current( $all_dates )['time'] ) );
						foreach ( $all_dates as $dates ) {
							$current_date = date( 'Y-m-d', strtotime( $dates['time'] ) );
							if ( strtotime( $current_date ) == strtotime( $date ) ) {
								$times[] = array(
									'start' => array(
										'label' => '',
										'time'  => date( 'H:i', strtotime( $dates['time'] ) ),
									),
									'end'   => array(
										'label' => '',
										'time'  => date( 'H:i', strtotime( array_key_exists( 'occurrence_end', $dates ) ? $dates['occurrence_end'] : $dates['end'] ) ),
									),
								);
							}
						}
					} else {
						$count       = 0;
						$date        = $date ?date( 'Y-m-d', strtotime( $date ) ): date( 'Y-m-d', strtotime( current( $all_dates ) ) );
						$buffer_time = MPWEM_Global_Function::get_post_info( $event_id, 'mep_buffer_time', 0 ) * 60;
						$now         = strtotime( current_time( 'Y-m-d H:i:s' ) );
						if ( in_array( $date, $all_dates ) ) {
							$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
							if ( is_array( $special_dates ) && count( $special_dates ) > 0 ) {
								foreach ( $special_dates as $special_date ) {
									$start_date = is_array($special_date) && array_key_exists( 'start_date', $special_date ) ? $special_date['start_date'] : '';
									$end_date   = is_array($special_date) && array_key_exists( 'end_date', $special_date ) ? $special_date['end_date'] : '';
									if ( $start_date && $end_date && strtotime( $date ) >= strtotime( $start_date ) && strtotime( $date ) <= strtotime( $end_date ) ) {
										$start_times = is_array($special_date) && array_key_exists( 'time', $special_date ) ? $special_date['time'] : [];
										if ( is_array( $start_times ) && count( $start_times ) > 0 ) {
											foreach ( $start_times as $start_time ) {
												$time = is_array($start_time) && array_key_exists( 'mep_ticket_time', $start_time ) ? $start_time['mep_ticket_time'] : '';;
												$full_date    = $date . ' ' . $time;
												$expire_check = date( 'Y-m-d H:i', strtotime( $full_date ) - $buffer_time );
												if ( strtotime( $expire_check ) > $now ) {
													$times[ $count ]['start']['label'] = is_array($start_time) && array_key_exists( 'mep_ticket_time_name', $start_time ) ? $start_time['mep_ticket_time_name'] : '';
													$times[ $count ]['start']['time']  = $time;
													$count ++;
												}
											}
										}
									}
								}
							}
							$disable_time = MPWEM_Global_Function::get_post_info( $event_id, 'mep_disable_ticket_time', 'no' );
							if ( is_array( $times ) && count( $times ) == 0 ) {
								if ( $disable_time == 'yes' ) {
									$global_times = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_times_global', [] );
									$day_key      = strtolower( date( 'D', strtotime( $date ) ) );
									$day_times    = MPWEM_Global_Function::get_post_info( $event_id, 'mep_ticket_times_' . $day_key, [] );
									$time_lists   = (is_array( $day_times ) && count( $day_times ) > 0) ? $day_times : $global_times;
									if ( is_array( $time_lists ) && count( $time_lists ) > 0 ) {
										foreach ( $time_lists as $time_list ) {
											$time = is_array($time_list) && array_key_exists( 'mep_ticket_time', $time_list ) ? $time_list['mep_ticket_time'] : '';
											$full_date    = $date . ' ' . $time;
											$expire_check = date( 'Y-m-d H:i', strtotime( $full_date ) - $buffer_time );
											if ( strtotime( $expire_check ) > $now ) {
												$times[ $count ]['start']['label'] = is_array($time_list) && array_key_exists( 'mep_ticket_time_name', $time_list ) ? $time_list['mep_ticket_time_name'] : '';
												$times[ $count ]['start']['time']  = $time;
												$count ++;
											}
										}
									}
								}
							}
							if ( is_array( $times ) && count( $times ) == 0 ) {
								$start_time   = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
								$end_time     = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_time' );
								$full_date    = $date . ' ' . $start_time;
								$expire_check = date( 'Y-m-d H:i', strtotime( $full_date ) - $buffer_time );
								if ( strtotime( $expire_check ) > $now ) {
									if ( $start_time ) {
										$times[0]['start']['label'] = '';
										$times[0]['start']['time']  = date( 'H:i', strtotime( $start_time ) );
									}
									if ( $end_time ) {
										$times[0]['end']['label'] ='';
										$times[0]['end']['time']  = date( 'H:i', strtotime( $end_time ) );
									}
								}
							}
							$times = self::filter_repeated_times( $times, $event_id, $date, 'bookable' );
						}
					}
				}
				return $times;
			}
			/**
			 * End date-time of the occurrence that starts at $start.
			 *
			 * Single and particular-date events read the get_dates() row that starts at $start
			 * (its own 'occurrence_end' first, so a multi-date course summary does not leak in).
			 * Repeated events read the get_times() slot that starts at $start; a slot that ends
			 * before it starts runs past midnight and ends the next day.
			 *
			 * @param int    $event_id  Event ID.
			 * @param string $start     Occurrence start ('Y-m-d H:i').
			 * @param array  $all_dates Optional get_dates() result, to save a lookup.
			 * @return string End as 'Y-m-d H:i', or '' when the occurrence has no end time.
			 */
			public static function get_occurrence_end( $event_id, $start, $all_dates = [] ): string {
				$start_ts = $start ? strtotime( $start ) : false;
				if ( ! $start_ts ) {
					return '';
				}
				$all_dates = ( is_array( $all_dates ) && count( $all_dates ) > 0 ) ? $all_dates : self::get_dates( $event_id );
				$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$repeated  = ! ( $date_type == 'no' || $date_type == 'yes' );
				$end       = '';
				if ( ! $repeated ) {
					foreach ( (array) $all_dates as $row ) {
						if ( is_array( $row ) && ! empty( $row['time'] ) && strtotime( $row['time'] ) === $start_ts ) {
							$end = ! empty( $row['occurrence_end'] ) ? $row['occurrence_end'] : ( $row['end'] ?? '' );
							break;
						}
					}
					if ( ! $end ) {
						// Past or expired occurrence: get_dates() no longer lists it.
						$event_start = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_datetime' );
						if ( $event_start && strtotime( $event_start ) === $start_ts ) {
							$end = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_datetime' );
						}
					}
				} else {
					$start_hm = gmdate( 'H:i', $start_ts );
					foreach ( self::get_times( $event_id, $all_dates, $start ) as $time ) {
						$slot_start = is_array( $time ) && ! empty( $time['start']['time'] ) ? $time['start']['time'] : '';
						$slot_end   = is_array( $time ) && ! empty( $time['end']['time'] ) ? $time['end']['time'] : '';
						if ( $slot_start && $slot_end && gmdate( 'H:i', strtotime( $slot_start ) ) === $start_hm ) {
							$end = gmdate( 'Y-m-d', $start_ts ) . ' ' . $slot_end;
							break;
						}
					}
				}
				// A date-only end means no end time was saved.
				$end_ts = is_string( $end ) && false !== strpos( $end, ':' ) ? strtotime( $end ) : false;
				if ( ! $end_ts || $end_ts === $start_ts ) {
					return '';
				}
				if ( $end_ts < $start_ts ) {
					if ( ! $repeated ) {
						return '';
					}
					$end_ts = strtotime( '+1 day', $end_ts );
				}
				return gmdate( 'Y-m-d H:i', $end_ts );
			}
			/**
			 * The occurrence an "Add to Calendar" button saves, with its own end.
			 *
			 * For a Single Event the upcoming date is the expiry, which is the last session's
			 * end when Event Expiry Time is the end time. Calendars then got an entry at the
			 * end of the course. For single and particular events the upcoming date is
			 * therefore only used when it is one of the date rows (a date picked with ?date=);
			 * otherwise the next date row is used. The end is that row's own end, not the
			 * whole-course span get_dates() keeps in a Single Event's first row.
			 *
			 * @param int    $event_id      Event ID.
			 * @param array  $all_dates     Optional get_dates() result, to save a lookup.
			 * @param string $upcoming_date The upcoming or requested date the page shows.
			 * @return array{start: string, end: string} 'Y-m-d H:i' in site time; '' when unknown.
			 */
			public static function get_calendar_occurrence( $event_id, $all_dates = [], $upcoming_date = '' ): array {
				$all_dates = ( is_array( $all_dates ) && count( $all_dates ) > 0 ) ? $all_dates : self::get_dates( $event_id );
				$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$start     = (string) $upcoming_date;
				if ( $date_type == 'no' || $date_type == 'yes' ) {
					$start    = '';
					$wanted   = $upcoming_date ? strtotime( $upcoming_date ) : false;
					foreach ( (array) $all_dates as $row ) {
						$row_start = is_array( $row ) && ! empty( $row['time'] ) ? (string) $row['time'] : '';
						if ( '' === $row_start ) {
							continue;
						}
						if ( '' === $start ) {
							$start = $row_start;
						}
						if ( $wanted && strtotime( $row_start ) === $wanted ) {
							$start = $row_start;
							break;
						}
					}
				} elseif ( '' === $start ) {
					// Callers such as the Elementor widget pass no date: take the next one.
					$start = (string) self::calculate_upcoming_date_time( $event_id, $all_dates );
				}
				$start = mep_calendar_occurrence_start( $event_id, $start );
				if ( '' === $start ) {
					return [ 'start' => '', 'end' => '' ];
				}
				$end = self::get_occurrence_end( $event_id, $start, $all_dates );
				return [ 'start' => $start, 'end' => $end ?: mep_get_event_occurrence_end( $event_id, $start ) ];
			}
			/**
			 * Every occurrence an "Add to Calendar" button should save.
			 *
			 * A Single Event with "Add More Date" rows is one booking for all of its sessions
			 * (a weekend course, a 5-week class), so every listed session is returned, each
			 * with its own end. Particular-date and repeated events sell each date on its own,
			 * so they keep the one occurrence get_calendar_occurrence() picks.
			 *
			 * @param int    $event_id      Event ID.
			 * @param array  $all_dates     Optional get_dates() result, to save a lookup.
			 * @param string $upcoming_date The upcoming or requested date the page shows.
			 * @return array<int, array{start: string, end: string}> In date order; empty when there is no usable date.
			 */
			public static function get_calendar_occurrences( $event_id, $all_dates = [], $upcoming_date = '' ): array {
				$all_dates = ( is_array( $all_dates ) && count( $all_dates ) > 0 ) ? $all_dates : self::get_dates( $event_id );
				$sessions  = [];
				if ( 'no' === MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' ) ) {
					foreach ( (array) $all_dates as $row ) {
						$start = is_array( $row ) && ! empty( $row['time'] ) ? mep_calendar_occurrence_start( $event_id, $row['time'] ) : '';
						if ( '' !== $start && ! isset( $sessions[ $start ] ) ) {
							$end                = self::get_occurrence_end( $event_id, $start, $all_dates );
							$sessions[ $start ] = [ 'start' => $start, 'end' => $end ?: mep_get_event_occurrence_end( $event_id, $start ) ];
						}
					}
				}
				if ( count( $sessions ) > 1 ) {
					ksort( $sessions );
					return array_values( $sessions );
				}
				$occurrence = self::get_calendar_occurrence( $event_id, $all_dates, $upcoming_date );
				return $occurrence['start'] ? [ $occurrence ] : [];
			}
			/**
			 * Turn a midnight occurrence into the show it really names.
			 *
			 * A date-only value ('Y-m-d') or a 'Y-m-d 00:00' value names the day but not the
			 * show. Booked as-is it prints "12:00 AM" on the cart, order, e-mail and ticket
			 * for an event that really starts at 2 PM. Use the day's first start time
			 * instead. The value is returned untouched when it already carries a real time,
			 * when the day has no start times, or when the day genuinely has a 00:00 show.
			 *
			 * @param int          $event_id  Event ID.
			 * @param string       $date      Occurrence as posted/requested ('Y-m-d' or 'Y-m-d H:i').
			 * @param array|string $all_dates Optional get_dates() result, to save a lookup.
			 *
			 * @return string
			 */
			public static function resolve_occurrence_datetime( $event_id, $date, $all_dates = [] ) {
				$timestamp = $date ? strtotime( $date ) : false;
				if ( ! $timestamp || '00:00' !== date( 'H:i', $timestamp ) ) {
					return $date;
				}
				$day_starts = [];
				foreach ( (array) self::get_times( $event_id, $all_dates, $date ) as $day_time ) {
					$day_start = ! empty( $day_time['start']['time'] ) ? strtotime( $day_time['start']['time'] ) : false;
					if ( $day_start ) {
						$day_starts[] = date( 'H:i', $day_start );
					}
				}
				if ( $day_starts && ! in_array( '00:00', $day_starts, true ) ) {
					return date( 'Y-m-d', $timestamp ) . ' ' . $day_starts[0];
				}
				return $date;
			}
			//==========================//
			public static function get_location( $event_id, $key = '' ) {
				static $mep_location_cache = array();
				if ( isset( $mep_location_cache[ $event_id ] ) ) {
					$address = $mep_location_cache[ $event_id ];
					return $key ? ( is_array( $address ) && array_key_exists( $key, $address ) ? $address[ $key ] : '' ) : $address;
				}
				$address_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_org_address' );
				$address      = [];
				$location     = '';
				$street       = '';
				$city         = '';
				$state        = '';
				$zip          = '';
				$country      = '';
				if ( $address_type ) {
					$org_arr  = get_the_terms( $event_id, 'mep_org' );
					if ( is_array( $org_arr ) && ! empty( $org_arr ) ) {
						$org_id   = $org_arr[0]->term_id;
						$location = get_term_meta( $org_id, 'org_location', true );
						$street   = get_term_meta( $org_id, 'org_street', true );
						$city     = get_term_meta( $org_id, 'org_city', true );
						$state    = get_term_meta( $org_id, 'org_state', true );
						$zip      = get_term_meta( $org_id, 'org_postcode', true );
						$country  = get_term_meta( $org_id, 'org_country', true );
					}
				} else {
					$location = MPWEM_Global_Function::get_post_info( $event_id, 'mep_location_venue' );
					$street   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_street' );
					$city     = MPWEM_Global_Function::get_post_info( $event_id, 'mep_city' );
					$state    = MPWEM_Global_Function::get_post_info( $event_id, 'mep_state' );
					$zip      = MPWEM_Global_Function::get_post_info( $event_id, 'mep_postcode' );
					$country  = MPWEM_Global_Function::get_post_info( $event_id, 'mep_country' );
				}
				if ( $location ) {
					$address['location'] = $location;
				}
				if ( $street ) {
					$address['street'] = $street;
				}
				if ( $city ) {
					$address['city'] = $city;
				}
				if ( $state ) {
					$address['state'] = $state;
				}
				if ( $zip ) {
					$address['zip'] = $zip;
				}
				if ( $country ) {
					$address['country'] = $country;
				}
				$mep_location_cache[ $event_id ] = $address;
				return $key ? ( is_array( $address ) && array_key_exists( $key, $address ) ? $address[ $key ] : '' ) : $address;
			}
			//==========================//
			public static function get_cpt(): string {
				return 'mep_events';
			}
			//==========================//
		}
		new MPWEM_Functions();
	}