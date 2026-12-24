# Piano per chiudere i requisiti aperti

Scheda di pianificazione, 14 dicembre 2026. Copre tutti i requisiti che in
`docs/requisiti.md` sono ancora **da fare** o **in corso**, nell'ordine in cui conviene
farli. Nessun codice in questa scheda: ogni punto diventa una o più PR, ciascuna con le
sue righe di collaudo scritte prima del codice (prossima riga libera: T-173).

## Il confine del plugin

Il plugin deve permettere di caricare e pubblicare correttamente i dati che la norma
chiede. Quali contenuti pubblicare, e la loro esattezza, restano dell'ente (sezione "Cosa
resta all'ente" dei requisiti). Per questo alcuni punti sotto si chiudono con un
controllo o un avviso, non con un contenuto: il plugin non può scrivere il PIAO né
decidere il menu del tema.

## Come si legge la colonna "Fonte"

- **verificata**: testo riletto sulla fonte ufficiale (Normattiva per le leggi: nella PR #42 sono stati riletti gli artt. 7-bis, 9 e 9-bis del d.lgs. 33/2013; in questa scheda l'art. 9, c. 7 del d.l. 179/2012 e l'art. 3-quater della l. 4/2004).
- **a memoria**: citata da ciò che si sa, non ancora riletta. La prima PR del punto la
  rilegge sulla fonte e corregge la citazione se serve. Dal 14/12 la Guida ANAC
  (guida-servizi.anticorruzione.it) e il sito ANAC rispondono dall'ambiente di lavoro:
  le regole tecniche si possono rileggere lì, non più a memoria.

## 1. Stati editoriali, ruoli e avviso al responsabile

Oggi lavora solo l'amministratore, e i dati compilati sui moduli ANAC (artt. 4-bis, 13,
31) si salvano e si controllano ma non escono sul sito (riga T-40). Questo punto li fa
uscire.

| PR | Cosa | Requisiti | Fonte |
|---|---|---|---|
| 1a | Ruoli della redazione: chi scrive e chi controlla, con permessi propri e separati dall'amministrazione della sezione | TRASP-28 | istruzioni operative ANAC sugli schemi (a memoria) |
| 1b | I quattro stati del dato su modulo (bozza, validato, pubblicabile provvisoriamente, non pubblicabile) e i passaggi fra loro, ciascuno nel registro del componente comune | TRASP-28, TRASP-19 | come sopra; art. 6 d.lgs. 33/2013 (a memoria) |
| 1c | Nei due stati di difformità, segnalazione al responsabile della trasparenza: registrata, in bacheca e per posta | TRASP-28 | art. 43 d.lgs. 33/2013 (a memoria); istruzioni ANAC (a memoria) |
| 1d | Il dato validato esce sulla pagina pubblica della sua voce e nel formato del modulo; si apre la pubblicazione chiusa dalla riga T-40 | TRASP-05, TRASP-06 | art. 48 d.lgs. 33/2013 (a memoria); delibere ANAC 495/2024 e 481/2025 (schemi riletti dalla Guida ANAC, PR #6) |
| 1e | Versione dello schema come data più impronta, con le righe T-28 e T-37 aggiornate prima | TRASP-26 | delibere ANAC 495/2024 e 481/2025 (a memoria sul modo di numerare) |

Cinque PR, circa 8 giorni di lavoro più i giri di revisione. È il punto più pesante e va
per primo: senza, i tre obblighi con modulo obbligatorio non si pubblicano.

## 2. File, formati e mappa per l'Autorità

| PR | Cosa | Requisiti | Fonte |
|---|---|---|---|
| 2a | Esportazione dei dati di ogni voce con modulo in formato aperto (JSON e CSV), con le condizioni di riutilizzo scelte dall'ente fra valori validati | TRASP-07 | art. 7 d.lgs. 33/2013 e art. 7 d.lgs. 36/2006 (a memoria) |
| 2b | Nomi dei file esportati con anno, date di prima pubblicazione e di ultima modifica, codice della sottosezione e versione | TRASP-21 | regole tecniche ANAC per la pubblicazione (a memoria) |
| 2c | File `at_map` generato dall'albero con l'indirizzo di ogni voce, valido contro lo schema ufficiale ANAC tenuto come file di dati; riga ATmap nel robots solo se l'ente la accende | TRASP-22, TRASP-23 | modello `at_map` ANAC del 15/07/2025 (già usato per gli identificativi dell'albero) |
| 2d | Controllo HTTPS: avviso se il sito o un indirizzo della mappa non è servito in HTTPS o risponde con un filtro | TRASP-24 | regole tecniche ANAC (a memoria) |
| 2e | Una sola lettura dei PDF al caricamento, con due avvisi dichiarati come indizi: sembra una scansione (TRASP-20); manca la struttura che serve all'accessibilità (TRASP-15) | TRASP-20, TRASP-15 | regole tecniche ANAC (a memoria); l. 4/2004, art. 3-bis (a memoria) |

Cinque PR, circa 7 giorni. Gli indizi sui PDF oggi stanno nell'albo (ALBO-13), non nel
componente comune: vedi i rischi.

## 3. PIAO e accessibilità

| PR | Cosa | Requisiti | Fonte |
|---|---|---|---|
| 3a | Voce del PIAO: indirizzo del piano e data di adozione, mostrati nella sottosezione prevista e richiamati dove l'albero chiede il piano anticorruzione | TRASP-14 | art. 6 d.l. 80/2021 conv. l. 113/2021 (a memoria) |
| 3b | Sottosezione "Altri contenuti - Accessibilità": collegamento alla dichiarazione di accessibilità e obiettivi annuali, con avviso se mancano | TRASP-18 | d.l. 179/2012 conv. l. 221/2012, art. 9, c. 7: obiettivi di accessibilità pubblicati entro il 31 marzo di ogni anno (verificata il 14/12/2026); l. 4/2004, art. 3-quater: dichiarazione di accessibilità aggiornata periodicamente (verificata il 14/12/2026). La tabella dei requisiti citava "d.lgs. 179/2016 art. 9": corretta in questa PR |

Due PR, circa 3 giorni.

## 4. Gli ultimi "da fare" e la chiusura degli "in corso"

| PR | Cosa | Requisiti | Fonte |
|---|---|---|---|
| 4a | Controllo della denominazione esatta e del collegamento dalla pagina iniziale, con avviso in bacheca: il menu è del tema, il plugin controlla e segnala. Con l'avviso, un blocco "Amministrazione trasparente" pronto da mettere nella pagina iniziale o nel piè di pagina, così si rimedia in un passo | TRASP-01 | art. 9 d.lgs. 33/2013 (verificata) |
| 4b | Voce assolta per collegamento a una pagina dell'ente: il collegamento si registra e si verifica come i rinvii alle banche dati | TRASP-11 | art. 9 d.lgs. 33/2013 (verificata) |
| 4d | Chiusura degli "in corso": per TRASP-02, 03, 08, 09, 10 le prove ci sono e girano verdi in locale; mancano il giro CI e, dove serve, le righe che coprono ogni sottosezione. Una PR di sole prove e stati | TRASP-02, 03, 08, 09, 10 | scheda `chiusura-in-corso.md` |

Tre PR, circa 4 giorni. TRASP-05, 06, 19 e 26 si chiudono già con il punto 1; TRASP-15
entra nella PR 2e.

## Tempi complessivi

Quindici PR, circa 22 giorni di lavoro (sedici e 23 se gli indizi sui PDF passano nel componente comune). Con i giri di revisione e di Codex, da cinque a
sei settimane di calendario. Il punto 1 da solo richiede due settimane e mezza.

## Rischi

- **Istruzioni operative ANAC sugli stati editoriali**: citate a memoria. Se la
  rilettura cambia i nomi o il numero degli stati, la PR 1b si adegua prima del codice.
- **Schema ufficiale di `at_map`**: lo schema non ammette chiavi in più. Superato il
  20/12/2026: lo schema 2.0 prevede il nodo dell'art. 23-bis (scheda
  `mappa-dei-link.md`).
- **Seconda consegna**: era prevista a metà dicembre. Con questo piano la trasparenza
  arriva completa fra cinque e sei settimane, cioè fra la fine di gennaio e i primi di
  febbraio 2027. Prima di allora si può consegnare in prova quello che c'è, con i limiti
  dichiarati (i dati su modulo non escono finché non è chiuso il punto 1).
- **Indizi sui PDF**: oggi stanno solo nell'albo (ALBO-13). Per non tenerne due copie
  conviene spostarli nel componente comune con una PR sul componente prima della 2e: un
  giorno in più. Se non si spostano, la trasparenza ne tiene una copia propria e le due
  vanno aggiornate insieme.
- **Minuti di GitHub Actions**: ripartiti il 1/12. Se finiscono di nuovo, le PR
  proseguono con prove locali e la CI si recupera dopo.
