# Architettura: quali parti fanno cosa

La mappa del plugin: a cosa serve ogni parte, così una modifica a un file dice subito
che cosa sta toccando. I nomi di classe sono il contratto per il codice; se un nome deve
cambiare, si aggiorna prima questo documento, nello stesso commit.

Il plugin dipende da `conformita-core` e gli dichiara le sue politiche: indicizzazione
**obbligatoriamente consentita** e scadenza "esce dalla sezione ma resta in archivio per
l'accesso civico". Sono l'esatto contrario delle politiche dell'albo pretorio, ed è il
motivo per cui core pretende la dichiarazione esplicita e rifiuta di partire senza.

## Il principio costruttivo: dichiarativo, non cablato

La regola che governa tutto il plugin: **l'albero delle sezioni e gli schemi ANAC sono
file di dati, non codice PHP**. Il PHP è un motore che legge le definizioni e produce
moduli di inserimento, pagine, validazioni ed export. Quando ANAC aggiorna uno schema
(è già successo due volte in diciotto mesi), si aggiunge un file di definizione nuovo:
il codice non si tocca. C'è un test statico che verifica che i nomi dei campi degli
schemi non compaiano mai nei sorgenti PHP.

## La vita di un dato di trasparenza

```
DATO  (per esempio: un pagamento, una voce di organizzazione)
 |
 +--> viene compilato come bozza
 |       campi strutturati generati dallo schema in vigore
 |       [MotoreSchemi, Alberatura]
 |
 +--> viene validato
 |       contro il JSON Schema ufficiale ANAC, mai contro una copia nostra
 |       esiti possibili: validato / pubblicabile provvisoriamente /
 |       non pubblicabile. Nei due casi di difformita' parte la
 |       segnalazione al RPCT, registrata
 |       [MotoreSchemi, StatiEditoriali]
 |
 +--> viene pubblicato nella sua sottosezione
 |       pagina indicizzabile, dato esportabile in formato aperto,
 |       file con nome a date, data di aggiornamento esposta,
 |       voce nel registro di core
 |       [Alberatura, Esportazione, core: Registro]
 |
 +--> resta pubblicato cinque anni
 |       dal 1 gennaio dell'anno successivo all'obbligo
 |       aggiornarlo = nuova versione con data nuova, non sovrascrittura muta
 |       [core: MotoreScadenza]
 |
 +--> alla scadenza esce dalla sezione
         MA non si cancella: resta nell'archivio ad accesso controllato,
         ottenibile con l'accesso civico
         [PoliticaTrasparenza, core: MotoreScadenza]
```

Le voci che non contengono dati ma **rinviano** altrove (banche dati nazionali) seguono
un ciclo proprio: si registrano con etichetta, data e amministrazione titolare, e il
verificatore di collegamenti di core le ricontrolla periodicamente; un rinvio rotto
viene segnalato.

## Le parti del plugin

| Classe (in `src/`) | Responsabilità | Requisiti |
|---|---|---|
| `Alberatura` | Costruisce l'albero delle sezioni dal file di definizione conforme all'Allegato A; denominazioni esatte, data di aggiornamento per nodo, stato dell'obbligo per nodo; voci coperte da un modulo ANAC, voci legate alla cessazione e banche dati a cui una voce può rinviare, come dati del file | TRASP-01, TRASP-04, TRASP-10, TRASP-25, TRASP-27, TRASP-29 |
| `CatalogoSchemi` | Legge e controlla il catalogo `schemas/catalogo.json`: versioni per obbligo con date e fonte, file degli schemi e delle definizioni comuni, rimandi risolti in locale; codice della versione dalla data e dall'impronta del contenuto, codice di prima ancora letto, obblighi sospesi per un difetto dei loro file | TRASP-06, TRASP-26 (righe T-27, T-28, T-37, T-193, T-194) |
| `MotoreSchemi` | Sceglie la versione in vigore, valida contro i JSON Schema ufficiali con la libreria opis/json-schema nella copia prefissata, restituisce i difetti con percorso e regola; dice la versione a parole, con la data del testo quando due versioni hanno numero e data uguali | TRASP-05, TRASP-06, TRASP-26 (righe T-37, T-195) |
| `TipoVoce` | Registra il tipo della voce di trasparenza attraverso il componente comune, chiuso al pubblico e fuori dall'interfaccia REST | TRASP-05 |
| `Permessi`, `Installazione` | Permessi della voce e del contenuto chiesti al componente comune e assegnati all'amministratore e ai ruoli della redazione a ogni cambio di versione installata, con il permesso di consultare i contenuti scaduti che dalla versione 1.11.0 del componente comune serve per aprirne i file; il permesso di amministrare la sezione, dato all'amministratore una volta sola, e l'avviso quando nessun ruolo lo ha; con la versione installata illeggibile i permessi non si toccano e c'è l'avviso (T-162) | TRASP-27 |
| `SchermataStati` | La schermata "Stato delle voci": elenco delle voci, scelta dello stato, salvataggio tutto o niente con una voce di registro per cambio; si applicano solo le voci cambiate rispetto a quanto il modulo mostrava | TRASP-19, TRASP-27 |
| `Opzione` | Lettura di un'opzione dalla banca dati che distingue l'assenza dalla lettura fallita, per chi deve riscriverla | trasversale |
| `Responsabile` | I dati del responsabile della prevenzione della corruzione e della trasparenza: controllo e riquadro pubblico nella voce che l'albero indica | TRASP-13 |
| `SchermataResponsabile` | La schermata "Responsabile": salvataggio tutto o niente con una voce di registro senza dati personali; avviso finché il responsabile manca | TRASP-13, TRASP-19 |
| `ControlloRobots` | Avviso nella bacheca iniziale quando il file robots.txt chiude la pagina della sezione o le sue voci | TRASP-03 |
| `ConservazioneScaduti` | Il contenuto o la voce su modulo pubblicati e scaduti, e i loro allegati, non vanno nel cestino, non si cancellano e il contenuto non esce dalla pubblicazione | TRASP-09 |
| `IndicizzazioneVoci`, `MappaVoci` | Indirizzo canonico di ogni voce e mappa del sito delle voci, senza toccare `wp_robots` | TRASP-03 |
| `AccessoCivico` | A chi si chiede l'accesso civico: ufficio e titolare del potere sostitutivo con i loro recapiti, indirizzo del modulo; controllo e lettura che distingue l'assente dalla lettura fallita; riquadro pubblico "Come si chiede l'accesso civico" nella voce che l'albero indica, con il responsabile preso dai suoi dati | TRASP-12 |
| `SchermataAccessoCivico` | La schermata "Accesso civico": le regole della schermata del responsabile, voce di registro senza dati personali, avviso finché i dati mancano | TRASP-12, TRASP-19 |
| `RegistroAccessi` | Il registro degli accessi: controllo di una riga (tipo, argomento, date della richiesta e della decisione, esito), numeri mai riusati, lettura che distingue la lettura fallita; tabella pubblica nella voce dell'accesso civico, con le righe dei cinque anni calcolate in lettura | TRASP-12, TRASP-08 |
| `Testo` | Escaping del testo scritto dagli addetti, per i valori dei moduli e per la pagina: ricodifica anche le entità già scritte, così il browser rimanda il testo identico | TRASP-12, TRASP-13, TRASP-25 |
| `SchermataRegistroAccessi` | La schermata "Registro degli accessi": aggiunta, correzione e rimozione di una riga alla volta, con nonce, blocco, conflitto sulla partenza e voce di registro senza valori scritta prima del dato | TRASP-12, TRASP-19 |
| `ImportazionePagine` | Il rapporto che precede il passaggio di una sezione tenuta come pagine: voce proposta dal titolo, file letti solo dal disco dentro la cartella dei caricamenti, con dimensione e impronta, file oltre il termine ordinario di pubblicazione da verificare, pagine non pubblicate contate e non lette, voci senza pagina. Con `porta()` crea i contenuti in bozza delle pagine scelte, con voce, pagina d'origine e riga di registro, una volta sola. Con `copia()` copia i file scelti fra i documenti dei contenuti in bozza o in attesa, da un temporaneo, una volta per impronta; i file oltre il termine ordinario o senza data solo con la conferma, mai quelli già protetti dal componente comune | nessuno nuovo; protegge TRASP-09 e TRASP-19 |
| `SchermataImportazione` | La schermata "Importazione dalle pagine": chiede la pagina d'ingresso, pretende permesso della sezione e nonce prima di leggere, mostra il rapporto e, a chi può creare contenuti, il modulo "pagina vecchia, voce nuova" e il modulo "file da copiare nelle bozze" e il modulo "vecchi indirizzi", con le loro risposte | come sopra |
| `VecchiIndirizzi` | La pagina della sezione scelta, gli indirizzi delle pagine portate registrati sui contenuti con la loro voce di registro, e il rinvio permanente dall'indirizzo di una pagina vecchia che non risponde più alla voce attuale del contenuto | nessuno nuovo; protegge TRASP-09 e TRASP-19 |
| `Rinvii` | I rinvii alle banche dati dichiarati dall'ente: controllo di banca dati, indirizzo, etichetta e data contro l'albero in vigore, lettura dalla banca dati che distingue l'assente dalla lettura fallita; riquadro pubblico nella voce, con chi tiene la banca dati e chi risponde all'accesso civico | TRASP-11, TRASP-25, TRASP-29 |
| `SchermataRinvii` | La schermata "Rinvii alle banche dati": un modulo per voce, salvataggio con voce di registro, conflitto, rinvio conservato che non vale più segnalato | TRASP-25, TRASP-29, TRASP-19 |
| `TipoContenuto` | Registra il tipo del contenuto libero della sezione, testo e documenti, attraverso il componente comune, chiuso al pubblico e fuori dall'interfaccia REST; dichiara che i suoi file seguono la pagina della sezione, con la condizione di `ContenutiPubblici` | TRASP-19 |
| `SchedaContenuto` | Il riquadro "Voce della sezione": scelta fra le voci senza sottovoci, salvataggio con una voce di registro, conflitto se un altro ha cambiato la voce dopo l'apertura; avviso sul modulo ANAC che copre la voce | TRASP-19 |
| `SchedaDocumenti` | Il riquadro "Documenti": deposito attraverso il componente comune, rimozione solo su un contenuto non pubblicato, voce di registro con nome e impronta per ogni aggiunta e rimozione; `deposita_nel_blocco()` per chi tiene già il blocco della sezione, come l'importazione dalle pagine | TRASP-19 |
| `ContenutiPubblici` | I contenuti che la pagina pubblica mostra in una voce: pubblicati, senza password, con una voce valida e la fine non passata, ricontrollati uno per uno, con l'avviso di indisponibilità se la lettura fallisce; data di ultimo aggiornamento di ogni contenuto e di ogni voce, la più recente fra quelle sotto; testo ripulito, codici brevi non eseguiti; i documenti sotto ogni contenuto e la condizione che il componente comune chiama prima di consegnarli: il contenuto deve comparire nella pagina | TRASP-02, TRASP-09, TRASP-10 |
| `SchedaPubblicazione` | Il riquadro "Pubblicazione": data da cui decorre l'obbligo, ultimo giorno degli effetti facoltativo, cessazione nelle voci che l'albero lega alla cessazione, fine calcolata con la durata dell'albero, prolungata dagli effetti o contata dalla cessazione, scritta attraverso il componente comune, voce di registro, conflitto, riallineamento; anche sulle voci su modulo, senza cessazione | TRASP-08, TRASP-19 |
| `Metadato` | Lettura di un metadato dalla banca dati che distingue l'assenza dalla lettura fallita, per chi deve riscriverlo | trasversale |
| `Blocco` | Il blocco della banca dati che tiene in fila i salvataggi delle schermate di gestione, chiesto ai lucchetti del componente comune (T-167) | TRASP-19 |
| `ChiusuraPubblicazione` | Un tentativo di pubblicare una voce senza dato validato o provvisorio, letto in quel momento, la lascia in bozza; una voce già pubblicata che si salva resta pubblicata | TRASP-28 (righe T-40, T-187) |
| `ModuloSchema` | Costruisce i campi del modulo leggendo lo schema di una versione, e dai valori inviati ricostruisce il dato; mostra il dato pubblicato come tabelle con le etichette dello schema; non conosce nessun campo di nessuno schema | TRASP-05, TRASP-06 |
| `SchedaVoce` | Riquadro dei dati nella schermata della voce: scelta dell'obbligo, legame con la versione in vigore scritto una volta sola, salvataggio con nonce e permesso, esito del controllo e difetti accanto ai campi; con obbligo, versione o dato illeggibili niente modulo e niente scrittura (T-161); un dato cambiato riporta in bozza lo stato, con la traccia prima della scrittura (T-179) | TRASP-05, TRASP-26 |
| `PoliticaTrasparenza` | Dichiara a core: indicizzazione consentita, scadenza quinquennale con uscita senza cancellazione, calcolo della decorrenza dal 1° gennaio successivo | TRASP-03, TRASP-08, TRASP-09 |
| `RuoliRedazione` | Ruoli "Redattore della trasparenza" e "Responsabile della validazione", nati una volta con un marcatore, e il permesso di validare; un ruolo omonimo di altri non si tocca | TRASP-28 (righe T-173..T-176) |
| `StatoDato` | Stato del dato su modulo (bozza, validato, pubblicabile provvisoriamente, non pubblicabile) legato all'impronta del dato e alla versione dello schema; passaggi solo con il permesso di validare, nel registro prima della scrittura; riquadro della voce e colonna dell'elenco; a ogni validazione conserva la copia del dato, dopo il controllo del nome | TRASP-28, TRASP-21 (righe T-177..T-181, T-199, T-201) |
| `SegnalazioneResponsabile` | Nei due stati di difformità: segnalazione nel registro prima dello stato, posta al responsabile dopo il blocco con quattro esiti registrati, avviso in bacheca ricavato dallo stato letto | TRASP-28 (righe T-182..T-186) |
| `DatiPubblici` | Il dato su modulo che arriva al pubblico: visibile solo se la voce è pubblicata, lo stato letto è conforme, la fine non è passata e il registro ha il passaggio con la firma di adesso; tabella dallo schema nelle voci del modulo, scarico in JSON e nei modelli CSV da un indirizzo del plugin, colonna "Sul sito" | TRASP-05, TRASP-06, TRASP-07, TRASP-28 (righe T-188..T-192, T-197) |
| `ModelliCsv` | I modelli CSV dell'Autorità come file di dati in `schemas/csv/`, con le corrispondenze colonna-campo; controllo al caricamento (impronta del testo normalizzato, colonne, tipi, percorsi, nomi confrontati con lo schema della versione) che spegne solo il modello difettoso e lo dice in bacheca; righe da un solo elenco o da oggetti nominati; celle con virgolette e apostrofo davanti alle celle-formula | TRASP-07 (righe T-196, T-197) |
| `Riutilizzo`, `SchermataRiutilizzo` | La condizione di riutilizzo fra tre testi chiusi (formula dell'art. 7 finché l'ente non sceglie, CC BY 4.0, CC0 1.0), mostrata vicino agli scarichi e nella pagina iniziale; schermata con permesso, nonce, conflitto e traccia nel registro con prima e dopo | TRASP-07 (riga T-198) |
| `NomiFile` | Le regole dei nomi dei file come dati in `dati/nomi-file.json`: dove stanno le due date nel dato, il nome di ogni obbligo e le voci dell'albero dei suoi file, nome e voce di ogni modello CSV; date controllate (forma, giorno vero, ordine, non nel futuro) con il giorno della validazione come riserva | TRASP-21 (righe T-199, T-200) |
| `Copie` | La tabella `<prefisso>trasparenza_pa_copie`, creata all'installazione: una fotografia del dato a ogni validazione, con date del nome e firma del passaggio; nessuna funzione che cambi una riga, nessuna interfaccia REST | TRASP-21 (riga T-201) |
| `FilePubblici` | I file pubblici di un obbligo: dato visibile adesso e copie delle voci aperte, la più recente per l'ultima versione; consegna per voce dell'albero e nome; controllo dei nomi uguali alla validazione | TRASP-21 (righe T-199..T-202) |
| `IndirizziFile` | Le regole di riscrittura sotto la pagina della sezione e le voci dell'albero, scritte solo quando cambiano, con il controllo delle pagine che occupano l'indirizzo e il ripiego ai parametri | TRASP-21 (riga T-200) |
| `SchermataRitiro` | Le versioni pubblicate, con il ritiro motivato da chi valida: permesso, nonce della copia, prima il registro poi la cancellazione verificata | TRASP-21 (riga T-201) |
| `VerificaRinvii` | Affida i rinvii validi al verificatore di core con l'intervallo di un giorno e toglie gli altri, al salvataggio e all'apertura della schermata dei rinvii; esito dell'ultimo controllo e voci da guardare (T-163..T-166) | TRASP-25 |
| `Esportazione` | Denominazione dei file a date e versione, con l'indirizzo stabile dell'ultima versione | TRASP-21 |
| `AtMap` | Genera il file at_map dalla corrispondenza in `dati/at-map/` con l'URL di ogni voce del modello, lo controlla contro lo schema ufficiale e lo serve solo se valido; data dal cambio del contenuto; riga ATmap nel robots solo se attivata; avvisi in bacheca | TRASP-22, TRASP-23 (righe T-203..T-206) |
| `Piao`, `SchermataPiao` | Il piano che l'ente dichiara (PIAO, PIAO semplificato, piano anticorruzione), senza predefinito; con il PIAO la frase sulla voce del PIAO e il collegamento dalle voci dei piani assorbiti, prese dal file dell'albero; promemoria in bacheca dopo il 31 gennaio; schermata con permesso, nonce, conflitto e traccia nel registro con prima e dopo | TRASP-14 (righe T-218..T-222) |
| `Accessibilita`, `SchermataAccessibilita`, `RiquadroObiettivi` | Quello che l'ente dichiara sull'accessibilità (pubblica o no gli obiettivi, indirizzo della dichiarazione, ultimo riesame e sua scadenza annuale, obiettivi su Form AGID), senza predefinito; collegamenti nella voce che il file dell'albero indica; casella "Obiettivi di accessibilità" sui contenuti di quella voce, che sulla pagina vengono prima con il millesimo; promemoria in bacheca per il riesame e per gli obiettivi dal 1° aprile; schermata e riquadro con permesso, nonce e traccia nel registro | TRASP-18 (righe T-223..T-228) |
| `VociVuote` | Le voci dichiarate applicabili che al cittadino appaiono vuote, elencate nella schermata "Stato delle voci" con i modi per rimediare; ogni lettura fallita è un errore, mai un elenco incompleto; niente sul sito | art. 31, TRASP-27 (riga T-255) |
| `IndiziPdf` | Al caricamento di un PDF chiede al componente comune gli indizi (scansione, senza struttura, senza titolo, senza lingua) e conserva l'esito con l'allegato; li mostra nel messaggio del caricamento e nel riquadro dei documenti, come indizi che non bloccano | TRASP-20, TRASP-15 (righe T-214..T-217) |
| `ControlloAccesso` | Una volta al giorno e con il pulsante "Controlla adesso", chiede al sito come visitatore anonimo la mappa dei link e i suoi indirizzi (solo HTTPS, nel sito, senza rinvii, con tempo massimo) e conserva l'esito; avviso in bacheca per il sito in `http://` e per gli indirizzi bloccati; il controllo non cambia pagine né file | TRASP-24 (righe T-209..T-212) |
| `CartellaSito` | La cartella del server che risponde all'indirizzo principale del sito, anche con WordPress in una sottocartella: lì si cercano `robots.txt` e `at_map.json` veri | TRASP-03, TRASP-22 (riga T-208) |
| `SchermataMappaLink` | Indirizzo e stato della mappa; accende o spegne la riga ATmap con permesso, nonce, registro e controllo del conflitto | TRASP-23 (riga T-207) |
| `AccessoCivico` | Modulo di richiesta, destinatario e titolare del potere sostitutivo, registro delle richieste | TRASP-12 |
| `ControlloPreventivo` | Passaggio obbligato sui dati personali prima della pubblicazione | TRASP-16 |
| `AvvisoPdf` | Avviso euristico sui PDF sospetti al caricamento | TRASP-15 |

Le definizioni (alberatura e schemi) vivono in una cartella di dati del repository, una
sottocartella per versione, con la fonte ANAC citata in ogni file.

## Cosa arriva da conformita-core

| Meccanismo di core | Cosa fa per la trasparenza | Requisiti |
|---|---|---|
| Motore di scadenza | Filtro in lettura più compito pianificato: il dato scaduto esce dalla sezione anche a cron fermo, e non viene mai cancellato | TRASP-08, TRASP-09 |
| Controllo indicizzazione | Applica la politica dichiarata: nessun noindex, pagine in sitemap | TRASP-03 |
| Registro delle modifiche | Chi ha pubblicato o rimosso cosa e quando | TRASP-19 |
| Verificatore di collegamenti | Ricontrolla periodicamente i rinvii e ne registra l'esito | TRASP-25 |
| Consegna allegati | I documenti scaduti restano ottenibili solo dall'archivio ad accesso controllato | TRASP-09 |
| Battito di controllo | Rileva il cron fermo e avvisa | trasversale |

## Il confine tra trasparenza e core, in una frase

Il meccanismo di scadenza, il registro e il verificatore sono di core; la conoscenza di
cosa è l'Allegato A, di come sono fatti gli schemi ANAC e di come si chiama un file
esportato è tutta qui, e per la parte che cambia nel tempo sta nei file di dati, non nel
PHP.
