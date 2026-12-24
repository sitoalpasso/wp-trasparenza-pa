<?php
/**
 * Prova del giro unico della sezione da visitatore anonimo: riga T-247.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\AtMap;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Collegamenti;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\IndicizzazioneVoci;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Rinvii;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchermataCollegamenti;
use TrasparenzaPa\SchermataRinvii;
use TrasparenzaPa\StatiObbligo;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Ogni voce dell'albero vero, da anonimo: si apre, senza accesso e senza divieti ai motori.
 */
class GiroSezioneTest extends WP_UnitTestCase {

	/**
	 * Pagina con il codice breve.
	 *
	 * @var int
	 */
	private $pagina;

	/**
	 * Albero vero, una pagina della sezione, un contenuto in ogni voce senza sottovoci, un rinvio e un collegamento.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! TipoVoce::registrato() || ! TipoContenuto::registrato() ) {
			\Conformita_Core_Tipi::azzera();
			TipoVoce::azzera();
			TipoContenuto::azzera();

			if ( ! Avvio::registrata() ) {
				\Conformita_Core_Sezioni::azzera();
				Avvio::azzera();
				update_option( 'active_plugins', array( plugin_basename( \TrasparenzaPa\FILE_PRINCIPALE ) ) );
				Avvio::esegui();
			}

			$this->assertTrue( TipoVoce::registra() );
			$this->assertTrue( TipoContenuto::registra() );
		}

		delete_option( OPZIONE_VERSIONE );
		Installazione::aggiorna_se_serve();
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();
		update_option( 'blog_public', '1' );

		foreach ( array( StatiObbligo::OPZIONE, Rinvii::OPZIONE, Collegamenti::OPZIONE ) as $opzione ) {
			delete_option( $opzione );
		}

		$this->pagina = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Sezione',
				'post_content' => '[' . PaginaPubblica::CODICE_BREVE . ']',
			)
		);
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		Blocco::rilascia();
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Una voce visitata: il contenuto della pagina, vuoto se la risposta e "pagina non trovata".
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	private function visita( string $voce ): string {
		$this->go_to( add_query_arg( PaginaPubblica::PARAMETRO_VOCE, $voce, get_permalink( $this->pagina ) ) );

		PaginaPubblica::da_template_redirect();

		if ( is_404() ) {
			return '';
		}

		$html = '';

		while ( have_posts() ) {
			the_post();
			$html .= apply_filters( 'the_content', get_the_content() );
		}

		wp_reset_postdata();

		return $html;
	}

	/**
	 * T-247: ogni voce si apre da anonimo, senza accesso ne verifica; nessun divieto ai motori su pagine e file; robots.txt e mappa del sito aperti.
	 */
	public function test_t247_giro_da_anonimo(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$albero = PaginaPubblica::albero();
		$padri  = array();

		foreach ( $albero->identificativi() as $voce ) {
			$padre = $albero->voce( $voce )['padre'] ?? null;

			if ( null !== $padre ) {
				$padri[ $padre ] = true;
			}
		}

		$foglie = array();

		foreach ( $albero->identificativi() as $voce ) {
			if ( ! isset( $padri[ $voce ] ) ) {
				$foglie[] = $voce;

				$contenuto = self::factory()->post->create(
					array(
						'post_type'    => TIPO_CONTENUTO,
						'post_status'  => 'publish',
						'post_title'   => 'Contenuto di ' . $voce,
						'post_content' => 'Testo.',
					)
				);

				add_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, $voce );
				$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $contenuto, '2099-12-31' ) );
			}
		}

		$rinvio = SchermataRinvii::salva(
			array(
				'_wpnonce'                      => wp_create_nonce( SchermataRinvii::AZIONE ),
				SchermataRinvii::CAMPO_VOCE     => 'titolari_incarichi_collaborazione_consulenza',
				SchermataRinvii::CAMPO          => array(
					'banca'     => 'perla_pa',
					'indirizzo' => 'https://example.org/banca/ente?dato=1',
					'etichetta' => 'Dati dell\'ente nella banca dati',
					'data'      => '2026-01-15',
				),
				SchermataRinvii::CAMPO_PARTENZA => Rinvii::vuoto(),
			)
		);

		$this->assertContains( $rinvio['codice'], array( 'salvato', 'verifica' ), $rinvio['messaggio'] );

		$collegamento = SchermataCollegamenti::salva(
			array(
				'_wpnonce'                            => wp_create_nonce( SchermataCollegamenti::AZIONE ),
				SchermataCollegamenti::CAMPO_VOCE     => 'oneri_informativi_cittadini_imprese',
				SchermataCollegamenti::CAMPO          => array(
					'indirizzo' => '',
					'arrivo'    => 'atti_generali',
					'etichetta' => 'Dati nella voce degli atti generali',
					'data'      => '2026-01-15',
				),
				SchermataCollegamenti::CAMPO_PARTENZA => Collegamenti::vuoto(),
			)
		);

		$this->assertContains( $collegamento['codice'], array( 'salvato', 'verifica' ), $collegamento['messaggio'] );

		wp_set_current_user( 0 );

		foreach ( $albero->identificativi() as $voce ) {
			$html = $this->visita( $voce );

			$this->assertNotSame( '', $html, "Pagina non trovata: {$voce}" );
			if ( $albero->radice() !== $voce ) {
				$this->assertStringContainsString( esc_html( (string) $albero->voce( $voce )['nome'] ), $html, $voce );
			}
			$this->assertStringNotContainsString( 'wp-login.php', $html, $voce );
			$this->assertDoesNotMatchRegularExpression( '/captcha/i', $html, $voce );

			if ( in_array( $voce, $foglie, true ) ) {
				$this->assertStringContainsString( 'Contenuto di ' . $voce, $html, $voce );
			}

			ob_start();
			wp_robots();
			$meta = (string) ob_get_clean();

			$this->assertStringNotContainsString( 'noindex', $meta, $voce );

			foreach ( (array) apply_filters( 'wp_headers', array(), $GLOBALS['wp'] ) as $nome => $valore ) {
				if ( is_string( $nome ) && 0 === strcasecmp( $nome, 'X-Robots-Tag' ) ) {
					$this->assertStringNotContainsString( 'noindex', strtolower( (string) $valore ), $voce );
				}
			}
		}

		$this->assertStringContainsString( 'trasparenza-pa-rinvio', $this->visita( 'titolari_incarichi_collaborazione_consulenza' ) );
		$this->assertStringContainsString( 'Dati nella voce degli atti generali', $this->visita( 'oneri_informativi_cittadini_imprese' ) );

		// I file della sezione: nessuna intestazione che vieti l'indicizzazione.
		foreach ( array( DatiPubblici::intestazioni( 'dato.json' ), DatiPubblici::intestazioni( 'dato.csv', 'text/csv' ), AtMap::intestazioni() ) as $intestazioni ) {
			foreach ( $intestazioni as $nome => $valore ) {
				$this->assertNotSame( 'x-robots-tag', strtolower( (string) $nome ), (string) $valore );
			}
		}

		// La mappa del sito elenca ogni voce tranne la radice, che e la pagina stessa.
		$indirizzi = array_column( wp_sitemaps_get_server()->registry->get_provider( IndicizzazioneVoci::FORNITORE )->get_url_list( 1 ), 'loc' );

		foreach ( $albero->identificativi() as $voce ) {
			if ( $albero->radice() !== $voce ) {
				$this->assertContains( PaginaPubblica::indirizzo( (string) get_permalink( $this->pagina ), $voce, $albero->radice() ), $indirizzi, $voce );
			}
		}

		// Il robots.txt non chiude la pagina della sezione.
		$robots = (string) apply_filters( 'robots_txt', "User-agent: *\nDisallow: /wp-admin/\n", '1' );
		$via    = (string) wp_parse_url( get_permalink( $this->pagina ), PHP_URL_PATH );

		foreach ( preg_split( '/\R/', $robots ) as $riga ) {
			if ( 1 === preg_match( '/^\s*Disallow:\s*(\S+)/i', $riga, $regola ) ) {
				$this->assertStringStartsNotWith( $regola[1], $via, $riga );
			}
		}
	}
}
