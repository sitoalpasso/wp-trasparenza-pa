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
	 * L'istante del passaggio che ha reso pubblicabile il dato di adesso, o nullo se non c'e.
	 *
	 * Conta l'ultimo passaggio a validato o provvisorio la cui firma coincide
	 * con quella dello stato attuale, non l'ultimo passaggio qualsiasi. Il
	 * componente comune restituisce un elenco vuoto anche quando la lettura
	 * fallisce: si guarda anche l'errore della banca dati.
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
	 * I dati visibili dei moduli che coprono le voci dell'albero indicate, dal piu recente.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $nodi   Voci dell'albero.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function visibili( Alberatura $albero, array $nodi ) {
		global $wpdb;

		$obblighi = array();

		foreach ( $nodi as $nodo ) {
			$modulo = $albero->modulo( $nodo );

			if ( null !== $modulo ) {
				$obblighi[ $modulo['obbligo'] ] = true;
			}
		}

		if ( array() === $obblighi ) {
			return array();
		}

		$obblighi   = array_keys( $obblighi );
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

		$html = '';

		foreach ( $dati as $dato ) {
			if ( $dato['obbligo'] !== $modulo['obbligo'] ) {
				continue;
			}

			$versione = $motore->catalogo()->versione( $dato['obbligo'], $dato['versione'] );

			if ( null === $versione ) {
				continue;
			}

			$lettore = new ModuloSchema( $motore->catalogo()->contenuti( $dato['obbligo'], $dato['versione'] ), $versione['id'] );

			$html .= '<article class="trasparenza-pa-dato">';
			$html .= '<h3>' . esc_html( get_the_title( $dato['voce'] ) ) . '</h3>';
			/* translators: 1: titolo dello schema, 2: versione detta a parole, per esempio "versione 1.0 del 10/06/2026". */
			$html .= '<p class="trasparenza-pa-versione">' . esc_html( sprintf( __( 'Dato raccolto con lo schema "%1$s", %2$s.', 'trasparenza-pa' ), $lettore->titolo(), (string) $motore->descrivi( $dato['obbligo'], $dato['versione'] ) ) ) . '</p>';

			if ( StatoDato::PROVVISORIO === $dato['stato'] ) {
				$html .= '<p class="trasparenza-pa-provvisorio">' . esc_html( self::frase_provvisorio() ) . '</p>';
			}

			$html .= $lettore->lettura( json_decode( $dato['testo'], false ) );
			$html .= '<p class="trasparenza-pa-scarico"><a href="' . esc_url( self::indirizzo( $dato['voce']->ID ) ) . '">' . esc_html__( 'Scarica il dato nel formato aperto (JSON)', 'trasparenza-pa' ) . '</a></p>';

			$tabelle = self::tabelle( $dato );

			if ( array() !== $tabelle ) {
				$html .= '<ul class="trasparenza-pa-scarico-csv">';

				foreach ( $tabelle as $id => $nome ) {
					/* translators: %s: nome della tabella del modello dell'Autorita, per esempio "Pagamenti". */
					$html .= '<li><a href="' . esc_url( self::indirizzo( $dato['voce']->ID, $id ) ) . '">' . esc_html( sprintf( __( 'Scarica in tabella (CSV, modello ANAC): %s', 'trasparenza-pa' ), $nome ) ) . '</a></li>';
				}

				$html .= '</ul>';
			}

			$html .= Riutilizzo::html();
			/* translators: %s: data. */
			$html .= '<p class="trasparenza-pa-aggiornamento">' . esc_html( sprintf( __( 'Aggiornato il %s', 'trasparenza-pa' ), ContenutiPubblici::giorno( (int) $dato['aggiornato'] ) ) ) . '</p>';
			$html .= '</article>';
		}

		return $html;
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
	 * Il CSV di ogni modello del suo obbligo e della sua versione, per un dato visibile.
	 *
	 * @param array<string, mixed> $esame Esame visibile del dato.
	 * @return array<string, string|null|WP_Error> Testo, nullo senza righe, errore se un valore non si converte.
	 */
	private static function conversioni( array $esame ): array {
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
	 * Il corpo e il dato salvato, tale e quale. Il nome e neutro, obbligo e
	 * numero della voce: le regole sul nome dei file arrivano con il blocco 2.
	 *
	 * @param int $voce Voce.
	 * @return array{nome: string, corpo: string}|null
	 */
	public static function consegna( int $voce ): ?array {
		$esame = self::esame( $voce );

		if ( is_wp_error( $esame ) || 'visibile' !== $esame['codice'] ) {
			return null;
		}

		return array(
			'nome'  => sanitize_file_name( $esame['obbligo'] . '-' . $voce . '.json' ),
			'corpo' => $esame['testo'],
		);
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
			'nome'  => sanitize_file_name( $modello . '-' . $voce . '.csv' ),
			'corpo' => $testo,
			'tipo'  => 'text/csv',
		);
	}

	/**
	 * Le intestazioni del file.
	 *
	 * Niente `X-Robots-Tag`: il file si indicizza come il resto della sezione.
	 * `no-store`, perche un dato tolto non resti scaricabile da una copia.
	 *
	 * @param string $nome Nome del file, gia ripulito.
	 * @param string $tipo Tipo del contenuto, senza la codifica.
	 * @return array<string, string>
	 */
	public static function intestazioni( string $nome, string $tipo = 'application/json' ): array {
		return array(
			'Content-Type'           => $tipo . '; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
			'Cache-Control'          => 'no-store',
			'Content-Disposition'    => 'attachment; filename="' . $nome . '"',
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

		$consegna = self::risposta( $chiesto, get_query_var( self::PARAMETRO_CSV ) );

		if ( null === $consegna ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();

			return;
		}

		status_header( 200 );

		foreach ( self::intestazioni( $consegna['nome'], $consegna['tipo'] ?? 'application/json' ) as $nome => $valore ) {
			header( $nome . ': ' . $valore );
		}

		echo $consegna['corpo']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- il file e il dato salvato o la sua tabella, servito come allegato JSON o CSV con nosniff.
		exit;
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
