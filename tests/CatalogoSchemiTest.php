<?php
/**
 * Prove del catalogo degli schemi: righe T-27 e T-28.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\CatalogoSchemi;
use WP_UnitTestCase;

/**
 * Un catalogo che non si legge si rifiuta tutto; un difetto di alcuni file sospende solo i loro obblighi.
 */
class CatalogoSchemiTest extends WP_UnitTestCase {

	use SchemiFinti;

	/**
	 * T-27: il catalogo valido si carica, con le versioni in ordine di entrata in vigore.
	 */
	public function test_t27_catalogo_valido(): void {
		$catalogo = CatalogoSchemi::carica( $this->catalogo_finto() );

		$this->assertInstanceOf( CatalogoSchemi::class, $catalogo );
		$this->assertSame( array( 'finto' ), $catalogo->obblighi() );

		// Nel file la 1.1 viene prima: l'ordine e quello dell'entrata in vigore.
		$versioni = $catalogo->versioni( 'finto' );

		$this->assertSame( array( '1.0', '1.1' ), array_column( $versioni, 'versione' ) );
		// Il codice e la data di approvazione e l'inizio dell'impronta del contenuto dei file.
		$this->assertSame( array( '2019-12-01#41cfd5c0f6ec02bb', '2098-12-01#01dc08e9c6154b63' ), array_column( $versioni, 'codice' ) );
		$this->assertSame( '41cfd5c0f6ec02bb0e4ee601df1024efb57fe0715682248efb45fe3efa80257c', $versioni[0]['impronta'] );
		$this->assertSame( array(), $catalogo->sospesi() );
		$this->assertSame( '2019-12-01', $versioni[0]['approvato_il'] );
		$this->assertSame( '2020-01-01', $versioni[0]['in_vigore_dal'] );
		$this->assertSame( 'finto-v1.0.schema.json', $versioni[0]['file'] );
		$this->assertSame( 'Schema finto, versione 1.0', $versioni[0]['fonte']['titolo'] );

		// Il file comune comincia con il segno BOM, come i file ufficiali.
		$this->assertStringStartsWith( "\xEF\xBB\xBF", (string) file_get_contents( dirname( $this->catalogo_finto() ) . '/comuni-finto-v1.0.schema.json' ) );
		$this->assertArrayHasKey( self::$base_finta . '/comuni-finto-v1.0.schema.json', $catalogo->contenuti( 'finto', '2019-12-01#41cfd5c0f6ec02bb' ) );

		// L'impronta della versione: SHA-256 delle righe "identificativo, tabulazione, impronta del file", in ordine di identificativo.
		$righe = '';

		foreach ( array( 'comuni-finto-v1.0.schema.json', 'finto-v1.0.schema.json' ) as $nome ) {
			$righe .= self::$base_finta . '/' . $nome . "\t" . CatalogoSchemi::impronta_contenuto( (string) file_get_contents( dirname( $this->catalogo_finto() ) . '/' . $nome ) ) . "\n";
		}

		$this->assertSame( hash( 'sha256', $righe ), $versioni[0]['impronta'] );
	}

	/**
	 * T-28: ogni difetto ha il suo codice, e nessuno produce un catalogo.
	 */
	public function test_t28_difetti_rifiutati_con_codici_distinti(): void {
		$casi = array(
			'trasparenza_catalogo_assente'            => CatalogoSchemi::carica( '/percorso/che/non/esiste.json' ),
			'trasparenza_catalogo_illeggibile'        => CatalogoSchemi::carica( $this->catalogo_guasto( '{ non e json' ) ),
			'trasparenza_catalogo_formato'            => $this->guasta(
				static function ( array $c ): array {
					$c['formato'] = 2;
					return $c;
				}
			),
			'trasparenza_catalogo_incompleto'         => $this->guasta(
				static function ( array $c ): array {
					$c['schemi'] = array();
					return $c;
				}
			),
			'trasparenza_catalogo_id_doppio'          => $this->guasta(
				static function ( array $c ): array {
					$c['comuni'][] = array(
						'file'  => 'finto-v1.0.schema.json',
						'fonte' => $c['comuni'][0]['fonte'],
					);
					return $c;
				}
			),
			'trasparenza_catalogo_data'               => $this->guasta(
				static function ( array $c ): array {
					$c['schemi'][0]['in_vigore_dal'] = '2099-02-30';
					return $c;
				}
			),
			'trasparenza_catalogo_fonte'              => $this->guasta(
				static function ( array $c ): array {
					unset( $c['schemi'][0]['fonte']['indirizzo'] );
					return $c;
				}
			),
			'trasparenza_catalogo_file_assente'       => $this->guasta(
				static function ( array $c ): array {
					$c['schemi'][0]['file'] = 'manca.schema.json';
					return $c;
				}
			),
			'trasparenza_catalogo_schema_illeggibile' => $this->guasta(
				static function ( array $c ): array {
					$c['schemi'][0]['file'] = 'rotto.schema.json';
					return $c;
				},
				array( 'rotto.schema.json' => 'non e uno schema' )
			),
			'trasparenza_catalogo_comune_sconosciuto' => $this->guasta(
				static function ( array $c ): array {
					$c['schemi'][0]['comuni'] = array( 'manca.schema.json' );
					return $c;
				}
			),
			'trasparenza_catalogo_rimando'            => $this->guasta(
				static function ( array $c ): array {
					$c['comuni'] = array();
					return $c;
				}
			),
		);

		// Rimandi a una definizione che non esiste: in un altro file e nello stesso.
		foreach ( array(
			'esterno' => self::$base_finta . '/comuni-finto-v1.0.schema.json#/definitions/Inesistente',
			'interno' => '#/definitions/Inesistente',
		) as $caso => $rimando ) {
			$schema = array(
				'$schema'     => 'http://json-schema.org/draft-07/schema#',
				'$id'         => self::$base_finta . '/frammento-' . $caso . '.schema.json',
				'type'        => 'object',
				'properties'  => array( 'zafferanoTitolo' => array( '$ref' => $rimando ) ),
				'definitions' => array( 'Esistente' => array( 'type' => 'string' ) ),
			);

			$casi[ 'trasparenza_catalogo_frammento ' . $caso ] = $this->guasta(
				static function ( array $c ) use ( $caso ): array {
					$c['schemi'][0]['file'] = 'frammento-' . $caso . '.schema.json';
					return $c;
				},
				array( 'frammento-' . $caso . '.schema.json' => (string) wp_json_encode( $schema ) )
			);
		}

		$this->assertInstanceOf( CatalogoSchemi::class, $this->guasta( null ), 'La base dei guasti deve essere valida.' );

		foreach ( $casi as $atteso => $esito ) {
			$this->assertWPError( $esito, "Il caso {$atteso} deve essere rifiutato." );
			$this->assertSame( strtok( $atteso, ' ' ), $esito->get_error_code(), $atteso );
		}
	}

	/**
	 * T-28: un difetto di alcuni file sospende solo gli obblighi che li usano, con il suo motivo.
	 */
	public function test_t28_difetti_che_sospendono_un_obbligo(): void {
		$base   = __DIR__ . '/dati/schemi/catalogo-con-terzo.json';
		$cambio = (string) wp_json_encode( array_merge( (array) json_decode( (string) file_get_contents( __DIR__ . '/dati/schemi/finto-v1.1.schema.json' ), true ), array( 'title' => 'Cambiato dopo la dichiarazione' ) ) );
		$casi   = array(
			'trasparenza_catalogo_impronta_mancante assente' => array(
				static function ( array $c ): array {
					unset( $c['schemi'][0]['impronta'] );
					return $c;
				},
				array(),
			),
			'trasparenza_catalogo_impronta_mancante forma' => array(
				static function ( array $c ): array {
					$c['schemi'][0]['impronta'] = strtoupper( $c['schemi'][0]['impronta'] );
					return $c;
				},
				array(),
			),
			'trasparenza_catalogo_impronta_diversa dichiarata' => array(
				static function ( array $c ): array {
					$c['schemi'][0]['impronta'] = str_repeat( '0', 64 );
					return $c;
				},
				array(),
			),
			'trasparenza_catalogo_impronta_diversa file'   => array( null, array( 'finto-v1.1.schema.json' => $cambio ) ),
			'trasparenza_catalogo_versione_doppia'         => array(
				static function ( array $c ): array {
					$copia                  = $c['schemi'][1];
					$copia['in_vigore_dal'] = '2050-01-01';
					$c['schemi'][]          = $copia;
					return $c;
				},
				array(),
			),
			'trasparenza_catalogo_vigore_doppio'           => array(
				static function ( array $c ): array {
					$c['schemi'][0]['in_vigore_dal'] = $c['schemi'][1]['in_vigore_dal'];
					return $c;
				},
				array(),
			),
		);

		$sano = $this->guasta( null, array(), $base );

		$this->assertInstanceOf( CatalogoSchemi::class, $sano, 'La base dei guasti deve essere valida.' );
		$this->assertSame( array(), $sano->sospesi() );

		foreach ( $casi as $atteso => list( $guasta, $altri ) ) {
			$catalogo = $this->guasta( $guasta, $altri, $base );

			$this->assertInstanceOf( CatalogoSchemi::class, $catalogo, "Il caso {$atteso} non deve spegnere tutto il catalogo." );
			$this->assertSame( strtok( $atteso, ' ' ), $catalogo->sospeso( 'finto' ) ? $catalogo->sospeso( 'finto' )->get_error_code() : null, $atteso );
			$this->assertStringContainsString( 'finto', $catalogo->sospeso( 'finto' )->get_error_message(), 'Il motivo dice quale obbligo.' );
			$this->assertSame( array(), $catalogo->versioni( 'finto' ), "{$atteso}: l'obbligo sospeso non ha versioni da usare." );
			$this->assertNull( $catalogo->versione( 'finto', '1.0@2019-12-01' ), "{$atteso}: nemmeno con il codice di prima." );
			$this->assertSame( array(), $catalogo->contenuti( 'finto', '2019-12-01#41cfd5c0f6ec02bb' ) );
			$this->assertSame( array( 'altro_finto' ), $catalogo->obblighi(), "{$atteso}: l'altro obbligo resta in funzione." );
			$this->assertNull( $catalogo->sospeso( 'altro_finto' ) );
			$this->assertNotNull( $catalogo->versione( 'altro_finto', '2019-12-01#5dd3ae0fd3a3a45f' ) );
			$this->assertSame( array( 'finto' ), array_keys( $catalogo->sospesi() ) );
		}

		// Un file comune difettoso sospende tutti gli obblighi che lo usano.
		$comune = $this->guasta(
			static function ( array $c ): array {
				$c['comuni'][0]['impronta'] = str_repeat( 'a', 64 );
				return $c;
			},
			array(),
			$base
		);

		$this->assertInstanceOf( CatalogoSchemi::class, $comune );
		$this->assertSame( array( 'finto', 'altro_finto' ), array_keys( $comune->sospesi() ) );
		$this->assertSame( array(), $comune->obblighi() );
	}
}
