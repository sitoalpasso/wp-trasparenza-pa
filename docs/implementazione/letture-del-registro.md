# Pulizia dei controlli superati sulle letture del registro

Scheda dei requisiti, 28 dicembre 2026, scritta prima del codice; scelte approvate lo
stesso giorno.

## 1. Il problema, in parole semplici

Il plugin tiene un registro di chi ha fatto cosa, letto attraverso il componente comune. Un
tempo, se la lettura si guastava, il componente comune rispondeva "nessuna riga", come se il
registro fosse vuoto. Il plugin allora controllava anche, per conto suo, l'ultimo errore
della banca dati. Dalla versione 1.19.0 dell'interfaccia il componente comune dice da solo
che la lettura è fallita, e il plugin chiede già la 1.20.0. Il doppio controllo non serve
più, e un commento nel codice descrive ancora il comportamento vecchio.

Per chi usa il sito non cambia niente.

## 2. Requisiti e vincoli

| # | Requisito | Fonte | Come è stata letta |
|---|---|---|---|
| R1 | Un guasto del registro non passa mai per "registro vuoto": la segnalazione risulta illeggibile e il dato non disponibile | TRASP-28; righe T-185 e T-188 | requisito del repository |
| R2 | Le letture del registro restituiscono un errore quando falliscono | codice del componente comune, revisione 9fdef3b, interfaccia 1.20.0 | riletto il 28/12/2026 |

Nessuna norma nuova: è manutenzione del codice.

**Vincolo.** Si tolgono solo i controlli che seguono una lettura del registro. Dove il plugin
interroga la banca dati da sé, guardare l'ultimo errore è l'unico modo di accorgersi del
guasto, e il controllo resta.

## 3. Le scelte

- Si toglie il controllo in più in quattro punti: due in `src/class-segnalazione-responsabile.php`
  (l'ultima segnalazione e il suo invio) e due in `src/class-dati-pubblici.php` (data di
  aggiornamento e prima pubblicazione), con i commenti che lo giustificavano.
- Tutti gli altri controlli sull'ultimo errore, riletti uno per uno, seguono
  un'interrogazione del plugin e restano.

## 4. Come si prova

Nessuna riga nuova. T-185, T-188 e le altre prove di guasto del registro restano verdi. Rottura voluta: tolto in ciascuno dei quattro punti anche il controllo dell'errore
del componente comune, almeno una prova deve diventare rossa. Per due punti non succedeva (l'invio della
segnalazione e la prima pubblicazione): a T-185 e T-188 si è aggiunto il guasto di quella
sola lettura, e ora i quattro punti sono coperti.
