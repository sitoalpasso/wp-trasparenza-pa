<?php
/**
 * Le copie dei dati pubblicati: una fotografia a ogni validazione.
 *
 * Righe di collaudo T-201.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Una tabella del componente, fuori dai tipi di contenuto e dalle interfacce REST.
 *
 * Una riga non si modifica mai: si aggiunge al passaggio a validato o
 * pubblicabile provvisoriamente, o si cancella con il ritiro motivato. La
 * classe non ha nessuna funzione che cambi una riga. Ogni lettura fallita e
 * un errore. Scheda: `docs/implementazione/nomi-file-date.md`.
 */
final class Copie {

	/**
	 * Nome della tabella, dopo il prefisso del sito.
	 */
	const TABELLA = 'trasparenza_pa_copie';

	/**
	 * Colonne lette.
	 */
	const COLONNE = 'id, voce, obbligo, versione, stato, impronta, testo, prima, ultima, date_ente, firma, istante';

	/**
	 * Nome intero della tabella.
	 *
	 * @return string
	 */
	public static function tabella(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABELLA;
	}

	/**
	 * Crea la tabella se manca, e dice se c'e.
	 *
	 * @return bool
	 */
	public static function crea(): bool {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$tabella  = self::tabella();
		$codifica = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$tabella} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  voce bigint(20) unsigned NOT NULL,
  obbligo varchar(64) NOT NULL,
  versione varchar(191) NOT NULL,
  stato varchar(20) NOT NULL,
  impronta char(64) NOT NULL,
  testo longtext NOT NULL,
  prima char(8) NOT NULL,
  ultima char(8) NOT NULL,
  date_ente tinyint(1) NOT NULL,
  firma char(64) NOT NULL,
  istante datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY voce (voce),
  KEY obbligo (obbligo, prima, ultima)
) {$codifica};"
		);

		return self::presente();
	}

	/**
	 * Se la tabella c'e e si legge.
	 *
	 * @return bool
	 */
	public static function presente(): bool {
		global $wpdb;

		$soppressi = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- tabella propria, nome dal prefisso del sito.
		$wpdb->query( 'SELECT 1 FROM ' . self::tabella() . ' LIMIT 1' );
		$errore = $wpdb->last_error;
		$wpdb->suppress_errors( $soppressi );

		return '' === $errore;
	}

	/**
	 * Aggiunge una copia.
	 *
	 * @param array{voce: int, obbligo: string, versione: string, stato: string, testo: string, prima: string, ultima: string, date_ente: bool, firma: string} $copia Copia.
	 * @return int|WP_Error Identificativo.
	 */
	public static function aggiungi( array $copia ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabella propria.
		$scritte = $wpdb->insert(
			self::tabella(),
			array(
				'voce'      => $copia['voce'],
				'obbligo'   => $copia['obbligo'],
				'versione'  => $copia['versione'],
				'stato'     => $copia['stato'],
				'impronta'  => SchedaVoce::impronta( $copia['testo'] ),
				'testo'     => $copia['testo'],
				'prima'     => $copia['prima'],
				'ultima'    => $copia['ultima'],
				'date_ente' => $copia['date_ente'] ? 1 : 0,
				'firma'     => $copia['firma'],
				'istante'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( 1 !== $scritte || '' !== $wpdb->last_error || $wpdb->insert_id < 1 ) {
			return self::errore();
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Cancella una copia e dice se non c'e piu.
	 *
	 * @param int $id Copia.
	 * @return bool
	 */
	public static function togli( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabella propria.
		$wpdb->delete( self::tabella(), array( 'id' => $id ), array( '%d' ) );

		if ( '' !== $wpdb->last_error ) {
			return false;
		}

		$rimasta = self::una( $id );

		return null === $rimasta;
	}

	/**
	 * Una copia, nulla se non c'e, errore se la lettura fallisce.
	 *
	 * @param int $id Copia.
	 * @return array<string, mixed>|null|WP_Error
	 */
	public static function una( int $id ) {
		$righe = self::leggi( 'id = %d', array( $id ) );

		if ( is_wp_error( $righe ) ) {
			return $righe;
		}

		return $righe[0] ?? null;
	}

	/**
	 * Le copie di una voce, dalla piu recente.
	 *
	 * @param int $voce Voce.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function della_voce( int $voce ) {
		return self::leggi( 'voce = %d', array( $voce ) );
	}

	/**
	 * Le voci che hanno almeno una copia, dalla piu recente per numero.
	 *
	 * @return array<int, int>|WP_Error
	 */
	public static function voci() {
		global $wpdb;

		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- tabella propria, nessun valore esterno.
		$righe = $wpdb->get_col( 'SELECT DISTINCT voce FROM ' . self::tabella() . ' ORDER BY voce DESC' );

		if ( ! is_array( $righe ) || '' !== $wpdb->last_error ) {
			return self::errore();
		}

		return array_map( 'intval', $righe );
	}

	/**
	 * Le copie di un obbligo, dalla piu recente.
	 *
	 * @param string $obbligo Obbligo.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function dell_obbligo( string $obbligo ) {
		return self::leggi( 'obbligo = %s', array( $obbligo ) );
	}

	/**
	 * Le righe che rispettano una condizione, dalla piu recente.
	 *
	 * @param string            $condizione Condizione con segnaposti.
	 * @param array<int, mixed> $valori     Valori.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function leggi( string $condizione, array $valori ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- tabella propria; la condizione e una delle tre scritte qui sopra.
		$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLONNE . ' FROM ' . self::tabella() . ' WHERE ' . $condizione . ' ORDER BY istante DESC, id DESC', $valori ), ARRAY_A );

		if ( ! is_array( $righe ) || '' !== $wpdb->last_error ) {
			return self::errore();
		}

		return array_map( array( self::class, 'riga' ), $righe );
	}

	/**
	 * Una riga letta, con i tipi giusti.
	 *
	 * @param array<string, mixed> $riga Riga.
	 * @return array<string, mixed>
	 */
	private static function riga( array $riga ): array {
		$istante = date_create_immutable( (string) $riga['istante'], new \DateTimeZone( 'UTC' ) );

		return array(
			'id'        => (int) $riga['id'],
			'voce'      => (int) $riga['voce'],
			'obbligo'   => (string) $riga['obbligo'],
			'versione'  => (string) $riga['versione'],
			'stato'     => (string) $riga['stato'],
			'impronta'  => (string) $riga['impronta'],
			'testo'     => (string) $riga['testo'],
			'prima'     => (string) $riga['prima'],
			'ultima'    => (string) $riga['ultima'],
			'date_ente' => '1' === (string) $riga['date_ente'],
			'firma'     => (string) $riga['firma'],
			'istante'   => false === $istante ? 0 : $istante->getTimestamp(),
		);
	}

	/**
	 * La lettura o la scrittura non e riuscita.
	 *
	 * @return WP_Error
	 */
	private static function errore(): WP_Error {
		return new WP_Error( 'trasparenza_copie_fallite', __( 'Le versioni pubblicate dei dati non si sono potute leggere o scrivere nella banca dati.', 'trasparenza-pa' ) );
	}
}
