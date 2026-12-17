<?php
/**
 * Abilities controller
 *
 * @author    Pronamic
 * @copyright 2026 Pronamic
 * @license   GPL-2.0-or-later
 * @package   Pronamic\Orbis\Monitoring
 */

declare(strict_types=1);

namespace Pronamic\Orbis\Monitoring;

use WP_Error;
use WP_Post;
use WP_Query;

/**
 * Abilities controller class
 *
 * @link https://developer.wordpress.org/news/2025/11/introducing-the-wordpress-abilities-api/
 */
final readonly class AbilitiesController {
	/**
	 * Construct.
	 *
	 * @param SettingsController $settings_controller Settings controller.
	 * @param MonitorController  $monitor_controller  Monitor controller.
	 * @param IncidentController $incident_controller Incident controller.
	 * @param ResponseController $response_controller Response controller.
	 */
	public function __construct(
		private SettingsController $settings_controller,
		private MonitorController $monitor_controller,
		private IncidentController $incident_controller,
		private ResponseController $response_controller
	) {
	}

	/**
	 * Setup.
	 *
	 * @return void
	 */
	public function setup(): void {
		\add_action( 'wp_abilities_api_categories_init', $this->register_ability_categories( ... ) );
		\add_action( 'wp_abilities_api_init', $this->register_abilities( ... ) );

		\add_filter( 'orbis_mcp_server_tools', $this->mcp_server_tools( ... ) );
	}

	/**
	 * Add abilities to the Orbis MCP server tools.
	 *
	 * @link https://github.com/pronamic/orbis-mcp-server
	 * @param string[] $tools Ability names.
	 * @return string[]
	 */
	private function mcp_server_tools( $tools ) {
		$tools[] = 'orbis-monitoring/search-monitors';
		$tools[] = 'orbis-monitoring/get-monitor';

		return $tools;
	}

	/**
	 * Register ability categories.
	 *
	 * @return void
	 */
	private function register_ability_categories(): void {
		\wp_register_ability_category(
			'orbis-monitoring',
			[
				'label'       => \__( 'Orbis Monitoring', 'orbis-monitoring' ),
				'description' => \__( 'Abilities for working with the monitors in Orbis, which check whether URLs respond as expected.', 'orbis-monitoring' ),
			]
		);
	}

	/**
	 * Register abilities.
	 *
	 * @return void
	 */
	private function register_abilities(): void {
		$link = [
			'type'       => 'object',
			'properties' => [
				'href'  => [ 'type' => 'string' ],
				'title' => [ 'type' => 'string' ],
			],
		];

		$date = [
			'type'   => [ 'string', 'null' ],
			'format' => 'date-time',
		];

		$monitor_properties = [
			'_links'            => [
				'type'        => 'object',
				'description' => \__( 'HAL links of the monitor. Each link has an href and a title that describes what the link is for.', 'orbis-monitoring' ),
				'properties'  => [
					'self' => $link,
					'edit' => $link,
				],
			],
			'id'                => [
				'type'        => 'integer',
				'description' => \__( 'Orbis monitor ID (post ID).', 'orbis-monitoring' ),
			],
			'title'             => [
				'type'        => 'string',
				'description' => \__( 'Title of the monitor.', 'orbis-monitoring' ),
			],
			'url'               => [
				'type'        => 'string',
				'description' => \__( 'URL that the monitor checks, empty if not set.', 'orbis-monitoring' ),
			],
			'post_status'       => [
				'type'        => 'string',
				'description' => \__( 'WordPress post status of the monitor, only published monitors are checked.', 'orbis-monitoring' ),
			],
			'archived'          => [
				'type'        => 'boolean',
				'description' => \__( 'Whether the monitor is archived with Orbis Archiver, archived monitors are not checked.', 'orbis-monitoring' ),
			],
			'status'            => [
				'type'        => 'string',
				'description' => \__( 'Outcome of the checks: ok (the last check matched the expectations), pending (one or more checks in a row did not match the expectations, not enough to raise an alert), alert (enough checks in a row did not match the expectations, an alert is raised and an incident is open) or unknown (not checked yet, or not published).', 'orbis-monitoring' ),
				'enum'        => \array_column( Status::cases(), 'value' ),
			],
			'status_label'      => [
				'type'        => 'string',
				'description' => \__( 'Human readable label of the status.', 'orbis-monitoring' ),
			],
			'status_changed_at' => $date + [
				'description' => \__( 'Date and time (UTC) the status changed, null if unknown.', 'orbis-monitoring' ),
			],
			'checked_at'        => $date + [
				'description' => \__( 'Date and time (UTC) of the last check, null if not checked yet.', 'orbis-monitoring' ),
			],
			'failure_count'     => [
				'type'        => 'integer',
				'description' => \__( 'Number of checks in a row that did not match the expectations.', 'orbis-monitoring' ),
			],
		];

		$incident = [
			'type'       => 'object',
			'properties' => [
				'id'               => [
					'type'        => 'integer',
					'description' => \__( 'Incident ID.', 'orbis-monitoring' ),
				],
				'started_at'       => $date + [
					'description' => \__( 'Date and time (UTC) of the first check that did not match the expectations.', 'orbis-monitoring' ),
				],
				'resolved_at'      => $date + [
					'description' => \__( 'Date and time (UTC) the response matched the expectations again, null while the incident is open.', 'orbis-monitoring' ),
				],
				'duration'         => [
					'type'        => 'string',
					'description' => \__( 'Human readable duration of the incident, open incidents are measured until now.', 'orbis-monitoring' ),
				],
				'last_notified_at' => $date + [
					'description' => \__( 'Date and time (UTC) of the last notification about the incident.', 'orbis-monitoring' ),
				],
				'response_code'    => [
					'type'        => [ 'integer', 'null' ],
					'description' => \__( 'HTTP status code of the check that raised the alert, null if there was no response.', 'orbis-monitoring' ),
				],
				'error_message'    => [
					'type'        => [ 'string', 'null' ],
					'description' => \__( 'Error message of the check that raised the alert, for example a timeout or DNS error.', 'orbis-monitoring' ),
				],
			],
		];

		$check = [
			'type'       => 'object',
			'properties' => [
				'checked_at'    => $date + [
					'description' => \__( 'Date and time (UTC) of the check.', 'orbis-monitoring' ),
				],
				'succeeded'     => [
					'type'        => [ 'boolean', 'null' ],
					'description' => \__( 'Whether the response matched the expectations.', 'orbis-monitoring' ),
				],
				'response_code' => [
					'type'        => [ 'integer', 'null' ],
					'description' => \__( 'HTTP status code of the response, null if there was no response.', 'orbis-monitoring' ),
				],
				'duration'      => [
					'type'        => [ 'number', 'null' ],
					'description' => \__( 'Response time in seconds.', 'orbis-monitoring' ),
				],
				'error_message' => [
					'type'        => [ 'string', 'null' ],
					'description' => \__( 'Error message, for example a timeout or DNS error.', 'orbis-monitoring' ),
				],
			],
		];

		$monitor_details = [
			'type'       => 'object',
			'properties' => $monitor_properties + [
				'description'            => [
					'type'        => 'string',
					'description' => \__( 'Description / notes of the monitor.', 'orbis-monitoring' ),
				],
				'required_response_code' => [
					'type'        => 'string',
					'description' => \__( 'HTTP status code the response must have.', 'orbis-monitoring' ),
				],
				'required_location'      => [
					'type'        => 'string',
					'description' => \__( 'Location header the response must have, for redirects, empty if not checked.', 'orbis-monitoring' ),
				],
				'header_names'           => [
					'type'        => 'array',
					'description' => \__( 'Names of the custom HTTP headers sent with every check. The values are left out, they can contain credentials.', 'orbis-monitoring' ),
					'items'       => [ 'type' => 'string' ],
				],
				'failure_threshold'      => [
					'type'        => 'integer',
					'description' => \__( 'Number of checks in a row that must not match the expectations before an alert is raised.', 'orbis-monitoring' ),
				],
				'check_interval'         => [
					'type'        => 'integer',
					'description' => \__( 'Number of minutes between checks.', 'orbis-monitoring' ),
				],
				'open_incident'          => [
					'description' => \__( 'The open incident, null if no alert is raised.', 'orbis-monitoring' ),
					'oneOf'       => [
						$incident,
						[ 'type' => 'null' ],
					],
				],
				'incidents'              => [
					'type'        => 'array',
					'description' => \__( 'Recent incidents, newest first.', 'orbis-monitoring' ),
					'items'       => $incident,
				],
				'checks'                 => [
					'type'        => 'array',
					'description' => \__( 'Recent checks, newest first.', 'orbis-monitoring' ),
					'items'       => $check,
				],
			],
		];

		$meta = [
			'show_in_rest' => true,
			'annotations'  => [
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			],
		];

		\wp_register_ability(
			'orbis-monitoring/search-monitors',
			[
				'label'               => \__( 'Search monitors', 'orbis-monitoring' ),
				'description'         => \__( 'Searches the monitors in Orbis. A monitor checks a URL periodically and compares the response with the expectations (HTTP status code and, for redirects, the location). The status of a monitor is the outcome of its checks: ok, pending, alert or unknown. A deviation is not necessarily an outage, so describe what the monitor saw instead of claiming that a website is online or offline. Without a search term all monitors are returned, ordered by title. Archived monitors are left out by default. Use the get-monitor ability for the expectations, incidents and recent checks of a monitor.', 'orbis-monitoring' ),
				'category'            => 'orbis-monitoring',
				'input_schema'        => [
					'type'                 => 'object',
					'default'              => [],
					'properties'           => [
						'search'   => [
							'type'        => 'string',
							'description' => \__( 'Search term, matched against the title and the description of the monitor.', 'orbis-monitoring' ),
						],
						'status'   => [
							'type'        => 'string',
							'description' => \__( 'Only return monitors with this status.', 'orbis-monitoring' ),
							'enum'        => \array_column( Status::cases(), 'value' ),
						],
						'archived' => [
							'type'        => 'string',
							'description' => \__( 'Whether to return the monitors that are not archived (no), only the archived monitors (yes) or both (all).', 'orbis-monitoring' ),
							'enum'        => [ 'no', 'yes', 'all' ],
							'default'     => 'no',
						],
						'per_page' => [
							'type'        => 'integer',
							'description' => \__( 'Maximum number of monitors to return.', 'orbis-monitoring' ),
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
						],
						'page'     => [
							'type'        => 'integer',
							'description' => \__( 'Page of results to return.', 'orbis-monitoring' ),
							'minimum'     => 1,
							'default'     => 1,
						],
					],
					'additionalProperties' => false,
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'total'    => [ 'type' => 'integer' ],
						'page'     => [ 'type' => 'integer' ],
						'per_page' => [ 'type' => 'integer' ],
						'monitors' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => $monitor_properties,
							],
						],
					],
				],
				'execute_callback'    => $this->search_monitors( ... ),
				'permission_callback' => fn() => \current_user_can( 'edit_posts' ),
				'meta'                => $meta,
			]
		);

		\wp_register_ability(
			'orbis-monitoring/get-monitor',
			[
				'label'               => \__( 'Get monitor', 'orbis-monitoring' ),
				'description'         => \__( 'Returns the details of a single monitor by its ID (id of the search-monitors ability): the URL, the expectations the response is compared with, the status, the open incident, recent incidents and recent checks. The status is the outcome of the checks: a deviation, such as an unexpected status code, is not necessarily an outage, so describe what the monitor saw instead of claiming that a website is online or offline.', 'orbis-monitoring' ),
				'category'            => 'orbis-monitoring',
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'id'        => [
							'type'        => 'integer',
							'description' => \__( 'Orbis monitor ID (post ID).', 'orbis-monitoring' ),
							'minimum'     => 1,
						],
						'incidents' => [
							'type'        => 'integer',
							'description' => \__( 'Maximum number of recent incidents to return.', 'orbis-monitoring' ),
							'minimum'     => 0,
							'maximum'     => 100,
							'default'     => 10,
						],
						'checks'    => [
							'type'        => 'integer',
							'description' => \__( 'Maximum number of recent checks to return.', 'orbis-monitoring' ),
							'minimum'     => 0,
							'maximum'     => 500,
							'default'     => 20,
						],
					],
					'required'             => [ 'id' ],
					'additionalProperties' => false,
				],
				'output_schema'       => $monitor_details,
				'execute_callback'    => $this->get_monitor( ... ),
				'permission_callback' => fn() => \current_user_can( 'edit_posts' ),
				'meta'                => $meta,
			]
		);
	}

	/**
	 * Search monitors.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>
	 */
	private function search_monitors( $input = [] ): array {
		$input = (array) $input;

		$search   = $input['search'] ?? '';
		$status   = Status::tryFrom( (string) ( $input['status'] ?? '' ) );
		$per_page = $input['per_page'] ?? 20;
		$per_page = \is_int( $per_page ) ? \min( 100, \max( 1, $per_page ) ) : 20;
		$page     = $input['page'] ?? 1;
		$page     = \is_int( $page ) ? \max( 1, $page ) : 1;

		$query_args = [
			'post_type'      => 'orbis_monitor',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'title',
			'order'          => 'ASC',
		];

		if ( \is_string( $search ) && '' !== $search ) {
			$query_args['s'] = $search;
		}

		if ( null !== $status ) {
			// Handled by the `posts_clauses` filter of the query controller.
			$query_args['orbis_monitor_status'] = $status->value;
		}

		$archived_compare = match ( $input['archived'] ?? 'no' ) {
			'yes'   => 'EXISTS',
			'all'   => null,
			default => 'NOT EXISTS',
		};

		if ( null !== $archived_compare ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The number of monitors is small.
			$query_args['meta_query'] = [
				[
					'key'     => '_orbis_archived_at',
					'compare' => $archived_compare,
				],
			];
		}

		$query = new WP_Query( $query_args );

		$posts = \array_filter(
			$query->posts,
			fn( $post ) => $post instanceof WP_Post && \current_user_can( 'read_post', $post->ID )
		);

		$monitors = $this->incident_controller->get_monitors_by_post_ids( \array_column( $posts, 'ID' ) );

		return [
			'total'    => (int) $query->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
			'monitors' => \array_values(
				\array_map(
					fn( WP_Post $post ) => $this->format_monitor( $post, $monitors[ $post->ID ] ?? null ),
					$posts
				)
			),
		];
	}

	/**
	 * Get monitor.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	private function get_monitor( $input = [] ): array|WP_Error {
		$input = (array) $input;

		$id = $input['id'] ?? 0;
		$id = \is_int( $id ) ? $id : 0;

		$incidents_limit = $input['incidents'] ?? 10;
		$incidents_limit = \is_int( $incidents_limit ) ? \min( 100, \max( 0, $incidents_limit ) ) : 10;

		$checks_limit = $input['checks'] ?? 20;
		$checks_limit = \is_int( $checks_limit ) ? \min( 500, \max( 0, $checks_limit ) ) : 20;

		$post = \get_post( $id );

		if ( ! $post instanceof WP_Post || 'orbis_monitor' !== $post->post_type || ! \current_user_can( 'read_post', $post->ID ) ) {
			return new WP_Error(
				'orbis_monitor_not_found',
				/* translators: %d: monitor ID */
				\sprintf( \__( 'Monitor %d not found.', 'orbis-monitoring' ), $id ),
				[ 'status' => 404 ]
			);
		}

		$monitor = $this->incident_controller->get_monitor_by_post_id( $post->ID );

		$required_response_code = (string) \get_post_meta( $post->ID, '_orbis_monitor_required_response_code', true );

		$open_incident = ( null === $monitor ) ? null : $this->incident_controller->get_open_incident( (int) $monitor->id );

		$incidents = ( 0 === $incidents_limit ) ? [] : $this->incident_controller->get_incidents( $post->ID, $incidents_limit );

		$checks = ( 0 === $checks_limit ) ? [] : \array_reverse( $this->response_controller->get_recent_checks( $post->ID, $checks_limit ) );

		return $this->format_monitor( $post, $monitor ) + [
			'description'            => $post->post_content,
			'required_response_code' => ( '' === $required_response_code ) ? '200' : $required_response_code,
			'required_location'      => (string) \get_post_meta( $post->ID, '_orbis_monitor_required_location', true ),
			'header_names'           => \array_keys( $this->monitor_controller->get_headers( $post->ID ) ),
			'failure_threshold'      => $this->settings_controller->get_failure_threshold(),
			'check_interval'         => $this->settings_controller->get_check_interval(),
			'open_incident'          => ( null === $open_incident ) ? null : $this->format_incident( $open_incident ),
			'incidents'              => \array_map( $this->format_incident( ... ), $incidents ),
			'checks'                 => \array_map( $this->format_check( ... ), $checks ),
		];
	}

	/**
	 * Format monitor for ability output.
	 *
	 * @param WP_Post     $post    Monitor post.
	 * @param object|null $monitor Row of the monitors table, null if the monitor has none yet.
	 * @return array<string, mixed>
	 */
	private function format_monitor( WP_Post $post, ?object $monitor ): array {
		$status = $monitor->status ?? Status::Unknown;

		$links = [
			'self' => [
				'href'  => (string) \get_permalink( $post ),
				'title' => \__( 'Orbis page of this monitor, with the status, incidents and recent checks.', 'orbis-monitoring' ),
			],
		];

		$edit_link = \get_edit_post_link( $post, 'raw' );

		if ( null !== $edit_link ) {
			$links['edit'] = [
				'href'  => $edit_link,
				'title' => \__( 'WordPress admin page to edit this monitor.', 'orbis-monitoring' ),
			];
		}

		return [
			'_links'            => $links,
			'id'                => $post->ID,
			'title'             => \get_the_title( $post ),
			'url'               => (string) \get_post_meta( $post->ID, '_orbis_monitor_url', true ),
			'post_status'       => $post->post_status,
			'archived'          => \metadata_exists( 'post', $post->ID, '_orbis_archived_at' ),
			'status'            => $status->value,
			'status_label'      => $status->label(),
			'status_changed_at' => $this->format_date( $monitor?->status_changed_at ),
			'checked_at'        => $this->format_date( $monitor?->checked_at ),
			'failure_count'     => (int) ( $monitor->failure_count ?? 0 ),
		];
	}

	/**
	 * Format incident for ability output.
	 *
	 * @param object $incident Row of the incidents table.
	 * @return array<string, mixed>
	 */
	private function format_incident( object $incident ): array {
		return [
			'id'               => (int) $incident->id,
			'started_at'       => $this->format_date( $incident->started_at ),
			'resolved_at'      => $this->format_date( $incident->resolved_at ),
			'duration'         => $this->incident_controller->get_incident_duration( $incident ),
			'last_notified_at' => $this->format_date( $incident->last_notified_at ),
			'response_code'    => $this->format_response_code( $incident->response_code ),
			'error_message'    => $this->format_error_message( $incident->error_message ),
		];
	}

	/**
	 * Format check for ability output.
	 *
	 * @param object $check Row of the responses table.
	 * @return array<string, mixed>
	 */
	private function format_check( object $check ): array {
		return [
			'checked_at'    => $this->format_date( $check->monitored_date ),
			'succeeded'     => ( null === $check->check_succeeded ) ? null : '1' === (string) $check->check_succeeded,
			'response_code' => $this->format_response_code( $check->response_code ),
			'duration'      => ( null === $check->duration ) ? null : \round( (float) $check->duration, 3 ),
			'error_message' => $this->format_error_message( $check->error_message ),
		];
	}

	/**
	 * Format a GMT MySQL date as ISO 8601.
	 *
	 * @param string|null $date GMT date in MySQL format.
	 * @return string|null
	 */
	private function format_date( ?string $date ): ?string {
		if ( null === $date || '' === $date ) {
			return null;
		}

		return \gmdate( \DATE_ATOM, (int) \strtotime( $date . ' UTC' ) );
	}

	/**
	 * Format response code, an empty or zero response code means there was no response.
	 *
	 * @param string|null $response_code Response code.
	 * @return int|null
	 */
	private function format_response_code( ?string $response_code ): ?int {
		$response_code = (int) $response_code;

		return ( 0 === $response_code ) ? null : $response_code;
	}

	/**
	 * Format error message.
	 *
	 * @param string|null $error_message Error message.
	 * @return string|null
	 */
	private function format_error_message( ?string $error_message ): ?string {
		return ( null === $error_message || '' === $error_message ) ? null : $error_message;
	}
}
