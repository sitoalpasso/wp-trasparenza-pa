# Pubblicazione dei dati su modulo

Scheda dei requisiti, 18 dicembre 2026, scritta prima delle prove e del codice. Quarto
passo del punto 1 del [piano](piano-requisiti-aperti.md): TRASP-05 e TRASP-06 (il dato su
modulo arriva al pubblico), con TRASP-28 (solo un dato validato o provvisorio). Righe di
collaudo da T-187. Gli stati e la segnalazione sono arrivati con le schede
[degli stati](stati-del-dato.md) e [della segnalazione](segnalazione-responsabile.md).

## In parole semplici

Oggi i dati compilati sul modulo dell'Autorità (artt. 4-bis, 13, 31) non escono mai: ogni
tentativo di pubblicarli li lascia in bozza (riga T-40). Adesso che ci sono gli stati e la
segnalazione, la pubblicazione si apre, ma solo per un dato **validato** o **pubblicabile
provvisoriamente**. Il dato pubblicato compare nella pagina pubblica delle voci della sezione
coperte dal suo modulo (per esempio "Articolazione degli uffici" per l'art. 13). Si vede in
due modi:

- **da leggere**, come tabella con i nomi dei campi presi dallo schema;
- **da scaricare**, nel formato del modulo (il file JSON che rispetta lo schema), quello che
  l'Autorità chiede.

## I requisiti

1. **Si pubblica solo un dato validato o provvisorio.** Lo sbarramento della riga T-40
   resta su tutte e due le strade di WordPress (scrittura del contenuto e cambio di stato
   diretto), ma lascia passare la voce il cui stato del dato, letto in quel momento, è
   validato o pubblicabile provvisoriamente. Negli altri casi la voce resta in bozza e il
   motivo dice quale stato serve. Una lettura fallita dello stato tiene la voce in bozza.
   Lo sbarramento vale per ogni strada che pubblica: schermata della voce, modifica rapida e
   modifica in blocco dell'elenco, codice, programmazione.
2. **Al pubblico arriva solo ciò che vale adesso.** Come per la scadenza, la visibilità è una
   proprietà del dato letto e non un evento: il dato si mostra e si scarica solo se la voce
   è pubblicata, lo stato letto adesso è validato o provvisorio e la pubblicazione non è
   scaduta. Se il dato cambia dopo la pubblicazione, lo stato torna bozza e il dato esce
   subito dal sito, senza aspettare nessun compito pianificato (vedi la prima scelta).
3. **Dove.** Nella pagina pubblica di ogni voce della sezione coperta dal modulo, secondo
   l'elenco già nel file dell'albero. Lo schema è uno per articolo e copre più voci: in
   ciascuna si mostra il dato intero. Più voci pubblicate dello stesso modulo si mostrano
   tutte, la più recente prima secondo la data del requisito 4. Il testo libero delle stesse voci resta (scelta del 28
   ottobre) e il riquadro "Voce della sezione" non dice più che la pubblicazione dal
   modulo è chiusa.
4. **Da leggere.** La tabella si costruisce dallo schema della versione con cui il dato è
   nato: titoli e descrizioni dello schema, valori con escaping, elenchi come righe. Il PHP
   non conosce nessun campo (la prova T-32 resta). Per ogni dato: titolo della voce, versione
   dello schema detta a parole, data dell'ultimo aggiornamento (TRASP-10), che per un dato
   su modulo è il giorno del passaggio di stato che lo ha reso pubblicabile. Si legge dal
   registro: conta l'ultimo passaggio a validato o provvisorio la cui firma coincide con
   quella dello stato di adesso, non l'ultimo passaggio qualsiasi. Se il registro non si
   legge, o il passaggio non si trova, il dato non si mostra: senza data di aggiornamento
   non è un dato a norma. (Oggi il componente comune restituisce un elenco vuoto anche
   quando la lettura fallisce; il plugin guarda l'errore della banca dati finché la
   correzione del componente comune non è unita.)
5. **Provvisorio.** Un dato pubblicabile provvisoriamente porta in pagina la frase "Dato
   pubblicato provvisoriamente: presenta difformità lievi e sarà sostituito non appena
   disponibili dati conformi", adattata dalle parole delle istruzioni operative. Il motivo scritto da chi
   valida non si pubblica (vedi la seconda scelta).
6. **Da scaricare.** Il file si serve da un indirizzo del plugin, non dalla cartella dei
   caricamenti, con le stesse condizioni del requisito 2: fuori da quelle condizioni la
   risposta è "non trovato", uguale a quella di una voce che non esiste. Il file è il dato
   salvato, tale e quale, con tipo `application/json`, codifica UTF-8, l'intestazione che
   impedisce al browser di indovinare un altro tipo e quella che vieta di conservarlo in
   memoria (`Cache-Control: no-store`), così un dato tolto non resta scaricabile da una copia. Il nome del file per ora è neutro
   (obbligo e numero della voce): le regole sul nome dei file sono il blocco 2 (TRASP-07,
   TRASP-20).
7. **Indicizzazione.** Pagina e file seguono la politica della sezione: indicizzabili,
   come il resto di "Amministrazione trasparente". L'interfaccia REST del tipo resta chiusa
   (`show_in_rest` falso): il formato aperto passa solo dall'indirizzo del requisito 6.
8. **Durata.** Una voce pubblicata ha la data di decorrenza e la fine della pubblicazione
   come gli altri contenuti della sezione (TRASP-08), con lo stesso riquadro e le stesse
   regole; alla scadenza esce dalla sezione e resta conservata (TRASP-09).
9. **Dati personali.** Negli schemi in vigore (letti nei file del catalogo del plugin)
   l'unico dato di una persona è, nell'art. 13, il nome e cognome del dirigente responsabile
   di ciascun ufficio, che la norma chiede di pubblicare. Nell'art. 4-bis il beneficiario di
   un pagamento è solo una categoria (persona fisica, altro soggetto, soggetto estero), senza
   nome né codice fiscale; l'art. 31 non ha dati di persone. Il plugin pubblica il dato come
   è stato compilato e validato: cosa mettere nei campi resta una scelta dell'ente. Il
   riquadro dello stato ricorda a chi valida di controllare i dati personali prima di
   validare.
10. **Nell'elenco delle voci** si vede se una voce pubblicata è davvero visibile oppure no,
   e perché (dato da rivalidare, pubblicazione scaduta).

## Due scelte, confermate il 18/12/2026

- **Dato cambiato dopo la pubblicazione.** Proposta: **esce subito dal sito** finché qualcuno
  non lo valida di nuovo; nell'elenco delle voci si vede "da rivalidare". È la lettura più
  prudente: al pubblico arriva solo un dato controllato. L'alternativa è tenere online
  l'ultima versione validata finché la nuova non è validata, ma vuol dire conservare una
  copia a parte di ogni dato pubblicato: più lavoro e un secondo dato da tenere allineato.
- **Il motivo del provvisorio in pagina.** Proposta: **no**, in pagina va solo la frase fissa
  del requisito 5. Il motivo è una nota interna per il responsabile della trasparenza e può
  contenere informazioni che non sono per il pubblico.

## Fuori da questo passo

- La versione dello schema come data più impronta (TRASP-26): PR 1e.
- Nome dei file, formato aperto per gli altri contenuti, condizioni di riutilizzo,
  file at_map: blocco 2.
- La memoria delle pagine del sito (cache): le pagine pubbliche dipendono dalla cache del
  sito o del servizio che lo ospita, che il plugin non controlla. Un dato tolto può restare
  visibile in una pagina conservata finché quella memoria non scade.
- Una tabella diversa per ciascuna voce coperta dallo stesso schema (solo la parte del dato
  che riguarda quella voce): servirebbe un elenco nel file dell'albero che leghi le parti
  dello schema alle voci. Si può aggiungere dopo, come dato.

## Com'è andata

Costruito come scritto sopra, prove prima del codice (righe T-187..T-192), nella classe
nuova `DatiPubblici` e in `ChiusuraPubblicazione`, `ModuloSchema`, `ContenutiPubblici`,
`SchedaPubblicazione`, `ConservazioneScaduti` e `StatoDato`. Le due scelte sono state
confermate come proposte. Dettagli decisi scrivendo il codice:

- **La firma nel passaggio.** Ogni passaggio di stato scritto nel registro porta ora la
  firma dello stato che nasce, come già la segnalazione. La data di aggiornamento si cerca
  con quella. I passaggi scritti prima di questo passo non l'hanno: un dato validato prima
  va validato di nuovo per comparire. Oggi nessun dato è pubblicato, quindi non si perde
  niente.
- **Solo il passaggio verso "pubblicata" si controlla.** Una voce già pubblicata che si
  salva di nuovo resta pubblicata, anche se il dato è cambiato: esce dal sito perché la
  visibilità si decide alla lettura, la colonna "Sul sito" dice "va validato di nuovo", e
  torna visibile appena qualcuno la valida, senza ripubblicarla. Così non si scontra con
  la conservazione degli scaduti, che tiene pubblicata una voce scaduta.
- **Validare e pubblicare con un clic solo non basta.** Nella schermata della voce WordPress
  scrive lo stato della voce prima dei riquadri: chi sceglie "Validato" e preme "Pubblica"
  insieme trova la voce in bozza con lo stato salvato, e il motivo gli dice di pubblicare
  di nuovo. Limite dichiarato.
- **Dove sta il dato nella pagina.** Dopo la data di ultimo aggiornamento della voce e prima
  del testo libero. La data della voce, e di quelle sopra, conta anche i dati su modulo.
- **Durata e conservazione.** Il riquadro "Pubblicazione" e la conservazione degli scaduti
  valgono anche per le voci; la data di cessazione non si ammette, perché nessuna voce
  coperta da un modulo è legata alla cessazione. Senza la data da cui decorre l'obbligo
  la voce pubblicata non si vede, come un contenuto.
- **Indirizzo dello scarico.** È la pagina iniziale del sito con il parametro
  `trasparenza_dato` e il numero della voce; vale solo un numero scritto in cifre.
- **Un campo che lo schema non descrive** si mostra con il suo nome, perché il dato
  pubblicato sia intero.
- **In revisione (Codex)**: lo stato e il dato si leggono con due letture diverse, quindi
  la firma si ricalcola sul dato letto per mostrarlo; se nel frattempo qualcuno ha salvato
  un dato nuovo, il dato non passa per validato. Un catalogo degli schemi che non si
  legge è un guasto, che la pagina dice, e non un dato senza schema.
- **Solo i venti passaggi più recenti** della voce si leggono per trovare la data
  (osservazione del revisore sul costo, a ogni visita e per ogni voce). Se il passaggio
  giusto è più vecchio, il dato va validato di nuovo per tornare visibile.

Le rotture volute, ciascuna da sola, con `PubblicazioneVociTest`, `PubblicazioneTest` e
`ConservazioneScadutiTest`: 38, tutte rosse tranne due che non cambiano niente
(il controllo che il passaggio sia verso validato o provvisorio, già implicito nella
firma, che contiene lo stato; il filtro per modulo nella pagina, già fatto dalla lettura
delle sole voci di quel modulo). Cinque sfuggivano al primo giro e hanno chiesto prove in
più: primo sbarramento tolto per le voci esistenti (il secondo rimediava, ma il registro
la scriveva pubblicata per un momento), voce già pubblicata rimessa in bozza a ogni
salvataggio, parametro dello scarico mai accettato, campo fuori schema non mostrato,
voce scaduta trasformata in contenuto.

## Norme e fonti

| Requisito | Fonte | Come è stata letta |
|---|---|---|
| Dati degli artt. 4-bis, 13, 31 secondo gli schemi dell'Autorità | d.lgs. 33/2013 art. 48; delibere ANAC 495/2024 e 481/2025 | schemi riletti dalla Guida ANAC (PR #6); articolo a memoria |
| Solo dati validati, o provvisori con difformità lievi | delibera ANAC 495/2024, Allegato 4 "Istruzioni operative" | letta il 14/12/2026 nella riproduzione del Quaderno ANCI (maggio 2025), non riaperta sul sito dell'Autorità |
| Formato aperto | d.lgs. 33/2013 art. 7 | a memoria |
| Campi con dati di persone negli schemi | file degli schemi nel catalogo del plugin (`schemas/`) | verificato sui file il 18/12/2026 |
| Durata e conservazione | d.lgs. 33/2013 art. 8, c. 3 | come già scritto in `docs/requisiti.md` |
| Data di ultimo aggiornamento | delibera ANAC 495/2024 | come già scritto in `docs/requisiti.md` (TRASP-10) |
