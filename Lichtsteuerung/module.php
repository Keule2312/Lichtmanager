<?php

declare(strict_types=1);

// IPSLight – Kern-Instanz „Lichtsteuerung“ v12
// v12 (Build 49): Benutzte fremde Objekte als Referenz (RegisterReference) – beim Start und alle 5 Minuten (Abgleich) abgeglichen.
// v11 (Build 44): Bereich „Bewegungsmelder aus IP-Symcon“ auf der Seite der Instanz (Variable wählen → LS_MelderHinzufuegen, gleiche Funktion wie die Oberfläche).
// v10 (Build 41): Tasten-Variable → Ausloeser_Lauf mit dem Wert aus der Nachricht (VM_UPDATE), nicht erst danach gelesen.
// v9 (Build 37): „Aktiv“ des SSE Client gehört dem Benutzer (nicht mehr in GetConfigurationForParent); Seite zeigt „deaktiviert“.
// v8 (Build 35/36): GetConfigurationForParent für den SSE Client, SSE Client nur noch auf Knopfdruck; Schalter „HueNamen“ – Instanzen „Hue Gerät“ folgen Namen aus der Hue-App nur mit Zustimmung (Store-Regel).
// v7 (Build 27): Minuten-Takt prüft auch Melder mit „Nur der Melder schaltet“ (Ausloeser_Wache).
// v6 (Bibliothek 0.9, Beta): Übergänge von früheren Ständen entfernt (Umzug Variablen → Ablage, Kategorien aus der Hauptkategorie, Notweg
//     zurück in Variablen, Skript „Hue-Aktion“, Umzug der Schalter/Melder, Hue-Lampentypen). Neu angelegt: leere Ablage, läuft sofort.
// v5 (Bibliothek 0.8): Hue-Schalter/-Melder werden beim Start einmal zu Instanzen „Hue Gerät“ (HL_geraeteUmzug). Build 23 entfernte die
//     Instanzen „Hue Gruppe“/„Lichtsteuerung Test“, ab Build 24 gibt es die Module nicht mehr.
// v4 (Bibliothek 0.7): Die Instanz ist die Lichtsteuerung – ohne Hauptkategorie, ohne alte Skripte. Interne Daten (Szenen, Zustand,
//     Einstellungen …) liegen als Attribute in der Instanz („Ablage“), nicht mehr als Variablen. Hue-Lampen und Schalter & Sensoren liegen
//     unter der Instanz. Neu angelegt läuft sie sofort (Oberfläche, Bridge koppeln, Lampen erkennen); eine bestehende Installation zieht
//     beim ersten Start einmal um (Variablen → Attribute, Kategorien unter die Instanz). Die Übernahme-Knöpfe der Stufen U/L/A sind entfallen.
// v3 Stufe A, v2 Stufe L, v1 Stufe U (Übernahme von den Skripten).
// Aufgaben: WebHook /hook/lichtsteuerung (Oberfläche + API), Minuten-Takt der Automatik, Anwesenheit, Tasten/Melder (Nachricht
// „aktualisiert“), Melder-Timer, Eventstream der Hue-Bridge (SSE Client, oben bei den I/O-Instanzen), Abgleich der Hue-Lampen alle 5 Min.
// Die Logik steckt in libs/lichtsteuerung/ (Bibliotheksfunktionen mit Präfix).
require_once __DIR__ . '/../libs/IPSLight.php';

class Lichtsteuerung extends IPSModuleStrict
{
    private const SSE_CLIENT = '{2FADB4B7-FDAB-3C64-3E2C-068A4809849A}';
    private const RAUM = '{0D089115-FA15-4943-B05B-2489A814FFE0}';
    private const HOOK = 'lichtsteuerung';
    private const TAKT_MS = 60000;
    private const ABGLEICH_MS = 300000;
    // Ablage: je Bereich ein Attribut (Name = früherer Ident der JSON-Variable)
    private const ABLAGE = ['LS_Szenen', 'LS_Zustand', 'LS_Einstellungen', 'LS_HueGruppen', 'LS_Automatik', 'LS_AutoStatus', 'LS_Speicher',
        'LS_Auffaelligkeiten', 'LS_Token', 'LS_Erreichbar', 'LS_BridgeSzenen', 'LS_GeraeteMap', 'LS_BridgeSicherung', 'LS_Ausloeser', 'LS_Taster',
        'LS_AusloeserStatus', 'LS_HueLampenMap', 'LS_EventStat', 'LS_Meldungen', 'LS_Bridge', 'LS_HueRaeumeSync', 'LS_EinrichtenSicherung', 'LS_Struktur'];
    // Ändert sich einer dieser Bereiche, zeichnen die Raumkacheln neu (Szene, Pause/Besuch, Räume/Lampen)
    private const FUER_KACHELN = ['LS_Zustand', 'LS_Szenen', 'LS_Struktur'];

    public function Create(): void
    {
        // Diese Zeile nicht löschen.
        parent::Create();
        $this->RegisterPropertyBoolean('HueFarbkorrektur', true);
        $this->RegisterPropertyBoolean('HueErreichbarkeit', true);
        $this->RegisterPropertyBoolean('HueBridgeSzenen', true);
        $this->RegisterPropertyBoolean('HueNamen', false);               // v8: Instanzen „Hue Gerät“ folgen Namensänderungen in der Hue-App (Store-Regel: nur mit Zustimmung)
        $this->RegisterPropertyString('OhneHausszenen', '[]');           // [{Raum}]
        $this->RegisterPropertyString('GoveeNeutral', '[]');             // [{Lampe, Szene}]
        foreach (self::ABLAGE as $a) {
            $this->RegisterAttributeString($a, '');
        }
        $this->RegisterAttributeBoolean('Ablage', false);                // true = Ablage eingerichtet
        $this->RegisterAttributeString('Beobachtet', '{}');           // Variable => 0 (jede Aktualisierung) | 1 (nur Änderung)
        $this->RegisterAttributeInteger('Anwesenheit', 0);
        $this->RegisterAttributeString('Empfang', '');                  // Aufbau der letzten Eventstream-Nachricht (Felder, Kodierung)
        $this->RegisterTimer('Takt', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "Takt", 0);');
        $this->RegisterTimer('Abgleich', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "Abgleich", 0);');
        $this->RegisterTimer('Melder', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "Melder", 0);');
    }

    public function ApplyChanges(): void
    {
        // Diese Zeile nicht löschen.
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;                                                       // weiter bei IPS_KERNELSTARTED
        }
        $this->starten();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->starten();
            return;
        }
        if ($Message !== VM_UPDATE || !$this->kontext()) {
            return;
        }
        $geaendert = (bool) ($Data[1] ?? true);
        if ($SenderID === $this->ReadAttributeInteger('Anwesenheit') && $geaendert) {
            Automatik_AnwesenheitGeaendert();
        }
        $b = json_decode($this->ReadAttributeString('Beobachtet'), true) ?: [];
        if (isset($b[(string) $SenderID]) && ((int) $b[(string) $SenderID] === 0 || $geaendert)) {
            $GLOBALS['AL_T0'] = microtime(true);
            $GLOBALS['AL_T1'] = microtime(true);
            Ausloeser_Lauf($SenderID, $this->nachpruefen(), $Data[0] ?? null);   // v10: Wert zum Zeitpunkt der Änderung (Hue liefert „gedrückt“/„kurz“ kurz hintereinander)
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if (!$this->kontext()) {
            return;
        }
        switch ($Ident) {
            case 'Takt':                                                  // Minuten-Takt der Automatik
                Automatik_Takt();
                Ausloeser_Wache($this->nachpruefen());                   // v7: „Nur der Melder schaltet“
                break;
            case 'Abgleich':                                              // Hue-Lampen mit der Bridge abgleichen (neue Lampen/Schalter kommen dazu)
                HL_abgleich();
                $this->referenzen();                                      // v12
                break;
            case 'Melder':                                                // Melder-Zeit abgelaufen
                Ausloeser_Lauf(0, $this->nachpruefen());
                break;
            case 'Aktion':                                                // Aktion der Oberfläche im Hintergrund
                LW_hintergrund(json_decode((string) $Value, true) ?: []);
                break;
            case 'Nachpruefen':                                           // „Befehl übernommen?“ im eigenen Lauf
                Szene_Nachpruefen(json_decode((string) $Value, true) ?: []);
                break;
            default:
                throw new Exception('Invalid Ident');
        }
    }

    public function ReceiveData(string $JSONString): string
    {
        if (!$this->kontext()) {
            return '';
        }
        $d = json_decode($JSONString, true);
        if (!is_array($d)) {
            return '';
        }
        $roh = (string) ($d['Buffer'] ?? $d['Data'] ?? '');
        $hex = $roh !== '' && strlen($roh) % 2 === 0 && ctype_xdigit($roh);
        if ($hex) {
            $roh = (string) hex2bin($roh);
        }
        $aufbau = implode(',', array_keys($d)) . ($hex ? ' (HEX)' : '');
        if ($this->ReadAttributeString('Empfang') !== $aufbau) {
            $this->WriteAttributeString('Empfang', $aufbau);
        }
        ER_empfang($roh, 0);
        return '';
    }

    public function ProcessHookData(): void
    {
        if (!$this->kontext()) {
            echo 'Lichtsteuerung: noch nicht bereit';
            return;
        }
        $id = $this->InstanceID;
        LW_anfrage(
            (string) ($_SERVER['REQUEST_URI'] ?? ''),
            $_GET,
            (string) file_get_contents('php://input'),
            function (array $a) use ($id) {
                IPS_RunScriptText('IPS_RequestAction(' . $id . ', "Aktion", ' . var_export(json_encode($a), true) . ');');
            },
            function () {
                return include __DIR__ . '/../libs/lichtsteuerung/Oberflaeche.php';
            }
        );
    }

    // v8: Einstellungen für den übergeordneten SSE Client – IP-Symcon setzt und sperrt sie beim Verbinden/Anlegen (Store-Regel statt IPS_SetProperty)
    public function GetConfigurationForParent(): string
    {
        $soll = ['VerifyPeer' => false, 'VerifyHost' => false];
        if ($this->kontext()) {
            $p = (int) IPS_GetInstance($this->InstanceID)['ConnectionID'];
            $soll = LA_eventstreamSoll($p) ?: $soll;
        }
        return (string) json_encode($soll);
    }

    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [self::SSE_CLIENT]]);
    }

    // ================= Öffentliche Befehle (LS_…) =================

    // LS_Szene($id, $raum, 'Hell') – Szene (Name oder Kennung) in einem Raum (Nummer des Raums) aktivieren
    public function Szene(int $Raum, string $Szene): bool
    {
        return $this->kontext() && empty(Szene_Anwenden($Raum, $Szene)['fehler']);
    }

    // LS_RaumAus($id, $raum)
    public function RaumAus(int $Raum): bool
    {
        return $this->kontext() && empty(Szene_Anwenden($Raum, 'aus')['fehler']);
    }

    // LS_Hausszene($id, 'Ambiente') – Szene im ganzen Haus
    public function Hausszene(string $Szene): bool
    {
        return $this->kontext() && empty(Szene_Haus($Szene)['fehler']);
    }

    // LS_AllesAus($id)
    public function AllesAus(): bool
    {
        return $this->kontext() && empty(Szene_AllesAus()['fehler']);
    }

    // LS_GuteNacht($id)
    public function GuteNacht(): bool
    {
        return $this->kontext() && empty(Automatik_GuteNacht()['fehler']);
    }

    // LS_Automatik($id, true|false) – Automatik ein/aus
    public function Automatik(bool $An): bool
    {
        return $this->kontext() && empty(Automatik_EinstellungSetzen(['aktiv' => $An])['fehler']);
    }

    // LS_MelderHinzufuegen($id, $bewegung, $helligkeit, 'Name') – Bewegungsmelder aus IP-Symcon (Variable) hinzufügen; Belegung danach in der Oberfläche.
    // Gibt einen Text für den Dialog zurück (Knopf auf der Seite der Instanz).
    public function MelderHinzufuegen(int $Bewegung, int $Helligkeit, string $Name): string
    {
        if (!$this->kontext()) {
            return $this->Translate('Not ready – see status.');
        }
        $r = Ausloeser_MelderHinzufuegen($Bewegung, $Helligkeit, $Name);
        if (!empty($r['fehler'])) {
            return (string) $r['fehler'][0];
        }
        $this->ReloadForm();
        return sprintf($this->Translate('"%s" added. Assign it in the web interface: Administration › Switches & sensors.'), (string) $r['name']);
    }

    // ================= Ablage (intern: für Raumkacheln, Hue-Lampen und Prüfskripte – Adapter LA_ablage) =================

    // LS_AblageAktiv($id) – liegen die Daten in den Attributen dieser Instanz?
    public function AblageAktiv(): bool
    {
        return $this->ReadAttributeBoolean('Ablage');
    }

    // LS_Ablage($id, 'LS_Szenen') – Inhalt (JSON-Text) eines Bereichs der Ablage
    public function Ablage(string $Bereich): string
    {
        return $this->bereich($Bereich, null);
    }

    // LS_AblageSetzen($id, 'LS_Szenen', $json)
    public function AblageSetzen(string $Bereich, string $Inhalt): bool
    {
        $this->bereich($Bereich, $Inhalt);
        return true;
    }

    public function GetConfigurationForm(): string
    {
        $f = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $bereit = $this->kontext();
        $text = $bereit ? $this->Translate('Running.') : $this->Translate('Not ready – see status.');
        $empfang = $this->ReadAttributeString('Empfang');
        $sse = $bereit ? LA_finde('LS_Eventstream') : 0;
        $text .= "\n" . $this->Translate('Hue bridge') . ': ' . ($bereit && !empty(LA_bridgeDaten()['key']) ? $this->Translate('paired') : $this->Translate('not paired yet – open the web interface: Administration › Hue bridge › Connection'));
        $aus = $sse && !(bool) @IPS_GetProperty($sse, 'Active');          // v9: vom Benutzer deaktiviert – bleibt so
        $text .= "\n" . $this->Translate('Event stream') . ': ' . ($sse ? ($aus ? $this->Translate('deactivated – button presses and motion are not received') : ($empfang !== '' ? $this->Translate('receiving') : $this->Translate('connected, nothing received yet'))) : $this->Translate('not set up yet – after pairing: web interface › Administration › Hue bridge › Connection › Create event stream'));
        $token = $bereit ? LA_text('LS_Token', 'Token (intern)') : '';
        $aktionen = [['type' => 'Label', 'caption' => $text]];
        if ($token !== '') {
            $aktionen[] = ['type' => 'Label', 'caption' => $this->Translate('Web interface') . ': http://<IP>:3777/hook/' . self::HOOK . '/?t=' . $token];
        }
        $f['actions'] = array_merge($aktionen, (array) ($f['actions'] ?? []));
        $f['actions'][] = $this->melderBereich($bereit);                  // v11
        // Auswahllisten der Einstellungen (Räume, Govee-Lampen) aus der Lichtsteuerung
        $raeume = [['caption' => '-', 'value' => 0]];
        $govee = [['caption' => '-', 'value' => 0]];
        if ($bereit) {
            foreach (Szene_Raeume() as $rid => $r) {
                $raeume[] = ['caption' => (string) $r['name'], 'value' => (int) $rid];
            }
            foreach (Licht_Katalog() as $id => $l) {
                if ($l['sys'] === 'Govee') {
                    $govee[] = ['caption' => (string) $l['name'], 'value' => (int) $id];
                }
            }
        }
        foreach ($f['elements'] as &$e) {
            foreach ((array) ($e['items'] ?? []) as $i => $it) {
                if (($it['name'] ?? '') === 'OhneHausszenen') {
                    $e['items'][$i]['columns'][0]['edit']['options'] = $raeume;
                }
                if (($it['name'] ?? '') === 'GoveeNeutral') {
                    $e['items'][$i]['columns'][0]['edit']['options'] = $govee;
                }
            }
        }
        unset($e);
        return (string) json_encode($f);
    }

    // ================= intern =================

    // v11: Bewegungsmelder aus IP-Symcon – Variable wählen und hinzufügen (die Auswahlfelder sind nur Eingaben für den Knopf, keine Eigenschaften)
    private function melderBereich(bool $bereit): array
    {
        $liste = [];
        if ($bereit) {
            foreach (AL_taster()['uebernommen'] as $d) {
                if (($d['art'] ?? '') !== 'melder') {
                    continue;
                }
                $liste[] = ['Name' => (string) $d['name'], 'Bewegung' => (int) $d['bewegung'], 'Helligkeit' => (int) ($d['lux'] ?? 0) ?: '-',
                            'editable' => false, 'deletable' => false];
            }
        }
        $items = [
            ['type' => 'Label', 'caption' => 'For motion sensors that are not connected to the Hue bridge (e.g. Shelly, Homematic). Motion = on or not 0. The light is assigned in the web interface afterwards.'],
            ['type' => 'SelectVariable', 'name' => 'MelderBewegung', 'caption' => 'Motion', 'validVariableTypes' => [0, 1]],
            ['type' => 'SelectVariable', 'name' => 'MelderHelligkeit', 'caption' => 'Brightness (optional)', 'validVariableTypes' => [1, 2]],
            ['type' => 'ValidationTextBox', 'name' => 'MelderName', 'caption' => 'Name (empty = name of the device)'],
            ['type' => 'Button', 'caption' => 'Add', 'onClick' => 'echo LS_MelderHinzufuegen($id, $MelderBewegung, $MelderHelligkeit, $MelderName);'],
        ];
        if ($liste) {
            $items[] = ['type' => 'List', 'name' => 'MelderListe', 'caption' => 'Already added (remove in the web interface)', 'rowCount' => min(8, count($liste)),
                        'add' => false, 'delete' => false, 'columns' => [
                            ['caption' => 'Name', 'name' => 'Name', 'width' => 'auto'],
                            ['caption' => 'Motion', 'name' => 'Bewegung', 'width' => '120px'],
                            ['caption' => 'Brightness', 'name' => 'Helligkeit', 'width' => '120px'],
                        ], 'values' => $liste];
        }
        return ['type' => 'ExpansionPanel', 'caption' => 'Motion sensors from IP-Symcon', 'items' => $items];
    }

    // Umgebung für die Bibliotheken: Wurzel = diese Instanz, Ablage, Dienste (was im Skript an „sein“ Skript gebunden war)
    private function kontext(): bool
    {
        $GLOBALS['LS_ROOT'] = $this->InstanceID;
        if ($this->ReadAttributeBoolean('Ablage')) {
            $GLOBALS['LS_ABLAGE'] = fn(string $bereich, ?string $neu = null): string => $this->bereich($bereich, $neu);
        } else {
            unset($GLOBALS['LS_ABLAGE']);
        }
        $GLOBALS['LS_DIENSTE'] = [
            'hueEinrichten'       => function () { HL_einrichten(); HL_raumNamen(); return true; },
            'automatikEinrichten' => fn() => $this->anwesenheitBeobachten(),
            'automatikLaeuft'     => fn() => $this->GetTimerInterval('Takt') > 0,
            'ausloeserEinrichten' => fn(array $soll) => $this->beobachten($soll),
            'ausloeserTimer'      => function (int $sek) { $this->SetTimerInterval('Melder', $sek * 1000); return true; },
            'ausloeserZustand'    => fn() => count(json_decode($this->ReadAttributeString('Beobachtet'), true) ?: []),
            'sseAnlegen'          => fn() => $this->sseAnlegen(),
            'log'                 => function (string $t) { $this->LogMessage($t, KL_ERROR); return true; },
        ];
        return $this->ReadAttributeBoolean('Ablage');
    }

    // Lesen/Schreiben eines Bereichs der Ablage; geschrieben wird nur bei Änderung, dann erfahren es die Raumkacheln
    private function bereich(string $bereich, ?string $neu): string
    {
        if (!in_array($bereich, self::ABLAGE, true)) {
            throw new Exception('Unbekannter Bereich der Ablage: ' . $bereich);
        }
        if ($neu === null) {
            return $this->ReadAttributeString($bereich);
        }
        if ($this->ReadAttributeString($bereich) !== $neu) {
            $this->WriteAttributeString($bereich, $neu);
            if (in_array($bereich, self::FUER_KACHELN, true)) {
                foreach (IPS_GetInstanceListByModuleID(self::RAUM) as $r) {
                    try {
                        @IPS_RequestAction((int) $r, 'LS_Neu', $bereich);
                    } catch (Throwable $e) {
                        // Kachel gerade nicht erreichbar – sie holt sich den Stand bei der Nachschau (30 s)
                    }
                }
            }
        }
        return $neu;
    }

    // Instanz starten: beim ersten Mal einrichten, dann Hook, Timer, Beobachtung
    private function starten(): void
    {
        $this->einrichten();
        if (!$this->kontext()) {
            $this->stoppen();
            $this->SetStatus(201);
            return;
        }
        $this->oberflaeche();
        $this->RegisterHook(self::HOOK);
        $sse = LA_finde('LS_Eventstream');
        if ($sse && IPS_InstanceExists($sse) && (int) IPS_GetInstance($this->InstanceID)['ConnectionID'] !== $sse) {
            if ((int) IPS_GetInstance($this->InstanceID)['ConnectionID'] > 0) {
                IPS_DisconnectInstance($this->InstanceID);
            }
            IPS_ConnectInstance($this->InstanceID, $sse);
        }
        $this->SetTimerInterval('Takt', self::TAKT_MS);
        $this->SetTimerInterval('Abgleich', self::ABGLEICH_MS);
        $this->anwesenheitBeobachten();
        $this->beobachten(AL_soll());
        $this->referenzen();                                              // v12
        AL_timer();                                                       // läuft noch ein Melder-Licht?
        $this->SetStatus(IS_ACTIVE);
    }

    private function stoppen(): void
    {
        foreach (['Takt', 'Abgleich', 'Melder'] as $t) {
            $this->SetTimerInterval($t, 0);
        }
        foreach ($this->GetMessageList() as $sender => $nachrichten) {
            foreach ($nachrichten as $n) {
                if ((int) $n === VM_UPDATE) {
                    $this->UnregisterMessage((int) $sender, VM_UPDATE);
                }
            }
        }
        $this->WriteAttributeString('Beobachtet', '{}');
        $this->WriteAttributeInteger('Anwesenheit', 0);
    }

    // Neu angelegt: leere Ablage mit leerer Struktur (Bereiche, Räume, Lampen kommen über die Oberfläche)
    private function einrichten(): void
    {
        if ($this->ReadAttributeBoolean('Ablage')) {
            return;
        }
        if ($this->ReadAttributeString('LS_Struktur') === '') {
            $this->WriteAttributeString('LS_Struktur', (string) json_encode(['aktiv' => true, 'bereiche' => new stdClass(), 'raeume' => new stdClass(),
                'lampen' => new stdClass(), 'nachtlicht' => [], 'ausnahmen' => [], 'rueckkehr' => [], 'ignoriert' => new stdClass(),
                'hueRaum' => new stdClass(), 'gruppenNr' => new stdClass(), 'naechste' => 1000000]));
        }
        $this->WriteAttributeBoolean('Ablage', true);
        if ($this->kontext()) {
            LA_meldung('Skript', 'Lichtsteuerung eingerichtet. Nächster Schritt: Oberfläche öffnen, Verwaltung › Hue-Bridge › Verbindung (Bridge koppeln).', 'info');
        }
    }

    // Token und Variable „Licht“ (Kachel mit der ganzen Oberfläche, ~HTMLBox). Eine vorhandene Variable (Ident LS_Oberflaeche) bleibt, wo sie ist.
    private function oberflaeche(): void
    {
        $token = LA_text('LS_Token', 'Token (intern)');
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
            LA_text('LS_Token', 'Token (intern)', $token);
        }
        $inhalt = LW_kachelInhalt($token);
        $v = 0;
        foreach (IPS_GetVariableList() as $x) {
            if (IPS_GetObject($x)['ObjectIdent'] === 'LS_Oberflaeche') {
                $v = $x;
                break;
            }
        }
        if ($v && IPS_GetParent($v) !== $this->InstanceID) {
            if (GetValueString($v) !== $inhalt) {
                SetValueString($v, $inhalt);
            }
            return;
        }
        $this->RegisterVariableString('LS_Oberflaeche', $this->Translate('Light'), '~HTMLBox', 0);
        if ($this->GetValue('LS_Oberflaeche') !== $inhalt) {
            $this->SetValue('LS_Oberflaeche', $inhalt);
        }
    }

    // Eigener Eventstream zur Hue-Bridge: SSE Client oben bei den I/O-Instanzen, diese Instanz hängt daran (Adresse/Key: LA_eventstreamZugang)
    private function sseAnlegen(): int
    {
        $sse = IPS_CreateInstance(self::SSE_CLIENT);                    // v8: nur auf Knopfdruck (Licht_EventstreamAnlegen); Zugang danach LA_eventstreamZugang
        IPS_SetIdent($sse, 'LS_Eventstream');
        IPS_SetName($sse, 'Hue-Eventstream (Lichtsteuerung)');           // Name nur beim Anlegen
        if ((int) IPS_GetInstance($this->InstanceID)['ConnectionID'] > 0) {
            IPS_DisconnectInstance($this->InstanceID);
        }
        IPS_ConnectInstance($this->InstanceID, $sse);
        return $sse;
    }

    // v12: Fremde Objekte, die die Lichtsteuerung benutzt, als Referenz melden (nur Anzeige in der Referenzsuche, ändert nichts an den Objekten)
    private function referenzen(): void
    {
        $soll = LA_referenzen();
        $ist = array_map('intval', $this->GetReferenceList());
        foreach (array_diff($ist, $soll) as $id) $this->UnregisterReference((int) $id);
        foreach (array_diff($soll, $ist) as $id) $this->RegisterReference((int) $id);
    }
    // Tasten/Melder beobachten
    private function beobachten(array $soll): array
    {
        $alt = json_decode($this->ReadAttributeString('Beobachtet'), true) ?: [];
        $anw = $this->ReadAttributeInteger('Anwesenheit');
        foreach (array_keys($alt) as $v) {
            if (!isset($soll[(int) $v]) && (int) $v !== $anw) {
                $this->UnregisterMessage((int) $v, VM_UPDATE);
            }
        }
        $neu = [];
        foreach ($soll as $v => $typ) {
            if (IPS_VariableExists((int) $v)) {
                $this->RegisterMessage((int) $v, VM_UPDATE);
                $neu[(string) $v] = (int) $typ;
            }
        }
        $this->WriteAttributeString('Beobachtet', json_encode((object) $neu));
        return ['aktiv' => count($neu), 'entfernt' => max(0, count($alt) - count(array_intersect_key($alt, $neu)))];
    }

    // Anwesenheits-Variable der Automatik beobachten
    private function anwesenheitBeobachten(): array
    {
        $hinweis = [];
        $alt = $this->ReadAttributeInteger('Anwesenheit');
        $vid = (int) (AU_daten()['anwesenheit'] ?? 0);
        $b = json_decode($this->ReadAttributeString('Beobachtet'), true) ?: [];
        if ($alt > 0 && $alt !== $vid && !isset($b[(string) $alt])) {
            $this->UnregisterMessage($alt, VM_UPDATE);
        }
        if ($vid > 0 && IPS_VariableExists($vid)) {
            $this->RegisterMessage($vid, VM_UPDATE);
            $this->WriteAttributeInteger('Anwesenheit', $vid);
        } else {
            $this->WriteAttributeInteger('Anwesenheit', 0);
            if ($vid > 0) {
                $hinweis[] = 'Anwesenheits-Variable nicht gefunden';
            }
        }
        return ['ok' => true, 'hinweis' => $hinweis];
    }

    // Nachprüfung „Befehl übernommen?“ in einem eigenen Lauf (der nächste Tastendruck muss nicht warten)
    private function nachpruefen(): callable
    {
        $id = $this->InstanceID;
        return function (array $p) use ($id) {
            IPS_RunScriptText('IPS_RequestAction(' . $id . ', "Nachpruefen", ' . var_export(json_encode($p), true) . ');');
        };
    }
}
