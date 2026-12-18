# Stati del dato su modulo

Scheda dei requisiti, 14 dicembre 2026, scritta prima delle prove e del codice. Secondo
passo del punto 1 del [piano](piano-requisiti-aperti.md): TRASP-28 (stati) e TRASP-19
(passaggi nel registro). Righe di collaudo da T-177. I ruoli che servono sono arrivati
con la [scheda dei ruoli](ruoli-redazione.md).

## In parole semplici

Oggi una voce compilata sul modulo dell'Autorità (artt. 4-bis, 13, 31) si salva e si
controlla contro lo schema, ma resta sempre in bozza. Con questo passo ogni voce ha uno
**stato del dato**, che dice se il dato può uscire:

| Stato | Significa | Chi lo mette |
|---|---|---|
| Bozza | dato in preparazione, o cambiato dopo l'ultima validazione | da solo, a ogni modifica del dato |
| Validato | il responsabile della validazione lo ha controllato e va bene | chi ha il permesso di validare |
| Pubblicabile provvisoriamente | difformità lievi: può uscire, ma va sostituito appena ci sono dati conformi | chi ha il permesso di validare, con il motivo |
| Non pubblicabile | difformità macroscopiche: non esce | chi ha il permesso di validare, con il motivo |

Questo passo **non apre ancora la pubblicazione** (resta chiusa dalla riga T-40) e **non
manda ancora la segnalazione** al responsabile della trasparenza: sono le PR 1d e 1c. Qui
si costruiscono lo stato, chi lo cambia e la traccia di ogni passaggio.

## I requisiti

1. **Quattro stati, nessun altro.** Bozza, validato, pubblicabile provvisoriamente, non
   pubblicabile. Ogni voce ha uno stato; una voce mai validata è in bozza.
2. **Lo stato vale solo per il dato e lo schema da cui è nato.** Come l'esito del
   controllo sullo schema, lo stato porta l'impronta del dato, e in più la versione dello
   schema con cui è stato controllato. Se il dato cambia dopo la validazione, o se la
   voce passa a un'altra versione dello schema (TRASP-26), lo stato letto torna bozza da
   solo: nessuna funzione deve ricordarsi di riportarlo indietro, ed è una proprietà del
   dato letto, non un evento. È la lettura prudente: una validazione fatta su uno schema
   vale per quello schema. Una versione nuova pubblicata dall'Autorità non tocca le voci
   già legate alla versione di prima, che restano validate.
3. **Solo chi ha il permesso di validare** (`trasparenza_pa_validazione`) mette uno dei tre
   stati dopo la bozza. Alla nascita dei ruoli quel permesso va al responsabile della
   validazione **e all'amministratore**: in un ente piccolo valida l'amministratore finché
   nessuno ha il ruolo, e l'ente può poi toglierglielo. Chi redige vede lo stato ma non lo cambia. Nonce, controllo del
   permesso sulla voce, stato di partenza nel modulo (conflitto se un altro lo ha cambiato
   nel frattempo).
4. **Validato e pubblicabile provvisoriamente chiedono un dato conforme allo schema.** Lo
   schema è obbligatorio per questi tre obblighi (TRASP-05): un dato che non lo rispetta
   non può uscire nemmeno in via provvisoria. Le "difformità lievi" del provvisorio sono
   quelle di qualità che lo schema non vede (completezza, aggiornamento, chiarezza), e chi
   valida le scrive nel motivo. Un dato non conforme si può solo dichiarare non
   pubblicabile, o lasciare in bozza.
5. **Passaggi ammessi: da qualunque stato a qualunque altro**, con le condizioni del 4 e
   del 6. Chi valida può anche riportare a mano un dato in bozza, per esempio per farlo
   correggere. Da non pubblicabile si può passare direttamente a validato, se nel frattempo
   il dato è stato sistemato: in quel caso il dato è cambiato, quindi lo stato era già
   tornato bozza da solo, e la validazione è una decisione nuova sul dato nuovo.
6. **Il motivo è obbligatorio** per pubblicabile provvisoriamente e non pubblicabile:
   testo semplice, senza marcatori, con una lunghezza massima. È quello che la PR 1c
   manderà al responsabile della trasparenza.
7. **Ogni passaggio è nel registro del componente comune** (TRASP-19): voce, stato di
   partenza, stato di arrivo, motivo, chi e quando. Anche il ritorno in bozza per un dato
   cambiato, scritto al salvataggio che lo cambia.
8. **Una lettura fallita non vale come bozza.** Se lo stato non si riesce a leggere, la
   schermata lo dice e non offre i passaggi; nessuna decisione parte da una lettura
   fallita.
9. **Lo stato si vede** nel riquadro della voce e nell'elenco delle voci, con il motivo
   quando c'è.

## Due scelte, confermate il 14/12/2026

- **Chi scrive può validare il proprio dato?** Le istruzioni operative indicano come
  responsabile della validazione, per esempio, il dirigente dell'ufficio che elabora i
  dati: non chiedono una persona diversa da chi compila. Proposta: **sì**, perché in un ente
  piccolo spesso sono la stessa persona; il registro dice chi ha compilato e chi ha
  validato, così il responsabile della trasparenza lo vede.
- **Il provvisorio con dato non conforme allo schema.** Proposta: **no** (requisito 4). È la
  lettura più prudente: per questi tre obblighi lo schema è obbligatorio dal 22 gennaio
  2026.

## Fuori da questo passo

- Aprire la pubblicazione delle voci validate o provvisorie: PR 1d.
- La segnalazione al responsabile della trasparenza nei due stati di difformità: PR 1c.
- Gli stati per i contenuti liberi (testi e documenti nelle voci senza modulo): non
  previsti. Le istruzioni operative parlano dei dati degli schemi; i contenuti liberi si
  pubblicano come oggi (decisione del 28 ottobre).

## Norme e fonti

| Requisito | Fonte | Come è stata letta |
|---|---|---|
| Quattro stati, motivo, segnalazione al responsabile della trasparenza | delibera ANAC 495/2024, Allegato 4 "Istruzioni operative": "Qualora i dati da pubblicare risultino in tutto o in parte non conformi e/o non rispettosi dei requisiti di qualità, il responsabile della validazione segnala al RPCT che il dato: a) è pubblicabile provvisoriamente, in quanto le difformità rilevate sono lievi e sarà sostituito non appena disponibili dati conformi; b) non è pubblicabile, in quanto le difformità sono macroscopiche" | letta il 14/12/2026 nella riproduzione del Quaderno ANCI sulla trasparenza dei comuni (maggio 2025); l'Allegato sul sito dell'Autorità non è stato riaperto |
| Responsabile della validazione, per esempio il dirigente dell'ufficio | come sopra | come sopra |
| Schema obbligatorio per artt. 4-bis, 13, 31 | d.lgs. 33/2013 art. 48; delibere ANAC 495/2024 e 481/2025 | schemi riletti dalla Guida ANAC (PR #6); articolo a memoria |
| Obbligo degli schemi dal 22 gennaio 2026 | delibera ANAC 481 del 3 dicembre 2025, pubblicata nella Gazzetta Ufficiale, Serie Generale n. 300 del 29 dicembre 2025 | a memoria: la data è quella già scritta in `docs/requisiti.md`, non riletta sul testo della delibera |
| Traccia di pubblicazioni e modifiche | d.lgs. 33/2013 art. 6 (qualità delle informazioni) | a memoria |

## Com'è andata

Costruito come scritto sopra, prove prima del codice, nella classe `StatoDato` e nel
salvataggio di `SchedaVoce`. Le due scelte sono state confermate come proposte. Tre
dettagli decisi scrivendo il codice:

- Lo stato si conserva come testo JSON con stato, motivo, impronta del dato e versione
  dello schema. La partenza che il riquadro porta nel modulo è una firma di stato, motivo,
  impronta e versione: una schermata aperta prima di un altro dato o di un altro motivo
  è un conflitto, anche se lo stato è rimasto lo stesso.
- Il salvataggio dal modulo ora prende il blocco della sezione per il tempo del controllo
  dello stato e della scrittura del dato, così un passaggio di stato e un dato nuovo non
  si intrecciano senza traccia. Con il blocco occupato il dato non si salva e c'è
  l'avviso, come per le altre schermate.
- Il riquadro manda anche lo stato e il motivo mostrati all'apertura. Se chi salva li
  lascia com'erano non ha chiesto un passaggio, e l'esito è "invariato" senza avvisi: così
  chi valida può correggere il dato (che torna bozza da solo) senza vedere un falso
  conflitto. Il conflitto resta per chi sceglie davvero un altro stato da una schermata
  superata. Punto sollevato in revisione.
- Il motivo si ripulisce come testo semplice: i marcatori si tolgono, gli a capo restano.
  Il massimo è di 500 caratteri.

Le rotture volute, ciascuna da sola, con `StatoDatoTest`, tutte rosse:

| Rottura | Prova rossa |
|---|---|
| Lettura fallita dello stato, del dato o della versione presa per vuota | T-177 |
| Stato conservato sconosciuto accettato | T-177 |
| Stato non legato all'impronta del dato | T-177 |
| Stato non legato alla versione dello schema | T-177 |
| Passaggio senza il permesso di validare | T-178 |
| Passaggio su un contenuto di un altro tipo | T-178 |
| Stato scelto non controllato | T-178 |
| Motivo non chiesto per provvisorio e non pubblicabile | T-178 |
| Lunghezza del motivo contata in byte e non in caratteri | T-178 |
| Blocco ignorato | T-178 |
| Partenza non controllata | T-178 |
| Partenza fatta del solo stato, senza dato e motivo | T-178 |
| Provvisorio senza dato conforme | T-178 |
| Registro che rifiuta ignorato | T-178 |
| Scrittura non riletta | T-178 |
| Esito difforme preso per conforme | T-178 |
| Esito di un altro dato preso per quello attuale | T-178 |
| Lettura fallita dell'esito presa per difforme | T-178 |
| Lettura fallita dello stato presa per un esito qualunque | T-178 |
| Motivo non ripulito | T-178 |
| Riquadro con i passaggi anche per chi non valida, e anche con la lettura fallita | T-180 |
| Stato registrato due volte preso per il primo | T-177 |
| Esito del salvataggio non conservato per la schermata | T-181 |
| Stato illeggibile al salvataggio ignorato | T-179 |
| Ritorno in bozza registrato anche per lo stesso dato | T-179 |
| Ritorno in bozza mai registrato | T-179 |
| Dato scritto anche con il registro che rifiuta | T-179 |
| Salvataggio del dato senza il blocco | T-179 |
| Stato mostrato non confrontato: falso conflitto alla correzione di chi valida | T-181 |
| Confronto con il solo stato mostrato, senza il motivo | T-178 |

Restano fuori, come detto sopra: la segnalazione al responsabile della trasparenza (1c) e
l'apertura della pubblicazione (1d). Fino alla 1d la pubblicazione delle voci resta chiusa
(T-40), qualunque sia lo stato del dato.
