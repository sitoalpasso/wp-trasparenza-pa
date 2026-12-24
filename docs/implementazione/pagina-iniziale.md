# Denominazione della sezione e collegamento dalla pagina iniziale

Scheda dei requisiti, 23 dicembre 2026, scritta prima delle prove e del codice. Primo
passo del punto 4 del [piano](piano-requisiti-aperti.md): TRASP-01. Righe nuove da T-229.

## 1. Il problema, in parole semplici

La legge vuole che nella pagina iniziale del sito ci sia una sezione che si chiama
esattamente "Amministrazione trasparente". In pratica chi apre il sito deve trovare un
collegamento con quel nome, e il collegamento deve portare alla sezione.

Il plugin costruisce la sezione, ma non costruisce la pagina iniziale, il menu o il piè
di pagina: li fa il tema, o chi gestisce il sito. Oggi quindi può succedere, senza che
nessuno se ne accorga, che:

- la pagina della sezione si chiami in un altro modo, per esempio "Trasparenza";
- nella pagina iniziale non ci sia nessun collegamento alla sezione, oppure ce ne sia
  uno con un nome diverso, oppure uno che porta a una pagina vecchia;
- chi deve rimediare non sappia come mettere il collegamento senza toccare il tema.

Il plugin non può mettere a posto il tema da solo. Può controllare, dire cosa manca e
dare un modo pronto per rimediare.

## 2. Requisiti e vincoli

### Requisiti

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Nella pagina iniziale del sito istituzionale si colloca una sezione denominata «Amministrazione trasparente», che contiene i dati, le informazioni e i documenti pubblicati | d.lgs. 33/2013, art. 9, c. 1, primo periodo | riletto su Normattiva il 23/12/2026 | obbligo |
| R2 | La denominazione è quella e non un'altra: la norma la scrive fra virgolette | stessa fonte | riletta il 23/12/2026 | obbligo |
| R3 | La sezione può essere una parte del sito o stare su un sottodominio; dev'essere raggiungibile dalla pagina iniziale, "in particolare dal piè di pagina" | Designers Italia, "Design dei siti web dei Comuni italiani", versione corrente, par. 2.3 e par. sul piè di pagina | riletto in PDF il 23/12/2026 | consiglio: è il modello dei siti dei Comuni, non una norma per tutti i soggetti dell'art. 2-bis |
| R4 | Il piè di pagina contiene i "riferimenti all'amministrazione trasparente" fra i collegamenti previsti dalla normativa | stesso documento, parte sul piè di pagina | riletto in PDF il 23/12/2026 | consiglio, come R3 |

### Vincoli

- **Il plugin non governa il tema.** Menu, pagina iniziale e piè di pagina sono del tema
  o di chi gestisce il sito: il plugin può solo controllarli e avvisare. Nessuna
  modifica automatica al tema o ai menu.
- **Il controllo è un indizio.** Il sito chiede a se stesso la pagina iniziale, come nel
  controllo dell'accesso (TRASP-24). Una pagina iniziale costruita dal browser con uno
  script, o servita diversamente all'esterno, può sfuggire: va detto.
- **La conformità non dipende dal controllo.** Se il controllo non gira, non cambia
  niente sul sito (regola del repository sui compiti pianificati).
- **Nessuna costante d'ente.** L'indirizzo da cercare è quello della pagina della
  sezione scelta dall'ente ("Vecchi indirizzi", la stessa della mappa dei link); la
  denominazione è quella della norma, non configurabile.
- **Sicurezza.** La richiesta va solo all'indirizzo della pagina iniziale del sito, con
  tempo massimo, senza seguire rinvii, con un limite alla quantità letta. Pulsante con
  permesso della sezione e nonce. Il testo letto dalla pagina non si stampa mai in
  bacheca senza escaping.
- **Il piè di pagina sta in fondo.** Il controllo dell'accesso legge al massimo 64 KB
  per risposta: una pagina iniziale più lunga, con il collegamento nel piè di pagina,
  darebbe un falso "manca". Serve un limite suo, più largo (proposta: 1 MB), e una lettura troncata senza
  il collegamento non può dire "manca", né "collegamento con un altro testo": quello
  giusto può stare dopo il taglio.
- **Un guasto non è un'assenza.** Solo una pagina iniziale letta per intero con risposta
  200 può dire "manca". Rinvio, accesso negato (401, 403), errore del server (5xx),
  tempo scaduto o lettura troncata danno "non verificabile", con il motivo.

## 3. Le scelte

- **S1. Due controlli** (R1, R2).
  - La denominazione: il titolo della pagina della sezione è esattamente
    "Amministrazione trasparente", senza spazi in più. Si fa a ogni pagina della
    bacheca, perché è una lettura sola.
  - Il collegamento: nella pagina iniziale c'è almeno un collegamento alla pagina della
    sezione con il testo "Amministrazione trasparente". Con più collegamenti alla
    sezione ne basta uno giusto.
- **S1-bis. La pagina della sezione.** La pagina scelta in "Vecchi indirizzi" può avere
  il titolo giusto ed essere in bozza, privata, con password o nel cestino: in quel caso
  l'avviso lo dice, e il collegamento non si controlla. Se la pagina della sezione è essa
  stessa la pagina iniziale del sito, il collegamento non serve: l'esito lo dice e resta
  solo il controllo della denominazione.
- **S1-ter. Come si legge la pagina iniziale.**
  - Con un lettore dell'HTML (DOMDocument), non con una ricerca nel testo: commenti,
    script e stili non contano.
  - Gli indirizzi relativi si risolvono rispetto alla pagina iniziale (e al suo `<base>`,
    se c'è).
  - Si confrontano con l'indirizzo della pagina della sezione così: schema (`http` o
    `https`) e maiuscole del dominio non contano; `www.` davanti al dominio conta come lo
    stesso dominio; la barra finale del percorso non conta; l'ancora (`#...`) non conta;
    i parametri in più non contano, ma se l'indirizzo della sezione è fatto di parametri
    (`?page_id=N`, senza permalink) quei parametri devono esserci uguali.
  - Il testo del collegamento si confronta dopo aver tolto i marcatori e ridotto gli
    spazi; vale anche il testo alternativo di un'immagine dentro il collegamento o
    l'etichetta per i lettori di schermo (`aria-label`).
- **S2. Quando si controlla il collegamento.** Con lo stesso compito giornaliero e lo
  stesso pulsante del controllo dell'accesso, nella schermata "Mappa dei link", ma come
  controllo a sé:
  - non dipende dalla mappa dei link, e gira anche se quella non si costruisce o se il
    controllo dell'accesso finisce il tempo;
  - ha un esito suo, salvato con la data, separato da quello dell'accesso;
  - l'esito conserva la pagina della sezione, il suo indirizzo e l'indirizzo della
    pagina iniziale controllati: se uno dei tre cambia, l'esito salvato non vale più e
    la bacheca dice "da ricontrollare", non l'esito vecchio.
- **S3. Avvisi in bacheca**, solo a chi amministra la sezione, mai sul sito:
  - la pagina della sezione non è scelta, oppure ha un altro titolo, con il titolo
    trovato;
  - nella pagina iniziale manca il collegamento, oppure c'è un collegamento alla sezione
    con un altro testo, con il testo trovato;
  - il controllo non è riuscito, con il motivo.
  Ogni avviso dice anche come rimediare (S4) e ricorda che il consiglio per i Comuni è
  il piè di pagina (R3, R4).
- **S4. Il rimedio pronto: un codice breve** `[amministrazione_trasparente_collegamento]`.
  Stampa un collegamento alla pagina della sezione con il testo fisso "Amministrazione
  trasparente". Si mette con il blocco "Codice breve" nel piè di pagina o nella pagina
  iniziale, in qualsiasi tema, a blocchi o classico. Senza una pagina della sezione
  scelta e pubblicata (non in bozza, non privata, senza password) non stampa niente,
  così non mostra mai un collegamento che non si apre.
- **S5. Il controllo non guarda la posizione.** Basta che il collegamento sia nella
  pagina iniziale, dovunque: la norma dice "nella home page", e il piè di pagina è un
  consiglio (R3).

### Decisioni che spettano ad Andrea

1. **S1, maiuscole.** Il controllo della denominazione conta le maiuscole: "Amministrazione
   Trasparente", con la T maiuscola, dà l'avviso. La norma scrive la t minuscola, e così
   l'albero ufficiale. L'alternativa è ignorarle, che è più tollerante ma lascia passare
   una denominazione diversa da quella scritta nella norma. Da sapere: la delibera ANAC
   1310/2016 scrive «Amministrazione trasparente» in tutto il testo e nell'Allegato 1, ma
   una volta, nella parte sull'art. 41 (servizio sanitario), «Amministrazione
   Trasparente»: sembra un refuso, non un'indicazione.
2. **S4, codice breve invece di un blocco.** Il piano parlava di un "blocco". Un blocco
   vero ha bisogno di un file JavaScript per l'editor, cioè di una catena di costruzione
   che il repository oggi non ha. Il codice breve funziona in ogni tema, ma nell'editor
   si inserisce dentro un blocco "Codice breve" e non compare con l'anteprima.
3. **S2, con il compito e il pulsante del controllo dell'accesso.** Il controllo resta
   separato (esito suo, nessuna dipendenza dalla mappa), ma parte insieme: una richiesta
   in più al giorno e nessuna schermata nuova. L'alternativa è un compito e un pulsante
   suoi.

## 4. Cosa resta fuori

- Mettere il collegamento nel tema o nel menu al posto dell'ente.
- Controllare dove sta il collegamento (piè di pagina, menu, corpo della pagina).
- Una sezione su un altro sito o su un sottodominio servito da un'altra installazione:
  il plugin controlla solo la propria pagina della sezione.
- TRASP-11 (voce assolta con un collegamento a un'altra pagina dell'ente): è il passo
  4b. La base è il secondo periodo dello stesso comma; la delibera 1310/2016, nella
  parte sull'art. 37, lo applica: gli atti "possono essere pubblicati nella predetta
  sotto-sezione, anche tramite link ad altre parti del sito, in attuazione dell'art. 9".

## 5. Norma e fonti

- d.lgs. 33/2013, art. 9, c. 1: riletto su Normattiva il 23/12/2026.
- Designers Italia, "Design dei siti web dei Comuni italiani", versione corrente,
  par. 2.3 "Amministrazione trasparente" e parte sul piè di pagina: riletti in PDF il
  23/12/2026.
- Guida ANAC, pagina "Amministrazione trasparente" (guida-servizi.anticorruzione.it):
  riletta il 23/12/2026. Non dice niente sulla pagina iniziale né sulla denominazione;
  parla di qualità dei dati, mappa dei link e schemi.
- Quaderno ANCI sull'attuazione della delibera ANAC 495/2024 (maggio 2025): riletto in
  PDF il 23/12/2026. Non dice niente sulla pagina iniziale né sulla denominazione.
- Delibera ANAC 1310/2016 (Prime linee guida sugli obblighi dopo il d.lgs. 97/2016):
  riletta in PDF il 23/12/2026, da una copia pubblicata da un ente pubblico (il
  portale vecchio dell'ANAC non la serve più). Non dice niente sulla pagina iniziale;
  nomina la sezione «Amministrazione trasparente» in tutto il testo e nell'Allegato 1,
  con una sola grafia diversa (vedi decisione 1).

## 6. Gap dichiarati

- Il controllo vede la pagina iniziale come la vede il sito chiedendola a se stesso: un
  collegamento aggiunto dal browser con uno script, o una pagina servita diversamente
  all'esterno, sfugge. La schermata lo dice.

## 7. Decisioni

Andrea, 23/12/2026, sulla scheda di decisione: tutte e tre le scelte come proposte
(maiuscole contate, codice breve invece di un blocco, stesso compito e pulsante del
controllo dell'accesso con un esito separato).

Andrea, 24/12/2026, sulla scheda di decisione: accettare anche «Amministrazione
Trasparente», con la T maiuscola. Rileggendo le fonti per il passo successivo è emerso che
il Piano nazionale anticorruzione 2025, parte speciale trasparenza (delibera ANAC 19 del
28/01/2026), par. 2.5.3, scrive il nome così nella sua raccomandazione; è la fonte ANAC
più recente, e fra fonti ANAC vale la più recente. Il PNA critica le abbreviazioni e i
nomi diversi, non le maiuscole. Quindi il titolo della pagina e il testo del collegamento
dalla pagina iniziale si accettano nelle due grafie, la legge e il PNA, e in nessun'altra.
L'albero ufficiale e il collegamento pronto restano con la grafia della legge. La
decisione 1 sopra resta per tutte le altre varianti. Prove: T-229 e T-231 aggiornate.

## 8. Com'è andata

- **Dove sta.** Classe `PaginaIniziale`: stato della pagina della sezione, controllo del
  collegamento, esito nell'opzione `trasparenza_pa_esito_pagina_iniziale`, avvisi, parte
  della schermata "Mappa dei link" e codice breve `[amministrazione_trasparente_collegamento]`.
  `ControlloAccesso` la chiama prima del proprio controllo, nel compito giornaliero e nel
  pulsante: la richiesta della pagina iniziale sta nel margine di tempo che il controllo
  dell'accesso tiene da parte, e non dipende dalla mappa.
- **Lettura.** DOMDocument con `LIBXML_NONET`; indirizzi relativi e `<base>` risolti con
  `WP_Http::make_absolute_url`. Limite di lettura 1 MB; una pagina lunga quanto il limite
  si considera tagliata. Una risposta 200 senza contenuto, o un server senza il lettore
  dell'HTML di PHP (estensione dom), dà "non verificabile" con il motivo, mai "manca".
- **Il nome.** Una sola fonte: `Alberatura::NOME_SEZIONE`, lo stesso nome che la radice
  dell'albero deve avere perché l'albero si carichi. Titolo, collegamenti, codice breve e
  avvisi lo leggono da lì.
- **Schema degli indirizzi.** La pagina iniziale chiesta e gli indirizzi conservati
  nell'esito prendono lo schema dall'indirizzo del sito (opzione `home`), non dalla
  richiesta: il compito pianificato e una bacheca in HTTPS con il sito in http vedono gli
  stessi indirizzi, e l'esito non resta "da ricontrollare" per sempre.
- **Una precisazione rispetto a S3.** Con la pagina della sezione non ancora scelta la
  bacheca non dà l'avviso, come già il controllo dell'accesso: prima della scelta la
  sezione non esce, e l'avviso comparirebbe a ogni installazione appena attivata. Lo dice
  la parte della schermata "Mappa dei link", insieme alla schermata della mappa. Una
  pagina scelta e poi eliminata del tutto invece dà l'avviso: lì la sezione è sparita
  dal sito. Prima di dire "eliminata" la scelta e la pagina si leggono dalla banca dati
  in modo da sapere se la lettura è riuscita: una lettura fallita ha il suo avviso, e il
  controllo dà "non verificabile" senza chiedere niente in rete, invece di scrivere
  "senza sezione" sopra un esito buono.
- **Pulizia.** Nel file principale tre agganci dell'Accessibilità erano chiamati due volte;
  WordPress non li ripeteva, ma la riga doppia è tolta.
- **Prove**: righe T-229..T-235. La T-211 ora conta a parte la richiesta della pagina
  iniziale, che il pulsante fa prima degli indirizzi della mappa.
- **Prove di rottura**: 28 rotture del codice nuovo e degli agganci, tutte prese; tre dopo
  aver rinforzato le prove (altro schema, ogni riferimento dell'esito da solo, codice breve
  con la pagina non aperta).
