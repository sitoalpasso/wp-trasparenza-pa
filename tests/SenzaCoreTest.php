<?php
/**
 * Riga T-03: avvio con il componente comune assente.
 *
 * Gira in un avvio separato, senza quel componente caricato: le sue funzioni
 * non esistono, che e la condizione da verificare.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Avvio;
use WP_UnitTestCase;

/**
 * Il componente comune non c'e.
 */
class SenzaCoreTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Percorso del componente come lo conosce WordPress.
	 *
	 * @var string
	 */
	private $componente;

	/**
	 * Precondizione: il componente risulta fra quelli attivi.
	 *
	 * Senza, "e rimasto attivo" sarebbe vero per niente: nell'ambiente di prova
	 * il componente e caricato dall'avvio della suite e non compare fra gli
	 * attivi.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->componente = plugin_basename( \TrasparenzaPa\FILE_PRINCIPALE );

		Avvio::azzera();

		update_option( 'active_plugins', array( $this->componente ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * L'ambiente e davvero quello previsto.
	 */
	public function test_precondizione_core_assente(): void {
		$this->assertFalse(
			function_exists( 'conformita_core_avvia_componente' ),
			'Precondizione: le funzioni del componente comune non devono esistere.'
		);

		$this->assertContains( $this->componente, (array) get_option( 'active_plugins', array() ) );
	}

	/**
	 * T-03: il componente resta attivo e inerte.
	 */
	public function test_t03_resta_attivo_e_inerte(): void {
		$this->assertFalse( Avvio::esegui(), 'Senza il componente comune l\'avvio non prosegue.' );

		$this->assertContains(
			$this->componente,
			(array) get_option( 'active_plugins', array() ),
			'Il componente resta attivo: la disattivazione appartiene alla sola incompatibilita di versione.'
		);

		$this->assertFalse( Avvio::registrata(), 'Nessuna sezione registrata.' );
	}

	/**
	 * T-03: l'avviso dice quale versione serve e che non se n'e trovata nessuna.
	 *
	 * Si verificano i valori e non la frase. Nel testo deve comparire un solo
	 * numero di versione, quello richiesto: se l'avviso riportasse anche una
	 * versione disponibile, la prova diventerebbe rossa.
	 */
	public function test_t03_avviso_dice_cosa_manca(): void {
		$this->assertSame( '', $this->avvisi_in_bacheca(), 'La bacheca deve essere pulita prima della chiamata.' );

		Avvio::esegui();

		$avviso = $this->avvisi_in_bacheca();

		$this->assertStringContainsString( \TrasparenzaPa\NOME, $avviso, 'L\'avviso deve dire quale componente e fermo.' );
		$this->assertStringContainsString( \TrasparenzaPa\CORE_NOME, $avviso, 'L\'avviso deve nominare il componente da installare.' );
		$this->assertStringContainsString( \TrasparenzaPa\CORE_API_RICHIESTA, $avviso, 'L\'avviso deve dire la versione richiesta.' );

		preg_match_all( '/\d+\.\d+\.\d+/', $avviso, $versioni );

		$this->assertSame(
			array( \TrasparenzaPa\CORE_API_RICHIESTA ),
			array_values( array_unique( $versioni[0] ) ),
			'Nell\'avviso deve comparire la sola versione richiesta.'
		);
	}

	/**
	 * T-03: l'avviso e riservato a chi puo attivare i componenti.
	 */
	public function test_t03_avviso_riservato(): void {
		Avvio::esegui();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( '', $this->avvisi_in_bacheca(), 'Chi non puo attivare i componenti non deve vedere l\'avviso.' );
	}

	/**
	 * T-157: senza il componente comune un documento gia legato a un contenuto della sezione non si modifica né si cancella, e niente va in errore.
	 */
	public function test_t157_allegato_fermo_senza_core(): void {
		$this->assertFalse( Avvio::esegui() );

		$contenuto = (int) self::factory()->post->create(
			array(
				'post_type'   => \TrasparenzaPa\TIPO_CONTENUTO,
				'post_status' => 'publish',
			)
		);
		$allegato  = (int) self::factory()->attachment->create(
			array(
				'post_parent'    => $contenuto,
				'post_mime_type' => 'application/pdf',
			)
		);
		$articolo  = (int) self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$suo       = (int) self::factory()->attachment->create(
			array(
				'post_parent'    => $articolo,
				'post_mime_type' => 'application/pdf',
			)
		);

		$this->assertFalse( current_user_can( 'edit_post', $allegato ) );
		$this->assertFalse( current_user_can( 'delete_post', $allegato ) );
		$this->assertFalse( wp_delete_attachment( $allegato, true ) );
		$this->assertFalse( wp_delete_post( $contenuto, true ) );
		$this->assertSame( $contenuto, (int) get_post_field( 'post_parent', $allegato ) );

		// Il resto del sito non c'entra.
		$this->assertTrue( current_user_can( 'delete_post', $suo ) );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_attachment( $suo, true ) );
	}

	/**
	 * T-251: senza il componente comune le funzioni per i temi non fanno cadere il sito: la dichiarazione c'e, la sezione no.
	 */
	public function test_t251_funzioni_per_i_temi_senza_core(): void {
		$this->assertFalse( Avvio::esegui() );
		$this->assertTrue( function_exists( 'trasparenza_pa_indirizzo_dichiarazione' ) );
		$this->assertTrue( function_exists( 'trasparenza_pa_indirizzo_sezione' ) );

		update_option(
			\TrasparenzaPa\Accessibilita::OPZIONE,
			array(
				'pubblica'      => \TrasparenzaPa\Accessibilita::SI,
				'dichiarazione' => 'https://form.agid.gov.it/view/esempio',
				'riesame'       => '2025-10-01',
				'scadenza'      => 2025,
				'obiettivi'     => '',
				'millesimo'     => null,
			)
		);

		$pagina = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[amministrazione_trasparente]',
			)
		);

		update_option( \TrasparenzaPa\VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );

		$this->assertSame( 'https://form.agid.gov.it/view/esempio', trasparenza_pa_indirizzo_dichiarazione() );
		$this->assertSame( '', trasparenza_pa_indirizzo_sezione(), 'La sezione non funziona senza il componente comune.' );
	}
}
