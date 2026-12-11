<?php
/**
 * Admin screens and actions.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page, tools and notices.
 */
final class Bulko_SMTP_Admin {

	const PAGE_SLUG = 'bulko-smtp';

	const URL_WORDPRESS_GUIDE = 'https://bulko.io/en/smtp-relay/wordpress/';
	const URL_PRICING         = 'https://bulko.io/en/smtp-service/';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BULKO_SMTP_FILE ), array( __CLASS__, 'action_links' ) );

		add_action( 'admin_post_bulko_smtp_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_bulko_smtp_dns', array( __CLASS__, 'handle_dns' ) );
		add_action( 'admin_post_bulko_smtp_balance', array( __CLASS__, 'handle_balance' ) );
		add_action( 'admin_post_bulko_smtp_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_bulko_smtp_dismiss', array( __CLASS__, 'handle_dismiss' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Add Settings -> Bulko SMTP.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'Bulko SMTP', 'bulko-smtp' ),
			__( 'Bulko SMTP', 'bulko-smtp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the settings option.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'bulko_smtp_group',
			Bulko_SMTP_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Bulko_SMTP_Settings', 'sanitize' ),
				'default'           => Bulko_SMTP_Settings::defaults(),
			)
		);
	}

	/**
	 * Load the stylesheet on our page only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'bulko-smtp-admin', plugins_url( 'css/admin.css', BULKO_SMTP_FILE ), array(), BULKO_SMTP_VERSION );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$link = '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'bulko-smtp' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Dismissible notice shown until credentials are saved.
	 *
	 * @return void
	 */
	public static function maybe_notice() {
		if ( ! current_user_can( 'manage_options' ) || Bulko_SMTP_Settings::is_configured() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), 'bulko_smtp_notice_dismissed', true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'settings_page_' . self::PAGE_SLUG === $screen->id ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=bulko_smtp_dismiss' ), 'bulko_smtp_dismiss' );
		?>
		<div class="notice notice-info">
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link to the plugin settings page. */
						__( 'Bulko SMTP is installed but not set up yet. Open the %s and enter your SMTP username and password.', 'bulko-smtp' ),
						'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'settings page', 'bulko-smtp' ) . '</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
				?>
				<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'bulko-smtp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Check capability and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bulko-smtp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Save a result for the next page load and go back to the settings page.
	 *
	 * @param array  $result Result data.
	 * @param string $anchor Page anchor.
	 * @return void
	 */
	private static function finish( array $result, $anchor ) {
		set_transient( 'bulko_smtp_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() . '#' . $anchor );
		exit;
	}

	/**
	 * Send a test email.
	 *
	 * @return void
	 */
	public static function handle_test() {
		self::guard( 'bulko_smtp_test' );

		// Nonce and capability were verified in guard() above.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$to = isset( $_POST['bulko_smtp_test_to'] ) ? sanitize_email( wp_unslash( $_POST['bulko_smtp_test_to'] ) ) : '';
		if ( ! is_email( $to ) ) {
			self::finish(
				array(
					'kind'       => 'test',
					'ok'         => false,
					'to'         => '',
					'error'      => __( 'Enter a valid recipient address.', 'bulko-smtp' ),
					'hint'       => '',
					'transcript' => array(),
				),
				'bulko-smtp-test'
			);
		}
		self::finish( Bulko_SMTP_Diagnostics::send_test( $to ), 'bulko-smtp-test' );
	}

	/**
	 * Run the DNS check.
	 *
	 * @return void
	 */
	public static function handle_dns() {
		self::guard( 'bulko_smtp_dns' );

		$domain = self::from_domain();
		self::finish( Bulko_SMTP_Diagnostics::check_dns( $domain ), 'bulko-smtp-domain' );
	}

	/**
	 * Fetch the balance from the Bulko API.
	 *
	 * @return void
	 */
	public static function handle_balance() {
		self::guard( 'bulko_smtp_balance' );
		self::finish( Bulko_SMTP_API::fetch_balance(), 'bulko-smtp-balance' );
	}

	/**
	 * Clear the email log.
	 *
	 * @return void
	 */
	public static function handle_clear_log() {
		self::guard( 'bulko_smtp_clear_log' );
		Bulko_SMTP_Log::clear();
		self::finish( array( 'kind' => 'log_cleared' ), 'bulko-smtp-log' );
	}

	/**
	 * Dismiss the setup notice for the current user.
	 *
	 * @return void
	 */
	public static function handle_dismiss() {
		self::guard( 'bulko_smtp_dismiss' );
		update_user_meta( get_current_user_id(), 'bulko_smtp_notice_dismissed', 1 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * Domain part of the effective From address.
	 *
	 * @return string
	 */
	private static function from_domain() {
		$email = Bulko_SMTP_Mailer::effective_from_email();
		$at    = strrpos( $email, '@' );
		return false === $at ? '' : strtolower( substr( $email, $at + 1 ) );
	}

	/**
	 * Fetch and delete the stored result of the last action.
	 *
	 * @return array
	 */
	private static function take_result() {
		$key    = 'bulko_smtp_result_' . get_current_user_id();
		$result = get_transient( $key );
		if ( false === $result ) {
			return array();
		}
		delete_transient( $key );
		return is_array( $result ) ? $result : array();
	}

	/**
	 * Render a form field name for the settings array.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function field( $key ) {
		return Bulko_SMTP_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bulko-smtp' ), '', array( 'response' => 403 ) );
		}

		$s      = Bulko_SMTP_Settings::all();
		$result = self::take_result();
		?>
		<div class="wrap bulko-smtp">
			<h1><?php esc_html_e( 'Bulko SMTP', 'bulko-smtp' ); ?></h1>

			<?php self::render_status( $s ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'bulko_smtp_group' ); ?>
				<h2><?php esc_html_e( 'Connection', 'bulko-smtp' ); ?></h2>
				<p class="description">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: link to pricing, 2: link to the WordPress guide. */
							__( 'You need a Bulko account with SMTP Access. Packages start at USD 5 for 5,000 emails, paid once, and credits do not expire. There is no free SMTP trial. See %1$s or the %2$s.', 'bulko-smtp' ),
							'<a href="' . esc_url( self::URL_PRICING ) . '" target="_blank" rel="noopener">' . esc_html__( 'pricing', 'bulko-smtp' ) . '</a>',
							'<a href="' . esc_url( self::URL_WORDPRESS_GUIDE ) . '" target="_blank" rel="noopener">' . esc_html__( 'WordPress setup guide', 'bulko-smtp' ) . '</a>'
						),
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					);
					?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send through Bulko', 'bulko-smtp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::field( 'enabled' ) ); ?>" value="1" <?php checked( 1, (int) $s['enabled'] ); ?>>
								<?php esc_html_e( 'Route all email sent by WordPress through smtp.bulko.io', 'bulko-smtp' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bulko-smtp-user"><?php esc_html_e( 'SMTP username', 'bulko-smtp' ); ?></label></th>
						<td>
							<?php if ( Bulko_SMTP_Settings::user_locked() ) : ?>
								<code><?php echo esc_html( Bulko_SMTP_Settings::user() ); ?></code>
								<p class="description"><?php esc_html_e( 'Set by BULKO_SMTP_USER in wp-config.php.', 'bulko-smtp' ); ?></p>
							<?php else : ?>
								<input type="text" id="bulko-smtp-user" class="regular-text" autocomplete="off" name="<?php echo esc_attr( self::field( 'user' ) ); ?>" value="<?php echo esc_attr( $s['user'] ); ?>" placeholder="smtp_xxxxxxxxxxxxxxxx">
								<p class="description"><?php esc_html_e( 'From the Bulko dashboard, SMTP Access page.', 'bulko-smtp' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bulko-smtp-pass"><?php esc_html_e( 'SMTP password', 'bulko-smtp' ); ?></label></th>
						<td>
							<?php if ( Bulko_SMTP_Settings::pass_locked() ) : ?>
								<p class="description"><?php esc_html_e( 'Set by BULKO_SMTP_PASS in wp-config.php.', 'bulko-smtp' ); ?></p>
							<?php else : ?>
								<input type="password" id="bulko-smtp-pass" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( self::field( 'pass' ) ); ?>" value="">
								<p class="description">
									<?php
									echo '' !== (string) $s['pass']
										? esc_html__( 'A password is saved. Leave this field empty to keep it.', 'bulko-smtp' )
										: esc_html__( 'From the Bulko dashboard, SMTP Access page.', 'bulko-smtp' );
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bulko-smtp-connection"><?php esc_html_e( 'Port and encryption', 'bulko-smtp' ); ?></label></th>
						<td>
							<select id="bulko-smtp-connection" name="<?php echo esc_attr( self::field( 'connection' ) ); ?>">
								<?php foreach ( Bulko_SMTP_Settings::connection_choices() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $s['connection'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Sender', 'bulko-smtp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bulko-smtp-from-email"><?php esc_html_e( 'From email', 'bulko-smtp' ); ?></label></th>
						<td>
							<input type="email" id="bulko-smtp-from-email" class="regular-text" name="<?php echo esc_attr( self::field( 'from_email' ) ); ?>" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="<?php echo esc_attr( 'hello@' . Bulko_SMTP_Mailer::site_domain() ); ?>">
							<p class="description"><?php esc_html_e( 'Must be on a domain you have verified in Bulko. Bulko does not send from other domains.', 'bulko-smtp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bulko-smtp-from-name"><?php esc_html_e( 'From name', 'bulko-smtp' ); ?></label></th>
						<td>
							<input type="text" id="bulko-smtp-from-name" class="regular-text" name="<?php echo esc_attr( self::field( 'from_name' ) ); ?>" value="<?php echo esc_attr( $s['from_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Force From', 'bulko-smtp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::field( 'force_from' ) ); ?>" value="1" <?php checked( 1, (int) $s['force_from'] ); ?>>
								<?php esc_html_e( 'Always use the From email and name above, even when another plugin sets its own', 'bulko-smtp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Without this, the From values above replace only the WordPress defaults (wordpress@yoursite and "WordPress").', 'bulko-smtp' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Email log', 'bulko-smtp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Keep a log', 'bulko-smtp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::field( 'log_enabled' ) ); ?>" value="1" <?php checked( 1, (int) $s['log_enabled'] ); ?>>
								<?php esc_html_e( 'Store recipient, subject and status of recent emails in the database', 'bulko-smtp' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bulko-smtp-log-limit"><?php esc_html_e( 'Entries to keep', 'bulko-smtp' ); ?></label></th>
						<td>
							<input type="number" id="bulko-smtp-log-limit" class="small-text" min="10" max="1000" step="1" name="<?php echo esc_attr( self::field( 'log_limit' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['log_limit'] ); ?>">
							<p class="description"><?php esc_html_e( 'Older entries are deleted automatically. Between 10 and 1000.', 'bulko-smtp' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Balance check (optional)', 'bulko-smtp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bulko-smtp-api-key"><?php esc_html_e( 'Bulko API key', 'bulko-smtp' ); ?></label></th>
						<td>
							<input type="password" id="bulko-smtp-api-key" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( self::field( 'api_key' ) ); ?>" value="" placeholder="bulko_live_...">
							<p class="description">
								<?php
								echo '' !== (string) $s['api_key']
									? esc_html__( 'A key is saved. Leave this field empty to keep it.', 'bulko-smtp' )
									: esc_html__( 'Only needed to show your remaining credits here. Sending does not use it. The plugin contacts the Bulko API only when you press the balance button.', 'bulko-smtp' );
								?>
							</p>
							<?php if ( '' !== (string) $s['api_key'] ) : ?>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( self::field( 'api_key_clear' ) ); ?>" value="1">
									<?php esc_html_e( 'Remove the saved API key', 'bulko-smtp' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<details class="bulko-smtp-advanced">
					<summary><?php esc_html_e( 'Advanced', 'bulko-smtp' ); ?></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="bulko-smtp-host"><?php esc_html_e( 'SMTP host override', 'bulko-smtp' ); ?></label></th>
							<td>
								<input type="text" id="bulko-smtp-host" class="regular-text" name="<?php echo esc_attr( self::field( 'host' ) ); ?>" value="<?php echo esc_attr( $s['host'] ); ?>" placeholder="<?php echo esc_attr( Bulko_SMTP_Settings::DEFAULT_HOST ); ?>">
								<p class="description"><?php esc_html_e( 'Leave empty. Only change this if Bulko support tells you to, or to test against a local mail catcher.', 'bulko-smtp' ); ?></p>
							</td>
						</tr>
					</table>
				</details>

				<?php submit_button(); ?>
			</form>

			<hr>
			<?php
			self::render_test( $result );
			self::render_domain( $result );
			self::render_balance( $result, $s );
			self::render_log( $result, $s );
			?>
		</div>
		<?php
	}

	/**
	 * Short status line at the top.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private static function render_status( array $s ) {
		if ( Bulko_SMTP_Settings::is_active() ) {
			$text  = __( 'Active. WordPress email is sent through Bulko.', 'bulko-smtp' );
			$class = 'notice-success';
		} elseif ( ! Bulko_SMTP_Settings::is_configured() ) {
			$text  = __( 'Not set up. Enter your SMTP username and password below.', 'bulko-smtp' );
			$class = 'notice-warning';
		} else {
			$text  = __( 'Credentials are saved, but sending through Bulko is turned off.', 'bulko-smtp' );
			$class = 'notice-warning';
		}
		?>
		<div class="notice <?php echo esc_attr( $class ); ?> inline"><p><?php echo esc_html( $text ); ?></p></div>
		<?php
		unset( $s );
	}

	/**
	 * Test email tool.
	 *
	 * @param array $result Last action result.
	 * @return void
	 */
	private static function render_test( array $result ) {
		$user = wp_get_current_user();
		?>
		<h2 id="bulko-smtp-test"><?php esc_html_e( 'Send a test email', 'bulko-smtp' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bulko_smtp_test">
			<?php wp_nonce_field( 'bulko_smtp_test' ); ?>
			<p>
				<label for="bulko-smtp-test-to"><?php esc_html_e( 'Send to', 'bulko-smtp' ); ?></label>
				<input type="email" id="bulko-smtp-test-to" class="regular-text" name="bulko_smtp_test_to" value="<?php echo esc_attr( $user->user_email ); ?>" required>
				<?php submit_button( __( 'Send test email', 'bulko-smtp' ), 'secondary', 'submit', false ); ?>
			</p>
			<p class="description"><?php esc_html_e( 'Save your settings first. The test uses the saved values.', 'bulko-smtp' ); ?></p>
		</form>
		<?php
		if ( isset( $result['kind'] ) && 'test' === $result['kind'] ) {
			if ( ! empty( $result['ok'] ) ) {
				echo '<div class="notice notice-success inline"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: recipient email address. */
						__( 'Success. The Bulko relay accepted the message for %s. Check that inbox. Acceptance by the relay is not a guarantee of inbox placement.', 'bulko-smtp' ),
						$result['to']
					)
				);
				echo '</p></div>';
			} else {
				echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'The test email failed.', 'bulko-smtp' ) . '</strong> ' . esc_html( $result['error'] ) . '</p>';
				if ( ! empty( $result['hint'] ) ) {
					echo '<p>' . esc_html( $result['hint'] ) . '</p>';
				}
				echo '</div>';
			}
			if ( ! empty( $result['transcript'] ) ) {
				echo '<details class="bulko-smtp-transcript"><summary>' . esc_html__( 'SMTP transcript', 'bulko-smtp' ) . '</summary><pre>' . esc_html( implode( "\n", $result['transcript'] ) ) . '</pre></details>';
			}
		}
	}

	/**
	 * Sending domain check.
	 *
	 * @param array $result Last action result.
	 * @return void
	 */
	private static function render_domain( array $result ) {
		$email  = Bulko_SMTP_Mailer::effective_from_email();
		$domain = self::from_domain();
		$site   = Bulko_SMTP_Mailer::site_domain();
		?>
		<h2 id="bulko-smtp-domain"><?php esc_html_e( 'Sending domain', 'bulko-smtp' ); ?></h2>
		<p>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: From email address. */
					__( 'Current From address: %s', 'bulko-smtp' ),
					'<code>' . esc_html( $email ) . '</code>'
				),
				array( 'code' => array() )
			);
			?>
		</p>
		<?php if ( '' !== $domain && $domain !== $site ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: From domain, 2: site domain. */
						__( 'The From domain (%1$s) is different from this site\'s domain (%2$s). That works only if %1$s is verified in your Bulko account.', 'bulko-smtp' ),
						$domain,
						$site
					)
				);
				?>
			</p></div>
		<?php endif; ?>
		<p>
			<?php esc_html_e( 'Bulko sends only from a domain you have verified: a DKIM record (selector bk1) and a Return-Path CNAME (bnc). A DMARC record is recommended.', 'bulko-smtp' ); ?>
			<a href="<?php echo esc_url( self::URL_WORDPRESS_GUIDE ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How to verify your domain', 'bulko-smtp' ); ?></a>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bulko_smtp_dns">
			<?php wp_nonce_field( 'bulko_smtp_dns' ); ?>
			<?php submit_button( __( 'Check DNS records', 'bulko-smtp' ), 'secondary', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'Uses this server\'s own DNS resolver. No outside service is called. New records can take time to appear.', 'bulko-smtp' ); ?></span>
		</form>
		<?php
		if ( isset( $result['kind'] ) && 'dns' === $result['kind'] ) {
			if ( empty( $result['available'] ) ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'DNS lookups are not available on this server (dns_get_record is disabled).', 'bulko-smtp' ) . '</p></div>';
				return;
			}
			echo '<table class="widefat striped bulko-smtp-dns"><thead><tr><th>' . esc_html__( 'Record', 'bulko-smtp' ) . '</th><th>' . esc_html__( 'Result', 'bulko-smtp' ) . '</th></tr></thead><tbody>';
			self::dns_row( 'TXT bk1._domainkey.' . $result['domain'], $result['dkim'] );
			self::dns_row( 'CNAME bnc.' . $result['domain'], $result['bnc'] );
			echo '</tbody></table>';
		}
	}

	/**
	 * One DNS result row.
	 *
	 * @param string $label  Record label.
	 * @param array  $values Found values.
	 * @return void
	 */
	private static function dns_row( $label, array $values ) {
		echo '<tr><td><code>' . esc_html( $label ) . '</code></td><td>';
		if ( empty( $values ) ) {
			echo '<strong>' . esc_html__( 'Not found', 'bulko-smtp' ) . '</strong>';
		} else {
			echo '<strong>' . esc_html__( 'Found', 'bulko-smtp' ) . '</strong>: <code>' . esc_html( implode( ' | ', $values ) ) . '</code>';
		}
		echo '</td></tr>';
	}

	/**
	 * Balance section.
	 *
	 * @param array $result Last action result.
	 * @param array $s      Settings.
	 * @return void
	 */
	private static function render_balance( array $result, array $s ) {
		if ( '' === (string) $s['api_key'] ) {
			return;
		}
		?>
		<h2 id="bulko-smtp-balance"><?php esc_html_e( 'Balance', 'bulko-smtp' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bulko_smtp_balance">
			<?php wp_nonce_field( 'bulko_smtp_balance' ); ?>
			<?php submit_button( __( 'Check remaining credits', 'bulko-smtp' ), 'secondary', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'Sends one request to bulko.io using your API key.', 'bulko-smtp' ); ?></span>
		</form>
		<?php
		if ( isset( $result['kind'] ) && 'balance' === $result['kind'] ) {
			if ( ! empty( $result['ok'] ) ) {
				echo '<div class="notice notice-info inline"><p>';
				if ( ! empty( $result['unlimited'] ) ) {
					esc_html_e( 'This account has unlimited email credits.', 'bulko-smtp' );
				} else {
					echo esc_html(
						sprintf(
							/* translators: %s: number of email credits. */
							__( 'Remaining email credits: %s', 'bulko-smtp' ),
							number_format_i18n( (int) $result['credits'] )
						)
					);
				}
				echo '</p></div>';
			} else {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $result['error'] ) . '</p></div>';
			}
		}
	}

	/**
	 * Log table.
	 *
	 * @param array $result Last action result.
	 * @param array $s      Settings.
	 * @return void
	 */
	private static function render_log( array $result, array $s ) {
		$rows = Bulko_SMTP_Log::recent( min( 100, max( 10, (int) $s['log_limit'] ) ) );
		?>
		<h2 id="bulko-smtp-log"><?php esc_html_e( 'Email log', 'bulko-smtp' ); ?></h2>
		<?php if ( isset( $result['kind'] ) && 'log_cleared' === $result['kind'] ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'The log was cleared.', 'bulko-smtp' ); ?></p></div>
		<?php endif; ?>
		<?php if ( empty( $s['log_enabled'] ) ) : ?>
			<p class="description"><?php esc_html_e( 'Logging is turned off. New emails are not recorded.', 'bulko-smtp' ); ?></p>
		<?php endif; ?>
		<?php if ( empty( $rows ) ) : ?>
			<p><?php esc_html_e( 'No emails logged yet.', 'bulko-smtp' ); ?></p>
		<?php else : ?>
			<table class="widefat striped bulko-smtp-log">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'bulko-smtp' ); ?></th>
						<th><?php esc_html_e( 'To', 'bulko-smtp' ); ?></th>
						<th><?php esc_html_e( 'Subject', 'bulko-smtp' ); ?></th>
						<th><?php esc_html_e( 'Status', 'bulko-smtp' ); ?></th>
						<th><?php esc_html_e( 'Error', 'bulko-smtp' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', strtotime( $row->created_at . ' UTC' ) ) ); ?></td>
							<td><?php echo esc_html( $row->recipient ); ?></td>
							<td><?php echo esc_html( $row->subject ); ?></td>
							<td class="bulko-smtp-status-<?php echo esc_attr( $row->status ); ?>"><?php echo 'failed' === $row->status ? esc_html__( 'Failed', 'bulko-smtp' ) : esc_html__( 'Sent', 'bulko-smtp' ); ?></td>
							<td><?php echo esc_html( $row->error ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulko-smtp-clear">
				<input type="hidden" name="action" value="bulko_smtp_clear_log">
				<?php wp_nonce_field( 'bulko_smtp_clear_log' ); ?>
				<?php submit_button( __( 'Clear log', 'bulko-smtp' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php
	}
}
