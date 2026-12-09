<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'cloudpress\companion\activated\one-page-express',
	function () {
		// Same as wp_get_sidebars_widgets() in wp-admin ( plugin activation ): the option without 'array_version', filtered.
		$sidebars_widgets = get_option( 'sidebars_widgets', array() );
		if ( is_array( $sidebars_widgets ) && isset( $sidebars_widgets['array_version'] ) ) {
			unset( $sidebars_widgets['array_version'] );
		}
		$sidebars_widgets = apply_filters( 'sidebars_widgets', $sidebars_widgets ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, applied as wp_get_sidebars_widgets() does.

		$sidebar_data   = array();
		$sidebar_widget = null;

		if ( isset( $sidebars_widgets['sidebar-1'] ) ) {
			$sidebar_data = $sidebars_widgets['sidebar-1'];
		}

		if ( isset( $sidebar_data[0] ) ) {
			$sidebar_widget = $sidebar_data[0];
		}

		if ( $sidebar_widget === 'block-2' ) {
			$widget_block_option = get_option( 'widget_block', array() );

			if ( isset( $widget_block_option[2] ) ) {
				$widget_block_option[2] = array(
					'content' => '<!-- wp:search {"showLabel":false,"buttonUseIcon":true} /-->',
				);
				update_option( 'widget_block', $widget_block_option );
			}
		}
	}
);
