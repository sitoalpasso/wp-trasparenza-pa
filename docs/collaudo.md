# Collaudo: come si dimostra che funziona

Come si prova automaticamente che il plugin fa ciò che `requisiti.md` promette. Vale la
stessa impostazione dell'intero progetto: PHPUnit su un WordPress vero avviato da
`wp-env`, CI a ogni push, e un requisito non è chiuso finché il suo test non è verde.

Una particolarità di questo plugin: molte prove usano come riferimento i **file
ufficiali ANAC** (JSON Schema, esempi compilati, template CSV), versionati nel
repository con la fonte citata. Si valida sempre contro quei file, mai contro una nostra
reimplementazione: se l'esempio ufficiale non passa dal nostro modulo, il difetto è
nostro per definizione.

## I test più importanti

- **TRASP-05 con le fixture ufficiali**: gli esempi compilati pubblicati da ANAC,
  caricati nel plugin, devono essere accettati; gli stessi file corrotti apposta devono
  essere respinti con un errore che indica il campo sbagliato.
- **TRASP-06, lo schema nuovo senza toccare codice**: si aggiunge uno schema non
  obbligatorio come solo file di definizione e la sezione nuova deve funzionare senza
  modifiche al PHP. È la prova che l'architettura dichiarativa è vera e non uno slogan.
- **TRASP-09 a cron fermo**: un dato scaduto, con il compito pianificato mai eseguito,
  deve essere fuori dalla sezione ma **non cancellato**, su tutti i percorsi di lettura
  dell'elenco chiuso di core (C-10..C-21).

## Requisito per requisito

La colonna **Stato** ha gli stessi tre valori di `requisiti.md`, applicati qui al test e
non al codice: **da fare** (il test non è scritto), **in corso** (scritto e rosso, cioè
il comportamento non c'è ancora), **fatto** (scritto e verde in CI). Un requisito è
"fatto" in `requisiti.md` solo se tutte le sue righe qui sono "fatto".

| Req | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| TRASP-01 | fatto | Si controllano il titolo della pagina della sezione e il collegamento dalla pagina iniziale (righe T-229..T-235) | dicitura esatta, maiuscole comprese, nelle due grafie ammesse (quella della legge e quella del PNA 2025, con la T maiuscola); collegamento con quel testo trovato nella pagina iniziale letta per intero, altrimenti avviso in bacheca con il codice breve come rimedio; "non verificabile" quando la pagina iniziale non si legge per intero con risposta 200 |
| TRASP-02 | in corso | Si visita ogni pagina della sezione da utente anonimo (righe T-71, T-79 per i contenuti delle voci e i loro documenti) | tutto accessibile senza autenticazione |
| TRASP-03 | in corso | Si ispezionano meta robots, robots.txt e sitemap della sezione (righe T-18, T-152..T-155) | nessun noindex, nessun blocco, URL in sitemap |
| TRASP-04 | fatto | Si confronta l'alberatura generata con l'Allegato A, voce per voce (righe T-20..T-25) | ogni nodo previsto esiste, denominazione conforme; esiste "Controlli sulle attività economiche" e non esiste "Controlli sulle imprese" |
| TRASP-05 | in corso | Si compilano i tre obblighi; si caricano le fixture ufficiali ANAC, integre e corrotte (righe T-34..T-36, T-38, T-41, T-42; il dato validato o provvisorio arriva al pubblico, righe T-187..T-192) | solo campi strutturati; il dato valida; le fixture integre passano, le corrotte no con errore sul campo |
| TRASP-06 | in corso | Si aggiunge uno schema come solo file di definizione (righe T-33, T-41; la tabella pubblica si costruisce dallo schema della versione, riga T-189) | funziona senza modifiche al PHP |
| TRASP-06 | fatto | [attacco, statico] si cercano i nomi dei campi degli schemi nei sorgenti PHP (riga T-32) | assenti |
| TRASP-07 | fatto | Si scarica il dato di una voce su modulo in JSON e nei modelli CSV dell'Autorità; si sceglie la condizione di riutilizzo (righe T-190, T-196..T-198) | formato aperto, condizioni di riutilizzo come parametro con valori chiusi, dichiarate vicino agli scarichi e nella pagina iniziale |
| TRASP-20 | fatto | Si carica un PDF fatto di scansione (righe T-214..T-216) | chi carica è avvisato subito, con la frase che dice come rimediare; il PDF da scansione non si può riconoscere con certezza, quindi l'avviso è un indizio e la pubblicazione resta possibile (piano approvato). La lettura del file è quella del componente comune |
| TRASP-08 | in corso | Dato con obbligo decorrente nell'anno X (righe T-63..T-66 per i contenuti delle voci); atto che produce effetti oltre (righe T-81..T-83); dati di titolari e consulenti (righe T-84..T-89) | scadenza al 31 dicembre di X+5; casi a cavallo d'anno inclusi; oltre, fino all'ultimo giorno degli effetti, mai prima di quella di legge; per titolari e consulenti, tre anni dopo la cessazione; per i dati patrimoniali, il giorno della cessazione |
| TRASP-09 | in corso | Dato scaduto, cron fermo, tutti i percorsi C-10..C-21 (riga T-156); cestino, cancellazione e cambio di stato (righe T-157..T-158) | fuori dalla sezione, non cancellato, in archivio controllato |
| TRASP-10 | in corso | Ogni sottosezione e ogni voce (righe T-71..T-74 per i contenuti delle voci, T-119 e T-120 per il registro degli accessi) | data di ultimo aggiornamento esposta |
| TRASP-11 | da fare | Voce assolta per collegamento | il link porta al dato reale, non a una pagina vuota |
| TRASP-12 | fatto | Dati dell'accesso civico e registro degli accessi (righe T-99..T-120) | a chi si chiede, con recapiti, e a chi ci si rivolge se la risposta non arriva o se è un rifiuto; registro degli accessi pubblicato senza dati personali. Nessun modulo di invio nel componente: la richiesta arriva per i canali dell'ente, il collegamento al suo modulo è facoltativo |
| TRASP-13 | fatto | Responsabile della trasparenza (righe T-54..T-58) | indicato da chi ha il permesso della sezione, con nome e recapiti controllati; mostrato nella voce prevista dall'Allegato 1 della delibera ANAC 1310/2016; se manca, chi può rimediare lo vede |
| TRASP-14 | fatto | Piano dichiarato dall'ente e voce del PIAO (righe T-218..T-222) | l'ente dichiara PIAO, PIAO semplificato o piano anticorruzione, senza predefinito; con il PIAO la voce del piano anticorruzione lo dice e le voci dei piani assorbiti rimandano a lei; senza dichiarazione o senza PIAO niente sul sito; promemoria in bacheca dopo il 31 gennaio |
| TRASP-15 | fatto | Si carica un PDF che sembra una scansione, senza struttura, senza titolo o senza lingua (righe T-214..T-217) | avviso al redattore nel messaggio del caricamento e nel riquadro dei documenti, dichiarato come indizio; non sulla pagina pubblica |
| TRASP-16 | fatto | Flusso di pubblicazione senza la conferma sui dati personali (righe T-159..T-160) | non si conclude |
| TRASP-17 | fatto | Collaudo congiunto con l'albo (righe T-148..T-151); lo stesso documento caricato una volta per sezione, con l'atto tolto dall'albo, scaduto o oscurato (righe T-168..T-169) | politiche invertite entrambe corrette; ogni copia con la sua vita, la copia della trasparenza invariata |
| TRASP-18 | fatto | Sottosezione "Altri contenuti - Accessibilità" (righe T-223..T-228) | collegamento alla dichiarazione con riesame e scadenza, obiettivi come documento o collegamento, promemoria in bacheca per le due scadenze; niente sul sito senza dichiarazione |
| TRASP-19 | in corso | Pubblicazione e rimozione di una voce (righe T-51, T-62, T-67, T-68, T-95, T-101, T-106, T-109, T-144; mancano i passaggi fra gli stati editoriali, TRASP-28) | voci nel registro di core |
| TRASP-21 | fatto | Nome, indirizzo e versioni dei file di una voce su modulo (righe T-199..T-202) | nome con l'obbligo e le due date del dato come negli indirizzi della Guida ANAC, nome fisso dell'ultima versione, versioni precedenti scaricabili e ritirabili con un motivo |
| TRASP-22 | fatto | Si genera l'at_map (righe T-203..T-205, T-207) | valida contro lo schema ufficiale 2.0; ogni URL dichiarato porta alla sua voce. Lo schema 2.0 ammette il nodo dell'art. 23-bis, che compare; le voci dell'albero fuori dal modello no |
| TRASP-23 | fatto | Riga ATmap nel robots (righe T-206..T-207) | prodotta solo se attivata, e la documentazione la chiama raccomandazione |
| TRASP-24 | fatto | Richiesta anonima su ogni URL dell'at_map, fatta dal sito a se stesso (righe T-209..T-213) | HTTPS, risposta piena, nessun filtro; ogni scarto detto in bacheca. La richiesta da un altro server resta fuori dal plugin: la schermata la consiglia |
| TRASP-25 | fatto | Voce-rinvio con collegamento rotto (righe T-163..T-166) | esito negativo registrato con data, voce segnalata |
| TRASP-26 | fatto | Dato pubblicato con schema v1.0, arrivo di una v1.1 (righe T-31, T-34, T-37, T-42, T-44; la versione come data più impronta, righe T-193..T-195) | la v1.1 si affianca, il dato v1.0 resta valido e leggibile |
| TRASP-27 | fatto | Sottosezione dichiarata non applicabile (righe T-13..T-15, T-48) | stampa carattere per carattere la dicitura obbligata; lo stato sospeso esiste; la sottosezione vuota senza stato è segnalata |
| TRASP-28 | in corso | Ruoli della redazione (righe T-173..T-176); quattro stati del dato con i passaggi nel registro (righe T-177..T-181); segnalazione al RPCT (righe T-182..T-186); pubblicazione delle sole voci validate o provvisorie (righe T-187..T-192) | ruoli separati dall'amministrazione della sezione, permesso di validare a chi valida; passaggi tracciati; nei due stati di difformità la segnalazione al RPCT è registrata |
| TRASP-29 | fatto | Voce-rinvio verso una banca dati nazionale (righe T-92..T-98) | espone amministrazione titolare e destinatario dell'accesso civico; il caso senza banca dati non è configurabile come rinvio |
| art. 31 | da fare | Ente senza organismo di valutazione; nessun rilievo degli organi di controllo | il dato valida comunque: il campo facoltativo si omette, l'elenco vuoto si emette vuoto |

## Avvio del componente (righe T-01..T-10)

Non chiudono nessun TRASP-xx: costruiscono il piano su cui poggiano TRASP-03 e TRASP-17,
perche le due politiche della sezione esistono solo se il componente le dichiara al
meccanismo comune. Le righe T-03 e T-05 girano in avvii separati della suite (`composer
test:senza-core`, `composer test:core-incompatibile`): il loro caso non esiste in un
processo dove il meccanismo comune e caricato e compatibile.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-01 | fatto | La dipendenza e dichiarata in due posti: intestazione `Requires Plugins` e versione di interfaccia controllata all'avvio | coerenti; WordPress rifiuta una dipendenza inesistente con il codice dedicato |
| T-02 | fatto | Il file principale si carica senza il meccanismo comune | nessuna chiamata al caricamento, avvio agganciato a `plugins_loaded` |
| T-03 | fatto | Avvio senza il meccanismo comune, con il componente fra quelli attivi | resta attivo e inerte; l'avviso nomina componente, meccanismo da installare e la sola versione richiesta; riservato a chi attiva i componenti |
| T-04 | fatto | Criterio di compatibilita sui tre casi | inferiore con stesso maggiore: no; maggiore diverso: no; superiore: si |
| T-05 | fatto | Versione di interfaccia incompatibile, in un processo separato | componente disattivato, nessuna sezione, avviso con versione richiesta e trovata |
| T-06 | fatto | Avvio con versione compatibile | attivo, sezione registrata, nessun avviso |
| T-07 | fatto | Politiche rilette dal meccanismo comune | indicizzazione consentita, scadenza archivio. Non vacuità: con `vietata` o `irraggiungibile` nel codice la prova diventa rossa, perché i valori attesi sono scritti nella prova e non presi dalle costanti |
| T-08 | fatto | Avvio invocato due volte nella stessa richiesta | nessuna seconda registrazione, nessun avviso |
| T-09 | fatto | Sezione gia registrata da altri, con politiche diverse e identiche | conflitto in entrambi i casi, componente inerte, politiche altrui intatte, avviso riservato |
| T-10 | fatto | Filtro di scadenza del meccanismo comune non avviato | errore dedicato restituito, nessuna sezione, avviso presente |

## Motore dell'alberatura (righe T-11..T-19)

Provano il motore con un albero finto scritto per le prove, che non e l'albero
normativo: il motore conosce la forma del file e non il suo contenuto. L'albero vero
arriva come file di dati versionato e ha prove sue.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-11 | fatto | File dell'albero valido | caricato; la radice si chiama esattamente "Amministrazione trasparente"; i figli escono nell'ordine del file |
| T-12 | fatto | File dell'albero difettoso, un caso per difetto: file assente, JSON non valido, formato sconosciuto, dati incompleti, dicitura mancante, identificativo con caratteri non ammessi, identificativo duplicato, voce senza nome, radice assente o doppia, radice con nome diverso, padre inesistente, ciclo | rifiutato con un codice d'errore diverso per ogni difetto; nessun albero parziale |
| T-13 | fatto | Voce senza stato dichiarato | lo stato e "non dichiarato", non "applicabile"; la voce compare nell'elenco delle non dichiarate (TRASP-27) |
| T-14 | fatto | Stato impostato su una voce inesistente o con un valore fuori dai tre | rifiutato, niente scritto |
| T-15 | fatto | Voce "non applicabile" | la pagina stampa carattere per carattere "L'obbligo di pubblicazione non è applicabile all'amministrazione", con il testo atteso scritto nella prova e non letto dal file (TRASP-27) |
| T-16 | fatto | Pagina con il codice breve, visitatore anonimo | 200; la voce chiesta mostra nome, percorso e figli con i loro indirizzi stabili; senza parametro mostra la radice (TRASP-02) |
| T-17 | fatto | Parametro con una voce che non esiste | risposta 404, non la radice |
| T-18 | fatto | Pagina della sezione | nessun `noindex` nel metatag e nell'intestazione (TRASP-03); il componente non aggancia `wp_robots` e non aggiunge intestazioni; con il sito impostato a non farsi indicizzare compare un avviso per chi amministra. La politica del meccanismo comune non c'entra: la pagina e una pagina ordinaria. Non vacuità: un `noindex` aggiunto dal componente, nel metatag o nell'intestazione `X-Robots-Tag`, anche con una funzione senza nome, rende rossa la prova |
| T-19 | fatto | Albero non disponibile all'avvio | avviso riservato a chi attiva i componenti; il codice breve non disegna un albero vuoto o parziale |

## Albero normativo (righe T-20..T-25)

Provano il file dell'albero in vigore, `dati/alberatura/2026-10-29.json`, contro le fonti: Allegato A del d.lgs.
33/2013, Allegato 1 della delibera ANAC 1310/2016, art. 23-bis. I nomi attesi sono scritti
nella prova e non letti dal file, altrimenti la prova confronterebbe il file con se stesso.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-20 | fatto | Il file distribuito con il componente | supera tutti i controlli del motore; la radice e `amministrazione_trasparente` |
| T-21 | fatto | Voci di primo livello | 23, con nomi e ordine dell'Allegato A, carattere per carattere |
| T-22 | fatto | Voce dell'art. 23-bis | esiste "Controlli sulle attività economiche" con riferimento all'art. 23-bis; "Controlli sulle imprese" non esiste in nessun livello |
| T-23 | fatto | Voci di secondo livello | per ogni voce di primo livello, i figli con nomi e ordine dell'Allegato 1 (65 in tutto); le voci sui pagamenti sotto "Pagamenti dell'amministrazione"; nessun terzo livello |
| T-24 | fatto | Identificativi | i 68 identificativi del modello `at_map` che hanno una voce nelle fonti coincidono con quelli dell'albero |
| T-25 | fatto | Dicitura e fonti | dicitura del non applicabile carattere per carattere; fonti con titolo, indirizzo o estremi e data di consultazione; fonte dichiarata per ogni dicitura |

## Motore degli schemi (righe T-26..T-33)

Provano il motore con schemi finti scritti per le prove, nella stessa forma dei file ANAC
(draft-07, riferimenti esterni a indirizzi assoluti). Gli schemi ufficiali entrano come file
di dati e hanno prove loro. La libreria di validazione e opis/json-schema (Apache-2.0),
distribuita con i nomi prefissati.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-26 | fatto | Libreria nel pacchetto distribuito | presente solo con i nomi prefissati; con una seconda copia della stessa libreria gia caricata da un altro componente la validazione funziona e usa la propria |
| T-27 | fatto | Catalogo degli schemi valido | caricato; per ogni versione: obbligo, versione, data di approvazione ANAC, data di entrata in vigore, fonte, file; versioni dello stesso obbligo in ordine di entrata in vigore; un file che comincia con il segno BOM, come quelli ufficiali, si legge |
| T-28 | fatto | Catalogo difettoso, un caso per difetto: file assente, JSON non valido, formato sconosciuto, due file con lo stesso identificativo di schema nella stessa versione, data non valida, fonte mancante, file dello schema assente, schema non JSON, riferimento esterno senza file locale, file comune elencato da una versione ma assente dal catalogo, rimando a una definizione che non esiste nel file indicato (in un altro file o nello stesso). Poi, su un catalogo con due obblighi: impronta del file assente o scritta in una forma non valida, impronta dichiarata diversa, file cambiato dopo la dichiarazione, versione doppia (stessa data e stessa impronta), due versioni in vigore dallo stesso giorno; impronta sbagliata di un file comune usato da tutti | i difetti della prima serie: rifiutato con un codice d'errore diverso per ogni difetto, nessun catalogo parziale. Quelli della seconda: il catalogo si carica, l'obbligo che usa quel file è sospeso con un codice per difetto e un motivo che lo nomina, non ha versioni da usare nemmeno con il codice di prima, l'altro obbligo resta in funzione; il file comune sospende tutti e due |
| T-29 | fatto | Dato contro lo schema finto | il dato conforme passa; un dato difforme e respinto e l'errore indica il percorso del campo e la regola violata |
| T-30 | fatto | Validazione senza rete | i riferimenti a indirizzi esterni si risolvono solo sui file locali del catalogo; nessuna richiesta di rete parte, anche quando la rete e disponibile |
| T-31 | fatto | Due versioni dello stesso obbligo (TRASP-26) | il dato nuovo prende la versione in vigore alla data di oggi nel fuso del sito; il dato raccolto con la versione precedente resta valido e si valida con la sua; una versione non ancora in vigore non si sceglie da sola |
| T-32 | fatto | [statico] nomi dei campi di tutti gli schemi, quelli di `schemas/` e quelli finti delle prove, nei sorgenti PHP (TRASP-06) | assenti. Non vacuita: un nome di campo scritto in un commento di `src/` rende rossa la prova; ogni file di schema ufficiale deve dare almeno un nome, e la raccolta deve contenerne uno degli schemi ufficiali, cosi la prova non resta verde se smette di leggerli |
| T-33 | fatto | Schema in piu aggiunto come solo file (TRASP-06) | un terzo schema finto, aggiunto al catalogo delle prove senza toccare il PHP, si carica e valida |

## Schemi ufficiali ANAC (righe T-34..T-36)

I file dell'Autorita come dati, scaricati dalla Guida Online del Portale Servizi ANAC, e gli
esempi compilati che la stessa guida pubblica. Si valida sempre contro quei file: se un
esempio ufficiale non passa, il difetto e nostro.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-34 | fatto | Catalogo ufficiale (TRASP-05, TRASP-26) | `schemas/catalogo.json` si carica; ha gli obblighi degli artt. 4-bis, 13 e 31, ciascuno con una versione in vigore oggi, date e fonte all'indirizzo ANAC; ogni file e identico byte per byte a quello scaricato (impronta SHA-256 nel catalogo) e il suo nome coincide con la fine del suo `$id`. ogni voce dichiara anche l'impronta del contenuto del suo file, nessun obbligo è sospeso, i codici in vigore sono quelli fissati nella prova (cambiano solo se cambiano i file) e il codice di prima `1.0@2026-06-10` indica la stessa versione. Non vacuita: un byte cambiato in uno schema rende rossa la prova |
| T-35 | fatto | Esempi ufficiali ANAC (TRASP-05) | i sette esempi compilati della guida (art. 13: pubbliche amministrazioni, ordini e collegi, societa ed enti; art. 31: organismo indipendente di valutazione, organi di revisione, Corte dei conti; art. 4-bis), cosi come scaricati e quindi con il segno BOM, passano senza nessuna richiesta di rete |
| T-36 | fatto | Esempi ufficiali rotti apposta (TRASP-05), un caso per rottura: campo obbligatorio tolto, data non GG/MM/AAAA, campo non previsto, valore fuori elenco, recapito senza posta elettronica, importo senza decimali, trimestre fuori intervallo, indirizzo del documento senza protocollo | ciascuno respinto, con il percorso del campo sbagliato e la regola violata |
| T-37 | fatto | Stesso numero di versione, stessa data di approvazione, stesso identificativo, contenuto diverso (TRASP-26) | due versioni "1.0" dello stesso obbligo approvate lo stesso giorno, file con lo stesso `$id` e un file comune ripubblicato anch'esso con lo stesso `$id`, si caricano insieme; il codice è data più le prime 16 cifre dell'impronta del contenuto (`AAAA-MM-GG#` e 16 cifre esadecimali); né il solo numero né numero e data bastano; ogni versione si controlla solo con i suoi file, quindi un dato passa con una e non con l'altra; a capo CRLF, segno BOM, spazi, ordine delle chiavi e barre protette non cambiano l'impronta, un valore sì; a parole ciascuna aggiunge la data del testo dal catalogo, "testo del" la data della Guida o "testo preso il" il giorno in cui il file è stato preso; con lo stesso numero e date diverse, o senza gemelle, la frase resta "versione 1.0 del 01/12/2019" |

## Voce e modulo di compilazione (righe T-38..T-45)

Il tipo della voce, i permessi, la pubblicazione chiusa (T2c-1), poi il modulo generato dallo schema (T2c-2). La pubblicazione si apre con gli stati editoriali (T5).

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-38 | fatto | Tipo della voce di trasparenza (TRASP-05) | registrato attraverso il componente comune nella sezione della trasparenza, con `show_in_rest` dichiarato falso; una richiesta anonima all'indirizzo di una voce non la mostra; il menu compare in amministrazione |
| T-39 | fatto | Permessi della voce | chiesti al componente comune e assegnati all'amministratore a ogni cambio della versione installata; un utente Autore o Redattore di WordPress non vede e non modifica le voci. [statico] i nomi dei permessi derivati non compaiono nei sorgenti |
| T-40 | fatto | Pubblicazione chiusa fino agli stati editoriali (TRASP-28); dal passo 1d aperta ai soli dati validati o provvisori, riga T-187 | ogni tentativo di pubblicare una voce senza dato conforme, dalla schermata, da codice o per programmazione, lascia la voce in bozza con il motivo; dopo ogni strada lo stato riletto e l'ultimo cambio di stato nel registro del componente comune dicono la stessa cosa; un aggancio al cambio di stato con priorita normale legge gia la bozza nella banca dati. Limite dichiarato fino a T5: gli agganci specifici del passaggio a pubblicata partono ancora |
| T-41 | fatto | Modulo generato dallo schema (TRASP-05, TRASP-06) | per l'art. 13 il modulo ha un campo per ogni proprieta raggiunta dallo schema, con gruppi per gli oggetti, serie per gli elenchi, scelta per gli elenchi chiusi di valori ed etichetta presa dallo schema; un quarto schema finto, aggiunto come solo file, produce il suo modulo senza toccare il PHP |
| T-42 | fatto | Giro completo con l'esempio ufficiale (TRASP-05, TRASP-26) | l'esempio dell'art. 13 inserito nel modulo e salvato da un dato identico all'esempio, conforme; la voce conserva obbligo e codice di versione; il riquadro dice con quale versione, per esempio "versione 1.0 del 10/06/2026". Il giro resta identico anche con un indirizzo che contiene %20 e un carattere UTF-8 codificato, e con un organo senza uffici (elenco obbligatorio vuoto), dopo due salvataggi |
| T-43 | fatto | Dato difforme dal modulo | salvato in bozza con i difetti, ciascuno mostrato in italiano accanto al campo del suo percorso; un campo vuoto non entra nel dato come testo vuoto; l'esito vale solo per il dato da cui e nato: se il dato salvato cambia per un'altra strada, la voce risulta non controllata; un invio troncato dal limite di campi del server (manca il marcatore dopo l'ultimo campo) non tocca dato ed esito e lascia un avviso con il limite, e vicino al limite il riquadro avvisa prima dell'invio |
| T-44 | fatto | Versione fissata alla raccolta (TRASP-26) | una voce raccolta con una versione si ricontrolla con quella anche quando ne entra in vigore una nuova; il modulo non cambia obbligo ne versione di una voce gia legata; il primo legame non si scrive se un'altra richiesta l'ha gia scritto nel frattempo |
| T-45 | fatto | Sicurezza del salvataggio | senza nonce valido o senza il permesso sulla voce non si scrive niente; il nonce vale per una sola voce, e quello di una voce non scrive su un'altra; un valore con marcatori HTML esce come testo, non come marcatori |

## Schermata di gestione degli stati (righe T-46..T-53)

Provano la schermata in cui l'amministrazione dichiara lo stato di ogni voce, il permesso
che la apre e la traccia che ogni cambio lascia nel registro delle modifiche del meccanismo
comune. Scheda: `docs/implementazione/gestione-stati.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-46 | fatto | Prima installazione; permesso poi tolto dall'amministratore; tolto e con la lettura dell'assegnazione fallita; ruolo di amministratore assente | il permesso va al solo amministratore, una volta; tolto, non torna alla richiesta dopo; con la lettura fallita i ruoli non si toccano e chi gestisce i componenti vede l'errore; senza il ruolo niente si assegna e la prima installazione resta da fare |
| T-47 | fatto | Nessun ruolo ha il permesso della sezione | avviso a chi gestisce i componenti, con il nome del permesso; nessun avviso a chi non li gestisce, ne quando un ruolo lo ha |
| T-48 | fatto | Menu e schermata, con e senza permesso | la voce di menu chiede il permesso della sezione; amministratore del sito senza quel permesso: schermata non agganciata e rifiutata se aperta; con il permesso: tutte le voci tranne la radice, "Da scegliere" solo per le non dichiarate, stato attuale selezionato, effetti spiegati con le frasi dell'albero, conteggio delle voci senza stato (TRASP-27) |
| T-49 | fatto | [attacco] Salvataggio senza permesso, senza nonce, con il nonce di un'altra azione, con un nonce non testuale, con il nonce di un altro utente | rifiutato; niente scritto, niente nel registro |
| T-50 | fatto | Salvataggio valido; campo vuoto; [attacco] richiesta con una voce buona e un difetto: voce inesistente, valore fuori dai tre o con uno spazio, radice, valore non testuale, identificativo numerico, campo che non e un elenco; [attacco] stato di partenza mancante, fuori dai tre, non testuale | i cambi validi si salvano, il campo vuoto non cambia niente e uno stato dichiarato non torna non dichiarato; con un difetto non si scrive niente, nemmeno la voce buona |
| T-51 | fatto | Cambi di stato, stato rimandato uguale, registro che rifiuta la seconda scrittura, stato non scritto alla seconda scrittura; lettura degli stati fallita con altre voci dichiarate; valore conservato che non e un elenco | una voce di registro per cambio, con voce, stato prima e dopo, utente, senza contenuto; lo stato uguale non si registra; il rifiuto del registro ferma quel cambio e i successivi, l'esito dice quanti sono passati; lo stato non scritto ferma il salvataggio, l'esito non è "salvato" e dice che il registro ha un cambio non avvenuto; con la lettura fallita o il valore che non e un elenco non si scrive niente, né stato né registro, e le altre voci restano dichiarate |
| T-52 | fatto | Albero non disponibile; sezione non registrata | salvataggio rifiutato e schermata senza modulo, con il motivo; senza sezione nessuna voce di menu e nessun permesso assegnato |
| T-53 | fatto | [attacco] Un altro salvataggio tiene il blocco; lo stato cambia nella banca dati dopo che la richiesta lo ha letto; due moduli completi aperti sullo stesso stato, poi un terzo che cambia in modo diverso una voce già cambiata | rifiutato dopo l'attesa, niente scritto, poi di nuovo possibile; lo stato di partenza si rilegge dalla banca dati, quindi il "prima" del registro e quello vero e il cambio dell'altra richiesta resta; il modulo porta lo stato che mostrava e si applicano solo le voci cambiate, quindi il secondo modulo non riporta indietro le voci del primo; il terzo e un conflitto, non salva niente e nomina la voce |

## Responsabile della trasparenza (righe T-54..T-58)

Provano dove il file dell'albero dice di mostrare i dati che non sono voci, la schermata
in cui l'amministrazione indica il responsabile della prevenzione della corruzione e della
trasparenza, e il riquadro che la pagina pubblica ne mostra. Scheda:
`docs/implementazione/responsabile.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-54 | fatto | File dell'albero con collocazioni, senza, e con collocazioni sbagliate: non elenco, voce inesistente, radice, nome del dato non valido o numerico, voce non testuale | lette quelle valide; senza, nessuna collocazione inventata; ogni sbaglio rifiuta il file con `trasparenza_albero_collocazione` |
| T-55 | fatto | Collocazione del responsabile nell'albero distribuito; versione dell'albero che la porta | voce "Prevenzione della Corruzione" sotto "Altri contenuti", con il testo atteso scritto nella prova; fonte dichiarata e presente fra le fonti del file; la collocazione arriva con la versione 2026-10-28, in un file suo, uguale alla 2026-10-24 salvo le collocazioni; la 2026-10-24 resta accanto, con l'impronta attesa scritta nella prova |
| T-56 | fatto | Dati validi, minimi, [attacco] sbagliati: nome vuoto, con codice, su due righe, oltre 200 caratteri, non testuale; email vuota, non valida, con codice; telefono con lettere o codice; atto di nomina con schema `javascript:`, senza schema, relativo, senza protocollo, con virgolette o spazi; dati conservati estranei | i validi passano ripuliti dagli spazi ai bordi, telefono e nomina facoltativi; ogni sbaglio si rifiuta invece di salvarlo cambiato; i dati conservati estranei valgono come non indicati |
| T-57 | fatto | Menu e schermata con e senza permesso; [attacco] salvataggio senza permesso, senza nonce, con il nonce di un'altra azione, non testuale o di un altro utente; salvataggio valido, uguale, sbagliato; [attacco] valori di partenza mancanti o non testuali; due moduli completi aperti insieme, su campi diversi e sullo stesso campo; [attacco] due moduli insieme con un rifiuto rimostrato e reinviato; lettura dei dati attuali fallita; registro che rifiuta; dati non scritti; [attacco] un altro salvataggio tiene il blocco; avviso | sottovoce con il permesso della sezione, schermata rifiutata senza; rifiuti senza scrivere niente; una voce di registro per salvataggio con i soli nomi dei campi cambiati e nessun valore personale; dati uguali non registrati; con uno sbaglio niente scritto e il modulo rimostra quanto inviato; il modulo porta i valori della banca dati all'apertura, anche quando rimostra quanto inviato; partenza mancante: niente scritto; due moduli su campi diversi: si applicano solo i campi cambiati, e il registro dice solo quelli; sullo stesso campo: conflitto, niente scritto e niente nel registro; il modulo rimostrato dopo un rifiuto porta le partenze della richiesta rifiutata, e il reinvio non riporta indietro i campi cambiati da altri; lettura fallita: niente scritto e niente nel registro, i dati di prima restano; registro che rifiuta: niente scritto; dati non scritti: esito di errore che dice del cambio non avvenuto; blocco tenuto: rinuncia senza scrivere; avviso solo a chi ha il permesso, sulla bacheca e sulle schermate della sezione, finché il responsabile manca |
| T-58 | fatto | Pagina pubblica con il responsabile indicato, senza campi facoltativi, non indicato, albero senza collocazione | riquadro solo nella voce indicata, dati in uscita sicura, recapito email come collegamento; righe facoltative assenti se vuote; nessun riquadro senza dati o senza collocazione |

## Contenuti delle voci (righe T-59..T-62)

Provano il contenuto libero della sezione, testo con titolo, e la scelta della voce in cui
sta. Scheda: `docs/implementazione/contenuti-voci.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-59 | fatto | Tipo registrato; [attacco] richiesta anonima per identificativo e per ricerca di un contenuto pubblicato con fine lontana; sezione non registrata | il tipo passa dal componente comune nella sezione, fuori da REST, non pubblico, sottovoce del menu "Trasparenza", con testo e revisioni; l'anonimo non lo trova; senza sezione il tipo non si registra e i permessi non si assegnano |
| T-60 | fatto | Permessi del tipo tolti e riassegnati dall'installazione; ruoli Autore, Redattore, Collaboratore | permessi propri del tipo, diversi da quelli della voce, all'amministratore; gli altri ruoli non vedono e non modificano |
| T-61 | fatto | Riquadro con e senza voce, con una voce che l'albero non ammette piu, albero di una sola voce; salvataggio valido, cambio, stessa voce; [attacco] radice, voce con sottovoci, inesistente, con codice, non testuale; partenza mancante o non testuale; nonce mancante o di un altro contenuto; contenuto di un altro tipo; utente senza permesso; due moduli aperti insieme; lettura fallita; più voci memorizzate, scelta dal riquadro con e senza partenza, registro che rifiuta, voce nuova non scritta; albero non disponibile; registro che rifiuta; dato non scritto; blocco tenuto; salvataggio di due contenuti uno dopo l'altro, con e senza riquadro | solo le voci senza sottovoci, con il percorso, mai la radice; "Da scegliere" e l'avviso finché manca una voce valida; ogni cambio lascia una voce di registro con prima e dopo, scritta prima del dato; la stessa voce non si registra; ogni rifiuto e ogni guasto: niente scritto e niente nel registro, con il motivo; il secondo modulo che cambia la voce e un conflitto, quello che sceglie la voce gia scritta no; dato non scritto: esito che dice del cambio non avvenuto; più voci: il riquadro lo dice, la scelta con partenza vuota lascia una voce sola dopo una voce di registro con quelle trovate, con partenza è un conflitto, con il registro che rifiuta le righe restano, con la voce non scritta l'esito lo dice; l'esito si mostra una volta, solo a chi ha salvato e solo sulla schermata di quel contenuto, e due salvataggi vicini di contenuti diversi non si confondono; senza riquadro la voce non si tocca |
| T-62 | fatto | Creazione, pubblicazione, modifica e cestino di un contenuto | righe del registro del componente comune con sezione, tipo, contenuto e utente, compresi pubblicazione e rimozione |

## Fine della pubblicazione dei contenuti (righe T-63..T-66)

Provano la data da cui decorre l'obbligo e la fine della pubblicazione calcolata secondo
l'art. 8, c. 3, del d.lgs. 33/2013 (TRASP-08). Scheda: `docs/implementazione/fine-pubblicazione.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-63 | fatto | Durata nell'albero in vigore; versione che la porta; [attacco] durate non valide nel file | cinque anni, numero scritto nella prova, con la fonte fra le fonti del file; la durata arriva con la versione 2026-10-28-2, in un file suo, uguale alla 2026-10-28 salvo durata e fonte; la 2026-10-28 resta accanto, con l'impronta attesa scritta nella prova, e si legge senza durata; zero, negativi, testo, decimali, vero, nullo, chiavi in più o diverse: il file si rifiuta; senza durata il file si carica e la durata non c'è |
| T-64 | fatto | Fine per legge da decorrenze a cavallo d'anno, 29 febbraio, durate diverse, limite del 9999; [attacco] date non vere o scritte in altro modo; albero con un'altra durata | 31 dicembre di tanti anni dopo la decorrenza quanti ne dice l'albero; oltre il 9999 nessuna fine; solo AAAA-MM-GG vere del calendario, senza spazi, a capo o altro intorno; la durata si legge dall'albero in vigore, non dal codice |
| T-65 | fatto | Riquadro con e senza data, con un valore con codice; salvataggio, stessa data, cambio; [attacco] date non valide, data non testuale, partenza mancante o non testuale, nonce mancante o di un altro contenuto, contenuto di un altro tipo, utente senza permesso, data cancellata; due moduli aperti insieme; lettura fallita della data o della fine; più date memorizzate; albero non disponibile o senza durata; registro che rifiuta; data non scritta; fine rifiutata da core; versione dell'albero con un'altra durata; blocco tenuto; salvataggio di due contenuti uno dopo l'altro, con e senza riquadro | avviso finché il contenuto non ha una fine valida; fine mostrata; valori non validi mai mostrati come data e sempre con escaping; ogni cambio lascia una voce di registro con data, ultimo giorno degli effetti, cessazione e fine di prima e di dopo, scritta prima dei dati; la stessa data con la fine giusta non si registra; ogni rifiuto e ogni guasto: niente scritto e niente nel registro, con il motivo; la data scritta non si toglie; il secondo modulo che cambia la data è un conflitto; più date: il riquadro lo dice, con partenza è un conflitto, con partenza vuota resta una riga dopo una voce di registro con quelle trovate; data non scritta: la fine non si tocca; fine rifiutata: l'esito lo dice, il riquadro mostra la differenza, e un nuovo salvataggio la riallinea, anche dopo un cambio di durata; l'esito si mostra una volta, solo a chi ha salvato, solo sulla schermata di quel contenuto; senza riquadro niente si tocca e nessun esito |
| T-66 | fatto | Contenuto pubblicato senza data, con la data di oggi, con decorrenza di cinque e di sei anni fa | per il componente comune: scaduto senza data; visibile con la data di oggi; visibile fino al 31 dicembre di quest'anno con decorrenza di cinque anni fa; scaduto con decorrenza di sei anni fa |

## Documenti dei contenuti (righe T-67..T-70)

Provano i documenti allegati a un contenuto, depositati dal componente comune con file veri
e la verifica della protezione fatta rispondere da un server finto. Scheda:
`docs/implementazione/documenti-contenuti.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-67 | fatto | Deposito su un contenuto in bozza e su uno pubblicato, due di seguito; [attacco] tipo di file non ammesso, file non arrivato da un caricamento HTTP, protezione non verificata; nonce mancante o di un altro contenuto, contenuto di un altro tipo, utente senza permesso; caricamento non riuscito; valori di rimozione non validi, non in elenco, con spazi o a capo, troppo lunghi; registro che rifiuta, anche con l'allegato che non si toglie o con il file che resta sul disco; blocco tenuto | il file sta nella cartella protetta con la marca del componente comune, compare fra i documenti in ordine di deposito, e lascia una voce di registro con operazione, allegato, nome e impronta del componente comune; ogni rifiuto: niente depositato, niente sul disco, niente nel registro, con il motivo; il file indicato come caricamento resta dov'era; registro che rifiuta: l'allegato appena depositato si toglie con il file, e se l'allegato o il file restano l'esito lo dice, con il nome del file e mai il percorso; nessun file e niente da togliere: nessun esito |
| T-68 | fatto | Rimozione su un contenuto in bozza, chiesta due volte nella stessa richiesta, ripetuta; contenuto pubblicato e poi rimesso in bozza; [attacco] contenuto pubblicato, allegato di un altro contenuto, allegato non depositato dal componente comune, numero con caratteri in più, altro tipo, utente senza permesso; lettura fallita degli allegati o dello stato; registro che rifiuta; allegato non cancellato; riga cancellata e file rimasto sul disco; lettura fallita dopo la cancellazione | l'allegato e il suo file spariscono dopo una voce di registro con nome e impronta; una sola rimozione per allegato; rimesso in bozza si toglie; ogni rifiuto e ogni guasto: niente tolto, niente nel registro salvo la rimozione non avvenuta, che l'esito dichiara; file rimasto: esito proprio con il nome del file e mai il percorso, e una voce di registro `file_rimasto` che richiama quella della rimozione; senza poter controllare la cancellazione l'esito chiede di controllare |
| T-69 | fatto | Riquadro senza documenti, con un documento, su un contenuto pubblicato; modulo della schermata; lettura fallita | nonce, campo del file, "Nessun allegato."; nome del file con il collegamento amministrativo del componente comune e la casella per togliere; pubblicato: nessuna casella e l'avviso su come togliere; il modulo porta i file solo sulla schermata dei contenuti; con la lettura fallita il riquadro lo dice |
| T-70 | fatto | Salvataggio del contenuto con una rimozione e un file non caricato via HTTP; secondo contenuto salvato subito dopo; salvataggio senza riquadro | la rimozione avviene, il file non si deposita e resta dov'era; gli esiti si mostrano una volta, solo a chi ha salvato, solo sulla schermata di quel contenuto, e non si confondono fra contenuti; senza riquadro niente si tocca e nessun esito |

## Contenuti sulla pagina pubblica (righe T-71..T-74)

Provano quali contenuti compaiono nella pagina pubblica della sezione, con quali date e con
quale testo. Scheda: `docs/implementazione/pagina-pubblica-contenuti.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-71 | fatto | Da anonimo, un contenuto pubblicato con voce valida e fine futura; [attacco] contenuti in bozza, in revisione, privati, pianificati, cestinati, con password, senza fine, con la fine passata, con più fini, senza voce, con più voci, con una voce che ha sottovoci o che l'albero non ha, di un altro tipo; un altro componente che allarga l'interrogazione; un contenuto con la fine oggi e l'orologio portato a domani; quattro contenuti di date diverse, due con la stessa | il primo compare solo nella sua voce, con titolo e testo, e la voce sopra non lo ripete; nessuno degli altri compare, nemmeno con l'interrogazione allargata; quello che scade sparisce senza che nessuno lo sposti, e resta pubblicato; i più recenti per primi, a parità di data l'ultimo creato |
| T-72 | fatto | Contenuti in tre voci con date di ultima modifica diverse, una alle 23:30 in UTC; voce vuota; contenuti nascosti più recenti di quelli visibili | ogni contenuto ha la sua data, la voce la più recente dei suoi, ogni voce sopra e la pagina della sezione la più recente fra quelle sotto, tutte nel fuso del sito (le 23:30 in UTC a Roma sono il giorno dopo); voce senza niente di visibile: nessuna data; i nascosti non spostano la data |
| T-73 | fatto | [attacco] titolo e testo con codice, gestori di eventi, collegamenti `javascript:` e un codice breve, scritti nella banca dati senza il filtro del salvataggio; un amministratore apre la pagina | il codice si toglie, il testo ammesso resta, il codice breve resta testo e non si esegue; l'amministratore vede esattamente la pagina del pubblico |

| T-74 | fatto | [guasto] lettura fallita dell'elenco dei contenuti, del caricamento di un contenuto, della sua voce o della sua fine; voce davvero vuota | la voce, quelle sopra e la pagina della sezione mostrano l'avviso di indisponibilità al posto di contenuti e date, senza dettagli del guasto; tolto il guasto il contenuto torna; una voce vuota non mostra l'avviso |
## Voci coperte da un modulo ANAC (righe T-75..T-77)

Provano l'elenco delle voci coperte da un modulo ANAC nel file dell'albero e l'avviso
all'addetto nel riquadro del contenuto. Scheda: `docs/implementazione/voci-con-modulo.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-75 | fatto | Elenco nell'albero in vigore; versione che lo porta | sette voci, scritte nella prova: tre per l'art. 13, tre per l'art. 31, una per l'art. 4-bis, ciascuna con un riferimento che cita l'articolo del modulo, e ogni modulo ha versioni nel catalogo degli schemi; fonte dichiarata e presente fra le fonti del file; l'elenco arriva con la versione 2026-10-29, ora in vigore, uguale alla 2026-10-28-2 salvo elenco e fonte; la 2026-10-28-2 resta accanto, con l'impronta attesa scritta nella prova, e si legge senza moduli |
| T-76 | fatto | [attacco] elenchi non validi nel file: non un oggetto, senza nomi, identificativo strano o troppo lungo, modulo non oggetto, senza nome o senza voci, chiave in più, nome vuoto, non testo o troppo lungo, voci vuote o con nomi, voce non testo, inesistente, radice, con sottovoci, ripetuta, in due moduli; nome con spazi ai bordi; elenco vuoto; senza elenco | ogni sbaglio rifiuta il file con `trasparenza_albero_moduli`; il nome si ripulisce; elenco vuoto e file senza elenco si caricano, e nessuna voce ha un modulo |
| T-77 | fatto | Riquadro di un contenuto collocato in una voce degli artt. 13, 31 e 4-bis; in una voce senza modulo, in una con sottovoci, in nessuna; utente che non può creare voci; catalogo senza versioni per quei moduli; catalogo non leggibile | avviso con il nome del modulo e la versione in vigore detta con la sua data, che i dati del modulo restano in bozza e che al pubblico arriva il testo, e collegamento per compilare il modulo; nessun avviso senza modulo; senza permesso l'avviso c'è e il collegamento no; senza versione in vigore e senza catalogo l'avviso lo dice, senza collegamento |

## Documenti scaricabili dalla pagina pubblica (righe T-78..T-80)

Provano i documenti dei contenuti sulla pagina pubblica e il loro scaricamento dal punto
pubblico del componente comune, con file veri depositati e risposte raccolte al posto
dell'emissione. Scheda: `docs/implementazione/documenti-pubblici.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-78 | fatto | Contenuto con due documenti; contenuto senza documenti; documento cestinato; [guasto] riga del file registrato mancante, file sparito dal disco; [guasto] lettura fallita dei documenti | sotto il contenuto l'elenco dei documenti, in ordine di deposito, con l'indirizzo pubblico del componente comune e il nome del file, mai l'indirizzo della cartella dei caricamenti; senza documenti nessun elenco; il cestinato non si elenca e non si scarica; senza la riga del file o senza il file sul disco il nome resta (il titolo dell'allegato se manca la riga), senza collegamento e con "(file non disponibile)"; con la lettura fallita l'avviso di indisponibilità al posto di contenuti e date |
| T-79 | fatto | Da anonimo, documento di un contenuto mostrato sulla pagina; [attacco] contenuto pubblicato senza voce, con una voce che ha sottovoci, con una voce che l'albero non ha, con più voci; in bozza, con password, con la fine passata; [guasto] lettura fallita della voce | il primo si scarica; tutti gli altri no, anche con l'indirizzo, e non compaiono sulla pagina |
| T-80 | fatto | La funzione dichiarata al componente comune chiamata con il contenuto come testo, nullo, zero, di un altro tipo, e senza albero in vigore | sempre no; senza albero anche il punto pubblico rifiuta |

## Pubblicazione finché l'atto produce effetti (righe T-81..T-83)

Provano la seconda data del riquadro "Pubblicazione", l'ultimo giorno in cui l'atto produce
effetti, secondo l'art. 8, c. 3, del d.lgs. 33/2013 (TRASP-08). Scheda:
`docs/implementazione/effetti-oltre-cinque-anni.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-81 | fatto | Fine con effetti assenti, lo stesso giorno della decorrenza, prima, uguale e dopo la fine di legge, al 9999, con un'altra durata; decorrenza oltre il 9999; [attacco] effetti non veri o scritti in altro modo, non testuali, partenza non testuale, campo o partenza mancanti, effetti senza decorrenza, effetti prima della decorrenza | la più lontana fra la fine di legge e gli effetti, mai prima di quella di legge; senza fine di legge nessuna fine; ogni attacco: niente scritto, niente nel registro, con il motivo; lo stesso giorno della decorrenza si accetta |
| T-82 | fatto | Riquadro con e senza effetti, con effetti che prolungano e che non prolungano; salvataggio, stessa data, cambio, rimozione; [attacco] due moduli aperti insieme, rimozione di una data non vista, valore con codice, lettura fallita degli effetti, più date degli effetti memorizzate; [guasto] effetti non scritti o non tolti | campo e partenza nel riquadro; il riquadro dice se la fine viene dagli effetti o se gli effetti non la prolungano; ogni cambio, rimozione compresa, lascia una voce di registro con effetti e fine di prima e di dopo; la stessa data non si registra; il secondo modulo e la rimozione non vista sono conflitti; valori non validi mai mostrati come data e sempre con escaping; lettura fallita: niente scritto e niente nel registro; più date: il riquadro lo dice, con partenza è un conflitto, con partenza vuota resta quella scritta o nessuna, dopo una voce di registro con quelle trovate; effetti non scritti o non tolti: l'esito lo dice e la fine non si tocca |
| T-83 | fatto | Contenuto pubblicato con decorrenza di sei anni fa, senza effetti, con effetti fino a oggi, fino a ieri, fino al prossimo anno, con gli effetti tolti | per il componente comune: scaduto senza effetti; visibile con effetti fino a oggi compreso; scaduto con effetti fino a ieri; visibile con effetti fino al prossimo anno; scaduto di nuovo con gli effetti tolti |

## Tre anni dalla cessazione per titolari e consulenti (righe T-84..T-89)

Provano le voci che l'albero lega alla cessazione e la data di cessazione del riquadro
"Pubblicazione", secondo gli artt. 14, c. 2, e 15, c. 4, del d.lgs. 33/2013, fatti salvi
dall'art. 8, c. 3 (TRASP-08). Scheda: `docs/implementazione/cessazione-per-voce.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-84 | fatto | Elenco nell'albero in vigore; versione che lo porta | sei voci, scritte nella prova: cinque dell'art. 14, c. 2, e una dell'art. 15, c. 4, ciascuna con un riferimento che cita il suo articolo, tre anni, il nome della regola e la fonte fra le fonti del file, su Normattiva; zero anni per i dati patrimoniali nella regola dell'art. 14, nessun termine in quella dell'art. 15; l'elenco arriva con la versione 2026-10-29-2, uguale alla 2026-10-29 salvo elenco e fonti; la 2026-10-29 resta accanto, con l'impronta attesa scritta nella prova, e si legge senza elenco |
| T-85 | fatto | [attacco] elenchi non validi nel file: non un oggetto, senza nomi, identificativo strano o lungo, regola non oggetto, chiavi mancanti o in più, nome vuoto o lungo, anni zero, testo o decimali, fonte non testo o non fra le fonti, anni dei dati patrimoniali negativi, testo, decimali o oltre gli anni della regola, voci vuote o con nomi, voce non testo, inesistente, radice, con sottovoci, ripetuta, in due regole | il file si rifiuta; il nome si ripulisce dagli spazi; gli anni dei dati patrimoniali fino a quelli della regola si accettano; un elenco vuoto, o nessun elenco, si accetta e nessuna voce segue la cessazione |
| T-86 | fatto | Fine da cessazioni a cavallo d'anno, dal 29 febbraio, con anni diversi, al limite del 9999 | lo stesso giorno, tanti anni dopo; dal 29 febbraio il 1° marzo se il giorno manca; oltre il 9999 nessuna fine |
| T-87 | fatto | Riquadro in una voce della cessazione e fuori; salvataggio, stessa data, proroga, rimozione; voce cambiata dopo la cessazione; voce e cessazione nello stesso salvataggio; [attacco] date non valide o non testuali, campo o partenza mancanti, cessazione prima della decorrenza, con la fine degli effetti, senza decorrenza, oltre il 9999, in una voce senza regola, senza voce, con più voci; due moduli aperti insieme, rimozione non vista, valore con codice, lettura fallita della cessazione o della voce, più date memorizzate; [guasto] cessazione non scritta o non tolta | campo visibile solo nelle voci della cessazione, o se una data c'è già; la fine viene dalla cessazione e il riquadro lo dice; senza cessazione torna la regola generale e il riquadro chiede la data; ogni cambio lascia una voce di registro con cessazione e fine di prima e di dopo; ogni attacco: niente scritto, niente nel registro, con il motivo; voce cambiata: il riquadro chiede di togliere la data e la differenza, il salvataggio con la data si rifiuta, senza la data riallinea; nello stesso salvataggio la voce si scrive prima; più date: con partenza conflitto, senza resta quella scritta, con quelle trovate nel registro; non scritta o non tolta: l'esito lo dice e la fine non si tocca |
| T-88 | fatto | Contenuto pubblicato con decorrenza di dieci anni fa, senza cessazione, con cessazione di tre anni fa oggi, di tre anni e un giorno fa, con fine prevista fra un anno | per il componente comune: scaduto senza cessazione; visibile fino a tre anni dopo la cessazione compresi; scaduto il giorno dopo; visibile con l'incarico in corso |
| T-89 | fatto | Riquadro in una voce dell'art. 14 e in una dell'art. 15; casella spuntata con e senza cessazione, stessa casella, tolta; [attacco] valori della casella diversi da spuntata, partenza mancante o non testuale, casella cambiata da un altro, casella nella voce dell'art. 15 o in una voce senza regola, valori strani o più righe memorizzati; [guasto] lettura fallita, casella non tolta | casella solo dove la regola ha un termine per i dati patrimoniali; spuntata: la fine è il giorno della cessazione, l'esito lo dice e la cessazione è obbligatoria; tolta: tornano i tre anni; ogni cambio è nel registro con la casella di prima e di dopo; ogni attacco: niente scritto, niente nel registro, con il motivo; valori strani mai mostrati come spuntata e sostituiti da una riga, con quelli trovati nel registro; lettura fallita o casella non tolta: l'esito lo dice e la fine non si tocca |

## Documenti dei contenuti scaduti (righe T-90..T-91)

Provano il permesso di consultare i contenuti scaduti e il riquadro "Documenti" con
l'interfaccia 1.11.0 del componente comune, che sul punto amministrativo apre il file di un
contenuto scaduto solo a chi consulta gli scaduti (TRASP-09). Scheda:
`docs/implementazione/documenti-scaduti.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-90 | fatto | Installazione o cambio di versione con il permesso tolto all'amministratore; aggiornamento di un sito già installato con la versione 0.1.0-alpha, senza cancellarne la versione memorizzata; ruoli Redattore, Autore, Collaboratore; [guasto] permesso non scritto nei ruoli conservati | l'amministratore riceve il permesso di consultare gli scaduti dei contenuti, con il nome chiesto al componente comune; anche sul sito già installato, e alla richiesta dopo non si rifà; gli altri ruoli no; il tipo delle voci non ne riceve; permesso non scritto: errore, versione non memorizzata |
| T-91 | fatto | Contenuto con documento in bozza, pubblicato e non scaduto, pubblicato e scaduto, chiesto dal punto amministrativo e guardato nel riquadro, dall'amministratore, da un ruolo che gestisce i contenuti senza consultare gli scaduti | l'amministratore apre il file in ogni caso e il riquadro gli mostra il collegamento; l'altro ruolo apre bozza e non scaduto, è rifiutato sullo scaduto, e il riquadro gli mostra lì il nome senza collegamento con la frase che lo spiega |

## Rinvii alle banche dati nazionali (righe da T-92)

Provano l'adempimento per collegamento a una banca dati nazionale: l'elenco nel file
dell'albero, la dichiarazione dell'ente e la pagina pubblica, secondo l'art. 9-bis e
l'Allegato B del d.lgs. 33/2013 e il d.l. 19/2026, convertito dalla l. 50/2026, art. 8, cc. 2
e 3 (TRASP-11, TRASP-25,
TRASP-29). Scheda: `docs/implementazione/rinvii-banche-dati.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-92 | fatto | Elenco nell'albero in vigore; versione che lo porta; voce dei bandi di concorso; voce senza rinvii | undici banche dati, scritte nella prova con nome, voci, fonte fra quelle del file e, per le dieci dell'Allegato B, il titolare; Soldi pubblici senza titolare; SIQuEL con il limite agli enti locali, REMS con quello agli immobili di proprietà statale; una voce può avere più banche dati, nell'ordine del file; la voce dei bandi di concorso nessuna; l'elenco arriva con la versione 2026-10-30, uguale alla 2026-10-29-2 salvo elenco e fonti; la 2026-10-29-2 resta accanto, con l'impronta attesa scritta nella prova |
| T-93 | fatto | [attacco] elenchi non validi nel file: non un oggetto, senza nomi, identificativo strano o lungo, banca dati non oggetto, chiavi mancanti o in più, nome vuoto, lungo o non testo, fonte non testo o non fra le fonti, voci vuote o con nomi, voce non testo, inesistente, radice, con sottovoci, ripetuta nella stessa banca dati, titolare o limite vuoti, lunghi o non testo; voce numero al posto del testo in un albero con una voce di sole cifre; radice in un albero della sola radice | il file si rifiuta; nome, titolare e limite si ripuliscono dagli spazi; un elenco vuoto, o nessun elenco, si accetta e nessuna voce ha rinvii |
| T-94 | fatto | Controllo di un rinvio: valido, vuoto per togliere; [attacco] voce inesistente, radice, senza banche dati, banca dati di un'altra voce o inesistente, campi non testo o mancanti, indirizzo senza schema, con schema diverso, con codice o lungo, etichetta vuota, su più righe, con codice o lunga, data non nel formato o con altro intorno, inesistente, di domani, rinvio vuoto su una voce senza banche dati, campi pieni senza banca dati | il rinvio valido torna uguale; vuoto vuol dire nessun rinvio; ogni attacco: errore con il motivo; oggi nel fuso del sito si accetta |
| T-95 | fatto | Salvataggio: dichiarazione, stesso rinvio, cambio, rimozione; [attacco] senza permesso, senza nonce, partenza mancante o non valida, rinvio cambiato da altri dopo l'apertura, salvataggio in corso, albero assente; [guasto] lettura fallita dei rinvii, registro che rifiuta, rinvio non scritto | ogni dichiarazione, cambio e rimozione: una riga di registro con voce, prima e dopo, scritta prima del dato; il rinvio uguale non si registra; il dato si rilegge; il rinvio delle altre voci non si tocca; ogni attacco e guasto: niente scritto, niente nel registro salvo il rinvio non scritto, con il motivo |
| T-96 | fatto | Schermata: chi la apre, quali voci elenca, scelte per voce, rinvio conservato, rinvio conservato non più valido con l'albero in vigore, modulo rimostrato dopo un rifiuto, albero assente; [attacco] valori con codice | solo con il permesso della sezione; solo le voci con banche dati, ciascuna con le sole sue banche dati, titolare e limite accanto; il rinvio conservato nel modulo e nella partenza; quello non più valido segnalato; dopo un rifiuto i valori inviati con la partenza di allora; ogni valore con escaping |
| T-97 | fatto | Pagina pubblica della voce con un rinvio valido: banca dati con chi la tiene, banca dati senza; voce senza rinvio; voce superiore e inferiore; voce non applicabile o sospesa | riquadro con collegamento all'indirizzo e con l'etichetta, nome della banca dati, chi la tiene se il file lo indica, data nel formato del sito con la data leggibile dalle macchine; frase sull'accesso civico con chi tiene la banca dati solo se il file lo indica; nessun riquadro senza rinvio né nelle altre voci; con lo stato il riquadro resta |
| T-98 | fatto | [attacco] rinvio conservato non valido: banca dati che l'albero non lega alla voce, indirizzo con un altro schema o con codice, etichetta con codice, data futura, campi mancanti, opzione non elenco; valori con codice nel nome della banca dati | nessun riquadro e la voce si disegna come senza rinvio; ogni valore con escaping |

## Accesso civico (righe da T-99)

Provano dove la sezione dice a chi chiedere un dato e a chi rivolgersi se la risposta non
arriva, secondo l'art. 5 del d.lgs. 33/2013, l'art. 2, c. 9-bis, della l. 241/1990 e la
delibera ANAC 1310/2016, Allegato 1 (TRASP-12). Scheda: `docs/implementazione/accesso-civico.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-99 | fatto | Versione 2026-10-30-2 dell'albero e collocazione dei dati dell'accesso civico | la versione 2026-10-30-2 resta accanto alle successive, uguale alla 2026-10-30 salvo la collocazione e la sua fonte, e la versione in vigore conserva la collocazione; la collocazione porta alla voce "Accesso civico"; la 2026-10-30 resta accanto, con l'impronta attesa scritta nella prova |
| T-100 | fatto | Controllo dei dati: validi, con e senza modulo; [attacco] campo obbligatorio vuoto, campo non testo, ufficio o titolare con codice, su più righe o lunghi, email non valide, telefoni con lettere, indirizzo del modulo senza schema, con schema diverso, con codice o lungo | i dati validi tornano uguali; ogni attacco: errore con il motivo |
| T-101 | fatto | Salvataggio: prima indicazione, nessun cambio, cambio di un campo, due moduli aperti insieme su campi diversi; [attacco] senza permesso, senza nonce, partenza mancante o non valida, stesso campo cambiato da altri dopo l'apertura, salvataggio in corso; [guasto] lettura fallita, registro che rifiuta, dato non scritto | ogni salvataggio che cambia qualcosa: una voce di registro con i soli nomi dei campi cambiati, scritta prima del dato; nessun cambio, nessuna voce; il dato si rilegge; due moduli su campi diversi non si cancellano; ogni attacco e guasto: niente scritto, niente nel registro salvo il dato non scritto, con il motivo |
| T-102 | fatto | Schermata e avviso: chi la apre, valori conservati, modulo rimostrato dopo un rifiuto con le partenze di allora, albero senza la collocazione; avviso finché i dati mancano, solo sulla bacheca e sulle schermate della sezione; [attacco] valori con codice | solo con il permesso della sezione; dopo un rifiuto i valori inviati; senza collocazione la schermata lo dice; ogni valore con escaping |
| T-103 | fatto | Pagina pubblica della voce dell'accesso civico: con il responsabile indicato, senza il responsabile, senza il modulo; voci diverse da quella indicata | riquadro con accesso semplice e responsabile con nome, email e telefono; accesso generalizzato con ufficio, email e telefono; richiesta senza motivazione e gratuita; modulo se indicato; riesame al responsabile contro il rifiuto o la mancata risposta (art. 5, cc. 6 e 7); per l'accesso semplice anche il titolare del potere sostitutivo con email e telefono; senza responsabile la frase resta senza nome e recapiti; nessun riquadro nelle altre voci |
| T-104 | fatto | [attacco] dati dell'accesso civico non indicati o conservati non validi; albero senza la collocazione; valori con codice | nessun riquadro senza dati validi o senza collocazione; ogni valore con escaping |
| T-105 | fatto | Controllo di una riga del registro degli accessi: valida in corso e decisa, oggi nel fuso del sito; [attacco] tipo o esito sconosciuti, argomento vuoto, con codice, su più righe o lungo, date non nel formato (anche con un a capo in fondo o un carattere davanti), inesistenti o future, decisione prima della richiesta, decisione con esito in corso, esito senza decisione, campi mancanti o non testo | la riga valida torna uguale; ogni attacco: errore con il motivo |
| T-106 | fatto | Salvataggio: aggiunta, correzione, correzione senza cambi, rimozione; numero mai riusato, anche con un ultimo numero conservato strano; [attacco] senza permesso, senza nonce, operazione sconosciuta anche con numero e partenza validi, numero inesistente o non valido, riga cambiata o tolta da altri dopo l'apertura, partenza mancante, salvataggio in corso; [guasto] lettura fallita, registro delle modifiche che rifiuta, dato non scritto | ogni aggiunta, correzione e rimozione: una voce di registro con operazione, numero e nomi dei campi, senza valori, scritta prima del dato; nessun cambio, nessuna voce; il dato si rilegge; le altre righe non si toccano; ogni attacco e guasto: niente scritto, niente nel registro salvo il dato non scritto, con il motivo |
| T-107 | fatto | Schermata: chi la apre, modulo di aggiunta, righe con il loro modulo e la partenza, riga conservata non valida segnalata, modulo rimostrato dopo un rifiuto; [attacco] valori con codice | solo con il permesso della sezione; ogni riga con i suoi valori e la sua partenza, prima le richieste più recenti e a pari data il numero più alto; la riga non valida elencata con l'avviso; dopo un rifiuto i valori inviati con la partenza di allora; ogni valore con escaping |
| T-108 | fatto | Togliere una riga chiede una conferma: [attacco] rimozione senza la casella di conferma, con un valore diverso o non testo; la schermata mostra la casella accanto al pulsante | niente tolto, niente nel registro delle modifiche, messaggio che chiede di spuntare la casella; con la conferma la riga si toglie; la correzione non la chiede |
| T-109 | fatto | Il registro delle modifiche dice cosa si è tolto o cambiato: rimozione, correzione | la rimozione registra tipo, date ed esito della riga tolta; la correzione registra i valori di prima dei campi cambiati fra questi; l'argomento non entra mai, né di prima né di dopo, e i valori nuovi non entrano |
| T-110 | fatto | Andata e ritorno della schermata del registro: un argomento con un'entità HTML scritta come testo, per esempio `&amp;`, rimandato dal modulo così come il browser lo legge | i campi del modulo e la partenza tornano identici a quanto conservato: la riga si corregge e si toglie senza un conflitto inesistente |
| T-111 | fatto | Il registro nella voce dell'accesso civico: righe valide, tipo ed esito con il loro nome, date GG/MM/AAAA, ordine; [attacco] argomento con codice o entità, riga non valida conservata, registro di forma strana | una riga per richiesta, prima le più recenti e a pari data il numero più alto; ogni valore con escaping; la riga non valida e il registro strano non si mostrano; senza righe, la frase del registro vuoto |
| T-112 | fatto | Cinque anni dall'ultima data della riga: riga decisa, riga in corso, orli dell'anno | la riga decisa nell'anno A si vede fino al 31/12 di A+5 e non dal 1/1 di A+6; conta la decisione, non la richiesta; la riga in corso si vede sempre; il giorno di oggi è quello del fuso del sito, anche per dire se una data è futura: con un fuso lontano da UTC la riga di oggi si vede e quella di domani no |
| T-113 | fatto | Dove si mostra: voce dell'accesso civico con e senza i dati dell'accesso civico, altre voci | il registro solo nella voce indicata dall'albero, sotto il riquadro, anche senza i dati; nelle altre voci no |
| T-114 | fatto | [guasto] Lettura del registro fallita sulla pagina pubblica | nessuna tabella e nessuna frase di registro vuoto: "Il registro non è disponibile in questo momento." |
| T-115 | fatto | Schermata "Responsabile": [attacco] nome con `&amp;` e `&lt;` scritti come testo, modulo rimandato come il browser lo legge | i campi e le partenze tornano identici; il salvataggio riesce senza un conflitto inesistente |
| T-116 | fatto | Schermata "Accesso civico": [attacco] ufficio e titolare con `&amp;` e `&lt;` scritti come testo, modulo rimandato come il browser lo legge | i campi e le partenze tornano identici; il salvataggio riesce senza un conflitto inesistente |
| T-117 | fatto | Schermata "Rinvii alle banche dati": [attacco] etichetta con `&amp;` e `&lt;` e indirizzo con `&amp;` scritti come testo, modulo rimandato come il browser lo legge | i campi e le partenze tornano identici; il salvataggio riesce senza un conflitto inesistente |
| T-118 | fatto | Data del rinvio: [attacco] con un a capo in fondo, con una cifra in più davanti | rifiutata come le altre date non nel formato |
| T-119 | fatto | Data di ultimo aggiornamento del registro: aggiunta, correzione, rimozione, correzione senza cambi, salvataggio rifiutato | ogni cambio conserva l'istante del salvataggio, che la rilettura ritrova; correzione senza cambi e rifiuti non lo spostano |
| T-120 | fatto | La data sulla pagina pubblica: con righe, senza righe dei cinque anni, registro senza data; [attacco] data conservata non valida | "Ultimo aggiornamento" sotto il titolo nel formato e nel fuso del sito, anche senza righe; senza data valida nessuna riga di aggiornamento |

## Importazione dalle pagine del sito (righe da T-121)

Provano il rapporto che precede il passaggio di una sezione tenuta come pagine WordPress: cosa
si porterebbe, dove, e quali file sono oltre il termine ordinario di pubblicazione. Nessun requisito
nuovo: proteggono TRASP-09 e TRASP-19 durante il passaggio. Scheda:
`docs/implementazione/importazione-da-pagine.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-121 | fatto | Schermata del rapporto: chi la apre, rapporto mostrato; [attacco] senza permesso, nonce mancante o sbagliato, pagina d'ingresso non numerica, inesistente, non pubblicata o non pagina; titoli e indirizzi con codice | solo con il permesso della sezione e il nonce si legge qualcosa; pagina d'ingresso non valida rifiutata con il motivo; ogni valore con escaping |
| T-122 | fatto | Pagine sotto la pagina d'ingresso e voce proposta: titolo uguale al nome di una voce senza sottovoci, anche con maiuscole, accenti e punteggiatura diversi; uguale a una voce con sottovoci, a più voci, a nessuna; pagine in bozza, private, sotto una bozza o fuori dalla pagina d'ingresso; genitori che girano in tondo | solo le pagine pubblicate discendenti, a ogni profondità; esito proposta, con sottovoci, più voci o nessuna; le pagine non pubblicate e quelle sotto di loro contate come non lette, senza titolo; il rapporto finisce anche con i genitori in tondo |
| T-123 | fatto | File di una pagina: indirizzi nel testo in un attributo, in un codice breve, senza schema, senza dominio, con `?` e `#`; allegati della pagina; lo stesso file da due fonti; [attacco] percorso con `..` o con un collegamento simbolico che esce dalla cartella dei caricamenti, dominio diverso | presente con dimensione e impronta SHA-256, mancante, fuori; un file una volta sola; fuori non si apre e non ha dimensione né impronta; un dominio diverso non è un file |
| T-124 | fatto | Oltre il termine ordinario di pubblicazione: data dall'allegato, dalla cartella AAAA/MM, nessuna data; orlo dell'anno; durata dall'albero, albero senza durata; anno di oggi nel fuso del sito | oltre il termine quando l'anno della data più la durata è minore dell'anno di oggi; non oltre all'orlo; "non si sa" senza data o senza durata; la schermata dice "oltre il termine ordinario" con "da verificare" e mai "finita" |
| T-125 | fatto | Testo, collegamenti esterni, pagine vuote, voci senza pagina | caratteri del testo senza tag né parentesi quadre; collegamenti verso altri domini una volta ciascuno; vuota senza testo, file e collegamenti; ogni voce senza sottovoci non proposta da nessuna pagina |
| T-126 | fatto | Il rapporto non scrive niente; [guasto] lettura delle pagine o degli allegati fallita | contenuti, metadati, impostazioni, registro e file uguali a prima; lettura fallita dichiarata, mai "nessuna pagina" |
| T-127 | fatto | Pagine protette da password: sotto la pagina d'ingresso, con figli, scelte come pagina d'ingresso | fuori dal rapporto con tutto ciò che sta sotto, contate fra le non lette; testo, file e collegamenti mai mostrati; rifiutate come pagina d'ingresso |
| T-128 | fatto | Indirizzi che contengono il percorso dei caricamenti senza cominciare con quello del sito: altro dominio con il sito in una sottocartella, con e senza schema; stesso dominio in un'altra cartella, con e senza dominio; percorso dentro una parola | nessuno è un file; quello di un altro dominio resta un collegamento esterno; con il prefisso giusto il file si trova |
| T-129 | fatto | Passaggio in bozza: chi lo fa e cosa accetta; [attacco] senza permesso della sezione, senza permesso di creare contenuti, nonce mancante o sbagliato, pagina d'ingresso non valida, pagina fuori dal rapporto (bozza, protetta, fuori dalla pagina d'ingresso, inesistente), voce con sottovoci, radice, inesistente o non testo | senza permessi o nonce niente letto e niente creato; una riga non valida scartata con il motivo, le altre portate |
| T-130 | fatto | Contenuti creati: pagine con una voce scelta, pagine senza scelta | un contenuto in bozza per pagina scelta, con titolo della pagina, nessun testo, la voce, la pagina d'origine, nessuna decorrenza, autore chi ha mandato il modulo; non compare al pubblico; le pagine senza scelta non portate |
| T-131 | fatto | Registro: passaggio riuscito; [guasto] registro che rifiuta | una riga `importazione_pagina` per contenuto, con pagina e voce; con il registro che rifiuta nessun contenuto resta e nessun metadato è scritto |
| T-132 | fatto | Pagine già portate: secondo passaggio, contenuto nel cestino; il rapporto le mostra; [guasto] lettura delle pagine già portate fallita; blocco occupato | nessun doppione, anche dal cestino; il rapporto mostra il contenuto che l'ha portata; con la lettura fallita o il blocco occupato niente creato |
| T-133 | fatto | Schermata: modulo sotto il rapporto, una scelta per pagina, voce proposta preselezionata, pagina già portata senza scelta; esito dopo il passaggio; chi ha solo il permesso della sezione; [attacco] valori con codice | il modulo per POST con nonce; la voce proposta selezionata, "non portare" per le altre; esito con le righe portate e scartate; senza permesso di creare contenuti nessun modulo; ogni valore con escaping |
| T-134 | fatto | Titoli con caratteri particolari: barra inversa, virgolette, apostrofo, e commerciale; rientro delle pagine figlie nella schermata | il contenuto portato ha il titolo identico a quello della pagina, carattere per carattere; il rientro non usa trattini lunghi |
| T-135 | fatto | File nelle bozze: chi lo fa e cosa accetta; [attacco] senza permesso della sezione o di creare contenuti, senza permesso di modificare il contenuto, nonce mancante o sbagliato, pagina fuori dal rapporto, pagina non portata, contenuto pubblicato, programmato o nel cestino, percorso che non è fra i file della pagina (anche con `..`), file mancante o fuori dalla cartella, file già protetto dal componente comune, valori non testo | senza permessi o nonce niente copiato; una riga non valida scartata con il motivo, le altre copiate |
| T-136 | fatto | File copiato: un file presente entro il termine ordinario | documento del contenuto nella cartella protetta, con la stessa impronta del file; file originale al suo posto e uguale; contenuto ancora in bozza; nessun temporaneo rimasto; una riga di registro con pagina d'origine, percorso e impronta |
| T-137 | fatto | File oltre il termine ordinario e senza data: nel campo normale e nel campo di conferma | nel campo normale scartato con il motivo; nel campo di conferma copiato |
| T-138 | fatto | Doppioni e guasti: secondo passaggio, due percorsi con gli stessi byte; [guasto] blocco occupato, lettura dei documenti fallita, deposito rifiutato, registro che rifiuta | "già copiato", nessun secondo documento; con il blocco occupato niente copiato; con un guasto su un file o una pagina le altre righe proseguono e nessun temporaneo resta |
| T-139 | fatto | Schermata: modulo dei file sotto quello delle bozze, solo pagine portate in bozza o in attesa; caselle spuntate e non spuntate; file già copiati, mancanti, fuori, protetti; esito; chi non può creare contenuti; [attacco] percorsi e titoli con codice | modulo per POST con nonce; casella spuntata solo entro il termine, campo di conferma per gli altri; motivo senza casella per gli altri stati; ogni valore con escaping |
| T-140 | fatto | File nella cartella protetta del componente comune: percorso scritto con `./` o con `//` verso un allegato protetto; file della cartella protetta che nessun allegato registra | nel rapporto `protetto` vero; il passaggio non lo copia, nemmeno dal campo di conferma |
| T-141 | fatto | Casella di un file con un'entità già scritta nel nome (`&amp;` letterale) | il valore della casella, riletto dal browser, è identico al percorso; il file si copia |
| T-142 | fatto | [guasto] La cartella protetta del componente comune non si può chiedere (funzione assente) | niente copiato, con il motivo: senza sapere dov'è la cartella protetta non si sa quali file sono già protetti |
| T-143 | fatto | Registrazione dei vecchi indirizzi: chi la fa e cosa accetta; [attacco] senza permesso della sezione o di creare contenuti, nonce mancante o sbagliato, pagina della sezione non pubblicata, senza codice breve o inesistente, pagina fuori dal rapporto, non portata, con contenuto nel cestino, uguale alla pagina della sezione, valori non validi | senza permessi o nonce niente registrato; una riga non valida scartata con il motivo, le altre registrate |
| T-144 | fatto | Indirizzi registrati e tolti: pagina in una sottopagina, contenuto che ha già un indirizzo, stesso indirizzo su due contenuti, rimozione; pagina d'ingresso ritirata (rimozione e cambio della pagina della sezione senza registrazioni nuove); [guasto] registro che rifiuta, blocco occupato, pagina della sezione che non resta scritta | l'indirizzo è il percorso della pagina in minuscolo, una volta per contenuto e per indirizzo; la pagina della sezione conservata e riletta; una riga di registro `importazione_indirizzo` per registrazione e rimozione; con la pagina d'ingresso ritirata si toglie e si cambia sezione, si registra solo con il rapporto; con il registro che rifiuta o la pagina della sezione non scritta nessun metadato scritto o tolto |
| T-145 | fatto | Rinvio: indirizzo vecchio in "pagina non trovata", con parametri, con maiuscole, con barra finale, con caratteri codificati (`%xx`) nel percorso; pagina vecchia ancora pubblicata; contenuto nel cestino; contenuto spostato in un'altra voce; voce tolta dall'albero; pagina della sezione non più valida; destinazione uguale all'indirizzo chiesto; [guasto] lettura fallita dell'indirizzo, lettura fallita della voce del contenuto | 301 verso la voce attuale nella pagina della sezione; nessun rinvio negli altri casi, compresi pagina vecchia pubblicata e lettura fallita, mai verso la pagina della sezione al posto di una voce non letta |
| T-146 | fatto | Il rinvio arriva prima delle ipotesi di WordPress sugli indirizzi sbagliati | aggancio su `template_redirect` con priorità minore di quella di `redirect_canonical` |
| T-147 | fatto | Schermata: modulo dei vecchi indirizzi, scelta della pagina della sezione fra quelle con il codice breve, caselle, indirizzi già registrati con "togli", pagina della sezione non valida; pagina d'ingresso non scelta o ritirata; esito; chi non può creare contenuti; [guasto] lettura fallita delle pagine con il codice breve; [attacco] titoli e indirizzi con codice | modulo per POST con nonce; senza pagina d'ingresso valida il modulo resta, con i già registrati e la scelta della sezione; con la lettura fallita un avviso d'errore e non l'invito a creare la pagina; ogni valore con escaping; senza permesso di creare contenuti nessun modulo |

### Pagine collegate e altri indirizzi dello stesso sito (righe T-170..T-172)

Una sezione tenuta come pagine di primo livello, che la pagina d'ingresso lega solo con
collegamenti nel testo, e un sito copiato o traslocato che nel testo scrive ancora il dominio di
prima. Scheda: `docs/implementazione/importazione-da-pagine.md`, sezione 7-quinquies.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-170 | fatto | Pagine collegate dal testo: percorso con i genitori e maiuscole, nome con lettere non latine, `?p=`, parametro non numerico o con lo zero davanti, sito in una sottocartella con il dominio di prima senza sottocartella, letture della banca dati uguali con un collegamento in più; indirizzo intero, senza dominio con `#`, `?page_id=` dentro un codice breve, lo stesso collegamento due volte; una collegata con una figlia; collegamenti di ritorno alla pagina d'ingresso, a sé stessa e fra due collegate; collegamenti verso una bozza, una privata, una protetta da password, un articolo, un file, una pagina con un altro dominio; una pagina mai collegata; confine: una collegata che collega la pagina iniziale (con una figlia e un collegamento), la pagina degli articoli, le stesse due con il sito tornato agli ultimi articoli, una pagina senza voce con figlia e collegamento, una figlia senza voce di una collegata; sotto la pagina d'ingresso una pagina senza voce con figlie, una figlia che collega una sorella senza voce con una figlia | la pagina si riconosce dal suo percorso intero, mai dall'omonima di primo livello, senza nuove letture della banca dati; ogni pagina una volta, in profondità (figlie, poi collegate nell'ordine del testo), con il modo in cui è stata raggiunta e il suo indirizzo vero; non pubblicate contate fra le non lette con ciò che sta sotto; articolo, file, altro dominio e pagina mai collegata fuori; una collegata, o una sua figlia, apre figlie e collegamenti solo se il titolo è una voce; pagina iniziale e degli articoli mai seguite finché sono in uso, seguite come le altre quando non lo sono più; sotto la pagina d'ingresso tutto come prima, anche quando una figlia collega un'altra pagina che sta sotto; la schermata segna le collegate; nessuna richiesta verso l'esterno |
| T-171 | fatto | Altri indirizzi dello stesso sito: vuoto, maiuscole, `www.`, porta, separatori diversi, doppioni; [attacco] con schema, con percorso, con codice, senza punto, porta zero, trattino iniziale, più di cinque, testo lunghissimo, valore non testo; rapporto senza e con il dominio di prima | i validi si accettano normalizzati, gli altri si rifiutano con il motivo e senza rapporto; senza, il collegamento è esterno e la pagina non si legge; con, la pagina si legge, il suo file con il dominio di prima si trova sul disco e i collegamenti verso il dominio di prima non sono più esterni; il valore torna nel campo e nei tre moduli con escaping |
| T-172 | fatto | Passaggio in bozza, copia dei file e vecchi indirizzi di una pagina collegata con il dominio di prima; ritorno alla schermata dopo un modulo | senza gli altri indirizzi la pagina è scartata; con un valore non valido niente si fa; con quello giusto la pagina si porta, il file si copia e l'indirizzo registrato è quello vero della pagina di primo livello; il ritorno porta pagina d'ingresso e domini validi, mai un valore non valido |

### Ruoli della redazione (righe T-173..T-176)

Chi prepara i dati e chi li valida, separati dall'amministrazione della sezione. Primo passo
di TRASP-28. Scheda: `docs/implementazione/ruoli-redazione.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-173 | fatto | Prima installazione e aggiornamento di un sito già installato con la versione di prima | nascono "Redattore della trasparenza" e "Responsabile della validazione" con il marcatore; tutti e due ricevono i permessi delle voci e dei contenuti e la consultazione degli scaduti; il permesso di validare va al responsabile della validazione e all'amministratore, non al redattore; nessuno dei due riceve il permesso di amministrare la sezione; la nascita si ricorda dopo la rilettura |
| T-174 | fatto | Ruolo tolto dall'ente; permesso di validare tolto all'amministratore; cambio di versione successivo | il ruolo tolto non torna; il permesso tolto non torna; sul ruolo rimasto i permessi delle voci e dei contenuti si completano |
| T-175 | fatto | [attacco] ruolo con lo stesso identificativo creato da altri, senza marcatore | nessun ruolo creato, nessun permesso dato a quel ruolo; il cambio di versione si ricorda e la richiesta dopo non rifà il giro; nella bacheca si ritenta, con l'avviso con l'identificativo a chi gestisce i componenti; tolto il ruolo di altri, la bacheca fa nascere i ruoli con i loro permessi |
| T-176 | fatto | [guasto] lettura fallita del ricordo della nascita; ruolo creato ma marcatore non scritto; ricordo della nascita non scritto; permessi non scritti dopo la nascita in bacheca | con la lettura fallita i ruoli non si toccano e c'è l'avviso; con il marcatore perso il ruolo creato a metà si toglie, niente si ricorda e si ritenta; con il ricordo perso c'è l'avviso e la bacheca ritenta finché non risulta scritto; con i permessi persi la versione installata si cancella, c'è l'avviso e la richiesta dopo li completa |

### Stati del dato su modulo (righe T-177..T-181)

Bozza, validato, pubblicabile provvisoriamente, non pubblicabile, decisi da chi ha il
permesso di validare. Secondo passo di TRASP-28. Scheda:
`docs/implementazione/stati-del-dato.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-177 | fatto | Voce mai validata; voce validata il cui dato cambia per un'altra strada e poi torna quello di prima; voce che passa a un'altra versione dello schema; [attacco] stato conservato sconosciuto, vuoto, in maiuscolo, non JSON, non oggetto, con lo stato in un elenco; [guasto] stato registrato due volte, lettura fallita dello stato, del dato o della versione | i quattro stati sono quelli e solo quelli; la voce mai validata è in bozza; lo stato vale solo per il dato e la versione da cui è nato, e lo stesso dato di prima lo ritrova; ogni valore strano vale bozza; doppione e letture fallite sono un errore, mai la bozza |
| T-178 | fatto | Tutti i passaggi fra i quattro stati, ritorno a mano in bozza compreso; stesso stato con lo stesso motivo; motivo con marcatori e spazi; redattore, redattore editoriale di WordPress e amministratore; [attacco] nonce mancante, di un'altra voce o non testo, contenuto di un altro tipo, stato sconosciuto, non testo o mancante, partenza mancante o di altri, motivo non testo, provvisorio e non pubblicabile senza motivo, motivo oltre il massimo in caratteri; schermata aperta prima di un altro dato o di un altro motivo; dato difforme, non controllato o assente; [guasto] blocco tenuto da un'altra connessione, lettura fallita dello stato o dell'esito, registro che rifiuta, scrittura persa | ogni passaggio riuscito è nel registro del componente comune con stato di partenza e di arrivo, motivo, versione e utente; niente cambia, niente traccia; il motivo resta testo semplice; valida chi ha il permesso di validare, amministratore compreso, il redattore no; ogni richiesta rifiutata non scrive niente e non lascia tracce, e il motivo lungo esattamente quanto il massimo passa; validato e provvisorio solo con il dato attuale controllato e conforme, non pubblicabile sempre; senza traccia niente cambia |
| T-179 | fatto | Dato validato salvato di nuovo uguale dal modulo; un campo cambiato e salvato da un redattore; dato già in bozza che cambia; [guasto] registro che rifiuta il ritorno, stato illeggibile al salvataggio, blocco tenuto da un passaggio di stato in corso | lo stesso dato tiene lo stato; il dato cambiato torna bozza e il registro dice da quale stato, chi ha salvato e perché, prima che il dato si scriva; nessuna traccia per un dato già in bozza; senza la traccia, o senza sapere lo stato, il dato cambiato non si salva e c'è l'avviso |
| T-180 | fatto | Riquadro della voce per chi valida, per chi redige, con la lettura fallita; colonna dell'elenco delle voci | lo stato a parole e il motivo con escaping per tutti; scelta fra i quattro stati, partenza e motivo solo per chi valida; con la lettura fallita l'avviso e nessun passaggio; lo stato nella colonna |
| T-181 | fatto | Passaggio inviato con il salvataggio della voce; salvataggio senza i campi del riquadro; chi valida corregge il dato lasciando lo stato com'era mostrato; scelta di un altro stato da una schermata superata | lo stato cambia, l'esito si mostra una volta a chi ha salvato sulla schermata della voce; senza i campi lo stato non si tocca e non c'è traccia; la correzione riporta il dato in bozza senza nessun avviso di conflitto; la scelta vera da una schermata superata è un conflitto |

### Segnalazione al responsabile della trasparenza (righe T-182..T-186)

Nei due stati di difformità la segnalazione al RPCT: registro, posta, bacheca. Terzo passo
di TRASP-28. Scheda: `docs/implementazione/segnalazione-responsabile.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-182 | fatto | Passaggi a validato, provvisorio, cambio del solo motivo, non pubblicabile, bozza | una segnalazione per provvisorio, nuovo motivo e non pubblicabile, nessuna per validato e bozza; legata al passaggio, con stato, motivo, versione, firma dello stato nato e utente; una posta per segnalazione |
| T-183 | fatto | [guasto] registro che rifiuta la segnalazione | stato non cambiato, esito "registro" che lo dice, nessuna posta |
| T-184 | fatto | Posta al responsabile, anche con un altro plugin che fa uscire la posta come HTML, con titolo della voce con marcatori, a capo e un'intestazione finta, motivo su due righe con marcatori; [guasto] posta rifiutata dal server, responsabile non indicato, dati del responsabile illeggibili | parte dopo aver lasciato il blocco, vista da un'altra connessione; esce in testo semplice anche se un altro plugin fa uscire la posta come HTML, e il tipo si rimette subito dopo; al solo indirizzo del responsabile; titolo su una riga senza marcatori e senza il motivo; nel corpo stato, motivo in testo semplice, chi, versione e collegamento, nessun valore del dato; esito nel registro legato alla segnalazione; con i guasti lo stato resta salvato, l'esito è quello giusto fra i quattro e chi valida lo legge |
| T-185 | fatto | Bacheca con voci difformi, validate e tornate validate; nuovo motivo con posta rifiutata; segnalazione più nuova di uno stato mai scritto; stesso stato tornato dopo una bozza; stato scritto a mano senza segnalazione; chi non amministra la sezione; [guasto] lettura fallita delle voci, dello stato, del registro | solo le voci oggi difformi; l'esito della posta è quello della segnalazione più recente nata dallo stato di adesso; "nessuna" per lo stato senza segnalazione; niente avviso a chi non amministra; ogni lettura fallita si dice, mai "nessuna segnalazione" o "consegnata" |
| T-186 | fatto | Responsabile non indicato; schermate della bacheca, dell'elenco delle voci e di un'altra lista | il passaggio si fa, la bacheca segna la posta non partita e porta alla schermata del responsabile; l'avviso compare su bacheca ed elenco delle voci, non altrove |

### Pubblicazione dei dati su modulo (righe T-187..T-192)

Il dato validato o provvisorio arriva al pubblico, da leggere e da scaricare, solo finché
vale. Quarto passo di TRASP-28, con TRASP-05 e TRASP-06. Scheda:
`docs/implementazione/pubblicazione-voci.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-187 | fatto | Pubblicazione di voci in bozza, non pubblicabili, validate, provvisorie, da codice, dalla scrittura del contenuto, programmata con un dato che cambia prima della data, creata già pubblicata, dalla modifica in blocco dell'elenco; [guasto] stato del dato illeggibile; voce già pubblicata il cui dato cambia | passano solo validate e provvisorie; le altre restano in bozza con il motivo; alla data della programmazione conta lo stato di quel momento; con lo stato illeggibile resta in bozza; la voce già pubblicata resta pubblicata, esce dal sito e torna visibile quando si valida di nuovo, senza ripubblicarla |
| T-188 | fatto | Voce visibile; in bozza; senza fine della pubblicazione; con password; scaduta; dato cambiato; schema non più nel catalogo; passaggi validato, provvisorio, validato con istanti diversi; passaggi senza firma; venti passaggi più recenti di quello giusto, poi ventuno; dato salvato fra la lettura dello stato e quella del dato; [guasto] registro illeggibile, catalogo degli schemi illeggibile, anche dopo la lettura dei dati visibili | si vede solo la voce pubblicata, senza password, con stato conforme, fine non passata e schema nel catalogo, e ogni altro caso ha il suo codice; ogni passaggio di stato porta la firma dello stato nato; la data è l'ultimo passaggio a validato o provvisorio con la firma di adesso; si leggono i venti passaggi più recenti, oltre serve validare di nuovo; il dato cambiato fra le due letture non passa per validato; senza quel passaggio il dato non si vede; con il registro o il catalogo illeggibili non si vede e la pagina dice che non è disponibile |
| T-189 | fatto | Pagina pubblica delle tre voci dell'art. 13, di una voce dell'art. 31 e di una senza modulo; valore con marcatori; due voci dello stesso modulo con date diverse; testo libero nella stessa voce; dato provvisorio con un motivo | il dato intero in ogni voce del suo modulo, con titolo della voce, versione a parole, tabella con le etichette dello schema, collegamento allo scarico e data; niente nelle altre voci; valori con escaping; la più recente prima, e la data della voce e di quella sopra contano anche i dati; il testo libero resta e l'avviso del contenuto non dice più che il modulo resta in bozza; per il provvisorio la frase fissa e nessun motivo |
| T-190 | fatto | Scarico di una voce visibile; di una in bozza, di una che non esiste, con un numero non valido, di una scaduta; richiesta senza il parametro | il file è il dato salvato tale e quale, nome con obbligo e numero, `application/json` UTF-8, `nosniff`, `no-store`, nessun `noindex`; l'interfaccia REST del tipo resta chiusa; fuori dalle condizioni la stessa risposta "non trovato"; senza parametro non cambia niente |
| T-191 | fatto | Riquadro della pubblicazione sulla voce, data da cui decorre l'obbligo, data di cessazione; voce pubblicata e scaduta | il riquadro c'è e la fine è il 31 dicembre di cinque anni dopo; la cessazione non si ammette sulle voci su modulo; la voce scaduta esce dalla pagina, non si cancella, non va nel cestino e non torna in bozza |
| T-192 | fatto | Colonna "Sul sito" dell'elenco delle voci per una voce visibile, una col dato cambiato, una in bozza, una scaduta, un'altra colonna; riquadro dello stato | la colonna dice visibile o perché no; nelle altre colonne niente; il riquadro ricorda a chi valida di controllare i dati personali |

### Versione dello schema come data più impronta (righe T-193..T-195)

La versione si riconosce dal contenuto dei suoi file, e i dati già salvati non cambiano.
Quinto passo del punto 1 del piano, TRASP-26. Scheda:
`docs/implementazione/versione-impronta.md`. Le righe T-28 e T-37 sono state aggiornate
prima del codice.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-193 | fatto | Voce compilata, validata e pubblicata con il codice di prima (`1.0@2026-06-10`), salvata di nuovo con lo stesso dato; voce nuova; poi catalogo con una seconda "1.0" dello stesso giorno per lo stesso obbligo, salvataggio di un dato cambiato | finché il codice indica una sola versione la voce si compila, si valida e si vede, con le etichette del suo schema, e il codice salvato non si riscrive; la voce nuova prende il codice data più impronta; con due versioni la voce è "schema da chiarire": il riquadro lo dice senza campi, il dato non cambia, non si vede e non si scarica, la colonna "Sul sito" lo dice; la voce con il codice di adesso resta visibile |
| T-194 | fatto | Catalogo con l'impronta dell'art. 13 che non torna, una voce pubblicata dell'art. 13; voce nuova; avviso del contenuto che rimanda al modulo; bacheca per chi valida e per chi amministra; catalogo distribuito | l'art. 13 è sospeso e l'art. 31 no; la pagina dell'art. 13 dice che i dati non sono disponibili e non li mostra, quella dell'art. 31 non lo dice; niente scarico; il riquadro dice il motivo, senza campi; la voce nuova non può scegliere l'art. 13 e lo rifiuta se inviato; l'avviso del contenuto dice che il modulo è sospeso; la colonna lo dice; chi amministra vede in bacheca un avviso con il motivo, chi valida no; con il catalogo distribuito nessun avviso |
| T-195 | fatto | Riquadro di una voce; catalogo con la seconda "1.0" dell'art. 13, voce nuova compilata con lei | il riquadro mostra le prime 16 cifre dell'impronta, le stesse del codice; la voce nuova prende la versione in vigore; sulla pagina e nel riquadro la versione di prima si dice "versione 1.0 del 2026-06-10, testo del 2026-09-17" e la nuova "testo preso il 2026-12-01" |

### Dati dei moduli in JSON e CSV, con le condizioni di riutilizzo (righe T-196..T-198)

Il dato visibile si scarica anche nelle tabelle CSV dell'Autorità, e la sezione dice a
quali condizioni si riutilizza. Primo passo del punto 2 del piano, TRASP-07. Scheda:
`docs/implementazione/esportazione-formati-aperti.md`. La riga T-37 ha una prova in più
(i decimali nell'impronta degli schemi).

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-196 | fatto | Corrispondenze distribuite; ciascuna applicata all'esempio ufficiale JSON del suo obbligo; il modello dell'organismo di valutazione con gli "altri atti"; il modello in UTF-8, con segno iniziale e in CRLF; un carattere cambiato; colonne diverse o in meno, tipo sconosciuto, campo scritto male, impronta sbagliata, modello cambiato o mancante, file con un percorso, righe da elenco e da oggetti insieme, etichetta su un elenco, chiave mancante, modello doppio; nomi confrontati con lo schema della versione: campo, elenco, parte o campo di un gruppo inventati, elenco che non è un elenco, numero di versione assente dal catalogo; file illeggibile o di un altro formato; campo dentro un elenco fratello | sei modelli in uso, ciascuno con la fonte e lo sha256 del file scaricato; la prima riga del CSV è identica a quella del modello, le righe sono quelle attese, i modelli senza righe non si offrono; gli "altri atti" non hanno un'etichetta dell'Autorità e quel CSV non si offre; stessa impronta, diversa col carattere cambiato; ogni difetto spegne solo il suo modello, il doppio li spegne tutti e due; i nomi distribuiti esistono tutti nello schema, e ogni nome inventato spegne solo il suo modello con il motivo (anche nel file in uso); il file illeggibile spegne tutti i CSV e lo dice; il campo nell'elenco fratello spegne il CSV di quel dato |
| T-197 | fatto | Scarico CSV di una voce visibile dell'art. 31 e dell'art. 4-bis; in bozza, inesistente, scaduta, col dato cambiato, con un modello senza righe o di un altro obbligo, con un parametro strano; valori con punto e virgola, virgolette, a capo, accenti, `=1+1`, `@A1`, `+1`; importo fuori forma; corrispondenza difettosa; bacheca con un modello spento, con il file mancante, per chi amministra e per chi valida; celle una per una | segno iniziale UTF-8, nomi delle colonne del modello, righe in CRLF; nome con modello e numero, `text/csv` UTF-8, `nosniff`, `no-store`, nessun `noindex`; nella pagina un collegamento per ogni modello con righe; fuori dalle condizioni "non trovato"; celle fra virgolette con le virgolette raddoppiate, apostrofo davanti alle celle-formula di testo, `-5,00` in una colonna di importi resta com'è; il valore fuori forma spegne quel CSV, il JSON resta e la colonna "Sul sito" dice il motivo; la corrispondenza difettosa spegne solo il suo CSV; chi può attivare i plugin vede in bacheca un avviso per modello spento con il motivo, o per il file illeggibile, chi valida no |
| T-198 | fatto | Pagina della voce e pagina iniziale senza scelta; valore conservato fuori elenco; scelta di chi non ha il permesso, con nonce sbagliato, fuori elenco; due cambi di chi amministra; modulo aperto prima di un cambio; registro che rifiuta la scrittura | la formula dell'art. 7, dopo gli scarichi e una volta nella pagina iniziale, con la nota sull'apostrofo; niente nelle voci senza scarichi; il valore fuori elenco vale come art. 7; rifiuti per permesso, nonce e valore; dopo i cambi la frase e il collegamento alla licenza scelta, e nel registro prima e dopo di ciascun cambio con chi l'ha fatto; il modulo vecchio è un conflitto; senza traccia nel registro niente cambia |

### Nomi dei file con le date, ultima versione e versioni precedenti (righe T-199..T-202)

Ogni file porta nel nome l'obbligo e le due date del dato; l'ultima versione ha un nome
fisso; ogni validazione conserva una copia, che resta scaricabile finché la voce è
pubblicata, e chi valida può ritirarla con un motivo. Secondo passo del punto 2 del
piano, TRASP-21. Scheda: `docs/implementazione/nomi-file-date.md`. Le prove di prima che
validano più dati dello stesso esempio danno a ciascuna voce una data sua.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-199 | fatto | Una voce per obbligo con date scelte, in JSON e nei modelli CSV; date fuori forma, giorno che non esiste, ultima modifica prima della prima pubblicazione, ultima nel futuro; un'altra voce dello stesso obbligo con le stesse date, la stessa voce col dato cambiato e la stessa data, lo stesso dato validato di nuovo o reso provvisorio, un dato validato prima delle copie; esempio dei requisiti; regole dei nomi mancanti o scritte male; due voci dello stesso obbligo validate prima delle copie con lo stesso nome | `art.31-AAAAMMGG-AAAAMMGG.json` e `.csv`, `art.13-org-...csv`, `art.4-bis-...`, lo stesso file dal suo nome sotto la voce della Guida, e la colonna "Sul sito" dice il nome; le date fuori regola non fermano la validazione, il nome prende la data di oggi e la colonna e il messaggio lo dicono; i nomi uguali si rifiutano con il nome e la data da correggere, un altro obbligo con le stesse date no, lo stesso dato riusa la sua copia; l'esempio dei requisiti segue la Guida; senza regole nomi neutri di prima, niente indirizzi nuovi e un avviso a chi amministra; con lo stesso nome di prima delle copie, ogni voce porta al suo dato con il suo numero, il nome con le date a nessuno, e la colonna dello stato chiede di correggere le date |
| T-200 | fatto | Indirizzi belli con la pagina della sezione; indirizzi semplici, pagina della sezione mancante; indirizzi con il numero della voce; una pagina che risponde all'indirizzo fisso; cambio della pagina della sezione e dell'albero, regole calcolate e non ancora scritte; due voci dell'art. 31, l'ultima senza righe dell'organismo di valutazione; nomi strani, voce dell'albero sbagliata, voce scaduta | `/<pagina>/controlli_e_rilievi/corte_dei_conti/art.31-...json` e `-latest`, letti come parametri e serviti con lo stesso file, la pagina normale invariata; altrimenti i parametri `trasparenza_file` e `trasparenza_nome`; gli indirizzi di prima danno lo stesso file; la voce occupata resta al parametro, le altre no, e chi amministra lo sa; le regole si riscrivono solo quando cambiano e l'indirizzo bello si usa solo a regole scritte; l'ultima versione è il file più recente con contenuto in quel formato; "non trovato" uguale con il parametro e con l'indirizzo bello |
| T-201 | fatto | Validazione, dato cambiato e validato di nuovo; dato di adesso tornato in bozza; voce scaduta, con password, non pubblicata; obbligo sospeso; funzioni della tabella e interfacce REST; copia che non si scrive; data di prima pubblicazione cambiata; ritiro senza motivo, con nonce sbagliato o di un'altra copia, di chi compila, con cancellazione o registro che non riescono, riuscito, ripetuto, della versione pubblicata adesso prima e dopo il ritorno in bozza; lettura delle copie che fallisce | una copia per validazione con testo, date e firma del passaggio; la copia del dato di adesso non si ripete; quelle di prima si scaricano in JSON e nel CSV della loro versione e si elencano sotto il dato; in bozza restano le versioni pubblicate e l'ultima porta alla più recente; fuori dalle condizioni della voce, niente copie; nessuna funzione che cambi una riga, nessun percorso REST; senza copia la validazione non si salva; avviso sulla data di prima pubblicazione; il ritiro chiede permesso, nonce della copia e motivo, cancella davvero la copia e lascia nel registro motivo, date e chi, mai il contenuto; la versione pubblicata adesso non si ritira (niente pulsante, niente traccia) finché il dato non torna in bozza, poi sparisce da pagina, nome datato e ultima versione; copie illeggibili: la pagina dice che i dati non sono disponibili |
| T-202 | fatto | Voce validata e corretta lo stesso giorno con le stesse date; corretta di nuovo un altro giorno; un'altra voce con lo stesso nome di una copia di oggi, con la sua voce non pubblicata; cancellazione della versione di oggi che non riesce | la correzione si salva e prende il posto della versione di oggi: una sola copia, il nome con le date e l'ultima versione portano al dato corretto, nessuna versione precedente; nel registro, con il passaggio, numero, date e impronta della versione sostituita, mai il contenuto; un altro giorno o un'altra voce: rifiutata per nome doppio, nessuna copia toccata; cancellazione fallita: correzione salvata con l'avviso, il nome con le date non porta a nessuno dei due file, l'ultima versione al dato corretto |

### Mappa dei link della sezione e riga ATmap (righe T-203..T-208)

Il file `at_map.json` associa a ogni voce del modello dell'Autorità per le pubbliche
amministrazioni l'indirizzo della sua pagina nella sezione; la riga `ATmap` nel robots è
facoltativa. Terzo passo del punto 2 del piano, TRASP-22 e TRASP-23. Scheda:
`docs/implementazione/mappa-dei-link.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-203 | fatto | Albero vero e pagina della sezione con indirizzi belli; ogni indirizzo della mappa aperto | il file è valido contro lo schema 2.0, ha le 75 voci del modello ufficiale per le pubbliche amministrazioni più quella dell'art. 23-bis, con `$schema` e la data di oggi; nessuna voce dell'albero fuori dal modello; ogni indirizzo apre la pagina della sezione sulla voce della corrispondenza, comprese le voci con nome diverso, lo scambio dei nuclei di valutazione, la voce unica dei dirigenti e il PIAO |
| T-204 | fatto | Senza pagina della sezione; corrispondenza con una voce che l'albero non ha, senza una voce del modello, con una voce di un'altra variante; schema cambiato dopo la sua impronta; corrispondenza scritta male | nessun file ("non trovato") e un motivo per ciascun caso, detto in bacheca; lo schema rifiuta la voce mancante e quella dell'altra variante |
| T-205 | fatto | Indirizzi belli, con index.php, semplici; un altro valore del parametro; un file `at_map.json` vero nella cartella del sito; contenuto uguale con data di un altro giorno, pagina della sezione con un altro indirizzo; scrittura e lettura della data fallite | `<sito>/at_map.json` con gli indirizzi belli, il parametro negli altri due casi con l'avviso, la stessa mappa; un altro valore non è la mappa; avviso per il file vero; la data resta finché il contenuto non cambia, poi diventa quella di oggi; scrittura o lettura fallita: niente mappa e avviso, perché una data non conservata tornerebbe nuova il giorno dopo |
| T-206 | fatto | Riga ATmap spenta, accesa, accesa con la mappa che non esce; robots.txt scritto a mano, senza e con la riga | spenta all'inizio; accesa, la riga con l'indirizzo assoluto; senza mappa niente riga; il file scritto a mano non si cambia e la bacheca dà la riga da copiare, che sparisce dagli avvisi quando c'è |
| T-207 | fatto | Schermata "Mappa dei link"; salvataggio con nonce sbagliato, senza stato di partenza, in conflitto, riuscito acceso e spento, con il registro che non accetta, di chi non amministra la sezione; senza pagina della sezione | la schermata dà l'indirizzo e dice se la mappa esce; ogni rifiuto non cambia niente; due cambi, due tracce nel registro; senza sezione dice perché la mappa non esce |
| T-208 | fatto | Indirizzo del sito uguale a quello di WordPress; WordPress in una sottocartella con il sito servito dalla radice o da un'altra cartella; sottocartella che non si riconosce nel percorso, indirizzi slegati o che cominciano con le stesse lettere | i file chiesti alla radice (`at_map.json`, `robots.txt`) si cercano nella cartella che risponde all'indirizzo del sito: quella di WordPress o quella sopra la sottocartella; nei casi dubbi quella di WordPress |

### Accesso libero in HTTPS (righe T-209..T-213)

Il sito chiede a se stesso, come un visitatore anonimo, la mappa dei link e ogni indirizzo
che contiene, una volta al giorno e con il pulsante "Controlla adesso"; i file dei dati e la
mappa si possono leggere da altri siti. Quarto passo del punto 2 del piano, TRASP-24.
Scheda: `docs/implementazione/accesso-https.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-209 | fatto | Sito in `http://` e in `https://`, senza e con la pagina della sezione; bacheca in HTTPS con il sito in `http://`; chi non amministra | avviso in bacheca e nella schermata solo con il sito in `http://` e la pagina della sezione scelta, anche se la bacheca è in HTTPS, e allora il pulsante trova ogni indirizzo in `http://` senza chiederlo; niente avvisi per chi non amministra |
| T-210 | fatto | Tutti gli indirizzi a 200; risposte 401, 403, 429, 503, rinvio alla pagina di accesso, 500, 404, `X-Robots-Tag` con `noindex` o `none`, con il solo `noarchive`; nessuna risposta; risposte mancanti per alcuni; mappa che non esce | esito buono senza avviso; ogni scarto con il suo motivo nella schermata, avviso in bacheca con il numero e il collegamento; `noarchive` non è uno scarto; nessuna risposta: "non verificabile", senza avviso; alcune mancanti: incompleto, senza avviso finché non c'è un blocco vero |
| T-211 | fatto | Parametri delle richieste, anche con chi preme collegato; indirizzi di un altro sito, senza HTTPS, non indirizzi; sito in `http://`; tempo finito; tempo massimo di PHP assente, largo, di 20 e di 12 secondi | si chiedono solo la mappa e i suoi indirizzi, nel sito, in HTTPS, senza credenziali, con tempo massimo, senza seguire rinvii e leggendo al massimo 64 KB; gli altri non si chiedono e si segnalano; oltre il minuto, o oltre il tempo massimo di PHP meno l'ultima richiesta e 10 secondi di margine, gli indirizzi restanti restano "non controllati" e l'esito si salva come incompleto |
| T-212 | fatto | Pulsante con nonce sbagliato, mancante o di un'altra azione, di chi non amministra, riuscito, con l'esito che non si scrive; esito che non si legge o scritto male; esito di più di due giorni; compito giornaliero pianificato, già in coda, eseguito, alla disattivazione, con la sezione non avviata | ogni rifiuto non chiede niente; riuscito: esito conservato; non scritto: resta quello di prima e lo si dice; non letto o scritto male: bacheca e schermata lo dicono, non "nessun controllo"; esito vecchio: avviso di compito forse fermo; un solo compito giornaliero, tolto alla disattivazione, niente con la sezione non avviata |
| T-213 | fatto | Intestazioni dei file JSON e CSV e della mappa, calcolate e mandate davvero; pagina della sezione | `Access-Control-Allow-Origin: *` sui file e sulla mappa, senza credenziali, mandata dall'unico punto da cui escono i file; nessun altro punto del codice la manda, e la pagina no |

### Avvisi sui PDF caricati (righe T-214..T-217)

Il PDF si legge una volta al caricamento, con la lettura del componente comune
(interfaccia 1.20.0), e l'esito resta con l'allegato. Quinto passo del punto 2 del piano,
TRASP-20 e TRASP-15. Scheda: `docs/implementazione/indizi-pdf.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-214 | fatto | PDF senza difetti; con un solo difetto ciascuno (scansione, senza struttura, senza titolo, senza lingua); cifrato; caricato dall'importazione; momento della lettura | nessun avviso per quello buono; per gli altri l'indizio conservato con l'allegato e, nel messaggio del caricamento, la sua frase e "la pubblicazione resta possibile"; cifrato: non controllato, con il motivo; dal deposito che si fa dentro il blocco della sezione nessuna lettura; l'importazione legge i PDF copiati dopo aver lasciato il blocco e mette l'avviso nella riga del rapporto e nella schermata; dal riquadro la lettura avviene con il blocco già lasciato |
| T-215 | fatto | File cambiato sul disco dopo il caricamento; allegato senza esito, come quelli di prima; esito scritto male | il riquadro mostra l'esito conservato senza rileggere; senza esito si legge alla prima apertura e si conserva; scritto male si rilegge |
| T-216 | fatto | Riquadro con un PDF da scansione e uno buono; pubblicazione del contenuto; dove si usano gli avvisi | avviso solo sotto il PDF con indizi, con la frase di chiusura; la pubblicazione riesce e l'avviso resta nel riquadro; nessun altro punto del codice li mostra, quindi non la pagina pubblica |
| T-217 | fatto | Allegato che non è un PDF; interfaccia richiesta | nessun avviso e nessun esito conservato; interfaccia del componente comune almeno 1.20.0 |

### Il PIAO nella sezione (righe T-218..T-222)

L'ente dichiara quale piano adotta; la voce del PIAO e i piani che assorbe stanno nel file
dell'albero. Primo passo del punto 3 del piano, TRASP-14. Scheda:
`docs/implementazione/piao.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-218 | fatto | Versione 2026-12-23 dell'albero; blocco del PIAO con voce inesistente, con sottovoci o radice, fonte assente, chiave in più, voce assorbita uguale a quella del PIAO, doppia, con sottovoci, elenco vuoto, fonte del piano assente, nome del piano non valido | la 2026-12-23, con l'impronta attesa scritta nella prova, è uguale alla 2026-10-30-2 salvo il blocco del PIAO e tre fonti, e la versione in vigore conserva la voce del PIAO; voce del PIAO "Piano triennale per la prevenzione della corruzione e della trasparenza"; con il PIAO assorbe piano della performance e prevenzione della corruzione, con il PIAO semplificato la sola prevenzione della corruzione; la 2026-10-30-2 resta accanto, con l'impronta attesa scritta nella prova; ogni blocco guasto rende il file illeggibile |
| T-219 | fatto | Schermata alla prima apertura; salvataggio di chi non amministra, con nonce sbagliato, fuori elenco, vuoto, con partenza fuori elenco, con un altro salvataggio in corso, riuscito, con un modulo aperto prima del cambio, senza cambi; registro che rifiuta | nessuna scelta preselezionata e partenza vuota; ogni rifiuto non salva; conflitto se il modulo era vecchio; il registro ha prima (vuota la prima volta) e dopo, con chi ha salvato; senza traccia nel registro la dichiarazione non cambia |
| T-220 | fatto | Voci del PIAO, del piano della performance, della prevenzione della corruzione e della relazione sulla performance, senza dichiarazione, con una non ammessa, con ciascuna delle tre, con la lettura che fallisce | senza dichiarazione, con una non ammessa, con il piano anticorruzione o con la lettura fallita niente sul PIAO; con il PIAO la frase sulla sua voce e "Contenuto nel PIAO" con il collegamento nelle due voci assorbite; con il PIAO semplificato la frase sua e il collegamento solo dalla prevenzione della corruzione; la relazione sulla performance mai |
| T-221 | fatto | Bacheca senza dichiarazione; con il piano anticorruzione; con il PIAO il 31 gennaio e il 1 febbraio, senza contenuto, con uno aggiornato l'anno prima, con uno aggiornato il 31 dicembre alle 23:30 UTC, con uno dell'anno; PIAO semplificato l'anno dopo; chi non amministra; pagina pubblica; dichiarazione illeggibile | senza dichiarazione l'avviso con il collegamento alla schermata; niente con il piano anticorruzione e fino al 31 gennaio; dal 1 febbraio il promemoria se non c'è un contenuto pubblicato o aggiornato dal 1 gennaio nel fuso del sito, con la frase sul termine che slitta col bilancio; mai a chi non amministra, mai sul sito; lettura fallita: il suo avviso |
| T-222 | fatto | Promemoria due volte nella stessa giornata; contenuto della voce del PIAO tolto senza passare da WordPress; poi salvato, cestinato, spostato in un'altra voce; lettura dei contenuti che fallisce | la seconda volta il promemoria usa il risultato conservato per sei ore; ogni salvataggio, cestinamento o cambio di voce lo rifà subito; una lettura fallita dà il suo avviso e non si conserva |

### La sottosezione Accessibilità (righe T-223..T-228)

L'ente dichiara se pubblica gli obiettivi, l'indirizzo della dichiarazione di
accessibilità, l'ultimo riesame e la sua scadenza annuale; la voce della sottosezione sta
nel file dell'albero. Secondo passo del punto 3 del piano, TRASP-18. Scheda:
`docs/implementazione/accessibilita.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-223 | fatto | Versione dell'albero in vigore | la 2026-12-24 è in vigore, uguale alla 2026-12-23 salvo la collocazione `accessibilita` verso "Accessibilità e Catalogo dei dati, metadati e banche dati", la sua fonte e due fonti nuove; la 2026-12-23 resta accanto, con l'impronta attesa scritta nella prova |
| T-224 | fatto | Schermata alla prima apertura; salvataggio di chi non amministra, con nonce sbagliato, con ogni campo non valido (risposta fuori elenco, indirizzo non HTTPS o vuoto, data malformata o futura nel fuso del sito, scadenza diversa dal millesimo della data e da quello dopo, obiettivi senza millesimo o con millesimo fuori dai limiti), con un altro salvataggio in corso, riuscito, con un modulo aperto prima del cambio, senza cambi; indirizzo fuori da form.agid.gov.it; registro che rifiuta | nessuna risposta preselezionata e partenza vuota; ogni rifiuto non salva; l'indirizzo fuori da form.agid.gov.it si salva con l'avviso; conflitto se il modulo era vecchio; il registro ha prima (vuota la prima volta) e dopo; senza traccia nel registro niente cambia |
| T-225 | fatto | Voce della sottosezione e un'altra voce, senza dichiarazione, con un dato conservato non valido, con dichiarazione e obiettivi, con la lettura che fallisce | senza dichiarazione, con un dato non valido o con la lettura fallita niente; con la dichiarazione il collegamento con la data del riesame e la scadenza; con gli obiettivi su Form AGID il loro collegamento con il millesimo; nelle altre voci mai |
| T-226 | fatto | Casella "Obiettivi di accessibilità" su un contenuto della voce e di un'altra voce; salvataggio con nonce sbagliato, senza permesso, con valore non ammesso, riuscito, con un modulo aperto prima del cambio e lasciato com'era; registro che rifiuta; pagina pubblica | la casella compare solo per i contenuti della voce; ogni rifiuto non salva; il modulo vecchio non tocca la casella; il registro ha prima e dopo; sulla pagina i contenuti con la casella vengono prima, con "Obiettivi di accessibilità per il" e il millesimo della pubblicazione nel fuso del sito |
| T-227 | fatto | Bacheca senza dichiarazione e con lettura fallita; riesame del 1° ottobre 2025 per la scadenza 2025 il 23 e il 24 settembre 2026, per la scadenza 2026 il 23 e il 24 settembre 2027, per la scadenza 2025 il 10 marzo 2027; obiettivi con la risposta no, con la risposta sì il 31 marzo e il 1° aprile, con il collegamento dell'anno e dell'anno prima, con un contenuto con la casella pubblicato il 31 dicembre 2025 alle 23:30 e alle 22:30 UTC; conteggio conservato e svuotato; chi non amministra; pagina pubblica | gli avvisi nei casi della scheda e solo in quelli; un contenuto pubblicato il 31/12 alle 23:30 UTC conta per l'anno dopo a Roma; il conteggio si conserva e la casella tolta lo svuota; mai a chi non amministra, mai sul sito |
| T-228 | fatto | Lettura della casella degli obiettivi che fallisce: pagina pubblica, promemoria, riquadro, salvataggio | sulla pagina il contenuto resta al suo posto, senza etichetta; il promemoria dà l'avviso di lettura fallita e non conserva il conteggio; il riquadro lo dice e non mostra la casella; il salvataggio non scrive e non lascia nel registro un valore di prima falso |

### Nome della sezione e collegamento dalla pagina iniziale (righe T-229..T-235)

Il titolo della pagina della sezione si controlla a ogni pagina della bacheca; il
collegamento dalla pagina iniziale si cerca con il compito giornaliero e il pulsante del
controllo dell'accesso, in un controllo a sé con un esito suo. Primo passo del punto 4 del
piano, TRASP-01. Scheda: `docs/implementazione/pagina-iniziale.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-229 | fatto | Pagina della sezione mai scelta, scelta e poi eliminata, scelta con un numero di un articolo o non numerico, con la lettura che fallisce solo sull'opzione o solo sulla pagina, in bozza, privata, nel cestino, con password, senza il codice breve della sezione, con il titolo "Amministrazione Trasparente" (grafia del PNA 2025), tutto maiuscolo, con la sola T maiuscola, con spazi doppi, "Trasparenza", tutto minuscolo, con marcatori, giusta; chi non amministra | mai scelta: la bacheca tace (come per l'accesso) e la schermata lo dice; scelta e poi sparita: avviso anche in bacheca; lettura fallita: il suo avviso, mai "mai scelta" né "eliminata"; non aperta o senza codice breve: avviso e collegamento non controllato; grafia del PNA 2025: come giusta; titolo diverso, anche solo nelle maiuscole: avviso con il titolo trovato e le due grafie ammesse, con escaping; giusta: niente; mai a chi non amministra, solo in bacheca |
| T-230 | fatto | Collegamento alla sezione assoluto, senza barra finale, relativo alla cartella principale e alla pagina, senza schema, in https, con `www.`, con il dominio maiuscolo, con un'ancora, con parametri in più, con spazi e marcatori nel testo, come immagine con testo alternativo, con `aria-label`, fra più collegamenti alla sezione, stampato dal codice breve; con `<base>`; indirizzi senza permalink con `page_id` giusto e sbagliato | tutti trovati; `<base>` sposta gli indirizzi relativi; senza permalink conta il `page_id`; la schermata dice che il collegamento c'è e la bacheca tace |
| T-231 | fatto | Testo senza collegamento, collegamento in un commento, in uno script, in uno stile, verso un'altra pagina, verso una sottopagina, verso un altro sito o un sottodominio, posta, altro schema, senza indirizzo; collegamento alla sezione con "Trasparenza", con la sola T maiuscola, tutto maiuscolo; collegamento con "Amministrazione Trasparente" (grafia del PNA 2025) | i primi "manca"; i secondi "altro testo" con il testo trovato; l'ultimo "presente"; in bacheca l'avviso con il codice breve e il piè di pagina come rimedio; il testo trovato esce con escaping |
| T-232 | fatto | Parametri della richiesta; errore di rete, rinvio, 401, 403, 404, 429, 500, 503, 200 senza contenuto, lettore dell'HTML che manca, pagina della sezione illeggibile (guasto sull'opzione o sulla pagina); pagina iniziale tagliata al limite senza collegamento, con un collegamento con un altro testo, con quello giusto prima del taglio; pagina lunga oltre 64 KB ma intera | una sola richiesta alla pagina iniziale, senza rinvii, senza cookie, con il limite di 1 MB e il tempo del controllo dell'accesso; ogni caso "non verificabile" col motivo, mai "manca" né "altro testo" sulla pagina tagliata; con la sezione illeggibile nessuna richiesta, e mai "senza sezione"; trovato prima del taglio vale; la pagina lunga intera si legge in fondo |
| T-233 | fatto | Senza pagina della sezione; sezione che è la pagina iniziale; mappa dei link che non esce; tempo del controllo degli indirizzi finito; pulsante senza nonce, senza permesso, riuscito, con l'esito della pagina iniziale che non si scrive; schermata "Mappa dei link" | nessuna richiesta senza sezione o con la sezione in pagina iniziale, dove resta solo il controllo del titolo; con la mappa guasta o il tempo finito il controllo della pagina iniziale gira e ha il suo esito; il pulsante conserva tutti e due gli esiti e dice quando uno non si scrive; la parte della schermata sta prima del pulsante |
| T-234 | fatto | Esito conservato, poi cambiano l'indirizzo della pagina della sezione, la pagina scelta, l'indirizzo del sito; ogni riferimento da solo; bacheca in HTTPS con il sito in http, nei due versi; esito che non si legge, scritto male in un qualsiasi campo, assente | esito vecchio mai mostrato: "da ricontrollare" finché non si ricontrolla; lo schema di indirizzi e richiesta viene dall'indirizzo del sito, quindi l'esito del compito vale nella bacheca in HTTPS e viceversa; esito illeggibile o scritto male: il suo avviso, non "nessun controllo"; assente: niente |
| T-235 | fatto | Codice breve senza pagina della sezione, con la pagina giusta, con un attributo, con un titolo sbagliato, con la pagina in bozza, privata, con password, nel cestino, con la sezione non avviata | collegamento alla pagina della sezione con il testo fisso "Amministrazione trasparente"; niente quando la pagina non si apre o la sezione non è avviata, mai un collegamento rotto |

## Collaudo congiunto con l'albo pretorio (righe T-148..T-151, T-168..T-169)

Con entrambi i plugin attivi: le pagine della trasparenza sono indicizzabili e in
sitemap, quelle dell'albo hanno noindex e sono fuori. È il controllo dell'errore
invisibile a occhio. Girano in un avvio separato (`composer test:con-albo`), con l'albo
procurato da `bin/installa-albo.sh` a una revisione fissata. Scheda:
`docs/implementazione/convivenza-albo.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-148 | fatto | Avvio con componente comune, albo e trasparenza | tre sezioni registrate, ciascuna con la sua politica (albo e storico: indicizzazione vietata, scaduti irraggiungibili; trasparenza: indicizzazione consentita, scaduti in archivio); ogni tipo nella sua sezione; nessun avviso in bacheca dalla trasparenza o dal componente comune |
| T-149 | fatto | Pagina dell'albo; pagina della sezione, anche aperta su una voce; pagina con tutti e due i codici brevi | albo: `noindex` nel sorgente e `X-Robots-Tag` nell'intestazione; sezione: nessun divieto né nel sorgente né nell'intestazione; pagina con tutti e due: divieto (vince l'albo, dubbio annotato nella scheda) |
| T-150 | fatto | Mappa del sito delle pagine | la pagina della sezione c'è, quella dell'albo no |
| T-151 | fatto | Con l'albo registrato accanto: contenuto della trasparenza con fine della pubblicazione futura, poi ieri | prima compare negli elenchi, poi è scaduto e sparisce; la politica resta quella della trasparenza. In più, in un avvio a parte, tutte le prove della suite normale con il codice dell'albo caricato (escluse quelle dell'avvio): controllo largo, senza le registrazioni dell'albo dopo che una prova le azzera |
| T-168 | fatto | Lo stesso file caricato due volte, come documento di un atto dell'albo pubblicato e come documento di un contenuto della trasparenza mostrato in una voce; poi l'atto tolto dall'albo; poi un secondo atto lasciato scadere con il compito pianificato mai eseguito (ALBO-15 dell'albo, prima riga) | due documenti e due file distinti; prima tutti e due si scaricano da anonimo, con l'impronta calcolata dalla prova; dopo, nello stesso istante, la copia dell'albo non esce dal punto pubblico e la pagina dell'albo non la elenca, la copia della trasparenza si scarica ed è identica |
| T-169 | fatto | Con le due copie, la copia dell'albo sostituita per oscuramento (ALBO-15 dell'albo, seconda riga) | l'albo consegna la versione oscurata e non quella uscente; nello stesso istante la copia della trasparenza si scarica, identica a prima, con il file sul disco invariato e lo stesso documento sotto il contenuto |

## Voci della sezione visibili ai motori di ricerca (righe T-152..T-153)

Scheda: `docs/implementazione/sezione-indicizzabile.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-152 | fatto | Indirizzo canonico: voce, radice, nessun parametro, voce sconosciuta, pagina senza codice breve, albero non disponibile; [attacco] parametro con codice | la voce ha come canonico il proprio indirizzo; negli altri casi resta quello di WordPress; il componente continua a non agganciare `wp_robots` |
| T-153 | fatto | Mappa del sito della sezione: due pagine con il codice breve, una in bozza, una con password; albero non disponibile; [guasto] lettura delle pagine fallita | ogni voce tranne la radice, per ogni pagina pubblicata senza password, una volta; con l'albero assente o la lettura fallita nessun indirizzo |

## Il file robots.txt non chiude la sezione (righe T-154..T-155)

Scheda: `docs/implementazione/robots-txt.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-154 | fatto | Lettura del file: regola sulla pagina, regola sui parametri, `Allow` più lungo, parità fra `Allow` e `Disallow`, `*` e `$`, `Disallow` vuoto, gruppo di un solo motore, più `User-agent` in fila, commenti, maiuscole nei nomi delle righe, file salvato con il segno BOM in testa | si trova la riga che chiude la pagina o le sue voci secondo RFC 9309; nessuna riga se vince `Allow`, se il `Disallow` è vuoto o se la regola è solo di un motore |
| T-155 | fatto | Avviso: file virtuale con una riga aggiunta dal filtro di WordPress, file vero nella cartella di WordPress, file vero non leggibile, lettura delle pagine della sezione fallita, nessuna pagina chiusa, schermata diversa dalla bacheca iniziale, utente senza il permesso di attivare componenti; [attacco] titolo della pagina con codice | avviso con pagina, cosa è chiuso e riga; il file vero vince su quello virtuale; file illeggibile o pagine non lette danno un avviso di controllo non fatto; nessun avviso se niente è chiuso, fuori dalla bacheca iniziale o a chi non può rimediare; ogni valore con escaping |

## Note di costruzione

- I file si pubblicano per sottosezione, non per articolo (lo provano i template
  ufficiali: `art.31-oiv`, `-or`, `-cc`; `art.13-op`, `-oa`, `-as`, `-org`, `-rif`).
- Il separatore dei CSV ufficiali è il punto e virgola.
- L'intestazione obbligatoria dei JSON segue la forma degli esempi ufficiali.

## La regola di crescita

Ogni bug scoperto diventa un test che prima riproduce il bug e fallisce, poi passa con
la correzione, e resta per sempre. La batteria può solo crescere.

## Il contenuto scaduto fuori da ogni strada di lettura (riga T-156)

Scheda: `docs/implementazione/scaduti-strade-di-lettura.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-156 | fatto | Contenuto pubblicato con documento e fine passata, accanto a uno in vigore, compito pianificato mai eseguito: pagina della sezione, punto pubblico dei documenti, interrogazioni del singolo e degli elenchi, ricerca e feed del tipo, documento dall'interfaccia informatica, anteprima incorporata, XML-RPC, pagina dell'allegato; mappa del sito | lo scaduto non compare su nessuna strada e il suo documento non si scarica né risponde, mentre quello in vigore compare su ogni strada provata; il tipo non ha una mappa del sito; il contenuto resta pubblicato, con testo, documento e file |

## Il contenuto scaduto non si cancella (righe T-157..T-158)

Scheda: `docs/implementazione/scaduti-conservati.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-157 | fatto | Contenuto pubblicato e scaduto, con documento: permesso di cancellare il contenuto e di modificare o cancellare il documento, cestino, cancellazione definitiva, cancellazione e cestino del documento, documento scollegato o ricollegato dalla libreria e poi cancellato, padre del documento o tipo del contenuto cambiati da codice, documento nuovo con il registro che rifiuta e senza, cancellazione dell'utente autore, documento già legato con il componente comune assente; accanto, un contenuto pubblicato in vigore, una bozza con documento, un contenuto pubblicato senza data di fine, un articolo pubblicato; [guasto] lettura dello stato fallita, data di fine doppia | sullo scaduto e sul suo documento nessun permesso di cancellare o modificare, niente cestino, niente cancellazione, nessun documento nuovo, e il motivo; senza componente comune lo stesso, senza errori; contenuto e documento restano dopo la cancellazione dell'autore; il contenuto in vigore, la bozza, quello senza data di fine e l'articolo si cestinano e si cancellano come prima; con la lettura fallita o la data doppia il contenuto non si cancella |
| T-158 | fatto | Contenuto pubblicato e scaduto riscritto in bozza, in revisione, privato, programmato, con il testo corretto; accanto, un contenuto in vigore rimesso in bozza; [guasto] con la lettura dello stato fallita, quella bozza mandata in revisione con il testo corretto, e lo scaduto riscritto in bozza e poi cestinato e cancellato a letture riprese | lo scaduto resta pubblicato e il testo corretto si salva; il motivo si mostra una volta; quello in vigore torna in bozza come prima; con la lettura fallita lo stato non cambia: la bozza resta bozza con il testo salvato, lo scaduto resta pubblicato, intero e non cancellabile |

## La conferma sui dati personali prima di pubblicare (righe T-159..T-160)

Scheda: `docs/implementazione/dati-personali.md`.

| # | Stato | Il test, in parole | Esito atteso |
|---|---|---|---|
| T-159 | fatto | Contenuto in bozza pubblicato o programmato senza conferma, dal modulo, con `wp_update_post()`, con `wp_publish_post()`, con un contenuto nuovo; con conferma; contenuto già pubblicato modificato; programmato che arriva alla data; contenuto rimesso in bozza e ripubblicato; un articolo; [attacco] casella non spuntata con il gettone, conferma per un altro contenuto, gettone sbagliato, utente che non può pubblicare; [guasto] registro che rifiuta, lettura dello stato fallita | senza conferma resta in bozza, con il motivo una volta, e dalla scrittura non passa da pubblicato; con conferma si pubblica e il registro ha la conferma con chi l'ha data; il già pubblicato e il programmato non la chiedono, il rimesso in bozza sì; l'articolo si pubblica come prima; ogni attacco e guasto: resta in bozza |
| T-160 | fatto | Riquadro sul contenuto in bozza, pubblicato, programmato, per chi può pubblicare e per chi no; aggancio alla schermata del contenuto | in bozza, a chi può pubblicare: i casi tipici, la frase sui dati relativi alla salute, la casella con il gettone; altrimenti niente |

## Le letture fallite nel riquadro della voce e nell'installazione (righe T-161..T-162)

Scheda: `docs/implementazione/letture-fallite-voci.md`.

| Riga | Stato | Caso | Atteso |
|---|---|---|---|
| T-161 | fatto | Voce con obbligo, versione e dato salvati; [guasto] lettura fallita dell'obbligo, della versione, del dato, nel riquadro e nel salvataggio; obbligo con due valori; invio dal riquadro senza modulo; accanto, la stessa voce con le letture che riescono | con il guasto il riquadro mostra l'avviso e nessun campo, il salvataggio non scrive e mostra il motivo una volta, il dato salvato resta intero; senza guasto riquadro e salvataggio come prima |
| T-162 | fatto | Componente con la versione da aggiornare; [guasto] lettura della versione installata fallita, con un permesso tolto a mano a un ruolo; accanto, la versione in memoria rimasta indietro rispetto a quella scritta | con il guasto i permessi non si toccano, il permesso tolto resta tolto e in bacheca c'è l'avviso; a letture riprese l'aggiornamento si fa; con la versione già scritta niente da fare |

## La verifica periodica dei rinvii alle banche dati (righe T-163..T-166)

Scheda: `docs/implementazione/verifica-rinvii.md`.

| Riga | Stato | Caso | Atteso |
|---|---|---|---|
| T-163 | fatto | Salvataggio di un rinvio: dichiarazione, cambio di indirizzo, rimozione, stesso rinvio; [guasto] verificatore che rifiuta la registrazione, rimozione che non riesce | dopo la dichiarazione il verificatore ha il rinvio con l'indirizzo e l'intervallo di un giorno; dopo il cambio l'indirizzo nuovo con esito mai; dopo la rimozione niente; con il guasto il rinvio resta salvato (o tolto) e il messaggio lo dice |
| T-164 | fatto | Apertura della schermata: rinvio conservato mai affidato, rinvio conservato non più valido con l'albero in vigore, rinvio uguale già affidato, collegamenti rimasti; [guasto] lettura dei rinvii fallita; salvataggio in corso | il primo si registra, il secondo si toglie, il terzo non cambia esito né data; con il guasto, o con un salvataggio in corso, nessuna registrazione e nessuna rimozione, e la schermata lo dice |
| T-165 | fatto | Schermata con rinvii mai controllati, che rispondono, che non rispondono, in ritardo, non affidati, con indirizzo diverso nel verificatore; [guasto] lettura dell'esito fallita; [attacco] motivo con codice | per ciascuno l'esito con data e ora nel fuso del sito e il motivo; in testa l'elenco delle voci da guardare (non risponde, in ritardo, non affidata, esito non leggibile) e solo quelle; ogni valore con escaping |
| T-166 | fatto | Versione richiesta e chiave: voce in minuscolo, voce con maiuscole, due voci che differiscono solo per le maiuscole | interfaccia richiesta `1.13.0`; chiave uguale all'identificativo in minuscolo, `v-` più impronta con le maiuscole; chiavi distinte |

## Il blocco dei salvataggi sui lucchetti del componente comune (riga T-167)

Scheda: `docs/implementazione/lucchetti-comuni.md`.

| Riga | Stato | Caso | Atteso |
|---|---|---|---|
| T-167 | fatto | Banca dati a blocco unico imitata: salvataggio con il blocco della sezione e, dentro, il lucchetto di un altro componente preso e lasciato; blocco preso da un'altra richiesta; presa e rilascio; interfaccia richiesta | dopo il lucchetto dell'altro componente il blocco resta chiuso per un'altra richiesta, e si apre solo al rilascio del salvataggio; con il blocco tenuto da un'altra richiesta la presa non riesce dopo l'attesa; la presa passa dal componente comune; interfaccia almeno `1.14.0` |
