<?php
/**
 * Prove delle versioni riconosciute dalla data e dall'impronta del contenuto: riga T-37.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\CatalogoSchemi;
use TrasparenzaPa\MotoreSchemi;
use WP_UnitTestCase;

/**
 * Due "1.0" dello stesso obbligo, con la stessa data, lo stesso identificativo e regole diverse.
 *
 * La 1.0 ripubblicata cambia una regola nel suo file (la quantita ammette
 * valori negativi fino a -10 e non oltre 10) e una nel file comune, anch'esso
 * ripubblicato con lo stesso identificativo (il titolo non oltre 5 caratteri).
 */
class VersioniPerDataTest extends WP_UnitTestCase {

	use SchemiFinti;

	/**
	 * Codice della prima pubblicazione.
	 *
	 * @var string
	 */
	private static $prima = '2019-12-01#41cfd5c0f6ec02bb';

	/**
	 * Codice della ripubblicazione.
	 *
	 * @var string
	 */
	private static $ripubblicata = '2019-12-01#97aa0934a7f1d87c';

	/**
	 * Motore sul catalogo con la versione ripubblicata.
	 *
	 * @var MotoreSchemi
	 */
	private $motore;

	/**
	 * Motore pronto.
	 */
	public function set_up(): void {
		parent::set_up();

		$catalogo = CatalogoSchemi::carica( __DIR__ . '/dati/schemi/catalogo-ripubblicato.json' );

		$this->assertInstanceOf( CatalogoSchemi::class, $catalogo, 'Le due 1.0 devono poter stare nello stesso catalogo.' );

		$this->motore = new MotoreSchemi( $catalogo );
	}

	/**
	 * I percorsi e le regole dei difetti di un esito.
	 *
	 * @param true|\WP_Error $esito Esito della validazione.
	 * @return array<int, string>
	 */
	private static function difetti( $esito ): array {
		if ( ! is_wp_error( $esito ) ) {
			return array();
		}

		return array_map(
			static function ( array $d ): string {
				return $d['percorso'] . ' ' . $d['regola'];
			},
			(array) $esito->get_error_data()
		);
	}

	/**
	 * T-37: la versione si riconosce da data e impronta, e si sceglie per data di entrata in vigore.
	 */
	public function test_t37_codice_con_data_e_impronta(): void {
		$versioni = $this->motore->catalogo()->versioni( 'finto' );

		$this->assertSame( array( self::$prima, self::$ripubblicata ), array_column( $versioni, 'codice' ) );
		$this->assertSame( array( '1.0', '1.0' ), array_column( $versioni, 'versione' ), 'Stesso numero.' );
		$this->assertSame( array( '2019-12-01', '2019-12-01' ), array_column( $versioni, 'approvato_il' ), 'Stessa data di approvazione.' );
		$this->assertSame( self::$ripubblicata, $this->motore->versione_in_vigore( 'finto' ) );
		$this->assertSame( self::$prima, $this->motore->versione_in_vigore( 'finto', '2025-01-01' ) );

		foreach ( array( '1.0', '1.0@2019-12-01' ) as $codice ) {
			$esito = $this->motore->valida( 'finto', $codice, '{"zafferanoTitolo":"x","zafferanoQuantita":1}' );

			$this->assertWPError( $esito );
			$this->assertSame( 'trasparenza_schema_sconosciuto', $esito->get_error_code(), "Il codice {$codice} non basta a dire quale versione." );
		}

		$this->assertTrue( $this->motore->catalogo()->da_chiarire( 'finto', '1.0@2019-12-01' ), 'Il codice di prima indica due versioni: e da chiarire.' );
		$this->assertFalse( $this->motore->catalogo()->da_chiarire( 'finto', self::$prima ) );
	}

	/**
	 * T-37: i numeri con la virgola hanno la stessa impronta con qualunque precisione impostata nel PHP.
	 */
	public function test_t37_impronta_dei_decimali_non_dipende_dalla_precisione(): void {
		$testo      = '{"minimum":0.1,"maximum":1.5,"multipleOf":0.01}';
		$precisione = ini_get( 'serialize_precision' );

		ini_set( 'serialize_precision', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- la prova confronta due impostazioni.
		$breve = CatalogoSchemi::impronta_contenuto( $testo );

		ini_set( 'serialize_precision', '17' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- la prova confronta due impostazioni.
		$lunga = CatalogoSchemi::impronta_contenuto( $testo );
		$dopo  = ini_get( 'serialize_precision' );

		ini_set( 'serialize_precision', (string) $precisione ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- rimette l'impostazione di partenza.

		$this->assertSame( $breve, $lunga, 'Con la precisione a 17, 0.1 diventerebbe 0.10000000000000001 e cambierebbe l\'impronta.' );
		$this->assertSame( '17', $dopo, 'Il calcolo rimette la precisione che ha trovato.' );
	}

	/**
	 * T-37: gli a capo, il segno BOM, gli spazi e l'ordine delle chiavi non cambiano l'impronta; un valore si.
	 */
	public function test_t37_impronta_del_contenuto(): void {
		$file  = (string) file_get_contents( __DIR__ . '/dati/schemi/finto-v1.0.schema.json' );
		$prima = CatalogoSchemi::impronta_contenuto( $file );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $prima );
		$this->assertStringNotContainsString( "\r", $file, 'Il file di partenza ha gli a capo semplici.' );
		$this->assertSame( $prima, CatalogoSchemi::impronta_contenuto( str_replace( "\n", "\r\n", $file ) ), 'A capo CRLF.' );
		$this->assertSame( $prima, CatalogoSchemi::impronta_contenuto( "\xEF\xBB\xBF" . $file ), 'Segno BOM.' );

		$dato     = json_decode( $file, true );
		$rovescio = array_reverse( $dato, true );

		$this->assertNotSame( array_keys( $dato ), array_keys( $rovescio ) );
		$this->assertSame( $prima, CatalogoSchemi::impronta_contenuto( (string) wp_json_encode( $rovescio, JSON_PRETTY_PRINT ) ), 'Chiavi in un altro ordine e spazi diversi.' );
		$this->assertSame( $prima, CatalogoSchemi::impronta_contenuto( (string) wp_json_encode( $dato, JSON_UNESCAPED_SLASHES ) ), 'Barre non protette.' );

		$dato['type'] = 'array';

		$this->assertNotSame( $prima, CatalogoSchemi::impronta_contenuto( (string) wp_json_encode( $dato ) ), 'Un valore cambiato cambia l\'impronta.' );
		$this->assertNull( CatalogoSchemi::impronta_contenuto( '{ non e json' ) );

		// La stessa versione, con i file in CRLF e con il segno BOM, ha lo stesso codice.
		$cartella = $this->copia_schemi();

		foreach ( array( 'finto-v1.0.schema.json', 'comuni-finto-v1.0.schema.json' ) as $nome ) {
			$testo = (string) file_get_contents( $cartella . '/' . $nome );
			$testo = str_starts_with( $testo, "\xEF\xBB\xBF" ) ? $testo : "\xEF\xBB\xBF" . $testo;

			file_put_contents( $cartella . '/' . $nome, str_replace( "\n", "\r\n", $testo ) );
		}

		copy( __DIR__ . '/dati/schemi/catalogo-ripubblicato.json', $cartella . '/catalogo-ripubblicato.json' );

		$convertito = CatalogoSchemi::carica( $cartella . '/catalogo-ripubblicato.json' );

		$this->assertInstanceOf( CatalogoSchemi::class, $convertito );
		$this->assertSame( array(), $convertito->sospesi() );
		$this->assertSame( array( self::$prima, self::$ripubblicata ), array_column( $convertito->versioni( 'finto' ), 'codice' ) );
	}

	/**
	 * T-37: ogni versione si controlla solo con i suoi file.
	 */
	public function test_t37_ogni_versione_con_i_suoi_file(): void {
		// Valido per la prima, non per la ripubblicata: regola del file comune e regola del file dello schema.
		$vecchio = '{"zafferanoTitolo":"Titolo lungo","zafferanoQuantita":50}';

		$this->assertTrue( $this->motore->valida( 'finto', self::$prima, $vecchio ) );

		$difetti = self::difetti( $this->motore->valida( 'finto', self::$ripubblicata, $vecchio ) );

		$this->assertContains( '/zafferanoTitolo maxLength', $difetti, 'La ripubblicata deve usare il suo file comune.' );
		$this->assertContains( '/zafferanoQuantita maximum', $difetti, 'La ripubblicata deve usare il suo file.' );

		// E viceversa.
		$nuovo = '{"zafferanoTitolo":"Corto","zafferanoQuantita":-3}';

		$this->assertTrue( $this->motore->valida( 'finto', self::$ripubblicata, $nuovo ) );
		$this->assertContains( '/zafferanoQuantita minimum', self::difetti( $this->motore->valida( 'finto', self::$prima, $nuovo ) ) );

		// Il risultato non dipende dall'ordine in cui le versioni si usano.
		$this->assertTrue( $this->motore->valida( 'finto', self::$prima, $vecchio ) );
	}

	/**
	 * T-37: due versioni con lo stesso numero e la stessa data si dicono a parole con la data del testo.
	 */
	public function test_t37_versione_a_parole(): void {
		update_option( 'date_format', 'd/m/Y' );

		$this->assertSame( 'versione 1.0 del 01/12/2019, testo del 17/09/2026', $this->motore->descrivi( 'finto', self::$ripubblicata ), 'La data in cui la Guida mostra il testo aggiornato.' );
		$this->assertSame( 'versione 1.0 del 01/12/2019, testo preso il 27/10/2026', $this->motore->descrivi( 'finto', self::$prima ), 'Senza quella data, il giorno in cui il file e stato preso.' );
		$this->assertNull( $this->motore->descrivi( 'finto', '1.0' ) );
		$this->assertNull( $this->motore->descrivi( 'finto', '1.0@2019-12-01' ), 'Il codice di prima che indica due versioni non si dice a parole.' );

		// Senza gemelle la frase resta quella di sempre, anche con il codice di prima.
		$solo = new MotoreSchemi( CatalogoSchemi::carica( $this->catalogo_finto() ) );

		$this->assertSame( 'versione 1.0 del 01/12/2019', $solo->descrivi( 'finto', '1.0@2019-12-01' ) );
		$this->assertSame( 'versione 1.0 del 01/12/2019', $solo->descrivi( 'finto', self::$prima ) );

		// Stesso numero ma date diverse: la data di approvazione basta a distinguerle.
		$date = new MotoreSchemi(
			$this->guasta(
				static function ( array $c ): array {
					$c['schemi'][0]['versione'] = '1.0';
					return $c;
				}
			)
		);

		$this->assertSame( 'versione 1.0 del 01/12/2098', $date->descrivi( 'finto', '2098-12-01#01dc08e9c6154b63' ) );
		$this->assertSame( 'versione 1.0 del 01/12/2019', $date->descrivi( 'finto', self::$prima ) );
	}

	/**
	 * T-37: senza l'elenco dei file comuni, i due file comuni gemelli si scontrano.
	 */
	public function test_t37_senza_elenco_comuni_identificativo_doppio(): void {
		$catalogo = json_decode( (string) file_get_contents( __DIR__ . '/dati/schemi/catalogo-ripubblicato.json' ), true );

		unset( $catalogo['schemi'][0]['comuni'] );

		$esito = CatalogoSchemi::carica( $this->catalogo_guasto( (string) wp_json_encode( $catalogo ) ) );

		$this->assertWPError( $esito );
		$this->assertSame( 'trasparenza_catalogo_id_doppio', $esito->get_error_code() );
	}
}
