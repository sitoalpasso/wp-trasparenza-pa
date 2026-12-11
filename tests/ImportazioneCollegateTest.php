<?php
/**
 * Prove delle pagine collegate dalla pagina d'ingresso e degli altri indirizzi
 * dello stesso sito: righe T-170..T-172.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Alberatura;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\ImportazionePagine;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\RegistroAccessi;
use TrasparenzaPa\SchermataImportazione;
use TrasparenzaPa\VecchiIndirizzi;
use WP_UnitTestCase;

/**
 * Una sezione fatta di pagine di primo livello, legate dalla pagina d'ingresso
 * solo con collegamenti nel testo.
 */
class ImportazioneCollegateTest extends WP_UnitTestCase {

	/**
	 * File creati dalla prova, da togliere alla fine.
	 *
	 * @var array<int, string>
	 */
	private $creati = array();

	/**
	 * Richieste verso l'esterno tentate durante la prova.
	 *
	 * @var int
	 */
	private $richieste = 0;

	/**
	 * Sezione registrata, albero di prova, indirizzi parlanti, chi amministra.
	 */
	public function set_up(): void {
		parent::set_up();

		\Conformita_Core_Sezioni::azzera();
		Avvio::azzera();
		Avvio::esegui();

		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-importazione.json' );
		PaginaPubblica::da_init();
		$this->assertInstanceOf( Alberatura::class, PaginaPubblica::albero() );

		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->richieste = 0;
		add_filter( 'pre_http_request', array( $this, 'conta_richiesta' ) );
	}

	/**
	 * Toglie file, filtri e albero.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'conta_richiesta' ) );

		foreach ( array_reverse( $this->creati ) as $percorso ) {
			if ( is_file( $percorso ) ) {
				unlink( $percorso );
			}
		}

		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Conta una richiesta verso l'esterno e la ferma.
	 *
	 * @return \WP_Error
	 */
	public function conta_richiesta() {
		++$this->richieste;

		return new \WP_Error( 'prova', 'Nessuna richiesta deve partire.' );
	}

	/**
	 * Una pagina.
	 *
	 * @param string $titolo Titolo.
	 * @param int    $padre  Genitore.
	 * @param string $testo  Testo.
	 * @param array  $altro  Altri campi.
	 * @return int
	 */
	private function pagina( string $titolo, int $padre = 0, string $testo = '', array $altro = array() ): int {
		return (int) self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $titolo,
					'post_name'    => sanitize_title( $titolo ),
					'post_parent'  => $padre,
					'post_content' => $testo,
				),
				$altro
			)
		);
	}

	/**
	 * Scrive un file nella cartella dei caricamenti.
	 *
	 * @param string $relativo Percorso relativo.
	 * @param string $byte     Contenuto.
	 */
	private function file( string $relativo, string $byte ): void {
		$pieno = wp_upload_dir( null, false )['basedir'] . '/' . $relativo;
		wp_mkdir_p( dirname( $pieno ) );
		file_put_contents( $pieno, $byte ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->creati[] = $pieno;
	}

	/**
	 * Il rapporto, con l'albero in vigore.
	 *
	 * @param int                $radice Pagina d'ingresso.
	 * @param array<int, string> $domini Altri indirizzi dello stesso sito.
	 * @return array<string, mixed>
	 */
	private function rapporto( int $radice, array $domini = array() ): array {
		$rapporto = ImportazionePagine::rapporto( $radice, PaginaPubblica::albero(), '2026-06-15', $domini );
		$this->assertIsArray( $rapporto );

		return $rapporto;
	}

	/**
	 * Una pagina del rapporto, per identificativo, o nulla.
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @param int                  $id       Pagina.
	 * @return array<string, mixed>|null
	 */
	private function riga( array $rapporto, int $id ): ?array {
		foreach ( $rapporto['pagine'] as $pagina ) {
			if ( $id === $pagina['id'] ) {
				return $pagina;
			}
		}

		return null;
	}

	/**
	 * Indirizzo di una pagina con un altro dominio.
	 *
	 * @param string $dominio Dominio.
	 * @param int    $pagina  Pagina.
	 * @return string
	 */
	private function altrove( string $dominio, int $pagina ): string {
		return 'https://' . $dominio . '/' . VecchiIndirizzi::percorso( (string) get_permalink( $pagina ) ) . '/';
	}

	/**
	 * T-170. Le pagine di primo livello collegate dal testo si leggono, con le loro figlie e i loro collegamenti.
	 */
	public function test_t170_pagine_collegate() {
		$bandi       = $this->pagina( 'Bandi di concorso' );
		$sotto_bandi = $this->pagina( 'Bandi scaduti', $bandi );
		$organizza   = $this->pagina( 'Organizzazione' );
		$telefono    = $this->pagina( 'Telefono e posta elettronica' );
		$sola        = $this->pagina( 'Pagina mai collegata' );
		$altra       = $this->pagina( 'Varie' );
		$bozza       = $this->pagina( 'In bozza', 0, '', array( 'post_status' => 'draft' ) );
		$sotto_bozza = $this->pagina( 'Pubblicata sotto la bozza', $bozza );
		$privata     = $this->pagina( 'Privata', 0, '', array( 'post_status' => 'private' ) );
		$chiusa      = $this->pagina( 'Con password', 0, '', array( 'post_password' => 'segreta' ) );
		$articolo    = (int) self::factory()->post->create( array( 'post_title' => 'Un articolo' ) );

		$radice = $this->pagina(
			'Amministrazione trasparente',
			0,
			'<a href="' . get_permalink( $bandi ) . '">Bandi</a>'
			. ' <a href="/' . VecchiIndirizzi::percorso( (string) get_permalink( $organizza ) ) . '/#uffici">Organizzazione</a>'
			. ' [pulsante link="' . home_url( '/?page_id=' . $telefono ) . '"]'
			. ' <a href="' . get_permalink( $bandi ) . '">di nuovo Bandi</a>'
			. ' <a href="' . get_permalink( $bozza ) . '">bozza</a>'
			. ' <a href="' . home_url( '/?page_id=' . $privata ) . '">privata</a>'
			. ' <a href="' . get_permalink( $chiusa ) . '">con password</a>'
			. ' <a href="' . get_permalink( $articolo ) . '">articolo</a>'
			. ' <a href="' . $this->altrove( 'altro.example', $altra ) . '">altro dominio</a>'
			. ' <a href="' . wp_upload_dir( null, false )['baseurl'] . '/2026/01/atto.pdf">file</a>'
		);

		// Bandi collega di nuovo la pagina d'ingresso e sé stessa; Organizzazione collega Bandi e Telefono.
		wp_update_post(
			array(
				'ID'           => $bandi,
				'post_content' => '<a href="' . get_permalink( $radice ) . '">indietro</a> <a href="' . get_permalink( $bandi ) . '">qui</a>',
			)
		);
		wp_update_post(
			array(
				'ID'           => $organizza,
				'post_content' => '<a href="' . get_permalink( $telefono ) . '">Telefono</a> <a href="' . get_permalink( $bandi ) . '">Bandi</a>',
			)
		);

		$rapporto = $this->rapporto( $radice );

		$this->assertSame( array( $radice, $bandi, $sotto_bandi, $organizza, $telefono ), array_column( $rapporto['pagine'], 'id' ), 'Ogni pagina una volta, in profondità: figlie, poi collegate nell\'ordine del testo.' );
		$this->assertSame( array( 'ingresso', 'collegamento', 'sotto', 'collegamento', 'collegamento' ), array_column( $rapporto['pagine'], 'via' ) );
		$this->assertSame( array( 0, 1, 2, 1, 2 ), array_column( $rapporto['pagine'], 'profondita' ), 'Telefono è letta da Organizzazione, prima che dalla pagina d\'ingresso.' );
		$this->assertSame( (string) get_permalink( $organizza ), $this->riga( $rapporto, $organizza )['indirizzo'], 'L\'indirizzo è quello vero della pagina, non uno sotto la pagina d\'ingresso.' );

		$this->assertNull( $this->riga( $rapporto, $sola ) );
		$this->assertNull( $this->riga( $rapporto, $altra ), 'Un collegamento con un altro dominio non si segue.' );
		$this->assertNull( $this->riga( $rapporto, $articolo ) );
		$this->assertSame( 4, $rapporto['non_lette'], 'Bozza, privata, con password e la pubblicata sotto la bozza: contate, non lette.' );
		$this->assertNotContains( 'bandi', $rapporto['voci_senza_pagina'] );
		$this->assertNotContains( 'telefono', $rapporto['voci_senza_pagina'] );
		$this->assertSame( 0, $this->richieste, 'Seguire i collegamenti non fa partire richieste.' );

		// La schermata mostra le pagine collegate e lo dice.
		$html = SchermataImportazione::html(
			array(
				SchermataImportazione::CAMPO_RADICE => (string) $radice,
				'_wpnonce'                          => wp_create_nonce( SchermataImportazione::AZIONE ),
			)
		);
		$this->assertStringContainsString( 'Organizzazione</a> (collegata)', $html );
		$this->assertStringContainsString( '5 pagine', $html );
		$this->assertSame( 0, $this->richieste );
	}

	/**
	 * T-170. Dalle pagine collegate si prosegue solo dentro la sezione: la pagina iniziale e il resto del sito restano fuori.
	 */
	public function test_t170_confine_delle_pagine_collegate() {
		$contatti  = $this->pagina( 'Contatti' );
		$iniziale  = $this->pagina( 'Pagina iniziale', 0, '<a href="' . get_permalink( $contatti ) . '">Contatti</a>' );
		$chi_siamo = $this->pagina( 'Chi siamo', $iniziale );
		$articoli  = $this->pagina( 'Notizie' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $iniziale );
		update_option( 'page_for_posts', $articoli );

		$qualunque  = $this->pagina( 'Una pagina qualunque', 0, '<a href="' . get_permalink( $contatti ) . '">Contatti</a>' );
		$sua_figlia = $this->pagina( 'Figlia qualunque', $qualunque );
		$telefono   = $this->pagina( 'Telefono e posta elettronica' );
		$organizza  = $this->pagina(
			'Organizzazione',
			0,
			'<a href="' . home_url( '/' ) . '">torna alla pagina iniziale</a> <a href="' . get_permalink( $iniziale ) . '">iniziale</a>'
			. ' <a href="' . get_permalink( $articoli ) . '">notizie</a> <a href="' . get_permalink( $qualunque ) . '">qualunque</a>'
			. ' <a href="' . get_permalink( $telefono ) . '">Telefono</a>'
		);

		// Sotto una collegata vale la stessa regola: una figlia senza voce si legge ma non apre niente.
		$ufficio = $this->pagina( 'Ufficio senza voce', $organizza, '<a href="' . get_permalink( $contatti ) . '">Contatti</a>' );
		$nipote  = $this->pagina( 'Nipote', $ufficio );

		// Sotto la pagina d'ingresso, invece, si legge tutto come prima, anche sotto un titolo che non è una voce.
		$radice     = $this->pagina( 'Amministrazione trasparente', 0, '<a href="' . get_permalink( $organizza ) . '">Organizzazione</a>' );
		$cartella   = $this->pagina( 'Cartella senza voce', $radice );
		$sotto_cart = $this->pagina( 'Bandi di concorso', $cartella );

		$rapporto = $this->rapporto( $radice );

		$this->assertSame( array( $radice, $cartella, $sotto_cart, $organizza, $ufficio, $qualunque, $telefono ), array_column( $rapporto['pagine'], 'id' ) );
		$this->assertNull( $this->riga( $rapporto, $iniziale ), 'La pagina iniziale non si segue.' );
		$this->assertNull( $this->riga( $rapporto, $articoli ), 'La pagina degli articoli non si segue.' );
		$this->assertNull( $this->riga( $rapporto, $chi_siamo ) );
		$this->assertNull( $this->riga( $rapporto, $contatti ), 'Una pagina collegata senza voce si legge ma non apre i suoi collegamenti.' );
		$this->assertNull( $this->riga( $rapporto, $sua_figlia ), 'Né le sue figlie.' );
		$this->assertNull( $this->riga( $rapporto, $nipote ) );
		$this->assertSame( 0, $this->richieste );
	}

	/**
	 * T-170. Come si riconosce la pagina collegata: percorso con i genitori, nome con lettere non latine, parametri, sito in una sottocartella; nessuna lettura in più.
	 */
	public function test_t170_riconoscere_la_pagina_collegata() {
		global $wpdb;

		$genitore = $this->pagina( 'Organizzazione' );
		$figlia   = $this->pagina( 'Articolazione degli uffici', $genitore );
		$accenti  = $this->pagina( 'Attività e procedimenti', 0, '', array( 'post_name' => 'attività-και-procedimenti' ) );
		$per_p    = $this->pagina( 'Bandi di concorso' );
		$omonima  = $this->pagina( 'Articolazione degli uffici', 0, '', array( 'post_name' => 'articolazione-degli-uffici' ) );

		$radice = $this->pagina(
			'Amministrazione trasparente',
			0,
			'<a href="/organizzazione/Articolazione-degli-Uffici/">figlia</a>'
			. ' <a href="/' . rawurlencode( 'attivita-ΚΑΙ-procedimenti' ) . '/">accenti</a>'
			. ' <a href="/?p=' . $per_p . '&amp;x=1">per p</a>'
			. ' <a href="/?page_id=abc">non numero</a> <a href="/?page_id=0' . $genitore . '">zero davanti</a>'
		);

		$prima    = $wpdb->num_queries;
		$rapporto = $this->rapporto( $radice );
		$letture  = $wpdb->num_queries - $prima;

		$this->assertSame( array( $radice, $figlia, $accenti, $per_p ), array_column( $rapporto['pagine'], 'id' ), 'La figlia per il suo percorso intero, non l\'omonima di primo livello.' );
		$this->assertNull( $this->riga( $rapporto, $genitore ) );
		$this->assertNull( $this->riga( $rapporto, $omonima ) );

		// Riconoscere i collegamenti non chiede altro alla banca dati: con un collegamento in più le letture restano quelle.
		wp_update_post(
			array(
				'ID'           => $radice,
				'post_content' => get_post_field( 'post_content', $radice ) . ' <a href="/articolazione-degli-uffici/">omonima</a>',
			)
		);
		$prima = $wpdb->num_queries;
		$this->assertNotNull( $this->riga( $this->rapporto( $radice ), $omonima ) );
		$this->assertLessThanOrEqual( $letture, $wpdb->num_queries - $prima );

		// Sito in una sottocartella: il collegamento con il dominio di prima, senza la sottocartella, si riconosce lo stesso.
		$casa = (string) get_option( 'home' );
		update_option( 'home', $casa . '/sito' );

		try {
			$radice_bis = $this->pagina( 'Altro ingresso', 0, '<a href="https://vecchio.example/organizzazione/">a</a> <a href="' . home_url( '/bandi-di-concorso/' ) . '">b</a>' );
			$bis        = $this->rapporto( $radice_bis, array( 'vecchio.example' ) );
		} finally {
			update_option( 'home', $casa );
		}

		$this->assertSame( array( $radice_bis, $genitore, $figlia, $per_p ), array_column( $bis['pagine'], 'id' ) );
		$this->assertSame( 0, $this->richieste );
	}

	/**
	 * T-170. Un collegamento verso una pagina che sta già sotto la pagina d'ingresso non la anticipa e non chiude le sue figlie.
	 */
	public function test_t170_collegamento_verso_una_figlia() {
		$radice   = $this->pagina( 'Amministrazione trasparente' );
		$seconda  = $this->pagina( 'Cartella senza voce', $radice, '', array( 'menu_order' => 2 ) );
		$nipote   = $this->pagina( 'Bandi di concorso', $seconda );
		$prima    = $this->pagina( 'Altra cartella', $radice, '<a href="' . get_permalink( $seconda ) . '">vedi</a> <a href="' . get_permalink( $nipote ) . '">vedi</a>', array( 'menu_order' => 1 ) );
		$rapporto = $this->rapporto( $radice );

		$this->assertSame( array( $radice, $prima, $seconda, $nipote ), array_column( $rapporto['pagine'], 'id' ) );
		$this->assertSame( array( 'ingresso', 'sotto', 'sotto', 'sotto' ), array_column( $rapporto['pagine'], 'via' ) );
		$this->assertSame( 0, $rapporto['non_lette'] );
	}

	/**
	 * T-170. Con il sito tornato agli ultimi articoli, le pagine indicate prima come iniziale e degli articoli tornano pagine normali.
	 */
	public function test_t170_pagina_iniziale_non_piu_in_uso() {
		$iniziale = $this->pagina( 'Bandi di concorso' );
		$articoli = $this->pagina( 'Organizzazione' );
		$radice   = $this->pagina( 'Amministrazione trasparente', 0, '<a href="' . get_permalink( $iniziale ) . '">a</a> <a href="' . get_permalink( $articoli ) . '">b</a>' );

		update_option( 'page_on_front', $iniziale );
		update_option( 'page_for_posts', $articoli );
		update_option( 'show_on_front', 'posts' );

		$this->assertSame( array( $radice, $iniziale, $articoli ), array_column( $this->rapporto( $radice )['pagine'], 'id' ), 'Valori rimasti salvati ma non in uso: le pagine si seguono.' );

		update_option( 'show_on_front', 'page' );

		$this->assertSame( array( $radice ), array_column( $this->rapporto( $radice )['pagine'], 'id' ), 'In uso: non si seguono.' );
	}

	/**
	 * T-171. Gli altri indirizzi dello stesso sito: cosa si accetta, e cosa cambiano nel rapporto.
	 */
	public function test_t171_altri_indirizzi_del_sito() {
		$this->assertSame( array(), ImportazionePagine::domini( '' ) );
		$this->assertSame( array(), ImportazionePagine::domini( "  \n " ) );
		$this->assertSame(
			array( 'vecchio.example', 'copia.example:8080', 'terzo.example' ),
			ImportazionePagine::domini( "Vecchio.Example  www.vecchio.example,copia.example:8080;\nterzo.example" )
		);

		foreach ( array( 'https://vecchio.example', 'vecchio.example/percorso', '<b>x</b>.example', 'vecchio', 'vecchio.example:0', '-vecchio.example', 'a.example b.example c.example d.example e.example f.example', str_repeat( 'a', 2001 ) ) as $non_valido ) {
			$errore = ImportazionePagine::domini( $non_valido );
			$this->assertInstanceOf( \WP_Error::class, $errore, $non_valido );
			$this->assertSame( 'trasparenza_importazione_domini', $errore->get_error_code() );
		}

		$locale = (string) wp_parse_url( wp_upload_dir( null, false )['baseurl'], PHP_URL_PATH );
		$this->file( '2024/03/atto.pdf', '%PDF-1.4 atto' );

		$bandi  = $this->pagina( 'Bandi di concorso', 0, '<a href="https://www.vecchio.example' . $locale . '/2024/03/atto.pdf">atto</a>' );
		$radice = $this->pagina(
			'Amministrazione trasparente',
			0,
			'<a href="' . $this->altrove( 'vecchio.example', $bandi ) . '">Bandi</a> <a href="https://estraneo.example/">estraneo</a>'
		);

		// Senza: il collegamento porta fuori dal sito, e Bandi non si legge.
		$senza = $this->rapporto( $radice );
		$this->assertSame( array( $radice ), array_column( $senza['pagine'], 'id' ) );
		$this->assertSame( array( $this->altrove( 'vecchio.example', $bandi ), 'https://estraneo.example/' ), $senza['pagine'][0]['esterni'] );

		// Con: Bandi si legge, il suo file si trova nella cartella dei caricamenti, l'estraneo resta esterno.
		$con = $this->rapporto( $radice, array( 'vecchio.example' ) );
		$this->assertSame( array( $radice, $bandi ), array_column( $con['pagine'], 'id' ) );
		$this->assertSame( array( 'vecchio.example' ), $con['domini'] );
		$this->assertSame( array( 'https://estraneo.example/' ), $con['pagine'][0]['esterni'] );
		$this->assertSame( array( '2024/03/atto.pdf' ), array_column( $con['pagine'][1]['file'], 'percorso' ) );
		$this->assertSame( 'presente', $con['pagine'][1]['file'][0]['stato'] );
		$this->assertSame( array(), $con['pagine'][1]['esterni'] );

		// La schermata: il campo, il valore portato nei tre moduli, il rifiuto con il motivo.
		$this->pagina( 'Trasparenza', 0, '[' . PaginaPubblica::CODICE_BREVE . ']' );
		$portate = ImportazionePagine::porta( $radice, array( $bandi => 'bandi' ), PaginaPubblica::albero(), RegistroAccessi::oggi(), array( 'vecchio.example' ) );
		$this->assertSame( 'portata', $portate[0]['esito'] );

		$richiesta = array(
			SchermataImportazione::CAMPO_RADICE => (string) $radice,
			SchermataImportazione::CAMPO_DOMINI => 'vecchio.example',
			'_wpnonce'                          => wp_create_nonce( SchermataImportazione::AZIONE ),
		);
		$html      = SchermataImportazione::html( $richiesta );
		$this->assertStringContainsString( 'id="trasparenza-pa-domini" value="vecchio.example"', $html );
		$this->assertSame( 3, substr_count( $html, '<input type="hidden" name="altri_domini" value="vecchio.example">' ), 'Bozze, file e vecchi indirizzi rifanno il rapporto con gli stessi domini.' );
		$this->assertStringContainsString( 'Bandi di concorso</a> (collegata)', $html );

		$richiesta[ SchermataImportazione::CAMPO_DOMINI ] = '"><script>x</script>';
		$html = SchermataImportazione::html( $richiesta );
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringNotContainsString( 'trasparenza-pa-rapporto', $html );
		$this->assertStringContainsString( 'si scrivono come nomi di dominio', $html );

		$richiesta[ SchermataImportazione::CAMPO_DOMINI ] = array( 'vecchio.example' );
		$this->assertStringNotContainsString( 'trasparenza-pa-rapporto', SchermataImportazione::html( $richiesta ) );
		$this->assertSame( 0, $this->richieste );
	}

	/**
	 * T-172. Bozze e vecchi indirizzi rifanno il rapporto con le pagine collegate e gli altri indirizzi.
	 */
	public function test_t172_bozze_e_vecchi_indirizzi_delle_pagine_collegate() {
		$sezione = $this->pagina( 'Trasparenza', 0, '[' . PaginaPubblica::CODICE_BREVE . ']' );
		$bandi   = $this->pagina( 'Bandi di concorso', 0, 'Testo' );
		$radice  = $this->pagina( 'Amministrazione trasparente', 0, '<a href="' . $this->altrove( 'vecchio.example', $bandi ) . '">Bandi</a>' );

		$bozze = array(
			'_wpnonce'                          => wp_create_nonce( SchermataImportazione::AZIONE_BOZZE ),
			SchermataImportazione::CAMPO_RADICE => (string) $radice,
			SchermataImportazione::CAMPO_VOCI   => array( $bandi => 'bandi' ),
		);

		// Senza gli altri indirizzi la pagina non è del rapporto.
		$esito = SchermataImportazione::salva( $bozze );
		$this->assertSame( 'scartata', $esito['righe'][0]['esito'] );

		// Un valore non valido ferma tutto.
		$esito = SchermataImportazione::salva( array_merge( $bozze, array( SchermataImportazione::CAMPO_DOMINI => 'https://vecchio.example' ) ) );
		$this->assertSame( 'domini', $esito['codice'] );
		$this->assertSame( array(), $esito['righe'] );

		$esito = SchermataImportazione::salva( array_merge( $bozze, array( SchermataImportazione::CAMPO_DOMINI => 'vecchio.example' ) ) );
		$this->assertSame( 'portata', $esito['righe'][0]['esito'] );
		$contenuto = (int) $esito['righe'][0]['contenuto'];

		$indirizzi = array(
			'_wpnonce'                                   => wp_create_nonce( SchermataImportazione::AZIONE_INDIRIZZI ),
			SchermataImportazione::CAMPO_RADICE          => (string) $radice,
			SchermataImportazione::CAMPO_SEZIONE         => (string) $sezione,
			SchermataImportazione::CAMPO_REGISTRA        => array( (string) $bandi ),
			SchermataImportazione::CAMPO_TOGLI_INDIRIZZO => array(),
		);

		$this->assertSame( 'scartato', SchermataImportazione::salva_indirizzi( $indirizzi )['righe'][0]['esito'] );
		$this->assertSame( 'domini', SchermataImportazione::salva_indirizzi( array_merge( $indirizzi, array( SchermataImportazione::CAMPO_DOMINI => 'vecchio' ) ) )['codice'] );

		$esito = SchermataImportazione::salva_indirizzi( array_merge( $indirizzi, array( SchermataImportazione::CAMPO_DOMINI => 'vecchio.example' ) ) );
		$this->assertSame( 'registrato', $esito['righe'][0]['esito'] );
		$this->assertSame( 'bandi-di-concorso', $esito['righe'][0]['indirizzo'], 'L\'indirizzo vero della pagina di primo livello.' );
		$this->assertSame( $contenuto, $esito['righe'][0]['contenuto'] );

		// Dopo ogni modulo si torna al rapporto con gli stessi altri indirizzi; uno non valido non si porta.
		$ritorno = SchermataImportazione::ritorno( array_merge( $indirizzi, array( SchermataImportazione::CAMPO_DOMINI => 'www.vecchio.example  copia.example' ) ) );
		$this->assertSame( 'vecchio.example copia.example', $this->parametro( $ritorno, SchermataImportazione::CAMPO_DOMINI ) );
		$this->assertSame( (string) $radice, $this->parametro( SchermataImportazione::ritorno( $indirizzi ), SchermataImportazione::CAMPO_RADICE ) );
		$this->assertNull( $this->parametro( SchermataImportazione::ritorno( $indirizzi ), SchermataImportazione::CAMPO_DOMINI ) );
		$this->assertNull( $this->parametro( SchermataImportazione::ritorno( array_merge( $indirizzi, array( SchermataImportazione::CAMPO_DOMINI => '"><x' ) ) ), SchermataImportazione::CAMPO_DOMINI ) );
		$this->assertSame( 0, $this->richieste );
	}

	/**
	 * Un parametro di un indirizzo, o nulla.
	 *
	 * @param string $indirizzo Indirizzo.
	 * @param string $nome      Parametro.
	 * @return string|null
	 */
	private function parametro( string $indirizzo, string $nome ): ?string {
		parse_str( (string) wp_parse_url( $indirizzo, PHP_URL_QUERY ), $parametri );

		return isset( $parametri[ $nome ] ) ? (string) $parametri[ $nome ] : null;
	}
}
