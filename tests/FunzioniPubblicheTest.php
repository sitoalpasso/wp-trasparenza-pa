<?php
/**
 * Le funzioni pubbliche per i temi: indirizzo della dichiarazione e della sezione.
 *
 * Righe di collaudo T-249..T-251.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Accessibilita;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\VecchiIndirizzi;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_PRINCIPALE;

/**
 * Prove delle funzioni pubbliche.
 */
class FunzioniPubblicheTest extends WP_UnitTestCase {

	/**
	 * Plugin avviato, niente dichiarato.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! Avvio::registrata() ) {
			\Conformita_Core_Sezioni::azzera();
			Avvio::azzera();
			update_option( 'active_plugins', array( plugin_basename( FILE_PRINCIPALE ) ) );
			Avvio::esegui();
		}

		delete_option( Accessibilita::OPZIONE );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		remove_all_filters( 'query' );
		$GLOBALS['wpdb']->suppress_errors( false );
		delete_option( Accessibilita::OPZIONE );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );

		parent::tear_down();
	}

	/**
	 * Una dichiarazione valida, nella forma che la schermata scrive.
	 *
	 * @param array<string, mixed> $cambi Valori diversi.
	 * @return array<string, mixed>
	 */
	private static function dato( array $cambi = array() ): array {
		return array_merge(
			array(
				'pubblica'      => Accessibilita::SI,
				'dichiarazione' => 'https://form.agid.gov.it/view/esempio',
				'riesame'       => '2025-10-01',
				'scadenza'      => 2025,
				'obiettivi'     => '',
				'millesimo'     => null,
			),
			$cambi
		);
	}

	/**
	 * Una pagina con il codice breve della sezione, scelta come pagina della sezione.
	 *
	 * @param array<string, mixed> $campi Campi diversi.
	 * @return int
	 */
	private function sezione( array $campi = array() ): int {
		$pagina = (int) self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => 'amministrazione-trasparente',
					'post_title'   => 'Amministrazione trasparente',
					'post_content' => '[amministrazione_trasparente]',
				),
				$campi
			)
		);

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );

		return $pagina;
	}

	/**
	 * T-249: le due funzioni esistono a plugin caricato e restituiscono sempre una stringa.
	 */
	public function test_t249_funzioni_per_i_temi(): void {
		$this->assertTrue( function_exists( 'trasparenza_pa_indirizzo_dichiarazione' ) );
		$this->assertTrue( function_exists( 'trasparenza_pa_indirizzo_sezione' ) );
		$this->assertSame( '', trasparenza_pa_indirizzo_dichiarazione() );
		$this->assertSame( '', trasparenza_pa_indirizzo_sezione() );
	}

	/**
	 * T-250: l'indirizzo della dichiarazione, solo se indicato e valido; vuoto se la lettura fallisce.
	 */
	public function test_t250_indirizzo_della_dichiarazione(): void {
		update_option( Accessibilita::OPZIONE, self::dato() );

		$this->assertSame( 'https://form.agid.gov.it/view/esempio', trasparenza_pa_indirizzo_dichiarazione() );

		foreach (
			array(
				'in http'          => self::dato( array( 'dichiarazione' => 'http://form.agid.gov.it/view/esempio' ) ),
				'con uno script'   => self::dato( array( 'dichiarazione' => 'javascript:alert(1)' ) ),
				'forma sbagliata'  => array( 'dichiarazione' => 'https://form.agid.gov.it/view/esempio' ),
				'non e un elenco'  => 'https://form.agid.gov.it/view/esempio',
				'riesame mancante' => self::dato( array( 'riesame' => '' ) ),
			) as $caso => $valore
		) {
			update_option( Accessibilita::OPZIONE, $valore );

			$this->assertSame( '', trasparenza_pa_indirizzo_dichiarazione(), $caso );
		}

		// Lettura fallita: nessun indirizzo, mai uno vecchio o inventato.
		update_option( Accessibilita::OPZIONE, self::dato() );

		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( string $sql ): string {
				return false !== strpos( $sql, "'" . Accessibilita::OPZIONE . "'" ) ? 'SELECT * FROM tabella_che_non_esiste' : $sql;
			}
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Accessibilita::OPZIONE, 'options' );

		$this->assertSame( '', trasparenza_pa_indirizzo_dichiarazione() );
	}

	/**
	 * T-251: l'indirizzo della pagina della sezione, solo se pubblicata, senza password e con la sezione.
	 */
	public function test_t251_indirizzo_della_sezione(): void {
		$pagina = $this->sezione();

		$this->assertSame( get_permalink( $pagina ), trasparenza_pa_indirizzo_sezione() );
		$this->assertNotSame( '', trasparenza_pa_indirizzo_sezione() );

		foreach (
			array(
				'in bozza'         => array( 'post_status' => 'draft' ),
				'privata'          => array( 'post_status' => 'private' ),
				'con password'     => array( 'post_password' => 'segreta' ),
				'senza la sezione' => array( 'post_content' => 'Testo qualsiasi.' ),
				'non e una pagina' => array( 'post_type' => 'post' ),
			) as $caso => $campi
		) {
			$this->sezione( $campi );

			$this->assertSame( '', trasparenza_pa_indirizzo_sezione(), $caso );
		}

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, '999999' );
		$this->assertSame( '', trasparenza_pa_indirizzo_sezione(), 'Pagina che non esiste.' );

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, 'non un numero' );
		$this->assertSame( '', trasparenza_pa_indirizzo_sezione(), 'Scelta non valida.' );

		// Plugin non avviato (componente comune assente o incompatibile): la sezione non funziona, nessun indirizzo.
		$this->sezione();
		Avvio::azzera();

		$this->assertFalse( Avvio::registrata() );
		$this->assertSame( '', trasparenza_pa_indirizzo_sezione() );

		\Conformita_Core_Sezioni::azzera();
		update_option( 'active_plugins', array( plugin_basename( FILE_PRINCIPALE ) ) );
		Avvio::esegui();
		$this->assertTrue( Avvio::registrata() );
	}
}
