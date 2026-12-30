<?php
	/*
* @Author 		engr.sumonazma@gmail.com
* Copyright: 	mage-people.com
*/
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	if ( ! class_exists( 'MPWEM_Hooks' ) ) {
		class MPWEM_Hooks {
			/**
			 * Events whose cancellation banner has already been printed on this request,
			 * so the booking slot further down shows a short note instead of repeating it.
			 *
			 * @var array<int, bool>
			 */
			private static $cancelled_banner_shown = [];
			public function __construct() {
				add_action( 'mpwem_title', [ $this, 'title' ], 10, 2 );
				add_action( 'mpwem_description', [ $this, 'description' ], 10, 2 );
				/**************************/
				add_action( 'mpwem_organizer', [ $this, 'organizer' ], 10, 3 );
				add_action( 'mpwem_taxonomy_filter', [ $this, 'taxonomy_filter' ], 10, 2 );
				/**************************/
				add_action( 'mpwem_location', [ $this, 'location' ], 10, 3 );
				add_action( 'mpwem_location_only', [ $this, 'location' ], 10, 3 );
				add_action( 'mpwem_map', [ $this, 'map' ], 10, 4 );
				/**************************/
				add_action( 'mpwem_date_select', [ $this, 'date_select' ], 10, 4 );
				add_action( 'mpwem_time', [ $this, 'time' ], 10, 5 );
				add_action( 'mpwem_registration', [ $this, 'registration' ], 10, 4 );
				add_action( 'mpwem_registration_content', [ $this, 'registration_content' ], 10, 4 );
				add_action( 'mpwem_announcement', [ $this, 'announcement' ], 10, 2 );
				/**************************/
				add_action( 'mpwem_date_list', [ $this, 'event_date_list' ], 10, 3 );
				add_action( 'mpwem_date_only', [ $this, 'date_only' ], 10, 2 );
				add_action( 'mpwem_time_only', [ $this, 'time_only' ], 10, 2 );
				/**************************/
				add_action( 'mpwem_faq', [ $this, 'faq' ], 10, 4 );
				add_action( 'mpwem_related', [ $this, 'related' ], 10, 4 );
				add_action( 'mpwem_social', [ $this, 'social' ], 10, 4 );
				add_action( 'mpwem_timeline', [ $this, 'timeline' ], 10, 4 );
				add_action( 'mep_event_tags', [ $this, 'event_tags' ] );
				add_action( 'mpwem_add_calender', [ $this, 'event_add_calender' ], 10, 3 );
				add_action( 'mpwem_speaker', [ $this, 'speakers' ], 10, 2 );
				/**************************/
				add_action( 'wp_ajax_get_mpwem_ticket', array( $this, 'get_mpwem_ticket' ) );
				add_action( 'wp_ajax_nopriv_get_mpwem_ticket', array( $this, 'get_mpwem_ticket' ) );
				add_action( 'wp_ajax_get_mpwem_time', array( $this, 'get_mpwem_time' ) );
				add_action( 'wp_ajax_nopriv_get_mpwem_time', array( $this, 'get_mpwem_time' ) );
				add_action( 'wp_ajax_mpwem_load_event_list_page', array( $this, 'mpwem_load_event_list_page' ) );
				add_action( 'wp_ajax_nopriv_mpwem_load_event_list_page', array( $this, 'mpwem_load_event_list_page' ) );
				add_action( 'wp_ajax_mpwem_get_date_list', array( $this, 'mpwem_get_date_list' ) );
				add_action( 'wp_ajax_nopriv_mpwem_get_date_list', array( $this, 'mpwem_get_date_list' ) );
				add_action( 'wp_ajax_mpwem_load_date', array( $this, 'mpwem_load_date' ) );
				add_action( 'wp_ajax_mep_submit_rsvp', array( $this, 'mep_submit_rsvp' ) );
				add_action( 'wp_ajax_nopriv_mep_submit_rsvp', array( $this, 'mep_submit_rsvp' ) );
				add_action( 'wp_ajax_mep_submit_enquiry', array( $this, 'mep_submit_enquiry' ) );
				add_action( 'wp_ajax_nopriv_mep_submit_enquiry', array( $this, 'mep_submit_enquiry' ) );
				/***********************/
				add_action( 'mpwem_seat_status', [ $this, 'seat_status' ], 10, 3 );
				add_action( 'wp_ajax_mpwem_load_seat_status', array( $this, 'mpwem_load_seat_status' ) );
				add_action( 'wp_ajax_nopriv_mpwem_load_seat_status', array( $this, 'mpwem_load_seat_status' ) );
				add_action( 'wp_ajax_mpwem_reload_seat_status', array( $this, 'mpwem_reload_seat_status' ) );

				add_action( 'save_post_mep_events', array( $this, 'flush_meta_value_transients' ) );
				/*************************************/
				add_action( 'mpwem_list_thumb', [ $this, 'list_thumb' ], 10, 3 );
				add_action( 'mpwem_list_location', [ $this, 'list_location' ], 10, 3 );
				add_action( 'mpwem_list_organizer', [ $this, 'list_organizer' ], 10, 3 );
				add_action( 'mpwem_list_price', [ $this, 'list_price' ], 10, 3 );
				add_action( 'mpwem_list_upcoming_date', [ $this, 'list_upcoming_date' ], 10, 3 );
				add_action( 'mpwem_list_upcoming_date_only', [ $this, 'list_upcoming_date_only' ], 10, 3 );
				add_action( 'mpwem_list_upcoming_time', [ $this, 'list_upcoming_time' ], 10, 3 );
				add_action( 'mpwem_list_sort_date', [ $this, 'list_sort_date' ], 10, 3 );
				add_action( 'mpwem_list_more_date_button', [ $this, 'list_more_date_button' ], 10, 3 );
				add_action( 'mpwem_list_hover', [ $this, 'list_hover' ], 10, 3 );
				add_action( 'mpwem_list_ribbon', [ $this, 'list_ribbon' ], 10, 3 );
				add_action( 'mpwem_list_status_notice', [ $this, 'list_status_notice' ], 10, 2 );
				/*********** Cancelled events ***********/
				add_action( 'mpwem_title', [ $this, 'cancelled_banner' ], 20, 2 );
				add_filter( 'body_class', [ $this, 'cancelled_body_class' ] );
				add_filter( 'mpwem_event_schema', [ $this, 'cancelled_event_schema' ], 10, 2 );
				add_action( 'add_mpwem_frontend_script', [ $this, 'enqueue_event_status_style' ] );
			}
			public function title( $event_id, $only = '' ): void { require MPWEM_Functions::template_path( 'layout/title.php' ); }
			public function description( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/description.php' ); }
			public function organizer( $event_id, $event_infos = [], $only = '' ): void { require MPWEM_Functions::template_path( 'layout/organizer.php' ); }
			public function taxonomy_filter( $taxonomy_name, $unq_id = '' ): void {
				$taxonomies    = MPWEM_Global_Function::get_taxonomy( $taxonomy_name, true );
				$active_terms  = MPWEM_Query::get_non_expired_term_ids( $taxonomy_name );
				if ( $taxonomies ) {
					$taxonomies = array_filter( $taxonomies, function ( $term ) use ( $active_terms ) {
						return in_array( $term->term_id, $active_terms );
					} );
				}
				if ( $taxonomies ) {
					$tax_key = sanitize_html_class( str_replace( 'mep_', '', (string) $taxonomy_name ) );
					$tax_key = $tax_key ? $tax_key : 'tax';
					$aria_labels = array(
						'cat' => __( 'Categories', 'mage-eventpress' ),
						'org' => __( 'Organizers', 'mage-eventpress' ),
						'tag' => __( 'Tags', 'mage-eventpress' ),
					);
					$aria_label = isset( $aria_labels[ $tax_key ] ) ? $aria_labels[ $tax_key ] : __( 'Filter', 'mage-eventpress' );
					?>
                    <div class="mep-events-cats-list mep-events-cats-list--<?php echo esc_attr( $tax_key ); ?>">
                        <div class="mep-event-cat-controls" role="toolbar" aria-label="<?php echo esc_attr( $aria_label ); ?>">
                            <button type="button" class="mep-cat-control mixitup-control-active" data-mixitup-control data-filter="all">
                                <span class="mep-cat-control__text"><?php esc_html_e( 'All', 'mage-eventpress' ); ?></span>
                            </button>
							<?php foreach ( $taxonomies as $_terms ) { ?>
                                <button type="button" class="mep-cat-control" data-mixitup-control data-filter=".<?php echo esc_attr( $unq_id . 'mage-' . $_terms->term_id ); ?>">
                                    <span class="mep-cat-control__text"><?php echo esc_html( $_terms->name ); ?></span>
                                </button>
							<?php } ?>
                        </div>
                    </div>
					<?php
				}
			}
			/**********************************/
			public function location( $event_id, $event_infos = [], $type = '' ): void {  require MPWEM_Functions::template_path( 'layout/location.php' ); }
			public function map( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/map.php' ); }
			/*******************************/
			public function date_select( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/date_select.php' ); }
			public function time( $event_id, $all_dates = [], $all_times = [], $date = '', $single = true ): void { require MPWEM_Functions::template_path( 'layout/time.php' ); }
			public function registration( $event_id, $event_infos = [] ): void {
				// Up to 5.0.1 this hook was ( $event_id, $all_dates, $all_times, $date ), and
				// copies of those templates in a theme's mage-event/ folder still call it that
				// way. The list of dates then arrived here as $event_infos, registration.php
				// found no 'all_date' in it and printed an empty box: no dates, tickets or
				// button. Only this event's own info array is used; anything else is rebuilt.
				if ( ! is_array( $event_infos ) || ! isset( $event_infos['event_id'] ) || (int) $event_infos['event_id'] !== (int) $event_id ) {
					$event_infos = [];
				}
				// The single event template asks for the password before getting here; the
				// [event-add-cart-section] shortcode, on any other page, does not.
				if ( post_password_required( (int) $event_id ) ) {
					echo get_the_password_form( (int) $event_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-built form.
					return;
				}
				// A cancelled event shows its cancellation in place of the booking box,
				// whatever its Event Mode. Checked here rather than in the template so a
				// theme override of registration.php cannot bring the ticket form back.
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					$cancel_context = 'booking';
					$compact        = ! empty( self::$cancelled_banner_shown[ (int) $event_id ] );
					echo '<div class="mpwem_style">';
					require MPWEM_Functions::template_path( 'layout/cancelled_notice.php' );
					echo '</div>';
					return;
				}
				require MPWEM_Functions::template_path( 'layout/registration.php' );
			}
			public function registration_content( $event_id, $all_dates = [], $all_times = [], $date = '' ): void {
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					return;
				}
				require MPWEM_Functions::template_path( 'layout/registration_content.php' );
			}
			public function announcement( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/announcement.php' ); }
			/*******************************/
			public function event_date_list( $event_id, $event_infos = [] ) { require MPWEM_Functions::template_path( 'layout/date_list.php' ); }
			public function date_only( $event_id, $event_infos = [] ) { require MPWEM_Functions::template_path( 'layout/date_only.php' ); }
			public function time_only( $event_id, $event_infos = [] ) { require MPWEM_Functions::template_path( 'layout/time_only.php' ); }
			/*************************************/
			public function faq( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/faq.php' ); }
			/**
			 * Renders the related-events slider and stamps its wrapper with this request's
			 * related-slider token, so mpwem_script.js only initialises a slider the plugin
			 * printed itself, never `.mpwem_related_area` markup written in post content.
			 * The stamp is added here rather than in the template so that themes with an
			 * older copy of layout/related_event.php keep a working slider.
			 */
			public function related( $event_id, $event_infos = [] ): void {
				ob_start();
				require MPWEM_Functions::template_path( 'layout/related_event.php' );
				$html = (string) ob_get_clean();
				if ( '' === trim( $html ) ) {
					return;
				}
				$html = self::stamp_related_area( $html );
				if ( did_action( 'wp_enqueue_scripts' ) ) {
					self::related_slider_assets();
				} else {
					add_action( 'wp_enqueue_scripts', [ __CLASS__, 'related_slider_assets' ], 100 );
				}
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template output, escaped in the template.
			}
			/**
			 * Adds this request's token to the first element whose class list holds
			 * `mpwem_related_area` (the plugin template or a theme's copy of it).
			 */
			public static function stamp_related_area( string $html ): string {
				$stamped = preg_replace(
					'/<([a-z][a-z0-9]*)(\s[^>]*?\bclass\s*=\s*(["\'])(?:(?!\3).)*?(?<![\w-])mpwem_related_area(?![\w-]))/is',
					'<$1 data-mpwem-related="' . esc_attr( self::related_slider_token() ) . '"$2',
					$html,
					1
				);
				return is_string( $stamped ) ? $stamped : $html;
			}
			/**
			 * Hands this request's related-slider token to mpwem_script.js and makes sure
			 * Slick is on the page (it is only enqueued up front on single event pages).
			 */
			public static function related_slider_assets(): void {
				static $done = false;
				if ( $done ) {
					return;
				}
				$done = true;
				if ( wp_script_is( 'mpwem_slick', 'registered' ) && ! wp_script_is( 'mpwem_slick', 'enqueued' ) ) {
					wp_enqueue_style( 'mpwem_slick' );
					wp_enqueue_style( 'mpwem_slick_theme' );
					wp_enqueue_script( 'mpwem_slick' );
				}
				wp_add_inline_script( 'mpwem_script', 'window.mpwem_related_token=' . wp_json_encode( self::related_slider_token() ) . ';', 'before' );
			}
			/**
			 * A random token for the related-events slider, the same for every slider on
			 * this request. Post content is saved before the page is built, so it cannot
			 * carry the value.
			 */
			public static function related_slider_token(): string {
				static $token = null;
				if ( null === $token ) {
					$token = wp_generate_password( 24, false, false );
				}
				return $token;
			}
			public function social( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/social.php' ); }
			public function timeline( $event_id ): void { require MPWEM_Functions::template_path( 'layout/timeline.php' ); }
			public function event_tags( $event_id ) {
				ob_start();
				$tags = get_the_terms( $event_id, 'mep_tag' );
				if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
					?>
                    <div class="location-widgets mep-event-tags-widget">
                        <div>
                            <div class="location-title"><?php echo esc_html( mep_get_option( 'mep_tags_text', 'label_setting_sec', __( 'Event Tags', 'mage-eventpress' ) ) ); ?></div>
                            <p class="mep-event-tags-list">
								<?php
									foreach ( $tags as $tag ) {
										echo '<a href="' . esc_url( get_term_link( $tag->term_id, 'mep_tag' ) ) . '" rel="tag" class="mep-tag-link">' . esc_html( $tag->name ) . '</a>';
									}
								?>
                            </p>
                        </div>
                    </div>
					<?php
				}
				$content = ob_get_clean();
				echo apply_filters( 'mage_event_single_tags', $content, $event_id );
			}
			public function event_add_calender( $event_id, $all_dates = [], $upcoming_date = '' ) {
				// Nobody should be invited to save a cancelled event to their calendar.
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					return;
				}
				require MPWEM_Functions::template_path( 'layout/add_calendar.php' );
			}
			public function speakers( $event_id, $event_infos = [] ) { require MPWEM_Functions::template_path( 'layout/speaker_list.php' ); }
			/**************************/
			public function get_mpwem_ticket() {
				// Sanitize and validate input
				$post_id = isset( $_REQUEST['post_id'] ) ? intval( $_REQUEST['post_id'] ) : 0;
				$dates   = isset( $_REQUEST['dates'] ) ? sanitize_text_field( $_REQUEST['dates'] ) : '';
				// Check if post exists and is published
				if ( ! $post_id || get_post_status( $post_id ) !== 'publish' ) {
					wp_send_json_error( __( 'Invalid or unpublished Event.', 'mage-eventpress' ) );
					wp_die();
				}
				// The event page shows only its password form until the password is entered.
				if ( post_password_required( $post_id ) ) {
					wp_send_json_error( __( 'Sorry, this event is not available for booking.', 'mage-eventpress' ), 403 );
				}
				// The event page withholds the booking panel from non-members; this endpoint
				// must not hand it (and its RSVP nonce) out either.
				// A cancelled event's page shows no booking panel at all.
				if ( MPWEM_Global_Function::is_cancelled_event( $post_id ) ) {
					wp_send_json_error( __( 'This event has been cancelled and is no longer available for booking.', 'mage-eventpress' ), 403 );
				}
				if ( ! MPWEM_Global_Function::user_can_register_for_event( $post_id ) ) {
					wp_send_json_error( __( 'This event is available for our members. Please log in to continue.', 'mage-eventpress' ), 403 );
				}

				// Get dates and times
				$all_dates   = MPWEM_Functions::get_dates( $post_id );
				$all_times   = MPWEM_Functions::get_times( $post_id, $all_dates, $dates );
				
				// If dates is empty, get the upcoming date
				if ( empty( $dates ) ) {
					$date_type = MPWEM_Global_Function::get_post_info( $post_id, 'mep_enable_recurring', 'no' );
					$dates     = $date_type == 'no' ? get_post_meta( $post_id, 'event_start_datetime', true ) : MPWEM_Functions::get_upcoming_date_time( $post_id, $all_dates, $all_times );
				}
				
				// Process for everyday events with time slots
                if( is_array($all_times) && sizeof($all_times) > 0 ) {
	                $start_time = '';
	                if ( is_array($all_times) && sizeof( $all_times ) > 0 ) {
		                $all_times_current = current( $all_times );
		                $start_time = is_array($all_times_current) && array_key_exists( 'start', $all_times_current ) ? $all_times_current['start']['time'] : '';
	                }
	                
	                $event_type = MPWEM_Global_Function::get_post_info( $post_id, 'mep_enable_recurring', 'no' );
	                
                    if( $event_type == 'everyday' && ! empty( $start_time ) ) {
	                    // For everyday events, ensure we have both date and time
	                    if ( ! MPWEM_Global_Function::check_time_exit_date( $dates ) ) {
		                    // Date doesn't have time, append it
		                    $dates = $dates . ' ' . $start_time;
	                    }
	                    // Format the date properly
	                    $timestamp = strtotime( $dates );
	                    if ( $timestamp !== false && $timestamp > 0 ) {
		                    $dates = date( 'Y-m-d H:i', $timestamp );
	                    }
                    }
                }

				do_action( 'mpwem_registration_content', $post_id, $all_dates, $all_times, $dates );
				wp_die();
			}
			public function get_mpwem_time() {
				$event_id = isset( $_REQUEST['post_id'] ) ? intval( $_REQUEST['post_id'] ) : 0;
				$date     = isset( $_REQUEST['dates'] ) ? sanitize_text_field( $_REQUEST['dates'] ) : '';

				// Check if post exists and is published
				if ( ! $event_id || get_post_status( $event_id ) !== 'publish' || post_password_required( $event_id ) ) {
					wp_send_json_error( __( 'Invalid or unpublished Event.', 'mage-eventpress' ) );
					wp_die();
				}

				$hidden_date = $date ? date( 'Y-m-d', strtotime( $date ) ) : '';
				$all_dates   = MPWEM_Functions::get_dates( $event_id );
				$all_times   = MPWEM_Functions::get_times( $event_id, $all_dates, $hidden_date );
				//echo '<pre>';print_r($all_times);echo '</pre>';
				?>
                <label>
                    <span><?php esc_html_e( 'Select Time', 'mage-eventpress' ); ?></span>
                    <i class="far fa-clock"></i>
                    <select class="formControl" name="mpwem_time" id="mpwem_time">
						<?php foreach ( $all_times as $times ) { ?>
                            <option value="<?php echo esc_attr( $hidden_date . ' ' . $times['start']['time'] ); ?>"><?php echo esc_html( $times['start']['label'] ); ?></option>
						<?php } ?>
                    </select>
                </label>
				<?php
				die();
			}
			public function mpwem_load_event_list_page() {
				$atts   = array(
					'cat'     => sanitize_text_field( $_REQUEST['cat'] ?? '' ),
					'org'     => sanitize_text_field( $_REQUEST['org'] ?? '' ),
					'style'   => sanitize_text_field( $_REQUEST['style'] ?? 'grid' ),
					'column'  => intval( $_REQUEST['column'] ?? 3 ),
					'city'    => sanitize_text_field( $_REQUEST['city'] ?? '' ),
					'country' => sanitize_text_field( $_REQUEST['country'] ?? '' ),
					'status'  => sanitize_text_field( $_REQUEST['status'] ?? 'upcoming' ),
					'year'    => sanitize_text_field( $_REQUEST['year'] ?? '' ),
					'sort'    => sanitize_text_field( $_REQUEST['sort'] ?? 'ASC' ),
					'show'    => intval( $_REQUEST['show'] ?? - 1 ),
					'exclude' => sanitize_text_field( wp_unslash( $_REQUEST['exclude'] ?? '' ) ),
				);
				$paged  = intval( $_REQUEST['page'] ?? 1 );
				$style  = $atts['style'];
				$column = $style != 'grid' ? 1 : $atts['column'];
				$loop   = MPWEM_Query::event_query( $atts['show'], $atts['sort'], $atts['cat'], $atts['org'], $atts['city'], $atts['country'], $atts['status'], '', $atts['year'], $paged, '', $atts['exclude'] );
				ob_start();
				while ( $loop->have_posts() ) {
					$loop->the_post();
					if ( $style == 'grid' && (int) $column > 0 ) {
						$columnNumber = 'column_style';
						$width        = 100 / (int) $column;
					} else {
						$columnNumber = 'one_column';
						$width        = 100;
					}
					do_action( 'mep_event_list_shortcode', get_the_id(), $columnNumber, $style, $width, '' );
				}
				wp_reset_postdata();
				echo ob_get_clean();
				die();
			}
			public function mpwem_load_date() {
				if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_admin_nonce' ) ) {
					wp_send_json_error( __( 'Invalid nonce!', 'mage-eventpress' ) ); // Prevent unauthorized access
				}
				$post_id = isset( $_POST['post_id'] ) ? sanitize_text_field( wp_unslash( $_POST['post_id'] ) ) : '';
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					wp_send_json_error( [ 'message' => __( 'User cannot edit this post', 'mage-eventpress' ) ] );
					die;
				}
				$all_dates = MPWEM_Functions::get_all_dates( $post_id );
				MPWEM_Layout::load_date( $post_id, $all_dates );
				die();
			}
			public function mpwem_get_date_list() {
				if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
					wp_send_json_error( __( 'Invalid nonce!', 'mage-eventpress' ) ); // Prevent unauthorized access
					wp_die();
				}
				$event_id              = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
				if ( ! mep_is_viewable_event( $event_id ) ) {
					wp_die();
				}
				$all_dates             = MPWEM_Functions::get_dates( $event_id );
				$date_type             = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$mep_show_end_datetime = MPWEM_Global_Function::get_post_info( $event_id, 'mep_show_end_datetime', 'yes' );
				array_shift( $all_dates );
				if ( is_array($all_dates) && sizeof( $all_dates ) > 0 ) {
					?>
                    <div class="list_date_list">
						<?php
							if ( $date_type == 'no' || $date_type == 'yes' ) {
								$_cur = current( $all_dates );
							$date = ! empty( $date ) ? $date : ( is_array( $_cur ) && isset( $_cur['time'] ) ? $_cur['time'] : '' );
								$date_format = MPWEM_Global_Function::check_time_exit_date( $date ) ? 'full' : 'date';
								foreach ( $all_dates as $dates ) {
									$start_time = is_array($dates) && array_key_exists( 'time', $dates ) ? $dates['time'] : '';
									$end_time   = is_array($dates) && array_key_exists( 'end', $dates ) ? $dates['end'] : '';
									if ( $start_time ) {
										$event_url = add_query_arg( [ 'action' => 'mpwem_date_' . $event_id, 'date' => strtotime( $start_time ), '_wpnonce' => wp_create_nonce( 'mpwem_date_' . $event_id ) ], get_the_permalink( $event_id ) );
										?>
                                        <div class="date_item">
											<?php if ( $end_time && $mep_show_end_datetime == 'yes' ) {
												if ( strtotime( gmdate( 'Y-m-d', strtotime( $start_time ) ) ) == strtotime( gmdate( 'Y-m-d', strtotime( $end_time ) ) ) ) { ?>
                                                    <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( MPWEM_Global_Function::date_format( $start_time, $date_format, $event_id ) . ' - ' . MPWEM_Global_Function::date_format( $end_time, 'time', $event_id ) ); ?></a>
												<?php } else { ?>
                                                    <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( MPWEM_Global_Function::date_format( $start_time, $date_format, $event_id ) ); ?></a>
                                                    <span>-</span>
                                                    <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( MPWEM_Global_Function::date_format( $end_time, $date_format, $event_id ) ); ?></a>
													<?php
												}
											} else { ?>
                                                <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( MPWEM_Global_Function::date_format( $start_time, $date_format, $event_id ) ); ?></a>
											<?php } ?>
                                        </div>
										<?php
									}
								}
							} else {
								foreach ( $all_dates as $date ) {
									$all_times = MPWEM_Functions::get_times( $event_id, $all_dates, $date );
									$event_url = add_query_arg( [ 'action' => 'mpwem_date_' . $event_id, 'date' => strtotime( $date ), '_wpnonce' => wp_create_nonce( 'mpwem_date_' . $event_id ) ], get_the_permalink( $event_id ) );
									?>
                                    <div class="date_item">
                                        <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( MPWEM_Global_Function::date_format( $date, '', $event_id ) ); ?></a>
										<?php if ( is_array( $all_times ) && sizeof( $all_times ) ) {
											foreach ( $all_times as $times ) {
												$time_info = is_array($times) && array_key_exists( 'start', $times ) ? $times['start'] : [];
												if ( is_array( $time_info ) && sizeof( $time_info ) > 0 ) {
													$label = is_array($time_info) && array_key_exists( 'label', $time_info ) ? $time_info['label'] : '';
													$time  = is_array($time_info) && array_key_exists( 'time', $time_info ) ? $time_info['time'] : '';
													if ( $time ) {
														$full_date = $date . ' ' . $time;
														$time      = MPWEM_Global_Function::date_format( $full_date, 'time', $event_id );
														$event_url = add_query_arg( [ 'action' => 'mpwem_date_' . $event_id, 'date' => strtotime( $full_date ), '_wpnonce' => wp_create_nonce( 'mpwem_date_' . $event_id ) ], get_the_permalink( $event_id ) );
														?>
                                                        <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( $label ? $label . '(' . $time . ')' : $time ) ?></a>
														<?php
													}
												}
											}
										} ?>
                                    </div>
									<?php
								}
							}
						?>
                    </div>
					<?php
				}
				wp_die();
			}
			/***********************/
			public function seat_status( $event_id, $event_infos = [], $date = '' ) {
				// "Seats available" on a cancelled or non-ticket event would be misleading.
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					return;
				}
				$event_mode = MPWEM_Global_Function::get_event_mode( $event_id );
				if ( in_array( $event_mode, array( 'rsvp', 'announcement' ), true ) ) {
					return;
				}
				$event_infos               = (is_array( $event_infos ) && sizeof( $event_infos ) > 0) ? $event_infos : MPWEM_Functions::get_all_info( $event_id );
				$event_reg_status          = is_array( $event_infos ) && array_key_exists( 'mep_reg_status', $event_infos ) ? $event_infos['mep_reg_status'] : 'on';
				if ( 'on' !== $event_reg_status ) {
					return;
				}
				$event_recurring			= is_array($event_infos) && array_key_exists( 'mep_enable_recurring', $event_infos ) ? $event_infos['mep_enable_recurring'] : 'no';
				$show_available_seat       = is_array($event_infos) && array_key_exists( 'mep_available_seat', $event_infos ) ? $event_infos['mep_available_seat'] : 'on';
				$_single_event_setting_sec = is_array($event_infos) && array_key_exists( 'single_event_setting_sec', $event_infos ) ? $event_infos['single_event_setting_sec'] : [];
				$single_event_setting_sec  = is_array( $_single_event_setting_sec ) && ! empty( $_single_event_setting_sec ) ? $_single_event_setting_sec : [];
				$hide_seat_status          = is_array($single_event_setting_sec) && array_key_exists( 'mep_event_hide_total_seat_from_details', $single_event_setting_sec ) ? $single_event_setting_sec['mep_event_hide_total_seat_from_details'] : 'no';
				$upcoming_date             = is_array($event_infos) && array_key_exists( 'upcoming_date', $event_infos ) ? $event_infos['upcoming_date'] : '';
				$date                      = $date != '' ? $date : $upcoming_date;
				$date = $event_recurring == 'no' ? $event_infos['event_start_datetime'] : $date;

				if ( $hide_seat_status == 'no' && $date ) {
					if ( ! MPWEM_Functions::has_unlimited_capacity( $event_id ) && (int) MPWEM_Functions::get_total_ticket( $event_id, $date ) <= 0 ) {
						return;
					} ?>
                    <div class="mpwem_seat_status">
						<?php require MPWEM_Functions::template_path( 'layout/seat_status.php' ); ?>
                    </div>
					<?php
				}
			}
			public function mpwem_load_seat_status() {
				if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
					wp_send_json_error( __( 'Invalid nonce!', 'mage-eventpress' ) ); // Prevent unauthorized access
					wp_die();
				}
				$event_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
				if ( ! mep_is_viewable_event( $event_id ) ) {
					wp_die();
				}
				if ( in_array( MPWEM_Global_Function::get_event_mode( $event_id ), array( 'rsvp', 'announcement' ), true ) ) {
					wp_die();
				}
				$date     = isset( $_POST['dates'] ) ? sanitize_text_field( wp_unslash( $_POST['dates'] ) ) : '';
				if ( '' !== $date && strtotime( $date ) === false ) {
					wp_die();
				}
				require MPWEM_Functions::template_path( 'layout/seat_status.php' );
				wp_die();
			}
			public function mpwem_reload_seat_status() {
				if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_admin_nonce' ) ) {
					wp_send_json_error( __( 'Invalid nonce!', 'mage-eventpress' ) ); // Prevent unauthorized access
					die;
				}
				$post_id = isset( $_POST['post_id'] ) ? sanitize_text_field( wp_unslash( $_POST['post_id'] ) ) : '';
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					wp_send_json_error( [ 'message' => __( 'User cannot edit this post', 'mage-eventpress' ) ] );
					die;
				}
				 $date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
				if ( $post_id && $date ) {
					$total_sold      = mep_ticket_type_sold( $post_id, '', $date );
					$total_ticket    = MPWEM_Functions::get_total_ticket( $post_id, $date );
					$total_reserve   = MPWEM_Functions::get_reserve_ticket( $post_id, $date );
					$total_available = $total_ticket - ( $total_sold + $total_reserve );
					$total_available = max( $total_available, 0 );
					// An unlimited ticket type leaves no total: show the infinity sign instead.
					echo esc_html( MPWEM_Functions::has_unlimited_capacity( $post_id ) ? "\u{221E}-" . $total_sold . '-' . $total_reserve . "=\u{221E}" : $total_ticket . '-' . $total_sold . '-' . $total_reserve . '=' . $total_available );
				}
				die();
			}
			/*********************************/
			public function list_thumb( $event_infos ) {
				$event_id = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : 0;
				// Check for custom list thumbnail first (from Gallery Settings)
				$custom_thumbnail_id = get_post_meta( $event_id, 'mep_list_thumbnail', true );
				if ( $custom_thumbnail_id ) {
					// Use custom thumbnail from Gallery Settings
					$thumbnail_url = wp_get_attachment_image_url( $custom_thumbnail_id, 'full' );
				} else {
					// Fall back to featured image
					$thumbnail_url = MPWEM_Global_Function::get_image_url( $event_id, '', 'full' );
				}
				$permalink = get_the_permalink( $event_id );
				$thumb_alt = get_the_title( $event_id );
				?>
                <div class="mep_list_thumb mpwem_style">
					<?php if ( $thumbnail_url ) { ?>
						<img
							class="mep_list_thumb_img"
							src="<?php echo esc_url( $thumbnail_url ); ?>"
							alt="<?php echo esc_attr( $thumb_alt ); ?>"
							loading="lazy"
							decoding="async"
						/>
					<?php } ?>
                    <div data-href="<?php echo esc_url( $permalink ); ?>" data-bg-image="<?php echo esc_url( $thumbnail_url ); ?>"></div>
					<?php do_action( 'mpwem_list_ribbon', $event_id ); ?>
				</div>
				<?php
			}
			public function list_location( $event_infos ) {
				$event_id     = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : 0;
				$address_type = is_array($event_infos) && array_key_exists( 'mep_org_address', $event_infos ) ? $event_infos['mep_org_address'] : '';
				if ( $address_type ) {
					$org_arr  = get_the_terms( $event_id, 'mep_org' );
					if ( is_array( $org_arr ) && ! empty( $org_arr ) ) {
						$org_id   = $org_arr[0]->term_id;
						$location = get_term_meta( $org_id, 'org_location', true );
					} else {
						$location = '';
					}
				} else {
					$location = is_array($event_infos) && array_key_exists( 'mep_location_venue', $event_infos ) ? $event_infos['mep_location_venue'] : '';
				}
				if ( $event_id > 0 && $location ) {
					$location_title      = is_array($event_infos) && array_key_exists( 'location_title', $event_infos ) ? $event_infos['location_title'] : '';
					$icon_setting_sec    = is_array($event_infos) && array_key_exists( 'icon_setting_sec', $event_infos ) ? $event_infos['icon_setting_sec'] : [];
					$icon_setting_sec    = empty( $icon_setting_sec ) && ! is_array( $icon_setting_sec ) ? [] : $icon_setting_sec;
					$event_location_icon = is_array($icon_setting_sec) && array_key_exists( 'mep_event_location_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_location_icon'] : 'mi mi-marker';
					?>
                    <div class="list_content upcomming_location">
                        <span class="<?php echo esc_attr( $event_location_icon ); ?>"></span><?php echo esc_html($location ); ?>
                    </div>
				<?php }
			}
			public function list_organizer( $event_infos ): void { require MPWEM_Functions::template_path( 'layout/list_organizer.php' ); }
			public function list_price( $event_infos ) {
				$event_list_setting_sec = is_array($event_infos) && array_key_exists( 'event_list_setting_sec', $event_infos ) ? $event_infos['event_list_setting_sec'] : [];
				$event_list_setting_sec = empty( $event_list_setting_sec ) && ! is_array( $event_list_setting_sec ) ? [] : $event_list_setting_sec;
				$show_price             = is_array($event_list_setting_sec) && array_key_exists( 'mep_event_price_show', $event_list_setting_sec ) ? $event_list_setting_sec['mep_event_price_show'] : 'yes';
				$event_id_for_mode = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : 0;
				$list_reg_status   = is_array($event_infos) && array_key_exists( 'mep_reg_status', $event_infos ) ? $event_infos['mep_reg_status'] : 'on';
				// Announcement events sell nothing - printing "Price: 0.00" would be wrong -
				// and a cancelled event sells nothing any more. A password protected event
				// stays listed, but its price is behind the password with its tickets.
				if ( $show_price == 'yes' && 'announcement' !== $list_reg_status && ! MPWEM_Global_Function::is_cancelled_event( $event_id_for_mode ) && ! post_password_required( $event_id_for_mode ) ) {
					$event_id         = $event_id_for_mode;
					$ticket_types     = is_array($event_infos) && array_key_exists( 'mep_event_ticket_type', $event_infos ) ? $event_infos['mep_event_ticket_type'] : [];
					$show_price_label = (is_array( $ticket_types ) && sizeof( $ticket_types ) > 1) ? __( 'Price Starts', 'mage-eventpress' ) : __( 'Price:', 'mage-eventpress' );
					?>
                    <div class="list_price">
						<div class="list_price_label"><?php echo esc_html( $show_price_label ) ?></div>
						<?php $list_min_price = MPWEM_Functions::get_min_price( $event_id ); ?>
						<div class="list_price_value"><?php echo wp_kses_post( wc_price( $list_min_price ) . MPWEM_Global_Function::price_suffix( $event_id, $list_min_price ) ); ?></div>
					</div>
					<?php
				}
			}
			public function list_upcoming_date( $event_infos ) {

				

                $event_id                = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : '';
                $event_infos = MPWEM_Functions::get_all_info($event_id);
                $all_dates = MPWEM_Functions::get_dates($event_id);
                $date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
				$recurring_event = is_array($event_infos) && array_key_exists( 'mep_enable_recurring', $event_infos ) ? $event_infos['mep_enable_recurring'] : 'no';
				$upcoming_date = $recurring_event == 'no' ? $event_infos['event_start_date'] : $event_infos['upcoming_date'];
				$start_time = '';
                if ($date_type == 'no' || $date_type == 'yes') {
                    $first_date = is_array($all_dates) && !empty($all_dates) ? current($all_dates) : [];
                    $start_time = is_array($first_date) && array_key_exists('time', $first_date) ? $first_date['time'] : '';
                } else {
                    $date = is_array($all_dates) && !empty($all_dates) ? current($all_dates) : '';
                    $all_times = MPWEM_Functions::get_times($event_id, $all_dates, $date);
                    if (is_array($all_times) && sizeof($all_times) > 0) {
                        $time = current($all_times);
                        $slot_end  = is_array($time) && isset( $time['end']['time'] ) ? $time['end']['time'] : '';
                        $time_info = is_array($time) && array_key_exists( 'start', $time ) ? $time['start'] : [];
                        if (is_array($time_info) && sizeof($time_info) > 0) {
                            $time = is_array($time_info) && array_key_exists( 'time', $time_info ) ? $time_info['time'] : '';
                            if ($time) {
                                $start_time = $date . ' ' . $time;
                            }
                        }
                    }
                }
				if ( $start_time ) {
					$icon_setting_sec        = is_array($event_infos) && array_key_exists( 'icon_setting_sec', $event_infos ) ? $event_infos['icon_setting_sec'] : [];
					$icon_setting_sec        = empty( $icon_setting_sec ) && ! is_array( $icon_setting_sec ) ? [] : $icon_setting_sec;
					$event_date_icon         = is_array($icon_setting_sec) && array_key_exists( 'mep_event_date_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_date_icon'] : 'mi mi-clock';
					$hide_only_end_time_list = self::hide_list_end_time( $event_infos );
					$date_format             = MPWEM_Global_Function::check_time_exit_date( $start_time ) ? 'full' : 'date';
					if ( isset( $first_date ) && is_array( $first_date ) && array_key_exists( 'end', $first_date ) ) {
						// Use the end paired with the same occurrence as $start_time (not the primary event's raw meta),
						// otherwise a "Particular Date" occurrence's start gets shown against an unrelated occurrence's end.
						$end_date_time = $first_date['end'];
						$end_date      = $end_date_time ? date( 'Y-m-d', strtotime( $end_date_time ) ) : '';
						$end_time      = ( $end_date_time && MPWEM_Global_Function::check_time_exit_date( $end_date_time ) ) ? date( 'H:i:s', strtotime( $end_date_time ) ) : '';
					} elseif ( ! empty( $slot_end ) && ! empty( $date ) ) {
						// Repeated events: event_end_date is the last day of the whole series, so pair the
						// shown session with its own time slot's end instead (same day as the session).
						$end_date      = date( 'Y-m-d', strtotime( $date ) );
						$end_time      = $slot_end;
						$end_date_time = $end_date . ' ' . $end_time;
					} else {
						$end_date      = is_array($event_infos) && array_key_exists( 'event_end_date', $event_infos ) ? $event_infos['event_end_date'] : '';
						$end_time      = is_array($event_infos) && array_key_exists( 'event_end_time', $event_infos ) ? $event_infos['event_end_time'] : '';
						$end_date_time = $end_date.' '.$end_time;
					}
					$event_id                = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : '';
					// echo '<pre>'; print_r($event_infos); echo '</pre>';
					?>
                    <div class="list_content upcomming_date_only_only">
                        <span class="<?php echo esc_attr( $event_date_icon ); ?>"></span><?php
							echo esc_html( MPWEM_Global_Function::date_format( $start_time, $date_format, $event_id ) );
							if ( $end_time && $hide_only_end_time_list == 'no' ) {
								if ( strtotime( date( 'Y-m-d', strtotime( $upcoming_date ) ) ) == strtotime( date( 'Y-m-d', strtotime( $end_date ) ) ) ) {
									$end_date_format = 'time';
								} else {
									$end_date_format = MPWEM_Global_Function::check_time_exit_date( $end_time ) ? 'full' : 'date';
								}
								echo ' - ' . esc_html( MPWEM_Global_Function::date_format( $end_date_time, $end_date_format, $event_id ) );
							}
						?>
                    </div>
				<?php }
			}
			/**
			 * "Hide End Time in List" (Event List Settings) for the list-card date lines.
			 *
			 * Read from the saved option itself: the $event_infos these hooks get come from
			 * MPWEM_Functions::get_all_info(), which carries no event_list_setting_sec, so
			 * looking it up there always fell back to "no" and the setting never applied.
			 *
			 * @param array $event_infos Card data; an explicit event_list_setting_sec in it still wins.
			 * @return string 'yes' or 'no'.
			 */
			private static function hide_list_end_time( $event_infos ) {
				$section = is_array( $event_infos ) && isset( $event_infos['event_list_setting_sec'] ) && is_array( $event_infos['event_list_setting_sec'] ) ? $event_infos['event_list_setting_sec'] : [];
				$hide    = array_key_exists( 'mep_event_hide_end_time_list', $section ) ? $section['mep_event_hide_end_time_list'] : MPWEM_Global_Function::get_settings( 'event_list_setting_sec', 'mep_event_hide_end_time_list', 'no' );

				return 'yes' === $hide ? 'yes' : 'no';
			}
			public function list_upcoming_date_only( $event_infos ) {
				$recurring_event = is_array($event_infos) && array_key_exists( 'mep_enable_recurring', $event_infos ) ? $event_infos['mep_enable_recurring'] : 'no';
				$upcoming_date = $recurring_event == 'no' ? $event_infos['event_start_date'] : $event_infos['upcoming_date'];
				if ( $upcoming_date ) {
					$icon_setting_sec        = is_array($event_infos) && array_key_exists( 'icon_setting_sec', $event_infos ) ? $event_infos['icon_setting_sec'] : [];
					$icon_setting_sec        = empty( $icon_setting_sec ) && ! is_array( $icon_setting_sec ) ? [] : $icon_setting_sec;
					$event_date_icon         = is_array($icon_setting_sec) && array_key_exists( 'mep_event_date_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_date_icon'] : 'far fa-calendar-alt';
					$hide_only_end_time_list = self::hide_list_end_time( $event_infos );
					$end_time                = is_array($event_infos) && array_key_exists( 'end_time', $event_infos ) ? $event_infos['end_time'] : '';
					?>
                    <div class="list_content upcomming_date_only">
                        <span class="<?php echo esc_attr( $event_date_icon ); ?>"></span><?php
							echo esc_html( MPWEM_Global_Function::date_format( $upcoming_date ) );
							if ( $end_time && $hide_only_end_time_list == 'no' ) {
								if ( strtotime( date( 'Y-m-d', strtotime( $upcoming_date ) ) ) != strtotime( date( 'Y-m-d', strtotime( $end_time ) ) ) ) {
									echo ' - ' . esc_html( MPWEM_Global_Function::date_format( $end_time ) );
								}
							}
						?>
                    </div>
				<?php }
			}
			public function list_upcoming_time( $event_infos ) {
			$recurring_event = is_array($event_infos) && array_key_exists( 'mep_enable_recurring', $event_infos ) ? $event_infos['mep_enable_recurring'] : 'no';
				$upcoming_date = $recurring_event == 'no' ? $event_infos['event_start_date'] : $event_infos['upcoming_date'];
				if ( $upcoming_date && MPWEM_Global_Function::check_time_exit_date( $upcoming_date ) ) {
					$icon_setting_sec = is_array($event_infos) && array_key_exists( 'icon_setting_sec', $event_infos ) ? $event_infos['icon_setting_sec'] : [];
					$icon_setting_sec = empty( $icon_setting_sec ) && ! is_array( $icon_setting_sec ) ? [] : $icon_setting_sec;
					$time_icon        = is_array($icon_setting_sec) && array_key_exists( 'mep_event_time_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_time_icon'] : 'fas fa-clock';
					$end_time         = is_array($event_infos) && array_key_exists( 'end_time', $event_infos ) ? $event_infos['end_time'] : '';
					?>
                    <div class="list_content upcomming_time_only">
                        <span class="<?php echo esc_attr( $time_icon ); ?>"></span><?php
							echo esc_html( MPWEM_Global_Function::date_format( $upcoming_date, 'time' ) );
							if ( $end_time && MPWEM_Global_Function::check_time_exit_date( $end_time ) && self::hide_list_end_time( $event_infos ) == 'no' ) {
								echo ' - ' . esc_html( MPWEM_Global_Function::date_format( $end_time, 'time' ) );
							}
						?>
                    </div>
				<?php }
			}
			public function list_sort_date( $event_infos ) {
				// Shared with every list template so the grid badge and the list badge
				// can never disagree again - see MPWEM_Global_Function::get_list_display_date().
				$upcoming_date = MPWEM_Global_Function::get_list_display_date( $event_infos );
				if ( $upcoming_date ) {
					?>
                    <div class="mep-ev-start-date">
                        <div class="mep-month"><?php echo esc_html( MPWEM_Global_Function::date_format( $upcoming_date, 'month' ) ); ?></div>

                        <div class="mep-day"><?php echo esc_html( MPWEM_Global_Function::date_format( $upcoming_date, 'day' ) ); ?></div>
                    </div>
				<?php }
			}
			public function list_more_date_button( $event_infos ) {
				$event_id                  = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : 0;
                $price=MPWEM_Functions::get_min_price( $event_id );
                $date    = MPWEM_Functions::get_upcoming_date_time( $event_id );
                $available_seat = MPWEM_Functions::get_total_available_seat( $event_id, $date );
                $all_dates = MPWEM_Functions::get_dates($event_id);
                $today = new DateTime(date('Y-m-d'));
                $next7Days = new DateTime(date('Y-m-d'));
                $next7Days->modify('+7 days');
                $new_date=date('Y-m-d',strtotime($date));
                $checkDate = new DateTime($new_date);
                $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                $start_date_time = new DateTime(date('Y-m-d',strtotime($start_date)));
                $end_date        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_date' );
                $end_time        = MPWEM_Global_Function::get_post_info( $event_id, 'event_end_time' );
                $end_date_time   =  new DateTime(date('Y-m-d',strtotime($end_date)));
                //echo $checkDate;
                //echo $today;
				$_single_event_setting_sec = is_array($event_infos) && array_key_exists( 'single_event_setting_sec', $event_infos ) ? $event_infos['single_event_setting_sec'] : [];
				$single_event_setting_sec  = is_array( $_single_event_setting_sec ) && ! empty( $_single_event_setting_sec ) ? $_single_event_setting_sec : [];
				$hide_date_list            = is_array($single_event_setting_sec) && array_key_exists( 'mep_event_hide_event_schedule_details', $single_event_setting_sec ) ? $single_event_setting_sec['mep_event_hide_event_schedule_details'] : 'no';
				$event_list_setting_sec    = is_array($event_infos) && array_key_exists( 'event_list_setting_sec', $event_infos ) ? $event_infos['event_list_setting_sec'] : [];
				$event_list_setting_sec    = empty( $event_list_setting_sec ) && ! is_array( $event_list_setting_sec ) ? [] : $event_list_setting_sec;
				$show_date_list            = is_array($event_list_setting_sec) && array_key_exists( 'mep_date_list_in_event_listing', $event_list_setting_sec ) ? $event_list_setting_sec['mep_date_list_in_event_listing'] : 'yes';
				$event_list_setting=get_option('event_list_setting_sec');
                $show_msg            = is_array($event_list_setting) && array_key_exists( 'mep_hide_event_list_msg', $event_list_setting ) ? $event_list_setting['mep_hide_event_list_msg'] : 'no';
                if ( is_array( $all_dates ) && sizeof( $all_dates ) > 1 && $hide_date_list == 'no' && $show_date_list == 'yes' ) { ?>
                    <div class="mpwem_style mpwem_list_date_list">
                        <button type="button" data-event-id="<?php echo esc_attr( $event_id ); ?>" class=" mpwem_get_date_list" data-collapse-target="#mpwem_more_date_<?php echo esc_attr( $event_id ); ?>" data-open-text="<?php esc_attr_e( 'Hide Date Lists', 'mage-eventpress' ); ?>" data-close-text="<?php esc_attr_e( 'View More Dates', 'mage-eventpress' ); ?>"><span data-text><?php esc_html_e( 'View More Dates', 'mage-eventpress' ); ?></span> <i class="fas fa-caret-down"></i></button>
                        <div class="date_list_area" data-collapse="#mpwem_more_date_<?php echo esc_attr( $event_id ); ?>"></div>
                    </div>
				<?php }
                else{
                    // "Ending Soon", "Limited stock" or "Add To Calendar" would all invite a
                    // booking; a cancelled card already carries its cancellation notice.
                    if($show_msg=='no' && ! MPWEM_Global_Function::is_cancelled_event( $event_id )){
                    ?>
					<div class="mpwem_status_area">
						<?php
						$date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
						if ( $date_type == 'no') {

                            if($today>=$start_date_time && $end_date_time>=$today){
                                ?>
                                <div class="mpwem_get_status">
                                    <?php echo esc_html__('Happening Now','mage-eventpress'); ?>
                                </div>
                                <?php
                            }

                            elseif($checkDate >= $today && $checkDate <= $next7Days){
								?>
								<div class="mpwem_get_status">
									<i class="mi mi-stopwatch"></i>
									<?php echo esc_html__('Ending Soon','mage-eventpress'); ?>
								</div>
								<?php
							}elseif ($available_seat > 0 && $available_seat < 10) {
								?>
								<div class="mpwem_get_status">
									<i class="mi mi-shopping-cart"></i>
									<?php echo esc_html__('Limited stock','mage-eventpress'); ?>
								</div>
								<?php
							}elseif ($price==0){
								?>
								<div class="mpwem_get_status">
									<?php echo esc_html__('Free','mage-eventpress'); ?>
								</div>
								<?php
							}else{
								?>
								<div class="mpwem_style list_calender">
									<?php
									$hide_calendar_details = MPWEM_Global_Function::get_settings( 'single_event_setting_sec', 'mep_event_hide_calendar_details', 'no' );
									if ( $hide_calendar_details == 'no' ) {
										$event_id  = $event_id ?? 0;
										$all_dates = $all_dates ?? [];
										$all_dates = (is_array( $all_dates ) && sizeof( $all_dates ) > 0) ? $all_dates : MPWEM_Functions::get_dates( $event_id );
										// $date is the upcoming date; one occurrence with its own end, see MPWEM_Functions::get_calendar_occurrence().
										$occurrence = ( is_array( $all_dates ) && sizeof( $all_dates ) > 0 ) ? MPWEM_Functions::get_calendar_occurrence( $event_id, $all_dates, $date ) : [ 'start' => '' ];
										if ( $occurrence['start'] ) {
											$event_date_icon = MPWEM_Global_Function::get_settings( 'icon_setting_sec', 'mep_event_date_icon', 'far fa-calendar' );
											do_action( 'mep_before_add_calendar_button' );
											$links = mep_get_event_calendar_links( $event_id, $occurrence['start'] );
											?>
											<div class="mpwem_get_status_calender mpwem_list_date_list">
												<button type="button" class="mpwem_get_date_list" data-collapse-target="#mpwem_calender_area_<?php echo $event_id; ?>" data-open-text="<?php esc_attr_e( 'Hide Calendar', 'mage-eventpress' ); ?>" data-close-text="<?php esc_attr_e( 'Add To Calendar', 'mage-eventpress' ); ?>">
													<i class="far fa-calendar-plus"></i>&nbsp;&nbsp;
													<span data-text><?php esc_html_e( 'Add To Calendar', 'mage-eventpress' ); ?></span>
													
												</button>
												<div class="calendar-list-area " data-collapse="#mpwem_calender_area_<?php echo $event_id; ?>">
													<div class="_mt_xs_fdColumn">
														<a class="list_calender" href="<?php echo esc_url( $links['google'] ?? '' ); ?>" rel="noopener noreferrer nofollow" target='_blank'> <i class="fab fa-google"></i> <?php esc_html_e( 'Google', 'mage-eventpress' ); ?></a>
														<a class="list_calender" href="<?php echo esc_url( $links['yahoo'] ?? '' ); ?>" rel="noopener noreferrer nofollow" target='_blank'><i class="fab fa-yahoo"></i> <?php esc_html_e( 'Yahoo', 'mage-eventpress' ); ?></a>
														<a class="list_calender" href="<?php echo esc_url( $links['outlook'] ?? '' ); ?>" rel="noopener noreferrer nofollow" target='_blank'><i class="far fa-envelope"></i> <?php esc_html_e( 'Outlook', 'mage-eventpress' ); ?></a>
														<a class="list_calender" href="<?php echo esc_url( mep_get_event_ics_url( $event_id, $occurrence['start'] ) ); ?>" rel="noopener noreferrer" target='_blank'><i class="fab fa-apple"></i> <?php esc_html_e( 'Apple', 'mage-eventpress' ); ?></a>
													</div>
												</div>
											</div>
											<?php
											do_action( 'mep_after_add_calendar_button' );
										}
									}
									?>
								</div>
							<?php
							}
						}
						?>
					</div>
					<?php
                    }
                }
			}
			public function list_hover( $event_infos ) {
				$event_id                 = is_array($event_infos) && array_key_exists( 'event_id', $event_infos ) ? $event_infos['event_id'] : 0;
				$event_list_setting_sec   = is_array($event_infos) && array_key_exists( 'event_list_setting_sec', $event_infos ) ? $event_infos['event_list_setting_sec'] : [];
				$event_list_setting_sec   = empty( $event_list_setting_sec ) && ! is_array( $event_list_setting_sec ) ? [] : $event_list_setting_sec;
				$mep_hide_event_hover_btn = is_array($event_list_setting_sec) && array_key_exists( 'mep_hide_event_hover_btn', $event_list_setting_sec ) ? $event_list_setting_sec['mep_hide_event_hover_btn'] : 'no';
				if ( 'yes' == $mep_hide_event_hover_btn ) {
					$hover_label = ! MPWEM_Global_Function::is_bookable_event( $event_id )
						? __( 'View More', 'mage-eventpress' )
						: ( MPWEM_Global_Function::is_sold_out_event( $event_id ) ? __( 'Sold Out', 'mage-eventpress' ) : __( 'Book Now', 'mage-eventpress' ) );
					?>
                    <div class="item_hover_effect">
                        <a href="<?php echo esc_url( get_the_permalink( $event_id ) ); ?>"><?php echo esc_html( $hover_label ); ?></a>
                    </div>
				<?php }
			}
			public function list_ribbon( $event_id ) {
                $event_infos              		= MPWEM_Functions::get_all_info( $event_id );
				$available                      = is_array($event_infos) && array_key_exists( 'available_seat', $event_infos ) ? $event_infos['available_seat'] : 0;
				$all_dates                      = is_array($event_infos) && array_key_exists( 'all_date', $event_infos ) ? $event_infos['all_date'] : [];
				$reg_status                     = is_array($event_infos) && array_key_exists( 'mep_reg_status', $event_infos ) ? $event_infos['mep_reg_status'] : 'on';
				$event_type                     = is_array($event_infos) && array_key_exists( 'mep_event_type', $event_infos ) ? $event_infos['mep_event_type'] : 'offline';
				$recurring                      = is_array($event_infos) && array_key_exists( 'mep_enable_recurring', $event_infos ) && $event_infos['mep_enable_recurring'] ? $event_infos['mep_enable_recurring'] : 'no';
				$general_setting_sec            = is_array($event_infos) && array_key_exists( 'general_setting_sec', $event_infos ) ? $event_infos['general_setting_sec'] : [];
				$general_setting_sec            = empty( $general_setting_sec ) && ! is_array( $general_setting_sec ) ? [] : $general_setting_sec;
				$sold_out_ribbon                = is_array($general_setting_sec) && array_key_exists( 'mep_show_sold_out_ribbon_list_page', $general_setting_sec ) ? $general_setting_sec['mep_show_sold_out_ribbon_list_page'] : 'no';
				$limited_availability_ribbon    = is_array($general_setting_sec) && array_key_exists( 'mep_show_limited_availability_ribbon', $general_setting_sec ) ? $general_setting_sec['mep_show_limited_availability_ribbon'] : 'no';
				$limited_availability_threshold = is_array($general_setting_sec) && array_key_exists( 'mep_limited_availability_threshold', $general_setting_sec ) ? $general_setting_sec['mep_limited_availability_threshold'] : 5;
				?>
                <div class="mepev-ribbons">
					<?php
						if ( is_array( $all_dates ) && sizeof( $all_dates ) > 0 ) {
							if ( $recurring == 'yes' ) {
								?>
                                <div class='mepev-ribbon multidate'><i class="far fa-calendar-alt"></i> <?php esc_html_e( 'Multi Date', 'mage-eventpress' ); ?></div>
                                <?php
							}
							if ( $recurring == 'everyday' ) {
								?>
                                <div class='mepev-ribbon recurring'><i class="fas fa-history"></i> <?php esc_html_e( 'Recurring', 'mage-eventpress' ); ?></div>

                                <?php
							}
						}
						if ( $event_type == 'online' ) {
							?>
                            <div class='mepev-ribbon online'><i class="fas fa-vr-cardboard"></i> <?php esc_html_e( 'Virtual', 'mage-eventpress' ); ?></div><?php
						} elseif ( $event_type == 'hybrid' ) {
							?>
                            <div class='mepev-ribbon hybrid'><i class="fas fa-random"></i> <?php esc_html_e( 'Hybrid', 'mage-eventpress' ); ?></div><?php
						}

                        $all_dates   = MPWEM_Functions::get_dates( $event_id );
                        $all_times   = MPWEM_Functions::get_times( $event_id, );

                        $upcoming_date                           = MPWEM_Functions::get_upcoming_date_time( $event_id);
                        if ( is_array( $event_infos ) && $recurring == 'no' && array_key_exists( 'event_start_datetime', $event_infos ) ) {
                            $upcoming_date = $event_infos['event_start_datetime'];
                        } elseif ( is_array( $event_infos ) && array_key_exists( 'event_upcoming_datetime', $event_infos ) ) {
                            $upcoming_date = $event_infos['event_upcoming_datetime'];
                        }
                        $total_sold      = mep_ticket_type_sold( $event_id, '', $upcoming_date );
                        $total_ticket    = MPWEM_Functions::get_total_ticket( $event_id, $upcoming_date );
                        $total_reserve   = MPWEM_Functions::get_reserve_ticket( $event_id, $upcoming_date );
                        $total_available = $total_ticket - ( $total_sold + $total_reserve );
                        $available = max( $total_available, 0 );

                        //echo '<pre>';print_r($upcoming_date);echo '</pre>';
                        //echo '<pre>';print_r($available);echo '</pre>';
						$is_undated = MPWEM_Global_Function::is_undated_event( $event_id );
						// A cancelled event is flagged as such, never as sold out or scarce.
						if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
							?>
                            <div class="mepev-ribbon cancelled"><i class="fas fa-ban" aria-hidden="true"></i> <?php esc_html_e( 'Cancelled', 'mage-eventpress' ); ?></div><?php
						} elseif ( $sold_out_ribbon == 'yes' && $reg_status == 'on' && $available <= 0 && ! $is_undated ) {
							?>
                            <div class="mepev-ribbon sold-out"><?php esc_html_e( 'Sold Out', 'mage-eventpress' ); ?></div><?php
						} elseif ( $limited_availability_ribbon == 'yes' && $available > 0 && $available <= $limited_availability_threshold && ! $is_undated ) {
							?>
                            <div class="mepev-ribbon limited-availability"><?php esc_html_e( 'Limited Availability', 'mage-eventpress' ); ?></div><?php
						}
					?>
                </div>
				<?php
			}
			/**
			 * One-line cancellation notice under the title of an event-list card.
			 *
			 * Fired by every templates/list/*.php layout right after the title. A theme
			 * override that predates the hook still shows the "Cancelled" image ribbon
			 * and the "View More" button, and booking stays refused server-side.
			 *
			 * @param int   $event_id    Event post ID.
			 * @param array $event_infos Card data from MPWEM_Functions::get_all_info().
			 */
			public function list_status_notice( $event_id, $event_infos = [] ) {
				if ( ! MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					return;
				}
				$notice = MPWEM_Global_Function::get_cancellation_notice( $event_id );
				?>
                <div class="mpwem_list_cancelled_notice" role="status">
                    <i class="fas fa-ban" aria-hidden="true"></i>
                    <span><?php echo esc_html( $notice['summary'] ); ?></span>
                </div>
				<?php
			}
			/**
			 * Full cancellation notice under the event title on the details page.
			 *
			 * Hooked late on mpwem_title so it follows the title in the Default, Smart and
			 * Virtual layouts. The title-text-only call ($only) is left alone.
			 *
			 * @param int    $event_id Event post ID.
			 * @param string $only     Non-empty when only the title text is wanted.
			 */
			public function cancelled_banner( $event_id, $only = '' ) {
				if ( ! empty( $only ) || ! MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					return;
				}
				if ( ! apply_filters( 'mpwem_show_cancelled_banner', true, $event_id ) ) {
					return;
				}
				self::$cancelled_banner_shown[ (int) $event_id ] = true;
				$cancel_context = 'banner';
				$compact        = false;
				echo '<div class="mpwem_style">';
				require MPWEM_Functions::template_path( 'layout/cancelled_notice.php' );
				echo '</div>';
			}
			/**
			 * Adds mep-event-cancelled to the body of a cancelled event's page, so a theme
			 * can restyle it without knowing the plugin's markup.
			 *
			 * @param array $classes Body classes.
			 * @return array
			 */
			public function cancelled_body_class( $classes ) {
				if ( is_singular( 'mep_events' ) && MPWEM_Global_Function::is_cancelled_event( get_queried_object_id() ) ) {
					$classes[] = 'mep-event-cancelled';
				}
				return $classes;
			}
			/**
			 * Tells search engines the event is cancelled, whatever the SEO tab's
			 * "Event Status" says. Restoring the event brings the saved value back.
			 *
			 * @param array $schema   schema.org/Event graph.
			 * @param int   $event_id Event post ID.
			 * @return array
			 */
			public function cancelled_event_schema( $schema, $event_id ) {
				if ( is_array( $schema ) && ! empty( $schema ) && MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					$schema['eventStatus'] = 'https://schema.org/EventCancelled';
					unset( $schema['previousStartDate'] );
				}
				return $schema;
			}
			public function enqueue_event_status_style() {
				wp_enqueue_style( 'mpwem_event_status', MPWEM_PLUGIN_URL . '/assets/frontend/mpwem_event_status.css', array( 'mep_event_list_modern' ), MPWEM_Dependencies::asset_version( 'assets/frontend/mpwem_event_status.css' ) );
			}

			public function mep_submit_rsvp() {
				$event_id   = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
				// The nonce is bound to the event, so a form printed on one event cannot be
				// replayed against another.
				check_ajax_referer( 'mep_rsvp_nonce_' . $event_id, 'nonce' );

				$name       = isset( $_POST['rsvp_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rsvp_name'] ) ) : '';
				$email      = isset( $_POST['rsvp_email'] ) ? sanitize_email( wp_unslash( $_POST['rsvp_email'] ) ) : '';
				$phone      = isset( $_POST['rsvp_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['rsvp_phone'] ) ) : '';
				$event_date = isset( $_POST['rsvp_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rsvp_date'] ) ) : '';
				$ticket_qty = isset( $_POST['rsvp_qty'] ) ? absint( $_POST['rsvp_qty'] ) : 1;
				$extra_meta = array();
				$form_fields = array();
				if ( ! $event_id || 'mep_events' !== get_post_type( $event_id ) || 'rsvp' !== MPWEM_Global_Function::get_event_mode( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event is not accepting RSVP responses.', 'mage-eventpress' ) ) );
				}
				// Same visibility rule as the WooCommerce path: only a published event, unless
				// the user can edit it and is test-booking a draft or private one.
				if ( ( 'publish' !== get_post_status( $event_id ) && ! current_user_can( 'edit_post', $event_id ) ) || post_password_required( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event is not accepting RSVP responses.', 'mage-eventpress' ) ) );
				}
				// A cancelled event keeps its RSVP mode so it can be restored as it was, but
				// takes no responses while it is cancelled.
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event has been cancelled and is no longer accepting RSVP responses.', 'mage-eventpress' ) ) );
				}
				if ( ! MPWEM_Global_Function::user_can_register_for_event( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event is available for our members. Please log in to continue.', 'mage-eventpress' ) ), 403 );
				}
				// One spelling of the date, on a day the event offers: the duplicate and seat
				// checks below match stored dates with LIKE, and attendees are stored with "T"
				// turned into a space, so another spelling skipped both checks.
				$event_date = MPWEM_Functions::canonical_booking_date( $event_id, $event_date );
				if ( null === $event_date ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Please choose a date offered on the event page.', 'mage-eventpress' ) ) );
				}
				$use_attendee_form = $event_id
					&& 'on' === get_post_meta( $event_id, 'mep_rsvp_use_attendee_form', true )
					&& class_exists( 'MPWEM_Form_Builder' )
					&& method_exists( 'MPWEM_Layout', 'get_rsvp_form_array' );

				if ( $use_attendee_form ) {
					$form_array  = MPWEM_Layout::get_rsvp_form_array( $event_id );
					$use_attendee_form = ! empty( $form_array );
					$field_values = array();
					$reserved_meta = array(
						'ea_name', 'ea_email', 'ea_phone', 'ea_ticket_qty', 'ea_event_name',
						'ea_event_id', 'ea_event_date', 'ea_order_status', 'ea_ticket_no',
						'ea_ticket_type', 'ea_ticket_price', 'ea_ticket_order_amount',
						'ea_payment_method', 'ea_order_id', 'ea_user_id', 'ea_flag',
					);

					foreach ( $form_array as $field ) {
						if ( ! is_array( $field ) || empty( $field['name'] ) || in_array( $field['type'] ?? '', array( 'title', 'file' ), true ) ) {
							continue;
						}

						$field_name = sanitize_key( $field['name'] );
						$raw_value  = isset( $_POST[ $field_name ] ) ? wp_unslash( $_POST[ $field_name ] ) : '';
						$raw_values = is_array( $raw_value ) ? $raw_value : array( $raw_value );
						$values     = array();
						foreach ( $raw_values as $raw_item ) {
							if ( is_scalar( $raw_item ) ) {
								$values[] = 'textarea' === ( $field['type'] ?? '' )
									? sanitize_textarea_field( $raw_item )
									: sanitize_text_field( $raw_item );
							}
						}
						$values = array_values( array_filter( $values, 'strlen' ) );
						$value  = 'checkbox' === ( $field['type'] ?? '' ) ? implode( ', ', $values ) : ( $values[0] ?? '' );
						if ( 'email' === ( $field['type'] ?? '' ) ) {
							$value = sanitize_email( $value );
						} elseif ( 'user_website' === $field_name ) {
							$value = esc_url_raw( $value );
						}

						$field_type = $field['type'] ?? '';
						if ( in_array( $field_type, array( 'select', 'radio', 'checkbox', 'gender', 'vegetarian' ), true ) ) {
							if ( 'gender' === $field_type ) {
								$allowed_values = array( 'Male', 'Female' );
							} elseif ( 'vegetarian' === $field_type ) {
								$allowed_values = array( 'Yes', 'No' );
							} else {
								$allowed_values = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $field['data'] ?? '' ) ) ), 'strlen' ) );
							}
							$selected_values = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
							$selected_values = array_values( array_intersect( $selected_values, $allowed_values ) );
							$value = 'checkbox' === $field_type ? implode( ', ', $selected_values ) : ( $selected_values[0] ?? '' );
						}
						$field_values[ $field_name ] = $value;
					}

					foreach ( $form_array as $field ) {
						if ( ! is_array( $field ) || empty( $field['name'] ) || in_array( $field['type'] ?? '', array( 'title', 'file' ), true ) ) {
							continue;
						}

						$field_name = sanitize_key( $field['name'] );
						$value      = $field_values[ $field_name ] ?? '';
						$is_visible = true;
						if ( ! empty( $field['parent_id'] ) && '' !== (string) ( $field['parent_value'] ?? '' ) ) {
							$parent_value = $field_values[ sanitize_key( $field['parent_id'] ) ] ?? '';
							$is_visible   = in_array( (string) $field['parent_value'], array_map( 'trim', explode( ',', (string) $parent_value ) ), true );
						}
						$is_required = $is_visible && ( ! empty( $field['required'] ) || in_array( $field_name, array( 'user_name', 'user_email' ), true ) );
						if ( $is_required && '' === $value ) {
							/* translators: %s: RSVP field label. */
							wp_send_json_error( array( 'message' => sprintf( esc_html__( '%s is required.', 'mage-eventpress' ), esc_html( $field['label'] ?? $field_name ) ) ) );
						}
						if ( 'email' === ( $field['type'] ?? '' ) && '' !== $value && ! is_email( $value ) ) {
							wp_send_json_error( array( 'message' => esc_html__( 'Please enter a valid email address.', 'mage-eventpress' ) ) );
						}

						if ( 'user_name' === $field_name ) {
							$name = $value;
						} elseif ( 'user_email' === $field_name ) {
							$email = $value;
						} elseif ( 'user_phone' === $field_name ) {
							$phone = $value;
						}

						$d_name = sanitize_key( $field['d_name'] ?? '' );
						if ( $is_visible && $d_name && 0 === strpos( $d_name, 'ea_' ) && ! in_array( $d_name, $reserved_meta, true ) ) {
							$extra_meta[ $d_name ] = $value;
						}
						if ( $is_visible && ! in_array( $field_name, array( 'user_name', 'user_email', 'user_phone' ), true ) ) {
							$form_fields[] = array(
								'label' => sanitize_text_field( $field['label'] ?? $field_name ),
								'value' => $value,
							);
						}
					}
				}

				$ticket_qty = max( 1, min( 10, $ticket_qty ) );

				if ( ! $event_id || empty( $name ) || empty( $email ) || ( ! $use_attendee_form && empty( $phone ) ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Please fill out all required fields.', 'mage-eventpress' ) ) );
				}

				if ( ! is_email( $email ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Please enter a valid email address.', 'mage-eventpress' ) ) );
				}

				// Prevent duplicate RSVP for the same event date with the same email
				$existing_args = array(
					'post_type'      => 'mep_rsvp_responses',
					'posts_per_page' => 1,
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'     => 'ea_event_id',
							'value'   => $event_id,
							'compare' => '='
						),
						array(
							'key'     => 'ea_email',
							'value'   => $email,
							'compare' => '='
						),
						array(
							'key'     => 'ea_order_status',
							'value'   => 'completed',
							'compare' => '='
						)
					)
				);
				if ( ! empty( $event_date ) ) {
					$existing_args['meta_query'][] = array(
						'key'     => 'ea_event_date',
						'value'   => $event_date,
						'compare' => 'LIKE'
					);
				}
				$existing_query = new WP_Query( $existing_args );
				if ( $existing_query->have_posts() ) {
					wp_send_json_error( array( 'message' => esc_html__( 'You have already submitted an RSVP for this event.', 'mage-eventpress' ) ) );
				}

				// Capacity Check
				$event_global_qty_status = get_post_meta( $event_id, 'enable_global_qty', true );
				if ( $event_global_qty_status === 'on' ) {
					$gq_type  = get_post_meta( $event_id, 'mep_gq_type', true ) ?: 'global';
					$capacity = 0;
					if ( $gq_type === 'global' ) {
						$capacity = intval( get_post_meta( $event_id, 'mep_gq_total_seat', true ) );
					} else {
						$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ?: 'no';
						if ( $recurring === 'yes' && $event_date ) {
							$start_date      = get_post_meta( $event_id, 'event_start_date', true );
							$start_time      = get_post_meta( $event_id, 'event_start_time', true );
							$start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
							if ( strtotime( $event_date ) == strtotime( $start_date_time ) ) {
								$capacity = intval( get_post_meta( $event_id, 'event_date_gq', true ) );
							} else {
								$more_dates = get_post_meta( $event_id, 'mep_event_more_date', true ) ?: array();
								if ( is_array( $more_dates ) && count( $more_dates ) > 0 ) {
									foreach ( $more_dates as $more_date ) {
										$more_start_date      = isset( $more_date['event_more_start_date'] ) ? $more_date['event_more_start_date'] : '';
										$more_start_time      = isset( $more_date['event_more_start_time'] ) ? $more_date['event_more_start_time'] : '';
										$more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
										if ( strtotime( $event_date ) == strtotime( $more_start_date_time ) ) {
											$capacity = isset( $more_date['event_date_gq_md'] ) ? intval( $more_date['event_date_gq_md'] ) : 0;
											break;
										}
									}
								}
							}
						}
					}

					if ( $capacity > 0 ) {
						// Sum up the sold seats
						$sold_args = array(
							'post_type'      => 'mep_rsvp_responses',
							'posts_per_page' => -1,
							'meta_query'     => array(
								'relation' => 'AND',
								array(
									'key'     => 'ea_event_id',
									'value'   => $event_id,
									'compare' => '='
								),
								array(
									'key'     => 'ea_order_status',
									'value'   => 'completed',
									'compare' => '='
								)
							)
						);
						if ( ! empty( $event_date ) ) {
							$sold_args['meta_query'][] = array(
								'key'     => 'ea_event_date',
								'value'   => $event_date,
								'compare' => 'LIKE'
							);
						}
						$sold_query = new WP_Query( $sold_args );
						$total_sold = 0;
						foreach ( $sold_query->posts as $attendee ) {
							$qty = get_post_meta( $attendee->ID, 'ea_ticket_qty', true );
							$total_sold += $qty ? intval( $qty ) : 1;
						}

						$available_seats = $capacity - $total_sold;
						if ( $available_seats <= 0 ) {
							wp_send_json_error( array( 'message' => esc_html__( 'Sorry, this event is fully booked.', 'mage-eventpress' ) ) );
						}
						if ( $ticket_qty > $available_seats ) {
							wp_send_json_error( array( 'message' => sprintf( esc_html__( 'Only %d seats are remaining.', 'mage-eventpress' ), $available_seats ) ) );
						}
					}
				}

				$user_info = array(
					'user_name'       => $name,
					'user_email'      => $email,
					'user_phone'      => $phone,
					'user_event_date' => $event_date,
					'user_ticket_qty' => $ticket_qty,
				);

				if ( $form_fields ) {
					$extra_meta['_mep_rsvp_form_fields'] = $form_fields;
				}

				$attendee_id = mep_rsvp_attendee_create( $event_id, $user_info, $extra_meta );

				if ( $attendee_id ) {
					// Send confirmation email
					if ( function_exists( 'mep_event_confirmation_email_sent' ) ) {
						mep_event_confirmation_email_sent( $event_id, $email, 0, $attendee_id );
					}
					wp_send_json_success( array( 'message' => esc_html__( 'RSVP submitted successfully!', 'mage-eventpress' ) ) );
				} else {
					wp_send_json_error( array( 'message' => esc_html__( 'Failed to submit RSVP. Please try again.', 'mage-eventpress' ) ) );
				}
			}
			/**
			 * Store an enquiry ("query") submitted from an Announcement-mode event.
			 *
			 * Saves a mep_event_enquiry post (listed under Events -> Enquiries) and emails
			 * the per-event recipient, falling back to the site admin address.
			 */
			public function mep_submit_enquiry() {
				check_ajax_referer( 'mep_enquiry_nonce', 'nonce' );

				$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
				$name     = isset( $_POST['enquiry_name'] ) ? sanitize_text_field( wp_unslash( $_POST['enquiry_name'] ) ) : '';
				$email    = isset( $_POST['enquiry_email'] ) ? sanitize_email( wp_unslash( $_POST['enquiry_email'] ) ) : '';
				$phone    = isset( $_POST['enquiry_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['enquiry_phone'] ) ) : '';
				$subject  = isset( $_POST['enquiry_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['enquiry_subject'] ) ) : '';
				$message  = isset( $_POST['enquiry_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['enquiry_message'] ) ) : '';
				// Honeypot - only a bot fills a field that is hidden from the page.
				$honeypot = isset( $_POST['enquiry_website'] ) ? trim( (string) wp_unslash( $_POST['enquiry_website'] ) ) : '';

				if ( ! $event_id || 'mep_events' !== get_post_type( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event is no longer available.', 'mage-eventpress' ) ) );
				}
				// Same visibility rules as RSVP. The nonce is shared by every event, so it
				// says nothing about whether this one may be enquired about.
				if ( ( 'publish' !== get_post_status( $event_id ) && ! current_user_can( 'edit_post', $event_id ) )
					|| post_password_required( $event_id )
					|| ! MPWEM_Global_Function::user_can_register_for_event( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'This event is no longer available.', 'mage-eventpress' ) ) );
				}
				if ( '' !== $honeypot ) {
					// Answer as if it worked so the bot has nothing to tune against.
					wp_send_json_success( array( 'message' => esc_html__( 'Thank you! Your enquiry has been sent.', 'mage-eventpress' ) ) );
				}
				if ( 'announcement' !== MPWEM_Global_Function::get_event_mode( $event_id ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Enquiries are not accepted for this event.', 'mage-eventpress' ) ) );
				}
				$enquiry_status = get_post_meta( $event_id, 'mep_enquiry_status', true );
				if ( '' !== $enquiry_status && 'on' !== $enquiry_status ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Enquiries are not accepted for this event.', 'mage-eventpress' ) ) );
				}
				if ( '' === $name || '' === $email || '' === $message ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Please fill out all required fields.', 'mage-eventpress' ) ) );
				}
				if ( ! is_email( $email ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Please enter a valid email address.', 'mage-eventpress' ) ) );
				}

				// Light flood control: one address may not spam the same event.
				$recent = new WP_Query( array(
					'post_type'      => 'mep_event_enquiry',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'date_query'     => array( array( 'after' => '1 minute ago' ) ),
					'meta_query'     => array(
						'relation' => 'AND',
						array( 'key' => 'mep_enquiry_event_id', 'value' => $event_id, 'compare' => '=' ),
						array( 'key' => 'mep_enquiry_email', 'value' => $email, 'compare' => '=' ),
					),
				) );
				if ( $recent->have_posts() ) {
					wp_send_json_error( array( 'message' => esc_html__( 'You have just sent an enquiry for this event. Please wait a moment before sending another.', 'mage-eventpress' ) ) );
				}

				$event_title = get_the_title( $event_id );
				if ( '' === $subject ) {
					/* translators: %s: event name. */
					$subject = sprintf( __( 'Enquiry about %s', 'mage-eventpress' ), $event_title );
				}

				$enquiry_id = wp_insert_post( array(
					'post_type'    => 'mep_event_enquiry',
					'post_status'  => 'publish',
					/* translators: 1: sender name, 2: event name. */
					'post_title'   => sprintf( __( '%1$s - %2$s', 'mage-eventpress' ), $name, $event_title ),
					'post_content' => '',
				), true );

				if ( is_wp_error( $enquiry_id ) || ! $enquiry_id ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Your enquiry could not be sent. Please try again.', 'mage-eventpress' ) ) );
				}

				update_post_meta( $enquiry_id, 'mep_enquiry_event_id', $event_id );
				update_post_meta( $enquiry_id, 'mep_enquiry_name', $name );
				update_post_meta( $enquiry_id, 'mep_enquiry_email', $email );
				update_post_meta( $enquiry_id, 'mep_enquiry_phone', $phone );
				update_post_meta( $enquiry_id, 'mep_enquiry_subject', $subject );
				update_post_meta( $enquiry_id, 'mep_enquiry_message', $message );
				update_post_meta( $enquiry_id, 'mep_enquiry_status_flag', 'new' );

				$recipient = MPWEM_Global_Function::get_enquiry_recipient( $event_id );
				if ( $recipient ) {
					$headers = array(
						'Content-Type: text/html; charset=UTF-8',
						'Reply-To: ' . $name . ' <' . $email . '>',
					);
					$email_body = $this->mep_build_enquiry_email_html( $event_id, $event_title, $name, $email, $phone, $subject, $message );
					wp_mail(
						apply_filters( 'mpwem_enquiry_email_recipient', $recipient, $event_id, $enquiry_id ),
						apply_filters( 'mpwem_enquiry_email_subject', $subject, $event_id, $enquiry_id ),
						apply_filters( 'mpwem_enquiry_email_body', $email_body, $event_id, $enquiry_id ),
						$headers
					);
				}

				do_action( 'mpwem_after_enquiry_submitted', $enquiry_id, $event_id );

				$labels = MPWEM_Global_Function::get_enquiry_labels( $event_id );
				wp_send_json_success( array( 'message' => esc_html( $labels['mep_enquiry_success_msg'] ) ) );
			}
			/**
			 * Branded HTML notification for a submitted enquiry, styled with the
			 * site's own MagePeople theme color (style_setting_sec.mpev_primary_color)
			 * so it reads as part of the same product rather than a generic system email.
			 */
			private function mep_build_enquiry_email_html( $event_id, $event_title, $name, $email, $phone, $subject, $message ) {
				$accent      = MPWEM_Global_Function::get_style_settings( 'mpev_primary_color', '#6046FF' );
				$accent_tint = $this->mep_enquiry_email_tint( $accent, 0.08 );
				$event_url   = get_permalink( $event_id );
				$site_name   = get_bloginfo( 'name' );
				$phone_out   = '' !== $phone ? $phone : __( '(not given)', 'mage-eventpress' );
				$sent_at     = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );

				$row = function ( $label, $value_html ) {
					return '<tr>'
						. '<td style="padding:9px 0;color:#6b7280;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;width:110px;vertical-align:top;">' . esc_html( $label ) . '</td>'
						. '<td style="padding:9px 0;color:#111827;font-size:14px;line-height:1.5;">' . $value_html . '</td>'
						. '</tr>';
				};

				$rows  = $row( __( 'Name', 'mage-eventpress' ), esc_html( $name ) );
				$rows .= $row( __( 'Email', 'mage-eventpress' ), '<a href="' . esc_url( 'mailto:' . $email ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;">' . esc_html( $email ) . '</a>' );
				$rows .= $row( __( 'Phone', 'mage-eventpress' ), esc_html( $phone_out ) );
				$rows .= $row( __( 'Subject', 'mage-eventpress' ), esc_html( $subject ) );

				$body  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . esc_html( $subject ) . '</title></head>';
				$body .= '<body style="margin:0;padding:0;background:#f3f4f6;-webkit-text-size-adjust:100%;">';
				$body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:32px 16px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;"><tr><td align="center">';
				$body .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 16px rgba(17,24,39,0.08);">';

				// Header band — plugin accent color.
				$body .= '<tr><td style="background:' . esc_attr( $accent ) . ';padding:26px 32px;">'
					. '<span style="display:block;color:#ffffff;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;opacity:.85;">' . esc_html__( 'New Event Enquiry', 'mage-eventpress' ) . '</span>'
					. '<span style="display:block;margin-top:6px;color:#ffffff;font-size:20px;font-weight:600;line-height:1.4;">' . esc_html( $event_title ) . '</span>'
					. '</td></tr>';

				// Intro + details card.
				$body .= '<tr><td style="padding:28px 32px 8px;">'
					. '<p style="margin:0 0 20px;color:#374151;font-size:14px;line-height:1.6;">' . esc_html__( 'Someone submitted an enquiry through your event page. Here are the details:', 'mage-eventpress' ) . '</p>'
					. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . esc_attr( $accent_tint ) . ';border-radius:10px;"><tr><td style="padding:18px 22px;">'
					. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>'
					. '</td></tr></table>'
					. '</td></tr>';

				// Message quote block.
				$body .= '<tr><td style="padding:20px 32px 8px;">'
					. '<span style="display:block;margin:0 0 8px;color:#6b7280;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;">' . esc_html__( 'Message', 'mage-eventpress' ) . '</span>'
					. '<div style="border-left:3px solid ' . esc_attr( $accent ) . ';background:#f9fafb;border-radius:0 8px 8px 0;padding:14px 18px;color:#1f2937;font-size:14px;line-height:1.65;">' . nl2br( esc_html( $message ) ) . '</div>'
					. '</td></tr>';

				// CTA button.
				$body .= '<tr><td style="padding:26px 32px 30px;">'
					. '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:8px;background:' . esc_attr( $accent ) . ';">'
					. '<a href="' . esc_url( 'mailto:' . $email . '?subject=' . rawurlencode( __( 'Re:', 'mage-eventpress' ) . ' ' . $subject ) ) . '" style="display:inline-block;padding:12px 24px;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;border-radius:8px;">' . esc_html__( 'Reply to Sender', 'mage-eventpress' ) . '</a>'
					. '</td></tr></table>';
				if ( $event_url ) {
					$body .= '<p style="margin:14px 0 0;"><a href="' . esc_url( $event_url ) . '" style="color:' . esc_attr( $accent ) . ';font-size:13px;text-decoration:none;">' . esc_html__( 'View event page →', 'mage-eventpress' ) . '</a></p>';
				}
				$body .= '</td></tr>';

				// Footer.
				$body .= '<tr><td style="padding:18px 32px;background:#f9fafb;border-top:1px solid #e5e7eb;">'
					/* translators: 1: site name, 2: date/time. */
					. '<p style="margin:0;color:#9ca3af;font-size:12px;line-height:1.5;">' . sprintf( esc_html__( 'Sent via the enquiry form on %1$s on %2$s.', 'mage-eventpress' ), esc_html( $site_name ), esc_html( $sent_at ) ) . '</p>'
					. '</td></tr>';

				$body .= '</table></td></tr></table></body></html>';

				return $body;
			}
			/**
			 * Tint a hex color toward white for a soft, brand-matched card background
			 * (rgba mixing keeps this readable across email clients, unlike CSS color-mix()).
			 */
			private function mep_enquiry_email_tint( $hex, $alpha ) {
				$hex = ltrim( (string) $hex, '#' );
				if ( 3 === strlen( $hex ) ) {
					$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
				}
				if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
					$hex = '6046FF';
				}
				$r = hexdec( substr( $hex, 0, 2 ) );
				$g = hexdec( substr( $hex, 2, 2 ) );
				$b = hexdec( substr( $hex, 4, 2 ) );
				return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alpha . ')';
			}
			public function flush_meta_value_transients() {
				MPWEM_Query::flush_post_meta_value_cache();
			}
	}
	new MPWEM_Hooks();
}
