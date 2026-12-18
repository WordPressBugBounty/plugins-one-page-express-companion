<?php

namespace OnePageExpress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Before the companion sets its front page ( Companion::__createFrontPage(): on activation, or from the Customizer's
 * "Activate One Page Express Front Page" button ), the Reading settings ( show_on_front, page_on_front,
 * page_for_posts ) are saved. An admin notice then tells the admin what changed and lets them restore the previous
 * settings or keep the new front page; closing the notice ( X ) keeps it. Same model as Colibri Page Builder
 * ( FrontPageRevertNotice ).
 *
 * A change the admin saves means the new homepage is kept: publishing in the Customizer ( customize_save_after ) or
 * changing the Reading settings discards the backup, so the notice goes away by itself. The companion's own writes
 * ( the front page creation that made the backup, the restore ) do not count.
 *
 * Deactivating the companion while the notice is still unanswered restores the saved settings ( restoreOnDeactivation ).
 */
class FrontPageRevertNotice {

	const BACKUP_OPTION  = 'one_page_express_companion_front_page_backup';
	const RESTORE_ACTION = 'one_page_express_companion_restore_front_page';
	const KEEP_ACTION    = 'one_page_express_companion_keep_front_page';

	/**
	 * Saved by the One Page Express theme when the admin clicks its "Install the predesigned homepage" button, just
	 * before the theme installs and activates the companion: on activation the companion's front page is set as the
	 * homepage, also on a site that already has one. Read and removed on activation.
	 */
	const CONSENT_TRANSIENT = 'one_page_express_companion_install_homepage';

	/**
	 * Set on activation on a site that already has a homepage: a notice offers the companion's front page.
	 */
	const OFFER_OPTION   = 'one_page_express_companion_front_page_offer';
	const USE_ACTION     = 'one_page_express_companion_use_front_page';
	const DECLINE_ACTION = 'one_page_express_companion_decline_front_page';

	private static $loaded = false;

	/** Depth of the companion's own Reading settings writes ( beginOwnChange / endOwnChange ). */
	private static $own_change = 0;

	/**
	 * Reading settings that, changed by the admin, mean the new homepage is kept.
	 *
	 * @return array
	 */
	private static function readingOptions() {
		return array( 'show_on_front', 'page_on_front', 'page_for_posts' );
	}

	public static function load() {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;

		add_action( 'admin_notices', array( __CLASS__, 'printNotice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueueDismissScript' ) );
		add_action( 'admin_post_' . self::RESTORE_ACTION, array( __CLASS__, 'onRestore' ) );
		add_action( 'admin_post_' . self::KEEP_ACTION, array( __CLASS__, 'onKeep' ) );
		add_action( 'admin_post_' . self::USE_ACTION, array( __CLASS__, 'onUse' ) );
		add_action( 'admin_post_' . self::DECLINE_ACTION, array( __CLASS__, 'onDecline' ) );

		add_action( 'customize_save_after', array( __CLASS__, 'keepOnUserChange' ) );
		foreach ( self::readingOptions() as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'keepOnUserChange' ) );
		}
	}

	/**
	 * The companion changes the Reading settings itself ( front page creation, restore ): these writes do not mean
	 * that the admin kept the new homepage.
	 */
	public static function beginOwnChange() {
		self::$own_change++;
	}

	public static function endOwnChange() {
		self::$own_change = max( 0, self::$own_change - 1 );
	}

	/**
	 * customize_save_after and update_option_{show_on_front, page_on_front, page_for_posts} ( fired only when the
	 * value changes ): the admin saved a change, so the new homepage is kept and the backup is discarded. Not for the
	 * companion's own writes, nor for users who cannot change these settings.
	 */
	public static function keepOnUserChange() {
		if ( self::$own_change > 0 || null === self::getBackup() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		self::discardBackup();
	}

	/**
	 * Saves the current Reading settings. A backup the admin has not answered yet is kept as it is: it holds the
	 * settings from before the first change.
	 */
	public static function backupReadingSettings() {
		// The companion is about to change the homepage: the offer is answered.
		self::discardOffer();

		if ( self::getBackup() ) {
			return;
		}

		update_option(
			self::BACKUP_OPTION,
			array(
				'show_on_front'  => get_option( 'show_on_front' ),
				'page_on_front'  => intval( get_option( 'page_on_front' ) ),
				'page_for_posts' => intval( get_option( 'page_for_posts' ) ),
				'time'           => time(),
			),
			false
		);
	}

	/**
	 * @return array|null
	 */
	public static function getBackup() {
		$backup = get_option( self::BACKUP_OPTION, null );

		if ( ! is_array( $backup ) || ! isset( $backup['show_on_front'] ) ) {
			return null;
		}

		return $backup;
	}

	/**
	 * Puts back the saved Reading settings and removes the backup. The pages created by the companion are not deleted.
	 *
	 * @return bool
	 */
	public static function restoreReadingSettings() {
		$backup = self::getBackup();
		if ( ! $backup ) {
			return false;
		}

		self::beginOwnChange();
		update_option( 'show_on_front', 'page' === $backup['show_on_front'] ? 'page' : 'posts' );
		update_option( 'page_on_front', intval( $backup['page_on_front'] ) );
		update_option( 'page_for_posts', intval( $backup['page_for_posts'] ) );
		self::endOwnChange();

		self::discardBackup();

		return true;
	}

	public static function discardBackup() {
		delete_option( self::BACKUP_OPTION );
	}

	/**
	 * The saved Reading settings are the current ones: nothing to restore.
	 *
	 * @return bool
	 */
	public static function backupMatchesReadingSettings() {
		$backup = self::getBackup();
		if ( ! $backup ) {
			return false;
		}

		return ( 'page' === $backup['show_on_front'] ? 'page' : 'posts' ) === ( 'page' === get_option( 'show_on_front' ) ? 'page' : 'posts' )
			&& intval( $backup['page_on_front'] ) === intval( get_option( 'page_on_front' ) )
			&& intval( $backup['page_for_posts'] ) === intval( get_option( 'page_for_posts' ) );
	}

	/**
	 * Companion deactivation: when the admin has not answered the notice yet and the companion's front page is still
	 * the homepage, the previous Reading settings ( all three ) are put back. Otherwise nothing is changed: the admin
	 * kept the new homepage or chose another one.
	 *
	 * @param \WP_Post|null $front_page the companion's front page
	 *
	 * @return bool
	 */
	public static function restoreOnDeactivation( $front_page ) {
		if ( ! self::getBackup() ) {
			return false;
		}

		$is_front_page = $front_page
			&& 'page' === get_option( 'show_on_front' )
			&& intval( get_option( 'page_on_front' ) ) === intval( $front_page->ID );

		if ( ! $is_front_page ) {
			self::discardBackup();

			return false;
		}

		return self::restoreReadingSettings();
	}

	/**
	 * Whether the admin asked for the companion's front page through the theme's button ( CONSENT_TRANSIENT ). The
	 * transient is removed: it answers one activation only.
	 *
	 * @return bool
	 */
	public static function consumeConsent() {
		$consent = get_transient( self::CONSENT_TRANSIENT );
		delete_transient( self::CONSENT_TRANSIENT );

		return ! empty( $consent );
	}

	public static function offerFrontPage() {
		update_option( self::OFFER_OPTION, 1, false );
	}

	public static function discardOffer() {
		delete_option( self::OFFER_OPTION );
	}

	public static function shouldShowOffer() {
		return current_user_can( 'manage_options' ) && get_option( self::OFFER_OPTION ) && null === self::getBackup()
			&& ! Companion::instance()->isFrontPageTheHomepage() && self::isNoticeScreen();
	}

	public static function shouldShowNotice() {
		return current_user_can( 'manage_options' ) && null !== self::getBackup() && ! self::backupMatchesReadingSettings() && self::isNoticeScreen();
	}

	/**
	 * The screens where the notice is shown: Dashboard, Plugins, Settings > Reading, the Pages list and the theme's
	 * "One Page Express Info" page.
	 *
	 * @return bool
	 */
	public static function isNoticeScreen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		$screens = (array) apply_filters(
			'one_page_express_companion_front_page_notice_screens',
			array( 'dashboard', 'plugins', 'options-reading', 'edit-page', 'appearance_page_one-page-express-welcome' )
		);

		return in_array( (string) $screen->id, $screens, true );
	}

	public static function getActionUrl( $action ) {
		return wp_nonce_url(
			add_query_arg( 'action', $action, admin_url( 'admin-post.php' ) ),
			$action
		);
	}

	public static function printNotice() {
		if ( self::shouldShowOffer() ) {
			self::printOffer();
		}

		if ( ! self::shouldShowNotice() ) {
			return;
		}

		// The page that is the homepage now; none when the homepage shows the latest posts.
		$front_page_id = 'page' === get_option( 'show_on_front' ) ? intval( get_option( 'page_on_front' ) ) : 0;
		$front_page    = $front_page_id ? get_the_title( $front_page_id ) : '';
		?>
		<div class="notice notice-info is-dismissible one-page-express-companion-front-page-notice"
			data-dismiss-url="<?php echo esc_url( self::getActionUrl( self::KEEP_ACTION ) ); ?>">
			<p>
				<?php
				if ( $front_page ) {
					echo esc_html(
						sprintf(
							/* translators: %s: title of the page set as homepage */
							__( 'One Page Express Companion set the page "%s" as your homepage (Settings > Reading). Your previous homepage settings were saved.', 'one-page-express-companion' ),
							$front_page
						)
					);
				} else {
					echo esc_html__( 'One Page Express Companion changed your homepage (Settings > Reading). Your previous homepage settings were saved.', 'one-page-express-companion' );
				}
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::getActionUrl( self::RESTORE_ACTION ) ); ?>">
					<?php echo esc_html__( 'Restore previous homepage settings', 'one-page-express-companion' ); ?>
				</a>
				<a class="button" href="<?php echo esc_url( self::getActionUrl( self::KEEP_ACTION ) ); ?>">
					<?php echo esc_html__( 'Keep the new homepage', 'one-page-express-companion' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * The offer made on activation on a site that already has a homepage: nothing changes unless the admin chooses
	 * the companion's front page here.
	 */
	public static function printOffer() {
		$theme_name = Companion::instance()->themeName;
		?>
		<div class="notice notice-info is-dismissible one-page-express-companion-front-page-notice"
			data-dismiss-url="<?php echo esc_url( self::getActionUrl( self::DECLINE_ACTION ) ); ?>">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: theme name */
						__( 'Would you like to use the predesigned %s front page as your homepage? Your current homepage stays as it is unless you choose it. You can restore your homepage settings afterwards.', 'one-page-express-companion' ),
						$theme_name
					)
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::getActionUrl( self::USE_ACTION ) ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: theme name */
							__( 'Use the %s front page', 'one-page-express-companion' ),
							$theme_name
						)
					);
					?>
				</a>
				<a class="button" href="<?php echo esc_url( self::getActionUrl( self::DECLINE_ACTION ) ); ?>">
					<?php echo esc_html__( 'Keep my current homepage', 'one-page-express-companion' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * The notices' X button answers "keep" ( the homepage notice ) or "keep my current homepage" ( the offer ), so the
	 * notice does not come back on the next page.
	 */
	public static function enqueueDismissScript() {
		if ( ! self::shouldShowNotice() && ! self::shouldShowOffer() ) {
			return;
		}

		$script = "document.addEventListener('click', function (event) {"
			. "var button = event.target && event.target.closest ? event.target.closest('.one-page-express-companion-front-page-notice .notice-dismiss') : null;"
			. 'if (!button || !window.fetch) { return; }'
			. "var url = button.closest('.one-page-express-companion-front-page-notice').getAttribute('data-dismiss-url');"
			. "if (url) { window.fetch(url, { credentials: 'same-origin' }); }"
			. '});';

		wp_add_inline_script( 'common', $script );
	}

	public static function onRestore() {
		self::checkRequest( self::RESTORE_ACTION );

		self::restoreReadingSettings();

		wp_safe_redirect( admin_url( 'options-reading.php' ) );
		exit;
	}

	public static function onKeep() {
		self::checkRequest( self::KEEP_ACTION );

		self::discardBackup();

		$redirect = wp_get_referer();
		wp_safe_redirect( $redirect ? $redirect : admin_url() );
		exit;
	}

	/**
	 * "Use the front page" in the offer: the same change as the Customizer's button ( Companion::__createFrontPage:
	 * the Reading settings are saved first and the homepage notice lets the admin restore them ).
	 */
	public static function onUse() {
		self::checkRequest( self::USE_ACTION );

		Companion::instance()->__createFrontPage();

		$redirect = wp_get_referer();
		wp_safe_redirect( $redirect ? $redirect : admin_url() );
		exit;
	}

	public static function onDecline() {
		self::checkRequest( self::DECLINE_ACTION );

		self::discardOffer();

		$redirect = wp_get_referer();
		wp_safe_redirect( $redirect ? $redirect : admin_url() );
		exit;
	}

	private static function checkRequest( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the homepage settings.', 'one-page-express-companion' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}
}
