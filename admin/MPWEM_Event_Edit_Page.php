<?php
/*
 * @Author      mage-people.com
 */

if (! defined('ABSPATH')) {
	die;
}

if (! class_exists('MPWEM_Event_Edit_Page')) {
	/**
	 * Event edit page controller.
	 */
	class MPWEM_Event_Edit_Page
	{
		private const POST_TYPE = 'mep_events';
		private const PAGE_SLUG = 'mpwem_event_edit';
		private const NONCE_ACTION_SAVE = 'mpwem_event_edit_save';
		private const NONCE_ACTION_CREATE = 'mpwem_event_edit_create';
		private const NONCE_ACTION_SWITCH = 'mpwem_switch_event_editor';
		private const CLASSIC_BYPASS_QUERY = 'mpwem_classic';
		private const EVENT_MODE_META_KEY = '_mpwem_event_edit_mode';

		public function __construct()
		{
			add_action('admin_menu', [$this, 'register_menu'], 80);
			add_action('load-post.php', [$this, 'maybe_redirect_edit_screen']);
			add_action('load-post-new.php', [$this, 'maybe_redirect_new_screen']);
			add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
			add_action('admin_head', [$this, 'hide_menu_styles']);
			add_filter('admin_body_class', [$this, 'admin_body_class']);
			add_action('admin_post_mpwem_event_edit_save', [$this, 'handle_save']);
			add_action('wp_ajax_mpwem_event_edit_create', [$this, 'ajax_create_draft']);
			add_action('wp_ajax_mpwem_add_event_taxonomy_term', [$this, 'ajax_add_event_taxonomy_term']);
			add_filter('get_edit_post_link', [$this, 'filter_edit_post_link'], 20, 3);
			add_filter('post_row_actions', [$this, 'filter_row_actions'], 20, 2);
			add_filter('page_row_actions', [$this, 'filter_row_actions'], 20, 2);
			add_filter('parent_file', [$this, 'filter_parent_file']);
			add_filter('submenu_file', [$this, 'filter_submenu_file'], 10, 2);
			add_filter('admin_title', [$this, 'filter_admin_title'], 10, 2);
			add_action('admin_post_mpwem_switch_event_editor', [$this, 'handle_editor_switch']);
			add_action('admin_footer', [$this, 'render_classic_switch_title_button']);
			add_action('mpwem_classic_editor_topbar', [$this, 'render_classic_editor_topbar_switch']);
		}

		public function register_menu(): void
		{
			add_submenu_page(
				'edit.php?post_type=' . self::POST_TYPE,
				esc_html__('Event Edit Page', 'mage-eventpress'),
				esc_html__('Event Edit Page', 'mage-eventpress'),
				'edit_posts',
				self::PAGE_SLUG,
				[$this, 'render_page']
			);
		}

		public function hide_menu_styles(): void
		{
?>
			<style>
				#adminmenu a[href="edit.php?post_type=mep_events&page=<?php echo esc_attr(self::PAGE_SLUG); ?>"] {
					display: none !important;
				}
			</style>
		<?php
		}

		/**
		 * Filters the parent menu item for the custom edit screen.
		 *
		 * @param string $parent_file Parent menu slug.
		 * @return string
		 */
		public function filter_parent_file($parent_file)
		{
			if (! $this->is_edit_screen()) {
				return $parent_file;
			}
			return 'edit.php?post_type=' . self::POST_TYPE;
		}

		/**
		 * Filters the highlighted submenu item for the custom edit screen.
		 *
		 * @param string $submenu_file Submenu slug.
		 * @param string $parent_file  Parent menu slug.
		 * @return string
		 */
		public function filter_submenu_file($submenu_file, $parent_file = '')
		{
			unset($parent_file);

			if (! $this->is_edit_screen()) {
				return $submenu_file;
			}
			return 'mep_event_lists';
		}

		public function admin_body_class($classes)
		{
			if (! $this->is_edit_screen()) {
				return $classes;
			}
			return $classes . ' mpwem-event-wizard-screen';
		}

		/**
		 * Filters the admin browser tab title for the custom event edit screen.
		 *
		 * @param string $admin_title Full admin title.
		 * @param string $title       Current page title.
		 * @return string
		 */
		public function filter_admin_title($admin_title, $title)
		{
			if (! $this->is_edit_screen()) {
				return $admin_title;
			}

			$post_id = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
			$post    = $post_id ? get_post($post_id) : null;

			$screen_title = $post_id && $post ? $post->post_title : __('Create Event', 'mage-eventpress');
			if ($post_id && '' === trim((string) $screen_title)) {
				$screen_title = sprintf(__('Edit Event #%d', 'mage-eventpress'), $post_id);
			}

			return str_replace($title, $screen_title, $admin_title);
		}

		private function is_edit_screen(): bool
		{
			return is_admin()
				&& isset($_GET['page'])
				&& sanitize_key(wp_unslash($_GET['page'])) === self::PAGE_SLUG;
		}

		private function is_classic_bypass(): bool
		{
			return isset($_GET[self::CLASSIC_BYPASS_QUERY]) && (string) wp_unslash($_GET[self::CLASSIC_BYPASS_QUERY]) === '1';
		}

		private function get_default_edit_mode(): string
		{
			$mode = function_exists('mep_get_option')
				? mep_get_option('mep_event_edit_page_mode', 'general_setting_sec', 'modern')
				: 'modern';

			return in_array($mode, ['modern', 'classic'], true) ? $mode : 'modern';
		}

		private function get_edit_mode(int $post_id = 0): string
		{
			if ($post_id > 0) {
				$mode = get_post_meta($post_id, self::EVENT_MODE_META_KEY, true);

				if (in_array($mode, ['modern', 'classic'], true)) {
					return $mode;
				}
			}

			return $this->get_default_edit_mode();
		}

		private function is_modern_mode_enabled(int $post_id = 0): bool
		{
			return $this->get_edit_mode($post_id) === 'modern';
		}

		private function set_event_edit_mode(int $post_id, string $mode): void
		{
			if ($post_id <= 0 || ! current_user_can('edit_post', $post_id)) {
				return;
			}

			if (! in_array($mode, ['modern', 'classic'], true)) {
				return;
			}

			update_post_meta($post_id, self::EVENT_MODE_META_KEY, $mode);
		}

		/**
		 * Builds the custom edit page URL.
		 *
		 * @param int    $post_id  Event post ID.
		 * @param string $step_key Wizard step key.
		 * @return string
		 */
		private function edit_url(int $post_id = 0, string $step_key = 'basic'): string
		{
			$base = admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=' . self::PAGE_SLUG);
			$step = sanitize_key($step_key) ?: 'basic';
			if ($post_id > 0) {
				return $base . '&event_id=' . $post_id . '#/events/edit/' . $post_id . '/' . $step;
			}
			return $base . '#/events/new/' . $step;
		}

		/**
		 * Checks whether the current user can manage events in the custom UI.
		 *
		 * @return bool
		 */
		private function can_manage_events(): bool
		{
			return current_user_can('edit_posts') || current_user_can('manage_woocommerce');
		}

		/**
		 * Gets a stable asset version for the given plugin-relative file.
		 *
		 * @param string $relative_path Asset path relative to the plugin root.
		 * @return string
		 */
		private function get_asset_version(string $relative_path): string
		{
			$asset_path = trailingslashit(MPWEM_PLUGIN_DIR) . ltrim($relative_path, '/');

			if (file_exists($asset_path)) {
				$filemtime = filemtime($asset_path);

				if (false !== $filemtime) {
					return (string) $filemtime;
				}
			}

			return '1.0.0';
		}

		/**
		 * Gets the classic post editor URL for an event.
		 *
		 * @param int $post_id Event post ID.
		 * @return string
		 */
		private function get_classic_edit_url(int $post_id): string
		{
			return admin_url(
				sprintf(
					'post.php?post=%d&action=edit&%s=1',
					$post_id,
					self::CLASSIC_BYPASS_QUERY
				)
			);
		}

		private function get_modern_edit_url(int $post_id = 0): string
		{
			if ($post_id > 0) {
				$post = get_post($post_id);

				if ($post instanceof WP_Post && $post->post_type === self::POST_TYPE) {
					return $this->edit_url($post_id, 'basic');
				}
			}

			return admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=' . self::PAGE_SLUG);
		}

		private function get_editor_switch_url(string $mode, int $post_id = 0): string
		{
			$args = [
				'action' => 'mpwem_switch_event_editor',
				'mode'   => $mode,
			];

			if ($post_id > 0) {
				$args['post_id'] = $post_id;
			}

			return wp_nonce_url(
				add_query_arg($args, admin_url('admin-post.php')),
				self::NONCE_ACTION_SWITCH
			);
		}

		private function is_classic_event_post_screen(): bool
		{
			if (! is_admin() || $this->is_edit_screen()) {
				return false;
			}

			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if (! $screen) {
				return false;
			}

			if ($screen->base !== 'post' || $screen->post_type !== self::POST_TYPE) {
				return false;
			}

			if (method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) {
				return false;
			}

			return true;
		}

		private function get_taxonomy_terms(string $taxonomy): array
		{
			if (! taxonomy_exists($taxonomy)) {
				return [];
			}

			$terms = get_terms(
				[
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				]
			);

			if (is_wp_error($terms) || ! is_array($terms)) {
				return [];
			}

			return $terms;
		}

		private function get_selected_term_ids(int $post_id, string $taxonomy): array
		{
			$terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
			if (is_wp_error($terms) || ! is_array($terms)) {
				return [];
			}

			return array_map('absint', $terms);
		}

		private function get_selected_tag_names(int $post_id): array
		{
			$terms = wp_get_post_terms($post_id, 'mep_tag', ['fields' => 'names']);
			if (is_wp_error($terms) || ! is_array($terms)) {
				return [];
			}

			return array_values(array_filter(array_map('sanitize_text_field', $terms)));
		}

		/**
		 * Creates a draft event used by the custom wizard flow.
		 *
		 * @return int|\WP_Error
		 */
		private function create_draft_event()
		{
			$post_id = wp_insert_post(
				[
					'post_type'   => self::POST_TYPE,
					'post_status' => 'auto-draft',
					'post_title'  => '',
				],
				true
			);

			if (! is_wp_error($post_id) && $post_id > 0) {
				update_post_meta((int) $post_id, 'mpwem_show_mm', 'off');
				update_post_meta((int) $post_id, 'min_qty_all_must', 'off');
			}

			return $post_id;
		}

		private function render_taxonomy_field(string $id, string $label, string $taxonomy, array $terms, array $selected_ids, string $help = '', string $manage_label = '', bool $allow_ajax_add = false): void
		{
			$manage_url = admin_url('edit-tags.php?taxonomy=' . rawurlencode($taxonomy) . '&post_type=' . self::POST_TYPE);
			$manage_text = $manage_label ?: __('Manage terms', 'mage-eventpress');
			$quick_add_panel_id = $id . '_quick_add';
			?>
			<div class="mpwem-taxonomy-card__field">
				<div class="mpwem-field">
					<span class="mpwem-field__label"><?php echo esc_html($label); ?></span>
					<div class="mpwem-taxonomy-checklist" id="<?php echo esc_attr($id); ?>">
						<?php foreach ($terms as $term) : ?>
							<label class="mpwem-taxonomy-checklist__item">
								<input
									type="checkbox"
									data-no-mpwem-switch="1"
									name="<?php echo esc_attr($taxonomy); ?>[]"
									value="<?php echo esc_attr((string) $term->term_id); ?>"
									<?php checked(in_array((int) $term->term_id, $selected_ids, true)); ?> />
								<span class="mpwem-taxonomy-checklist__label"><?php echo esc_html($term->name); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
				<?php if ($allow_ajax_add) : ?>
					<div class="mpwem-taxonomy-create" id="<?php echo esc_attr($quick_add_panel_id); ?>" data-taxonomy-create-form data-taxonomy="<?php echo esc_attr($taxonomy); ?>" data-taxonomy-create-panel hidden>
						<div class="mpwem-taxonomy-create__head">
							<h3><?php printf(esc_html__('Quick Add %s', 'mage-eventpress'), esc_html($label)); ?></h3>
							<p><?php printf(esc_html__('Create a new %s here and attach it to this event instantly.', 'mage-eventpress'), esc_html(strtolower($label))); ?></p>
						</div>
						<label class="screen-reader-text" for="<?php echo esc_attr($id); ?>_new_term"><?php printf(esc_html__('Add new %s', 'mage-eventpress'), esc_html($label)); ?></label>
						<div class="mpwem-taxonomy-create__controls">
							<input
								id="<?php echo esc_attr($id); ?>_new_term"
								type="text"
								class="mpwem-input mpwem-taxonomy-create__input"
								name="term_name"
								placeholder="<?php printf(esc_attr__('Add new %s', 'mage-eventpress'), esc_attr(strtolower($label))); ?>"
								autocomplete="off" />
							<button type="button" class="button button-secondary mpwem-taxonomy-create__button">
								<?php esc_html_e('Add New', 'mage-eventpress'); ?>
							</button>
						</div>
						<p class="mpwem-taxonomy-create__message" data-taxonomy-create-message aria-live="polite"></p>
					</div>
				<?php endif; ?>
				<div class="mpwem-taxonomy-card__meta">
					<?php if ($help) : ?>
						<p class="mpwem-taxonomy-card__help"><?php echo esc_html($help); ?></p>
					<?php endif; ?>
					<a class="mpwem-taxonomy-card__manage-link" href="<?php echo esc_url($manage_url); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-external" aria-hidden="true"></span>
						<span><?php echo esc_html($manage_text); ?></span>
					</a>
				</div>
			</div>
			<?php
		}

		private function render_setting_toggle_field(string $name, string $label, bool $checked, string $help = '', string $value = 'on'): void
		{
			?>
			<div class="mpwem-event-setting-card__item">
				<div class="mpwem-event-setting-card__item-head">
					<div class="mpwem-event-setting-card__copy">
						<h3><?php echo esc_html($label); ?></h3>
						<?php if ($help) : ?>
							<p><?php echo esc_html($help); ?></p>
						<?php endif; ?>
					</div>
					<label class="mpwem-event-setting-card__switch">
						<input type="checkbox" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>" data-no-mpwem-switch="1" <?php checked($checked); ?> />
						<span class="mpwem-event-setting-card__switch-ui" aria-hidden="true"></span>
					</label>
				</div>
			</div>
			<?php
		}

		private function render_setting_roles_field(array $selected_roles, bool $is_active): void
		{
			$editable_roles = get_editable_roles();
			?>
			<div class="mpwem-event-setting-card__item mpwem-event-setting-card__item--roles <?php echo esc_attr($is_active ? 'mActive' : ''); ?>" data-collapse="#mep_member_only_event">
				<div class="mpwem-event-setting-card__copy">
					<h3><?php esc_html_e('Allowed User Roles', 'mage-eventpress'); ?></h3>
					<p><?php esc_html_e('Choose which logged-in roles can access this member-only event.', 'mage-eventpress'); ?></p>
				</div>
				<div class="mpwem-taxonomy-checklist mpwem-taxonomy-checklist--roles">
					<label class="mpwem-taxonomy-checklist__item">
						<input type="checkbox" data-no-mpwem-switch="1" name="mep_member_only_user_role[]" value="all" <?php checked(in_array('all', $selected_roles, true)); ?> />
						<span class="mpwem-taxonomy-checklist__label"><?php esc_html_e('Any Logged-in User', 'mage-eventpress'); ?></span>
					</label>
					<?php foreach ($editable_roles as $role => $details) : ?>
						<label class="mpwem-taxonomy-checklist__item">
							<input type="checkbox" data-no-mpwem-switch="1" name="mep_member_only_user_role[]" value="<?php echo esc_attr($role); ?>" <?php checked(in_array($role, $selected_roles, true)); ?> />
							<span class="mpwem-taxonomy-checklist__label"><?php echo esc_html(translate_user_role($details['name'])); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		}

		private function is_waitlist_addon_active(): bool
		{
			// The Waitlist addon now ships bundled inside mage-eventpress-pro/lib
			// (merged from the old standalone plugin), so it no longer appears in
			// is_plugin_active() by its old plugin file path. Detect the bundled
			// build via a function it unconditionally defines when loaded, and
			// keep the legacy check as a fallback for a genuine standalone install.
			if (function_exists('mepw_get_waitlist_status')) {
				return true;
			}

			if (! function_exists('is_plugin_active')) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			return function_exists('is_plugin_active')
				&& is_plugin_active('woocommerce-event-manager-addon-waitlist/waitlist.php');
		}

		private function render_waitlist_sidebar_option(int $post_id): void
		{
			if (! $this->is_waitlist_addon_active()) {
				return;
			}

			// The frontend (mepw_get_waitlist_status) treats a missing meta as on, so
			// reading it as === 'on' showed the switch off on every event nobody had
			// saved yet while the waitlist was in fact running. Mirror the resolver.
			$waitlist_enabled = metadata_exists('post', $post_id, 'mep_show_waitlist')
				? get_post_meta($post_id, 'mep_show_waitlist', true) !== 'off'
				: true;
			?>
			<div class="mpwem-display-section mpwem-display-section--waitlist is-expanded">
				<div class="mpwem-display-section__head">
					<div class="mpwem-display-section__head-main">
						<h3><?php esc_html_e('Waitlist Form', 'mage-eventpress'); ?></h3>
						<p><?php esc_html_e('Show the waitlist signup form for this event when the waitlist addon is active.', 'mage-eventpress'); ?></p>
					</div>
				</div>
				<div class="mpwem-display-section__body">
					<div class="mpwem-event-setting-card__item">
						<div class="mpwem-event-setting-card__item-head">
							<div class="mpwem-event-setting-card__copy">
								<h3><?php esc_html_e('Show Waitlist Form', 'mage-eventpress'); ?></h3>
								<p><?php esc_html_e('Turn this on to allow attendees to join the waitlist for this event.', 'mage-eventpress'); ?></p>
							</div>
							<label class="mpwem-event-setting-card__switch">
								<input type="checkbox" name="mep_show_waitlist" value="on" data-no-mpwem-switch="1" <?php checked($waitlist_enabled); ?> />
								<span class="mpwem-event-setting-card__switch-ui" aria-hidden="true"></span>
							</label>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Shared "Live Ticket Preview" sidebar card - shown on the Ticket &
		 * Pricing, Date & Time and Advanced steps so the live frontend preview
		 * stays visible while editing any of them. All instances share the
		 * same class (not id - an id can only appear once per page) so the JS
		 * renderer updates every instance it finds at once.
		 */
		private function render_live_ticket_preview_card(int $post_id, string $instance_key): void
		{
			$live_preview_template     = class_exists('MPWEM_Functions') ? MPWEM_Functions::get_details_template_name($post_id) : 'default-theme.php';
			$live_preview_theme_labels = array(
				'horizon.php'        => __('Horizon', 'mage-eventpress'),
				'default-theme.php'  => __('Default', 'mage-eventpress'),
			);
			$live_preview_theme_label = isset($live_preview_theme_labels[$live_preview_template])
				? $live_preview_theme_labels[$live_preview_template]
				: ucfirst(str_replace(array('-theme.php', '.php', '-'), array('', '', ' '), $live_preview_template));
			$instance_id = 'mpwem_live_ticket_preview_card_' . sanitize_html_class($instance_key);
			?>
			<div class="mpwem-card mpwem-live-ticket-preview" id="<?php echo esc_attr($instance_id); ?>" style="margin-bottom: 20px;" data-mpwem-preview-theme="<?php echo esc_attr($live_preview_template); ?>">
				<div class="mpwem-card__head mpwem-card__head--toggle">
					<div class="mpwem-card__head-copy">
						<span class="mpwem-section-pill"><?php esc_html_e('Preview', 'mage-eventpress'); ?></span>
						<h2><?php esc_html_e('Live Ticket Preview', 'mage-eventpress'); ?></h2>
						<p><?php esc_html_e('Exactly how this appears on your event page.', 'mage-eventpress'); ?></p>
					</div>
					<div class="mpwem-card__head-actions">
						<span class="mpwem-live-ticket-preview__badge">
							<span class="mpwem-live-ticket-preview__dot" aria-hidden="true"></span>
							<?php esc_html_e('Live', 'mage-eventpress'); ?>
						</span>
					</div>
				</div>
				<div class="mpwem-live-ticket-preview__toolbar">
					<span class="mpwem-live-ticket-preview__theme-label">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.586 7.586"/><circle cx="11" cy="11" r="2"/></svg>
						<?php
						/* translators: %s: active frontend template name, e.g. "Horizon" */
						echo esc_html(sprintf(__('Theme: %s', 'mage-eventpress'), $live_preview_theme_label));
						?>
					</span>
					<span class="mpwem-live-ticket-preview__device-toggle">
						<span class="mpwem-live-ticket-preview__device is-active" aria-label="<?php esc_attr_e('Desktop preview', 'mage-eventpress'); ?>" role="img">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="13" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
						</span>
						<span class="mpwem-live-ticket-preview__device" aria-label="<?php esc_attr_e('Mobile preview', 'mage-eventpress'); ?>" role="img">
							<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
						</span>
					</span>
				</div>
				<div class="mpwem-live-ticket-preview__date-row">
					<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="3"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
					<span class="mpwem-live-ticket-preview__date-label"><?php esc_html_e('No date set yet', 'mage-eventpress'); ?></span>
					<select class="mpwem-live-ticket-preview__date-select" aria-label="<?php esc_attr_e('Choose a date to preview', 'mage-eventpress'); ?>" style="display:none;"></select>
					<label class="mpwem-live-ticket-preview__date-picker" style="display:none;">
						<input type="hidden" />
						<input type="text" class="formControl mpwem-date-input mpwem-live-ticket-preview__date-input" autocomplete="off" readonly="readonly" aria-label="<?php esc_attr_e('Choose an occurrence to preview', 'mage-eventpress'); ?>" placeholder="<?php esc_attr_e('Select a date', 'mage-eventpress'); ?>" />
					</label>
				</div>
				<div class="mpwem-live-ticket-preview__body"></div>
				<div class="mpwem-live-ticket-preview__footer"></div>
			</div>
			<?php
		}

		private function is_seat_plan_addon_active(): bool
		{
			if (class_exists('MP_ESP_Admin_Meta')) {
				return true;
			}

			if (! function_exists('is_plugin_active')) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			return function_exists('is_plugin_active')
				&& is_plugin_active('woocommerce-event-manager-addon-seat-plan/event_seat_plan.php');
		}

		private function render_seat_plan_panel(int $post_id): void
		{
			if (! $this->is_seat_plan_addon_active()) {
				return;
			}
			?>
			<div class="mpwem-card" id="mpwem_wizard_seat_plan_card">
				<div class="mpwem-card__head">
					<span class="mpwem-section-pill"><?php esc_html_e('Seating', 'mage-eventpress'); ?></span>
					<h2><?php esc_html_e('Seat Plan', 'mage-eventpress'); ?></h2>
					<p><?php esc_html_e('Configure the seating layout attendees choose from at checkout.', 'mage-eventpress'); ?></p>
				</div>
				<div class="mpwem-card__body">
					<?php do_action('mpwem_seat_plan_settings_mount', $post_id); ?>
				</div>
			</div>
			<?php
		}

		private function is_review_addon_active(): bool
		{
			// The Review & Rating addon ships bundled inside mage-eventpress-pro/lib
			// and only loads once WooCommerce is active (it calls wc_customer_bought_product()
			// for the "verified purchaser" permission mode). Detect it via a function it
			// unconditionally defines when loaded — same pattern as the Waitlist check above.
			return function_exists('check_review_permission');
		}

		private function render_review_sidebar_option(int $post_id): void
		{
			if (! $this->is_review_addon_active()) {
				return;
			}

			// Unset meta means enabled (matches merr_get_review_status()'s default in the
			// addon), so existing events keep showing the review form until an admin
			// explicitly turns it off.
			$review_enabled = get_post_meta($post_id, 'mep_show_review', true) !== 'off';
			?>
			<div class="mpwem-display-section mpwem-display-section--review is-expanded">
				<div class="mpwem-display-section__head">
					<div class="mpwem-display-section__head-main">
						<h3><?php esc_html_e('Review & Rating', 'mage-eventpress'); ?></h3>
						<p><?php esc_html_e('Show reviews and allow eligible attendees to leave feedback for this event.', 'mage-eventpress'); ?></p>
					</div>
				</div>
				<div class="mpwem-display-section__body">
					<div class="mpwem-event-setting-card__item">
						<div class="mpwem-event-setting-card__item-head">
							<div class="mpwem-event-setting-card__copy">
								<h3><?php esc_html_e('Show Reviews & Ratings', 'mage-eventpress'); ?></h3>
								<p><?php esc_html_e('Turn this off to hide the complete reviews section and its submission form for this event.', 'mage-eventpress'); ?></p>
							</div>
							<label class="mpwem-event-setting-card__switch">
								<input type="checkbox" name="mep_show_review" value="on" data-no-mpwem-switch="1" <?php checked($review_enabled); ?> />
								<span class="mpwem-event-setting-card__switch-ui" aria-hidden="true"></span>
							</label>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		private function render_slug_card(int $post_id): void
		{
			$post = get_post($post_id);
			if (! $post) return;
			$slug = $post->post_name;
			?>
			<div class="mpwem-card mpwem-taxonomy-card mpwem-taxonomy-card--slug">
				<div class="mpwem-card__head" style="flex-direction: column !important;">
					<span class="mpwem-section-pill"><?php esc_html_e('Identity', 'mage-eventpress'); ?></span>
					<h2><?php esc_html_e('Event URL Slug', 'mage-eventpress'); ?></h2>
					<p><?php esc_html_e('The unique identifier used in the event URL.', 'mage-eventpress'); ?></p>
				</div>
				<div class="mpwem-card__body">
					<div class="mpwem-field">
						<label class="mpwem-field" for="post_name">
							<span class="mpwem-field__label"><?php esc_html_e('Slug', 'mage-eventpress'); ?></span>
							<input
								id="post_name"
								class="mpwem-input"
								type="text"
								name="post_name"
								value="<?php echo esc_attr($slug); ?>"
								data-original-slug="<?php echo esc_attr($slug); ?>"
								placeholder="<?php esc_attr_e('event-slug', 'mage-eventpress'); ?>" />
						</label>
					</div>
					<div class="mpwem-taxonomy-card__meta">
						<p class="mpwem-taxonomy-card__help">
							<?php esc_html_e('Permalink:', 'mage-eventpress'); ?> 
							<a id="mpwem_slug_preview" href="<?php echo esc_url(get_permalink($post_id)); ?>" target="_blank" rel="noopener noreferrer" data-original-url="<?php echo esc_url(get_permalink($post_id)); ?>"><?php echo esc_url(get_permalink($post_id)); ?></a>
						</p>
					</div>
				</div>
			</div>
			<?php
		}

		private function render_event_setting_options(int $post_id): void
		{
			$sku = (string) get_post_meta($post_id, '_sku', true);
			$show_end_datetime = get_post_meta($post_id, 'mep_show_end_datetime', true);
			$available_seat = get_post_meta($post_id, 'mep_available_seat', true);
			$member_only_event = get_post_meta($post_id, 'mep_member_only_event', true);
			$member_roles = get_post_meta($post_id, 'mep_member_only_user_role', true);
			$member_roles = is_array($member_roles) && ! empty($member_roles) ? array_map('sanitize_text_field', $member_roles) : ['all'];
			$is_member_only = $member_only_event === 'member_only';
			?>
			<div class="mpwem-event-setting-card__grid">
				<div class="mpwem-event-setting-card__item mpwem-event-setting-card__item--sku">
					<label class="mpwem-field" for="mpwem_event_setting_sku">
						<span class="mpwem-field__label"><?php esc_html_e('Event SKU', 'mage-eventpress'); ?></span>
						<input
							id="mpwem_event_setting_sku"
							class="mpwem-input"
							type="text"
							name="mep_event_sku"
							value="<?php echo esc_attr($sku); ?>"
							placeholder="<?php esc_attr_e('Event SKU No', 'mage-eventpress'); ?>" />
					</label>
					<p class="mpwem-event-setting-card__help"><?php esc_html_e('Use a simple internal code to identify this event in your workflow.', 'mage-eventpress'); ?></p>
				</div>
				<?php
				$this->render_setting_toggle_field(
					'mep_show_end_datetime',
					__('Display End Datetime', 'mage-eventpress'),
					$show_end_datetime !== 'no',
					__('Show or hide the event end date and time on the front end.', 'mage-eventpress'),
					'yes'
				);
				$this->render_setting_toggle_field(
					'mep_available_seat',
					__('Show Available Seat', 'mage-eventpress'),
					$available_seat !== 'off',
					__('Display remaining seat availability to visitors.', 'mage-eventpress'),
					'on'
				);
				$this->render_setting_toggle_field(
					'mep_member_only_event',
					__('Member Only Event', 'mage-eventpress'),
					$is_member_only,
					__('Restrict event access to logged-in members with specific roles.', 'mage-eventpress'),
					'member_only'
				);
				$this->render_setting_roles_field($member_roles, $is_member_only);
				// Classic-editor-only toggles ("Show Attendee list?" and "Enable Attendee
				// information edit?"), provided by the Form Builder PRO addon via this
				// hook (no-op when the addon isn't active — same as the classic tab's own
				// do_action() call). Reusing the existing hook keeps a single source of
				// truth for the markup and each addon's own save handler (which reads its
				// own presence-marker field), rather than duplicating the toggles here.
				// Each listener renders its own <section>, called as a direct grid child
				// (not wrapped in one shared div) so mpwem_event_edit.css can style every
				// <section> as its own separate card, same as the other settings items.
				do_action('mp_event_switching_button_hook', $post_id);
				?>
			</div>
			<?php
		}

		private function render_category_card(int $post_id): void
		{
			$terms = $this->get_taxonomy_terms('mep_cat');
			$selected_ids = $this->get_selected_term_ids($post_id, 'mep_cat');
			?>
			<div class="mpwem-card mpwem-taxonomy-card mpwem-taxonomy-card--category">
				<div class="mpwem-card__head">
					<div class="mpwem-card__head-copy">
						<span class="mpwem-section-pill"><?php esc_html_e('Taxonomy', 'mage-eventpress'); ?></span>
						<h2><?php esc_html_e('Event Category', 'mage-eventpress'); ?></h2>
						<p><?php esc_html_e('Assign categories to this event.', 'mage-eventpress'); ?></p>
					</div>
					<div class="mpwem-card__head-actions">
						<button
							type="button"
							class="button button-secondary mpwem-taxonomy-card__toggle"
							data-taxonomy-create-toggle
							data-open-label="<?php esc_attr_e('Add Category', 'mage-eventpress'); ?>"
							data-close-label="<?php esc_attr_e('Close', 'mage-eventpress'); ?>"
							aria-expanded="false"
							aria-controls="mpwem_event_categories_quick_add">
							<?php esc_html_e('Add Category', 'mage-eventpress'); ?>
						</button>
					</div>
				</div>
				<div class="mpwem-card__body">
					<?php
					$this->render_taxonomy_field(
						'mpwem_event_categories',
						__('Category', 'mage-eventpress'),
						'mep_cat',
						$terms,
						$selected_ids,
						'',
						__('Manage categories', 'mage-eventpress'),
						true
					);
					?>
				</div>
			</div>
			<?php
		}

		private function render_organizer_card(int $post_id): void
		{
			$terms = $this->get_taxonomy_terms('mep_org');
			$selected_ids = $this->get_selected_term_ids($post_id, 'mep_org');
			?>
			<div class="mpwem-card mpwem-taxonomy-card mpwem-taxonomy-card--organizer">
				<div class="mpwem-card__head">
					<div class="mpwem-card__head-copy">
						<span class="mpwem-section-pill"><?php esc_html_e('Taxonomy', 'mage-eventpress'); ?></span>
						<h2><?php esc_html_e('Event Organizer', 'mage-eventpress'); ?></h2>
						<p><?php esc_html_e('Select the Organizer to this event.', 'mage-eventpress'); ?></p>
					</div>
					<div class="mpwem-card__head-actions">
						<button
							type="button"
							class="button button-secondary mpwem-taxonomy-card__toggle"
							data-taxonomy-create-toggle
							data-open-label="<?php esc_attr_e('Add Organizer', 'mage-eventpress'); ?>"
							data-close-label="<?php esc_attr_e('Close', 'mage-eventpress'); ?>"
							aria-expanded="false"
							aria-controls="mpwem_event_organizers_quick_add">
							<?php esc_html_e('Add Organizer', 'mage-eventpress'); ?>
						</button>
					</div>
				</div>
				<div class="mpwem-card__body">
					<?php
					$this->render_taxonomy_field(
						'mpwem_event_organizers',
						__('Organizer', 'mage-eventpress'),
						'mep_org',
						$terms,
						$selected_ids,
						__('Venue location can use organizer details when the venue source is set to Organizer.', 'mage-eventpress'),
						__('Manage organizers', 'mage-eventpress'),
						true
					);
					?>
				</div>
			</div>
			<?php
		}

		private function render_tag_card(int $post_id): void
		{
			$tag_terms = $this->get_taxonomy_terms('mep_tag');
			$selected_tags = $this->get_selected_tag_names($post_id);
			$tag_values = implode(', ', $selected_tags);
			$tag_suggestions = array_values(
				array_filter(
					array_map(
						static function ($term) {
							return is_object($term) && isset($term->name) ? (string) $term->name : '';
						},
						$tag_terms
					)
				)
			);
			?>
			<div class="mpwem-card mpwem-taxonomy-card mpwem-taxonomy-card--tags">
				<div class="mpwem-card__head" style="flex-direction: column !important;">
					<span class="mpwem-section-pill"><?php esc_html_e('Tags', 'mage-eventpress'); ?></span>
					<h2><?php esc_html_e('Event Tags', 'mage-eventpress'); ?></h2>
					<p><?php esc_html_e('Add tags to further describe your event.', 'mage-eventpress'); ?></p>
				</div>
				<div class="mpwem-card__body">
					<div class="mpwem-taxonomy-card__field mpwem-taxonomy-card__field--tags">
						<label class="mpwem-field" for="mpwem_event_tags">
							<span class="mpwem-field__label"><?php esc_html_e('Tags', 'mage-eventpress'); ?></span>
							<input
								id="mpwem_event_tags"
								name="mep_tag_names"
								type="text"
								class="mpwem-input mpwem-taxonomy-card__tags-input"
								value="<?php echo esc_attr($tag_values); ?>"
								placeholder="<?php esc_attr_e('Add tags separated by commas', 'mage-eventpress'); ?>"
								list="mpwem_event_tags_suggestions"
								data-tag-input />
						</label>
						<datalist id="mpwem_event_tags_suggestions">
							<?php foreach ($tag_suggestions as $tag_name) : ?>
								<option value="<?php echo esc_attr($tag_name); ?>"></option>
							<?php endforeach; ?>
						</datalist>
						<div class="mpwem-taxonomy-card__chips" data-tag-preview>
							<?php foreach ($selected_tags as $tag_name) : ?>
								<span class="mpwem-taxonomy-card__chip"><?php echo esc_html($tag_name); ?></span>
							<?php endforeach; ?>
						</div>
						<?php if (!empty($tag_suggestions)) : ?>
							<div class="mpwem-taxonomy-card__suggestions" data-tag-suggestions>
								<span class="mpwem-taxonomy-card__suggestions-label"><?php esc_html_e('Suggested', 'mage-eventpress'); ?></span>
								<div class="mpwem-taxonomy-card__suggestions-list">
									<?php foreach ($tag_suggestions as $tag_name) : ?>
										<button
											type="button"
											class="mpwem-taxonomy-card__chip-suggest"
											data-tag-suggest="<?php echo esc_attr($tag_name); ?>"
											<?php echo in_array($tag_name, $selected_tags, true) ? ' hidden' : ''; ?>>
											+ <?php echo esc_html($tag_name); ?>
										</button>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>
						<div class="mpwem-taxonomy-card__meta">
							<p class="mpwem-taxonomy-card__help"><?php esc_html_e('Type existing tags or add new ones. Separate each tag with a comma.', 'mage-eventpress'); ?></p>
							<a class="mpwem-taxonomy-card__manage-link" href="<?php echo esc_url(admin_url('edit-tags.php?taxonomy=mep_tag&post_type=' . self::POST_TYPE)); ?>" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-external" aria-hidden="true"></span>
								<span><?php esc_html_e('Manage tags', 'mage-eventpress'); ?></span>
							</a>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		private function render_event_settings_card(int $post_id): void
		{
			?>
			<div class="mpwem-card mpwem-taxonomy-card mpwem-taxonomy-card--settings">
				<div class="mpwem-card__head">
					<span class="mpwem-section-pill"><?php esc_html_e('Settings', 'mage-eventpress'); ?></span>
					<h2><?php esc_html_e('Event Settings', 'mage-eventpress'); ?></h2>
					<p><?php esc_html_e('Control core event identity and access settings.', 'mage-eventpress'); ?></p>
				</div>
				<div class="mpwem-card__body">
					<?php $this->render_event_setting_options($post_id); ?>
				</div>
			</div>
			<?php
		}


		private function save_taxonomies(int $post_id): void
		{
			if (taxonomy_exists('mep_cat')) {
				$category_ids = isset($_POST['mep_cat']) && is_array($_POST['mep_cat']) ? array_filter(array_map('absint', wp_unslash($_POST['mep_cat']))) : [];
				wp_set_post_terms($post_id, $category_ids, 'mep_cat', false);
			}

			if (taxonomy_exists('mep_org')) {
				$organizer_ids = isset($_POST['mep_org']) && is_array($_POST['mep_org']) ? array_filter(array_map('absint', wp_unslash($_POST['mep_org']))) : [];
				wp_set_post_terms($post_id, $organizer_ids, 'mep_org', false);
			}

			if (taxonomy_exists('mep_tag')) {
				$raw_tags = isset($_POST['mep_tag_names']) ? sanitize_text_field(wp_unslash($_POST['mep_tag_names'])) : '';
				$tag_names = array_values(
					array_unique(
						array_filter(
							array_map(
								'sanitize_text_field',
								array_map('trim', explode(',', $raw_tags))
							)
						)
					)
				);
				wp_set_post_terms($post_id, $tag_names, 'mep_tag', false);
			}

			if (taxonomy_exists('product_cat')) {
				if (isset($_POST['tax_input']['product_cat'])) {
					$product_cat_terms = [];
					$product_cat_input = wp_unslash($_POST['tax_input']['product_cat']);

					if (is_array($product_cat_input)) {
						$product_cat_terms = array_filter(array_map('absint', $product_cat_input));
					} else {
						$product_cat_terms = array_filter(
							array_map(
								'absint',
								preg_split('/[\s,]+/', (string) $product_cat_input, -1, PREG_SPLIT_NO_EMPTY)
							)
						);
					}

					wp_set_post_terms($post_id, $product_cat_terms, 'product_cat', false);
				}
			}
		}

		private function save_event_setting_options(int $post_id): void
		{
			$sku = isset($_POST['mep_event_sku']) ? sanitize_text_field(wp_unslash($_POST['mep_event_sku'])) : (string) $post_id;
			update_post_meta($post_id, '_sku', $sku);

			$show_end_datetime = isset($_POST['mep_show_end_datetime']) ? 'yes' : 'no';
			update_post_meta($post_id, 'mep_show_end_datetime', $show_end_datetime);

			$available_seat = isset($_POST['mep_available_seat']) ? 'on' : 'off';
			update_post_meta($post_id, 'mep_available_seat', $available_seat);

			$member_only_event = isset($_POST['mep_member_only_event']) ? 'member_only' : 'for_all';
			update_post_meta($post_id, 'mep_member_only_event', $member_only_event);

			$member_roles = isset($_POST['mep_member_only_user_role']) && is_array($_POST['mep_member_only_user_role'])
				? array_values(array_unique(array_map('sanitize_text_field', wp_unslash($_POST['mep_member_only_user_role']))))
				: ['all'];
			update_post_meta($post_id, 'mep_member_only_user_role', $member_roles);

			if ($this->is_waitlist_addon_active()) {
				$waitlist_status = isset($_POST['mep_show_waitlist']) ? 'on' : 'off';
				update_post_meta($post_id, 'mep_show_waitlist', $waitlist_status);
			}

			$enable_global_qty = isset($_POST['enable_global_qty']) ? 'on' : 'off';
			update_post_meta($post_id, 'enable_global_qty', $enable_global_qty);

			$mep_gq_type = isset($_POST['mep_gq_type']) ? sanitize_text_field(wp_unslash($_POST['mep_gq_type'])) : 'global';
			if (! in_array($mep_gq_type, ['global', 'date_wise'], true)) {
				$mep_gq_type = 'global';
			}
			update_post_meta($post_id, 'mep_gq_type', $mep_gq_type);

			$mep_gq_total_seat = isset($_POST['mep_gq_total_seat']) ? sanitize_text_field(wp_unslash($_POST['mep_gq_total_seat'])) : '';
			$mep_gq_total_resv_seat = isset($_POST['mep_gq_total_resv_seat']) ? sanitize_text_field(wp_unslash($_POST['mep_gq_total_resv_seat'])) : '';
			update_post_meta($post_id, 'mep_gq_total_seat', $mep_gq_total_seat);
			update_post_meta($post_id, 'mep_gq_total_resv_seat', $mep_gq_total_resv_seat);
		}

		public function maybe_redirect_edit_screen(): void
		{
			if (defined('DOING_AJAX') && DOING_AJAX) {
				return;
			}

			if (! is_admin() || $this->is_edit_screen() || $this->is_classic_bypass()) {
				return;
			}
			if (! $this->can_manage_events()) {
				return;
			}

			// Only hijack the actual "edit" screen. Other post.php actions
			// (trash, untrash, delete, editpost, …) must reach WordPress so the
			// delete/trash icons in the event list keep working.
			$action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : 'edit';
			if ($action !== 'edit') {
				return;
			}

			$post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
			if (! $post_id || get_post_type($post_id) !== self::POST_TYPE) {
				return;
			}
			if (! current_user_can('edit_post', $post_id)) {
				return;
			}

			if (! $this->is_modern_mode_enabled($post_id)) {
				return;
			}

			wp_safe_redirect($this->edit_url($post_id, 'basic'));
			exit;
		}

		public function maybe_redirect_new_screen(): void
		{
			if (defined('DOING_AJAX') && DOING_AJAX) {
				return;
			}

			if (! is_admin() || $this->is_edit_screen() || $this->is_classic_bypass()) {
				return;
			}
			if (! $this->can_manage_events()) {
				return;
			}

			$post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
			if ($post_type !== self::POST_TYPE) {
				return;
			}

			if (! $this->is_modern_mode_enabled()) {
				return;
			}

			$post_id = $this->create_draft_event();
			if (is_wp_error($post_id)) {
				return;
			}

			wp_safe_redirect($this->edit_url((int) $post_id, 'basic'));
			exit;
		}

		public function filter_edit_post_link($link, $post_id, $context)
		{
			unset($context);

			if (! $post_id || get_post_type($post_id) !== self::POST_TYPE) {
				return $link;
			}
			// Keep classic editor available by explicitly requesting it.
			if ($this->is_classic_bypass()) {
				return $link;
			}

			if ($this->is_modern_mode_enabled((int) $post_id)) {
				return $this->edit_url($post_id, 'basic');
			}

			return $this->get_classic_edit_url((int) $post_id);
		}

		public function filter_row_actions($actions, $post)
		{
			if (! $post || $post->post_type !== self::POST_TYPE) {
				return $actions;
			}

			$default_is_modern = $this->is_modern_mode_enabled((int) $post->ID);

			if (isset($actions['edit'])) {
				$actions['edit'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url($default_is_modern ? $this->edit_url((int) $post->ID, 'basic') : $this->get_classic_edit_url((int) $post->ID)),
					esc_html__('Edit', 'mage-eventpress')
				);
			}

			if ($default_is_modern) {
				$actions['classic'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url($this->get_editor_switch_url('classic', (int) $post->ID)),
					esc_html__('Classic Editor', 'mage-eventpress')
				);
			} else {
				$actions['modern'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url($this->get_editor_switch_url('modern', (int) $post->ID)),
					esc_html__('Modern Editor', 'mage-eventpress')
				);
			}

			return $actions;
		}

		/**
		 * Renders a "Switch to Modern Editor" link inside the classic editor's
		 * own metabox content (hooked from MPWEM_Settings::event_tab()). This is
		 * a plain server-rendered link — unlike render_classic_switch_title_button()
		 * below, it does not depend on a .page-title-action element existing on
		 * the page, so it can't silently fail to appear.
		 */
		public function render_classic_editor_topbar_switch(int $post_id): void
		{
			if ($post_id <= 0 || ! current_user_can('edit_post', $post_id)) {
				return;
			}

			$switch_url = $this->get_editor_switch_url('modern', $post_id);
			?>
			<style>
				.mpwem-classic-editor-switch {
					display: flex;
					justify-content: center;
					margin: 0 0 14px;
				}
				.mpwem-classic-editor-switch__link {
					display: inline-flex;
					align-items: center;
					gap: 8px;
					padding: 8px 16px 8px 14px;
					border-radius: 999px;
					border: 1px solid var(--color_theme, #6046FF);
					background: linear-gradient(135deg, var(--color_theme, #6046FF) 0%, var(--color_theme_ee, #6046FF) 100%);
					color: #fff;
					font-size: 13px;
					font-weight: 600;
					line-height: 1;
					text-decoration: none;
					box-shadow: 0 8px 18px -10px var(--color_theme_aa, rgba(96, 70, 255, .55));
					transition: transform .18s ease, box-shadow .18s ease, filter .18s ease;
				}
				.mpwem-classic-editor-switch__link .dashicons {
					width: 15px;
					height: 15px;
					font-size: 15px;
					line-height: 15px;
					transition: transform .35s ease;
				}
				.mpwem-classic-editor-switch__link:hover .dashicons,
				.mpwem-classic-editor-switch__link:focus .dashicons {
					transform: rotate(180deg);
				}
				.mpwem-classic-editor-switch__link:hover,
				.mpwem-classic-editor-switch__link:focus {
					color: #fff;
					transform: translateY(-1px);
					filter: brightness(1.06);
					box-shadow: 0 12px 24px -10px var(--color_theme_aa, rgba(96, 70, 255, .6));
				}
				.mpwem-classic-editor-switch__link:focus-visible {
					outline: none;
					box-shadow: 0 12px 24px -10px var(--color_theme_aa, rgba(96, 70, 255, .6)), 0 0 0 3px var(--color_theme_77, rgba(96, 70, 255, .25));
				}
				.mpwem-classic-editor-switch__link:active {
					transform: translateY(0);
					filter: brightness(.97);
				}
			</style>
			<p class="mpwem-classic-editor-switch">
				<a href="<?php echo esc_url($switch_url); ?>" class="mpwem-classic-editor-switch__link">
					<span class="dashicons dashicons-update"></span>
					<?php esc_html_e('Switch to Modern Editor', 'mage-eventpress'); ?>
				</a>
			</p>
			<?php
		}

		public function render_classic_switch_title_button(): void
		{
			if (! $this->is_classic_event_post_screen()) {
				return;
			}

			global $post;

			if (! $post instanceof WP_Post || $post->post_type !== self::POST_TYPE) {
				return;
			}

			$post_id          = (int) $post->ID;
			$form_action      = admin_url('admin-post.php');
			$button_text      = __('Edit with Modern Editor', 'mage-eventpress');
			$nonce_field_html = wp_nonce_field(self::NONCE_ACTION_SWITCH, '_mpwem_switch_nonce', true, false);
		?>
			<style>
				.mpwem-title-switch-form {
					display: inline-flex;
					margin: 0 0 0 10px;
					vertical-align: middle;
				}
				.mpwem-title-switch-button {
					appearance: none;
					position: relative;
					display: inline-flex;
					align-items: center;
					justify-content: center;
					gap: 8px;
					min-height: 31px;
					padding: 0 18px;
					border: 1px solid var(--color_theme);
					border-radius: 5px;
					background: var(--color_theme);
					color: #fff;
					font-size: 13px;
					min-height: 31px;
					padding: 0 18px;
					border: 1px solid #9f1f66;
					border-radius: 5px;
					background: linear-gradient(135deg, #d63384 0%, #a61e67 100%);
					color: #fff;
					font-size: 13px;
					font-weight: 600;
					line-height: 1;
					letter-spacing: 0.01em;
					text-decoration: none;
					cursor: pointer;
					box-shadow: 0 10px 20px -12px var(--color_theme_aa), inset 0 1px 0 rgba(255, 255, 255, 0.16);
					transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease, background 0.18s ease, filter 0.18s ease;
					margin-top: -8px;
					box-shadow: 0 10px 20px -12px rgba(166, 30, 103, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.16);
					transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease, background 0.18s ease, filter 0.18s ease;
					margin-top: -8px;
				}
				.mpwem-title-switch-button:hover,
				.mpwem-title-switch-button:focus {
					color: #fff;
					box-shadow: 0 14px 28px -14px var(--color_theme_aa), inset 0 1px 0 rgba(255, 255, 255, 0.18);
					transform: translateY(-1px);
					filter: brightness(0.85);
				}
				.mpwem-title-switch-button:focus {
					border-color: #861a54;
					background: linear-gradient(135deg, #e13c8e 0%, #8d1b58 100%);
					color: #fff;
					box-shadow: 0 14px 28px -14px rgba(166, 30, 103, 0.7), inset 0 1px 0 rgba(255, 255, 255, 0.18);
					transform: translateY(-1px);
					filter: saturate(1.05);
				}
				.mpwem-title-switch-button:focus {
					outline: none;
					box-shadow: 0 14px 28px -14px var(--color_theme_aa), inset 0 1px 0 rgba(255, 255, 255, 0.18), 0 0 0 3px var(--color_theme_77);
					box-shadow: 0 14px 28px -14px rgba(166, 30, 103, 0.7), inset 0 1px 0 rgba(255, 255, 255, 0.18), 0 0 0 3px rgba(214, 51, 132, 0.18);
				}
				.mpwem-title-switch-button:active {
					transform: translateY(0);
					box-shadow: 0 8px 18px -12px var(--color_theme_aa), inset 0 1px 0 rgba(255, 255, 255, 0.12);
					transform: translateY(0);
					box-shadow: 0 8px 18px -12px rgba(166, 30, 103, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.12);
				}
				.mpwem-title-switch-button .mpwem-title-switch-label {
					display: inline-block;
					white-space: nowrap;
				}
				.mpwem-title-switch-button .dashicons {
					width: 16px;
					height: 16px;
					font-size: 16px;
					opacity: 0.92;
				}
				.mpwem-title-switch-button::after {
					content: "";
					position: absolute;
					inset: 1px;
					border-radius: inherit;
					background: linear-gradient(180deg, rgba(255, 255, 255, 0.12), rgba(255, 255, 255, 0));
					pointer-events: none;
				}
			</style>
				<script>
					jQuery(function ($) {
						var $titleActions = $('.wrap .page-title-action').first();
						if (! $titleActions.length || $('.mpwem-title-switch-button').length) {
							return;
						}

						var formHtml = ''
							+ '<form class="mpwem-title-switch-form" method="post" action="' + <?php echo wp_json_encode($form_action); ?> + '">'
							+ '<input type="hidden" name="action" value="mpwem_switch_event_editor">'
							+ '<input type="hidden" name="mode" value="modern">'
							+ '<input type="hidden" name="post_id" value="' + <?php echo wp_json_encode((string) $post_id); ?> + '">'
							+ <?php echo wp_json_encode($nonce_field_html); ?>
							+ '</form>';

					var $form = $(formHtml);
					var $submit = $('<button>', {
						type: 'submit',
						'class': 'mpwem-title-switch-button'
					});

					$submit.append($('<span>', {
						'class': 'dashicons dashicons-edit',
						'aria-hidden': 'true'
					}));

					$submit.append($('<span>', {
						'class': 'mpwem-title-switch-label',
						text: <?php echo wp_json_encode($button_text); ?>
					}));

					$form.append($submit);
					$titleActions.after($form);
				});
			</script>
		<?php
		}

		public function handle_editor_switch(): void
		{
			if (! $this->can_manage_events()) {
				wp_die(esc_html__('Sorry, you are not allowed to switch the event editor.', 'mage-eventpress'));
			}

			check_admin_referer(self::NONCE_ACTION_SWITCH, isset($_REQUEST['_mpwem_switch_nonce']) ? '_mpwem_switch_nonce' : '_wpnonce');

			$mode    = isset($_REQUEST['mode']) ? sanitize_key(wp_unslash($_REQUEST['mode'])) : '';
			$post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;

			if (! in_array($mode, ['modern', 'classic'], true)) {
				wp_die(esc_html__('Invalid editor mode.', 'mage-eventpress'));
			}

			if ($post_id > 0 && ! current_user_can('edit_post', $post_id)) {
				wp_die(esc_html__('Sorry, you are not allowed to edit this event.', 'mage-eventpress'));
			}

			if ($post_id > 0) {
				$this->set_event_edit_mode($post_id, $mode);
			}

			$redirect_url = $mode === 'classic'
				? ($post_id > 0 ? $this->get_classic_edit_url($post_id) : admin_url('post-new.php?post_type=' . self::POST_TYPE . '&' . self::CLASSIC_BYPASS_QUERY . '=1'))
				: $this->get_modern_edit_url($post_id);

			wp_safe_redirect($redirect_url);
			exit;
		}

		public function enqueue_assets($hook): void
		{
			unset($hook);

			// The classic screen is reached two ways: an explicit ?mpwem_classic=1
			// bypass, or the post/site edit mode already resolving to "classic"
			// (see maybe_redirect_edit_screen()), in which case post.php never
			// redirects to the modern wizard and no bypass param is present.
			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			$is_event_post_screen = $screen && $screen->post_type === self::POST_TYPE && $screen->base === 'post';

			$is_classic = false;
			if ($is_event_post_screen) {
				if ($this->is_classic_bypass()) {
					$is_classic = true;
				} else {
					$post_id_for_mode = isset($_GET['post']) ? absint($_GET['post']) : 0;
					$is_classic = ! $this->is_modern_mode_enabled($post_id_for_mode);
				}
			}

			if (! $this->is_edit_screen() && ! $is_classic) {
				return;
			}

			wp_enqueue_media();

			if ($this->is_edit_screen()) {
				wp_enqueue_style(
					'mpwem_event_edit',
					MPWEM_PLUGIN_URL . '/assets/admin/mpwem_event_edit.css',
					['mpwem_admin'],
					$this->get_asset_version('assets/admin/mpwem_event_edit.css')
				);
				wp_enqueue_style(
					'mpwem_event_edit_shared',
					MPWEM_PLUGIN_URL . '/assets/admin/mpwem_event_edit_shared.css',
					['mpwem_event_edit'],
					$this->get_asset_version('assets/admin/mpwem_event_edit_shared.css')
				);
				wp_enqueue_style(
					'mpwem-post-list-modern',
					MPWEM_PLUGIN_URL . '/assets/admin/css/mpwem-post-list-modern.css',
					[],
					$this->get_asset_version('assets/admin/css/mpwem-post-list-modern.css')
				);
			} elseif ($is_classic) {
				// The classic screen only gets the Manual Entry / Event Type
				// enhancements (see the classic bootstrap in mpwem_event_edit.js),
				// so it loads a small, scoped stylesheet for just those instead
				// of the full wizard CSS — that file has unscoped selectors
				// (e.g. .mpev-label) that collide with unrelated classic markup.
				wp_enqueue_style(
					'mpwem_event_edit_classic',
					MPWEM_PLUGIN_URL . '/assets/admin/mpwem_event_edit_classic.css',
					['mpwem_admin'],
					$this->get_asset_version('assets/admin/mpwem_event_edit_classic.css')
				);
				// Components both editors render (speaker picker, payment banner, shortcode box, schema fields).
				wp_enqueue_style(
					'mpwem_event_edit_shared',
					MPWEM_PLUGIN_URL . '/assets/admin/mpwem_event_edit_shared.css',
					['mpwem_event_edit_classic'],
					$this->get_asset_version('assets/admin/mpwem_event_edit_shared.css')
				);
				wp_enqueue_style(
					'mpwem-post-list-modern',
					MPWEM_PLUGIN_URL . '/assets/admin/css/mpwem-post-list-modern.css',
					[],
					$this->get_asset_version('assets/admin/css/mpwem-post-list-modern.css')
				);
			}

			wp_enqueue_script(
				'mpwem_event_edit',
				MPWEM_PLUGIN_URL . '/assets/admin/mpwem_event_edit.js',
				['jquery', 'mpwem_admin'],
				$this->get_asset_version('assets/admin/mpwem_event_edit.js'),
				true
			);

			wp_localize_script(
				'mpwem_event_edit',
				'mpwemEventEdit',
				[
					'ajax_url'      => admin_url('admin-ajax.php'),
					'admin_nonce'   => wp_create_nonce('mpwem_admin_nonce'),
					'create_nonce'  => wp_create_nonce(self::NONCE_ACTION_CREATE),
					'term_nonce'    => wp_create_nonce('mpwem_add_event_taxonomy_term'),
					'speaker_nonce' => wp_create_nonce('mpwem_speaker_list'),
					'page_url'      => admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=' . self::PAGE_SLUG),
					'speaker'       => [
						'modalTitle'      => __('Add New Speaker', 'mage-eventpress'),
						'modalSubtitle'   => __('Create a speaker profile and assign it to this event.', 'mage-eventpress'),
						'nameLabel'       => __('Speaker Name', 'mage-eventpress'),
						'namePlaceholder' => __('e.g. Alex Rivera', 'mage-eventpress'),
						'roleLabel'       => __('Role / Title', 'mage-eventpress'),
						'rolePlaceholder' => __('e.g. Keynote Speaker · CEO, TechVision', 'mage-eventpress'),
						'descLabel'       => __('Description', 'mage-eventpress'),
						'descPlaceholder' => __('Short biography shown on event pages…', 'mage-eventpress'),
						'imageLabel'      => __('Featured Image', 'mage-eventpress'),
						'imageSelect'     => __('Select Image', 'mage-eventpress'),
						'imageChange'     => __('Change Image', 'mage-eventpress'),
						'imageRemove'     => __('Remove', 'mage-eventpress'),
						'statusLabel'     => __('Status', 'mage-eventpress'),
						'statusPublish'   => __('Publish', 'mage-eventpress'),
						'statusDraft'     => __('Draft', 'mage-eventpress'),
						'cancel'          => __('Cancel', 'mage-eventpress'),
						'save'            => __('Create Speaker', 'mage-eventpress'),
						'saving'          => __('Creating…', 'mage-eventpress'),
						'nameRequired'    => __('Please enter a speaker name.', 'mage-eventpress'),
						'createError'     => __('Could not create speaker. Please try again.', 'mage-eventpress'),
						'createSuccess'   => __('Speaker created successfully.', 'mage-eventpress'),
					],
					'advanced'      => $this->get_advanced_step_strings(),
					'hide_old_date' => MPWEM_Global_Function::get_settings('general_setting_sec', 'mep_hide_old_date', 'yes'),
				]
			);
		}

		/**
		 * Translatable text for the section headers and the guide card of the Advanced
		 * step, which mpwem_event_edit.js builds. Keys match the `key` of each section
		 * and guide entry there; the script keeps its English text as the fallback.
		 *
		 * @return array<string, mixed>
		 */
		private function get_advanced_step_strings(): array
		{
			return [
				'toggleSection' => __('Toggle section', 'mage-eventpress'),
				'sections'      => [
					'template'        => ['title' => __('Page Template', 'mage-eventpress'), 'desc' => __('Choose the public event detail layout.', 'mage-eventpress')],
					'attendee_form'   => ['title' => __('Attendee Form', 'mage-eventpress'), 'desc' => __('Choose registration fields and attendee form behavior for this event.', 'mage-eventpress')],
					'terms'           => ['title' => __('Terms & Conditions', 'mage-eventpress'), 'desc' => __('Show the attendee-facing terms content for this event.', 'mage-eventpress')],
					'faq'             => ['title' => __('FAQs', 'mage-eventpress'), 'desc' => __('Answer common attendee questions before checkout.', 'mage-eventpress')],
					'timeline'        => ['title' => __('Timeline', 'mage-eventpress'), 'desc' => __('Show the event flow in an organized attendee-friendly format.', 'mage-eventpress')],
					'related'         => ['title' => __('Related Events', 'mage-eventpress'), 'desc' => __('Promote similar or upcoming events alongside this one.', 'mage-eventpress')],
					'email'           => ['title' => __('Email Message', 'mage-eventpress'), 'desc' => __('Customize attendee confirmation email content.', 'mage-eventpress')],
					'email_reminder'  => ['title' => __('Email Reminder', 'mage-eventpress'), 'desc' => __('Schedule attendee reminder emails without changing the addon settings flow.', 'mage-eventpress')],
					'pdf_custom_text' => ['title' => __('PDF Custom Text', 'mage-eventpress'), 'desc' => __('Manage the custom text used in PDF ticket output.', 'mage-eventpress')],
					'seo'             => ['title' => __('SEO & Schema', 'mage-eventpress'), 'desc' => __('Control rich result details used by search engines.', 'mage-eventpress')],
					'deposit'         => ['title' => __('Deposit / Partial Payment', 'mage-eventpress'), 'desc' => __('Override the global deposit setting for this specific event.', 'mage-eventpress')],
					'settings'        => ['title' => __('Access & Settings', 'mage-eventpress'), 'desc' => __('Control event SKU, visibility, and member-only access.', 'mage-eventpress')],
				],
				'guide'         => [
					'template'        => ['title' => __('Template', 'mage-eventpress'), 'desc' => __('Choose the event page design first. This controls the visitor-facing layout.', 'mage-eventpress')],
					'faq'             => ['title' => __('FAQs', 'mage-eventpress'), 'desc' => __('Enable this when buyers may ask common questions before booking.', 'mage-eventpress')],
					'timeline'        => ['title' => __('Timeline', 'mage-eventpress'), 'desc' => __('Use this for agenda items, session flow, or key moments during the event.', 'mage-eventpress')],
					'related'         => ['title' => __('Related Events', 'mage-eventpress'), 'desc' => __('Show similar or upcoming events when you want to cross-promote more listings.', 'mage-eventpress')],
					'email'           => ['title' => __('Email Message', 'mage-eventpress'), 'desc' => __('Edit the attendee confirmation message and insert dynamic tags where needed.', 'mage-eventpress')],
					'pdf_custom_text' => ['title' => __('PDF Custom Text', 'mage-eventpress'), 'desc' => __('Use this when Event Pro is active and you want custom copy printed on PDF tickets.', 'mage-eventpress')],
					'seo'             => ['title' => __('SEO & Schema', 'mage-eventpress'), 'desc' => __('Complete this only when search result presentation and structured data matter.', 'mage-eventpress')],
				],
			];
		}

		private function current_user_can_manage_taxonomy(string $taxonomy): bool
		{
			$taxonomy_object = get_taxonomy($taxonomy);
			if (! $taxonomy_object || ! isset($taxonomy_object->cap->manage_terms)) {
				return current_user_can('manage_categories');
			}

			return current_user_can($taxonomy_object->cap->manage_terms);
		}

		public function render_page(): void
		{
			if (! $this->can_manage_events()) {
				wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'mage-eventpress'));
			}

			$post_id = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
			$post    = $post_id ? get_post($post_id) : null;

			if (! $post_id) {
				$new_post_id = $this->create_draft_event();

				if (! is_wp_error($new_post_id) && $new_post_id > 0) {
					wp_safe_redirect($this->edit_url((int) $new_post_id, 'basic'));
					exit;
				}
			}

			if ($post_id && (! $post || $post->post_type !== self::POST_TYPE)) {
				wp_die(esc_html__('Invalid event ID.', 'mage-eventpress'));
			}

			if ($post_id && ! current_user_can('edit_post', $post_id)) {
				wp_die(esc_html__('Sorry, you are not allowed to edit this event.', 'mage-eventpress'));
			}

			$steps = [
				['key' => 'basic', 'label' => __('Basic Info', 'mage-eventpress'), 'panel' => '#mpwem_wizard_basic'],
				['key' => 'tickets', 'label' => __('Ticket & Pricing', 'mage-eventpress'), 'panel' => '#mpwem_wizard_tickets'],
				['key' => 'date', 'label' => __('Date & Time', 'mage-eventpress'), 'panel' => '#mpwem_wizard_date'],
				['key' => 'display', 'label' => __('Advanced', 'mage-eventpress'), 'panel' => '#mpwem_wizard_display'],
			];
			$steps = apply_filters('mpwem_event_edit_steps', $steps, $post_id);

			$event_infos = $post_id ? MPWEM_Functions::get_all_info($post_id) : [];

			$single_event_setting_sec = is_array($event_infos) && array_key_exists( 'single_event_setting_sec', $event_infos ) ? $event_infos['single_event_setting_sec'] : [];
			$speaker_status = 'yes'; // Speaker list is always enabled (on/off setting removed).

			$back_to_list = admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=mep_event_lists');
			$screen_title = $post_id && $post ? $post->post_title : __('Create Event', 'mage-eventpress');
			if ($post_id && '' === trim((string) $screen_title)) {
				$screen_title = sprintf(__('Edit Event #%d', 'mage-eventpress'), $post_id);
			}
			$featured_id  = $post_id ? (int) get_post_thumbnail_id($post_id) : 0;
			$featured_url = $featured_id ? wp_get_attachment_image_url($featured_id, 'medium') : '';
			$classical_url = $post_id ? $this->get_editor_switch_url('classic', $post_id) : '';
			$frontend_url = $post_id ? get_permalink($post_id) : '';
			$is_published = $post && $post->post_status === 'publish';
			$can_publish  = $post_id && current_user_can('publish_post', $post_id);
			$can_trash    = $post_id && current_user_can('delete_post', $post_id);

			// Post-save confirmation flag (also mirrored in the redirect query string for JS).
			$save_notice = '';
			foreach (array('published', 'drafted', 'saved') as $notice_flag) {
				if (isset($_GET[$notice_flag]) && (string) wp_unslash($_GET[$notice_flag]) === '1') {
					$save_notice = $notice_flag;
					break;
				}
			}

		?>
			<div class="mpwem-event-wizard is-loading" data-event-id="<?php echo esc_attr($post_id); ?>" data-is-published="<?php echo $is_published ? '1' : '0'; ?>" data-can-publish="<?php echo $can_publish ? '1' : '0'; ?>" data-frontend-url="<?php echo esc_url($frontend_url); ?>" data-save-notice="<?php echo esc_attr($save_notice); ?>">
				<div class="mpwem-event-wizard__skeleton" aria-hidden="true">
					<div class="mpwem-skeleton-topbar">
						<span class="mpwem-skeleton-line mpwem-skeleton-line--back"></span>
						<div class="mpwem-skeleton-title-group">
							<span class="mpwem-skeleton-line mpwem-skeleton-line--title"></span>
							<!-- <span class="mpwem-skeleton-line mpwem-skeleton-line--subtitle"></span> -->
						</div>
						<span class="mpwem-skeleton-line mpwem-skeleton-line--action"></span>
					</div>
					<div class="mpwem-skeleton-steps">
						<?php foreach ($steps as $step) : ?>
							<span class="mpwem-skeleton-pill"></span>
						<?php endforeach; ?>
					</div>
					<div class="mpwem-skeleton-layout">
						<div class="mpwem-skeleton-main">
							<div class="mpwem-skeleton-card">
								<div class="mpwem-skeleton-card__head">
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-title"></span>
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-subtitle"></span>
								</div>
								<div class="mpwem-skeleton-advanced-list">
									<?php for ($i = 0; $i < 6; $i++) : ?>
										<div class="mpwem-skeleton-section">
											<div class="mpwem-skeleton-section__head">
												<span class="mpwem-skeleton-block mpwem-skeleton-block--badge"></span>
												<div class="mpwem-skeleton-section__text">
													<span class="mpwem-skeleton-line mpwem-skeleton-line--section-title"></span>
													<span class="mpwem-skeleton-line mpwem-skeleton-line--section-copy"></span>
												</div>
												<span class="mpwem-skeleton-block mpwem-skeleton-block--toggle"></span>
											</div>
											<?php if ($i === 0) : ?>
												<div class="mpwem-skeleton-template-grid">
													<span class="mpwem-skeleton-block mpwem-skeleton-block--template"></span>
													<span class="mpwem-skeleton-block mpwem-skeleton-block--template"></span>
													<span class="mpwem-skeleton-block mpwem-skeleton-block--template"></span>
												</div>
											<?php else : ?>
												<div class="mpwem-skeleton-section__body">
													<span class="mpwem-skeleton-block mpwem-skeleton-block--input"></span>
												</div>
											<?php endif; ?>
										</div>
									<?php endfor; ?>
								</div>
							</div>
							<div class="mpwem-skeleton-card">
								<div class="mpwem-skeleton-card__head">
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-title"></span>
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-subtitle"></span>
								</div>
								<div class="mpwem-skeleton-grid">
									<span class="mpwem-skeleton-block mpwem-skeleton-block--input"></span>
									<span class="mpwem-skeleton-block mpwem-skeleton-block--input"></span>
									<span class="mpwem-skeleton-block mpwem-skeleton-block--input"></span>
									<span class="mpwem-skeleton-block mpwem-skeleton-block--input"></span>
								</div>
							</div>
						</div>
						<div class="mpwem-skeleton-sidebar">
							<div class="mpwem-skeleton-card">
								<div class="mpwem-skeleton-card__head">
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-title"></span>
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-subtitle"></span>
								</div>
								<div class="mpwem-skeleton-guide">
									<?php for ($i = 0; $i < 6; $i++) : ?>
										<div class="mpwem-skeleton-guide__item">
											<span class="mpwem-skeleton-block mpwem-skeleton-block--guide-dot"></span>
											<div class="mpwem-skeleton-guide__text">
												<span class="mpwem-skeleton-line mpwem-skeleton-line--guide-title"></span>
												<span class="mpwem-skeleton-line mpwem-skeleton-line--guide-copy"></span>
											</div>
										</div>
									<?php endfor; ?>
								</div>
							</div>
							<div class="mpwem-skeleton-card">
								<div class="mpwem-skeleton-card__head">
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-title"></span>
									<span class="mpwem-skeleton-line mpwem-skeleton-line--card-subtitle"></span>
								</div>
								<span class="mpwem-skeleton-block mpwem-skeleton-block--image"></span>
							</div>
						</div>
					</div>
				</div>
				<header class="mpwem-event-wizard__topbar">
					<div class="mpwem-event-wizard__topbar-inner">
						<a class="mpwem-link mpwem-event-wizard__back" href="<?php echo esc_url($back_to_list); ?>" aria-label="<?php esc_attr_e('Back to Events', 'mage-eventpress'); ?>" title="<?php esc_attr_e('Back to Events', 'mage-eventpress'); ?>">
							<span class="dashicons dashicons-arrow-left-alt" aria-hidden="true"></span>
						</a>
						<div class="mpwem-event-wizard__title">
							<h1 title="<?php echo esc_attr($screen_title); ?>"><?php echo esc_html($screen_title); ?></h1>
						</div>
						<nav class="mpwem-event-wizard__steps" aria-label="<?php esc_attr_e('Event steps', 'mage-eventpress'); ?>">
							<div class="mpwem-event-wizard__steps-inner">
								<?php foreach ($steps as $step) : ?>
									<button
										type="button"
										class="mpwem-step"
										data-step-key="<?php echo esc_attr($step['key']); ?>"
										data-panel="<?php echo esc_attr($step['panel']); ?>">
										<span class="mpwem-step__label"><?php echo esc_html($step['label']); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
						</nav>
						<div class="mpwem-event-wizard__actions">
							<?php if (! $is_published) : ?>
								<button type="button" class="button mpwem-wizard-save-draft"><?php esc_html_e('Save as Draft', 'mage-eventpress'); ?></button>
							<?php endif; ?>
							<?php
							$show_status_menu = $classical_url || $frontend_url || ($is_published && $can_publish) || $can_trash;
							$current_status   = $post ? $post->post_status : 'draft';
							$status_object    = get_post_status_object($current_status);
							$status_label     = $status_object ? $status_object->label : ucfirst($current_status);
							$status_modifiers = array(
								'publish' => 'is-published',
								'draft'   => 'is-draft',
								'pending' => 'is-pending',
								'future'  => 'is-scheduled',
								'private' => 'is-private',
							);
							$status_modifier  = isset($status_modifiers[$current_status]) ? $status_modifiers[$current_status] : 'is-draft';
							?>
							<span class="mpwem-status-badge <?php echo esc_attr($status_modifier); ?>"><?php echo esc_html($status_label); ?></span>
							<?php if ($post_id && 'yes' === get_post_meta($post_id, 'mep_event_cancelled', true)) : ?>
								<span class="mpwem-status-badge is-cancelled"><?php esc_html_e('Cancelled', 'mage-eventpress'); ?></span>
							<?php endif; ?>
							<div class="mpwem-status-actions">
								<?php if ($is_published) : ?>
									<button type="button" class="button button-primary mpwem-status-actions__primary" data-status-action=""><?php esc_html_e('Update', 'mage-eventpress'); ?></button>
								<?php elseif ($can_publish) : ?>
									<button type="button" class="button button-primary mpwem-status-actions__primary" data-status-action="publish"><?php esc_html_e('Publish', 'mage-eventpress'); ?></button>
								<?php endif; ?>
								<?php if ($show_status_menu) : ?>
									<div class="mpwem-status-actions__menu-wrap">
										<button
											type="button"
											class="button button-primary mpwem-status-actions__toggle"
											aria-haspopup="true"
											aria-expanded="false"
											aria-label="<?php esc_attr_e('More status actions', 'mage-eventpress'); ?>">
											<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
										</button>
										<div class="mpwem-status-actions__menu" role="menu">
											<?php if ($classical_url) : ?>
												<a href="<?php echo esc_url($classical_url); ?>" class="mpwem-status-actions__menu-item">
													<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
													<?php esc_html_e('Classic editor', 'mage-eventpress'); ?>
												</a>
											<?php endif; ?>
											<?php if ($frontend_url) : ?>
												<a href="<?php echo esc_url($frontend_url); ?>" class="mpwem-status-actions__menu-item" target="_blank">
													<span class="dashicons dashicons-external" aria-hidden="true"></span>
													<?php esc_html_e('View Event', 'mage-eventpress'); ?>
												</a>
											<?php endif; ?>
											<?php if ($is_published && $can_publish) : ?>
												<button type="button" class="mpwem-status-actions__menu-item" role="menuitem" data-status-action="draft"><?php esc_html_e('Switch to Draft', 'mage-eventpress'); ?></button>
											<?php endif; ?>
											<?php if ($post_id && class_exists('MPWEM_Event_Status_Settings')) : ?>
												<?php // A link, not a button: every button in this menu submits the form. ?>
												<a href="#mpwem_event_status_card" class="mpwem-status-actions__menu-item" role="menuitem" data-mpwem-goto-event-status>
													<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
													<?php echo 'yes' === get_post_meta($post_id, 'mep_event_cancelled', true) ? esc_html__('Restore Event', 'mage-eventpress') : esc_html__('Cancel Event', 'mage-eventpress'); ?>
												</a>
											<?php endif; ?>
											<?php if ($can_trash) : ?>
												<button type="button" class="mpwem-status-actions__menu-item is-danger" role="menuitem" data-status-action="trash"><?php esc_html_e('Move to Trash', 'mage-eventpress'); ?></button>
											<?php endif; ?>
										</div>
									</div>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</header>

				<main class="mpwem-event-wizard__main">
					<div class="mpwem-event-wizard__container">
						<div class="mpwem-wizard-notice" aria-live="polite" style="display:none;"></div>

						<?php if (! $post_id) : ?>
							<div class="mpwem-wizard-empty">
								<p><?php esc_html_e('Create a new event to start editing.', 'mage-eventpress'); ?></p>
								<button type="button" class="button button-primary mpwem-wizard-create">
									<?php esc_html_e('Create New Event', 'mage-eventpress'); ?>
								</button>
							</div>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="mpwem-event-edit-form">
								<input type="hidden" name="action" value="mpwem_event_edit_save" />
								<input type="hidden" name="post_ID" id="post_ID" value="<?php echo esc_attr($post_id); ?>" />
								<input type="hidden" name="mpwem_post_status_action" id="mpwem_post_status_action" value="" />
								<input type="hidden" name="mpwem_active_step" id="mpwem_active_step" value="basic" />
								<input type="hidden" name="mpwem_quiet_save" id="mpwem_quiet_save" value="" />
								<input type="hidden" name="mpwem_modern_editor_save" value="1" />
								<?php wp_nonce_field(self::NONCE_ACTION_SAVE, '_mpwem_edit_nonce'); ?>
								<?php wp_nonce_field('mpwem_type_nonce', 'mpwem_type_nonce'); ?>
								<?php wp_nonce_field('mep_fw_nonce', 'mep_fw_nonce'); ?>

								<div class="mpwem-event-wizard__content">
									<div class="mpwem-wizard-panels">
										<!-- Step 1: Basic -->
										<section class="mpwem-wizard-panel mp_tab_item" data-tab-item="#mpwem_wizard_basic">
											<div class="mpwem-event-wizard__grid">
												<div class="mpwem-event-wizard__main">
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Basic Info', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Basic Information', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('The core details of your event.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<label class="mpwem-field">
																<span class="mpwem-field__label"><?php esc_html_e('Event Title', 'mage-eventpress'); ?> <span class="required">*</span></span>
																<input id="title" name="post_title" type="text" class="regular-text mpwem-input" value="<?php echo esc_attr($post ? $post->post_title : ''); ?>" required />
															</label>

															<div class="mpwem-field mpwem-field--description">
																<span class="mpwem-field__label"><?php esc_html_e('Description', 'mage-eventpress'); ?></span>
																<?php
																wp_editor(
																	$post ? $post->post_content : '',
																	'mpwem_wizard_content',
																	[
																		'textarea_name' => 'content',
																		'textarea_rows' => 28,
																		'media_buttons' => true,
																		'tinymce'       => [
																			'content_style' => 'body{padding:16px 18px!important;margin:0;box-sizing:border-box;}body.mce-content-body{padding:16px 18px!important;}p{margin:0 0 1em;}',
																		],
																	]
																);
																?>
															</div>
														</div>
													</div>
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Venue', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Venue/Location', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Where will this event take place?', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<div class="mpwem-panel-mount" id="mpwem_wizard_venue_mount"></div>
														</div>
													</div>
													<?php
													$event_speaker_enabled = $post_id ? get_post_meta($post_id, 'mep_event_enable_speaker', true) : '';
													if ('' === $event_speaker_enabled) {
														$event_speaker_enabled = 'no';
													}
													$speaker_is_enabled = ($event_speaker_enabled === 'yes');
													?>
													<div class="mpwem-card" id="mpwem_wizard_speaker_card">
														<div class="mpwem-card__head mpwem-card__head--toggle">
															<div class="mpwem-card__head-copy">
																<span class="mpwem-section-pill"><?php esc_html_e('Speaker', 'mage-eventpress'); ?></span>
																<h2><?php esc_html_e('Speaker Information', 'mage-eventpress'); ?></h2>
																<p><?php esc_html_e('Enable this to select speakers for this event. When disabled, the speaker section will not appear on the event page.', 'mage-eventpress'); ?></p>
															</div>
															<div class="mpwem-card__head-actions">
																<label class="mpwem-event-setting-card__switch">
																	<input type="checkbox" name="mep_event_enable_speaker" id="mpwem_enable_speaker_toggle" value="yes" data-no-mpwem-switch="1" <?php checked($speaker_is_enabled); ?> />
																	<span class="mpwem-event-setting-card__switch-ui" aria-hidden="true"></span>
																</label>
															</div>
														</div>
														<div class="mpwem-card__body" id="mpwem_speaker_card_body"<?php echo $speaker_is_enabled ? '' : ' style="display:none;"'; ?>>
															<div class="mpwem-panel-mount" id="mpwem_wizard_speaker_mount"></div>
														</div>
													</div>
												</div>
												<aside class="mpwem-event-wizard__sidebar">
												<div class="mpwem-sidebar-single-card">
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Media', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Featured Image', 'mage-eventpress'); ?> <span class="required">*</span></h2>
															<p><?php esc_html_e('Main event thumbnail.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<input type="hidden" name="_thumbnail_id" id="mpwem_featured_image_id" value="<?php echo esc_attr($featured_id); ?>" />
															<div class="mpwem-featured-image" data-has-image="<?php echo esc_attr($featured_id ? '1' : '0'); ?>">
																<div class="mpwem-featured-image__filled"<?php echo $featured_id ? '' : ' style="display:none;"'; ?>>
																	<div class="mpwem-featured-image__preview">
																		<?php if ($featured_url) : ?>
																			<img src="<?php echo esc_url($featured_url); ?>" alt="" />
																		<?php endif; ?>
																		<div class="mpwem-featured-image__actions">
																			<button type="button" class="button mpwem-featured-select mpwem-featured-change">
																				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3M16 8l-4-4-4 4M12 4v12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
																				<?php esc_html_e('Change', 'mage-eventpress'); ?>
																			</button>
																			<button type="button" class="button mpwem-featured-remove" aria-label="<?php esc_attr_e('Remove image', 'mage-eventpress'); ?>">
																				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 011-1h6a1 1 0 011 1v2m2 0v14a1 1 0 01-1 1H7a1 1 0 01-1-1V6h12z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
																			</button>
																		</div>
																	</div>
																</div>
																<button type="button" class="mpwem-featured-image__dropzone mpwem-featured-select"<?php echo $featured_id ? ' style="display:none;"' : ''; ?>>
																	<span class="mpwem-featured-image__dropzone-icon" aria-hidden="true">
																		<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 16V4m0 0L7 9m5-5l5 5M5 20h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
																	</span>
																	<span class="mpwem-featured-image__dropzone-title"><?php esc_html_e('Click to upload a featured image', 'mage-eventpress'); ?></span>
																	<span class="mpwem-featured-image__dropzone-hint"><?php esc_html_e('JPG or PNG, up to 10MB', 'mage-eventpress'); ?></span>
																</button>
															</div>
														</div>
													</div>
													<div class="mpwem-card" id="mpwem_gallery_images_card">
														<div class="mpwem-card__head">
															<div class="mpwem-card__head-copy">
																<span class="mpwem-section-pill"><?php esc_html_e('Media', 'mage-eventpress'); ?></span>
																<h2><?php esc_html_e('Gallery Images', 'mage-eventpress'); ?></h2>
																<p><?php esc_html_e('Additional photos.', 'mage-eventpress'); ?></p>
															</div>
															<div class="mpwem-card__head-actions" id="mpwem_gallery_images_card_toggle"></div>
														</div>
														<div class="mpwem-card__body">
															<div class="mpwem-media-mount" id="mpwem_wizard_media_mount_basic"></div>
														</div>
													</div>
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Media', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Event List Thumbnail', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Thumbnail used in event listing layouts.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<div class="mpwem-media-mount" id="mpwem_wizard_thumbnail_mount_basic"></div>
														</div>
													</div>
													<?php
													$this->render_slug_card($post_id);
													$this->render_category_card($post_id);
													$this->render_organizer_card($post_id);
													$this->render_tag_card($post_id);
													?>
												</div>
												</aside>
											</div>
										</section>

										<!-- Step 2: Tickets -->
										<section class="mpwem-wizard-panel mp_tab_item" data-tab-item="#mpwem_wizard_tickets">
											<div class="mpwem-event-wizard__grid">
												<div class="mpwem-event-wizard__main">
													<?php if (class_exists('MPWEM_Event_Status_Settings')) : ?>
														<div class="mpwem-card" id="mpwem_event_status_card">
															<div class="mpwem-card__head">
																<span class="mpwem-section-pill"><?php esc_html_e('Status', 'mage-eventpress'); ?></span>
																<h2><?php esc_html_e('Event Status', 'mage-eventpress'); ?></h2>
																<p><?php esc_html_e('Cancel the event without deleting it. Visitors still see it, clearly marked as cancelled, and cannot book.', 'mage-eventpress'); ?></p>
															</div>
															<div class="mpwem-card__body">
																<?php MPWEM_Event_Status_Settings::render_fields($post_id); ?>
															</div>
														</div>
													<?php endif; ?>
													<div class="mpwem-card" id="mpwem_event_mode_card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Tickets', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Registration & Tickets Settings', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Configure how users register or purchase tickets for this event.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<div class="mpwem-field">
																<span class="mpwem-field__label"><?php esc_html_e('Event Mode', 'mage-eventpress'); ?></span>
																<?php 
																$current_mode = get_post_meta($post_id, 'mep_reg_status', true);
																if (empty($current_mode)) {
																	$current_mode = 'on';
																}
																$has_woo = MPWEM_Global_Function::has_woocommerce();
																?>
																<input type="hidden" name="mep_reg_status" id="mep_reg_status" value="<?php echo esc_attr($current_mode); ?>" />
																
																<div class="mpwem-event-type-toggle" id="mpwem_event_mode_toggle" style="margin-top: 10px; grid-template-columns: repeat(2, 1fr);">
																	<div class="mpwem-event-type-option <?php echo ($current_mode === 'on') ? 'is-active' : ''; ?>" data-value="on">
																		<span class="dashicons dashicons-tickets-alt"></span>
																		<div>
																			<strong><?php esc_html_e('Ticket-Selling', 'mage-eventpress'); ?></strong>
																			<small>
																				<?php 
																				if (!$has_woo) {
																					esc_html_e('Explore Only (No WooCommerce)', 'mage-eventpress');
																				} else {
																					esc_html_e('Paid Registration', 'mage-eventpress');
																				}
																				?>
																			</small>
																		</div>
																	</div>
																	<div class="mpwem-event-type-option <?php echo ($current_mode === 'rsvp') ? 'is-active' : ''; ?>" data-value="rsvp">
																		<span class="dashicons dashicons-email-alt"></span>
																		<div>
																			<strong><?php esc_html_e('RSVP', 'mage-eventpress'); ?></strong>
																			<small><?php esc_html_e('Free Registration', 'mage-eventpress'); ?></small>
																		</div>
																	</div>
																	<div class="mpwem-event-type-option <?php echo ($current_mode === 'off') ? 'is-active' : ''; ?>" data-value="off">
																		<span class="dashicons dashicons-list-view"></span>
																		<div>
																			<strong><?php esc_html_e('Listing-Only', 'mage-eventpress'); ?></strong>
																			<small><?php esc_html_e('No Registration', 'mage-eventpress'); ?></small>
																		</div>
																	</div>
																	<div class="mpwem-event-type-option <?php echo ($current_mode === 'announcement') ? 'is-active' : ''; ?>" data-value="announcement">
																		<span class="dashicons dashicons-megaphone"></span>
																		<div>
																			<strong><?php esc_html_e('Announcement', 'mage-eventpress'); ?></strong>
																			<small><?php esc_html_e('Notice + Enquiry Form', 'mage-eventpress'); ?></small>
																		</div>
																	</div>
																</div>
															</div>
														</div>
													</div>

													<div id="mpwem_wizard_ticket_details_section">
														<div class="mpwem-panel-mount mpwem-ticket-legacy-mount" id="mpwem_wizard_tickets_mount"></div>
														<div class="mpwem-card" id="mpwem_wizard_extra_services_card" style="display:none;">
															<div class="mpwem-card__head">
																<span class="mpwem-section-pill"><?php esc_html_e('Add-ons', 'mage-eventpress'); ?></span>
																<h2><?php esc_html_e('Extra Services', 'mage-eventpress'); ?></h2>
																<p><?php esc_html_e('Optional add-ons that attendees can purchase with tickets.', 'mage-eventpress'); ?></p>
															</div>
															<div class="mpwem-card__body">
																<div class="mpwem_style" id="mpwem_extra_service_global_qty_mount">
																	<?php do_action('mpwem_before_extra_services_mount', $post_id); ?>
																</div>
																<div class="mpwem-panel-mount" id="mpwem_wizard_extra_services_mount"></div>
															</div>
														</div>
														<?php $this->render_seat_plan_panel($post_id); ?>
														<div class="mpwem-card" id="mpwem_wizard_tax_card" style="display:none;">
															<div class="mpwem-card__head">
																<span class="mpwem-section-pill"><?php esc_html_e('Tax', 'mage-eventpress'); ?></span>
																<h2><?php esc_html_e('Tax Settings', 'mage-eventpress'); ?></h2>
																<p><?php esc_html_e('Configure how tax applies to this event\'s tickets.', 'mage-eventpress'); ?></p>
															</div>
															<div class="mpwem-card__body">
																<div class="mpwem-panel-mount" id="mpwem_wizard_tax_mount"></div>
															</div>
														</div>
														<div class="mpwem-ticket-modal" id="mpwem_ticket_editor_modal" aria-hidden="true">
															<div class="mpwem-ticket-modal__backdrop" data-mpwem-ticket-modal-close></div>
															<div class="mpwem-ticket-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mpwem_ticket_modal_title">
																<div class="mpwem-ticket-modal__header">
																	<div class="mpwem-ticket-modal__header-copy">
																		<h3 id="mpwem_ticket_modal_title"><?php esc_html_e('Manage ticket types', 'mage-eventpress'); ?></h3>
																		<p id="mpwem_ticket_modal_description"><?php esc_html_e('Edit pricing, capacities, advanced columns, and ticket settings without leaving this step.', 'mage-eventpress'); ?></p>
																	</div>
																	<div class="mpwem-ticket-modal__header-actions">
																		<div id="mpwem_ticket_modal_advance_toggle"></div>
																		<button type="button" class="mpwem-ticket-modal__close" aria-label="<?php esc_attr_e('Close ticket editor', 'mage-eventpress'); ?>" data-mpwem-ticket-modal-close>
																			<span class="dashicons dashicons-no-alt"></span>
																		</button>
																	</div>
																</div>
																<div class="mpwem-ticket-modal__body">
																	<div class="mpwem-ticket-modal__mount" id="mpwem_ticket_modal_mount"></div>
																</div>
																<div class="mpwem-ticket-modal__footer">
																	<div class="mpwem-ticket-modal__footer-start" id="mpwem_ticket_modal_footer_start"></div>
																	<div class="mpwem-ticket-modal__footer-actions">
																		<button type="button" class="button mpwem-ticket-modal__footer-btn" data-mpwem-ticket-modal-close><?php esc_html_e('Cancel', 'mage-eventpress'); ?></button>
																		<button type="button" class="button button-primary mpwem-ticket-modal__footer-btn mpwem-ticket-modal__save"><?php esc_html_e('Save Changes', 'mage-eventpress'); ?></button>
																	</div>
																</div>
															</div>
														</div>
														<div class="mpwem-ticket-modal" id="mpwem_extra_service_editor_modal" aria-hidden="true">
															<div class="mpwem-ticket-modal__backdrop" data-mpwem-extra-modal-close></div>
															<div class="mpwem-ticket-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mpwem_extra_service_modal_title">
																<div class="mpwem-ticket-modal__header">
																	<div class="mpwem-ticket-modal__header-copy">
																		<h3 id="mpwem_extra_service_modal_title"><?php esc_html_e('Manage extra services', 'mage-eventpress'); ?></h3>
																		<p id="mpwem_extra_service_modal_description"><?php esc_html_e('Edit optional add-ons, pricing, stock, and quantity settings without leaving this step.', 'mage-eventpress'); ?></p>
																	</div>
																	<div class="mpwem-ticket-modal__header-actions">
																		<button type="button" class="mpwem-ticket-modal__close" aria-label="<?php esc_attr_e('Close extra service editor', 'mage-eventpress'); ?>" data-mpwem-extra-modal-close>
																			<span class="dashicons dashicons-no-alt"></span>
																		</button>
																	</div>
																</div>
																<div class="mpwem-ticket-modal__body">
																	<div class="mpwem-ticket-modal__mount" id="mpwem_extra_service_modal_mount"></div>
																</div>
																<div class="mpwem-ticket-modal__footer">
																	<div class="mpwem-ticket-modal__footer-start" id="mpwem_extra_service_modal_footer_start"></div>
																	<div class="mpwem-ticket-modal__footer-actions">
																		<button type="button" class="button mpwem-ticket-modal__footer-btn" data-mpwem-extra-modal-close><?php esc_html_e('Cancel', 'mage-eventpress'); ?></button>
																		<button type="button" class="button button-primary mpwem-ticket-modal__footer-btn mpwem-extra-service-modal__save"><?php esc_html_e('Save Changes', 'mage-eventpress'); ?></button>
																	</div>
																</div>
															</div>
														</div>
													</div>
												</div>
												<aside class="mpwem-event-wizard__sidebar" id="mpwem_wizard_tickets_sidebar">
													<div class="mpwem-card" id="mpwem_wizard_payment_status_card" style="margin-bottom: 20px;">
														<div class="mpwem-card__body" id="mpwem_wizard_mode_help_card_banner"></div>
													</div>
													<?php $this->render_live_ticket_preview_card($post_id, 'tickets'); ?>
													<div class="mpwem-card mpwem-card--help mpwem-card--help-pricing" id="mpwem_wizard_pricing_help_card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Pricing', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Pricing Help', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Quick tips for tickets.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<p class="description"><?php esc_html_e('Ensure you have at least one ticket type defined to allow registrations.', 'mage-eventpress'); ?></p>
															<?php
															if (class_exists('MPWEM_Ticket_Price_Settings')) {
																MPWEM_Ticket_Price_Settings::render_shortcode_help($post_id, true);
															}
															?>
														</div>
													</div>
												</aside>
											</div>
										</section>

										<!-- Step 3: Date & Time -->
										<section class="mpwem-wizard-panel mp_tab_item" data-tab-item="#mpwem_wizard_date">
											<div class="mpwem-event-wizard__grid">
												<div class="mpwem-event-wizard__main">
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Date & Time', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Date & Time', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Schedule your event start and end times.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<div class="mpwem-panel-mount" id="mpwem_wizard_date_mount"></div>
														</div>
													</div>
													<div class="mpwem-ticket-modal" id="mpwem_particular_date_modal" aria-hidden="true">
														<div class="mpwem-ticket-modal__backdrop" data-mpwem-date-modal-close></div>
														<div class="mpwem-ticket-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mpwem_particular_date_modal_title">
															<div class="mpwem-ticket-modal__header">
																<div class="mpwem-ticket-modal__header-copy">
																	<h3 id="mpwem_particular_date_modal_title"><?php esc_html_e('Manage particular dates', 'mage-eventpress'); ?></h3>
																	<p id="mpwem_particular_date_modal_description"><?php esc_html_e('Edit specific event dates, times, and quantities without leaving this step.', 'mage-eventpress'); ?></p>
																</div>
																<div class="mpwem-ticket-modal__header-actions">
																	<button type="button" class="mpwem-ticket-modal__close" aria-label="<?php esc_attr_e('Close date editor', 'mage-eventpress'); ?>" data-mpwem-date-modal-close>
																		<span class="dashicons dashicons-no-alt"></span>
																	</button>
																</div>
															</div>
															<div class="mpwem-ticket-modal__body">
																<div class="mpwem-ticket-modal__mount" id="mpwem_particular_date_modal_mount"></div>
															</div>
															<div class="mpwem-ticket-modal__footer">
																<div class="mpwem-ticket-modal__footer-start" id="mpwem_particular_date_modal_footer_start"></div>
																<div class="mpwem-ticket-modal__footer-actions">
																	<button type="button" class="button mpwem-ticket-modal__footer-btn" data-mpwem-date-modal-close><?php esc_html_e('Cancel', 'mage-eventpress'); ?></button>
																	<button type="button" class="button button-primary mpwem-ticket-modal__footer-btn mpwem-date-modal__save"><?php esc_html_e('Save Changes', 'mage-eventpress'); ?></button>
																</div>
															</div>
														</div>
													</div>
												</div>
												<aside class="mpwem-event-wizard__sidebar">
													<?php $this->render_live_ticket_preview_card($post_id, 'date'); ?>
													<div class="mpwem-card mpwem-card--help mpwem-card--help-schedule">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Schedule', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Schedule Summary', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Review your event dates.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body" id="mpwem_schedule_summary_body"></div>
													</div>
												</aside>
											</div>
										</section>

										<!-- Step 4: Advanced -->
										<section class="mpwem-wizard-panel mp_tab_item" data-tab-item="#mpwem_wizard_display">
											<div class="mpwem-event-wizard__grid">
												<div class="mpwem-event-wizard__main">
													<div class="mpwem-card">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Advanced', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Advanced', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Templates, messaging, timeline, related events, and search visibility.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body mpwem-display-stack">
															<div class="mpwem-panel-mount" id="mpwem_wizard_template_mount"></div>
															<?php $attendee_pro_active = class_exists('MPWEM_Form_Settings'); ?>
															<div class="mpwem-panel-mount<?php echo $attendee_pro_active ? '' : ' mpwem-pro-inactive'; ?>" id="mpwem_wizard_attendee_form_mount" data-pro-feature="1" data-pro-active="<?php echo $attendee_pro_active ? '1' : '0'; ?>">
																<?php
																// Same rule as the frontend: an event that never saved the switch is on only when it already has attendee fields.
																$reg_form_status = MPWEM_Layout::is_attendee_form_enabled($post_id) ? 'on' : 'off';
																?>
														<?php if ($attendee_pro_active) : ?>
														<input type="checkbox" data-no-mpwem-switch="1" name="mep_event_reg_form_status" value="on" style="display:none;" <?php checked($reg_form_status, 'on'); ?> />
														<?php endif; ?>
																<?php if (! $attendee_pro_active) : ?>
																<div class="mpwem-pro-locked">
																	<span class="dashicons dashicons-lock" aria-hidden="true"></span>
																	<h4><?php esc_html_e('Attendee Form is a PRO feature', 'mage-eventpress'); ?></h4>
																	<p><?php esc_html_e('Collect custom attendee details during checkout by activating Event Booking Manager PRO.', 'mage-eventpress'); ?></p>
																</div>
																<?php endif; ?>
															</div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_terms_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_faq_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_timeline_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_related_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_email_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_email_reminder_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_pdf_custom_text_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_seo_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_deposit_mount"></div>
															<div class="mpwem-panel-mount" id="mpwem_wizard_settings_mount">
																<?php $this->render_event_setting_options($post_id); ?>
															</div>
														</div>
													</div>
												</div>
												<aside class="mpwem-event-wizard__sidebar">
													<?php $this->render_live_ticket_preview_card($post_id, 'advanced'); ?>
													<div class="mpwem-card mpwem-card--help mpwem-card--help-display">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Guide', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Quick Guide', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('A simple guide for the Advanced step sections.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<p class="description"><?php esc_html_e('Review each section below and enable only the parts this event actually needs.', 'mage-eventpress'); ?></p>
														</div>
													</div>
													<?php $this->render_waitlist_sidebar_option($post_id); ?>
													<?php $this->render_review_sidebar_option($post_id); ?>
													<div class="mpwem-card mpwem-card--danger mpwem-card--danger-advanced" id="mpwem_advanced_danger_zone">
														<div class="mpwem-card__head">
															<span class="mpwem-section-pill"><?php esc_html_e('Danger', 'mage-eventpress'); ?></span>
															<h2><?php esc_html_e('Danger Zone', 'mage-eventpress'); ?></h2>
															<p><?php esc_html_e('Use with care.', 'mage-eventpress'); ?></p>
														</div>
														<div class="mpwem-card__body">
															<div id="mpwem_wizard_danger_mount"></div>
														</div>
													</div>
												</aside>
											</div>
										</section>

										<?php
										do_action('mpwem_event_tab_setting_item', $post_id, $event_infos);
										do_action('mep_admin_event_details_before_tab_details_location', $post_id);
										do_action('mp_event_all_in_tab_item', $post_id);
										?>
									</div>
									<div class="mpwem-edit-page-additional" id="mpwem_edit_page_additional" style="display:none;">
										<div class="mpwem-card mpwem-card--help mpwem-card--help-additional">
											<div class="mpwem-card__head">
												<span class="mpwem-section-pill"><?php esc_html_e('Legacy', 'mage-eventpress'); ?></span>
												<h2><?php esc_html_e('Additional Sections', 'mage-eventpress'); ?></h2>
												<p><?php esc_html_e('Left in the current design for now until we place them into the new step flow.', 'mage-eventpress'); ?></p>
											</div>
											<div class="mpwem-card__body">
												<div class="mpwem-additional-panels" id="mpwem_additional_sections_mount"></div>
											</div>
										</div>
									</div>
								</div>
								<footer class="mpwem-event-wizard__footer">
									<div class="mpwem-wizard-footer-progress" aria-hidden="true"><span style="width: <?php echo esc_attr( round( 100 / max( 1, count( $steps ) ), 2 ) ); ?>%"></span></div>
									<div class="mpwem-event-wizard__footer-inner">
										<button type="button" class="button mpwem-wizard-prev" disabled><?php esc_html_e('Back', 'mage-eventpress'); ?></button>
										<div class="mpwem-event-wizard__footer-center">
											<span class="mpwem-wizard-step-num" aria-hidden="true">1</span>
											<div class="mpwem-wizard-step-text">
												<strong class="mpwem-wizard-step-name"><?php echo esc_html( $steps ? $steps[0]['label'] : '' ); ?></strong>
												<span class="mpwem-wizard-progress" aria-live="polite"></span>
											</div>
										</div>
										<button type="button" class="button button-primary mpwem-wizard-next"><?php esc_html_e('Next', 'mage-eventpress'); ?></button>
									</div>
								</footer>
								<div class="mpwem-confirm-modal" id="mpwem_reset_booking_modal" aria-hidden="true">
									<div class="mpwem-confirm-modal__backdrop"></div>
									<div class="mpwem-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mpwem_reset_booking_modal_title">
										<div class="mpwem-confirm-modal__head">
											<h3 id="mpwem_reset_booking_modal_title"><?php esc_html_e('Reset Booking Count?', 'mage-eventpress'); ?></h3>
											<button type="button" class="mpwem-confirm-modal__close" aria-label="<?php esc_attr_e('Close confirmation dialog', 'mage-eventpress'); ?>">&times;</button>
										</div>
										<div class="mpwem-confirm-modal__body">
											<p><?php esc_html_e('This will remove all booking information for this event, including the attendee list. This action cannot be undone.', 'mage-eventpress'); ?></p>
										</div>
										<div class="mpwem-confirm-modal__actions">
											<button type="button" class="button mpwem-confirm-cancel"><?php esc_html_e('Cancel', 'mage-eventpress'); ?></button>
											<button type="button" class="button mpwem-btn-danger mpwem-confirm-reset"><?php esc_html_e('Yes, Reset Booking', 'mage-eventpress'); ?></button>
										</div>
									</div>
								</div>
								<div class="mpwem-confirm-modal" id="mpwem_trash_event_modal" aria-hidden="true">
									<div class="mpwem-confirm-modal__backdrop"></div>
									<div class="mpwem-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mpwem_trash_event_modal_title">
										<div class="mpwem-confirm-modal__head">
											<h3 id="mpwem_trash_event_modal_title"><?php esc_html_e('Move Event to Trash?', 'mage-eventpress'); ?></h3>
											<button type="button" class="mpwem-confirm-modal__close" aria-label="<?php esc_attr_e('Close confirmation dialog', 'mage-eventpress'); ?>">&times;</button>
										</div>
										<div class="mpwem-confirm-modal__body">
											<p><?php esc_html_e('This event will be moved to the trash. You can restore it later from the Events trash list if needed.', 'mage-eventpress'); ?></p>
										</div>
										<div class="mpwem-confirm-modal__actions">
											<button type="button" class="button mpwem-confirm-cancel"><?php esc_html_e('Cancel', 'mage-eventpress'); ?></button>
											<button type="button" class="button mpwem-btn-danger mpwem-confirm-trash"><?php esc_html_e('Confirm', 'mage-eventpress'); ?></button>
										</div>
									</div>
								</div>
							</form>
						<?php endif; ?>
					</div>
				</main>
			</div>
<?php
		}

		/**
		 * Whether a FAQ/Timeline section has at least one item with BOTH a title
		 * and a (non-empty) description. Parallel arrays of titles and contents are
		 * compared by index; fully blank rows are ignored, but any row that has one
		 * of the two without the other makes the set incomplete.
		 *
		 * @param array $titles   Item titles (raw).
		 * @param array $contents Item descriptions / HTML bodies (raw).
		 */
		private function display_items_complete(array $titles, array $contents): bool
		{
			$started = 0;
			foreach ($titles as $i => $title) {
				$title   = trim((string) $title);
				$content = isset($contents[$i]) ? trim(wp_strip_all_tags(str_replace('&nbsp;', ' ', (string) $contents[$i]))) : '';
				if ('' === $title && '' === $content) {
					continue;
				}
				$started++;
				if ('' === $title || '' === $content) {
					return false;
				}
			}
			return $started > 0;
		}

		/**
		 * Whether any two Single/Particular date rows overlap, i.e. a row ends
		 * after the next row (by start time) begins. The front end shows such a
		 * row as one continuous range spanning the others. Rows without a start
		 * and end date are skipped, as the save routine drops them too.
		 *
		 * @param array $main_keys Field names of the main row: start date, start time, end date, end time.
		 * @param array $more_keys Field names of the "Add More Date" rows (posted as arrays), same order.
		 */
		private function date_rows_overlap(array $main_keys, array $more_keys): bool
		{
			$field = function ($key, $index = null) {
				$value = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
				if (null !== $index) {
					$value = is_array($value) && isset($value[$index]) ? $value[$index] : '';
				}
				return is_scalar($value) ? trim(sanitize_text_field((string) $value)) : '';
			};

			$rows = [[$field($main_keys[0]), $field($main_keys[1]), $field($main_keys[2]), $field($main_keys[3])]];
			$more = isset($_POST[$more_keys[0]]) && is_array($_POST[$more_keys[0]]) ? array_keys((array) $_POST[$more_keys[0]]) : [];
			foreach ($more as $i) {
				$rows[] = [$field($more_keys[0], $i), $field($more_keys[1], $i), $field($more_keys[2], $i), $field($more_keys[3], $i)];
			}

			$ranges = [];
			foreach ($rows as $row) {
				if ('' === $row[0] || '' === $row[2]) {
					continue;
				}
				$start = strtotime(trim($row[0] . ' ' . $row[1]));
				$end   = strtotime(trim($row[2] . ' ' . $row[3]));
				if (false !== $start && false !== $end) {
					$ranges[] = [$start, $end];
				}
			}

			usort($ranges, static function ($a, $b) {
				return $a[0] <=> $b[0];
			});
			for ($i = 1, $count = count($ranges); $i < $count; $i++) {
				if ($ranges[$i - 1][1] > $ranges[$i][0]) {
					return true;
				}
			}
			return false;
		}

		/**
		 * The wizard form has more fields than PHP's max_input_vars (default 1000)
		 * allows, so PHP silently drops everything past the limit (e.g. the Date
		 * step's fields). The browser therefore sends every field as one JSON
		 * list of [name, value] pairs; rebuild $_POST / $_REQUEST from it here,
		 * handling array-style names like `a[]` and `a[b][c]`.
		 */
		private function unpack_form_payload(): void
		{
			if (empty($_POST['mpwem_form_json']) || ! is_string($_POST['mpwem_form_json'])) {
				return;
			}

			$pairs = json_decode(wp_unslash($_POST['mpwem_form_json']), true);
			unset($_POST['mpwem_form_json'], $_REQUEST['mpwem_form_json']);
			if (! is_array($pairs)) {
				return;
			}

			$unpacked = [];
			foreach ($pairs as $pair) {
				if (! is_array($pair) || count($pair) !== 2 || ! is_string($pair[0]) || ! is_scalar($pair[1])) {
					continue;
				}
				$name  = $pair[0];
				$value = (string) $pair[1];
				if ('' === $name || ! preg_match('/^[^\[\]]+((\[[^\[\]]*\])*)$/', $name)) {
					continue;
				}
				preg_match_all('/^[^\[]+|(?<=\[)[^\]]*(?=\])/', $name, $m);
				$keys = $m[0];
				$ref  = &$unpacked;
				foreach ($keys as $i => $key) {
					$last = ($i === count($keys) - 1);
					if ('' === $key && $i > 0) {
						if ($last) {
							$ref[] = $value;
						} else {
							$ref[] = [];
							$ref   = &$ref[array_key_last($ref)];
						}
						continue;
					}
					if ($last) {
						$ref[$key] = $value;
					} else {
						if (! isset($ref[$key]) || ! is_array($ref[$key])) {
							$ref[$key] = [];
						}
						$ref = &$ref[$key];
					}
				}
				unset($ref);
			}

			// WordPress keeps superglobals slashed; handle_save() wp_unslash()es them.
			foreach ($unpacked as $key => $value) {
				$_POST[$key]    = wp_slash($value);
				$_REQUEST[$key] = $_POST[$key];
			}
		}

		/**
		 * Whether any posted ticket type carries a Sale Starts or Sale Ends date.
		 *
		 * Blank and template rows (no name and no price) are skipped, as the publish
		 * validation does. A time without a date does not count; the validation
		 * reports it.
		 *
		 * @param array $post Request fields, as in $_POST.
		 * @return bool
		 */
		public static function posted_tickets_have_sale_dates(array $post): bool
		{
			$names  = isset($post['option_name_t']) && is_array($post['option_name_t']) ? $post['option_name_t'] : [];
			$prices = isset($post['option_price_t']) && is_array($post['option_price_t']) ? $post['option_price_t'] : [];
			foreach ($names as $i => $name) {
				$name  = is_scalar($name) ? trim((string) $name) : '';
				$price = isset($prices[$i]) && is_scalar($prices[$i]) ? trim((string) $prices[$i]) : '';
				if ('' === $name && '' === $price) {
					continue;
				}
				foreach (['option_sale_start_date', 'option_sale_end_date'] as $field) {
					$value = isset($post[$field]) && is_array($post[$field]) && isset($post[$field][$i]) && is_scalar($post[$field][$i]) ? trim((string) $post[$field][$i]) : '';
					if ('' !== $value) {
						return true;
					}
				}
			}
			return false;
		}

		public function handle_save(): void
		{
			$this->unpack_form_payload();

			if (! $this->can_manage_events()) {
				wp_die(esc_html__('Sorry, you are not allowed to do that.', 'mage-eventpress'));
			}

			check_admin_referer(self::NONCE_ACTION_SAVE, '_mpwem_edit_nonce');

			$post_id = isset($_POST['post_ID']) ? absint($_POST['post_ID']) : 0;
			if (! $post_id || get_post_type($post_id) !== self::POST_TYPE) {
				wp_die(esc_html__('Invalid event.', 'mage-eventpress'));
			}
			if (! current_user_can('edit_post', $post_id)) {
				wp_die(esc_html__('Sorry, you are not allowed to edit this event.', 'mage-eventpress'));
			}

			// This editor has no Early Bird switch: a ticket's own Sale Starts / Sale Ends
			// put it on a sale period. Derive the event-level switch from the posted dates
			// before the validation below and MPWEM_Settings::save() read it. Without this,
			// dates entered here were saved and silently ignored on the event page.
			if (isset($_POST['option_name_t']) && is_array($_POST['option_name_t'])) {
				if (self::posted_tickets_have_sale_dates($_POST)) {
					$_POST['mep_enable_early_bird_status'] = 'on';
				} else {
					unset($_POST['mep_enable_early_bird_status']);
				}
			}

			$post_title   = isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '';
			$post_name    = isset($_POST['post_name']) ? sanitize_title(wp_unslash($_POST['post_name'])) : '';
			$post_content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
			$thumb_id     = isset($_POST['_thumbnail_id']) ? absint($_POST['_thumbnail_id']) : 0;
			$post_status_action = isset($_POST['mpwem_post_status_action']) ? sanitize_key(wp_unslash($_POST['mpwem_post_status_action'])) : '';
			$active_step = isset($_POST['mpwem_active_step']) ? sanitize_key(wp_unslash($_POST['mpwem_active_step'])) : 'basic';
			// Step-scoped mini-saves (ticket/extra-service/date modal "Save Changes")
			// resubmit the whole form too, but shouldn't pop the success notice —
			// only an explicit Publish/Update/Save as Draft should.
			$quiet_save = isset($_POST['mpwem_quiet_save']) && '1' === $_POST['mpwem_quiet_save'];

			if ($post_status_action === 'trash') {
				if (! current_user_can('delete_post', $post_id)) {
					wp_die(esc_html__('Sorry, you are not allowed to move this event to the trash.', 'mage-eventpress'));
				}

				$trashed = wp_trash_post($post_id);
				if (! $trashed) {
					wp_die(esc_html__('The event could not be moved to the trash.', 'mage-eventpress'));
				}

				$redirect = add_query_arg(
					[
						'post_type' => self::POST_TYPE,
						'page'      => 'mep_event_lists',
						'trashed'   => 1,
					],
					admin_url('edit.php')
				);
				wp_safe_redirect($redirect);
				exit;
			}

			// Validate required Basic step fields before publishing.
			if ($post_status_action === 'publish') {
				$validation_error = '';

				$event_type = isset($_POST['mep_event_type']) ? sanitize_text_field(wp_unslash($_POST['mep_event_type'])) : 'offline';
				if (! in_array($event_type, ['online', 'offline', 'hybrid'], true)) {
					$event_type = 'offline';
				}
				$venue_value   = isset($_POST['mep_location_venue']) ? trim(sanitize_text_field(wp_unslash($_POST['mep_location_venue']))) : '';
				$virtual_value = isset($_POST['mp_event_virtual_type_des']) ? trim(wp_strip_all_tags(wp_unslash($_POST['mp_event_virtual_type_des']))) : '';
				// A join link alone is enough to run an online event.
				if ('' === $virtual_value && isset($_POST['mep_event_virtual_link'])) {
					$virtual_value = trim(esc_url_raw(wp_unslash($_POST['mep_event_virtual_link'])));
				}

				if ('' === $post_title) {
					$validation_error = 'title';
				} elseif (! $thumb_id) {
					$validation_error = 'thumbnail';
				} elseif (('offline' === $event_type || 'hybrid' === $event_type) && '' === $venue_value) {
					$validation_error = 'venue';
				} elseif (('online' === $event_type || 'hybrid' === $event_type) && '' === $virtual_value) {
					$validation_error = 'virtual';
				}

				// Ticket-Selling (paid) mode requires valid ticket types and extra services.
				$reg_status = isset($_POST['mep_reg_status']) ? sanitize_text_field(wp_unslash($_POST['mep_reg_status'])) : 'off';
				if ('' === $validation_error && 'on' === $reg_status) {
					$ticket_names  = isset($_POST['option_name_t']) && is_array($_POST['option_name_t']) ? (array) wp_unslash($_POST['option_name_t']) : [];
					$ticket_prices = isset($_POST['option_price_t']) && is_array($_POST['option_price_t']) ? (array) wp_unslash($_POST['option_price_t']) : [];
					$ticket_caps   = isset($_POST['option_qty_t']) && is_array($_POST['option_qty_t']) ? (array) wp_unslash($_POST['option_qty_t']) : [];
					// Only posted while the Unlimited Ticket Capacity feature is enabled.
					$ticket_unlim  = isset($_POST['option_qty_t_unlimited']) && is_array($_POST['option_qty_t_unlimited']) ? (array) wp_unslash($_POST['option_qty_t_unlimited']) : [];
					$global_qty_on = isset($_POST['enable_global_qty']) && 'on' === $_POST['enable_global_qty'];

					$has_ticket = false;
					foreach ($ticket_names as $i => $name) {
						$name     = trim((string) $name);
						$price    = isset($ticket_prices[$i]) ? trim((string) $ticket_prices[$i]) : '';
						$capacity = isset($ticket_caps[$i]) ? trim((string) $ticket_caps[$i]) : '';

						// Skip blank/template rows. A valid ticket always needs at least a
						// name and a price, so any row missing both is a template placeholder.
						// (The default capacity "0" must not prevent this skip.)
						if ('' === $name && '' === $price) {
							continue;
						}

						$has_ticket = true;
						// An unlimited ticket type has no capacity to fill in.
						$unlimited  = isset($ticket_unlim[$i]) && 'yes' === $ticket_unlim[$i] && MPWEM_Functions::unlimited_tickets_enabled();
						if ('' === $name || '' === $price || (! $global_qty_on && ! $unlimited && '' === $capacity)) {
							$validation_error = 'ticket_fields';
							break;
						}
					}

					if ('' === $validation_error && ! $has_ticket) {
						$validation_error = 'tickets';
					}

					if ('' === $validation_error) {
						$ex_names  = isset($_POST['option_name']) && is_array($_POST['option_name']) ? (array) wp_unslash($_POST['option_name']) : [];
						$ex_prices = isset($_POST['option_price']) && is_array($_POST['option_price']) ? (array) wp_unslash($_POST['option_price']) : [];
						$ex_qtys   = isset($_POST['option_qty']) && is_array($_POST['option_qty']) ? (array) wp_unslash($_POST['option_qty']) : [];

						foreach ($ex_names as $i => $name) {
							$name = trim((string) $name);
							if ('' === $name) {
								continue;
							}
							$price = isset($ex_prices[$i]) ? trim((string) $ex_prices[$i]) : '';
							$qty   = isset($ex_qtys[$i]) ? trim((string) $ex_qtys[$i]) : '';
							if ('' === $price || '' === $qty) {
								$validation_error = 'extra_service';
								break;
							}
						}
					}

					// Global Qty "Full Event Base" requires a Total Qty.
					if ('' === $validation_error && $global_qty_on) {
						$gq_type = isset($_POST['mep_gq_type']) ? sanitize_text_field(wp_unslash($_POST['mep_gq_type'])) : 'global';
						if ('global' === $gq_type) {
							$total_seat = isset($_POST['mep_gq_total_seat']) ? trim((string) wp_unslash($_POST['mep_gq_total_seat'])) : '';
							if ('' === $total_seat || ! is_numeric($total_seat) || (float) $total_seat <= 0) {
								$validation_error = 'global_qty';
							}
						}
					}

					// Sale period, per ticket and optional: a Sale Starts or Sale Ends needs both
					// its date and its time, and the End must be after the Start. A ticket with
					// neither is on sale for as long as the event is.
					if ('' === $validation_error) {
						$sd = isset($_POST['option_sale_start_date']) && is_array($_POST['option_sale_start_date']) ? (array) wp_unslash($_POST['option_sale_start_date']) : [];
						$st = isset($_POST['option_sale_start_time']) && is_array($_POST['option_sale_start_time']) ? (array) wp_unslash($_POST['option_sale_start_time']) : [];
						$ed = isset($_POST['option_sale_end_date']) && is_array($_POST['option_sale_end_date']) ? (array) wp_unslash($_POST['option_sale_end_date']) : [];
						$et = isset($_POST['option_sale_end_time']) && is_array($_POST['option_sale_end_time']) ? (array) wp_unslash($_POST['option_sale_end_time']) : [];

						foreach ($ticket_names as $i => $tname) {
							if ('' === trim((string) $tname)) {
								continue;
							}
							$s_date = isset($sd[$i]) && is_scalar($sd[$i]) ? trim((string) $sd[$i]) : '';
							$s_time = isset($st[$i]) && is_scalar($st[$i]) ? trim((string) $st[$i]) : '';
							$e_date = isset($ed[$i]) && is_scalar($ed[$i]) ? trim((string) $ed[$i]) : '';
							$e_time = isset($et[$i]) && is_scalar($et[$i]) ? trim((string) $et[$i]) : '';

							if (('' === $s_date) !== ('' === $s_time) || ('' === $e_date) !== ('' === $e_time)) {
								$validation_error = 'early_bird';
								break;
							}

							if ('' !== $s_date && '' !== $e_date) {
								$start_ts = strtotime($s_date . ' ' . $s_time);
								$end_ts   = strtotime($e_date . ' ' . $e_time);
								if (false === $start_ts || false === $end_ts || $end_ts <= $start_ts) {
									$validation_error = 'early_bird_order';
									break;
								}
							}
						}
					}
				}

				// Date & Time step (applies to every event regardless of mode) - unless the
				// event is marked "Undated" in the Date & Time step, in which case there is
				// deliberately no date to validate and the fields are hidden in both editors.
				$is_undated = isset($_POST['mep_event_no_date']) && $_POST['mep_event_no_date'];
				if ('' === $validation_error && ! $is_undated) {
					$recurring = isset($_POST['mep_enable_recurring']) ? sanitize_text_field(wp_unslash($_POST['mep_enable_recurring'])) : 'no';

					if ('yes' === $recurring) {
						$keys = ['event_start_date', 'event_start_time', 'event_end_date', 'event_end_time'];
					} elseif ('everyday' === $recurring) {
						$keys = ['event_start_date_everyday', 'event_start_time_everyday', 'event_end_date_everyday', 'event_end_time_everyday'];
					} else {
						$keys = ['event_start_date_normal', 'event_start_time_normal', 'event_end_date_normal', 'event_end_time_normal'];
					}

					$sdv = isset($_POST[$keys[0]]) ? trim((string) wp_unslash($_POST[$keys[0]])) : '';
					$stv = isset($_POST[$keys[1]]) ? trim((string) wp_unslash($_POST[$keys[1]])) : '';
					$edv = isset($_POST[$keys[2]]) ? trim((string) wp_unslash($_POST[$keys[2]])) : '';
					$etv = isset($_POST[$keys[3]]) ? trim((string) wp_unslash($_POST[$keys[3]])) : '';

					if ('' === $sdv || '' === $stv || '' === $edv || '' === $etv) {
						$validation_error = 'date_required';
						// Name the empty field(s) so the notice says exactly what didn't arrive.
						$date_missing = [];
						foreach ([$keys[0] => $sdv, $keys[1] => $stv, $keys[2] => $edv, $keys[3] => $etv] as $missing_key => $missing_val) {
							if ('' === $missing_val) {
								$date_missing[] = $missing_key;
							}
						}
					} else {
						$start_ts = strtotime($sdv . ' ' . $stv);
						$end_ts   = strtotime($edv . ' ' . $etv);
						if (false === $start_ts || false === $end_ts || $end_ts <= $start_ts) {
							$validation_error = 'date_order';
						}
					}

					if ('' === $validation_error && 'everyday' !== $recurring) {
						$more_keys = 'yes' === $recurring
							? ['event_more_start_date', 'event_more_start_time', 'event_more_end_date', 'event_more_end_time']
							: ['event_more_start_date_normal', 'event_more_start_time_normal', 'event_more_end_date_normal', 'event_more_end_time_normal'];
						if ($this->date_rows_overlap($keys, $more_keys)) {
							$validation_error = 'date_overlap';
						}
					}

					if ('' === $validation_error && 'everyday' === $recurring) {
						$periods = isset($_POST['mep_repeated_periods']) ? trim((string) wp_unslash($_POST['mep_repeated_periods'])) : '';
						if ('' === $periods || ! is_numeric($periods) || (int) $periods < 1) {
							$validation_error = 'repeat_periods';
						}
					}

					if ('' === $validation_error && isset($_POST['mep_enable_custom_dt_format']) && $_POST['mep_enable_custom_dt_format']) {
						$dfv = isset($_POST['mep_event_date_format']) ? trim((string) wp_unslash($_POST['mep_event_date_format'])) : '';
						$tfv = isset($_POST['mep_event_time_format']) ? trim((string) wp_unslash($_POST['mep_event_time_format'])) : '';
						$tzv = isset($_POST['mep_time_zone_display']) ? trim((string) wp_unslash($_POST['mep_time_zone_display'])) : '';
						if ('' === $dfv || '' === $tfv || ('yes' !== $tzv && 'no' !== $tzv)) {
							$validation_error = 'date_format';
						}
					}
				}

				// Advanced (Display) step — FAQ, Timeline and Related Events requirements.
				// Each enabled section needs at least one item with BOTH a title and
				// a description; fully blank rows are dropped on save and ignored here.
				if ('' === $validation_error && isset($_POST['mep_faq_status']) && $_POST['mep_faq_status']) {
					$faq_titles   = isset($_POST['mep_faq_title']) && is_array($_POST['mep_faq_title']) ? array_values((array) wp_unslash($_POST['mep_faq_title'])) : [];
					$faq_contents = isset($_POST['mep_faq_content']) && is_array($_POST['mep_faq_content']) ? array_values((array) wp_unslash($_POST['mep_faq_content'])) : [];
					if (! $this->display_items_complete($faq_titles, $faq_contents)) {
						$validation_error = 'faq_items';
					}
				}

				if ('' === $validation_error && isset($_POST['mep_timeline_status']) && $_POST['mep_timeline_status']) {
					$tl_titles   = isset($_POST['mep_day_title']) && is_array($_POST['mep_day_title']) ? array_values((array) wp_unslash($_POST['mep_day_title'])) : [];
					$tl_contents = isset($_POST['mep_day_content']) && is_array($_POST['mep_day_content']) ? array_values((array) wp_unslash($_POST['mep_day_content'])) : [];
					if (! $this->display_items_complete($tl_titles, $tl_contents)) {
						$validation_error = 'timeline_items';
					}
				}

				if ('' === $validation_error) {
					$rel_status = isset($_POST['mep_related_event_status']) ? sanitize_text_field(wp_unslash($_POST['mep_related_event_status'])) : 'off';
					if ('on' === $rel_status) {
						$rel_label = isset($_POST['related_section_label']) ? trim((string) wp_unslash($_POST['related_section_label'])) : '';
						$rel_list  = isset($_POST['event_list']) && is_array($_POST['event_list']) ? array_filter(array_map('trim', (array) wp_unslash($_POST['event_list']))) : [];
						if ('' === $rel_label) {
							$validation_error = 'related_label';
						} elseif (empty($rel_list)) {
							$validation_error = 'related_list';
						}
					}
				}

				if ('' !== $validation_error) {
					$ticket_errors  = ['tickets', 'ticket_fields', 'extra_service', 'global_qty', 'early_bird', 'early_bird_order'];
					$date_errors    = ['date_required', 'date_order', 'date_overlap', 'repeat_periods', 'date_format'];
					$display_errors = ['faq_items', 'timeline_items', 'related_label', 'related_list'];
					if (in_array($validation_error, $ticket_errors, true)) {
						$error_step = 'tickets';
					} elseif (in_array($validation_error, $date_errors, true)) {
						$error_step = 'date';
					} elseif (in_array($validation_error, $display_errors, true)) {
						$error_step = 'display';
					} else {
						$error_step = 'basic';
					}
					$redirect_args = ['mpwem_error' => $validation_error];
					if (! empty($date_missing) && 'date_required' === $validation_error) {
						$redirect_args['mpwem_missing'] = implode(',', array_map('sanitize_key', $date_missing));
					}
					$redirect = add_query_arg(
						$redirect_args,
						$this->edit_url($post_id, $error_step)
					);
					wp_safe_redirect($redirect);
					exit;
				}
			}

			$post_update = [
				'ID'           => $post_id,
				'post_title'   => $post_title,
				'post_content' => $post_content,
				'post_name'    => $post_name,
			];

			if (in_array($post_status_action, ['publish', 'draft'], true)) {
				if (! current_user_can('publish_post', $post_id)) {
					wp_die(esc_html__('Sorry, you are not allowed to change this event status.', 'mage-eventpress'));
				}

				$post_update['post_status'] = $post_status_action === 'publish' ? 'publish' : 'draft';
			} elseif (get_post_status($post_id) === 'auto-draft' && ('' !== trim($post_title) || '' !== trim($post_content) || $thumb_id > 0)) {
				$post_update['post_status'] = 'draft';
			}

			$updated_post = wp_update_post($post_update, true);

			if (is_wp_error($updated_post)) {
				wp_die(esc_html($updated_post->get_error_message()));
			}

			// Both functions are WordPress core since WP 2.9. The else branch is
			// retained as a low-risk fallback in case of an unusual environment.
			if (function_exists('set_post_thumbnail') && function_exists('delete_post_thumbnail')) {
				if ($thumb_id > 0) {
					set_post_thumbnail($post_id, $thumb_id);
				} else {
					delete_post_thumbnail($post_id);
				}
			} else {
				if ($thumb_id > 0) {
					update_post_meta($post_id, '_thumbnail_id', $thumb_id);
				} else {
					delete_post_meta($post_id, '_thumbnail_id');
				}
			}

			$this->save_taxonomies($post_id);

			if (class_exists('MPWEM_MM_Function')) {
				update_post_meta($post_id, 'mpwem_show_mm', isset($_POST['mpwem_show_mm']) ? 'on' : 'off');
			}

			if (class_exists('MPWEM_Form_Settings')) {
				$reg_form_status = isset($_POST['mep_event_reg_form_status']) || isset($_POST['mep_rsvp_use_attendee_form']) ? 'on' : 'off';
				update_post_meta($post_id, 'mep_event_reg_form_status', $reg_form_status);
			}

			if ($this->is_waitlist_addon_active()) {
				$waitlist_status = isset($_POST['mep_show_waitlist']) ? 'on' : 'off';
				update_post_meta($post_id, 'mep_show_waitlist', $waitlist_status);
			}

			do_action('mpwem_after_event_edit_save', $post_id);
			$notice_key = $post_status_action === 'publish' ? 'published' : ($post_status_action === 'draft' ? 'drafted' : 'saved');

			$redirect = $this->edit_url($post_id, $active_step ?: 'basic');
			if (! $quiet_save) {
				$redirect = add_query_arg([$notice_key => '1'], $redirect);
			}
			wp_safe_redirect($redirect);
			exit;
		}

		public function ajax_create_draft(): void
		{
			if (! $this->can_manage_events()) {
				wp_send_json_error(['message' => __('Not allowed.', 'mage-eventpress')], 403);
			}
			check_ajax_referer(self::NONCE_ACTION_CREATE, 'nonce');

			$post_id = $this->create_draft_event();

			if (is_wp_error($post_id)) {
				wp_send_json_error(['message' => $post_id->get_error_message()], 500);
			}

			wp_send_json_success(['event_id' => (int) $post_id]);
		}

		public function ajax_add_event_taxonomy_term(): void
		{
			if (! $this->can_manage_events()) {
				wp_send_json_error(['message' => __('Not allowed.', 'mage-eventpress')], 403);
			}

			check_ajax_referer('mpwem_add_event_taxonomy_term', 'nonce');

			$taxonomy = isset($_POST['taxonomy']) ? sanitize_key(wp_unslash($_POST['taxonomy'])) : '';
			$term_name = isset($_POST['term_name']) ? sanitize_text_field(wp_unslash($_POST['term_name'])) : '';
			$post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;

			if (! in_array($taxonomy, ['mep_cat', 'mep_org'], true)) {
				wp_send_json_error(['message' => __('Invalid taxonomy.', 'mage-eventpress')], 400);
			}

			if (! taxonomy_exists($taxonomy)) {
				wp_send_json_error(['message' => __('This taxonomy is not available.', 'mage-eventpress')], 400);
			}

			if (! $this->current_user_can_manage_taxonomy($taxonomy)) {
				wp_send_json_error(['message' => __('Sorry, you are not allowed to create terms here.', 'mage-eventpress')], 403);
			}

			if ($term_name === '') {
				$empty_message = $taxonomy === 'mep_org'
					? __('Please enter an organizer name.', 'mage-eventpress')
					: __('Please enter a category name.', 'mage-eventpress');
				wp_send_json_error(['message' => $empty_message], 400);
			}

			$existing_term = get_term_by('name', $term_name, $taxonomy);
			if (! $existing_term) {
				$inserted = wp_insert_term($term_name, $taxonomy);

				if (is_wp_error($inserted)) {
					wp_send_json_error(['message' => $inserted->get_error_message()], 400);
				}

				$term_id = isset($inserted['term_id']) ? absint($inserted['term_id']) : 0;
				$existing_term = $term_id ? get_term($term_id, $taxonomy) : null;
			}

			if (! $existing_term || is_wp_error($existing_term)) {
				wp_send_json_error(['message' => __('The category could not be created.', 'mage-eventpress')], 500);
			}

			if ($post_id > 0) {
				$post = get_post($post_id);
				if (! $post || $post->post_type !== self::POST_TYPE) {
					wp_send_json_error(['message' => __('Invalid event.', 'mage-eventpress')], 400);
				}

				if (! current_user_can('edit_post', $post_id)) {
					wp_send_json_error(['message' => __('Sorry, you are not allowed to edit this event.', 'mage-eventpress')], 403);
				}

				wp_set_post_terms($post_id, [(int) $existing_term->term_id], $taxonomy, true);
			}

			wp_send_json_success(
				[
					'term' => [
						'id'   => (int) $existing_term->term_id,
						'name' => $existing_term->name,
					],
					'message' => $taxonomy === 'mep_org'
						? __('Organizer ready. It has been selected for this event.', 'mage-eventpress')
						: __('Category ready. It has been selected for this event.', 'mage-eventpress'),
				]
			);
		}
	}

	new MPWEM_Event_Edit_Page();
}
