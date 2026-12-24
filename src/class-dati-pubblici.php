<?php
/**
 * I dati su modulo che arrivano al pubblico: da leggere nella pagina e da scaricare.
 *
 * Righe di collaudo T-188..T-190, T-192, T-197 e T-198.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Un dato su modulo si mostra e si scarica solo se vale adesso.
 *
 * Come la scadenza, la visibilita e una proprieta del dato letto e non un
 * evento: la voce e pubblicata, senza password, il suo stato letto adesso e
 * validato o pubblicabile provvisoriamente, la pubblicazione non e scaduta,
 * lo schema e nel catalogo e il registro ha il passaggio che ha reso
 * pubblicabile proprio questo dato. Un dato cambiato dopo la pubblicazione
 * torna bozza ed esce subito, senza aspettare nessun compito pianificato.
 * Ogni lettura fallita e un errore, che la pagina dice e che lo scarico
 * tratta come "non trovato". Scheda: `docs/implementazione/pubblicazione-voci.md`.
 */
final class DatiPubblici {

	/**
	 * Intestazioni mandate con l'ultimo file.
	 *
	 * @var array<string, string>
	 */
	private static $mandate = array();

	/**
	 * Al posto della fine della richiesta, per le prove.
	 *
	 * @var callable|null
	 */
	private static $fine = null;

	/**
	 * Parametro dell'indirizzo che chiede il file di una voce.
	 */
	const PARAMETRO = 'trasparenza_dato';

	/**
	 * Parametro dell'indirizzo che chiede, al posto del JSON, il CSV di un modello.
	 */
	const PARAMETRO_CSV = 'trasparenza_csv';

	/**
	 * Colonna dell'elenco delle voci.
	 */
	const COLONNA = 'trasparenza_sul_sito';

	/**
	 * Quanti passaggi di stato, dai piu recenti, si leggono per trovare la data di aggiornamento.
	 *
	 * Il passaggio giusto e quasi sempre il primo; uno piu vecchio di questi
	 * chiede di validare di nuovo il dato.
	 */
	const PASSAGGI_LETTI = 20;

	/**
	 * Aggancia lo scarico e la colonna dell'elenco.
	 */
	public static function aggancia(): void {
		add_filter( 'query_vars', array( self::class, 'da_query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'da_template_redirect' ), 1 );
		add_filter( 'manage_' . TIPO_VOCE . '_posts_columns', array( self::class, 'colonne' ) );
		add_action( 'manage_' . TIPO_VOCE . '_posts_custom_column', array( self::class, 'cella' ), 10, 2 );
		add_action( 'admin_notices', array( ModelliCsv::class, 'mostra_avvisi' ) );
	}

	/**
	 * Aggancio a `query_vars`: il parametro dello scarico.
	 *
	 * @param mixed $variabili Parametri pubblici.
	 * @return array<int, string>
	 */
	public static function da_query_vars( $variabili ): array {
		$variabili   = is_array( $variabili ) ? $variabili : array();
		$variabili[] = self::PARAMETRO;
		$variabili[] = self::PARAMETRO_CSV;

		return $variabili;
	}

	/**
	 * La frase che accompagna un dato pubblicato provvisoriamente.
	 *
	 * Adattata dalle istruzioni operative dell'Allegato 4 della delibera ANAC
	 * 495/2024. Il motivo scritto da chi valida non si pubblica: e una nota
	 * per il responsabile della trasparenza.
	 *
	 * @return string
	 */
	public static function frase_provvisorio(): string {
		return __( 'Dato pubblicato provvisoriamente: presenta difformità lievi e sarà sostituito non appena disponibili dati conformi.', 'trasparenza-pa' );
	}

	/**
	 * Se e perche una voce si vede adesso, con quello che serve a mostrarla.
	 *
	 * Il codice e `visibile` o il motivo per cui non lo e: `non_pubblicata`,
	 * `da_rivalidare`, `senza_fine`, `scaduta`, `sospeso`, `da_chiarire`,
	 * `senza_schema`, `senza_passaggio`. Una lettura fallita e un errore.
	 *
	 * @param int $voce Voce.
	 * @return array{codice: string, voce?: WP_Post, stato?: string, obbligo?: string, versione?: string, testo?: string, aggiornato?: int}|WP_Error
	 */
	public static function esame( int $voce ) {
		$articolo = get_post( $voce );

		if ( ! $articolo instanceof WP_Post || TIPO_VOCE !== $articolo->post_type || 'publish' !== $articolo->post_status || '' !== $articolo->post_password ) {
			return array( 'codice' => 'non_pubblicata' );
		}

		$stato = StatoDato::stato( $voce );

		if ( is_wp_error( $stato ) ) {
			return self::errore();
		}

		if ( ! in_array( $stato['stato'], StatoDato::CONFORMI, true ) ) {
			return array( 'codice' => 'da_rivalidare' );
		}

		$fine = conformita_core_fine_pubblicazione( $voce );

		if ( is_wp_error( $fine ) ) {
			return self::errore();
		}

		if ( '' === $fine ) {
			return array( 'codice' => 'senza_fine' );
		}

		if ( conformita_core_scaduto( $voce ) ) {
			return array( 'codice' => 'scaduta' );
		}

		$letti = array();

		foreach ( array( SchedaVoce::META_OBBLIGO, SchedaVoce::META_VERSIONE, SchedaVoce::META_DATO ) as $chiave ) {
			$valori = Metadato::leggi( $voce, $chiave );

			if ( is_wp_error( $valori ) ) {
				return self::errore();
			}

			if ( 1 !== count( $valori ) || ! is_string( $valori[0] ) || '' === $valori[0] ) {
				return array( 'codice' => 'senza_schema' );
			}

			$letti[ $chiave ] = $valori[0];
		}

		/*
		 * Lo stato e stato letto con un'altra lettura del dato: se nel frattempo
		 * qualcuno ha salvato un dato nuovo, lo stato validato non e di questo
		 * dato. La firma ricalcolata sul dato letto qui deve coincidere.
		 */
		if ( ! hash_equals( $stato['firma'], StatoDato::firma( $stato['stato'], $stato['motivo'], SchedaVoce::impronta( $letti[ SchedaVoce::META_DATO ] ), $letti[ SchedaVoce::META_VERSIONE ] ) ) ) {
			return array( 'codice' => 'da_rivalidare' );
		}

		$motore = SchedaVoce::motore();

		// Un catalogo che non si legge e un guasto, non un dato senza schema.
		if ( is_wp_error( $motore ) ) {
			return self::errore();
		}

		if ( null !== $motore->catalogo()->sospeso( $letti[ SchedaVoce::META_OBBLIGO ] ) ) {
			return array( 'codice' => 'sospeso' );
		}

		if ( $motore->catalogo()->da_chiarire( $letti[ SchedaVoce::META_OBBLIGO ], $letti[ SchedaVoce::META_VERSIONE ] ) ) {
			return array( 'codice' => 'da_chiarire' );
		}

		if ( null === $motore->catalogo()->versione( $letti[ SchedaVoce::META_OBBLIGO ], $letti[ SchedaVoce::META_VERSIONE ] ) || ! is_object( json_decode( $letti[ SchedaVoce::META_DATO ] ) ) ) {
			return array( 'codice' => 'senza_schema' );
		}

		$aggiornato = self::aggiornamento( $voce, $stato['firma'] );

		if ( is_wp_error( $aggiornato ) ) {
			return $aggiornato;
		}

		if ( null === $aggiornato ) {
			return array( 'codice' => 'senza_passaggio' );
		}

		return array(
			'codice'     => 'visibile',
			'voce'       => $articolo,
			'stato'      => $stato['stato'],
			'obbligo'    => $letti[ SchedaVoce::META_OBBLIGO ],
			'versione'   => $letti[ SchedaVoce::META_VERSIONE ],
			'testo'      => $letti[ SchedaVoce::META_DATO ],
			'aggiornato' => $aggiornato,
		);
	}

	/**
	 * La voce, se e aperta al pubblico adesso: pubblicata, senza password, con la data da cui decorre l'obbligo e non scaduta.
	 *
	 * Vale per le versioni conservate, che non dipendono dallo stato del dato di adesso.
	 *
	 * @param int $voce Voce.
	 * @return WP_Post|false|WP_Error
	 */
	public static function aperta( int $voce ) {
		$articolo = get_post( $voce );

		if ( ! $articolo instanceof WP_Post || TIPO_VOCE !== $articolo->post_type || 'publish' !== $articolo->post_status || '' !== $articolo->post_password ) {
			return false;
		}

		$fine = conformita_core_fine_pubblicazione( $voce );

		if ( is_wp_error( $fine ) ) {
			return self::errore();
		}

		return '' !== $fine && ! conformita_core_scaduto( $voce ) ? $articolo : false;
	}

	/**
	 * L'istante del passaggio che ha reso pubblicabile il dato di adesso, o nullo se non c'e.
	 *
	 * Conta l'ultimo passaggio a validato o provvisorio la cui firma coincide
	 * con quella dello stato attuale, non l'ultimo passaggio qualsiasi. Una
	 * lettura fallita del registro e un errore del componente comune; l'errore
	 * della banca dati si guarda in piu, come seconda difesa.
	 *
	 * @param int    $voce  Voce.
	 * @param string $firma Firma dello stato attuale.
	 * @return int|null|WP_Error Secondi dall'epoca.
	 */
	private static function aggiornamento( int $voce, string $firma ) {
		global $wpdb;

		$righe = conformita_core_voci_registro(
			array(
				'sezione'    => SEZIONE,
				'contenuto'  => $voce,
				'azione'     => StatoDato::AZIONE_REGISTRO,
				'ordine'     => 'decrescente',
				'per_pagina' => self::PASSAGGI_LETTI,
			)
		);

		if ( is_wp_error( $righe ) || ! is_array( $righe ) || '' !== $wpdb->last_error ) {
			return self::errore();
		}

		foreach ( $righe as $riga ) {
			$dettagli = is_array( $riga['dettagli'] ?? null ) ? $riga['dettagli'] : array();

			if ( in_array( $dettagli['dopo'] ?? null, StatoDato::CONFORMI, true ) && is_string( $dettagli['firma'] ?? null ) && hash_equals( $firma, $dettagli['firma'] ) && $riga['istante'] instanceof \DateTimeInterface ) {
				return $riga['istante']->getTimestamp();
			}
		}

		return null;
	}

	/**
	 * L'istante del primo passaggio a validato o provvisorio avvenuto davvero: la prima pubblicazione del dato, nullo se non si trova.
	 *
	 * Si guardano i primi passaggi in ordine di scrittura; se fra questi
	 * nessuno rende pubblicabile il dato, resta la sola data di aggiornamento.
	 * La riga del registro si scrive prima dello stato e resta se lo stato non
	 * si scrive: un passaggio e avvenuto se quello dopo parte dal suo stato di
	 * arrivo o, se e l'ultimo, se la sua firma e quella dello stato di adesso.
	 * Un passaggio che non si puo provare non da una data.
	 *
	 * @param int $voce Voce.
	 * @return int|null|WP_Error
	 */
	private static function prima_pubblicazione( int $voce ) {
		global $wpdb;

		$righe = conformita_core_voci_registro(
			array(
				'sezione'    => SEZIONE,
				'contenuto'  => $voce,
				'azione'     => StatoDato::AZIONE_REGISTRO,
				'ordine'     => 'crescente',
				// Uno in piu: il passaggio che segue l'ultimo dei letti dice se quello e avvenuto.
				'per_pagina' => self::PASSAGGI_LETTI + 1,
			)
		);

		if ( is_wp_error( $righe ) || ! is_array( $righe ) || '' !== $wpdb->last_error ) {
			return self::errore();
		}

		$righe = array_values( $righe );

		foreach ( array_slice( $righe, 0, self::PASSAGGI_LETTI ) as $i => $riga ) {
			$dettagli = is_array( $riga['dettagli'] ?? null ) ? $riga['dettagli'] : array();
			$dopo     = $dettagli['dopo'] ?? null;

			if ( ! in_array( $dopo, StatoDato::CONFORMI, true ) || ! $riga['istante'] instanceof \DateTimeInterface ) {
				continue;
			}

			if ( isset( $righe[ $i + 1 ] ) ) {
				$seguente = is_array( $righe[ $i + 1 ]['dettagli'] ?? null ) ? $righe[ $i + 1 ]['dettagli'] : array();

				if ( ( $seguente['prima'] ?? null ) === $dopo ) {
					return $riga['istante']->getTimestamp();
				}

				continue;
			}

			$attuale = StatoDato::stato( $voce );

			if ( is_wp_error( $attuale ) ) {
				return self::errore();
			}

			return is_string( $dettagli['firma'] ?? null ) && hash_equals( (string) $attuale['firma'], $dettagli['firma'] ) ? $riga['istante']->getTimestamp() : null;
		}

		return null;
	}

	/**
	 * I dati visibili dei moduli che coprono le voci dell'albero indicate, dal piu recente.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $nodi   Voci dell'albero.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function visibili( Alberatura $albero, array $nodi ) {
		$obblighi = array();

		foreach ( $nodi as $nodo ) {
			$modulo = $albero->modulo( $nodo );

			if ( null !== $modulo ) {
				$obblighi[ $modulo['obbligo'] ] = true;
			}
		}

		return self::visibili_obblighi( array_keys( $obblighi ) );
	}

	/**
	 * I dati visibili di alcuni obblighi, dal piu recente.
	 *
	 * @param array<int, string> $obblighi Obblighi.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function visibili_obblighi( array $obblighi ) {
		global $wpdb;

		if ( array() === $obblighi ) {
			return array();
		}

		$segnaposti = implode( ', ', array_fill( 0, count( $obblighi ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- serve sapere se la lettura e fallita, cosa che WP_Query non dice; i segnaposti sono uno per obbligo.
		$identificativi = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value IN ( {$segnaposti} ) ) ORDER BY p.ID DESC",
				array_merge( array( TIPO_VOCE, SchedaVoce::META_OBBLIGO ), $obblighi )
			)
		);
		// phpcs:enable

		if ( '' !== $wpdb->last_error ) {
			return self::errore();
		}

		$visibili = array();

		foreach ( $identificativi as $id ) {
			$esame = self::esame( (int) $id );

			if ( is_wp_error( $esame ) ) {
				return $esame;
			}

			if ( 'visibile' === $esame['codice'] && in_array( $esame['obbligo'], $obblighi, true ) ) {
				$visibili[] = $esame;
			}
		}

		usort(
			$visibili,
			static function ( array $a, array $b ): int {
				return array( $b['aggiornato'], $b['voce']->ID ) <=> array( $a['aggiornato'], $a['voce']->ID );
			}
		);

		return $visibili;
	}

	/**
	 * L'HTML dei dati che appartengono a una voce dell'albero, fra quelli visibili gia letti.
	 *
	 * Lo schema e uno per articolo e copre piu voci: in ciascuna si mostra il
	 * dato intero.
	 *
	 * @param Alberatura                       $albero Albero in vigore.
	 * @param string                           $nodo   Voce dell'albero.
	 * @param array<int, array<string, mixed>> $dati   Dati visibili, da `visibili()`.
	 * @return string
	 */
	public static function html( Alberatura $albero, string $nodo, array $dati ): string {
		$modulo = $albero->modulo( $nodo );
		$motore = SchedaVoce::motore();

		if ( null === $modulo ) {
			return '';
		}

		// Un obbligo sospeso per un difetto del catalogo non mostra niente del suo modulo, e lo dice.
		if ( ! is_wp_error( $motore ) && null !== $motore->catalogo()->sospeso( $modulo['obbligo'] ) ) {
			return '<p class="trasparenza-pa-indisponibile" role="alert">' . esc_html__( 'I dati del modulo di questa voce non sono disponibili in questo momento. Riprovare più tardi.', 'trasparenza-pa' ) . '</p>';
		}

		if ( is_wp_error( $motore ) ) {
			foreach ( $dati as $dato ) {
				if ( $dato['obbligo'] === $modulo['obbligo'] ) {
					return '<p class="trasparenza-pa-indisponibile" role="alert">' . esc_html__( 'I dati del modulo di questa voce non sono disponibili in questo momento. Riprovare più tardi.', 'trasparenza-pa' ) . '</p>';
				}
			}

			return '';
		}

		$html   = '';
		$elenco = FilePubblici::elenco( $modulo['obbligo'] );

		// Le versioni che non si leggono sono un guasto, non un elenco vuoto.
		if ( is_wp_error( $elenco ) ) {
			return '<p class="trasparenza-pa-indisponibile" role="alert">' . esc_html__( 'I dati del modulo di questa voce non sono disponibili in questo momento. Riprovare più tardi.', 'trasparenza-pa' ) . '</p>';
		}

		$mostrate = array();

		$html .= self::ultime( $modulo['obbligo'], $nodo, $elenco );

		foreach ( $dati as $dato ) {
			if ( $dato['obbligo'] !== $modulo['obbligo'] ) {
				continue;
			}

			$versione = $motore->catalogo()->versione( $dato['obbligo'], $dato['versione'] );

			if ( null === $versione ) {
				continue;
			}

			$lettore = new ModuloSchema( $motore->catalogo()->contenuti( $dato['obbligo'], $dato['versione'] ), $versione['id'] );
			$file    = self::file_di_adesso( $dato, $elenco );

			$mostrate[ $dato['voce']->ID ] = true;

			$html .= '<article class="trasparenza-pa-dato">';
			$html .= '<h3>' . esc_html( get_the_title( $dato['voce'] ) ) . '</h3>';
			/* translators: 1: titolo dello schema, 2: versione detta a parole, per esempio "versione 1.0 del 10/06/2026". */
			$html .= '<p class="trasparenza-pa-versione">' . esc_html( sprintf( __( 'Dato raccolto con lo schema "%1$s", %2$s.', 'trasparenza-pa' ), $lettore->titolo(), (string) $motore->descrivi( $dato['obbligo'], $dato['versione'] ) ) ) . '</p>';

			if ( StatoDato::PROVVISORIO === $dato['stato'] ) {
				$html .= '<p class="trasparenza-pa-provvisorio">' . esc_html( self::frase_provvisorio() ) . '</p>';
			}

			$html .= $lettore->lettura( json_decode( $dato['testo'], false ) );
			$html .= '<p class="trasparenza-pa-scarico"><a href="' . esc_url( self::indirizzo_file( $dato, $file, '', $nodo ) ) . '">' . esc_html__( 'Scarica il dato nel formato aperto (JSON)', 'trasparenza-pa' ) . '</a></p>';

			$tabelle = self::tabelle( $dato );

			if ( array() !== $tabelle ) {
				$html .= '<ul class="trasparenza-pa-scarico-csv">';

				foreach ( $tabelle as $id => $nome ) {
					/* translators: %s: nome della tabella del modello dell'Autorita, per esempio "Pagamenti". */
					$html .= '<li><a href="' . esc_url( self::indirizzo_file( $dato, $file, $id, $nodo ) ) . '">' . esc_html( sprintf( __( 'Scarica in tabella (CSV, modello ANAC): %s', 'trasparenza-pa' ), $nome ) ) . '</a></li>';
				}

				$html .= '</ul>';
			}

			$html .= Riutilizzo::html();
			$prima = self::prima_pubblicazione( $dato['voce']->ID );

			if ( is_wp_error( $prima ) ) {
				return ContenutiPubblici::indisponibile();
			}

			// La voce si puo pubblicare dopo la validazione: la prima pubblicazione e la piu recente delle due.
			$prima = null === $prima ? null : max( $prima, (int) get_post_time( 'U', true, $dato['voce'] ) );
			$html .= ContenutiPubblici::date( $prima, max( (int) $dato['aggiornato'], (int) $prima ) );
			$html .= self::precedenti( $dato['voce']->ID, $elenco, $nodo, __( 'Versioni precedenti', 'trasparenza-pa' ) );
			$html .= '</article>';
		}

		// Le voci il cui dato di adesso non si vede, con le versioni gia pubblicate.
		foreach ( $elenco as $file ) {
			if ( isset( $mostrate[ $file['voce']->ID ] ) ) {
				continue;
			}

			$mostrate[ $file['voce']->ID ] = true;

			$html .= '<article class="trasparenza-pa-dato trasparenza-pa-in-aggiornamento">';
			$html .= '<h3>' . esc_html( get_the_title( $file['voce'] ) ) . '</h3>';
			$html .= '<p>' . esc_html__( 'Il dato è in aggiornamento. Restano scaricabili le versioni già pubblicate.', 'trasparenza-pa' ) . '</p>';
			$html .= self::precedenti( $file['voce']->ID, $elenco, $nodo, __( 'Versioni pubblicate', 'trasparenza-pa' ) );
			$html .= Riutilizzo::html();
			$html .= '</article>';
		}

		return $html;
	}

	/**
	 * Gli indirizzi fissi dell'ultima versione, per i file che stanno sotto questa voce dell'albero.
	 *
	 * @param string                           $obbligo Obbligo.
	 * @param string                           $nodo    Voce dell'albero mostrata.
	 * @param array<int, array<string, mixed>> $elenco  File pubblici dell'obbligo.
	 * @return string
	 */
	private static function ultime( string $obbligo, string $nodo, array $elenco ): string {
		$regole = NomiFile::caricate();

		if ( is_wp_error( $regole ) || array() === $elenco ) {
			return '';
		}

		$voci = array();

		if ( in_array( $nodo, $regole->voci_obbligo( $obbligo ), true ) ) {
			$voci[] = '';
		}

		foreach ( ModelliCsv::caricati()->identificativi() as $id ) {
			if ( $nodo === $regole->voce_csv( $id ) && ( ModelliCsv::caricati()->modello( $id )['obbligo'] ?? null ) === $obbligo ) {
				$voci[] = $id;
			}
		}

		$collegamenti = array();

		foreach ( $voci as $modello ) {
			foreach ( $elenco as $file ) {
				if ( '' !== $modello && null === FilePubblici::csv( $file, $modello ) ) {
					continue;
				}

				$indirizzo = FilePubblici::indirizzo( $file, $modello, $nodo, true );

				if ( null !== $indirizzo ) {
					$collegamenti[ $indirizzo ] = (string) FilePubblici::nome( $file, $modello, true );
				}

				break;
			}
		}

		if ( array() === $collegamenti ) {
			return '';
		}

		$html = '<p class="trasparenza-pa-ultima">' . esc_html__( 'Ultima versione, sempre allo stesso indirizzo:', 'trasparenza-pa' ) . ' ';
		$voci = array();

		foreach ( $collegamenti as $indirizzo => $nome ) {
			$voci[] = '<a href="' . esc_url( $indirizzo ) . '">' . esc_html( $nome ) . '</a>';
		}

		return $html . implode( ', ', $voci ) . '</p>';
	}

	/**
	 * L'elenco delle versioni conservate di una voce, esclusa quella di adesso.
	 *
	 * @param int                              $voce   Voce.
	 * @param array<int, array<string, mixed>> $elenco File pubblici dell'obbligo.
	 * @param string                           $nodo   Voce dell'albero mostrata.
	 * @param string                           $titolo Titolo dell'elenco.
	 * @return string
	 */
	private static function precedenti( int $voce, array $elenco, string $nodo, string $titolo ): string {
		$righe = '';

		foreach ( $elenco as $file ) {
			if ( $file['voce']->ID !== $voce || self::adesso( $file ) ) {
				continue;
			}

			$json = FilePubblici::indirizzo( $file, '', $nodo );

			if ( null === $json ) {
				continue;
			}

			/* translators: 1: data di ultima modifica, 2: data di prima pubblicazione. */
			$righe .= '<li>' . esc_html( sprintf( __( 'Versione del %1$s (prima pubblicazione %2$s)', 'trasparenza-pa' ), FilePubblici::giorno( $file['ultima'] ), FilePubblici::giorno( $file['prima'] ) ) );

			if ( StatoDato::PROVVISORIO === $file['stato'] ) {
				$righe .= ' ' . esc_html__( '(pubblicata provvisoriamente)', 'trasparenza-pa' );
			}

			$righe .= ': <a href="' . esc_url( $json ) . '">JSON</a>';

			foreach ( self::conversioni( $file ) as $id => $testo ) {
				$csv = is_string( $testo ) ? FilePubblici::indirizzo( $file, $id, $nodo ) : null;

				if ( null !== $csv ) {
					$righe .= ', <a href="' . esc_url( $csv ) . '">' . esc_html( (string) ModelliCsv::caricati()->modello( $id )['nome'] ) . ' (CSV)</a>';
				}
			}

			$righe .= '</li>';
		}

		return '' === $righe ? '' : '<h4>' . esc_html( $titolo ) . '</h4><ul class="trasparenza-pa-versioni">' . $righe . '</ul>';
	}

	/**
	 * Se un file dell'elenco e il dato visibile adesso della sua voce.
	 *
	 * @param array<string, mixed> $file File.
	 * @return bool
	 */
	private static function adesso( array $file ): bool {
		return ! empty( $file['adesso'] );
	}

	/**
	 * Il file del dato di adesso fra quelli gia letti, o nullo.
	 *
	 * @param array<string, mixed>             $dato   Esame visibile.
	 * @param array<int, array<string, mixed>> $elenco File pubblici dell'obbligo.
	 * @return array<string, mixed>|null
	 */
	private static function file_di_adesso( array $dato, array $elenco ): ?array {
		foreach ( $elenco as $file ) {
			if ( self::adesso( $file ) && $file['voce']->ID === $dato['voce']->ID ) {
				return $file;
			}
		}

		return null;
	}

	/**
	 * L'indirizzo del file di adesso con il nome datato, o quello con il numero della voce se le regole dei nomi mancano.
	 *
	 * @param array<string, mixed>      $dato    Esame visibile.
	 * @param array<string, mixed>|null $file    File di adesso.
	 * @param string                    $modello Modello CSV; vuoto per il JSON.
	 * @param string                    $nodo    Voce dell'albero mostrata.
	 * @return string
	 */
	private static function indirizzo_file( array $dato, ?array $file, string $modello, string $nodo ): string {
		$indirizzo = null === $file ? null : FilePubblici::indirizzo( $file, $modello, $nodo );

		return $indirizzo ?? self::indirizzo( $dato['voce']->ID, $modello );
	}

	/**
	 * L'indirizzo del file di una voce: il JSON, o il CSV di un modello.
	 *
	 * @param int    $voce    Voce.
	 * @param string $modello Modello CSV; vuoto per il JSON.
	 * @return string
	 */
	public static function indirizzo( int $voce, string $modello = '' ): string {
		$parametri = array( self::PARAMETRO => $voce );

		if ( '' !== $modello ) {
			$parametri[ self::PARAMETRO_CSV ] = $modello;
		}

		return add_query_arg( $parametri, home_url( '/' ) );
	}

	/**
	 * I modelli CSV che si offrono per un dato visibile: solo quelli con almeno una riga e senza valori fuori forma.
	 *
	 * @param array<string, mixed> $esame Esame visibile del dato.
	 * @return array<string, string> Nome della tabella, per modello.
	 */
	public static function tabelle( array $esame ): array {
		$tabelle = array();

		foreach ( self::conversioni( $esame ) as $id => $testo ) {
			if ( is_string( $testo ) ) {
				$tabelle[ $id ] = (string) ModelliCsv::caricati()->modello( $id )['nome'];
			}
		}

		return $tabelle;
	}

	/**
	 * Il CSV di ogni modello del suo obbligo e della sua versione, per un dato visibile o una sua versione.
	 *
	 * @param array<string, mixed> $esame Dato con obbligo, versione e testo.
	 * @return array<string, string|null|WP_Error> Testo, nullo senza righe, errore se un valore non si converte.
	 */
	public static function conversioni( array $esame ): array {
		$motore = SchedaVoce::motore();

		if ( is_wp_error( $motore ) ) {
			return array();
		}

		$versione = $motore->catalogo()->versione( $esame['obbligo'], $esame['versione'] );

		if ( null === $versione ) {
			return array();
		}

		$modelli = ModelliCsv::caricati();
		$dato    = json_decode( $esame['testo'], false );
		$esiti   = array();

		foreach ( $modelli->modelli( $esame['obbligo'], (string) $versione['versione'] ) as $id ) {
			$esiti[ $id ] = $modelli->testo( $id, $dato );
		}

		return $esiti;
	}

	/**
	 * Il file di una voce, o nullo se la voce non si vede adesso.
	 *
	 * Il corpo e il dato salvato, tale e quale. Il nome ha le date (TRASP-21);
	 * se le regole dei nomi mancano, e neutro: obbligo e numero della voce.
	 *
	 * @param int $voce Voce.
	 * @return array{nome: string, corpo: string, tipo: string}|null
	 */
	public static function consegna( int $voce ): ?array {
		$esame = self::esame( $voce );

		if ( is_wp_error( $esame ) || 'visibile' !== $esame['codice'] ) {
			return null;
		}

		return array(
			'nome'  => self::nome_file( $esame, '' ),
			'corpo' => $esame['testo'],
			'tipo'  => 'application/json',
		);
	}

	/**
	 * Il nome del file di adesso: con le date, o neutro se le regole dei nomi non lo danno.
	 *
	 * @param array<string, mixed> $esame   Esame visibile.
	 * @param string               $modello Modello CSV; vuoto per il JSON.
	 * @return string
	 */
	private static function nome_file( array $esame, string $modello ): string {
		$file = FilePubblici::di_adesso( $esame );
		$nome = null === $file || ! empty( $file['condiviso'] ) ? null : FilePubblici::nome( $file, $modello );

		return $nome ?? sanitize_file_name( ( '' === $modello ? $esame['obbligo'] : $modello ) . '-' . $esame['voce']->ID . ( '' === $modello ? '.json' : '.csv' ) );
	}

	/**
	 * Il file per il valore del parametro, o nullo: solo un numero scritto in cifre, senza altro.
	 *
	 * @param mixed $chiesto Valore del parametro.
	 * @param mixed $modello Valore del parametro del modello CSV; assente o vuoto per il JSON.
	 * @return array{nome: string, corpo: string, tipo?: string}|null
	 */
	public static function risposta( $chiesto, $modello = null ): ?array {
		if ( ! is_string( $chiesto ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $chiesto ) ) {
			return null;
		}

		if ( null === $modello || '' === $modello ) {
			return self::consegna( (int) $chiesto );
		}

		return is_string( $modello ) ? self::consegna_csv( (int) $chiesto, $modello ) : null;
	}

	/**
	 * Il CSV di un modello per una voce, o nullo se la voce non si vede o il modello non si offre.
	 *
	 * Si ricava al momento dal dato salvato, alle stesse condizioni del JSON:
	 * non resta nessuna copia quando il dato torna in bozza.
	 *
	 * @param int    $voce    Voce.
	 * @param string $modello Modello.
	 * @return array{nome: string, corpo: string, tipo: string}|null
	 */
	public static function consegna_csv( int $voce, string $modello ): ?array {
		$esame = self::esame( $voce );

		if ( is_wp_error( $esame ) || 'visibile' !== $esame['codice'] ) {
			return null;
		}

		$testo = self::conversioni( $esame )[ $modello ] ?? null;

		if ( ! is_string( $testo ) ) {
			return null;
		}

		return array(
			'nome'  => self::nome_file( $esame, $modello ),
			'corpo' => $testo,
			'tipo'  => 'text/csv',
		);
	}

	/**
	 * Le intestazioni del file.
	 *
	 * Niente `X-Robots-Tag`: il file si indicizza come il resto della sezione.
	 * `no-store`, perche un dato tolto non resti scaricabile da una copia.
	 * Lettura permessa da ogni altro sito (TRASP-24, T-213): il file e pubblico,
	 * in sola lettura e senza credenziali, quindi non espone niente.
	 *
	 * @param string $nome Nome del file, gia ripulito.
	 * @param string $tipo Tipo del contenuto, senza la codifica.
	 * @return array<string, string>
	 */
	public static function intestazioni( string $nome, string $tipo = 'application/json' ): array {
		return array(
			'Content-Type'                => $tipo . '; charset=UTF-8',
			'X-Content-Type-Options'      => 'nosniff',
			'Cache-Control'               => 'no-store',
			'Content-Disposition'         => 'attachment; filename="' . $nome . '"',
			'Access-Control-Allow-Origin' => '*',
		);
	}

	/**
	 * Aggancio a `template_redirect`: consegna il file, o risponde "non trovato".
	 *
	 * Fuori dalle condizioni la risposta e la stessa di una voce che non
	 * esiste, cosi l'indirizzo non dice niente di una voce che non si vede.
	 */
	public static function da_template_redirect(): void {
		$chiesto = get_query_var( self::PARAMETRO );

		if ( '' === $chiesto || null === $chiesto ) {
			return;
		}

		self::servi( self::risposta( $chiesto, get_query_var( self::PARAMETRO_CSV ) ) );
	}

	/**
	 * Consegna un file, o risponde "non trovato" se e nullo.
	 *
	 * La stessa risposta per ogni indirizzo dei file: con il numero della
	 * voce, sotto la voce dell'albero, con i parametri del nome.
	 *
	 * @param array{nome: string, corpo: string, tipo?: string}|null $consegna File.
	 */
	public static function servi( ?array $consegna ): void {
		if ( null === $consegna ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();

			return;
		}

		self::manda( self::intestazioni( $consegna['nome'], $consegna['tipo'] ?? 'application/json' ), $consegna['corpo'] );
	}

	/**
	 * L'unico punto da cui escono i file della sezione: intestazioni, testo, fine della richiesta.
	 *
	 * Le intestazioni mandate restano leggibili dalle prove, che sulla riga di
	 * comando non le vedrebbero (T-213).
	 *
	 * @param array<string, string> $intestazioni Intestazioni.
	 * @param string                $corpo        Testo del file, gia controllato da chi chiama.
	 */
	public static function manda( array $intestazioni, string $corpo ): void {
		status_header( 200 );

		self::$mandate = array();

		foreach ( $intestazioni as $nome => $valore ) {
			self::$mandate[ $nome ] = $valore;

			// Con l'uscita gia partita PHP le scarterebbe con un avviso: succede solo nelle prove.
			if ( ! headers_sent() ) {
				header( $nome . ': ' . $valore );
			}
		}

		echo $corpo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- il dato salvato, la sua tabella o la mappa dei link, serviti come JSON o CSV con nosniff.

		if ( null !== self::$fine ) {
			call_user_func( self::$fine );

			return;
		}

		exit;
	}

	/**
	 * Le intestazioni mandate con l'ultimo file.
	 *
	 * @internal
	 * @return array<string, string>
	 */
	public static function mandate(): array {
		return self::$mandate;
	}

	/**
	 * Le prove fissano cosa succede al posto della fine della richiesta, o tornano a `exit`.
	 *
	 * @internal
	 * @param callable|null $fine Chiamata al posto di `exit`.
	 */
	public static function fissa_fine( ?callable $fine ): void {
		self::$fine    = $fine;
		self::$mandate = array();
	}

	/**
	 * Aggiunge la colonna all'elenco delle voci.
	 *
	 * @param mixed $colonne Colonne.
	 * @return array<string, string>
	 */
	public static function colonne( $colonne ): array {
		$colonne = is_array( $colonne ) ? $colonne : array();

		$colonne[ self::COLONNA ] = __( 'Sul sito', 'trasparenza-pa' );

		return $colonne;
	}

	/**
	 * Stampa la cella: si vede, oppure perche no.
	 *
	 * @param string $colonna Colonna.
	 * @param int    $voce    Voce.
	 */
	public static function cella( $colonna, $voce ): void {
		if ( self::COLONNA !== $colonna ) {
			return;
		}

		$esame = self::esame( (int) $voce );

		echo esc_html( is_wp_error( $esame ) ? __( 'Non leggibile: riprovare fra qualche minuto.', 'trasparenza-pa' ) : self::descrivi( $esame['codice'] ) );

		// Il nome del file, e perche non ha le date del dato se non le ha.
		if ( ! is_wp_error( $esame ) && 'visibile' === $esame['codice'] ) {
			$file = FilePubblici::di_adesso( $esame );
			$nome = null === $file ? null : FilePubblici::nome( $file );

			if ( null !== $nome ) {
				/* translators: %s: nome del file. */
				echo '<br>' . esc_html( sprintf( __( 'File: %s', 'trasparenza-pa' ), $nome ) );
			}

			if ( null !== $file && ! empty( $file['condiviso'] ) ) {
				echo '<br>' . esc_html__( 'Questo nome è uguale a quello del file di un\'altra voce dello stesso obbligo: correggere nel dato le date di pubblicazione e validarlo di nuovo. Fino ad allora la pagina usa l\'indirizzo con il numero della voce.', 'trasparenza-pa' );
			}

			if ( null !== $file && ! $file['ente'] ) {
				/* translators: %s: difetto delle date. */
				echo '<br>' . esc_html( sprintf( __( 'Nome del file con la data della validazione: %s.', 'trasparenza-pa' ), $file['difetto'] ) );
			}
		}

		// Un CSV che non si offre per un valore fuori forma lo dice qui, a chi puo correggere il dato.
		if ( ! is_wp_error( $esame ) && 'visibile' === $esame['codice'] ) {
			foreach ( self::conversioni( $esame ) as $testo ) {
				if ( is_wp_error( $testo ) ) {
					echo '<br>' . esc_html( $testo->get_error_message() );
				}
			}
		}
	}

	/**
	 * Un codice di `esame()` detto a parole.
	 *
	 * @param string $codice Codice.
	 * @return string
	 */
	public static function descrivi( string $codice ): string {
		switch ( $codice ) {
			case 'visibile':
				return __( 'Visibile', 'trasparenza-pa' );
			case 'da_rivalidare':
				return __( 'Non visibile: il dato è in bozza o non pubblicabile; se è cambiato dopo la pubblicazione, va validato di nuovo.', 'trasparenza-pa' );
			case 'senza_fine':
				return __( 'Non visibile: manca la data da cui decorre l\'obbligo di pubblicazione.', 'trasparenza-pa' );
			case 'scaduta':
				return __( 'Non visibile: pubblicazione scaduta; la voce resta conservata.', 'trasparenza-pa' );
			case 'sospeso':
				return __( 'Non visibile: il modulo del suo obbligo è sospeso per un difetto nel catalogo degli schemi.', 'trasparenza-pa' );
			case 'da_chiarire':
				return __( 'Non visibile: schema da chiarire, il catalogo ha più versioni con il numero e la data salvati con il dato.', 'trasparenza-pa' );
			case 'senza_schema':
				return __( 'Non visibile: il dato o il suo schema non si leggono.', 'trasparenza-pa' );
			case 'senza_passaggio':
				return __( 'Non visibile: il registro non ha il passaggio che ha reso pubblicabile questo dato; validarlo di nuovo.', 'trasparenza-pa' );
			default:
				return __( 'Non pubblicata', 'trasparenza-pa' );
		}
	}

	/**
	 * La lettura non e riuscita.
	 *
	 * @return WP_Error
	 */
	private static function errore(): WP_Error {
		return new WP_Error( 'trasparenza_lettura_fallita', __( 'I dati della voce non si sono potuti leggere dalla banca dati.', 'trasparenza-pa' ) );
	}
}
