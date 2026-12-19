<?php
/**
 * Prove dei modelli CSV dell'Autorita e delle loro corrispondenze.
 *
 * Righe di collaudo T-196.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\CatalogoSchemi;
use TrasparenzaPa\ModelliCsv;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_CATALOGO_SCHEMI;
use const TrasparenzaPa\FILE_CORRISPONDENZE_CSV;

/**
 * I modelli entrano come dati, si controllano al caricamento e si spengono uno alla volta.
 */
class ModelliCsvTest extends WP_UnitTestCase {

	/**
	 * Cartelle copiate, da togliere a fine prova.
	 *
	 * @var array<int, string>
	 */
	private $cartelle = array();

	/**
	 * I modelli distribuiti.
	 */
	const MODELLI = array( 'art.4-bis', 'art.31-oiv', 'art.31-or', 'art.31-cc', 'art.13-org', 'art.13-rif' );

	/**
	 * Toglie le copie e torna al file distribuito.
	 */
	public function tear_down(): void {
		foreach ( $this->cartelle as $cartella ) {
			array_map( 'unlink', (array) glob( $cartella . '/*' ) );
			rmdir( $cartella );
		}

		ModelliCsv::azzera();

		parent::tear_down();
	}

	/**
	 * Un esempio ufficiale dell'Autorita, decodificato in oggetti.
	 *
	 * @param string $nome Prefisso del file.
	 * @return object
	 */
	private static function esempio( string $nome ): object {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/' . $nome . '-YYYYMMDD-YYYYMMDD.v1.0.json' );

		return json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, false );
	}

	/**
	 * Una copia della cartella dei modelli, con le corrispondenze cambiate da una funzione.
	 *
	 * @param callable $cambia Riceve le corrispondenze decodificate e la cartella, e le restituisce.
	 * @return string Percorso del file delle corrispondenze copiato.
	 */
	private function copia( callable $cambia ): string {
		$cartella = get_temp_dir() . 'trasparenza-csv-' . wp_generate_password( 8, false );

		mkdir( $cartella );
		$this->cartelle[] = $cartella;

		foreach ( (array) glob( dirname( FILE_CORRISPONDENZE_CSV ) . '/*' ) as $file ) {
			copy( (string) $file, $cartella . '/' . basename( (string) $file ) );
		}

		$dati = json_decode( (string) file_get_contents( $cartella . '/corrispondenze.json' ), true );
		$dati = $cambia( $dati, $cartella );

		file_put_contents( $cartella . '/corrispondenze.json', (string) wp_json_encode( $dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

		return $cartella . '/corrispondenze.json';
	}

	/**
	 * La posizione di un modello nel file delle corrispondenze.
	 *
	 * @param array<string, mixed> $dati Corrispondenze.
	 * @param string               $id   Modello.
	 * @return int
	 */
	private static function posizione( array $dati, string $id ): int {
		return (int) array_search( $id, array_column( $dati['modelli'], 'modello' ), true );
	}

	/**
	 * T-196: i modelli distribuiti si caricano tutti, con la fonte e l'impronta giuste.
	 */
	public function test_t196_modelli_distribuiti(): void {
		$modelli = ModelliCsv::carica( FILE_CORRISPONDENZE_CSV );
		$dati    = json_decode( (string) file_get_contents( FILE_CORRISPONDENZE_CSV ), true );

		$this->assertNull( $modelli->guasto() );
		$this->assertSame( array(), $modelli->difetti() );
		$this->assertSame( self::MODELLI, $modelli->identificativi() );

		foreach ( $dati['modelli'] as $voce ) {
			$grezzo = (string) file_get_contents( dirname( FILE_CORRISPONDENZE_CSV ) . '/' . $voce['file'] );

			$this->assertSame( $voce['fonte']['sha256'], hash( 'sha256', $grezzo ), 'Il modello e quello scaricato, byte per byte.' );
			$this->assertStringStartsWith( 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/csv/', $voce['fonte']['indirizzo'] );
			$this->assertStringEndsWith( '/' . $voce['file'], $voce['fonte']['indirizzo'] );
			$this->assertMatchesRegularExpression( '/\A\d{4}-\d{2}-\d{2}\z/', $voce['fonte']['consultato_il'] );
			$this->assertSame( ModelliCsv::impronta( $grezzo ), $voce['impronta'] );
		}

		$this->assertSame( array( 'art.31-oiv', 'art.31-or', 'art.31-cc' ), $modelli->modelli( 'art_31', '1.0' ) );
		$this->assertSame( array( 'art.4-bis' ), $modelli->modelli( 'art_4_bis', '1.0' ) );
		$this->assertSame( array(), $modelli->modelli( 'art_31', '2.0' ), 'Una versione nuova dello schema non usa la corrispondenza della vecchia.' );
	}

	/**
	 * T-196: applicata all'esempio ufficiale, ogni corrispondenza da l'intestazione del modello.
	 */
	public function test_t196_esempi_ufficiali(): void {
		$modelli = ModelliCsv::carica( FILE_CORRISPONDENZE_CSV );
		$attesi  = array(
			'art.4-bis'  => array( 'art.4-bis', array( '2026;4;uscite correnti;Contributi in conto esercizio;1.255,75;Persona fisica', '2026;2;uscite in conto capitale;Investimenti in beni materiali;355,55;Persona fisica' ) ),
			'art.31-cc'  => array( 'art.31-cc', array( '10/04/2026;Organizzazione;http://www.example.org/trasparenza/cdc/RilieviOrg.pdf', '10/05/2026;Entrambe;http://www.example.org/trasparenza/cdc/RilieviGen.pdf' ) ),
			'art.31-oiv' => array( 'art.31-oiv', null ),
			'art.31-or'  => array( 'art.31-or', null ),
			'art.13-org' => array( 'art.13-pa', array( 'https://mysite/organizzazione.jpg' ) ),
			'art.13-rif' => array( 'art.13-oc', array( '06 123456;email@email.it;' ) ),
		);

		foreach ( $attesi as $id => list( $esempio, $righe ) ) {
			$modello = $modelli->modello( $id );
			$testo   = $modelli->testo( $id, self::esempio( $esempio ) );
			$grezzo  = (string) file_get_contents( dirname( FILE_CORRISPONDENZE_CSV ) . '/' . $modello['file'] );

			$this->assertIsString( $testo, $id );
			$this->assertStringStartsWith( "\xEF\xBB\xBF", $testo, 'UTF-8 con il segno iniziale.' );

			$linee = explode( "\r\n", substr( $testo, 3 ) );

			$this->assertSame( explode( "\n", ModelliCsv::normalizza( $grezzo ) )[0], $linee[0], "Intestazione del modello {$id}." );
			$this->assertSame( '', end( $linee ), 'Ogni riga finisce con CRLF.' );

			if ( null !== $righe ) {
				$this->assertSame( $righe, array_slice( $linee, 1, -1 ), $id );
			}
		}

		// Gli atti dell'organismo di valutazione e di revisione, con le etichette del modello.
		$oiv = $modelli->righe( 'art.31-oiv', self::esempio( 'art.31-oiv' ) );

		$this->assertSame(
			array(
				array( 'Documento di validazione della Relazione sulla Performance', '25/04/2026', 'http://www.example.org/trasparenza/oiv/RelazionePerf.pdf' ),
				array( 'Relazione sul funzionamento complessivo del Sistema di valutazione, trasparenza e integrità dei controlli interni', '10/05/2026', 'http://www.example.org/trasparenza/oiv/RelazioneVal.pdf' ),
			),
			$oiv
		);
		$this->assertCount( 2, $modelli->righe( 'art.31-or', self::esempio( 'art.31-or' ) ) );

		// Un dato senza la parte di un modello non ha righe: quel file non si offre.
		$this->assertNull( $modelli->testo( 'art.31-oiv', self::esempio( 'art.31-cc' ) ) );
		$this->assertNull( $modelli->testo( 'art.13-rif', self::esempio( 'art.13-pa' ) ) );
		$this->assertNull( $modelli->testo( 'art.13-org', self::esempio( 'art.13-se' ) ) );
	}

	/**
	 * T-196: gli altri atti dell'organismo di valutazione non hanno un'etichetta dell'Autorita, e il CSV non si offre.
	 */
	public function test_t196_parte_senza_etichetta(): void {
		$dato = self::esempio( 'art.31-oiv' );

		$dato->attiOrganiDiValutazione->altriAttiOrganismoAnalogo = (object) array(  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome del campo dello schema.
			'dataPubblicazione' => '01/06/2026',
			'documento'         => 'http://www.example.org/altro.pdf',
		);

		$esito = ModelliCsv::carica( FILE_CORRISPONDENZE_CSV )->testo( 'art.31-oiv', $dato );

		$this->assertWPError( $esito );
		$this->assertSame( 'trasparenza_csv_non_convertibile', $esito->get_error_code() );
	}

	/**
	 * T-196: la stessa tabella in un'altra codifica o con altri a capo ha la stessa impronta; un carattere cambiato no.
	 */
	public function test_t196_impronta_normalizzata(): void {
		$grezzo = (string) file_get_contents( dirname( FILE_CORRISPONDENZE_CSV ) . '/art.31-oiv-YYYYMMDD-YYYYMMDD.v1.0.csv' );
		$utf8   = ModelliCsv::normalizza( $grezzo );

		$this->assertFalse( (bool) preg_match( '//u', $grezzo ), 'Il modello dell\'Autorita e in Latin-1.' );
		$this->assertStringContainsString( 'integrità', $utf8, 'Letto come Latin-1, la lettera accentata torna.' );

		$prima = ModelliCsv::impronta( $grezzo );

		$this->assertSame( $prima, ModelliCsv::impronta( $utf8 ), 'In UTF-8.' );
		$this->assertSame( $prima, ModelliCsv::impronta( "\xEF\xBB\xBF" . $utf8 ), 'Con il segno iniziale.' );
		$this->assertSame( $prima, ModelliCsv::impronta( str_replace( "\n", "\r\n", $grezzo ) ), 'Con gli a capo CRLF.' );
		$this->assertNotSame( $prima, ModelliCsv::impronta( str_replace( 'Performance', 'performance', $grezzo ) ) );
	}

	/**
	 * T-196: un difetto della corrispondenza spegne solo quel modello.
	 */
	public function test_t196_difetti_spengono_solo_quel_modello(): void {
		$casi = array(
			'colonne diverse'     => array(
				'art.31-cc',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['colonne'][1]['nome'] = 'OGGETTO_DEL_RILIEVO';
					return $dati;
				},
			),
			'colonna in meno'     => array(
				'art.31-cc',
				static function ( array $dati ): array {
					array_pop( $dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['colonne'] );
					return $dati;
				},
			),
			'tipo sconosciuto'    => array(
				'art.4-bis',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.4-bis' ) ]['colonne'][4]['tipo'] = 'valuta';
					return $dati;
				},
			),
			'campo scritto male'  => array(
				'art.4-bis',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.4-bis' ) ]['colonne'][0]['campo'] = 'anno';
					return $dati;
				},
			),
			'impronta sbagliata'  => array(
				'art.13-org',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.13-org' ) ]['impronta'] = str_repeat( '0', 64 );
					return $dati;
				},
			),
			'modello cambiato'    => array(
				'art.13-rif',
				static function ( array $dati, string $cartella ): array {
					$file = $cartella . '/' . $dati['modelli'][ self::posizione( $dati, 'art.13-rif' ) ]['file'];
					file_put_contents( $file, str_replace( 'RECAPITO_TELEFONICO', 'TELEFONO', (string) file_get_contents( $file ) ) );
					return $dati;
				},
			),
			'modello mancante'    => array(
				'art.13-rif',
				static function ( array $dati, string $cartella ): array {
					unlink( $cartella . '/' . $dati['modelli'][ self::posizione( $dati, 'art.13-rif' ) ]['file'] );
					return $dati;
				},
			),
			'file fuori cartella' => array(
				'art.13-rif',
				static function ( array $dati ): array {
					// Lo stesso file, scritto con un percorso: solo nomi nella cartella delle corrispondenze.
					$dati['modelli'][ self::posizione( $dati, 'art.13-rif' ) ]['file'] = './' . $dati['modelli'][ self::posizione( $dati, 'art.13-rif' ) ]['file'];
					return $dati;
				},
			),
			'elenco e oggetti'    => array(
				'art.31-cc',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['righe']['oggetti'] = array( array( 'percorso' => array( 'x' ) ) );
					return $dati;
				},
			),
			'etichetta su elenco' => array(
				'art.31-cc',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['colonne'][1] = array(
						'nome' => 'OGGETTO',
						'tipo' => 'etichetta',
					);
					return $dati;
				},
			),
			'chiave mancante'     => array(
				'art.31-or',
				static function ( array $dati ): array {
					unset( $dati['modelli'][ self::posizione( $dati, 'art.31-or' ) ]['obbligo'] );
					return $dati;
				},
			),
		);

		foreach ( $casi as $caso => list( $spento, $cambia ) ) {
			$modelli = ModelliCsv::carica( $this->copia( $cambia ) );

			$this->assertNull( $modelli->guasto(), $caso );
			$this->assertSame( array( $spento ), array_keys( $modelli->difetti() ), $caso );
			$this->assertSame( 'trasparenza_csv_difetto', $modelli->difetti()[ $spento ]->get_error_code(), $caso );
			$this->assertSame( array_values( array_diff( self::MODELLI, array( $spento ) ) ), $modelli->identificativi(), $caso );
		}

		// Lo stesso modello due volte: si spengono tutti e due.
		$modelli = ModelliCsv::carica(
			$this->copia(
				static function ( array $dati ): array {
					$dati['modelli'][] = $dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ];
					return $dati;
				}
			)
		);

		$this->assertNull( $modelli->modello( 'art.31-cc' ) );
		$this->assertCount( 5, $modelli->identificativi() );
	}

	/**
	 * T-196: ogni nome della corrispondenza esiste nello schema della versione; un nome inventato spegne solo quel modello.
	 */
	public function test_t196_nomi_contro_lo_schema(): void {
		$catalogo = CatalogoSchemi::carica( FILE_CATALOGO_SCHEMI );

		$this->assertNotWPError( $catalogo );

		$modelli = ModelliCsv::carica( FILE_CORRISPONDENZE_CSV )->confronta( $catalogo );

		$this->assertSame( array(), $modelli->difetti(), 'I nomi distribuiti esistono tutti.' );
		$this->assertSame( self::MODELLI, $modelli->identificativi() );

		$casi = array(
			'campo inventato'            => array(
				'art.4-bis',
				'colonna BENEFICIARIO',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.4-bis' ) ]['colonne'][5]['campo'] = array( 'beneficiarioInesistente' );
					return $dati;
				},
			),
			'elenco inventato'           => array(
				'art.31-cc',
				'elenco che dà le righe',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['righe']['elenco'] = array( 'attiOrganiDiControllo', 'rilieviInventati' );
					return $dati;
				},
			),
			'elenco che non e un elenco' => array(
				'art.31-cc',
				'elenco che dà le righe',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-cc' ) ]['righe']['elenco'] = array( 'attiOrganiDiControllo' );
					return $dati;
				},
			),
			'parte inventata'            => array(
				'art.31-or',
				'parte attiOrganiDiRevisione.relazioneInventata',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.31-or' ) ]['righe']['oggetti'][1]['percorso'][1] = 'relazioneInventata';
					return $dati;
				},
			),
			'campo nel gruppo'           => array(
				'art.13-rif',
				'colonna POSTA_ELETTRONICA_CERTIFICATA',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.13-rif' ) ]['colonne'][2]['campo'] = array( 'postaCertificata' );
					return $dati;
				},
			),
			'versione assente'           => array(
				'art.13-org',
				'con questo numero',
				static function ( array $dati ): array {
					$dati['modelli'][ self::posizione( $dati, 'art.13-org' ) ]['versione'] = '9.9';
					return $dati;
				},
			),
		);

		foreach ( $casi as $caso => list( $spento, $motivo, $cambia ) ) {
			$modelli = ModelliCsv::carica( $this->copia( $cambia ) );

			$this->assertNotNull( $modelli->modello( $spento ), "Al solo caricamento {$caso} non si vede." );

			$modelli->confronta( $catalogo );

			$this->assertSame( array( $spento ), array_keys( $modelli->difetti() ), $caso );
			$this->assertStringContainsString( $motivo, $modelli->difetti()[ $spento ]->get_error_message(), $caso );
			$this->assertSame( array_values( array_diff( self::MODELLI, array( $spento ) ) ), $modelli->identificativi(), $caso );
		}

		// Il file in uso passa dal confronto.
		ModelliCsv::fissa_file( $this->copia( $casi['campo inventato'][2] ) );
		$this->assertNull( ModelliCsv::caricati()->modello( 'art.4-bis' ) );
		$this->assertNotNull( ModelliCsv::caricati()->modello( 'art.31-cc' ) );
	}

	/**
	 * T-196: un file delle corrispondenze che non si legge spegne tutti i CSV, e lo dice.
	 */
	public function test_t196_file_illeggibile(): void {
		$casi = array(
			'non JSON'      => 'non e json',
			'altro formato' => '{"formato":2,"modelli":[]}',
			'senza modelli' => '{"formato":1}',
		);

		foreach ( $casi as $caso => $testo ) {
			$file = $this->copia(
				static function ( array $dati ): array {
					return $dati;
				}
			);

			file_put_contents( $file, $testo );

			$modelli = ModelliCsv::carica( $file );

			$this->assertWPError( $modelli->guasto(), $caso );
			$this->assertSame( array(), $modelli->identificativi(), $caso );
		}

		$this->assertWPError( ModelliCsv::carica( '/non/esiste.json' )->guasto() );
	}

	/**
	 * T-196: un campo preso dentro un elenco diverso da quello delle righe spegne il CSV di quel dato.
	 */
	public function test_t196_campo_in_un_elenco_fratello(): void {
		$file = $this->copia(
			static function ( array $dati, string $cartella ): array {
				$testo = "DENOMINAZIONE_ORGANO;DENOMINAZIONE_UFFICIO\n";

				file_put_contents( $cartella . '/prova.csv', $testo );

				$dati['modelli'][] = array(
					'modello'  => 'art.13-prova',
					'obbligo'  => 'art_13',
					'versione' => '1.0',
					'nome'     => 'Prova',
					'file'     => 'prova.csv',
					'impronta' => ModelliCsv::impronta( $testo ),
					'righe'    => array( 'elenco' => array( 'orgPubblicheAmministrazioni', 'organi' ) ),
					'colonne'  => array(
						array(
							'nome'  => 'DENOMINAZIONE_ORGANO',
							'campo' => array( 'denominazione' ),
							'tipo'  => 'testo',
						),
						array(
							'nome'  => 'DENOMINAZIONE_UFFICIO',
							'campo' => array( 'uffici', 'denominazione' ),
							'tipo'  => 'testo',
						),
					),
				);

				return $dati;
			}
		);

		$modelli = ModelliCsv::carica( $file );

		$this->assertNotNull( $modelli->modello( 'art.13-prova' ), 'La corrispondenza e scritta bene.' );

		$esito = $modelli->righe( 'art.13-prova', self::esempio( 'art.13-pa' ) );

		$this->assertWPError( $esito, 'Ma il campo passa dentro gli uffici, un elenco diverso da quello degli organi.' );
		$this->assertSame( 'trasparenza_csv_non_convertibile', $esito->get_error_code() );
	}

	/**
	 * T-197: le celle, con il separatore, le virgolette, gli a capo e le formule.
	 */
	public function test_t197_celle(): void {
		$this->assertSame( 'semplice', ModelliCsv::cella( 'semplice', 'testo' ) );
		$this->assertSame( '"a;b"', ModelliCsv::cella( 'a;b', 'testo' ) );
		$this->assertSame( '"dice ""sì"""', ModelliCsv::cella( 'dice "sì"', 'testo' ) );
		$this->assertSame( "\"riga\nsotto\"", ModelliCsv::cella( "riga\nsotto", 'testo' ) );
		$this->assertSame( 'città', ModelliCsv::cella( 'città', 'testo' ) );

		foreach ( array( '=1+1', '@A1', '+1', '-x', "\tA", "\rA" ) as $formula ) {
			$this->assertStringStartsWith( "'", ltrim( ModelliCsv::cella( $formula, 'testo' ), '"' ), wp_json_encode( $formula ) );
		}

		$this->assertSame( "'=1+1", ModelliCsv::cella( '=1+1', 'etichetta' ) );
		$this->assertSame( '-5,00', ModelliCsv::cella( '-5,00', 'euro' ), 'Un importo negativo resta un numero.' );
		$this->assertSame( '-5', ModelliCsv::cella( '-5', 'intero' ) );
		$this->assertSame( "\"'=a;b\"", ModelliCsv::cella( '=a;b', 'testo' ) );
	}

	/**
	 * T-197: un valore che non ha la forma del modello spegne il CSV di quel dato, non lascia una cella vuota.
	 */
	public function test_t197_valori_non_convertibili(): void {
		$modelli = ModelliCsv::carica( FILE_CORRISPONDENZE_CSV );
		$casi    = array(
			'anno scritto come testo' => array( 'anno', '2026' ),
			'importo col punto'       => array( 'importo', '1255.75' ),
			'importo numero'          => array( 'importo', 1255.75 ),
			'tipologia come elenco'   => array( 'tipologia', array( 'a' ) ),
		);

		foreach ( $casi as $caso => list( $campo, $valore ) ) {
			$dato = self::esempio( 'art.4-bis' );

			$dato->datiSuiPagamenti[1]->$campo = $valore;  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome del campo dello schema.

			$esito = $modelli->testo( 'art.4-bis', $dato );

			$this->assertWPError( $esito, $caso );
			$this->assertSame( 'trasparenza_csv_non_convertibile', $esito->get_error_code(), $caso );
		}

		$dato = self::esempio( 'art.31-cc' );

		$dato->attiOrganiDiControllo->rilieviCorteDeiConti[0]->dataPubblicazione = '2026-04-10';  // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome del campo dello schema.
		$this->assertWPError( $modelli->testo( 'art.31-cc', $dato ), 'Data in un\'altra forma.' );

		// Un campo facoltativo che manca da una cella vuota.
		$dato = self::esempio( 'art.13-oc' );

		$this->assertSame( array( array( '06 123456', 'email@email.it', '' ) ), $modelli->righe( 'art.13-rif', $dato ) );
	}
}
