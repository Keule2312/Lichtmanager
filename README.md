# Lichtmanager – Lichtsteuerung für IP-Symcon

Systemübergreifende Lichtsteuerung (Philips Hue, Govee, IPS-Aktoren) mit Szenen, Automatik, Schaltern/Meldern und eigener Oberfläche.

## Stand

**Version 0.9 (Beta) – die Instanz ist die Lichtsteuerung.** Alles liegt in der Instanz „Lichtsteuerung“: Szenen, Räume, Einstellungen und
Zustand als interne Ablage (nicht als Variablen), darunter die Hue-Lampen und die Hue-Schalter/-Melder. Die Bibliothek enthält:

- **Lichtsteuerung** (Kern-Instanz, Befehle `LS_…`): WebHook `/hook/lichtsteuerung` (Oberfläche und API), Variable „Licht“ (die ganze
  Oberfläche als Kachel), Minuten-Takt der Automatik, Anwesenheit, Tasten und Melder, Eventstream der Hue-Bridge (SSE Client bei den
  I/O-Instanzen), Abgleich der Hue-Lampen alle 5 Minuten (neue Lampen und Schalter kommen von selbst dazu).
- **Hue Gerät**: jede Lampe, jeder Schalter (auch Drehschalter) und jeder Melder/Kontaktsensor der Bridge als Instanz – Variablen nur für das,
  was das Gerät kann (Lampe: Status, Helligkeit, Weißton, Farbe, Modus, Effekt; Schalter/Melder: Tasten, Drehung, Bewegung, „Melder aktiv“
  schaltbar, Helligkeit, Temperatur, Offen, Sabotage, Batterie, Verbindung), gut für eigene Ereignisse. Die Seite zeigt die Angaben der Bridge
  (Modell, Hersteller, Firmware, Verbindung, Kennungen). Angelegt von der Lichtsteuerung – nicht von Hand.
- **Lichtsteuerung Raum**: eine Instanz je Raum für die Kachel-Visualisierung – eigene Kachel (je größer, desto mehr: An/Aus, Helligkeit,
  Szenen, Lampen; im Vollbild alle Lampen mit Farben) und Variablen Licht, Helligkeit, Szene, Besuch.

### Neu einrichten

1. Instanz hinzufügen → Hersteller „Lichtmanager“ → „Lichtsteuerung“. Den Vorschlag für eine übergeordnete Instanz (SSE Client) überspringen –
   den Eventstream legst du nach dem Koppeln mit einem Knopf an (Schritt 3).
2. Die Instanz läuft sofort. Ihre Seite zeigt die Adresse der Oberfläche (`/hook/lichtsteuerung/?t=…`). Die Variable „Licht“ unter der
   Instanz zeigt dieselbe Oberfläche in der Kachel-Visualisierung.
3. Oberfläche öffnen → **Verwaltung › Hue-Bridge › Verbindung**: Bridge suchen, „Eigene Kopplung einrichten“, Knopf auf der Bridge drücken.
   Danach dort **„Eventstream anlegen“** drücken (Instanz „Hue-Eventstream (Lichtsteuerung)“ bei den I/O-Instanzen – Tastendrücke, Bewegung und
   Änderungen kommen dann sofort an). Die Hue-Lampen und Schalter/Melder legt die Lichtsteuerung selbst an (spätestens beim nächsten Abgleich
   nach 5 Min.; sofort mit „Von der Bridge lesen“).
4. **Verwaltung › Räume**: Bereiche (z. B. Etagen) und Räume anlegen, unter „Neue Lampen“ die Lampen den Räumen zuordnen – auch Govee- und
   andere Lampen aus IP-Symcon.
5. Für die Kachel-Visualisierung je Raum eine Instanz „Lichtsteuerung Raum“ anlegen und den Raum wählen.

### Hinweis zu älteren Ständen

Ab 0.9 gibt es keine Übergänge mehr von der früheren Skript-Lösung oder von Ständen vor 0.8. Instanzen anderer Hue-Module (z. B. „Philips
HUE V2“) nutzt die Lichtsteuerung nicht – sie spricht über ihre eigene Kopplung direkt mit der Bridge.

### Befehle für eigene Skripte

`LS_Szene($id, $raum, 'Hell')`, `LS_RaumAus($id, $raum)`, `LS_Hausszene($id, 'Ambiente')`, `LS_AllesAus($id)`, `LS_GuteNacht($id)`,
`LS_Automatik($id, true)` – `$id` ist die Instanz „Lichtsteuerung“, `$raum` die Nummer des Raums (steht in der Instanz „Lichtsteuerung Raum“).

## Voraussetzungen

IP-Symcon ab Version 8.1. Für Hue: eine Hue-Bridge (CLIP v2) im eigenen Netz.

## Quelle

https://github.com/Keule2312/Lichtmanager
