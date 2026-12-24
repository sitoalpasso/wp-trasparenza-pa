# Voce assolta con un collegamento a un'altra parte del sito

Scheda dei requisiti, 24 dicembre 2026, scritta prima delle prove e del codice. Secondo
passo del punto 4 del [piano](piano-requisiti-aperti.md): TRASP-11. Righe nuove da T-236.

## 1. Il problema, in parole semplici

Spesso un dato che la sezione deve mostrare è già pubblicato in un'altra parte del sito:
per esempio gli atti di gara nella pagina dei bandi, o i dati di una voce in un'altra voce
della sezione. La legge permette di non copiarlo una seconda volta: basta mettere nella
voce un collegamento alla pagina dove il dato si trova davvero.

Oggi il plugin lo permette solo verso le banche dati nazionali (i rinvii, TRASP-25 e
TRASP-29). Per un'altra pagina del proprio sito chi redige può solo scrivere un
collegamento dentro un contenuto della voce. Così nessuno tiene traccia di dove porta,
nessuno controlla che porti ancora a qualcosa, e la voce può puntare a una pagina vuota, a
una pagina sparita o a un'altra voce che a sua volta rimanda altrove.

## 2. Requisiti e vincoli

### Requisiti

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Per evitare duplicazioni, la pubblicazione nella sezione può essere sostituita da un collegamento alla parte del sito in cui sono presenti i dati, le informazioni o i documenti | d.lgs. 33/2013, art. 9, c. 1, secondo periodo | riletto su Normattiva il 24/12/2026 | facoltà dell'ente; il plugin deve permetterla |
| R2 | Il collegamento deve assicurare la qualità dell'art. 6: integrità, aggiornamento, completezza, tempestività, semplicità di consultazione, comprensibilità, omogeneità, facile accessibilità, conformità agli originali, provenienza, riutilizzabilità | stessa norma; art. 6, c. 1 | riletti su Normattiva il 24/12/2026 | obbligo |
| R3 | Il collegamento porta alla parte del sito dove il dato si trova: "altre parti del sito", "altra sezione del sito", "altra sotto-sezione del sito" (esempi: atti di gara dell'art. 37 nella sotto-sezione "Bandi di gara e contratti" anche tramite link; "Opere pubbliche" con il collegamento a "Bandi di gara e contratti"; provvedimenti delle società partecipate anche mediante collegamento) | delibera ANAC 1310/2016, parti sugli artt. 15-ter, 22, 37 e 38 | riletta in PDF il 24/12/2026 | indicazione dell'Autorità |
| R4 | Semplicità di consultazione: i dati vanno organizzati "evitando articolazioni complesse o ripetuti rinvii esterni" | PNA 2025, parte speciale trasparenza, par. 2.2 (delibera ANAC 19 del 28/01/2026) | riletto in PDF il 24/12/2026 | indicazione dell'Autorità, fonte più recente |
| R5 | Ogni sottosezione riporta la data di ultimo aggiornamento | PNA 2025, par. 2.5.2; d.lgs. 33/2013, art. 8 | riletto il 24/12/2026 | obbligo (TRASP-10) |
| R6 | Il collegamento porta al dato vero, non a una pagina intermedia vuota | `docs/requisiti.md`, TRASP-11, derivato da R1 e R2 | requisito del repository | criterio di collaudo |
| R7 | Il rinvio a una banca dati nazionale assolve l'obbligo "nei limiti dei dati effettivamente contenuti" nella banca dati: quello che la banca dati non contiene resta da pubblicare sul sito | d.lgs. 33/2013, art. 9-bis, c. 2 | riletto su Normattiva il 24/12/2026 | obbligo |

### Vincoli

- **Il plugin non può sapere se dall'altra parte c'è il dato giusto.** Può sapere solo se
  la pagina risponde, se è dello stesso sito e se non è una pagina che certamente non lo
  contiene (la pagina iniziale, la pagina della sezione, la voce stessa). Il resto lo
  dichiara chi redige, con un'etichetta, e il registro dice chi l'ha scritto.
- **Una cosa sola alla volta per verificare.** Il verificatore dei collegamenti del
  componente comune esiste già e serve i rinvii alle banche dati: si usa lo stesso, con lo
  stesso intervallo di un giorno. Nessun secondo verificatore.
- **La conformità non dipende dal verificatore.** Se non gira, la voce resta com'è e la
  schermata dice che il controllo è in ritardo, come per i rinvii.
- **L'accesso civico non si sposta.** A differenza delle banche dati dell'art. 9-bis, il
  dato resta dell'ente: la frase sull'accesso civico al titolare della banca dati non
  compare.
- **Sicurezza e registro.** Schermata con permesso della sezione e nonce; indirizzo solo
  HTTPS o con lo schema del sito, al più 2000 caratteri; etichetta in testo semplice, al più
  200 caratteri; ogni cambio nel registro di core con prima e dopo.

## 3. Le scelte

- **S1. Dove si dichiara.** Nella schermata che oggi si chiama "Rinvii alle banche dati",
  che diventa "Rinvii": per ogni voce, accanto al rinvio a una banca dati, un secondo tipo,
  "un'altra parte di questo sito". Un posto solo per tutto ciò che dice "questa voce è
  assolta altrove". Una voce può avere al più un rinvio a una banca dati e al più un
  collegamento interno, anche tutti e due: l'art. 9-bis, c. 2 (R7), assolve solo per i dati che
  stanno davvero nella banca dati, e per esempio per le gare una parte sta nella banca dati
  nazionale e il resto nella pagina dei bandi. Il collegamento può stare anche accanto a
  contenuti propri della voce. R4 vieta le catene (S3), non due rimandi affiancati.
- **S2. Cosa si dichiara.** L'indirizzo della pagina, un'etichetta che dice cosa si trova
  ("Atti delle procedure di affidamento, nella pagina Bandi di gara"), la data da cui il
  collegamento vale. Oppure, al posto dell'indirizzo, un'altra voce della sezione scelta da
  un elenco: il caso di "Opere pubbliche" verso "Bandi di gara e contratti".
- **S3. Cosa si rifiuta al salvataggio** (R3, R4, R6):
  - un indirizzo fuori dal sito dell'ente: per le banche dati nazionali c'è il rinvio, per
    il resto la norma parla di "sezione del sito". Il sito dell'ente è il dominio
    dell'indirizzo del sito, con o senza `www.`, più gli altri domini che l'ente dichiara
    come suoi nella stessa schermata (al più cinque, nessuno predefinito, ogni cambio nel
    registro);
  - la pagina iniziale, del sito o di un dominio dichiarato: sul sito anche con una query
    qualunque e con l'indirizzo della pagina scelta come iniziale; la pagina della
    sezione, la pagina della voce stessa;
  - l'indirizzo di una pagina della sezione (riconosciuta dal codice breve, anche se non è
    quella scelta) scritto a mano: il plugin lo riconosce e chiede
    di scegliere la voce dall'elenco, così passa dai controlli che seguono;
  - una pagina di questo WordPress che non è pubblicata (bozza, privata, protetta da
    password, nel cestino). Una pagina pubblicata ma senza testo si accetta con un avviso:
    il contenuto può arrivare dal tema o da un blocco;
  - come voce di arrivo, una voce che non ha niente di suo (vuota, o con soli rimandi:
    niente catene), o che è dichiarata non applicabile o sospesa. "Avere qualcosa di suo"
    vuol dire avere contenuti, dati su modulo o un dato mostrato dal plugin nella voce
    (responsabile, accesso civico con il registro, accessibilità). Il PIAO non conta:
    sulle voci dei piani che assorbe è un rimando alla voce del PIAO, e sulla sua voce è
    una frase che c'è anche se il piano non è pubblicato; se il piano è pubblicato
    contano i suoi contenuti. Una voce di arrivo con contenuti propri e anche un
    collegamento non è una catena. Se una lettura della voce di arrivo fallisce, il
    salvataggio si ferma con l'errore: non si tratta come vuota;
  - un collegamento su una voce di partenza dichiarata non applicabile o sospesa: lì la
    pagina dice già perché il dato manca, il collegamento direbbe il contrario.
- **S4. Verifica periodica** (R2, R6): ogni collegamento a un indirizzo si affida al
  verificatore del componente comune, come i rinvii; la schermata mostra l'esito con la
  data e in testa le voci da guardare. Un collegamento a un'altra voce non si affida al
  verificatore. A ogni lettura il plugin ricontrolla le stesse condizioni di S3, perché
  possono cambiare dopo il salvataggio: la voce di arrivo, o la pagina di questo
  WordPress, può diventare collegata altrove senza niente di suo, non applicabile,
  sospesa, non pubblicata. In quel caso il visitatore non vede il collegamento (non lo si
  manda verso una pagina vuota o un altro rimando) e la schermata mette la voce in testa
  con il motivo. Se invece la lettura fallisce per un guasto, il visitatore vede lo
  stesso avviso di dati momentaneamente non disponibili che la pagina della sezione già
  mostra quando non riesce a leggere i contenuti, così la voce non sembra vuota per colpa
  del guasto; la schermata dice che non si è potuto controllare. Se la voce di partenza diventa non applicabile o
  sospesa, il collegamento resta salvato ma non si mostra.
  Limite dichiarato: il verificatore del componente comune segue fino a cinque rinvii
  HTTP e guarda solo il codice finale. Una pagina tolta che rimanda alla pagina iniziale
  risulterebbe raggiungibile. Per le pagine di questo WordPress il controllo in lettura
  sopra copre il caso; per gli altri indirizzi del sito (archivi, pagine fuori da
  WordPress) è un limite del verificatore, da portare eventualmente al componente comune.
- **S5. Sulla pagina pubblica.** Sotto la voce: "I dati di questa voce sono pubblicati in
  un'altra parte del sito:" con il collegamento e l'etichetta, e "dal" con la data. Se la
  voce ha anche contenuti propri o un rinvio a una banca dati, la frase diventa "Altri
  dati di questa voce sono pubblicati in un'altra parte del sito:". La data conta il cambio
  del collegamento finché il collegamento si vede, nella voce e, come per i contenuti
  (T-72), in ogni voce sopra e nella pagina della sezione; se un collegamento sotto non si
  è potuto controllare la data non si sa e la voce mostra l'avviso dei contenuti non
  disponibili (T-74); tolto o non più valido non conta più,
  come per un contenuto tolto (T-72): la traccia del cambio sta nel registro. La
  data di ultimo aggiornamento della voce (R5) tiene conto anche dell'ultimo cambio del
  collegamento.
- **S6. La mappa dei link.** Nella mappa dei link (at_map) l'indirizzo della voce resta
  quello della sua pagina nella sezione, che mostra il collegamento: la Guida lega ogni
  indirizzo a un nodo dell'albero. Il collegamento non cambia lo stato della voce
  (TRASP-27): il plugin oggi non segnala le voci senza contenuti, guarda solo se lo stato
  è dichiarato, e questo passo non aggiunge quella segnalazione.

### Decisioni che spettano ad Andrea

1. **S3, quali domini contano come "il sito".** La norma dice "sezione del sito". Il PNA
   2025, par. 2.5.6, ammette però che la sezione stia su un dominio diverso da quello
   istituzionale, per esempio presso un fornitore: con la sola regola "dominio di questo
   sito" un ente messo così non potrebbe collegare nemmeno le pagine del proprio sito
   istituzionale. Proposta consigliata: il dominio di questo sito più gli altri domini che
   l'ente dichiara come suoi, nessuno predefinito. L'alternativa è il solo dominio di
   questo sito, più stretta.
2. **S3, niente catene.** Un collegamento verso una voce che a sua volta rimanda altrove si
   rifiuta, per R4. L'alternativa è ammetterlo con un avviso.
3. **TRASP-01, la T maiuscola (dal passo 4a, già unito).** Rileggendo le fonti è emerso che
   il PNA 2025, la fonte dell'Autorità più recente, nella raccomandazione scrive
   «Amministrazione Trasparente» con la T maiuscola, mentre la legge la scrive minuscola. Il
   controllo unito il 24/12 avvisa su "Amministrazione Trasparente": darebbe un avviso a chi
   segue la raccomandazione dell'Autorità. Proposta: accettare le due grafie, quella della
   legge e quella del PNA, e nessun'altra; il codice breve resta con quella della legge.
   È una PR piccola a parte, prima del codice di questo passo.

### Esito delle decisioni

Andrea, 24/12/2026, sulle schede di decisione:
- decisioni 1 e 2 "come proposte": contano come il sito il dominio del sito più gli altri
  domini dichiarati dall'ente (al più cinque, nessuno predefinito), e niente catene;
- decisione 3 "tutte e due": le due grafie si accettano, nella PR #63.

## 4. Cosa resta fuori

- Collegamenti a siti che non sono dell'ente (quelli delle banche dati nazionali passano
  dal rinvio).
- Una segnalazione delle voci senza contenuti: oggi non c'è, ed è fuori da questo passo.
- Capire da solo se la pagina collegata contiene il dato giusto.
- La denominazione "Società Trasparente" che il PNA 2025 indica per le società: il
  componente oggi ha un solo nome della sezione, scritto nel file dell'albero.

## 5. Norma e fonti

- d.lgs. 33/2013, art. 9, c. 1, art. 9-bis, c. 2, e art. 6: riletti su Normattiva il
  24/12/2026.
- Delibera ANAC 1310/2016: riletta in PDF il 24/12/2026, da una copia pubblicata da un
  ente pubblico; parti sugli artt. 15-ter, 22, 37 e 38.
- Piano nazionale anticorruzione 2025, parte speciale trasparenza (delibera ANAC 19 del
  28/01/2026), parr. 2.1-2.5 (2.5.6 sulla sezione su un altro dominio): riletto in PDF dal sito
  dell'Autorità il 24/12/2026. Prima volta che entra fra le fonti della sezione: la Guida ANAC lo indica come riferimento per
  la sezione.
- Guida ANAC, pagina "Amministrazione trasparente" (aggiornata al 18/09/2026): riletta il
  24/12/2026. Sui collegamenti fra pagine non dice altro; rimanda al PNA 2025.
- Delibera ANAC 495/2024 e Allegato 4 (istruzioni operative, modificato dalla delibera
  481/2025): riletti in PDF il 24/12/2026. Non trattano i collegamenti fra pagine del sito.
- Delibera ANAC 50/2013, Allegato 2 (criteri di qualità), citato dalla 1310/2016: **non
  riletta**. La pagina del sito dell'Autorità ha risposto 403 a ogni tentativo. I criteri di
  qualità sono quelli dell'art. 6, ripresi dal PNA 2025, che è più recente.

## 6. Gap dichiarati

- La delibera 50/2013 non è stata riletta (vedi sopra).
- Il verificatore del componente comune segue i rinvii HTTP e guarda solo il codice
  finale (limite dichiarato in S4).
- "Avere qualcosa di suo" conta i contenuti collocati nella voce stessa, non quelli delle
  voci sotto di lei.

## 7. Com'è andata

- **Dove sta.** Classe `Collegamenti`: forma (`controlla`), verifica dell'arrivo
  (`verifica`), "qualcosa di suo" (`propri`), stato in lettura e riquadro pubblico.
  Classe `SchermataCollegamenti`: salvataggi del collegamento e dei domini, con permesso,
  nonce, blocco, registro e rilettura, e la parte della schermata "Rinvii".
  `VerificaRinvii::esito_per()` serve a tutti e due i rimandi.
- **Chiave del verificatore.** `c-` più l'impronta della voce: non si confonde con quella
  del rinvio della stessa voce.
- **Pagine di questo WordPress.** Riconosciute con `url_to_postid()` al salvataggio, da chi
  può vederle, e se ne conserva il numero accanto all'indirizzo: per un visitatore una
  pagina non pubblica non si riconosce dall'indirizzo e sembrerebbe valida. A ogni
  lettura si guarda quel numero con una lettura che distingue la pagina cancellata (non
  vale) dalla lettura fallita (guasto): stato, password e, per i tipi che il componente
  comune governa, la scadenza. Un indirizzo che WordPress non riconosce passa solo dal
  verificatore.
- **Guasti.** Stati delle voci, dati del responsabile, dell'accesso civico, del registro e
  dell'accessibilità si leggono con le letture che distinguono il guasto: una lettura
  fallita non fa sparire il collegamento, mostra l'avviso.
- **Riallineamento.** All'apertura della schermata passano tutte le voci dell'albero, non
  solo quelle con un collegamento: una rimozione non arrivata al verificatore si ritenta.
- **Domini.** Gli a capo della partenza si normalizzano prima del confronto: il browser
  li manda come CRLF.
- **Data della voce.** `Collegamenti::aggiornato_in()` legge una volta i collegamenti e i
  domini, verifica solo le voci del sottoalbero che hanno un collegamento e rende il
  cambio più recente fra quelli che si vedono, o l'errore se uno non si è potuto
  controllare; il riquadro dei contenuti lo conta nella data di ultimo aggiornamento.
- **Pagina rifatta.** Con i campi uguali ma la pagina riconosciuta diversa (cancellata e
  rifatta allo stesso indirizzo, o un indirizzo che solo ora è una pagina di WordPress) il
  salvataggio porta il numero nuovo, con la traccia della pagina prima e dopo.
- **Prove**: righe T-236..T-241. La T-96 ora guarda la sola parte dei rinvii della
  schermata, che sopra ha un titolo nuovo.
