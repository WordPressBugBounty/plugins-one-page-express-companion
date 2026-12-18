<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'show_inactive_plugin_infos', '__return_false' );

/**
 * The post's thumbnail markup, or an empty string. Not called by the companion or the One Page Express themes; kept
 * for code that may still call it. It no longer returns a remote placeholder image ( placeholdit.imgix.net ).
 *
 * @return string
 */
function one_page_express_get_post_thumbnail() {
	ob_start();
	the_post_thumbnail( 'post-thumbnail', array( 'class' => 'blog-postimg' ) );

	return trim( ob_get_clean() );
}

function one_page_express_latest_news_excerpt_length() {
	return 30;
}

function one_page_express_latest_excerpt_more() {
	return '[&hellip;]';
}

function one_page_express_latest_news() {
	ob_start(); ?>
	<?php
	$recentPosts = new WP_Query();
	$cols        = max( 1, absint( \OnePageExpress\Companion::getThemeMod( 'one_page_express_latest_news_columns', 4 ) ) );

	$post_numbers = 12 / $cols;

	add_filter( 'excerpt_length', 'one_page_express_latest_news_excerpt_length' );
	add_filter( 'excerpt_more', 'one_page_express_latest_excerpt_more' );
	$recentPosts->query( 'showposts=' . $post_numbers . ';post_status=publish;post_status=publish;post_type=post' );
	while ( $recentPosts->have_posts() ) :
		$recentPosts->the_post();
		?>
		<div id="post-<?php the_ID(); ?>" class="blog-postcol cp<?php echo esc_attr( $cols ); ?>cols">
			<div class="post-content">
				<?php if ( has_post_thumbnail() ) : ?>
					<a class="post-list-item-thumb" href="<?php the_permalink(); ?>">
						<?php the_post_thumbnail(); ?>
					</a>
				<?php endif; ?>
				<div class="row_345">
					<h3 class="blog-title">
						<a href="<?php the_permalink(); ?>" rel="bookmark">
							<?php echo wp_kses_post( get_the_title() ); ?>
						</a>
					</h3>
					<?php echo wp_kses_post( apply_filters( 'the_excerpt', get_the_excerpt() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, as in the_excerpt() ?>
					<a class="button blue small" href="<?php echo esc_url( get_permalink() ); ?>">
						<span data-theme="one_page_express_latest_news_read_more"><?php echo wp_kses_post( \OnePageExpress\Companion::getThemeMod( 'one_page_express_latest_news_read_more', 'Read more' ) ); ?></span>
					</a>
					<?php get_template_part( 'template-parts/content-post-footer' ); ?>
				</div>
			</div>
		</div>
		<?php
	endwhile;
	wp_reset_postdata();

	remove_filter( 'excerpt_length', 'one_page_express_latest_news_excerpt_length' );
	remove_filter( 'excerpt_more', 'one_page_express_latest_excerpt_more' );
	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

function one_page_express_news_static() {
	return one_page_express_latest_news();
}

add_shortcode( 'one_page_express_latest_news', 'one_page_express_latest_news' );

function one_page_express_blog_link() {
	if ( 'page' == get_option( 'show_on_front' ) ) {
		if ( get_option( 'page_for_posts' ) ) {
			return esc_url( get_permalink( get_option( 'page_for_posts' ) ) );
		} else {
			return esc_url( home_url( '/?post_type=post' ) );
		}
	} else {
		return esc_url( home_url( '/' ) );
	}
}

add_shortcode( 'one_page_express_blog_link', 'one_page_express_blog_link' );

/**
 * The shortcode the [one_page_express_contact_form] wrapper renders, as "[tag attributes]", or '' when it is not valid:
 * one shortcode (no "[" or "]" inside) whose tag is registered, other than the wrapper itself. It is the
 * contact form shortcode the site owner sets in the Customizer; the form's markup is the form plugin's own output.
 *
 * @param string $shortcode Shortcode with or without the enclosing brackets.
 *
 * @return string
 */
function one_page_express_companion_allowed_contact_form_shortcode( $shortcode ) {
	$shortcode = trim( (string) $shortcode );
	if ( preg_match( '/^\[(.*)\]$/s', $shortcode, $matches ) ) {
		$shortcode = trim( $matches[1] );
	}

	if ( '' === $shortcode || false !== strpbrk( $shortcode, '[]' ) || ! preg_match( '/^([^\s\/]+)/', $shortcode, $matches ) ) {
		return '';
	}

	if ( 'one_page_express_contact_form' === $matches[1] || ! shortcode_exists( $matches[1] ) ) {
		return '';
	}

	return '[' . $shortcode . ']';
}

function one_page_express_contact_form( $attrs = array() ) {
	$atts = shortcode_atts(
		array(
			'shortcode' => '',
		),
		$attrs
	);
	// compatibility with free //
	$contact_shortcode = get_theme_mod( 'one_page_express_contact_form_shortcode', '' );
	if ( $atts['shortcode'] ) {
		$decoded_shortcode   = html_entity_decode( html_entity_decode( $atts['shortcode'] ) ); // backward compatibility reason
		$sanitized_shortcode = sanitize_text_field( $decoded_shortcode );

		$contact_shortcode = '[' . $sanitized_shortcode . ']';
	} else if ( $contact_shortcode !== "" ) {
		$contact_shortcode = sanitize_text_field( $contact_shortcode );
	}

	if ( $contact_shortcode !== '' ) {
		$contact_shortcode = one_page_express_companion_allowed_contact_form_shortcode( $contact_shortcode );
	}
	ob_start();
	if ( $contact_shortcode !== '' ) {
		echo do_shortcode( $contact_shortcode );
	} else {
		echo '<p style="text-align:center;color:#ababab">' . esc_html__(
			'Contact form will be displayed here. To activate it you have to click this area and set the shortcode parameter in Customizer.',
			'one-page-express-companion'
		) . '</p>';
	}

	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

add_shortcode( 'one_page_express_contact_form', 'one_page_express_contact_form' );

add_filter(
	'cloudpress\template\page_content',
	function ( $content ) {
		$content = str_replace( '[one_page_express_latest_news]', one_page_express_latest_news(), $content );
		$content = str_replace( '[one_page_express_contact_form]', one_page_express_contact_form(), $content );
		$content = str_replace( '[one_page_express_blog_link]', one_page_express_blog_link(), $content );
		$content = str_replace( '[tag_companion_uri]', \OnePageExpress\Companion::instance()->themeDataURL(), $content );

		return $content;
	}
);


add_filter(
	'cloudpress\companion\cp_data',
	function ( $data, $companion ) {

		$sectionsJSON             = $companion->themeDataPath( '/sections/sections.json' );
		$contentSections          = json_decode( file_get_contents( $sectionsJSON ), true );
		$data['data']['sections'] = $contentSections;

		$showPro = apply_filters( 'ope_show_info_pro_messages', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- existing public hook, used by the theme and One Page Express PRO.

		if ( $showPro ) {
			$proSectionsJSON = $companion->themeDataPath( '/sections/pro-only-sections.json' );
			if ( file_exists( $proSectionsJSON ) ) {
				$proSections              = json_decode( file_get_contents( $proSectionsJSON ), true );
				$data['data']['sections'] = array_merge( $contentSections, $proSections );
			}
		}

		return $data;
	},
	10,
	2
);

add_action(
	'cloudpress\template\load_assets',
	function ( $companion ) {
		$ver = $companion->version;
		wp_enqueue_style( $companion->getThemeSlug() . '-common-css', $companion->themeDataURL( '/templates/css/common.css' ), array( $companion->getThemeSlug() . '-style' ), $ver );
		wp_enqueue_style( 'one-page-express-companion-page-css', $companion->themeDataURL( '/sections/content.css' ), array(), $ver );
		wp_enqueue_style( 'one-page-express-companion-content-swap-css', $companion->themeDataURL( '/templates/css/HoverFX.css' ), array(), $ver );

		wp_enqueue_script( 'one-page-express-companion-hammer', $companion->themeDataURL( '/templates/js/libs/hammer.js' ), array(), $ver, false );
		wp_enqueue_script( 'one-page-express-companion-modernizr', $companion->themeDataURL( '/templates/js/libs/modernizr.js' ), array(), $ver, false );
		wp_register_script( 'one-page-express-companion-frontend', null, array( 'jquery', 'one-page-express-companion-hammer', 'one-page-express-companion-modernizr' ), $ver, false );

		if ( ! is_customize_preview() ) {
			wp_enqueue_script( 'one-page-express-companion-content-swap', $companion->themeDataURL( '/templates/js/HoverFX.js' ), array( 'one-page-express-companion-frontend' ), $ver, false );
		}
		wp_enqueue_script( 'one-page-express-companion-sections', $companion->themeDataURL( '/sections/scripts.js' ), array( 'one-page-express-companion-frontend' ), $ver, false );
	}
);

add_action(
	'cloudpress\customizer\preview_scripts',
	function ( $customizer ) {
		$ver = $customizer->companion()->version;
		wp_enqueue_script(
			$customizer->companion()->getThemeSlug() . '_preview-handle',
			$customizer->companion()->themeDataURL() . '/preview-handles.js',
			array( 'one-page-express-companion-preview' ),
			$ver,
			false
		);
	}
);


add_action(
	'cloudpress\customizer\global_scripts',
	function ( $customizer ) {
		$ver = $customizer->companion()->version;
		wp_enqueue_script(
			$customizer->companion()->getThemeSlug() . '_companion_theme_customizer',
			$customizer->companion()->themeDataURL() . '/customizer.js',
			array( 'one-page-express-companion-customizer' ),
			$ver,
			true
		);
	}
);

add_action(
	'cloudpress\companion\activated\one-page-express',
	function ( $companion ) {
		// Keeps an existing static homepage ( a notice offers the companion's front page ) unless the admin asked for
		// it through the theme's button; otherwise sets the companion's front page, after saving the Reading settings
		// for the Restore / Keep notice ( FrontPageRevertNotice ). wp.org closure notice 2026-12-08, #10a.
		// The site's widgets are not changed.
		$companion->createFrontPageOnActivation();
	}
);

add_action(
	'cloudpress\companion\deactivated\one-page-express',
	function ( $companion ) {
		$companion->restoreFrontPage();
	}
);

function one_page_express_get_front_page_content( $companion ) {
	$defaultSections = array( 'stripped-coloured-icon-boxes', 'about-big-images-section', 'content-image-left', 'content-image-right', 'portfolio-full-section', 'testimonials-boxed-section', 'cta-blue-section', 'team-colors-section', 'numbers-section', 'blog-section', 'contact-section' );

	$alreadyColoredSections = array( 'numbers-section', 'contact-section', 'cta-blue-section' );

	$availableSections = $companion->loadJSON( $companion->themeDataPath( '/sections/sections.json' ) );

	$content = '';

	$colors     = array( '#ffffff', '#f6f6f6' );
	$colorIndex = 0;

	foreach ( $defaultSections as $ds ) {
		foreach ( $availableSections as $as ) {
			if ( $as['id'] == $ds ) {
				$_content = $as['content'];

				if ( strpos( $_content, 'data-bg="transparent"' ) === false && ! in_array( $ds, $alreadyColoredSections ) ) {
					$_content   = preg_replace( '/\<div/', '<div style="background-color:' . $colors[ $colorIndex ] . '" ', $_content, 1 );
					$colorIndex = $colorIndex ? 0 : 1;
				} else {
					$colorIndex = 0;
				}

				$_content = preg_replace( '/\<div/', '<div id="' . $as['elementId'] . '" ', $_content, 1 );

				$content .= $_content;
				break;
			}
		}
	}

	return $content;
}

add_filter(
	'cloudpress\companion\front_page_content',
	function ( $content, $companion ) {
		$content = one_page_express_get_front_page_content( $companion );

		return \OnePageExpress\Companion::filterDefault( $content );
	},
	10,
	2
);

add_filter(
	'cloudpress\companion\template',
	function ( $template, $companion, $post ) {

		if ( ! $post ) {
			return $template;
		}

		if ( $companion->isActiveThemeSupported() ) {
			if ( $companion->isFrontPage( $post->ID ) ) {
				if ( strpos( $template, 'front-page.php' ) !== false ) {
					return $template;
				} else {
					$template = $companion->themeDataPath( '/templates/home-page.php' );
					add_filter( 'body_class', 'one_page_express_homepage_class' );
				}
			} else {
				if ( $companion->isMaintainable( $post->ID ) ) {
					add_filter( 'body_class', 'one_page_express_maintaibale_class' );
				}
			}
		}

		return $template;
	},
	10,
	3
);


function one_page_express_homepage_class( $classes ) {
	$classes[] = 'homepage-template';

	foreach ( $classes as $index => $class ) {
		switch ( $class ) {
			case 'page-template-default':
			case 'page':
				unset( $classes[ $index ] );
				break;
		}
	}

	return $classes;
}

function one_page_express_maintaibale_class( $classes ) {
	$classes[] = 'ope-maintainable';

	return $classes;
}

add_filter(
	'cloudpress\customizer\control\content_sections\data',
	function ( $data ) {
		$categories = array(
			'overlapable',
			'about',
			'features',
			'content',
			'cta',
			'protfolio',
			'testimonials',
			'numbers',
			'clients',
			'team',
			'latest_news',
			'contact',
		);

		$result = array();

		foreach ( $categories as $cat ) {
			if ( isset( $data[ $cat ] ) ) {
				$result[ $cat ] = $data[ $cat ];
				unset( $data[ $cat ] );
			}
		}

		$result = array_merge( $result, $data );

		return $result;
	}
);

add_filter(
	'cloudpress\customizer\control\content_sections\category_label',
	function ( $label, $category ) {

		switch ( $category ) {
			case 'latest_news':
				$label = __( 'Latest News', 'one-page-express-companion' );
				break;

			case 'cta':
				$label = __( 'Call to action', 'one-page-express-companion' );
				break;
		}

		return $label;
	},
	10,
	2
);

add_action(
	'wp_head',
	function () {
		$margin      = get_theme_mod( 'one_page_express_front_page_header_margin', '230px' );
		$overlap_mod = get_theme_mod( 'one_page_express_front_page_header_overlap', true );
		if ( 1 == intval( $overlap_mod ) ) :
			?>
		<style data-name="overlap">
			@media only screen and (min-width: 768px) {
				.header-homepage {
					padding-bottom: <?php echo esc_html( wp_strip_all_tags( $margin ) ); ?>;
				}

				.homepage-template .content {
					position: relative;
					z-index: 10;
				}

				.homepage-template .page-content div[data-overlap]:first-of-type>div:first-of-type {
					margin-top: -<?php echo esc_html( wp_strip_all_tags( $margin ) ); ?>;
					background: transparent !important;
				}
			}
		</style>
			<?php
		endif;
	}
);


add_action( 'edit_form_after_title', 'one_page_express_add_maintainable_filter' );

function one_page_express_add_maintainable_filter( $post ) {
	$companion    = \OnePageExpress\Companion::instance();
	$maintainable = $companion->isMaintainable( $post->ID );

	add_editor_style( get_template_directory_uri() . '/style.css' );
	add_editor_style( get_stylesheet_uri() );

	add_editor_style( $companion->themeDataURL( '/templates/css/common.css' ) );
	add_editor_style( $companion->themeDataURL( '/sections/content.css' ) );
	add_editor_style( $companion->themeDataURL( '/templates/css/HoverFX.css' ) );
	add_editor_style( get_template_directory_uri() . '/assets/font-awesome/font-awesome.min.css' );

	if ( $maintainable ) {
		add_filter( 'tiny_mce_before_init', 'one_page_express_maintainable_pages_tinymce_init' );
	}
}


function one_page_express_maintainable_pages_tinymce_init( $init ) {
	$init['verify_html'] = false;

	// convert newline characters to BR
	$init['convert_newlines_to_brs'] = true;

	// don't remove redundant BR
	$init['remove_redundant_brs'] = false;

	$opts                            = '*[*]';
	$init['valid_elements']          = $opts;
	$init['extended_valid_elements'] = $opts;
	$init['forced_root_block']       = false;
	$init['paste_as_text']           = true;

	return $init;
}


function one_page_express_remove_page_attribute_support( $post ) {
	$companion = \OnePageExpress\Companion::instance();
	if ( $post && $companion->isFrontPage( $post->ID ) ) {
		remove_meta_box( 'pageparentdiv', 'page', 'side' );
	}
}

add_action( 'edit_form_after_editor', 'one_page_express_remove_page_attribute_support' );


add_filter( 'one_page_express_header_presets', 'one_page_express_header_presets_pro_info' );

function one_page_express_header_presets_pro_info( $presets ) {
	if ( apply_filters( 'ope_show_info_pro_messages', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- existing public hook, used by the theme and One Page Express PRO.
		$companion = \OnePageExpress\Companion::instance();

		$proPresets = $companion->themeDataPath( '/pro-only-presets.php' );
		if ( file_exists( $proPresets ) ) {
			$proPresets = require_once( $proPresets );
		} else {
			$proPresets = array();
		}

		$presets = array_merge( $presets, $proPresets );
	}

	return $presets;
}

add_action( 'customize_controls_print_footer_scripts', 'one_page_express_companion_defer_pro_preset_thumbnails', 1001 );

/**
 * The PRO header presets added above are listed by the theme's header presets control, which prints their
 * onepageexpress.com thumbnails as <img src>. Right after the Customizer settings are printed ( priority 1000 ) and
 * before the controls are built, their src becomes data-ope-src in that control's markup, so the thumbnails are loaded
 * only when the header presets list is opened ( assets/js/customizer/deferred-thumbnails.js ). The theme's own presets
 * are not changed. When the PRO presets are not listed, their thumbnails are not in the markup and nothing changes.
 */
function one_page_express_companion_defer_pro_preset_thumbnails() {
	$file = \OnePageExpress\Companion::instance()->themeDataPath( '/pro-only-presets.php' );
	if ( ! file_exists( $file ) ) {
		return;
	}

	$presets = include $file;
	$thumbs  = array();
	foreach ( (array) $presets as $preset ) {
		if ( ! empty( $preset['thumb'] ) && is_string( $preset['thumb'] ) ) {
			$thumbs[] = $preset['thumb'];
		}
	}

	if ( empty( $thumbs ) ) {
		return;
	}

	$script = '(function (settings, thumbs) {'
		. 'if (!settings || !settings.controls) { return; }'
		. 'Object.keys(settings.controls).forEach(function (id) {'
		. 'var control = settings.controls[id];'
		. "if (!control || typeof control.content !== 'string') { return; }"
		. 'thumbs.forEach(function (thumb) {'
		. "control.content = control.content.split('src=\"' + thumb).join('data-ope-src=\"' + thumb);"
		. '});'
		. '});'
		. '})(window._wpCustomizeSettings, ' . wp_json_encode( $thumbs ) . ');';

	wp_print_inline_script_tag( $script );
}
