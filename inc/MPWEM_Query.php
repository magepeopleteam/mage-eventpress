<?php
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	if ( ! class_exists( 'MPWEM_Query' ) ) {
		class MPWEM_Query {
			/** Seconds one request may spend refreshing lapsed upcoming dates. */
			const UPCOMING_REFRESH_BUDGET = 1.0;
			public function __construct() { }
			public static function query_post_type( $post_type, $show = - 1, $page = 1 ): WP_Query {
				$args = array(
					'post_type'      => $post_type,
					'posts_per_page' => $show,
					'paged'          => $page,
					'post_status'    => 'publish'
				);
				return new WP_Query( $args );
			}
			public static function get_all_post_ids( $post_type, $show = - 1, $page = 1, $status = 'publish' ): array {
				$all_data = get_posts( array(
					'fields'         => 'ids',
					'post_type'      => $post_type,
					'posts_per_page' => $show,
					'paged'          => $page,
					'post_status'    => $status
				) );
				$all_data = array_unique( $all_data );
				sort( $all_data );
				return $all_data;
			}
			public static function get_all_post_meta_value( $meta_key, $post_type = 'mep_events', $status = 'publish' ) {
				$transient_key = 'mep_pmv_' . md5( $meta_key . $post_type . $status );
				$cached        = get_transient( $transient_key );
				if ( false !== $cached ) {
					return $cached;
				}
				global $wpdb;
				$sql         = $wpdb->prepare(
					"    SELECT DISTINCT pm.meta_value    FROM {$wpdb->postmeta} pm    INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id    WHERE pm.meta_key = %s      AND p.post_status = %s      AND p.post_type = %s    ",
					$meta_key, $status, $post_type
				);
				$meta_values = $wpdb->get_col( $sql );
				$meta_values = array_values( array_filter( $meta_values, 'strlen' ) );
				$meta_values = array_unique( $meta_values );
				sort( $meta_values, SORT_NATURAL );
				set_transient( $transient_key, $meta_values, HOUR_IN_SECONDS );
				return $meta_values;
			}
			public static function flush_post_meta_value_cache() {
				global $wpdb;
				$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mep_pmv_%' OR option_name LIKE '_transient_timeout_mep_pmv_%'" );
			}
			/**
			 * Raw-SQL fetch of published mep_events IDs whose upcoming/start
			 * datetime compares against $now with $etype, using aliased LEFT
			 * JOINs that filter meta_key in the ON clause. WP_Query's
			 * meta_query can't do this: a top-level OR containing a nested
			 * NOT EXISTS clause forces it to join wp_postmeta by post_id alone
			 * (meta_key filtered only in WHERE) for every branch, so each of
			 * the ~4 joins matches all ~75 meta rows for that post instead of
			 * one — multiplying out to a full-table-scan-sized result per
			 * post. Confirmed on production: this exact WP_Query shape was
			 * the query examining 1.5B+ rows per execution (Cloudways slow
			 * query report, Aug 2026); this raw-SQL form runs in ~1ms.
			 */
			/**
			 * LEFT JOIN that exposes the "Undated Event" flag (mep_event_no_date).
			 *
			 * An undated event stores no start/upcoming/expiry datetime at all, so every
			 * date comparison below excludes it. Rather than letting such an event vanish
			 * from the site, it is matched unconditionally: it appears in BOTH the upcoming
			 * ("new") and the expired ("old") list. Events saved before this flag existed
			 * have no such meta row, so the LEFT JOIN yields NULL and nothing changes for
			 * them.
			 */
			private static function undated_join() {
				global $wpdb;
				// Dedicated aliases so this can be dropped into any query without
				// colliding with joins it already has. Each filters meta_key in the ON
				// clause, so every join matches at most one row per post.
				return " LEFT JOIN {$wpdb->postmeta} mp_nd ON p.ID = mp_nd.post_id AND mp_nd.meta_key = 'mep_event_no_date'"
				     . " LEFT JOIN {$wpdb->postmeta} mp_nds ON p.ID = mp_nds.post_id AND mp_nds.meta_key = 'event_start_datetime'"
				     . " LEFT JOIN {$wpdb->postmeta} mp_ndu ON p.ID = mp_ndu.post_id AND mp_ndu.meta_key = 'event_upcoming_datetime'";
			}
			/** SQL mirror of MPWEM_Global_Function::is_undated_event(). */
			private static function undated_match() {
				return "( mp_nd.meta_value = 'yes'"
				     . " OR ( ( mp_nds.meta_value IS NULL OR mp_nds.meta_value = '' )"
				     . " AND ( mp_ndu.meta_value IS NULL OR mp_ndu.meta_value = '' ) ) )";
			}
			/**
			 * Re-save event_upcoming_datetime for recurring events whose saved value has
			 * passed although the event still has dates to come.
			 *
			 * That meta is only recalculated when something renders the event, but the lists
			 * below select on it. Once the saved value is in the past (its occurrence
			 * happened, or a screen saved an older date), the lists stop rendering the event,
			 * so nothing recalculated it: the event stayed hidden until someone opened its
			 * own page. Recalculating here, before the lists query, closes that loop.
			 *
			 * Only for the "Event Start Time" expiry mode, the one that selects on this meta.
			 * Runs once per request. A refreshed event matches again only after its next
			 * occurrence passes; one with nothing left to book is saved as '' (the same
			 * value its own page saves) and no longer matches at all.
			 *
			 * A particular-dates event takes about 1 ms, a repeated event over a long range
			 * about 140 ms (the same work its list card does). The first request after an
			 * update can find many at once, so one request spends at most
			 * UPCOMING_REFRESH_BUDGET seconds and the next list request carries on.
			 */
			private static function refresh_lapsed_upcoming_dates() {
				static $done = false;
				if ( $done ) {
					return;
				}
				$done = true;
				global $wpdb;
				$now = current_time( 'mysql' );
				// A missing expiry is not proof the event is over, so those are rechecked too.
				$ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm_rec ON p.ID = pm_rec.post_id AND pm_rec.meta_key = 'mep_enable_recurring'
						INNER JOIN {$wpdb->postmeta} pm_upc ON p.ID = pm_upc.post_id AND pm_upc.meta_key = 'event_upcoming_datetime'
						LEFT JOIN {$wpdb->postmeta} pm_exp ON p.ID = pm_exp.post_id AND pm_exp.meta_key = 'event_expire_datetime'
					 WHERE p.post_type = 'mep_events' AND p.post_status = 'publish'
						AND pm_rec.meta_value IN ( 'yes', 'everyday' )
						AND pm_upc.meta_value <> '' AND pm_upc.meta_value < %s
						AND ( pm_exp.meta_value IS NULL OR pm_exp.meta_value = '' OR pm_exp.meta_value > %s )
					 ORDER BY p.ID",
					$now, $now
				) );
				$started = microtime( true );
				foreach ( $ids as $event_id ) {
					if ( microtime( true ) - $started > self::UPCOMING_REFRESH_BUDGET ) {
						break;
					}
					$event_id = (int) $event_id;
					$upcoming = (string) MPWEM_Functions::calculate_upcoming_date_time( $event_id );
					if ( $upcoming !== (string) get_post_meta( $event_id, 'event_upcoming_datetime', true ) ) {
						update_post_meta( $event_id, 'event_upcoming_datetime', $upcoming );
					}
				}
			}
			private static function get_ids_by_upcoming_expiry( $etype, $compare_value, $include_undated = true ) {
				global $wpdb;
				$undated_join  = $include_undated ? self::undated_join() : '';
				$undated_match = $include_undated ? self::undated_match() . ' OR' : '';
				return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
						LEFT JOIN {$wpdb->postmeta} pm_upc ON p.ID = pm_upc.post_id AND pm_upc.meta_key = 'event_upcoming_datetime'
						LEFT JOIN {$wpdb->postmeta} pm_start ON p.ID = pm_start.post_id AND pm_start.meta_key = 'event_start_datetime'
						{$undated_join}
					 WHERE p.post_type = 'mep_events' AND p.post_status = 'publish' AND (
						{$undated_match}
						(pm_upc.meta_value IS NOT NULL AND pm_upc.meta_value != '' AND pm_upc.meta_value {$etype} %s)
						OR
						((pm_upc.meta_value IS NULL OR pm_upc.meta_value = '') AND pm_start.meta_value {$etype} %s)
					 )",
					$compare_value, $compare_value
				) ) );
			}
			private static function get_ids_by_single_expiry_key( $meta_key, $etype, $compare_value, $include_undated = true ) {
				global $wpdb;
				// LEFT (not INNER) JOIN so the undated branch can match on its own. For an
				// event that has the expiry meta this behaves exactly as the INNER JOIN did;
				// for one that does not, NULL {$etype} %s is NULL, i.e. still no match.
				$undated_join  = $include_undated ? self::undated_join() : '';
				$undated_match = $include_undated ? ' OR ' . self::undated_match() : '';
				return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
						LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
						{$undated_join}
					 WHERE p.post_type = 'mep_events' AND p.post_status = 'publish' AND ( pm.meta_value {$etype} %s{$undated_match} )",
					$meta_key, $compare_value
				) ) );
			}
			/**
			 * Term IDs (for the given taxonomy) that have at least one published,
			 * non-expired event, using the same expiry meta/fallback logic as
			 * event_list_query()/event_query() so it stays consistent with what
			 * the event list itself shows.
			 */
			public static function get_non_expired_term_ids( $taxonomy ) {
				$event_expire_on_old = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
				$event_expire_on     = ( in_array( $event_expire_on_old, ['event_end_datetime', 'event_expire_datetime'] ) ) ? 'event_expire_datetime' : 'event_upcoming_datetime';
				$now                 = current_time( 'mysql' );

				if ( $event_expire_on === 'event_upcoming_datetime' ) {
					self::refresh_lapsed_upcoming_dates();
					$event_ids = self::get_ids_by_upcoming_expiry( '>', $now );
				} else {
					$event_ids = self::get_ids_by_single_expiry_key( $event_expire_on, '>', $now );
				}

				if ( empty( $event_ids ) ) {
					return array();
				}

				$term_ids = wp_get_object_terms( $event_ids, $taxonomy, array( 'fields' => 'ids' ) );
				return is_wp_error( $term_ids ) ? array() : $term_ids;
			}
			public static function event_list_query($show,$evnt_type = 'upcoming',$sort = '',$paged_override = 0) {
				$etype          = $evnt_type == 'expired' ? '<' : '>';
				$etype=$evnt_type=='today'?'LIKE':$etype;
				$event_expire_on_old = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
				$event_order_by      = mep_get_option( 'mep_event_list_order_by', 'general_setting_sec', 'meta_value' );
				if ( $event_expire_on_old === 'event_end_datetime' || $event_expire_on_old === 'event_expire_datetime' ) {
					$event_expire_on = 'event_expire_datetime';
				} else {
					$event_expire_on = 'event_upcoming_datetime';
				}
				if ( $paged_override && is_numeric( $paged_override ) ) {
					$paged = intval( $paged_override );
				} elseif ( get_query_var( 'paged' ) ) {
					$paged = get_query_var( 'paged' );
				} elseif ( get_query_var( 'page' ) ) {
					$paged = get_query_var( 'page' );
				} else {
					$paged = 1;
				}
				$now                 = current_time( 'Y-m-d H:i:s' );
				if($evnt_type=='today'){
					$now                 = current_time( 'Y-m-d' );
				}
				global $wpdb;
				$compare_value = ( $etype === 'LIKE' ) ? '%' . $wpdb->esc_like( $now ) . '%' : $now;

				// Undated events belong in the upcoming and expired lists, but not in the
				// "today" list - that one answers a question about a specific date.
				$include_undated = ( $evnt_type !== 'today' );
				if ( $event_expire_on === 'event_upcoming_datetime' ) {
					// Some selected-date recurring events never get event_upcoming_datetime populated.
					// In that case fall back to the saved start datetime so expired events still appear.
					self::refresh_lapsed_upcoming_dates();
					$all_ids = self::get_ids_by_upcoming_expiry( $etype, $compare_value, $include_undated );
				} else {
					$all_ids = self::get_ids_by_single_expiry_key( $event_expire_on, $etype, $compare_value, $include_undated );
				}
				if ( empty( $all_ids ) ) {
					$all_ids = array( 0 );
				}

				if ( $event_order_by === 'meta_value' || $event_order_by === 'meta_value_num' ) {
					// "Event Upcoming Date": order by the upcoming occurrence datetime the
					// list actually displays (with a start-datetime fallback) rather than
					// event_start_datetime, so recurring / everyday events aren't shown out
					// of order relative to their upcoming date. Matches event_query().
					$all_ids = self::sort_ids_by_upcoming_datetime( $all_ids, $sort );
					$args = array(
						'post_type'      => array( 'mep_events' ),
						'paged'          => $paged,
						'posts_per_page' => $show,
						'post_status'    => array( 'publish' ),
						'post__in'       => $all_ids,
						'orderby'        => 'post__in',
					);
					return new WP_Query( $args );
				}

				$args = array(
					'post_type'      => array( 'mep_events' ),
					'paged'          => $paged,
					'posts_per_page' => $show,
					'post_status'    => array( 'publish' ),
					'order'          => $sort,
					'orderby'        => $event_order_by,
					'post__in'       => $all_ids,
					//'tax_query'      => $tax_query
				);
				return new WP_Query( $args );
			}
			public static function event_query( $show, $sort = '', $cat = '', $org = '', $city = '', $country = '', $evnt_type = 'upcoming', $state = '', $year = '', $paged_override = 0, $tag = '', $exclude = '' ) {
				$event_expire_on_old = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
				$event_order_by      = mep_get_option( 'mep_event_list_order_by', 'general_setting_sec', 'meta_value' );

				$event_expire_on = ( in_array( $event_expire_on_old, ['event_end_datetime', 'event_expire_datetime'] ) ) ? 'event_expire_datetime' : 'event_upcoming_datetime';

				$now = current_time( 'mysql' );

				if ( $paged_override && is_numeric( $paged_override ) ) {
					$paged = intval( $paged_override );
				} else {
					$paged = max( 1, get_query_var( 'paged' ), get_query_var( 'page' ) );
				}

				$etype = ( $evnt_type === 'expired' ) ? '<' : '>';

				$process_tax = function( $input, $taxonomy ) {
					if ( empty( $input ) ) return '';
					$terms = array_map( 'trim', explode( ',', $input ) );
					$ids   = array_filter( $terms, 'is_numeric' );
					$slugs = array_diff( $terms, $ids );

					$tax_clauses = [];
					if ( ! empty( $ids ) ) {
						$tax_clauses[] = [ 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $ids ];
					}
					if ( ! empty( $slugs ) ) {
						$tax_clauses[] = [ 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $slugs ];
					}

					if ( empty( $tax_clauses ) ) return '';
					return ( count( $tax_clauses ) > 1 ) ? array_merge( [ 'relation' => 'OR' ], $tax_clauses ) : $tax_clauses[0];
				};

				$tax_query = array_values( array_filter( [
					$process_tax( $cat, 'mep_cat' ),
					$process_tax( $org, 'mep_org' ),
					$process_tax( $tag, 'mep_tag' )
				] ) );

				if ( count( $tax_query ) > 1 ) {
					$tax_query['relation'] = 'AND';
				}

				// Optimized Date & Location Query..
				global $wpdb;
				$sql_joins = "";
				$sql_where = "AND p.post_type = 'mep_events' AND p.post_status = 'publish'";
				$join_args = [];
				$where_args = [];

				if ( $event_expire_on === 'event_upcoming_datetime' ) {
					self::refresh_lapsed_upcoming_dates();
					$sql_joins .= "
						LEFT JOIN {$wpdb->postmeta} pm_upc ON p.ID = pm_upc.post_id AND pm_upc.meta_key = 'event_upcoming_datetime'
						LEFT JOIN {$wpdb->postmeta} pm_start ON p.ID = pm_start.post_id AND pm_start.meta_key = 'event_start_datetime'
					";
					$sql_where .= " AND (
						(pm_upc.meta_value IS NOT NULL AND pm_upc.meta_value != '' AND pm_upc.meta_value {$etype} %s)
						OR
						((pm_upc.meta_value IS NULL OR pm_upc.meta_value = '') AND pm_start.meta_value {$etype} %s)
						OR " . self::undated_match() . "
					)";
					$sql_joins .= self::undated_join();
					$where_args[] = $now;
					$where_args[] = $now;
				} else {
					// LEFT JOIN: see get_ids_by_single_expiry_key() - it lets an undated event
					// match on its own without changing the result for any dated event.
					$sql_joins .= " LEFT JOIN {$wpdb->postmeta} pm_exp ON p.ID = pm_exp.post_id AND pm_exp.meta_key = %s";
					$sql_joins .= self::undated_join();
					$join_args[] = $event_expire_on;
					$sql_where .= " AND ( pm_exp.meta_value {$etype} %s OR " . self::undated_match() . " )";
					$where_args[] = $now;
				}

				if ( ! empty( $year ) && preg_match( '/^\d{4}$/', $year ) ) {
					if ( strpos($sql_joins, 'pm_start') === false ) {
						$sql_joins .= " INNER JOIN {$wpdb->postmeta} pm_start ON p.ID = pm_start.post_id AND pm_start.meta_key = 'event_start_datetime'";
					}
					$sql_where .= " AND pm_start.meta_value >= %s AND pm_start.meta_value <= %s";
					$where_args[] = "$year-01-01 00:00:00";
					$where_args[] = "$year-12-31 23:59:59";
				}
				
				$location_filters = ['city' => ['mep_city', 'org_city'], 'state' => ['mep_state', 'org_state'], 'country' => ['mep_country', 'org_country']];
				$lc = 0;
				foreach ($location_filters as $var_name => $keys) {
					$val = $$var_name;
					if (!empty($val)) {
						$lc++;
						$pm_alias = "pm_loc_" . $lc;
						$tr_alias = "tr_loc_" . $lc;
						$tm_alias = "tm_loc_" . $lc;
						$sql_joins .= "
							LEFT JOIN {$wpdb->postmeta} $pm_alias ON p.ID = $pm_alias.post_id AND $pm_alias.meta_key = %s
							LEFT JOIN {$wpdb->term_relationships} $tr_alias ON p.ID = $tr_alias.object_id
							LEFT JOIN {$wpdb->termmeta} $tm_alias ON $tr_alias.term_taxonomy_id = $tm_alias.term_id AND $tm_alias.meta_key = %s
						";
						$join_args[] = $keys[0];
						$join_args[] = $keys[1];
						
						$search = '%' . $wpdb->esc_like( $val ) . '%';
						$sql_where .= " AND ($pm_alias.meta_value LIKE %s OR $tm_alias.meta_value LIKE %s)";
						$where_args[] = $search;
						$where_args[] = $search;
					}
				}

				$query = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p {$sql_joins} WHERE 1=1 {$sql_where}";
				$prepare_args = array_merge( $join_args, $where_args );
				if ( ! empty($prepare_args) ) {
					$query = $wpdb->prepare($query, $prepare_args);
				}
				
				$final_ids = $wpdb->get_col($query);

				// Hide specific events from this list (e.g. private events that stay
				// reachable by direct link). Applied before paging so counts stay right.
				$exclude_ids = array_filter( wp_parse_id_list( $exclude ) );
				if ( ! empty( $exclude_ids ) ) {
					$final_ids = array_values( array_diff( array_map( 'intval', $final_ids ), $exclude_ids ) );
				}

				if ( empty($final_ids) ) {
					$final_ids = [0];
				}

				$args = [
					'post_type'      => 'mep_events',
					'paged'          => $paged,
					'posts_per_page' => (int)$show,
					'post_status'    => 'publish',
					'order'          => $sort,
					'orderby'        => $event_order_by,
					'post__in'       => $final_ids,
					'tax_query'      => $tax_query,
				];

				if ( $event_order_by === 'meta_value' || $event_order_by === 'meta_value_num' ) {
					// "Event Upcoming Date": order by the upcoming occurrence datetime that
					// the list actually displays and filters on, falling back to the start
					// datetime for events that never populated it (some selected-date
					// recurring events). Ordering by event_start_datetime alone placed
					// recurring / everyday events out of order relative to their shown date.
					$final_ids        = self::sort_ids_by_upcoming_datetime( $final_ids, $sort );
					$args['post__in'] = $final_ids;
					$args['orderby']  = 'post__in';
					unset( $args['order'] );
				}

				return new WP_Query( $args );
			}
			/**
			 * Order a set of event IDs by their upcoming occurrence datetime, falling
			 * back to the start datetime when no upcoming datetime is stored.
			 *
			 * @param array  $ids  Event post IDs.
			 * @param string $sort 'ASC' or 'DESC'.
			 * @return array Reordered IDs (preserves the [0] placeholder when empty).
			 */
			private static function sort_ids_by_upcoming_datetime( $ids, $sort = 'ASC' ) {
				$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
				if ( empty( $ids ) ) {
					return array( 0 );
				}
				global $wpdb;
				$in   = implode( ',', $ids );
				$rows = $wpdb->get_results(
					"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
					 WHERE post_id IN ($in)
					   AND meta_key IN ('event_upcoming_datetime','event_start_datetime','mep_enable_recurring')"
				);
				$upcoming  = array();
				$start     = array();
				$recurring = array();
				foreach ( $rows as $r ) {
					if ( $r->meta_key === 'event_upcoming_datetime' ) {
						$upcoming[ (int) $r->post_id ] = $r->meta_value;
					} elseif ( $r->meta_key === 'mep_enable_recurring' ) {
						$recurring[ (int) $r->post_id ] = $r->meta_value;
					} else {
						$start[ (int) $r->post_id ] = $r->meta_value;
					}
				}
				// A single event's card shows its start date (list_upcoming_date_only),
				// but its event_upcoming_datetime follows the "Expire On" setting - the
				// last day's end under "Event End Time" - so a multi-day course sorted
				// by when it finishes, not by the date printed on it.
				foreach ( $start as $id => $start_datetime ) {
					if ( empty( $recurring[ $id ] ) || $recurring[ $id ] === 'no' ) {
						$upcoming[ $id ] = $start_datetime;
					}
				}
				$dir = ( strtoupper( $sort ) === 'DESC' ) ? -1 : 1;
				usort( $ids, function ( $a, $b ) use ( $upcoming, $start, $dir ) {
					$va = ! empty( $upcoming[ $a ] ) ? $upcoming[ $a ] : ( isset( $start[ $a ] ) ? $start[ $a ] : '' );
					$vb = ! empty( $upcoming[ $b ] ) ? $upcoming[ $b ] : ( isset( $start[ $b ] ) ? $start[ $b ] : '' );
					$ta = $va ? strtotime( $va ) : 0;
					$tb = $vb ? strtotime( $vb ) : 0;
					// Undated events have no datetime to sort by. Keep them together at the
					// end in both directions instead of letting a 0 timestamp push them to
					// the top of an ascending list.
					if ( ! $ta || ! $tb ) {
						if ( $ta === $tb ) {
							return 0;
						}
						return $ta ? -1 : 1;
					}
					return ( $ta <=> $tb ) * $dir;
				} );
				return $ids;
			}
			public static function attendee_query( $filter_args = [], $show = - 1, $page = 1 ) {
				$meta_query = [];
				if ( is_array($filter_args) && array_key_exists( 'post_id', $filter_args ) && $filter_args['post_id'] ) {
					$meta_query[] = array(
						'key'     => 'ea_event_id',
						'value'   => $filter_args['post_id'],
						'compare' => '='
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'ea_user_id', $filter_args ) && $filter_args['ea_user_id'] ) {
					$meta_query[] = array(
						'key'     => 'ea_user_id',
						'value'   => $filter_args['ea_user_id'],
						'compare' => '='
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'event_date', $filter_args ) && $filter_args['event_date'] ) {
					$meta_query[] = array(
						'key'     => 'ea_event_date',
						// Stored dates have no seconds; see mep_event_date_query_value().
						'value'   => function_exists( 'mep_event_date_query_value' ) ? mep_event_date_query_value( $filter_args['event_date'] ) : $filter_args['event_date'],
						'compare' => 'LIKE'
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'ea_ticket_type', $filter_args ) && $filter_args['ea_ticket_type'] ) {
					$meta_query[] = array(
						'key'     => 'ea_ticket_type',
						'value'   => $filter_args['ea_ticket_type'],
						'compare' => '='
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'ea_seat_name', $filter_args ) && $filter_args['ea_seat_name'] ) {
					$meta_query[] = array(
						'key'     => 'ea_seat_name',
						'value'   => $filter_args['ea_seat_name'],
						'compare' => '='
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'mep_checkin', $filter_args ) && $filter_args['mep_checkin'] ) {
					$meta_query[] = array(
						'key'     => 'mep_checkin',
						'value'   => $filter_args['mep_checkin'],
						'compare' => '='
					);
				}
				if ( is_array($filter_args) && array_key_exists( 'filter_key', $filter_args ) && $filter_args['filter_key'] && is_array($filter_args) && array_key_exists( 'filter_value', $filter_args ) && $filter_args['filter_value'] ) {
					$meta_query[] = array(
						'key'     => $filter_args['filter_key'],
						'value'   => $filter_args['filter_value'],
						'compare' => 'LIKE'
					);
				}
				$booked_status   = MPWEM_Global_Function::get_settings( 'general_setting_sec', 'seat_reserved_order_status', [ 'on-hold', 'processing', 'completed' ] );
				$booked_status[] = 'partially-paid';
				$booked_status   = array_values( $booked_status );
				$meta_query[]    = array(
					'key'     => 'ea_order_status',
					'value'   => $booked_status,
					'compare' => 'IN'
				);
				$args            = array(
					'post_type'      => 'mep_events_attendees',
					'posts_per_page' => $show,
					'paged'          => $page,
					'meta_query'     => $meta_query
				);
				return new WP_Query( $args );
			}
		}
		new MPWEM_Query();
	}