<?php
/**
 * I file pubblici di un obbligo: il dato di adesso e le versioni validate prima.
 *
 * Righe di collaudo T-199..T-201.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Un file pubblico e un dato visibile adesso o una copia di una voce aperta.
 *
 * Una copia esce alle stesse condizioni della voce (pubblicata, senza
 * password, con la data da cui decorre l'obbligo, non scaduta, obbligo non
 * sospeso, schema nel catalogo), anche quando il dato di adesso e tornato in
 * bozza: e una versione gia pubblicata. La copia uguale al dato di adesso
 * non si ripete. L'ultima versione e il file piu recente. Scheda:
 * `docs/implementazione/nomi-file-date.md`.
 */
final class FilePubblici {

	/**
	 * I file pubblici di un obbligo, dal piu recente.
	 *
	 * Ogni file ha voce, obbligo, versione, stato, testo, le due date del nome,
	 * se le date vengono dal dato e il difetto se no, l'istante, il numero
	 * della copia (zero per il dato di adesso senza copia) e se e il dato di
	 * adesso.
	 *
	 * @param string $obbligo Obbligo.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function elenco( string $obbligo ) {
		$motore = SchedaVoce::motore();

		if ( is_wp_error( $motore ) ) {
			return $motore;
		}

		if ( null !== $motore->catalogo()->sospeso( $obbligo ) ) {
			return array();
		}

		$attuali = DatiPubblici::visibili_obblighi( array( $obbligo ) );
		$copie   = Copie::dell_obbligo( $obbligo );

		if ( is_wp_error( $attuali ) || is_wp_error( $copie ) ) {
			return is_wp_error( $attuali ) ? $attuali : $copie;
		}

		$file   = array();
		$uguali = array();

		foreach ( $attuali as $esame ) {
			$uguali[ $esame['voce']->ID ] = SchedaVoce::impronta( $esame['testo'] ) . '|' . $esame['versione'];
		}

		$copia_attuale = array();
		$aperte        = array();

		foreach ( $copie as $copia ) {
			if ( ( $uguali[ $copia['voce'] ] ?? '' ) === $copia['impronta'] . '|' . $copia['versione'] ) {
				// La copia del dato di adesso: da lei vengono le date del nome, e non si ripete.
				$copia_attuale[ $copia['voce'] ] = $copia_attuale[ $copia['voce'] ] ?? $copia;
				continue;
			}

			if ( ! isset( $aperte[ $copia['voce'] ] ) ) {
				$aperte[ $copia['voce'] ] = DatiPubblici::aperta( $copia['voce'] );
			}

			if ( is_wp_error( $aperte[ $copia['voce'] ] ) ) {
				return $aperte[ $copia['voce'] ];
			}

			if ( ! $aperte[ $copia['voce'] ] instanceof WP_Post || $motore->catalogo()->da_chiarire( $obbligo, $copia['versione'] ) || null === $motore->catalogo()->versione( $obbligo, $copia['versione'] ) ) {
				continue;
			}

			$file[] = array(
				'voce'     => $aperte[ $copia['voce'] ],
				'obbligo'  => $obbligo,
				'versione' => $copia['versione'],
				'stato'    => $copia['stato'],
				'testo'    => $copia['testo'],
				'prima'    => $copia['prima'],
				'ultima'   => $copia['ultima'],
				'ente'     => $copia['date_ente'],
				'difetto'  => '',
				'istante'  => $copia['istante'],
				'copia'    => $copia['id'],
				'adesso'   => false,
			);
		}

		foreach ( $attuali as $esame ) {
			$file[] = self::attuale( $esame, $copia_attuale[ $esame['voce']->ID ] ?? null );
		}

		// Un nome datato uguale per due file (dati di prima delle copie, validati lo stesso
		// giorno senza date nel dato) non porta a nessuno dei due: resta il numero della voce.
		$nomi = array_count_values(
			array_map(
				static function ( array $uno ): string {
					return $uno['prima'] . '-' . $uno['ultima'];
				},
				$file
			)
		);

		foreach ( $file as $i => $uno ) {
			$file[ $i ]['condiviso'] = 1 < $nomi[ $uno['prima'] . '-' . $uno['ultima'] ];
		}

		usort(
			$file,
			static function ( array $a, array $b ): int {
				return array( $b['istante'], 0 === $b['copia'] ? PHP_INT_MAX : $b['copia'], $b['voce']->ID ) <=> array( $a['istante'], 0 === $a['copia'] ? PHP_INT_MAX : $a['copia'], $a['voce']->ID );
			}
		);

		return $file;
	}

	/**
	 * Il file del dato visibile adesso, con le date della sua copia se c'e.
	 *
	 * Un dato validato prima che le copie esistessero non ha copia: le date si
	 * leggono dal dato, con il giorno del passaggio di stato come riserva.
	 *
	 * @param array<string, mixed>      $esame Esame visibile.
	 * @param array<string, mixed>|null $copia Copia uguale, se c'e.
	 * @return array<string, mixed>
	 */
	public static function attuale( array $esame, ?array $copia = null ): array {
		$date = null !== $copia
			? array(
				'prima'   => $copia['prima'],
				'ultima'  => $copia['ultima'],
				'ente'    => $copia['date_ente'],
				'difetto' => '',
			)
			: self::date( $esame['testo'], (int) $esame['aggiornato'] );

		if ( null !== $copia && ! $copia['date_ente'] ) {
			$date['difetto'] = self::date( $esame['testo'], (int) $esame['aggiornato'] )['difetto'];
		}

		return array(
			'voce'     => $esame['voce'],
			'obbligo'  => $esame['obbligo'],
			'versione' => $esame['versione'],
			'stato'    => $esame['stato'],
			'testo'    => $esame['testo'],
			'prima'    => $date['prima'],
			'ultima'   => $date['ultima'],
			'ente'     => $date['ente'],
			'difetto'  => $date['difetto'],
			'istante'  => (int) $esame['aggiornato'],
			'copia'    => null !== $copia ? $copia['id'] : 0,
			'adesso'   => true,
		);
	}

	/**
	 * Le date del nome per un testo, con il giorno di riserva.
	 *
	 * @param string $testo   Dato in JSON.
	 * @param int    $riserva Istante di riserva.
	 * @return array{prima: string, ultima: string, ente: bool, difetto: string}
	 */
	public static function date( string $testo, int $riserva ): array {
		$regole = NomiFile::caricate();

		if ( is_wp_error( $regole ) ) {
			$giorno = (string) wp_date( 'Ymd', $riserva );

			return array(
				'prima'   => $giorno,
				'ultima'  => $giorno,
				'ente'    => false,
				'difetto' => $regole->get_error_message(),
			);
		}

		return $regole->date( json_decode( $testo, false ), $riserva );
	}

	/**
	 * Il file del dato di adesso di una voce visibile, cercato fra i file del suo obbligo.
	 *
	 * @param array<string, mixed> $esame Esame visibile.
	 * @return array<string, mixed>|null
	 */
	public static function di_adesso( array $esame ): ?array {
		$elenco = self::elenco( $esame['obbligo'] );

		if ( is_wp_error( $elenco ) ) {
			return null;
		}

		foreach ( $elenco as $file ) {
			if ( $file['adesso'] && $file['voce']->ID === $esame['voce']->ID ) {
				return $file;
			}
		}

		return null;
	}

	/**
	 * Il nome di un file, o nullo se le regole dei nomi non lo danno.
	 *
	 * @param array<string, mixed> $file    File.
	 * @param string               $modello Modello CSV; vuoto per il JSON.
	 * @param bool                 $ultima  Il nome dell'ultima versione.
	 * @return string|null
	 */
	public static function nome( array $file, string $modello = '', bool $ultima = false ): ?string {
		$regole = NomiFile::caricate();

		if ( is_wp_error( $regole ) ) {
			return null;
		}

		$nome = '' === $modello ? $regole->nome_obbligo( $file['obbligo'] ) : $regole->nome_csv( $modello );

		if ( null === $nome ) {
			return null;
		}

		return NomiFile::nome( $nome, $ultima ? null : $file['prima'], $ultima ? null : $file['ultima'], '' === $modello ? 'json' : 'csv' );
	}

	/**
	 * La voce dell'albero sotto cui sta un file, vista da una voce della pagina.
	 *
	 * Il JSON sta sotto la voce mostrata se e fra quelle del suo obbligo,
	 * altrimenti sotto la prima; il CSV sotto la voce del suo modello.
	 *
	 * @param string $obbligo Obbligo.
	 * @param string $modello Modello CSV; vuoto per il JSON.
	 * @param string $vista   Voce dell'albero mostrata.
	 * @return string|null
	 */
	public static function nodo( string $obbligo, string $modello, string $vista ): ?string {
		$regole = NomiFile::caricate();

		if ( is_wp_error( $regole ) ) {
			return null;
		}

		if ( '' !== $modello ) {
			return $regole->voce_csv( $modello );
		}

		$voci = $regole->voci_obbligo( $obbligo );

		if ( in_array( $vista, $voci, true ) ) {
			return $vista;
		}

		return $voci[0] ?? null;
	}

	/**
	 * L'indirizzo di un file, o nullo se le regole dei nomi non lo danno.
	 *
	 * @param array<string, mixed> $file    File.
	 * @param string               $modello Modello CSV; vuoto per il JSON.
	 * @param string               $vista   Voce dell'albero mostrata.
	 * @param bool                 $ultima  L'indirizzo dell'ultima versione.
	 * @return string|null
	 */
	public static function indirizzo( array $file, string $modello, string $vista, bool $ultima = false ): ?string {
		if ( ! $ultima && ! empty( $file['condiviso'] ) ) {
			return null;
		}

		$nodo = self::nodo( $file['obbligo'], $modello, $vista );
		$nome = self::nome( $file, $modello, $ultima );

		if ( null === $nodo || null === $nome ) {
			return null;
		}

		return IndirizziFile::indirizzo( $nodo, $nome );
	}

	/**
	 * Il CSV di un modello per un file, o nullo se il modello non si offre o non ha righe.
	 *
	 * @param array<string, mixed> $file    File.
	 * @param string               $modello Modello.
	 * @return string|null
	 */
	public static function csv( array $file, string $modello ): ?string {
		$testo = DatiPubblici::conversioni( $file )[ $modello ] ?? null;

		return is_string( $testo ) ? $testo : null;
	}

	/**
	 * Il file chiesto sotto una voce dell'albero con un nome, o nullo.
	 *
	 * Il nome dell'ultima versione porta al file piu recente che ha un
	 * contenuto in quel formato; il file consegnato ha il nome con le date.
	 *
	 * @param mixed $nodo Voce dell'albero chiesta.
	 * @param mixed $nome Nome chiesto.
	 * @return array{nome: string, corpo: string, tipo: string}|null
	 */
	public static function consegna( $nodo, $nome ): ?array {
		$regole = NomiFile::caricate();
		$parti  = NomiFile::leggi_nome( $nome );
		$albero = PaginaPubblica::albero();

		if ( is_wp_error( $regole ) || null === $parti || null === $albero || ! is_string( $nodo ) || ! $albero->esiste( $nodo ) ) {
			return null;
		}

		$modulo = $albero->modulo( $nodo );

		if ( null === $modulo ) {
			return null;
		}

		$obbligo = $modulo['obbligo'];
		$modello = '';

		if ( 'json' === $parti['estensione'] ) {
			if ( $parti['nome'] !== $regole->nome_obbligo( $obbligo ) || ! in_array( $nodo, $regole->voci_obbligo( $obbligo ), true ) ) {
				return null;
			}
		} else {
			foreach ( ModelliCsv::caricati()->identificativi() as $id ) {
				if ( $parti['nome'] === $regole->nome_csv( $id ) && $nodo === $regole->voce_csv( $id ) && ( ModelliCsv::caricati()->modello( $id )['obbligo'] ?? null ) === $obbligo ) {
					$modello = $id;
				}
			}

			if ( '' === $modello ) {
				return null;
			}
		}

		$elenco = self::elenco( $obbligo );

		if ( is_wp_error( $elenco ) ) {
			return null;
		}

		foreach ( $elenco as $file ) {
			if ( null !== $parti['prima'] && ( $file['prima'] !== $parti['prima'] || $file['ultima'] !== $parti['ultima'] ) ) {
				continue;
			}

			// Un nome datato di due file non sceglie: meglio nessun file che quello di un'altra voce.
			if ( null !== $parti['prima'] && ! empty( $file['condiviso'] ) ) {
				return null;
			}

			$corpo = '' === $modello ? $file['testo'] : self::csv( $file, $modello );

			if ( null === $corpo ) {
				continue;
			}

			return array(
				'nome'  => (string) self::nome( $file, $modello ),
				'corpo' => $corpo,
				'tipo'  => '' === $modello ? 'application/json' : 'text/csv',
			);
		}

		return null;
	}

	/**
	 * Prepara la copia di una validazione e controlla il nome.
	 *
	 * Rifiuta un nome gia usato da un altro file dello stesso obbligo; lo
	 * stesso dato della stessa voce, validato di nuovo, riusa la copia che
	 * c'e. La correzione della stessa voce validata nello stesso giorno, con lo
	 * stesso nome, prende il posto della versione di oggi: chi la chiama toglie
	 * la copia indicata in "sostituita" dopo aver scritto la nuova. Le date
	 * fuori regola e una data di prima pubblicazione diversa da quella della
	 * versione di prima non fermano la validazione: diventano avvisi.
	 *
	 * @param int    $voce     Voce.
	 * @param string $obbligo  Obbligo.
	 * @param string $versione Versione dello schema.
	 * @param string $testo    Dato.
	 * @return array{copia: array<string, mixed>|null, avvisi: array<int, string>, sostituita?: array<string, mixed>|null}|WP_Error Copia da aggiungere, nulla se c'e gia.
	 */
	public static function prepara( int $voce, string $obbligo, string $versione, string $testo ) {
		$date   = self::date( $testo, time() );
		$copie  = Copie::dell_obbligo( $obbligo );
		$avvisi = array();

		if ( is_wp_error( $copie ) ) {
			return $copie;
		}

		$impronta   = SchedaVoce::impronta( $testo );
		$prima      = null;
		$sostituita = null;

		foreach ( $copie as $copia ) {
			if ( $copia['voce'] === $voce && $copia['impronta'] === $impronta && $copia['versione'] === $versione ) {
				return array(
					'copia'  => null,
					'avvisi' => array(),
				);
			}

			if ( $copia['voce'] === $voce && null === $prima && $copia['date_ente'] ) {
				$prima = $copia['prima'];
			}
		}

		$regole = NomiFile::caricate();
		$nome   = is_wp_error( $regole ) ? null : $regole->nome_obbligo( $obbligo );

		if ( null !== $nome ) {
			$attuali = DatiPubblici::visibili_obblighi( array( $obbligo ) );

			if ( is_wp_error( $attuali ) ) {
				return $attuali;
			}

			$altri = $copie;

			foreach ( $attuali as $esame ) {
				if ( $esame['voce']->ID !== $voce ) {
					$altri[] = self::attuale( $esame );
				}
			}

			$oggi = wp_date( 'Ymd' );

			foreach ( $altri as $altro ) {
				if ( $altro['prima'] === $date['prima'] && $altro['ultima'] === $date['ultima'] ) {
					// La correzione della stessa voce nello stesso giorno prende il posto della versione di oggi.
					if ( ! empty( $altro['id'] ) && $altro['voce'] === $voce && wp_date( 'Ymd', $altro['istante'] ) === $oggi ) {
						$sostituita = $altro;
						continue;
					}

					return new WP_Error(
						'trasparenza_nome_doppio',
						sprintf(
							/* translators: %s: nome del file. */
							__( 'il file %s esiste già, per questa o per un\'altra voce dello stesso obbligo: due file con lo stesso nome non si distinguono. Correggere nel dato la data di ultima modifica, poi salvare e riprovare.', 'trasparenza-pa' ),
							NomiFile::nome( $nome, $date['prima'], $date['ultima'], 'json' )
						)
					);
				}
			}
		}

		if ( ! $date['ente'] ) {
			/* translators: %s: difetto delle date. */
			$avvisi[] = sprintf( __( 'Attenzione: %s. Il file prende il nome con la data di oggi; correggere le date per dare al file il nome con le date del dato.', 'trasparenza-pa' ), $date['difetto'] );
		} elseif ( null !== $prima && $prima !== $date['prima'] ) {
			$avvisi[] = __( 'Attenzione: la data di prima pubblicazione è diversa da quella della versione validata prima. Lo schema chiede di non cambiarla negli aggiornamenti.', 'trasparenza-pa' );
		}

		return array(
			'copia'      => array(
				'voce'      => $voce,
				'obbligo'   => $obbligo,
				'versione'  => $versione,
				'testo'     => $testo,
				'prima'     => $date['prima'],
				'ultima'    => $date['ultima'],
				'date_ente' => $date['ente'],
			),
			'avvisi'     => $avvisi,
			'sostituita' => $sostituita,
		);
	}

	/**
	 * Una data AAAAMMGG detta come GG/MM/AAAA.
	 *
	 * @param string $giorno Data AAAAMMGG.
	 * @return string
	 */
	public static function giorno( string $giorno ): string {
		return substr( $giorno, 6, 2 ) . '/' . substr( $giorno, 4, 2 ) . '/' . substr( $giorno, 0, 4 );
	}
}
