<?php

namespace OnePageExpress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Making an inner page editable in the Customizer is not part of this plugin: the One Page Express PRO theme does it
 * itself, from the version that defines ONE_PAGE_EXPRESS_PRO_INNER_PAGES. With an older One Page Express PRO ( it
 * only enabled the code that used to be in the companion ) inner pages that are not editable yet cannot be made
 * editable any more, so the admin is reminded to update the theme. Pages that are already editable, and the front
 * page, are not affected.
 *
 * A reminder to update a theme the site already has, not an upgrade offer: shown only when One Page Express PRO is
 * the active theme, to users who can update themes, until they dismiss it.
 */
class ProThemeUpdateNotice {

	const DISMISS_ACTION = 'one_page_express_companion_dismiss_pro_update_notice';
	const DISMISSED_META = 'one_page_express_companion_pro_update_notice_dismissed';

	private static $loaded = false;

	public static function load() {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;

		add_action( 'admin_notices', array( __CLASS__, 'printNotice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueueDismissScript' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'onDismiss' ) );
	}

	/**
	 * The active theme is One Page Express PRO: one_page_express_pro_require() is defined by every One Page Express
	 * PRO release ( functions.php ), and by no other theme.
	 *
	 * @return bool
	 */
	public static function isPro() {
		return function_exists( 'one_page_express_pro_require' );
	}

	/**
	 * One Page Express PRO in a version that does not make inner pages editable by itself.
	 *
	 * @return bool
	 */
	public static function isOutdatedPro() {
		return self::isPro() && ! defined( 'ONE_PAGE_EXPRESS_PRO_INNER_PAGES' );
	}

	public static function getMessage() {
		return __( 'Update One Page Express PRO to keep making new pages editable in the Customizer. Pages you already edit there are not affected.', 'one-page-express-companion' );
	}

	public static function shouldShowNotice() {
		if ( ! self::isOutdatedPro() || ! current_user_can( 'update_themes' ) ) {
			return false;
		}

		return ! get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
	}

	public static function getDismissUrl() {
		return wp_nonce_url(
			add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
			self::DISMISS_ACTION
		);
	}

	public static function printNotice() {
		if ( ! self::shouldShowNotice() ) {
			return;
		}
		?>
		<div class="notice notice-warning is-dismissible one-page-express-companion-pro-update-notice"
			data-dismiss-url="<?php echo esc_url( self::getDismissUrl() ); ?>">
			<p><?php echo esc_html( self::getMessage() ); ?></p>
		</div>
		<?php
	}

	/**
	 * The notice's X button saves the dismissal, so the notice does not come back on the next page.
	 */
	public static function enqueueDismissScript() {
		if ( ! self::shouldShowNotice() ) {
			return;
		}

		$script = "document.addEventListener('click', function (event) {"
			. "var button = event.target && event.target.closest ? event.target.closest('.one-page-express-companion-pro-update-notice .notice-dismiss') : null;"
			. 'if (!button || !window.fetch) { return; }'
			. "var url = button.closest('.one-page-express-companion-pro-update-notice').getAttribute('data-dismiss-url');"
			. "if (url) { window.fetch(url, { credentials: 'same-origin' }); }"
			. '});';

		wp_add_inline_script( 'common', $script );
	}

	public static function onDismiss() {
		if ( ! current_user_can( 'update_themes' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to update themes.', 'one-page-express-companion' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::DISMISS_ACTION );

		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );

		$redirect = wp_get_referer();
		wp_safe_redirect( $redirect ? $redirect : admin_url() );
		exit;
	}
}
