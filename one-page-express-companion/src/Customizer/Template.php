<?php

namespace OnePageExpress\Customizer;

class Template {


	public static function load( $companion ) {
		add_filter( 'cloudpress\customizer\global_data', array( __CLASS__, '__prepareStaticSections' ) );

		add_filter( 'the_content', array( __CLASS__, 'filterContent' ), 0 );

		add_filter( 'template_include', array( __CLASS__, 'filterTemplateFile' ) );

		// add_filter('do_shortcode_tag', array(__CLASS__, 'shortcodeTagFilter'), 10, 4);

		// parse shortcodes make the clean for preview
		// add_filter('the_content', array(__CLASS__, 'decorateShortcodesInHTMLTags'), PHP_INT_MAX);
	}


	public static function shortcodeTagFilter( $output, $tag, $attr, $m ) {
		if ( is_customize_preview() ) {
			$inAttribute = false;
			// try to see where is the tag called from by
			// triggering a fake Exception
			try {
				throw new \Exception( 'Look For Shortcode Type' );
			} catch ( \Exception $e ) {
				$trace = $e->getTrace();
				if ( isset( $trace[6] ) ) {
					if ( $trace[6]['function'] === 'do_shortcodes_in_html_tags' ) {
						$inAttribute = true;
					}
				}
			}
			$shortcode = $m[0];
			if ( $inAttribute ) {
				$output = 'CPSHORTCODE___' . bin2hex( $shortcode ) . '___' . $output;
			} else {
				$uid         = uniqid( md5( $shortcode ) );
				$commentText = "cp-shortcode:{$uid}:{$shortcode}";
				$output      = "<!--  $commentText -->" . $output . "<!--  $commentText -->";
			}
		}

		return $output;
	}

	public static function decorateShortcodesInHTMLTags( $content ) {
		if ( is_customize_preview() ) {
			// match inside an attribute
			$content = preg_replace_callback(
				"/ (.*?)\=[\"\']CPSHORTCODE___([a-zA-Z0-9]+)___/m",
				function ( $matches ) {
					$attr         = $matches[1];
					$shortcodeBin = $matches[2];
					$match        = $matches[0];

					$match = str_replace( "CPSHORTCODE___{$shortcodeBin}___", '', $match );

					$shortcode = hex2bin( $shortcodeBin );
					$shortcode = esc_attr( $shortcode );

					$shortcodeAttr = " {$attr}-shortcode=\"{$shortcode}\" ";

					return $shortcodeAttr . $match;
				},
				$content
			);
		}

		return $content;
	}

	public static function removeGutenberg() {
		$prioriries = apply_filters( 'cloudpress\companion\gutenberg_autop_filters', array( 6, 8 ) );
		foreach ( $prioriries as $priority ) {
			remove_filter( 'the_content', 'gutenberg_wpautop', $priority );
		}
		do_action( 'cloudpress\companion\remove_gutenberg' );
	}

	public static function filterContent( $content ) {
		$companion = \OnePageExpress\Companion::instance();
		if ( $companion->isMaintainable() ) {
			remove_filter( 'the_content', 'wpautop' );
			static::removeGutenberg();

			return Template::content( $content, false );
		}

		return $content;
	}

	public static function filterTemplateFile( $template ) {
		global $post;
		$companion = \OnePageExpress\Companion::instance();

		$template = apply_filters( 'cloudpress\companion\template', $template, $companion, $post );

		if ( $post && $companion->isMaintainable( $post->ID ) ) {
			$companion->loadMaintainablePageAssets( $post, $template );
		}

		return $template;
	}


	public static function __prepareStaticSections( $globalData ) {
		 $globalData['contentSections'] = array();

		foreach ( $globalData['data']['sections'] as $section ) {
			$section['content']                              = isset( $section['content'] ) ? $section['content'] : false;
			$section['content']                              = apply_filters(
				'cloudpress\template\page_content',
				$section['content']
			);
			$globalData['contentSections'][ $section['id'] ] = $section;
		}

		return $globalData;
	}

	public static function header( $slug = '' ) {
		if ( is_callable( $slug ) ) {
			call_user_func( $slug );
		} else {
			$slug = str_replace( '.php', '', $slug );

			if ( locate_template( "header-{$slug}.php", false ) ) {
				get_header( $slug );
			} else {
				$slug = $slug . '.php';

				if ( file_exists( \OnePageExpress\Companion::instance()->themeDataPath( $slug ) ) ) {
					require_once \OnePageExpress\Companion::instance()->themeDataPath( $slug );
				} else {
					get_header();
				}
			}
		}
	}


	public static function content( $content = null, $echo = true ) {
		if ( $content === null ) {
			// directly call for the page content
			remove_filter( 'the_content', 'wpautop' );
			static::removeGutenberg();

			if ( $echo ) {
				// Printed by core's the_content(), as the buffer below used to re-print it unchanged.
				the_content();

				return;
			}

			ob_start();
			the_content();
			$content = ob_get_clean();
		} else {
			// inside the filter

			if ( is_customize_preview() ) {
				$settingContent = get_theme_mod( 'page_content', false );
				if ( $settingContent && is_string( $settingContent ) ) {
					$content = \OnePageExpress\Companion::ksesPreviewValue( urldecode( $settingContent ), 'page_content' );
				}

				// add a data-cpid attr to all nodes inside the page.
				// the unmkared nodes will be removed on save
				$parts = wp_html_split( $content );

				$index = 0;
				foreach ( $parts as &$part ) {
					$part2 = trim( $part );
					if ( strpos( $part2, '<' ) === 0 && strpos( $part2, '/' ) !== 1 ) {
						$part = preg_replace( '/(\<[a-zA-Z0-9\-]+)/', "$1 data-cpid=\"cp_node_{$index}\" ", $part );
						$index++;
					}
				}

				$content = implode( '', $parts );
			}

			$content = apply_filters( 'cloudpress\template\page_content', $content );
			if ( is_customize_preview() ) {
				$content = "<style id='cp_customizer_content_area_start'></style>" . $content;
			}
		}

		if ( $echo ) {
			// Content passed in by a caller ( the companion itself only prints through the_content() above ): the
			// builder's HTML, through the same allowed list as the Customizer preview.
			echo wp_kses( $content, \OnePageExpress\Companion::previewAllowedHtml() );
		} else {
			return $content;
		}
	}

	public static function footer( $slug = '' ) {
		if ( is_callable( $slug ) ) {
			call_user_func( $slug );
		} else {
			$slug = str_replace( '.php', '', $slug );

			if ( locate_template( "footer-{$slug}.php", false ) ) {
				get_footer( $slug );
			} else {

				$slug = $slug . '.php';

				if ( file_exists( \OnePageExpress\Companion::instance()->themeDataPath( $slug ) ) ) {
					require_once \OnePageExpress\Companion::instance()->themeDataPath( $slug );
				} else {
					get_footer();
				}
			}
		}
	}

	public static function getWidgetsArea( $id ) {
		ob_start(); ?>
		<div data-widgets-area="<?php echo esc_attr( $id ); ?>">
			<?php dynamic_sidebar( $id ); ?>
		</div>
		<?php
		$content = ob_get_clean();

		return trim( $content );
	}

	public static function getModsData( $mods ) {
		$results = array();
		foreach ( $mods as $mod => $default ) {
			$value           = \OnePageExpress\Companion::getThemeMod( $mod, $default );
			$value           = \OnePageExpress\Companion::filterDefault( $value );
			$results[ $mod ] = $value;
		}

		return $results;
	}
}
