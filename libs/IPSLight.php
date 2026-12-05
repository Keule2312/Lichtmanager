<?php

declare(strict_types=1);

// IPSLight – gemeinsamer Einstieg aller Module der Bibliothek v5 (v5: Kennung von „Hue Gerät“ im Attribut, gesetzt per RequestAction „LS_Kennung“ – Store-Regel kein IPS_SetProperty; v4: „Hue Gerät“ = Lampe, Schalter oder Melder, Variablen ohne Bedienung,
// Angaben der Bridge auf der Seite der Instanz; v3: Wurzel ist die Kern-Instanz selbst, Daten in ihrer Ablage;
// v2: IPSL_kontext für Prüfskripte)
// Lädt die Lichtsteuerung (libs/lichtsteuerung/, dieselben Dateien wie die Skripte; im Modul ohne Skript-Ablauf) und stellt den Baustein
// für die Instanzen „Hue Lampe“/„Hue Gruppe“ bereit.
if (!defined('LS_IM_MODUL')) {
    define('LS_IM_MODUL', true);
}
if (!defined('IPSL_OHNE_BIBLIOTHEK')) {                                   // nur Prüfstände setzen das (eigene Attrappen der Funktionen)
    foreach (['Adapter', 'Szenen', 'Automatik', 'Ausloeser', 'Ereignisse', 'HueLampen', 'Erkennung', 'WebHook'] as $__lsLib) {
        require_once __DIR__ . '/lichtsteuerung/' . $__lsLib . '.php';
    }
}

// Kern-Instanz „Lichtsteuerung“ – liefert die Hauptkategorie für die anderen Instanzen
const IPSL_KERN = '{DCC97C77-FEB7-4E28-8FF4-C516062CA651}';

// Wurzel der Lichtsteuerung = die Kern-Instanz (v3; darunter Hue-Lampen, Schalter & Sensoren). Ihre Daten liegen in ihrer Ablage
// (Attribute) – andere Instanzen und Prüfskripte lesen sie über LS_Ablage (Adapter LA_ablage).
function IPSL_root(): int
{
    $kerne = IPS_GetInstanceListByModuleID(IPSL_KERN);
    return $kerne ? (int) $kerne[0] : 0;
}

// Für Prüfskripte: Bibliothek ist geladen (require dieser Datei), Wurzel setzen. Gibt die Wurzel zurück (0 = nicht gefunden).
function IPSL_kontext(): int
{
    $r = IPSL_root();
    if ($r > 0) {
        $GLOBALS['LS_ROOT'] = $r;
        $GLOBALS['LS_DIENSTE'] = $GLOBALS['LS_DIENSTE'] ?? [];
    }
    return $r;
}

// Baustein „Hue Gerät“ (Lampe, Schalter, Melder; früher auch „Hue Gruppe“): ein Gerät der Bridge mit den Variablen, die zu seinen Fähigkeiten passen.
// Welche Variablen es gibt, bestimmt die Lichtsteuerung (HL_einrichten) über RequestAction 'LS_Variable'; Werte von der Bridge
// kommen über 'LS_Werte'. Bedienung (Status, Helligkeit, …) geht über HL_aktion direkt an die Bridge.
trait IPSL_HueGeraet
{
    public function Create(): void
    {
        // Diese Zeile nicht löschen.
        parent::Create();
        $this->RegisterPropertyString('ResourceID', '');                 // nur noch für ältere Instanzen (v5: Kennung im Attribut)
        $this->RegisterAttributeString('Kennung', '');                   // v5: Kennung in der Bridge – setzt die Lichtsteuerung per RequestAction (Store-Regel: kein IPS_SetProperty)
        $this->RegisterAttributeString('Variablen', '{}');
    }

    // v5: Kennung in der Bridge (Attribut; ältere Instanzen: Eigenschaft ResourceID)
    private function kennung(): string
    {
        return $this->ReadAttributeString('Kennung') ?: $this->ReadPropertyString('ResourceID');
    }

    public function ApplyChanges(): void
    {
        // Diese Zeile nicht löschen.
        parent::ApplyChanges();
        foreach (json_decode($this->ReadAttributeString('Variablen'), true) ?: [] as $s) {
            $this->variableAnlegen((array) $s);
        }
        $this->SetStatus($this->kennung() !== '' ? IS_ACTIVE : IS_INACTIVE);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'LS_Variable':                                           // [Ident, Name, Typ, Profil, Position, (schaltbar)] – von der Lichtsteuerung
                $s = json_decode((string) $Value, true);
                if (!is_array($s) || count($s) < 5) {
                    throw new Exception('Ungültige Variable');
                }
                $alle = json_decode($this->ReadAttributeString('Variablen'), true) ?: [];
                $alle[(string) $s[0]] = $s;
                $this->WriteAttributeString('Variablen', json_encode($alle));
                $this->variableAnlegen($s);
                return;
            case 'LS_Kennung':                                            // v5: Kennung in der Bridge – von der Lichtsteuerung beim Anlegen
                $this->WriteAttributeString('Kennung', (string) $Value);
                $this->SetStatus((string) $Value !== '' ? IS_ACTIVE : IS_INACTIVE);
                return;
            case 'LS_Werte':                                              // {Ident: Wert} – von der Bridge (Eventstream, Abgleich)
                foreach (json_decode((string) $Value, true) ?: [] as $id => $w) {
                    if (@$this->GetIDForIdent((string) $id)) {
                        $this->SetValue((string) $id, $w);
                    }
                }
                return;
        }
        // Bedienung in IP-Symcon → Befehl an die Bridge
        $v = @$this->GetIDForIdent($Ident);
        if (!$v) {
            throw new Exception('Invalid Ident');
        }
        $vorher = [$GLOBALS['LS_ROOT'] ?? null, $GLOBALS['LS_DIENSTE'] ?? null];   // läuft evtl. im selben PHP-Lauf wie der Kern → danach zurück
        try {
            if (!$this->kontext()) {
                echo $this->Translate('The light control instance is missing.');
                return;
            }
            $r = HL_aktion((int) $v, $Value);
            if (isset($r['fehler'])) {
                echo $r['fehler'];
            }
        } finally {
            if ($vorher[0] === null) {
                unset($GLOBALS['LS_ROOT'], $GLOBALS['LS_DIENSTE']);
            } else {
                [$GLOBALS['LS_ROOT'], $GLOBALS['LS_DIENSTE']] = $vorher;
            }
        }
    }

    public function GetConfigurationForm(): string
    {
        $f = json_decode((string) file_get_contents(static::FORM), true);   // form.json im Ordner des Moduls
        $n = count(json_decode($this->ReadAttributeString('Variablen'), true) ?: []);
        $f['elements'][] = ['type' => 'Label', 'caption' => $this->Translate('ID in the Hue bridge') . ': ' . ($this->kennung() ?: '–')];
        $f['elements'][] = ['type' => 'Label', 'caption' => $this->Translate('Variables') . ': ' . $n];
        // v4: Angaben der Bridge (Name in der Hue-App, Produkt, Modell, Hersteller, Firmware, Verbindung, Kennungen) – nur Anzeige
        $vorher = [$GLOBALS['LS_ROOT'] ?? null, $GLOBALS['LS_DIENSTE'] ?? null];
        try {
            $info = $this->kontext() && function_exists('HL_info') ? HL_info($this->InstanceID) : [];
        } catch (Throwable $e) {
            $info = [];
        } finally {
            if ($vorher[0] === null) {
                unset($GLOBALS['LS_ROOT'], $GLOBALS['LS_DIENSTE']);
            } else {
                [$GLOBALS['LS_ROOT'], $GLOBALS['LS_DIENSTE']] = $vorher;
            }
        }
        $zeilen = [];
        foreach ($info as $was => $wert) {
            $zeilen[] = ['type' => 'Label', 'caption' => $was . ': ' . $wert];
        }
        $f['elements'][] = ['type' => 'ExpansionPanel', 'caption' => $this->Translate('Information from the Hue bridge'), 'expanded' => true,
            'items' => $zeilen ?: [['type' => 'Label', 'caption' => $this->Translate('Hue bridge not reachable')]]];
        return (string) json_encode($f);
    }

    private function variableAnlegen(array $s): void
    {
        [$ident, $name, $typ, $profil, $pos] = $s;
        $schaltbar = isset($s[5]) ? (bool) $s[5] : $ident !== 'Modus';    // v4: Melder/Schalter-Werte zeigen nur an („Modus“ schon immer)
        $ident = (string) $ident;
        $name = (string) $name;
        $profil = (string) $profil;
        $pos = (int) $pos;
        switch ((int) $typ) {
            case 0:
                $this->RegisterVariableBoolean($ident, $name, $profil, $pos);
                break;
            case 1:
                $this->RegisterVariableInteger($ident, $name, $profil, $pos);
                break;
            case 2:
                $this->RegisterVariableFloat($ident, $name, $profil, $pos);
                break;
            default:
                $this->RegisterVariableString($ident, $name, $profil, $pos);
        }
        if ($schaltbar) {
            $this->EnableAction($ident);
        }
    }

    // Wurzel = Kern-Instanz; eigene Variablen schreibt diese Instanz selbst (LA_wert → Dienst „wertSetzen“)
    private function kontext(): bool
    {
        $root = IPSL_root();
        if ($root <= 0) {
            return false;
        }
        $GLOBALS['LS_ROOT'] = $root;
        $GLOBALS['LS_DIENSTE'] = [
            'wertSetzen' => function (int $v, $w) {
                if (IPS_GetParent($v) !== $this->InstanceID) {
                    return null;
                }
                $this->SetValue((string) IPS_GetObject($v)['ObjectIdent'], $w);
                return true;
            },
            'log' => function (string $t) { $this->LogMessage($t, KL_ERROR); return true; },
        ];
        return true;
    }
}
