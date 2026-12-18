<?php

namespace OnePageExpress;

class Companion {



	private static $instance       = null;
	private static $functionsFiles = array();

	private $_customizer = null;

	private $cpData        = array();

	private $theme     = null;
	public $themeName  = null;
	private $themeSlug = null;
	public $version    = null;
	private $path      = null;

	private $getCustomizerDataCache = array();

	public function __construct( $root = null ) {
		add_filter( 'one_page_exress_companion_installed', '__return_true' );

		$this->theme     = wp_get_theme();
		$this->themeSlug = $this->theme->get( 'TextDomain' );
		$this->themeName = $this->theme->get( 'Name' );

		// current theme is a child theme
		if ( $this->theme->get( 'Template' ) ) {
			$this->themeSlug = $this->theme->get( 'Template' );
		}

		$this->path = $root;

		// The homepage notice ( Restore / Keep ) also answers after a theme switch.
		FrontPageRevertNotice::load();

		if ( ! $this->isActiveThemeSupported() ) {
			return;
		}

		if ( file_exists( $this->themeDataPath( '/functions.php' ) ) ) {
			require_once $this->themeDataPath( '/functions.php' );
		}

		if ( ! self::$instance ) {
			self::$instance = $this;
			add_action( 'init', array( $this, 'initCompanion' ) );
			$this->registerActivationHooks();
		} else {
			add_filter( 'cloudpress\companion\cp_data', array( $this, 'getInstanceData' ) );
		}
		$this->version = $this->getCustomizerData( 'version' );
	}

	public function registerActivationHooks() {
		 $self = $this;

		register_activation_hook(
			$this->path,
			function () use ( $self ) {
				do_action( 'cloudpress\companion\activated\\' . $self->getThemeSlug(), $self );
			}
		);

		register_deactivation_hook(
			$this->path,
			function () use ( $self ) {
				do_action( 'cloudpress\companion\deactivated\\' . $self->getThemeSlug(), $self );
			}
		);
	}

	public function initCompanion() {
		// array($this,'checkIfCompatibleChildTheme'));
		$this->checkIfCompatibleChildTheme();
		$this->checkNotifications();

		$this->_customizer = new \OnePageExpress\Customizer\Customizer( $this );
		\OnePageExpress\Customizer\Template::load( $this );
		\OnePageExpress\Customizer\ThemeSupport::load();

		add_action( 'wp_ajax_one_page_express_companion_create_home_page', array( $this, 'createFrontPage' ) );
		ProThemeUpdateNotice::load();

		add_action( 'wp_ajax_one_page_express_companion_shortcode_refresh', array( $this, 'shortcodeRefresh' ) );

		add_filter( 'page_row_actions', array( $this, 'addEditInCustomizer' ), 0, 2 );

		add_action( 'media_buttons', array( $this, 'addEditInCustomizerPageButtons' ) );

		add_filter( 'is_protected_meta', array( $this, 'isProtectedMeta' ), 10, 3 );

		// loadKirkiCss Output Components;
		$this->setKirkiOutputFields();

		do_action( 'cloudpress\companion\ready', $this );

		add_action( 'enqueue_block_editor_assets', array( $this, 'gutenbergEditInCustomizerButton' ) );
	}

	public function gutenbergEditInCustomizerButton() {
		 global $post;

		if ( ! $post || $post->post_type !== 'page' ) {
			return;
		}

		$label = one_page_express_get_edit_in_one_page_express_label();

		$url = add_query_arg(
			array(
				'url' => urlencode( get_permalink( $post ) ),
			),
			network_admin_url( 'customize.php' )
		);

		// Through the editor stylesheet: echoed here ( enqueue_block_editor_assets runs before wp-admin sends its
		// headers ) a <style> landed before <!DOCTYPE> and caused "headers already sent".
		$css = <<<'CSS'
.components-button.edit-in-customizer-extendthemes {
	background-image: linear-gradient(140deg, rgba(244, 59, 71, 1) 0, rgba(69, 58, 148, 1) 100%);
	color: #fff !important;
	line-height: 1;
	height: 33px;
}

.components-button.edit-in-customizer-extendthemes:hover,
.components-button.edit-in-customizer-extendthemes:active,
.components-button.edit-in-customizer-extendthemes:focus {
	color: #fff !important;
	box-shadow: 0 0 0 2px #fff, 0 0 0 3.5px #1e1e1e !important;
}
CSS;
		wp_add_inline_style( 'wp-edit-post', $css );

		$script = <<<'JS'
(function(label, url) {
	var timer = null;
	var addButton = function () {
	    timer = null;
	    // .editor-header__toolbar: the editor's header in current WordPress; .edit-post-header-toolbar in older versions.
	    var toolbar = document.querySelector('.editor-header__toolbar, .edit-post-header-toolbar');
	    if (toolbar instanceof HTMLElement && !toolbar.querySelector('.components-button.edit-in-customizer-extendthemes')) {
	        var link = document.createElement('a');

	        link.textContent = label;
	        link.href = url;
	        link.setAttribute('class', 'components-button edit-in-customizer-extendthemes');
	        toolbar.appendChild(link);
	    }
	};

	// Without lodash ( the block editor no longer loads it ): at most one check every 100 ms.
	wp.data.subscribe(function () {
	    if (!timer) {
	        timer = setTimeout(addButton, 100);
	    }
	});
JS;
		$script .= "\n})(" . wp_json_encode( esc_html( $label ) ) . ', ' . wp_json_encode( $url ) . ');';

		wp_add_inline_script( 'wp-block-editor', $script, 'after' );
	}


	public function checkNotifications() {
		\OnePageExpress\Notify\NotificationsManager::clearLeftovers();
	}


	public function checkIfCompatibleChildTheme() {
		 $theme = wp_get_theme();

		if ( $theme && $theme->get( 'Template' ) ) {
			$template = $theme->get( 'Template' );

			if ( in_array( $template, $this->getCustomizerData( 'themes' ) ) ) {
				add_filter( 'cloudpress\customizer\supports', '__return_true' );
			}
		}
	}

	public function setKirkiOutputFields() {
		global $wp_customize;

		if ( ! class_exists( '\Kirki' ) ) {
			return;
		}

		// is managed in customizer;
		if ( $wp_customize ) {
			return;
		}

		$settings = (array) $this->getCustomizerData( 'customizer:settings' );

		foreach ( $settings as $id => $data ) {
			$controlClass = self::getTreeValueAt( $data, 'control:class', '' );
			if ( strpos( $controlClass, 'kirki:' ) === 0 && self::getTreeValueAt( $data, 'control:wp_data:output' ) ) {
				$configArgs = self::getTreeValueAt( $data, 'wp_data', array() );
				\Kirki::add_config( $id, $configArgs );

				$fieldArgs             = self::getTreeValueAt( $data, 'control:wp_data', array() );
				$fieldArgs['type']     = str_replace( 'kirki:', '', $controlClass );
				$fieldArgs['settings'] = $id;
				$fieldArgs['section']  = self::getTreeValueAt( $data, 'section' );

				if ( ! isset( $fieldArgs['default'] ) ) {
					$fieldArgs['default'] = self::getTreeValueAt( $data, 'wp_data:default', array() );
				}

				\Kirki::add_field( $id, $fieldArgs );
			}
		}
	}

	public function loadJSON( $path ) {
		if ( ! file_exists( $path ) ) {
			return array();
		}

		$content = file_get_contents( $path );

		return json_decode( $content, true );
	}

	public function requireCPData( $filter = true ) {
		$cpData = get_theme_mod( 'theme_options', null );
		if ( ! $cpData ) {
			$cpData = $this->loadJSON( $this->themeDataPath( '/data.json' ) );
		}

		if ( $filter ) {
			$cpData = apply_filters( 'cloudpress\companion\cp_data', $cpData, $this );
		}

		$this->cpData = $cpData;

		return $cpData;
	}

	public function getInstanceData() {
		 return $this->requireCPData( false );
	}

	public function getCustomizerData( $key = null, $filter = true ) {
		// PHP 8.5: null as an array offset is deprecated. A null key is never cached ( it returns all the data ).
		if ( $key !== null && isset( $this->getCustomizerDataCache[ $key ] ) ) {
			return $this->getCustomizerDataCache[ $key ];
		}

		if ( ! is_array( $this->cpData ) ) {
			return array();
		}

		$this->requireCPData( $filter );

		if ( $key === null ) {
			return $this->cpData;
		}

		$result = self::getTreeValueAt( $this->cpData, $key );

		$this->getCustomizerDataCache[ $key ] = $result;

		return $result;
	}

	public function isActiveThemeSupported() {
		$supportedThemes = (array) $this->getCustomizerData( 'themes', false );
		$currentTheme    = $this->themeSlug;

		$supported = ( in_array( $currentTheme, $supportedThemes ) || in_array( '*', $supportedThemes ) );

		return $supported;
	}

	public function isMaintainable( $post_id = false ) {
		if ( ! $post_id ) {
			global $post;
			$post_id = ( $post && property_exists( $post, 'ID' ) ) ? $post->ID : false;
		}

		if ( ! $post_id ) {
			return false;
		}

		$result = (
			( '1' === get_post_meta( $post_id, 'is_' . $this->themeSlug . '_front_page', true ) )
			|| ( '1' === get_post_meta( $post_id, 'is_' . $this->themeSlug . '_maintainable_page', true ) ) );

		$result = $result || $this->applyOnPrimaryLanguage( $post_id, array( $this, 'isMaintainable' ) );

		return $result;
	}

	public function isProtectedMeta( $protected, $meta_key, $meta_type ) {
		$is_protected = array(
			'is_' . $this->themeSlug . '_front_page',
			'is_' . $this->themeSlug . '_maintainable_page',
		);
		if ( in_array( $meta_key, $is_protected ) ) {
			return true;
		}

		return $protected;
	}

	public function getCurrentPageId() {
		global $post;
		$post_id = ( $post && property_exists( $post, 'ID' ) ) ? $post->ID : false;

		if ( ! $post_id ) {
			return false;
		}

		if ( $post->post_type !== 'page' ) {
			return false;
		}

		return $post_id;
	}

	private function applyOnPrimaryLanguage( $post_id, $callback ) {
		$result = false;
		global $post;

		if ( function_exists( 'pll_get_post' ) && function_exists( 'pll_default_language' ) ) {
			$slug      = pll_default_language( 'slug' );
			$defaultID = pll_get_post( $post_id, $slug );

			// The translation does not exist yet: the source page of Polylang's "add translation" link.
			if ( ! $defaultID ) {
				$defaultID = $this->translationSourceFromRequest( 'from_post' );
			}

			if ( $defaultID && ( $defaultID !== $post_id ) ) {
				$result = call_user_func( $callback, $defaultID );
			}
		}
		global $sitepress;
		if ( $sitepress ) {
			$defaultLanguage = $sitepress->get_default_language();
			global $wpdb;

			$trid           = $sitepress->get_element_trid( $post_id );
			$trid_requested = false;

			// The translation does not exist yet: the translation group of WPML's "add translation" link.
			if ( ! $trid ) {
				$trid           = $this->translationSourceFromRequest( 'trid' );
				$trid_requested = true;
			}

			$defaultID = null;
			if ( $trid ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads WPML's own icl_translations table ( no WP API for it ), prepared query.
				$defaultID = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE trid=%d AND language_code=%s",
						$trid,
						$defaultLanguage
					)
				);
			}

			// A page found through a requested translation group is used only if the user can edit it.
			if ( $defaultID && $trid_requested && ! current_user_can( 'edit_post', (int) $defaultID ) ) {
				$defaultID = null;
			}

			if ( $defaultID && ( $defaultID !== $post_id ) ) {
				$result = call_user_func( $callback, $defaultID );
			}
		}

		return $result;
	}

	/**
	 * The source of a translation that does not exist yet, as sent by the "add translation" link of a multilingual
	 * plugin ( Polylang: from_post, WPML: trid ). The value is used only on the new post screen in wp-admin; the
	 * Polylang link must carry its own nonce ( new-post-translation ) and the source page must be one the user can
	 * edit ( WPML's group is checked by the caller, on the page it resolves to ). Anywhere else the request is
	 * ignored, so a request cannot make isFrontPage() write the front page meta of another page.
	 *
	 * @param string $key from_post or trid.
	 *
	 * @return int 0 when there is no usable value.
	 */
	private function translationSourceFromRequest( $key ) {
		global $pagenow;

		if ( ! is_admin() || 'post-new.php' !== $pagenow || ! isset( $_GET[ $key ] ) ) {
			return 0;
		}

		if ( 'from_post' === $key ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'new-post-translation' ) ) {
				return 0;
			}
		}

		$value = absint( wp_unslash( $_GET[ $key ] ) );

		if ( $value && 'from_post' === $key && ! current_user_can( 'edit_post', $value ) ) {
			return 0;
		}

		return $value;
	}

	public function isFrontPage( $post_id = false ) {
		if ( ! $post_id ) {
			global $post;
			$post_id = ( $post && property_exists( $post, 'ID' ) ) ? $post->ID : false;
		}

		if ( ! $post_id ) {
			return false;
		}

		$isFrontPage = '1' === get_post_meta( $post_id, 'is_' . $this->themeSlug . '_front_page', true );

		$isWPFrontPage = is_front_page() && ! is_home();

		if ( $isWPFrontPage && ! $isFrontPage && $this->isMaintainable( $post_id ) ) {
			update_post_meta( $post_id, 'is_' . $this->themeSlug . '_front_page', '1' );
			delete_post_meta( $post_id, 'is_' . $this->themeSlug . '_maintainable_page' );
			$isFrontPage = true;
		}

		$isFrontPage = $isFrontPage || $this->applyOnPrimaryLanguage( $post_id, array( $this, 'isFrontPage' ) );

		return $isFrontPage;
	}

	public function getFrontPage() {
		$query = new \WP_Query(
			array(
				'post_status' => 'publish',
				'post_type'   => 'page',
				'meta_key'    => 'is_' . $this->themeSlug . '_front_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- single lookup of the companion front page marker.
			)
		);
		if ( count( $query->posts ) ) {
			return $query->posts[0];
		}

		return null;
	}

	public function loadMaintainablePageAssets( $post, $template ) {
		do_action( 'cloudpress\template\load_assets', $this, $post, $template );
	}

	public function rootPath() {
		return dirname( $this->path );
	}

	/**
	 * The companion's root URL, derived from its main file: plugin_dir_url() for the plugin. A copy bundled inside a
	 * theme gets its path relative to the theme folder appended to the theme URL ( no ABSPATH arithmetic ).
	 *
	 * @return string
	 */
	public function rootURL() {
		$templateDir = untrailingslashit( wp_normalize_path( get_stylesheet_directory() ) );
		$rootDir     = wp_normalize_path( dirname( $this->path ) );

		if ( strpos( $rootDir . '/', $templateDir . '/' ) === 0 ) {
			$url = get_stylesheet_directory_uri() . substr( $rootDir, strlen( $templateDir ) );
		} else {
			$url = plugin_dir_url( $this->path );
		}

		return untrailingslashit( $url );
	}

	public function themeDataPath( $rel = '' ) {
		return $this->rootPath() . '/theme-data/' . $this->themeSlug . $rel;
	}

	public function themeDataURL( $rel = '' ) {
		return $this->rootURL() . '/theme-data/' . $this->themeSlug . $rel;
	}

	public function assetsRootURL() {
		return $this->rootURL() . '/assets';
	}

	public function assetsRootPath() {
		return $this->rootPath() . '/assets';
	}

	public function customizer() {
		return $this->_customizer;
	}

	public function getThemeSlug( $as_fn_prefix = false ) {
		$slug = $this->themeSlug;

		if ( $as_fn_prefix ) {
			$slug = str_replace( '-', '_', $slug );
		}

		return $slug;
	}

	public static function getPageByTitle( $page_title ) {
		$posts = get_posts(
			array(
				'post_type'              => 'page',
				'title'                  => $page_title,
				'post_status'            => 'all',
				'numberposts'            => 1,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'orderby'                => 'post_date ID',
				'order'                  => 'ASC',
			)
		);

		if ( ! empty( $posts ) ) {
			return $posts[0];
		} else {
			return null;
		}
	}

	/**
	 * Plugin activation.
	 *
	 * - The admin clicked the theme's "Install the predesigned homepage" button just before ( the theme saves
	 *   FrontPageRevertNotice::CONSENT_TRANSIENT ): the companion's front page is set as the homepage.
	 * - Otherwise, on a site that already shows a published page as its homepage, nothing is created and nothing is
	 *   changed; a notice offers the companion's front page ( FrontPageRevertNotice::OFFER_OPTION ), and it can also
	 *   be set from the Customizer ( "Activate One Page Express Front Page", createFrontPage() ).
	 * - On a site that shows the latest posts ( or a page that is not published any more ), the companion's front
	 *   page is set as the homepage.
	 *
	 * Every change saves the Reading settings first, and a notice lets the admin restore them. Same model as
	 * Colibri Page Builder. wp.org closure notice 2026-12-08, #10a.
	 *
	 * @return \WP_Post|null the page set as front page now, or null when nothing was changed
	 */
	public function createFrontPageOnActivation() {
		$consent = FrontPageRevertNotice::consumeConsent();

		if ( ! $consent && $this->siteHasFrontPage() ) {
			if ( ! $this->isFrontPageTheHomepage() ) {
				FrontPageRevertNotice::offerFrontPage();
			}

			return null;
		}

		return $this->__createFrontPage();
	}

	/**
	 * The companion's front page is the site's homepage.
	 *
	 * @return bool
	 */
	public function isFrontPageTheHomepage() {
		$page = $this->getFrontPage();

		return $page
			&& 'page' === get_option( 'show_on_front' )
			&& intval( get_option( 'page_on_front' ) ) === intval( $page->ID );
	}

	/**
	 * The site already shows a published page as its homepage.
	 *
	 * @return bool
	 */
	public function siteHasFrontPage() {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return false;
		}

		$page_id = intval( get_option( 'page_on_front' ) );
		$page    = $page_id ? get_post( $page_id ) : null;

		return $page && 'page' === $page->post_type && 'publish' === $page->post_status;
	}

	/**
	 * Creates the companion's front page, or reuses it, and sets it as the homepage ( Settings > Reading ).
	 *
	 * Every path that gets here saves the Reading settings first ( show_on_front, page_on_front, page_for_posts ), so
	 * the admin sees the homepage notice and can restore the previous homepage ( FrontPageRevertNotice ). Nothing is
	 * saved when the companion's page is already the homepage: nothing changes then, so there is no notice.
	 *
	 * @return \WP_Post|null
	 */
	public function __createFrontPage() {
		$page = $this->getFrontPage();

		// The offer to use the companion's front page is answered by this change.
		FrontPageRevertNotice::discardOffer();

		if ( ! $this->isFrontPageTheHomepage() ) {
			FrontPageRevertNotice::backupReadingSettings();
		}

		// The companion's own Reading settings change: it does not answer the homepage notice.
		FrontPageRevertNotice::beginOwnChange();

		if ( ! $page ) {
			$content = apply_filters( 'cloudpress\companion\front_page_content', '', $this );

			$post_id = wp_insert_post(
				array(
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'post_name'      => $this->themeName,
					'post_title'     => 'Front Page',
					'post_status'    => 'publish',
					'post_type'      => 'page',
					'page_template'  => 'page.php',
					'post_content'   => $content,
				)
			);

			$page = get_post( $post_id );

			set_theme_mod( $this->themeSlug . '_page_content', $content );
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $post_id );
			update_post_meta( $post_id, 'is_' . $this->themeSlug . '_front_page', '1' );

			if ( null == Companion::getPageByTitle( 'Blog' ) ) {
				$post_id = wp_insert_post(
					array(
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
						'post_name'      => 'blog',
						'post_title'     => 'Blog',
						'post_status'    => 'publish',
						'post_type'      => 'page',
					)
				);
			}

			$blog = Companion::getPageByTitle( 'Blog' );
			update_option( 'page_for_posts', $blog->ID );
		} else {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page->ID );
			update_post_meta( $page->ID, 'is_' . $this->themeSlug . '_front_page', '1' );
		}

		FrontPageRevertNotice::endOwnChange();

		return $page;
	}

	public function createFrontPage() {
		check_ajax_referer( 'one_page_express_companion_create_home_page' );

		// It changes the Reading settings (show_on_front, page_on_front, page_for_posts): same capability as core.
		if ( ! current_user_can( 'manage_options' ) ) {
			die();
		}

		$this->__createFrontPage();
	}

	/**
	 * Plugin deactivation: puts back the Reading settings saved before the companion set its front page, all three,
	 * when the admin has not answered the homepage notice yet and the companion's page is still the homepage.
	 * Otherwise nothing is changed ( FrontPageRevertNotice::restoreOnDeactivation ).
	 */
	public function restoreFrontPage() {
		$had_backup = null !== FrontPageRevertNotice::getBackup();

		FrontPageRevertNotice::restoreOnDeactivation( $this->getFrontPage() );

		$this->restoreLegacyReadingSettings( ! $had_backup );
		FrontPageRevertNotice::discardOffer();
	}

	/**
	 * Companion versions before the closure notice saved only show_on_front and page_on_front, in
	 * {theme}_companion_old_show_on_front / {theme}_companion_old_page_on_front, and put them back on deactivation.
	 * For a site activated with such a version: when $apply is true and the companion's front page is still the
	 * homepage, the saved values are put back ( a saved page only while it is still published ); then the two
	 * options are removed. A homepage the admin chose since is left as it is.
	 *
	 * @param bool $apply
	 */
	public function restoreLegacyReadingSettings( $apply ) {
		$show_option = $this->themeSlug . '_companion_old_show_on_front';
		$page_option = $this->themeSlug . '_companion_old_page_on_front';

		$show_on_front = get_option( $show_option, null );
		$page_on_front = intval( get_option( $page_option, 0 ) );

		if ( null === $show_on_front && ! $page_on_front ) {
			return;
		}

		if ( $apply && $this->isFrontPageTheHomepage() ) {
			$front_page = $this->getFrontPage();
			$saved_page = $page_on_front ? get_post( $page_on_front ) : null;

			FrontPageRevertNotice::beginOwnChange();
			if ( 'posts' === $show_on_front ) {
				update_option( 'show_on_front', 'posts' );
			} elseif ( 'page' === $show_on_front && $saved_page && 'page' === $saved_page->post_type
				&& 'publish' === $saved_page->post_status && intval( $saved_page->ID ) !== intval( $front_page->ID ) ) {
				update_option( 'page_on_front', $page_on_front );
			}
			FrontPageRevertNotice::endOwnChange();
		}

		delete_option( $show_option );
		delete_option( $page_option );
	}

	/**
	 * Whether the current user may change a post through the companion ( page_content saves and autosaves ) or
	 * through the One Page Express PRO theme ( making an inner page editable ): an existing post of an editable type
	 * ( page by default, one_page_express_companion_editable_post_types ) that the user can edit.
	 *
	 * @param mixed $post_id
	 *
	 * @return bool
	 */
	public static function userCanEditPage( $post_id ) {
		$post_id = is_numeric( $post_id ) ? absint( $post_id ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return false;
		}

		$editablePostTypes = (array) apply_filters( 'one_page_express_companion_editable_post_types', array( 'page' ) );

		return in_array( $post->post_type, $editablePostTypes, true ) && current_user_can( 'edit_post', $post->ID );
	}

	public function addEditInCustomizer( $actions, $post ) {
		$url = add_query_arg(
			array(
				'url' => urlencode( get_permalink( $post ) ),
			),
			network_admin_url( 'customize.php' )
		);

		$actions = array_merge(
			array(
				'one_page_express_companion_edit' => '<a href="' . esc_url( $url ) . '">' . esc_html( one_page_express_get_edit_in_one_page_express_label() ) . '</a>',
			),
			$actions
		);

		return $actions;
	}

	public function addEditInCustomizerPageButtons() {
		global $post;

		if ( $post && $post->post_type === 'page' ) {

			$url = add_query_arg(
				array(
					'url' => urlencode( get_permalink( $post ) ),
				),
				network_admin_url( 'customize.php' )
			);

			echo '<a href="' . esc_url( $url ) . '" class="button button-primary">' . esc_html( one_page_express_get_edit_in_one_page_express_label() ) . '</a>';
		}
	}

	public function get_page_link( $post_id ) {
		global $sitepress;
		$url = false;
		if ( $sitepress ) {
			$url           = get_page_link( $post_id );
			$args          = array(
				'element_id'   => $post_id,
				'element_type' => 'page',
			);
			$language_code = apply_filters( 'wpml_element_language_code', null, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
			$url           = apply_filters( 'wpml_permalink', $url, $language_code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		}

		if ( ! $url ) {
			$url = get_page_link( $post_id );
		}

		return $url;
	}

	/**
	 * Whether the text sent to one_page_express_companion_shortcode_refresh contains a registered shortcode. Any registered shortcode
	 * is rendered, as the page will render it: the request is the Customizer's own ( preview nonce ) and needs
	 * edit_theme_options, whose users can place any shortcode in the content anyway.
	 *
	 * @param string $shortcode
	 *
	 * @return bool
	 */
	private function isRefreshableShortcode( $shortcode ) {
		return (bool) preg_match( '/' . get_shortcode_regex() . '/', (string) $shortcode );
	}

	private function sanitizeShortcodeQuery( $query ) {

		if ( ! is_array( $query ) ) {
			return array();
		}

		$query_args = array(
			'p'         => null,
			'page_id'   => null,
			'name'      => null,
			'pagename'  => null,
			'title'     => null,
			'post_type' => null,
		);
		$keys       = array( 'p', 'page_id', 'name', 'pagename', 'title', 'post_type' );

		// pick only the needed variabiles in the query
		foreach ( $query as $key => $value ) {
			if ( in_array( $key, $keys ) ) {
				$query_args[ $key ] = $value;
			}
		}

		$post_types = get_post_types();

		// sanitize paramaters
		$query_args['p']        = is_scalar( $query_args['p'] ) ? absint( $query_args['p'] ) : null;
		$query_args['page_id']  = is_scalar( $query_args['page_id'] ) ? absint( $query_args['page_id'] ) : null;
		$query_args['pagename'] = is_string( $query_args['pagename'] ) ? sanitize_title( $query_args['pagename'] ) : null;
		$query_args['name']     = is_string( $query_args['name'] ) ? sanitize_title( $query_args['name'] ) : null;
		$query_args['title']    = is_string( $query_args['title'] ) ? sanitize_title( $query_args['title'] ) : null;
		// check if the post_type is an actually registered post type
		$query_args['post_type'] = isset( $post_types[ $query_args['post_type'] ] ) ? $query_args['post_type'] : null;

		// cleanup null values
		foreach ( $query_args as $key => $value ) {
			if ( $value === null ) {
				unset( $query_args[ $key ] );
			}
		}

		return $query_args;
	}

	public function shortcodeRefresh() {
        check_ajax_referer('extend_nonce');
		global $shortcode_tags;
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_theme_options' ) ) {
			die();
		}

		add_filter( 'is_shortcode_refresh', '__return_true' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- base64 payload, sanitized with wp_kses_post() after decoding.
		$shortcode = isset( $_REQUEST['shortcode'] ) ? wp_kses_post( base64_decode( wp_unslash( $_REQUEST['shortcode'] ) ) ) : false;

		if ( ! $shortcode || ! $this->isRefreshableShortcode( $shortcode ) ) {
			die();
		}


		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every key is whitelisted and sanitized in sanitizeShortcodeQuery().
		$query   =  isset( $_REQUEST['context']['query'] ) ? $this->sanitizeShortcodeQuery( wp_unslash( $_REQUEST['context']['query'] ) ) : array();

		global $wp_query;
		$wp_query = new \WP_Query( $query );

		echo do_shortcode( $shortcode );
		die();
	}

	// SINGLETON

	public static function instance() {
		 return self::$instance;
	}

	public static function load( $pluginFile ) {
		new \OnePageExpress\Companion( $pluginFile );
	}

	public static function getTreeValueAt( $tree, $path, $default = null ) {
		$result   = $tree;
		$keyParts = explode( ':', $path );
		if ( is_array( $result ) ) {
			foreach ( $keyParts as $part ) {
				if ( $result && isset( $result[ $part ] ) ) {
					$result = $result[ $part ];
				} else {
					return $default;
				}
			}
		}

		return $result;
	}

	public static function prefixedMod( $mod, $prefix = null ) {
		$prefix = $prefix ? $prefix : self::instance()->getThemeSlug();
		$prefix = str_replace( '-', '_', $prefix );

		return $prefix . '_' . $mod;
	}

	public static function getThemeMod( $mod, $default = false ) {
		global $wp_customize;

		if ( $wp_customize ) {
			$settings = $wp_customize->unsanitized_post_values();

			$key = 'CP_AUTO_SETTING[' . $mod . ']';
			if ( isset( $settings[ $key ] ) ) {
				return self::ksesPreviewValue( $settings[ $key ], $key );
			} else {
				$exists = apply_filters( 'cloudpress\customizer\temp_mod_exists', false, $mod );
				if ( $exists ) {
					return apply_filters( 'cloudpress\customizer\temp_mod_content', false, $mod );
				}
			}
		}

		if ( $default === false ) {
			$default                = self::instance()->getCustomizerData( "customizer:settings:{$mod}:wp_data:default" );
			$alternativeTextDomains = (array) self::instance()->getCustomizerData( 'alternativeTextDomains:' . self::instance()->getThemeSlug() );

			if ( ! $default ) {
				foreach ( $alternativeTextDomains as $atd ) {
					$mod     = self::prefixedMod( $mod, $atd );
					$default = self::instance()->getCustomizerData( "customizer:settings:{$mod}:wp_data:default" );
					if ( $default !== null ) {
						break;
					}
				}
			}
		}

		$result = $default;
		$temp   = get_theme_mod( self::prefixedMod( $mod ), 'CP_UNDEFINED_THEME_MOD' );
		if ( $temp !== 'CP_UNDEFINED_THEME_MOD' ) {
			$result = $temp;
		} else {
			$result                 = 'CP_UNDEFINED_THEME_MOD';
			$alternativeTextDomains = (array) self::instance()->getCustomizerData( 'alternativeTextDomains:' . self::instance()->getThemeSlug() );
			foreach ( $alternativeTextDomains as $atd ) {
				$temp = get_theme_mod( self::prefixedMod( $mod, $atd ), 'CP_UNDEFINED_THEME_MOD' );
				if ( $temp !== 'CP_UNDEFINED_THEME_MOD' ) {
					$result = $temp;
					break;
				}
			}

			if ( $result === 'CP_UNDEFINED_THEME_MOD' ) {
				$result = get_theme_mod( $mod, $default );
			}
		}

		return $result;
	}

	/**
	 * A Customizer preview value printed as HTML, passed through kses when its author may not post unfiltered
	 * HTML, as post content is when the changeset is published. Anyone with a changeset's UUID can load its
	 * preview, so the author is not the visitor: a value posted with this request is the current user's,
	 * a value read from the changeset belongs to the user who saved it there.
	 *
	 * @param mixed  $value
	 * @param string $setting_id Customizer setting id ( page_content, CP_AUTO_SETTING[<mod>] ).
	 *
	 * @return mixed
	 */
	public static function ksesPreviewValue( $value, $setting_id ) {
		if ( ( ! is_string( $value ) && ! is_array( $value ) ) || self::previewAuthorCanUnfilteredHtml( $setting_id ) ) {
			return $value;
		}

		$allowed_html = self::previewAllowedHtml();

		return map_deep(
			$value,
			function ( $item ) use ( $allowed_html ) {
				return is_string( $item ) ? wp_kses( $item, $allowed_html ) : $item;
			}
		);
	}

	/**
	 * The HTML allowed in post content ( wp_kses_allowed_html( 'post' ) ) plus what the bundled sections use
	 * and the post list lacks: the inline SVG of the counters sections ( svg / circle, presentation attributes
	 * only: no href, no event handlers ) and the hover-fx / is-hovered attributes of the hover effects.
	 *
	 * @return array
	 */
	public static function previewAllowedHtml() {
		$allowed = wp_kses_allowed_html( 'post' );

		$svg_presentation = array(
			'class'             => true,
			'style'             => true,
			'transform'         => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'data-*'            => true,
		);

		$allowed['svg']    = array_merge(
			$svg_presentation,
			array(
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'xmlns'               => true,
				'preserveaspectratio' => true,
				'aria-hidden'         => true,
				'role'                => true,
			)
		);
		$allowed['circle'] = array_merge(
			$svg_presentation,
			array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			)
		);

		if ( isset( $allowed['div'] ) && is_array( $allowed['div'] ) ) {
			$allowed['div']['hover-fx']   = true;
			$allowed['div']['is-hovered'] = true;
		}

		return $allowed;
	}

	/**
	 * Whether the author of a Customizer preview value may post unfiltered HTML ( see ksesPreviewValue() ).
	 *
	 * @param string $setting_id
	 *
	 * @return bool
	 */
	private static function previewAuthorCanUnfilteredHtml( $setting_id ) {
		global $wp_customize;

		if ( ! ( $wp_customize instanceof \WP_Customize_Manager ) ) {
			return current_user_can( 'unfiltered_html' );
		}

		// Values posted with this request ( core keeps them only for users who can customize ).
		$posted = $wp_customize->unsanitized_post_values( array( 'exclude_changeset' => true ) );
		if ( array_key_exists( $setting_id, $posted ) ) {
			return current_user_can( 'unfiltered_html' );
		}

		// Values saved in the changeset: core records the user who saved each setting.
		$changeset = $wp_customize->changeset_data();
		foreach ( array( $wp_customize->get_stylesheet() . '::' . $setting_id, $setting_id ) as $key ) {
			if ( isset( $changeset[ $key ] ) && is_array( $changeset[ $key ] ) && array_key_exists( 'value', $changeset[ $key ] ) ) {
				return ! empty( $changeset[ $key ]['user_id'] ) && user_can( (int) $changeset[ $key ]['user_id'], 'unfiltered_html' );
			}
		}

		return false;
	}

	public static function echoMod( $mod, $default = false ) {
		// No caller in the companion or the One Page Express themes; kept for templates that may still call it. The
		// value is builder HTML edited in the Customizer: same allowed list as the preview.
		$value = self::getThemeMod( $mod, $default );
		echo wp_kses( is_scalar( $value ) ? (string) $value : '', self::previewAllowedHtml() );
	}

	public static function echoURLMod( $mod, $default = false ) {
		$value = self::getThemeMod( $mod, $default );
		$value = str_replace( '[tag_companion_uri]', self::instance()->themeDataURL(), $value );
		echo esc_url( $value );
	}

	public static function filterDefault( $data ) {
		if ( is_array( $data ) ) {
			$data = self::filterArrayDefaults( $data );
		} else {
			$data = str_replace( '[tag_companion_uri]', \OnePageExpress\Companion::instance()->themeDataURL(), $data );
			$data = str_replace( '[tag_theme_uri]', get_template_directory_uri(), $data );

			$data = str_replace( '[tag_companion_dir]', \OnePageExpress\Companion::instance()->themeDataPath(), $data );
			$data = str_replace( '[tag_theme_dir]', get_template_directory(), $data );
			$data = str_replace( '[tag_style_uri]', get_stylesheet_directory_uri(), $data );
		}

		return $data;
	}

	public static function filterArrayDefaults( $data ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = \OnePageExpress\Companion::filterDefault( $value );
		}

		return $data;
	}

	public static function dataURL( $path = '' ) {
		return self::instance()->themeDataURL( $path );
	}

	public static function translateArgs( $data ) {
		// The labels come from the theme data. They were passed through __() with the 'cloudpress-companion'
		// text domain, which has no translations, so they are returned unchanged ( same as before ).
		return $data;
	}

	public static function loadJSONFile( $path ) {
		Companion::instance()->loadJSON( $path );
	}
}
