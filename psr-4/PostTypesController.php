<?php
/**
 * Post types controller
 *
 * @author    Pronamic
 * @copyright 2026 Pronamic
 * @license   GPL-2.0-or-later
 * @package   Pronamic\Orbis\Monitoring
 */

declare(strict_types=1);

namespace Pronamic\Orbis\Monitoring;

/**
 * Post types controller class
 */
final class PostTypesController {
	/**
	 * Setup.
	 *
	 * @return void
	 */
	public function setup(): void {
		\add_action( 'init', $this->register_post_types( ... ) );
	}

	/**
	 * Register post types.
	 *
	 * @return void
	 */
	private function register_post_types(): void {
		\register_post_type(
			'orbis_monitor',
			[
				'labels'             => [
					'name'               => \_x( 'Monitors', 'post type general name', 'orbis-monitoring' ),
					'singular_name'      => \_x( 'Monitor', 'post type singular name', 'orbis-monitoring' ),
					'menu_name'          => \_x( 'Monitors', 'admin menu', 'orbis-monitoring' ),
					'name_admin_bar'     => \_x( 'Monitor', 'add new on admin bar', 'orbis-monitoring' ),
					'add_new'            => \_x( 'Add New', 'monitor', 'orbis-monitoring' ),
					'add_new_item'       => \__( 'Add New Monitor', 'orbis-monitoring' ),
					'new_item'           => \__( 'New Monitor', 'orbis-monitoring' ),
					'edit_item'          => \__( 'Edit Monitor', 'orbis-monitoring' ),
					'view_item'          => \__( 'View Monitor', 'orbis-monitoring' ),
					'all_items'          => \__( 'All Monitors', 'orbis-monitoring' ),
					'search_items'       => \__( 'Search Monitors', 'orbis-monitoring' ),
					'parent_item_colon'  => \__( 'Parent Monitor:', 'orbis-monitoring' ),
					'not_found'          => \__( 'No monitors found.', 'orbis-monitoring' ),
					'not_found_in_trash' => \__( 'No monitors found in Trash.', 'orbis-monitoring' ),
				],
				'description'        => \__( 'Websites and URLs that are periodically checked for the expected response.', 'orbis-monitoring' ),
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'query_var'          => true,
				'rewrite'            => [
					'slug'       => 'monitors',
					'with_front' => false,
				],
				'menu_icon'          => 'dashicons-sos',
				'capability_type'    => 'post',
				/**
				 * Monitors are archived instead of deleted, deleting a monitor post
				 * (also moving it to the trash) is not allowed for anyone.
				 *
				 * The `do_not_allow` capability is denied by `map_meta_cap()` for
				 * every user, including super admins on multisite.
				 *
				 * @link https://developer.wordpress.org/reference/functions/map_meta_cap/
				 */
				'map_meta_cap'       => true,
				'capabilities'       => [
					'delete_posts'           => 'do_not_allow',
					'delete_private_posts'   => 'do_not_allow',
					'delete_published_posts' => 'do_not_allow',
					'delete_others_posts'    => 'do_not_allow',
				],
				'has_archive'        => true,
				'show_in_rest'       => true,
				'rest_base'          => 'orbis/monitors',
				'hierarchical'       => false,
				'menu_position'      => null,
				'supports'           => [
					'title',
					'editor',
					'author',
					'comments',
					'revisions',
					'orbis-archiving',
				],
			]
		);
	}
}
