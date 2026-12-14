<?php
/**
 * I ruoli della redazione: chi prepara i dati e chi li valida.
 *
 * Righe di collaudo T-173..T-176. Scheda: docs/implementazione/ruoli-redazione.md.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Due ruoli propri del componente e il permesso di validare.
 *
 * I ruoli **nascono una volta**: la nascita si ricorda in un'opzione solo dopo
 * averli riletti dalla banca dati, e un ruolo che l'ente toglie non torna con
 * un aggiornamento. Lo stesso vale per il permesso di validare, che va al
 * responsabile della validazione e all'amministratore solo alla nascita. I
 * permessi delle voci e dei contenuti, invece, li completa `Permessi` a ogni
 * cambio di versione, sui ruoli che ci sono.
 *
 * Un ruolo con lo stesso identificativo senza il marcatore **non e nostro** e
 * non si tocca: adottarlo darebbe i permessi della sezione a chiunque lo
 * possieda gia.
 */
final class RuoliRedazione {

	/**
	 * Chi prepara e pubblica i dati.
	 */
	const REDATTORE = 'trasparenza_pa_redattore';

	/**
	 * Chi valida i dati prima della pubblicazione.
	 */
	const VALIDATORE = 'trasparenza_pa_validatore';

	/**
	 * Il permesso che dice che un ruolo e stato creato da questo componente.
	 */
	const MARCATORE = 'trasparenza_pa_ruolo_proprio';

	/**
	 * Il permesso di validare i dati.
	 */
	const VALIDAZIONE = 'trasparenza_pa_validazione';

	/**
	 * Opzione che ricorda la nascita dei ruoli, con la versione che li ha fatti nascere.
	 */
	const OPZIONE = 'trasparenza_pa_ruoli_nati';

	/**
	 * Il ruolo che riceve il permesso di validare insieme al validatore.
	 */
	const RUOLO_AMMINISTRATORE = 'administrator';

	/**
	 * L'esito dell'ultima nascita tentata in questa richiesta.
	 *
	 * @var true|WP_Error|null
	 */
	private static $esito = null;

	/**
	 * I ruoli propri, con il nome visibile.
	 *
	 * Sta in una funzione e non in una costante perche e testo mostrato a chi
	 * usa il sito, quindi traducibile.
	 *
	 * @return array<string, string>
	 */
	public static function ruoli(): array {
		return array(
			self::REDATTORE  => __( 'Redattore della trasparenza', 'trasparenza-pa' ),
			self::VALIDATORE => __( 'Responsabile della validazione', 'trasparenza-pa' ),
		);
	}

	/**
	 * Il ruolo e uno di quelli che il componente puo completare.
	 *
	 * L'amministratore si, i ruoli propri solo con il marcatore.
	 *
	 * @param string   $nome  Identificativo del ruolo.
	 * @param \WP_Role $ruolo Ruolo.
	 * @return bool
	 */
	public static function completabile( string $nome, \WP_Role $ruolo ): bool {
		return ! isset( self::ruoli()[ $nome ] ) || $ruolo->has_cap( self::MARCATORE );
	}

	/**
	 * Fa nascere i ruoli, una volta sola.
	 *
	 * @return true|WP_Error
	 */
	public static function nasci() {
		self::$esito = self::prova_a_nascere();

		return self::$esito;
	}

	/**
	 * Il lavoro della nascita.
	 *
	 * @return true|WP_Error
	 */
	private static function prova_a_nascere() {
		$nati = Opzione::leggi( self::OPZIONE );

		if ( is_wp_error( $nati ) ) {
			return new WP_Error( 'trasparenza_ruoli_lettura_fallita', __( 'Non si è potuto leggere se i ruoli della redazione sono già nati: i ruoli non sono stati toccati, si ritenta alla prossima richiesta.', 'trasparenza-pa' ) );
		}

		if ( null !== $nati ) {
			return true;
		}

		/*
		 * Prima si guardano tutti, poi si crea: un ruolo di altri trovato dopo
		 * averne creato uno lascerebbe il sito a meta.
		 */
		foreach ( array_keys( self::ruoli() ) as $id ) {
			$ruolo = get_role( $id );

			if ( null !== $ruolo && ! $ruolo->has_cap( self::MARCATORE ) ) {
				return new WP_Error(
					'trasparenza_ruolo_in_conflitto',
					sprintf(
						/* translators: %s: identificativo del ruolo. */
						__( 'Esiste già un ruolo %s che non è stato creato da questo componente: i ruoli della redazione non sono nati e quel ruolo non ha ricevuto nessun permesso. Rinominarlo, oppure toglierlo se non serve più.', 'trasparenza-pa' ),
						$id
					),
					array( 'ruolo' => $id )
				);
			}
		}

		$creati = array();

		foreach ( self::ruoli() as $id => $nome ) {
			if ( null !== get_role( $id ) ) {
				continue;
			}

			add_role(
				$id,
				$nome,
				array(
					'read'          => true,
					self::MARCATORE => true,
				)
			);

			$creati[] = $id;
		}

		$validatore = get_role( self::VALIDATORE );

		if ( null !== $validatore ) {
			$validatore->add_cap( self::VALIDAZIONE );
		}

		$amministratore = get_role( self::RUOLO_AMMINISTRATORE );

		if ( null !== $amministratore ) {
			$amministratore->add_cap( self::VALIDAZIONE );
		}

		/*
		 * Si rilegge dai ruoli conservati e non da quelli in memoria, che
		 * avrebbero il marcatore anche se la scrittura fosse andata persa. Un
		 * ruolo rimasto senza marcatore alla richiesta dopo sembrerebbe di altri,
		 * per sempre: quello creato adesso si toglie, e si ritenta.
		 */
		$riletti = new \WP_Roles();
		$scritti = true;

		foreach ( array_keys( self::ruoli() ) as $id ) {
			$ruolo = $riletti->get_role( $id );

			if ( null === $ruolo || ! $ruolo->has_cap( self::MARCATORE ) ) {
				$scritti = false;
			}
		}

		$riletto_validatore     = $riletti->get_role( self::VALIDATORE );
		$riletto_amministratore = $riletti->get_role( self::RUOLO_AMMINISTRATORE );

		if ( null === $riletto_validatore || ! $riletto_validatore->has_cap( self::VALIDAZIONE ) ) {
			$scritti = false;
		}

		if ( null !== $amministratore && ( null === $riletto_amministratore || ! $riletto_amministratore->has_cap( self::VALIDAZIONE ) ) ) {
			$scritti = false;
		}

		if ( ! $scritti ) {
			foreach ( $creati as $id ) {
				remove_role( $id );
			}

			return new WP_Error( 'trasparenza_ruoli_non_scritti', __( 'I ruoli della redazione non risultano scritti nella banca dati: si ritenta alla prossima richiesta.', 'trasparenza-pa' ) );
		}

		/*
		 * Anche il ricordo si rilegge: perso, al cambio di versione dopo i ruoli
		 * risulterebbero mai nati, e un ruolo o un permesso che l'ente ha tolto
		 * tornerebbe. Finche non risulta scritto, la bacheca ritenta.
		 */
		update_option( self::OPZIONE, VERSIONE, false );

		if ( VERSIONE !== Opzione::leggi( self::OPZIONE ) ) {
			return new WP_Error( 'trasparenza_ruoli_non_ricordati', __( 'I ruoli della redazione sono nati, ma la loro nascita non risulta ricordata nella banca dati: si ritenta alla prossima apertura della bacheca.', 'trasparenza-pa' ) );
		}

		return true;
	}

	/**
	 * Aggancio a `admin_init`: ritenta la nascita finche non e riuscita.
	 *
	 * Solo nella bacheca, dove c'e chi puo leggere l'avviso e rimediare. Il
	 * cambio di versione ha gia dato i permessi ai ruoli che c'erano; qui, se i
	 * ruoli nascono, si danno anche a loro. Finche la nascita non riesce,
	 * l'esito resta per l'avviso.
	 */
	public static function da_admin_init(): void {
		if ( ! Avvio::registrata() || VERSIONE !== Installazione::versione_installata() || false !== get_option( self::OPZIONE ) ) {
			return;
		}

		if ( true !== self::nasci() ) {
			return;
		}

		/*
		 * Se i permessi non arrivano ai ruoli appena nati, il ricordo della
		 * nascita c'e gia e nessuno ritenterebbe: si cancella la versione
		 * installata, cosi la richiesta dopo rifa il giro del cambio di versione,
		 * dove la nascita risulta fatta e i permessi si ritentano.
		 */
		$permessi = Permessi::applica();

		if ( is_wp_error( $permessi ) ) {
			delete_option( OPZIONE_VERSIONE );
			self::$esito = $permessi;
		}
	}

	/**
	 * Avviso quando la nascita non e riuscita.
	 *
	 * Riservato a chi gestisce i componenti, che e chi puo rimediare.
	 */
	public static function mostra_avviso(): void {
		if ( ! is_wp_error( self::$esito ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html( NOME . ': ' . self::$esito->get_error_message() )
		);
	}
}
