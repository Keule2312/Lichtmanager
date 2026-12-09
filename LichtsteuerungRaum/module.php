<?php

declare(strict_types=1);

// IPSLight – Lichtsteuerung Raum v13 (v13: Kinder einer Hue-Gruppe ohne Instanz nie beobachten – ihre Nummer kann eine neu vergebene ID sein; v12: Kern gilt erst als da, wenn seine Ablage bereit ist (nach einem Update kurz nicht) – sonst
// „Raum nicht gefunden“, angezeigt als „fehlt“; eigener Status 202 „Raum nicht gefunden“, letzter Fehler auf der Konfigurationsseite; v11: nach einem Fehler – z. B. Kern-Instanz beim Modul-Update noch nicht geladen – neuer Versuch nach 10 s
// bzw. 60 s, dann auch neu beobachten; vorher blieb „Die Instanz Lichtsteuerung fehlt“ stehen; v10: Zustand/Szenen/Räume liegen in der Ablage der Kern-Instanz – sie meldet Änderungen per
// RequestAction 'LS_Neu' statt Variablen-Nachricht; v9: Speicher auch in der Kern-Instanz; v8: Kachel wie die große Oberfläche – Raumkarte/Raumansicht, Aktionen der Oberfläche; v7: Hauptkategorie über IPSL_root – Konfigurationsseite ließ sich nicht laden; v6: Bündeln verlängert sich nicht mehr bei jeder Meldung; Stufe K; v2: Zielwerte nach Bedienung; v3: Nachschau alle 30 s; v4: Diagnose-Zeile; v5: Zielwerte auch bei
// Befehlen von außen – Oberfläche, Schalter, Automatik melden sie über LA_sollMelden, 'LS_Soll')
// Eine Instanz je Raum, den du in der Visualisierung brauchst: eigene Kachel (HTML-SDK, normale Kachel und Vollbild) und Variablen
// Licht, Helligkeit, Szene, Besuch für Ereignisse, Skripte und andere Kacheln. Zustand und Bedienung kommen aus der Lichtsteuerung
// (LW_raumKachel / LW_kachelAktion). Die Instanz beobachtet die Variablen ihrer Lampen und den Zustand der Lichtsteuerung und schickt
// Änderungen sofort an die Kachel (gebündelt über den Timer „Aktualisieren“).
require_once __DIR__ . '/../libs/IPSLight.php';

class LichtsteuerungRaum extends IPSModuleStrict
{
    private const BUENDELN_MS = 400;
    private const NACHSCHAU_MS = 30000;
    private const KERN_FEHLT_MS = 10000;                                // v11: Kern-Instanz fehlt (z. B. während eines Modul-Updates) → bald neu versuchen
    private const FEHLER_MS = 60000;                                    // v11: anderer Fehler (Raum nicht gefunden …) → selten neu versuchen                                  // Sicherheitsnetz: echte Werte, falls eine Rückmeldung fehlte

    public function Create(): void
    {
        // Diese Zeile nicht löschen.
        parent::Create();
        $this->RegisterPropertyInteger('Raum', 0);
        $this->RegisterPropertyBoolean('Diagnose', false);               // v4: Zeile unten in der Kachel: Stand, Anlass, Lampen an
        $this->RegisterAttributeString('Fehler', '');                   // v12: letzter Fehler (Konfigurationsseite)
        $this->RegisterAttributeString('Letzte', '');                    // v4: letzte Aktualisierung (für die Konfigurationsseite)
        $this->RegisterAttributeInteger('Nachrichten', 0);
        $this->RegisterAttributeString('Szenen', '[]');                  // Kennungen in der Reihenfolge der Werte der Variable „Szene“ (1, 2, …)
        $this->RegisterAttributeString('Optionen', '');
        $this->RegisterAttributeString('Soll', '{}');                   // Zielwerte nach einer Bedienung {bis, lampen: {Lampe: Zustand}}
        $this->RegisterAttributeBoolean('NeuBeobachten', false);         // v10: Räume/Szenen geändert → beim Neuzeichnen die Lampen neu beobachten
        $this->RegisterTimer('Aktualisieren', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "Aktualisieren", 0);');
    }

    public function ApplyChanges(): void
    {
        // Diese Zeile nicht löschen.
        parent::ApplyChanges();
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN : 1);
        $this->RegisterVariableBoolean('Licht', $this->Translate('Light'), '~Switch', 1);
        $this->RegisterVariableInteger('Helligkeit', $this->Translate('Brightness'), '~Intensity.100', 2);
        $this->RegisterVariableBoolean('Besuch', $this->Translate('Visit'), '~Switch', 4);
        foreach (['Licht', 'Helligkeit', 'Besuch'] as $i) {
            $this->EnableAction($i);
        }
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }
        $this->aktualisieren(true);
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->aktualisieren(true);
            return;
        }
        if ($Message === VM_UPDATE) {                                     // Lampe geändert → gebündelt neu zeichnen
            $this->buendeln();
        }
    }

    // v6: nur starten, wenn nicht schon gebündelt wird – sonst schob jede weitere Meldung (Übergang: viele Zwischenwerte) das
    // Neuzeichnen immer weiter hinaus, im schlimmsten Fall bis zur Nachschau nach 30 s
    private function buendeln(): void
    {
        $this->WriteAttributeInteger('Nachrichten', $this->ReadAttributeInteger('Nachrichten') + 1);
        if ($this->GetTimerInterval('Aktualisieren') !== self::BUENDELN_MS) {
            $this->SetTimerInterval('Aktualisieren', self::BUENDELN_MS);
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident === 'Aktualisieren') {
            $this->SetTimerInterval('Aktualisieren', 0);
            $neu = $this->ReadAttributeBoolean('NeuBeobachten');
            if ($neu) {
                $this->WriteAttributeBoolean('NeuBeobachten', false);
            }
            $this->aktualisieren($neu, 'Nachricht/Nachschau');
            return;
        }
        if ($Ident === 'LS_Neu') {                                        // v10: Ablage der Lichtsteuerung geändert (Zustand, Szenen, Räume)
            if ($Value !== 'LS_Zustand') {
                $this->WriteAttributeBoolean('NeuBeobachten', true);
            }
            $this->buendeln();
            return;
        }
        $raum = $this->ReadPropertyInteger('Raum');
        if (!$this->kontext() || $raum <= 0) {
            echo $this->Translate('Please choose a room.');
            return;
        }
        switch ($Ident) {
            case 'LS_Soll':                                               // v5: Befehl von außen gesendet → Zielwerte sofort zeigen
                $this->sollMerken((array) (json_decode((string) $Value, true) ?: []));
                $this->aktualisieren(false, 'Befehl von außen');
                return;
            case 'Kachel':                                                // Bedienung aus der Kachel
                $k = json_decode((string) $Value, true) ?: [];
                if (($k['a'] ?? '') === 'laden') {
                    break;
                }
                $r = LW_kachelAktion($raum, $k);
                break;
            case 'Licht':
                $r = LW_kachelAktion($raum, ['a' => 'power', 'an' => (bool) $Value]);
                break;
            case 'Helligkeit':
                $r = LW_kachelAktion($raum, ['a' => 'bri', 'bri' => (int) $Value]);
                break;
            case 'Besuch':
                $r = LW_kachelAktion($raum, ['a' => 'besuch', 'an' => (bool) $Value]);
                break;
            case 'Szene':
                $ids = json_decode($this->ReadAttributeString('Szenen'), true) ?: [];
                $v = (int) $Value;
                $r = $v === 0 ? LW_kachelAktion($raum, ['a' => 'power', 'an' => false])
                    : (isset($ids[$v - 1]) ? LW_kachelAktion($raum, ['a' => 'szene', 'szene' => (string) $ids[$v - 1]]) : ['fehler' => ['Szene unbekannt']]);
                break;
            default:
                throw new Exception('Invalid Ident');
        }
        foreach ((array) (($r ?? [])['fehler'] ?? []) as $f) {
            echo $f . "\n";
        }
        if (!empty($r['soll'])) {                                         // Zielwerte zeigen, bis die Lampen sie melden (höchstens 8 s)
            $this->sollMerken((array) $r['soll']);
        }
        $this->aktualisieren(false, 'Bedienung ' . $Ident);
    }

    public function GetVisualizationTile(): string
    {
        $z = $this->zustand();
        $html = (string) file_get_contents(__DIR__ . '/kachel.html');
        return str_replace('/*ZUSTAND*/null', (string) json_encode($z, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $html);
    }

    public function GetConfigurationForm(): string
    {
        $f = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $optionen = [['caption' => '-', 'value' => 0]];
        if ($this->kontext()) {
            foreach (Szene_Raeume() as $id => $r) {
                $optionen[] = ['caption' => (string) $r['name'], 'value' => (int) $id];
            }
        }
        $f['elements'][] = ['type' => 'Label', 'caption' => $this->Translate('Last update') . ': ' . ($this->ReadAttributeString('Letzte') ?: '–')
            . ' · ' . $this->Translate('watched variables') . ': ' . count(@$this->GetMessageList() ?: [])];
        if ($this->ReadAttributeString('Fehler') !== '') {
            $f['elements'][] = ['type' => 'Label', 'caption' => $this->Translate('Last error') . ': ' . $this->ReadAttributeString('Fehler')];
        }
        foreach ($f['elements'] as &$e) {
            if (($e['name'] ?? '') === 'Raum') {
                $e['options'] = $optionen;
            }
        }
        unset($e);
        return (string) json_encode($f);
    }

    // ================= intern =================

    // Wurzel = Kern-Instanz; Nachprüfung „Befehl übernommen?“ im Lauf der Kern-Instanz (die Kachel wartet nicht)
    private function kontext(): bool
    {
        $root = IPSL_root();
        $kern = IPS_GetInstanceListByModuleID(IPSL_KERN);
        if ($root <= 0 || !$kern || !$this->ablageBereit((int) $kern[0])) {
            return false;
        }
        $GLOBALS['LS_ROOT'] = $root;
        $GLOBALS['LS_DIENSTE'] = $GLOBALS['LS_DIENSTE'] ?? [];
        $k = (int) $kern[0];
        $GLOBALS['SZ_HINTERGRUND'] = function (array $p) use ($k) {
            IPS_RunScriptText('IPS_RequestAction(' . $k . ', "Nachpruefen", ' . var_export(json_encode($p), true) . ');');
        };
        return true;
    }

    // v12: Ablage der Kern-Instanz lesbar? (beim Laden nach einem Update gibt es LS_AblageAktiv noch nicht bzw. die Instanz antwortet nicht)
    private function ablageBereit(int $kern): bool
    {
        if (!function_exists('LS_AblageAktiv')) {
            return false;
        }
        try {
            return (bool) @LS_AblageAktiv($kern);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function zustand(): array
    {
        $raum = $this->ReadPropertyInteger('Raum');
        if ($raum <= 0) {
            return ['fehler' => $this->Translate('Please choose a room.')];
        }
        if (!$this->kontext()) {
            return ['fehler' => $this->Translate('The light control instance is missing.')];
        }
        $s = json_decode($this->ReadAttributeString('Soll'), true) ?: [];
        if ($s && (int) ($s['bis'] ?? 0) < time()) {
            $s = [];
            $this->WriteAttributeString('Soll', '{}');
        }
        $z = LW_raumKachel($raum, (array) ($s['lampen'] ?? []));
        if (isset($z['fehler'])) {
            $z['kernDa'] = true;
        }
        return $z;
    }

    // Zustand holen → Variablen setzen, Kachel schicken; mit $beobachten auch die Nachrichten neu anmelden
    private function aktualisieren(bool $beobachten, string $anlass = 'Start'): void
    {
        $z = $this->zustand();
        if (!isset($z['fehler'])) {                                       // v4: Diagnose
            $an = count(array_filter($z['lampen'], fn($l) => !empty($l['on'])));
            $info = date('H:i:s') . " · {$anlass} · Raum " . ($z['an'] ? 'an' : 'aus') . " · Lampen an {$an}/" . count($z['lampen'])
                . ' · Nachrichten ' . $this->ReadAttributeInteger('Nachrichten');
            $this->WriteAttributeString('Letzte', $info);
            if ($this->ReadPropertyBoolean('Diagnose')) {
                $z['diagnose'] = $info;
            }
        }
        if (isset($z['fehler'])) {
            $kernDa = !empty($z['kernDa']);
            unset($z['kernDa']);
            $this->WriteAttributeString('Fehler', date('H:i:s') . ' ' . $z['fehler']);
            $this->SetStatus($this->ReadPropertyInteger('Raum') > 0 ? ($kernDa ? 202 : 201) : IS_INACTIVE);
            $this->UpdateVisualizationValue((string) json_encode($z, JSON_UNESCAPED_UNICODE));
            if ($this->ReadPropertyInteger('Raum') > 0) {                 // v11: später noch einmal versuchen (Modul-Update: Kern-Instanz kommt gleich)
                $this->WriteAttributeBoolean('NeuBeobachten', true);
                $this->SetTimerInterval('Aktualisieren', $kernDa ? self::FEHLER_MS : self::KERN_FEHLT_MS);
            }
            return;
        }
        // Variable „Szene“: Werte 0 = Aus, 1… = Szenen des Raums (Reihenfolge der Verwaltung), -1 = eigene Einstellung
        $ids = array_column($z['szenen'], 'id');
        $opt = [['Value' => 0, 'Caption' => $this->Translate('Off'), 'IconActive' => false, 'IconValue' => '', 'Color' => -1],
                ['Value' => -1, 'Caption' => $this->Translate('Custom'), 'IconActive' => false, 'IconValue' => '', 'Color' => -1]];
        foreach ($z['szenen'] as $i => $s) {
            $opt[] = ['Value' => $i + 1, 'Caption' => (string) $s['name'], 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
        }
        $optJson = (string) json_encode($opt, JSON_UNESCAPED_UNICODE);
        if ($beobachten || $optJson !== $this->ReadAttributeString('Optionen') || !@$this->GetIDForIdent('Szene')) {
            $this->RegisterVariableInteger('Szene', $this->Translate('Scene'), ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => $optJson], 3);
            $this->EnableAction('Szene');
            $this->WriteAttributeString('Optionen', $optJson);
            $this->WriteAttributeString('Szenen', (string) json_encode($ids));
        }
        // Titel der Kachel = Name der Instanz: steht noch der Standardname da, den Raumnamen nehmen (umbenannt wird sonst nie)
        if (in_array(IPS_GetName($this->InstanceID), ['Lichtsteuerung Raum', 'LichtsteuerungRaum', 'Light control room'], true)) {
            IPS_SetName($this->InstanceID, (string) $z['name']);
        }
        $pos = array_search($z['szene'], $ids, true);
        $this->setzen('Licht', (bool) $z['an']);
        $this->setzen('Helligkeit', (int) $z['bri']);
        $this->setzen('Szene', $z['szene'] === 'aus' || !$z['an'] ? 0 : ($pos === false ? -1 : $pos + 1));
        $this->setzen('Besuch', (bool) $z['besuch']);
        if ($beobachten) {
            $this->beobachten($z);
        }
        $this->SetStatus(IS_ACTIVE);
        $this->UpdateVisualizationValue((string) json_encode($z, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $bis = (int) ((json_decode($this->ReadAttributeString('Soll'), true) ?: [])['bis'] ?? 0);
        $this->SetTimerInterval('Aktualisieren', $bis >= time()               // nach Ablauf der Zielwerte bzw. alle 30 s die echten Werte
            ? max(self::BUENDELN_MS, ($bis - time()) * 1000 + 300) : self::NACHSCHAU_MS);
    }

    private function sollMerken(array $soll): void
    {
        $s = json_decode($this->ReadAttributeString('Soll'), true) ?: [];
        $s['lampen'] = array_replace((array) ($s['lampen'] ?? []), $soll);
        $s['bis'] = time() + 8;
        $this->WriteAttributeString('Soll', (string) json_encode($s));
    }

    private function setzen(string $ident, $wert): void
    {
        if ($this->GetValue($ident) !== $wert) {
            $this->SetValue($ident, $wert);
        }
    }

    // Beobachten: alle Variablen der Lampen des Raums (bzw. ihrer Instanzen). Zustand/Szenen meldet die Kern-Instanz selbst (v10: 'LS_Neu').
    private function beobachten(array $z): void
    {
        foreach ($this->GetMessageList() as $sender => $nachrichten) {
            foreach ($nachrichten as $n) {
                if ((int) $n === VM_UPDATE) {
                    $this->UnregisterMessage((int) $sender, VM_UPDATE);
                }
            }
        }
        $vars = [];
        $kat = Licht_Katalog();
        foreach ($z['lampen'] as $l) {
            $e = $kat[(int) $l['id']] ?? [];
            foreach ((array) ($e['vars'] ?? []) as $v) {
                $vars[(int) $v] = true;
            }
            $ziel = (int) ($e['ziel'] ?? 0);
            if ($ziel > 0 && IPS_InstanceExists($ziel) && !(function_exists('LA_eigeneGruppe') && LA_eigeneGruppe($ziel))) {   // v13: Hue-Gruppe – ID evtl. neu vergeben
                foreach (IPS_GetChildrenIDs($ziel) as $c) {
                    if (IPS_VariableExists($c)) {
                        $vars[$c] = true;
                    }
                }
            }
        }
        foreach (array_keys($vars) as $v) {
            if ($v > 0 && IPS_VariableExists($v) && IPS_GetParent($v) !== $this->InstanceID) {
                $this->RegisterMessage($v, VM_UPDATE);
            }
        }
    }
}
