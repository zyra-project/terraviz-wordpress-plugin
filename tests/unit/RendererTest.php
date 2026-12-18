<?php
/**
 * Tests for the shared SSR renderer, using a canned reader (no network).
 *
 * @package Terraviz
 */

declare( strict_types = 1 );

use Terraviz\Api\Catalog;
use Terraviz\Embed\Renderer;
use Terraviz\Tests\FakeReader;

/**
 * @covers \Terraviz\Embed\Renderer
 */
class RendererTest extends WP_UnitTestCase {

	private const ORIGIN = 'https://terraviz.zyra-project.org';

	private function dataset_payload(): array {
		return array(
			'id'                => 'INTERNAL_SOS_768',
			'slug'              => 'hurricane-season-2024',
			'title'             => 'Hurricane Season 2024',
			'format'            => 'video/mp4',
			'dataLink'          => '/api/v1/datasets/INTERNAL_SOS_768/manifest',
			'abstractTxt'       => 'A visualization of the 2024 Atlantic hurricane season.',
			'thumbnailLink'     => 'https://video.zyra-project.org/x/thumbnail.jpg',
			'tags'              => array( 'Air', 'Water' ),
			'originNode'        => 'NODE',
			'originNodeUrl'     => self::ORIGIN,
			'originDisplayName' => 'Terraviz',
			'visibility'        => 'public',
			'schemaVersion'     => 1,
			'createdAt'         => '2026-04-30T21:51:55.439Z',
			'updatedAt'         => '2026-05-13T18:38:16.526Z',
		);
	}

	private function renderer_with( array $responses ): Renderer {
		$reader  = new FakeReader( self::ORIGIN, $responses );
		$catalog = new Catalog( $reader, 60 );

		return new Renderer( $catalog );
	}

	public function test_dataset_ssr_fallback_has_indexable_content(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		$html = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => 'INTERNAL_SOS_768',
			)
		);

		// Real, crawlable text.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
		$this->assertStringContainsString( 'A visualization of the 2024 Atlantic hurricane season.', $html );
		$this->assertStringContainsString( 'video.zyra-project.org/x/thumbnail.jpg', $html );

		// Canonical link (path form), not the embed URL, in the caption.
		$this->assertStringContainsString( self::ORIGIN . '/dataset/INTERNAL_SOS_768', $html );

		// Tags rendered.
		$this->assertStringContainsString( 'terraviz-embed__tag', $html );

		// Progressive-enhancement hook: the embed URL is deferred, not a live iframe.
		$this->assertStringContainsString( 'data-terraviz-src=', $html );
		$this->assertStringContainsString( 'embed=1', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_view_flags_reach_the_embed_url(): void {
		$renderer = $this->renderer_with(
			array(
				'/api/v1/datasets/x' => array(
					'id'    => 'x',
					'title' => 'X',
				) + $this->dataset_payload(),
			)
		);

		$html = $renderer->render(
			array(
				'type'    => 'dataset',
				'id'      => 'x',
				'terrain' => true,
				'chat'    => true,
			)
		);

		$this->assertStringContainsString( 'terrain=on', $html );
		$this->assertStringContainsString( 'chat=1', $html );
	}

	public function test_missing_dataset_still_renders_a_usable_embed(): void {
		// No dataset payload and no catalog: the block degrades to id-titled card.
		$renderer = $this->renderer_with( array() );

		$html = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => 'UNKNOWN_ID',
			)
		);

		$this->assertStringContainsString( 'UNKNOWN_ID', $html );
		$this->assertStringContainsString( 'data-terraviz-src=', $html );
	}

	public function test_empty_id_is_a_notice_not_a_fatal(): void {
		$renderer = $this->renderer_with( array() );
		$html     = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => '',
			)
		);

		$this->assertStringContainsString( 'terraviz-embed--notice', $html );
		$this->assertStringNotContainsString( 'data-terraviz-src=', $html );
	}

	public function test_catalog_ssr_lists_dataset_cards(): void {
		$catalog_body = array(
			'schema_version' => 1,
			'generated_at'   => '2026-07-04T00:00:00Z',
			'etag'           => '"x"',
			'cursor'         => null,
			'datasets'       => array( $this->dataset_payload() ),
			'tombstones'     => array(),
		);

		$renderer = $this->renderer_with( array( '/api/v1/catalog' => $catalog_body ) );
		$html     = $renderer->render( array( 'type' => 'catalog' ) );

		$this->assertStringContainsString( 'terraviz-embed__catalog-grid', $html );
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
		$this->assertStringContainsString( self::ORIGIN . '/dataset/INTERNAL_SOS_768', $html );
		// The interactive catalog embed URL is present too.
		$this->assertStringContainsString( 'catalog=true', $html );
	}

	/**
	 * A dataset that carries a 3D volume (Terraviz wire v1, additive): the
	 * plugin reads none of it, so the card and the embed are exactly what the
	 * same dataset renders without one, and the atlas link never reaches the
	 * page. The globe inside the iframe is what draws the volume.
	 */
	public function test_a_volume_changes_neither_card_nor_embed(): void {
		// The companion: a data-encoded video, which is what a volume rides
		// on. Only `volume` differs between the two rows.
		$plain  = array_merge(
			$this->dataset_payload(),
			array(
				'renderEncoding' => 'data-luma',
				'colorScale'     => array(
					'vmin'  => 0,
					'vmax'  => 2e-7,
					'stops' => array(
						array(
							't'    => 0,
							'rgba' => array( 0, 0, 0, 0 ),
						),
						array(
							't'    => 1,
							'rgba' => array( 255, 255, 255, 255 ),
						),
					),
				),
			)
		);
		$volume = array_merge(
			$plain,
			array(
				'volume' => array(
					'atlasLink'  => 'https://assets.example.org/videos/VOL/atlas/master.m3u8',
					'codec'      => 'avc1.640033',
					'layout'     => array(
						'version' => 1,
						'box'     => array(
							'n' => 53,
							's' => 21,
							'w' => -134,
							'e' => -60,
						),
					),
					'colorScale' => array(
						'vmin'  => 0,
						'vmax'  => 2e-7,
						'stops' => array(),
					),
				),
			)
		);

		foreach ( array( 'catalog', 'dataset' ) as $type ) {
			$html = array();
			foreach ( array( $plain, $volume ) as $row ) {
				// Each render must fetch its own row, not the other's cached
				// copy, or the comparison below proves nothing.
				Catalog::flush();
				wp_cache_flush();
				$reader   = new FakeReader(
					self::ORIGIN,
					array(
						'/api/v1/datasets/INTERNAL_SOS_768' => $row,
						'/api/v1/catalog' => array(
							'schema_version' => 1,
							'generated_at'   => '2026-07-04T00:00:00Z',
							'etag'           => '"x"',
							'cursor'         => null,
							'datasets'       => array( $row ),
							'tombstones'     => array(),
						),
					)
				);
				$renderer = new Renderer( new Catalog( $reader, 60 ) );
				$html[]   = $renderer->render(
					array(
						'type' => $type,
						'id'   => 'INTERNAL_SOS_768',
					)
				);
				$this->assertGreaterThan( 0, $reader->call_count, $type );
			}

			$this->assertSame( $html[0], $html[1], $type );
			$this->assertStringNotContainsString( 'assets.example.org', $html[1], $type );
			$this->assertStringNotContainsString( 'm3u8', $html[1], $type );
		}
	}

	public function test_poster_on_renders_the_click_to_load_poster(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		$html = $renderer->render(
			array(
				'type'   => 'dataset',
				'id'     => 'INTERNAL_SOS_768',
				'poster' => true,
			)
		);

		// The click-to-load poster: poster mode, the play affordance, and the
		// visible hint. Assert on the stable markup classes, not the
		// translatable hint text, so the test is locale-agnostic.
		$this->assertStringContainsString( 'data-terraviz-mode="poster"', $html );
		$this->assertStringContainsString( 'terraviz-embed__play', $html );
		$this->assertStringContainsString( 'terraviz-embed__hint', $html );
	}

	public function test_poster_off_suppresses_the_click_to_load_poster(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		$html = $renderer->render(
			array(
				'type'   => 'dataset',
				'id'     => 'INTERNAL_SOS_768',
				'poster' => false,
			)
		);

		// Turning the poster off must actually remove the click-to-load poster:
		// no play affordance, no hint element. The mode flips to lazy auto-load
		// and the thumbnail becomes a passive placeholder. Assert on the stable
		// markup classes, not the translatable hint text, to stay
		// locale-agnostic.
		$this->assertStringContainsString( 'data-terraviz-mode="lazy"', $html );
		$this->assertStringNotContainsString( 'terraviz-embed__play', $html );
		$this->assertStringNotContainsString( 'terraviz-embed__hint', $html );
		$this->assertStringContainsString( 'terraviz-embed__load--auto', $html );
		// It still progressively enhances to the globe (deferred iframe hook)…
		$this->assertStringContainsString( 'data-terraviz-src=', $html );
		// …behind the thumbnail placeholder.
		$this->assertStringContainsString( 'video.zyra-project.org/x/thumbnail.jpg', $html );
	}

	public function test_eager_telemetry_boots_on_page_load(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		// With the poster off, the 'eager' posture must reach the frontend as
		// its own mode so the globe boots on page load rather than waiting for
		// the block to scroll into view.
		$html = $renderer->render(
			array(
				'type'      => 'dataset',
				'id'        => 'INTERNAL_SOS_768',
				'poster'    => false,
				'telemetry' => 'eager',
			)
		);

		$this->assertStringContainsString( 'data-terraviz-mode="eager"', $html );
		$this->assertStringContainsString( 'data-terraviz-src=', $html );
	}

	public function test_blank_telemetry_attribute_falls_back_to_site_setting(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		// The shortcode passes '' for attributes the author didn't set. An empty
		// (unrecognised) telemetry attribute must not clobber a site-wide 'eager'
		// setting by silently falling back to 'lazy'.
		update_option( \Terraviz\Support\Options::OPTION, array( 'telemetry' => 'eager' ) );

		$html = $renderer->render(
			array(
				'type'      => 'dataset',
				'id'        => 'INTERNAL_SOS_768',
				'poster'    => false,
				'telemetry' => '',
			)
		);

		$this->assertStringContainsString( 'data-terraviz-mode="eager"', $html );
	}

	public function test_poster_wins_over_eager_telemetry(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		// Click-to-load is the stronger consent gate: an explicit poster must
		// keep the click-to-load posture even when telemetry asks to load eagerly.
		$html = $renderer->render(
			array(
				'type'      => 'dataset',
				'id'        => 'INTERNAL_SOS_768',
				'poster'    => true,
				'telemetry' => 'eager',
			)
		);

		$this->assertStringContainsString( 'data-terraviz-mode="poster"', $html );
		$this->assertStringNotContainsString( 'data-terraviz-mode="eager"', $html );
	}

	public function test_non_interactive_dataset_omits_the_globe_hook(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() )
		);

		$html = $renderer->render(
			array(
				'type'        => 'dataset',
				'id'          => 'INTERNAL_SOS_768',
				'interactive' => false,
			)
		);

		$this->assertStringNotContainsString( 'data-terraviz-src=', $html );
		// Still indexable/accessible.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
	}

	public function test_output_is_escaped(): void {
		$payload                = $this->dataset_payload();
		$payload['title']       = 'Bad <script>alert(1)</script>';
		$payload['abstractTxt'] = 'x " onerror=alert(1) ';

		$renderer = $this->renderer_with( array( '/api/v1/datasets/x' => array( 'id' => 'x' ) + $payload ) );
		$html     = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => 'x',
			)
		);

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( 'Bad &lt;script&gt;', $html );
	}

	public function test_slug_is_resolved_to_canonical_id(): void {
		// Author supplies the human-readable slug; only the catalog endpoint
		// is available (the per-id endpoint 404s for a slug), so resolution
		// happens via the catalog scan.
		$catalog_body = array(
			'schema_version' => 1,
			'generated_at'   => '2026-07-04T00:00:00Z',
			'etag'           => '"x"',
			'cursor'         => null,
			'datasets'       => array( $this->dataset_payload() ),
			'tombstones'     => array(),
		);

		$renderer = $this->renderer_with( array( '/api/v1/catalog' => $catalog_body ) );
		$html     = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => 'hurricane-season-2024', // the slug, not the id.
			)
		);

		// The embed + canonical URLs carry the canonical id, not the slug.
		$this->assertStringContainsString( 'dataset=INTERNAL_SOS_768', $html );
		$this->assertStringContainsString( self::ORIGIN . '/dataset/INTERNAL_SOS_768', $html );
		$this->assertStringNotContainsString( 'dataset=hurricane-season-2024', $html );
		// And the title still resolves for the SSR fallback.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
	}

	public function test_legacy_id_is_resolved_to_canonical_id(): void {
		$catalog_body = array(
			'schema_version' => 1,
			'generated_at'   => '2026-07-04T00:00:00Z',
			'etag'           => '"x"',
			'cursor'         => null,
			'datasets'       => array( $this->dataset_payload() + array( 'legacyId' => 'INTERNAL_SOS_768_LEGACY' ) ),
			'tombstones'     => array(),
		);

		$renderer = $this->renderer_with( array( '/api/v1/catalog' => $catalog_body ) );
		$html     = $renderer->render(
			array(
				'type' => 'dataset',
				'id'   => 'INTERNAL_SOS_768_LEGACY',
			)
		);

		$this->assertStringContainsString( 'dataset=INTERNAL_SOS_768', $html );
		$this->assertStringNotContainsString( 'INTERNAL_SOS_768_LEGACY', $html );
	}

	public function test_untrusted_origin_override_is_not_fetched_server_side(): void {
		$node = 'https://attacker.example';

		// The (trusted) default catalog holds the data; the override node's
		// factory would ALSO resolve it — but the plugin must never call it,
		// because the override origin is author-controllable (SSRF).
		$default = new Catalog(
			new FakeReader( self::ORIGIN, array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() ) ),
			60
		);

		$factory_called_with = array();
		$renderer            = new Renderer(
			$default,
			static function ( string $origin ) use ( &$factory_called_with ) {
				$factory_called_with[] = $origin;
				// A catalog that would happily serve the attacker's node.
				return new \Terraviz\Api\Catalog(
					new FakeReader(
						$origin,
						array(
							'/api/v1/datasets/INTERNAL_SOS_768' => array(
								'id'    => 'x',
								'title' => 'PWNED',
							),
						)
					),
					60
				);
			}
		);

		$html = $renderer->render(
			array(
				'type'   => 'dataset',
				'id'     => 'INTERNAL_SOS_768',
				'origin' => $node,
			)
		);

		// The untrusted origin was NEVER fetched server-side.
		$this->assertNotContains( $node, $factory_called_with );
		$this->assertStringNotContainsString( 'PWNED', $html );
		// SSR data fell back to the trusted default node.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
		// The iframe still targets the override origin (that's the visitor's
		// browser, not our server) — the override is honoured for the embed.
		$this->assertStringContainsString( 'data-terraviz-src="' . $node, $html );
	}

	public function test_allowlisted_origin_is_fetched_server_side(): void {
		$node = 'https://partner.example';

		add_filter(
			'terraviz_allowed_fetch_origins',
			static function ( $origins ) use ( $node ) {
				$origins[] = $node;
				return $origins;
			}
		);

		$default      = new Catalog( new FakeReader( self::ORIGIN, array() ), 60 );
		$node_catalog = new Catalog(
			new FakeReader( $node, array( '/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload() ) ),
			60
		);

		$renderer = new Renderer(
			$default,
			static function ( string $origin ) use ( $node, $node_catalog, $default ) {
				return $origin === $node ? $node_catalog : $default;
			}
		);

		$html = $renderer->render(
			array(
				'type'   => 'dataset',
				'id'     => 'INTERNAL_SOS_768',
				'origin' => $node,
			)
		);

		// An admin-allowlisted origin IS fetched server-side.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
		$this->assertStringContainsString( $node . '/dataset/INTERNAL_SOS_768', $html );
	}

	public function test_hero_renders_the_featured_dataset(): void {
		$renderer = $this->renderer_with(
			array(
				'/api/v1/featured-hero'             => array( 'hero' => array( 'id' => 'INTERNAL_SOS_768' ) ),
				'/api/v1/datasets/INTERNAL_SOS_768' => $this->dataset_payload(),
			)
		);

		$html = $renderer->render( array( 'type' => 'hero' ) );

		// Rendered as a dataset embed for the hero's id.
		$this->assertStringContainsString( 'Hurricane Season 2024', $html );
		$this->assertStringContainsString( 'dataset=INTERNAL_SOS_768', $html );
		$this->assertStringContainsString( 'data-terraviz-src=', $html );
	}

	public function test_hero_without_a_hero_is_a_notice(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/featured-hero' => array( 'hero' => null ) )
		);

		$html = $renderer->render( array( 'type' => 'hero' ) );

		$this->assertStringContainsString( 'terraviz-embed--notice', $html );
		$this->assertStringNotContainsString( 'data-terraviz-src=', $html );
	}

	public function test_related_renders_a_card_rail(): void {
		$renderer = $this->renderer_with(
			array(
				'/api/v1/datasets/INTERNAL_SOS_768/related' => array(
					'datasets' => array(
						array(
							'id'               => 'REL_1',
							'title'            => 'Related One',
							'abstract_snippet' => 'A [linked](https://x.example) snippet.',
						),
						array(
							'id'    => 'REL_2',
							'title' => 'Related Two',
						),
					),
				),
			)
		);

		$html = $renderer->render(
			array(
				'type' => 'related',
				'id'   => 'INTERNAL_SOS_768',
			)
		);

		$this->assertStringContainsString( 'terraviz-embed__rail', $html );
		$this->assertStringContainsString( 'Related One', $html );
		$this->assertStringContainsString( 'Related Two', $html );
		// Each card links to the canonical dataset page.
		$this->assertStringContainsString( self::ORIGIN . '/dataset/REL_1', $html );
		// Markdown link syntax in the snippet is flattened to plain text.
		$this->assertStringContainsString( 'A linked snippet.', $html );
		$this->assertStringNotContainsString( '](https://x.example)', $html );
		// It's a rail of links, not a globe.
		$this->assertStringNotContainsString( 'data-terraviz-src=', $html );
	}

	public function test_related_without_results_is_a_notice(): void {
		$renderer = $this->renderer_with(
			array( '/api/v1/datasets/INTERNAL_SOS_768/related' => array( 'datasets' => array() ) )
		);

		$html = $renderer->render(
			array(
				'type' => 'related',
				'id'   => 'INTERNAL_SOS_768',
			)
		);

		$this->assertStringContainsString( 'terraviz-embed--notice', $html );
	}

	public function test_related_with_only_unusable_rows_is_a_notice(): void {
		// The endpoint returned rows, but none carry an `id` — so no card can be
		// built. That must fall back to the notice, not emit an empty rail.
		$renderer = $this->renderer_with(
			array(
				'/api/v1/datasets/INTERNAL_SOS_768/related' => array(
					'datasets' => array(
						array( 'title' => 'Missing an id' ),
						array( 'abstract_snippet' => 'Also no id.' ),
					),
				),
			)
		);

		$html = $renderer->render(
			array(
				'type' => 'related',
				'id'   => 'INTERNAL_SOS_768',
			)
		);

		$this->assertStringContainsString( 'terraviz-embed--notice', $html );
		$this->assertStringNotContainsString( 'terraviz-embed__rail', $html );
	}
}
