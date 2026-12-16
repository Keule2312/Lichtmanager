<?php
// Lichtsteuerung – Szenen v49 (Bibliothek des Moduls IPSLight)
// v49 (Build 47): „Einrichten“ nennt das Rückkehr-Licht „Lampen beim Heimkommen“ (wie die Oberfläche).
// v48: Nachprüfung lässt Lampen aus, die nach dem geprüften Befehl einen neueren bekommen haben (SZ_neuerBefehl) – vorher „übernimmt Befehle
//      nicht“ bzw. „reagiert nicht“ + Nachschalten (Lampe ging wieder an!), wenn man kurz nach dem Einschalten wieder ausschaltete.
// v47: Nachprüfung (SZ_lernen, SZ_kontrolle) liest Hue-Lampen vor jedem Blick frisch von der Bridge (Licht_HueFrisch) statt aus den Variablen
// v46: „hat auf fremde Gruppe reagiert“ nur, wenn die Lampe jetzt genau den Zustand der Gruppe hat (an), die Lichtsteuerung sie nicht selbst geschaltet hat und
//      der Gruppenbefehl kein „aus“ war – vorher wurden Lampen, die gleichzeitig woanders geschaltet wurden, gemeldet und ZURÜCKGESETZT.
// v45: Lampen-Eintrag einer Hue-Gruppe ohne Instanz nicht als „weg“ werten, auch nicht bei neu vergebener ID (LA_eigeneGruppe)
// v44: Bridge-Szenen-Abruf nimmt den Übergang über LA_uebergangMs (für einen Lauf abschaltbar, Melder schaltet hart aus)
// v43: nur noch Modul und Ablage „Struktur“ – Objektbaum-Betrieb (Kategorien/Links unter „Räume“/„Gruppen“), Hue-Modul (Lampentypen,
//      PHUE_*, „Räume umstellen“ LS_HueUmzug) und Skript-Einbindung entfernt.
// v38: Hue-App angleichen (Stufe 2): Räume der Lichtsteuerung → Hue-Räume in der Bridge (vorhandene weiter nutzen, umbenennen, Lampen
//      verschieben, neu anlegen, leere löschen), Bereiche optional als Zonen; Vorschau (Szene_HueRaeumeVorschau) und Angleichen
//      (Szene_HueRaeumeAngleichen). Danach gehen Raum-Änderungen der Lichtsteuerung automatisch an die Bridge; Änderungen in der Hue-App
//      werden nur angezeigt. Schalter/Melder in Hue-Räumen bleiben, wo sie sind.
// v37: Räume in der Oberfläche verwalten (Szene_RaumStruktur, Szene_RaumAnlegen/-Umbenennen/-Bereich/-Loeschen, Szene_LampeVerschieben) –
//      ändert nur Kategorien/Links unter „Räume“, Lampen eines gelöschten Raums kommen nach „Neu“. Stufe 2 (Hue-App angleichen) folgt.
// v36: Einrichten gleicht die Namen der Lampen-Links an die Namen aus der Hue-App an (eigene Hue-Lampen, Name aus Hue-Lampen ab v7).
// v35: Bridge-Szene abrufen: meldet die Bridge nur „Lampe ohne Funkverbindung“ (stromlos), gilt der Abruf als gelungen (Adapter v23) –
//      vorher fiel dann der ganze Raum auf Einzelbefehle zurück.
// v34: Einrichten – bei doppelten Links bleibt der, der schon auf die eigene Hue-Lampe zeigt; der Modul-Link wird nicht umgestellt, sondern gelöscht.
// v33: Szene_Einrichten(ausfuehren) – „Einrichten & Aufräumen“: Modul-Links umstellen, doppelte Links zusammenführen (Einstellungen
//      bleiben), Lampe in Raum und „Neu“, doppelte Gruppen-Einträge, Links ohne Ziel, Datenreste; vorher Sicherung. Skript „Einrichten“.
// v32: Zwei Links auf DIESELBE Lampe (z. B. noch ein Link auf das Hue-Modul neben dem auf die eigene Hue-Lampe) – vorher bekam die
//      Lampe zwei verschiedene Befehle (Hin- und Herschalten, falscher Endwert, Bridge-Szene „Duplicate target“). Jetzt bekommen beide
//      den Wert des ersten Links, gesendet wird einmal; Hinweis unter Meldungen › Zu tun nennt die beiden Links (SZ_doppelte).
// v31: Nach der Umstellung verlinkt „Von der Bridge lesen“ nur noch EIGENE Gruppen automatisch (Hue-Räume, alle Lampen in einem Raum
//      der Lichtsteuerung, Raum ohne Gruppe) – die Gruppen-Instanzen des Moduls werden nicht mehr angefasst; übliche Fälle ohne Meldung.
// v30: Szene_HueUmstellen – Räume (und Nachtlicht/Ausnahmen/Haus-Gruppe) per Knopf von Instanzen des Hue-Moduls auf die eigenen
//      Hue-Lampen/-Gruppen umstellen (Link-Ziele, Link-IDs bleiben) und zurück; alte Ziele in LS_HueUmzug.
// v29: Eigene Hue-Lampen/-Gruppen (Adapter v20): Kennungen über Licht_HueKennung; „Von der Bridge lesen“ nimmt die Mitglieder eigener
//      Gruppen direkt aus der Zuordnung (ohne PHUE_*), Lampentypen eigener Lampen kommen aus der Bridge.
// v28: Meldungen über LA_meldung (Adapter v16) – Hinweise nicht mehr im Meldungsfenster, nur Fehler.

// v42: „Schalter & Sensoren“ zeigt nur Schalter und Bewegungsmelder – reine Sensoren (Kontakt/Sabotage, Hue-Lampen v14) haben keine Belegung.
// v41: Stufe A – ist die Ablage „Struktur“ aktiv (Adapter v28), arbeiten Räume, Bereiche, Lampen-Zuordnung, Nachtlicht/Ausnahmen/Rückkehr,
//      Hue-Gruppen der Räume und Einrichten mit ihr statt mit Kategorien/Links (Funktionen SZ_s…). Namen über LA_name.
// v40: Nach dem Senden (Einzelbefehle, Gruppen, Bridge-Szene) bekommen die Raumkacheln die Zielwerte (LA_sollMelden, Adapter v27).
// v39: Läuft auch im Modul IPSLight (Adapter v25): dort lädt das Modul die Bibliotheken selbst, „Hue-Lampen einrichten“ über LA_dienst.
const SZ_SPERRE_SEK = 7200;   // Standard für die manuelle Sperre: 2 Stunden (pro Raum in der Verwaltung einstellbar)

// ================= Speicher =================
function SZ_daten(?array $neu = null): array
{
    if ($neu !== null) { SZ_bridgeAbgleichPlanen(); return LA_json('LS_Szenen', 'Szenen (intern)', $neu); }
    $d = LA_json('LS_Szenen', 'Szenen (intern)');
    if (!isset($d['vorlagen'])) {
        $d = ['vorlagen' => [
                ['id' => 't-hell',  'name' => 'Hell',       'bri' => 100, 'ct' => 4000, 'color' => null, 'nacht' => false, 'haus' => true],
                ['id' => 't-nacht', 'name' => 'Nachtlicht', 'bri' => 5,   'ct' => 2200, 'color' => null, 'nacht' => true,  'haus' => false],
              ],
              'anpassungen' => [], 'raumszenen' => [], 'reihenfolge' => []];
        LA_json('LS_Szenen', 'Szenen (intern)', $d);
    }
    foreach (['anpassungen', 'raumszenen', 'reihenfolge', 'hausszenen'] as $k) if (!isset($d[$k]) || !is_array($d[$k])) $d[$k] = [];
    if (empty($d['v2'])) { $d = SZ_migrieren($d); LA_json('LS_Szenen', 'Szenen (intern)', $d); }
    foreach ($d['vorlagen'] as &$t) { $t += ['raeume' => null, 'rest' => 'keep']; }
    unset($t);
    return $d;
}
// Einmalige Umstellung auf „eine Art Szene“ (Szenen-Editor):
// Raumszenen und zusammengesetzte Hausszenen werden zu Szenen mit Raumauswahl und „Lampen einzeln“.
// Die Kennungen bleiben erhalten (aktive Szene, Reihenfolge, Automatik zeigen weiter richtig). Sicherung unter „backup_v1“.
function SZ_migrieren(array $d): array
{
    $d['backup_v1'] = array_diff_key($d, ['backup_v1' => 1]);
    $raeume = Szene_Raeume();
    $voll = function (int $rid, array $lampen): array {                 // alle Lampen des Raums, Unbekanntes = aus
        $e = []; foreach (SZ_lampenImRaum($rid) as $id) $e[$id] = SZ_eintrag((array)($lampen[$id] ?? $lampen[(string)$id] ?? ['mode' => 'off'])); return $e;
    };
    $basis = function (array $lampen): array {                          // Grundlicht aus den Lampen ableiten
        $on = array_filter($lampen, fn($x) => ($x['mode'] ?? '') === 'on');
        $bri = $on ? (int)round(array_sum(array_map(fn($x) => (int)($x['bri'] ?? 60), $on)) / count($on)) : 40;
        $ct = 2700; foreach ($on as $x) if (isset($x['ct'])) { $ct = (int)$x['ct']; break; }
        return ['bri' => max(1, $bri), 'ct' => $ct];
    };
    $vorlagenEintraege = function (int $rid, string $tid) use ($d, $voll): ?array {
        foreach ($d['vorlagen'] as $t) if ($t['id'] === $tid) {
            if (isset($d['anpassungen'][$rid][$tid])) return $voll($rid, $d['anpassungen'][$rid][$tid]);
            $e = []; foreach (SZ_lampenImRaum($rid) as $id) $e[$id] = ['mode' => 'on', 'bri' => $t['bri'], 'ct' => $t['ct'], 'color' => $t['color']];
            return $e;
        }
        foreach ($d['raumszenen'][$rid] ?? [] as $x) if ($x['id'] === $tid) return $voll($rid, (array)$x['lampen']);
        return null;
    };
    $namen = array_map(fn($t) => mb_strtolower($t['name']), $d['vorlagen']);
    $neuName = function (string $n) use (&$namen): string {
        $b = $n; $i = 2;
        while (in_array(mb_strtolower($n), $namen, true)) { $n = mb_substr($b, 0, 20) . ' ' . $i; $i++; }
        $namen[] = mb_strtolower($n);
        return $n;
    };
    $umbenannt = [];                                                      // alte Kennung -> neue Kennung
    $neu = []; $anp = $d['anpassungen'];

    // 1. Zusammengesetzte Hausszenen
    foreach ($d['hausszenen'] as $h) {
        $rest = ($h['rest'] ?? 'keep') === 'aus' ? 'aus' : 'keep';
        $rs = []; $l = [];
        foreach (array_keys($raeume) as $rid) {
            $v = (string)(((array)$h['raeume'])[$rid] ?? ((array)$h['raeume'])[(string)$rid] ?? $rest);
            if ($v === 'keep' || ($v === 'aus' && $rest === 'aus')) continue;
            $e = $v === 'aus' ? array_fill_keys(SZ_lampenImRaum($rid), ['mode' => 'off']) : $vorlagenEintraege($rid, $v);
            if ($e === null) continue;
            $rs[] = $rid; $anp[$rid][$h['id']] = $e; $l += $e;
        }
        if (!$rs) continue;
        $neu[] = ['id' => $h['id'], 'name' => $neuName($h['name']), 'color' => null, 'nacht' => false, 'haus' => true, 'raeume' => $rs, 'rest' => $rest] + $basis($l);
    }
    // 2. Raumszenen – gleicher Name in mehreren Räumen wird eine Szene
    $gruppen = [];
    foreach ($d['raumszenen'] as $rid => $liste) foreach ($liste as $x) $gruppen[mb_strtolower($x['name'])][] = [(int)$rid, $x];
    foreach ($gruppen as $g) {
        $id = $g[0][1]['id']; $rs = []; $l = [];
        foreach ($g as [$rid, $x]) {
            if (!isset($raeume[$rid])) continue;
            $e = $voll($rid, (array)$x['lampen']);
            $rs[] = $rid; $anp[$rid][$id] = $e; $l += $e;
            if ($x['id'] !== $id) $umbenannt[$rid][$x['id']] = $id;
        }
        if (!$rs) continue;
        $neu[] = ['id' => $id, 'name' => $neuName($g[0][1]['name']), 'color' => null, 'nacht' => false, 'haus' => false, 'raeume' => $rs, 'rest' => 'keep'] + $basis($l);
    }
    foreach ($umbenannt as $rid => $map) {
        $d['reihenfolge'][$rid] = array_values(array_unique(array_map(fn($x) => $map[$x] ?? $x, $d['reihenfolge'][$rid] ?? [])));
    }
    $z = LA_json('LS_Zustand', 'Zustand (intern)');
    foreach ($umbenannt as $rid => $map) if (isset($z[$rid]['aktiv'], $map[$z[$rid]['aktiv']])) $z[$rid]['aktiv'] = $map[$z[$rid]['aktiv']];
    LA_json('LS_Zustand', 'Zustand (intern)', $z);

    foreach ($d['vorlagen'] as &$t) $t += ['raeume' => null, 'rest' => 'keep'];
    unset($t);
    $d['vorlagen'] = array_merge($d['vorlagen'], $neu);
    $d['anpassungen'] = $anp; $d['raumszenen'] = []; $d['hausszenen'] = []; $d['v2'] = true;
    return $d;
}
function SZ_zustand(?array $neu = null): array
{
    return LA_json('LS_Zustand', 'Zustand (intern)', $neu);
}
function SZ_neueId(string $praefix): string
{
    return $praefix . '-' . substr(md5(uniqid('', true)), 0, 8);
}

// Namen, Eltern und Gerät einer Nummer der Ablage „Struktur“ (Bereich, Raum, Lampe)
function SZ_name(int $id): string { return LA_name($id); }
function SZ_eltern(int $id): int { return LA_eltern($id); }
function SZ_ziel(int $lampe): int { return LA_ziel($lampe); }

// ================= Gruppen "Nachtlicht", "Ausnahmen", "Rückkehr" (Listen in der Struktur) =================
function SZ_gruppenLampen(string $teil): array
{
    $kat = Licht_Katalog();
    return array_values(array_filter(array_map('intval', (array)(LA_strukturCache()[$teil] ?? [])), fn($id) => isset($kat[$id])));
}
function Szene_Nachtlichter(): array { return SZ_gruppenLampen('nachtlicht'); }
function Szene_Ausnahmen(): array    { return SZ_gruppenLampen('ausnahmen'); }
function Szene_Rueckkehr(): array    { return SZ_gruppenLampen('rueckkehr'); }

// ================= Räume =================
function Szene_Raeume(): array
{
    static $r = null, $stand = null;
    if ($r !== null && $stand === ($GLOBALS['LS_DATEN_STAND'] ?? 0)) return $r;   // v41: neu, sobald LA_daten neu geladen hat
    $stand = $GLOBALS['LS_DATEN_STAND'] ?? 0;
    $r = [];
    foreach (Licht_Katalog() as $id => $l) {
        $rid = $l['raum'];
        if (!$rid) continue;
        if (!isset($r[$rid])) $r[$rid] = ['id' => $rid, 'name' => SZ_name($rid), 'bereich' => $l['bereich'], 'lampen' => []];   // v41: LA_name
        $r[$rid]['lampen'][] = $id;
    }
    return $r;
}
function SZ_lampenImRaum(int $raum): array
{
    return Szene_Raeume()[$raum]['lampen'] ?? [];
}
function SZ_ohneHaus(int $raum): bool
{
    $liste = array_map('intval', Licht_Konfig()['ohne_hausszenen'] ?? []);
    for ($id = $raum; $id > 0; $id = SZ_eltern($id)) {                       // v41: Raum → Bereich auch in der Struktur
        if (in_array($id, $liste, true)) return true;
    }
    return false;
}

// ================= Szenen finden und auflösen =================
function SZ_vorlage(string $id): ?array
{
    foreach (SZ_daten()['vorlagen'] as $t) if ($t['id'] === $id) return $t;
    return null;
}
// Gilt eine Szene in diesem Raum? (raeume = null: in allen Räumen)
function SZ_gilt(array $t, int $raum): bool
{
    return !isset($t['raeume']) || $t['raeume'] === null || in_array($raum, array_map('intval', (array)$t['raeume']), true);
}
function SZ_raumszene(int $raum, string $id): ?array
{
    foreach (SZ_daten()['raumszenen'][$raum] ?? [] as $s) if ($s['id'] === $id) return $s;
    return null;
}
// Name oder ID -> ID (oder null)
function SZ_finde(int $raum, string $szene): ?string
{
    $n = mb_strtolower(trim($szene));
    if ($n === 'aus') return 'aus';
    $d = SZ_daten();
    foreach ($d['vorlagen'] as $t) if ($t['id'] === $szene || mb_strtolower($t['name']) === $n) return $t['id'];
    foreach ($d['raumszenen'][$raum] ?? [] as $s) if ($s['id'] === $szene || mb_strtolower($s['name']) === $n) return $s['id'];
    return null;
}
// Sollzustand je Lampe eines Raums: [Lampe => ['mode'=>on|off|keep, 'bri', 'ct', 'color', 'effekt']]
function SZ_eintraege(int $raum, string $szene): ?array
{
    $lampen = SZ_lampenImRaum($raum);
    if ($szene === 'aus') return array_fill_keys($lampen, ['mode' => 'off']);
    $d = SZ_daten();

    $t = SZ_vorlage($szene);
    if ($t) {
        if (!SZ_gilt($t, $raum)) return null;                              // Szene gibt es in diesem Raum nicht
        $anp = $d['anpassungen'][$raum][$szene] ?? [];
        $nacht = [];
        if ($t['nacht']) {
            $nacht = array_values(array_intersect($lampen, Szene_Nachtlichter()));
            if (!$nacht) {                                               // kein Nachtlicht im Raum -> erste dimmbare Lampe
                foreach ($lampen as $id) if (in_array('dimmen', Licht_Katalog()[$id]['caps'])) { $nacht = [$id]; break; }
            }
        }
        $e = [];
        foreach ($lampen as $id) {
            if (isset($anp[$id])) { $e[$id] = $anp[$id]; continue; }
            $an = !$t['nacht'] || in_array($id, $nacht);
            $e[$id] = $an ? ['mode' => 'on', 'bri' => $t['bri'], 'ct' => $t['ct'], 'color' => $t['color']] : ['mode' => 'off'];
        }
        return $e;
    }

    $s = SZ_raumszene($raum, $szene);
    if (!$s) return null;
    $e = [];
    foreach ($lampen as $id) $e[$id] = $s['lampen'][$id] ?? ['mode' => 'off'];   // exklusiv: Unbekanntes geht aus
    return $e;
}
// Eintrag -> Soll für Licht_Set (null = unverändert lassen)
function SZ_soll(array $e): ?array
{
    $mode = $e['mode'] ?? 'on';
    if ($mode === 'keep') return null;
    if ($mode === 'off')  return ['on' => false];
    $s = ['on' => true];
    if (isset($e['bri'])) $s['bri'] = (int)$e['bri'];
    if (isset($e['effekt']) && $e['effekt'] !== '' && $e['effekt'] !== null) $s['effekt'] = $e['effekt'];
    elseif (!empty($e['color'])) $s['color'] = $e['color'];
    elseif (isset($e['ct']))     $s['ct'] = (int)$e['ct'];
    return $s;
}

// ================= Eingaben prüfen =================
function SZ_eintrag(array $e): array
{
    $m = in_array($e['mode'] ?? '', ['on', 'off', 'keep'], true) ? $e['mode'] : 'off';
    if ($m !== 'on') return ['mode' => $m];
    $o = ['mode' => 'on'];
    if (isset($e['bri'])) $o['bri'] = max(1, min(100, (int)$e['bri']));
    if (isset($e['effekt']) && is_scalar($e['effekt']) && $e['effekt'] !== '') $o['effekt'] = $e['effekt'];
    elseif (!empty($e['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$e['color'])) $o['color'] = strtoupper($e['color']);
    elseif (isset($e['ct'])) $o['ct'] = max(2000, min(6500, (int)$e['ct']));
    return $o;
}
function SZ_lampenPruefen(int $raum, array $lampen): array
{
    $erg = [];
    foreach (SZ_lampenImRaum($raum) as $id) {
        $erg[$id] = SZ_eintrag((array)($lampen[$id] ?? $lampen[(string)$id] ?? ['mode' => 'off']));
    }
    return $erg;
}
// Liefert eine Fehlermeldung oder null
function SZ_nameFrei(string $name, int $raum, ?string $ausser, bool $istVorlage): ?string
{
    $name = trim($name);
    $n = mb_strtolower($name);
    if ($n === '') return 'Bitte einen Namen angeben';
    if (mb_strlen($name) > 24) return 'Der Name ist zu lang (höchstens 24 Zeichen)';
    if (in_array($n, ['aus', 'benutzerdefiniert'], true)) return "„{$name}“ ist reserviert";
    $d = SZ_daten();
    foreach ($d['vorlagen'] as $t) {
        if ($t['id'] !== $ausser && mb_strtolower($t['name']) === $n) return "„{$name}“ gibt es schon als Szene";
    }
    foreach ($d['hausszenen'] ?? [] as $h) {
        if ($h['id'] !== $ausser && mb_strtolower($h['name']) === $n) return "„{$name}“ gibt es schon als Szene";
    }
    $raeume = $istVorlage ? array_keys($d['raumszenen']) : [$raum];
    foreach ($raeume as $r) {
        foreach ($d['raumszenen'][$r] ?? [] as $s) {
            if ($s['id'] !== $ausser && mb_strtolower($s['name']) === $n) return "„{$name}“ gibt es schon als Szene";
        }
    }
    return null;
}

// ================= Ausführen (mit Hue-Gruppen) =================
function SZ_ausfuehren(array $eintraege): array
{
    $kat = Licht_Katalog();
    $bericht = ['gruppen' => [], 'einzeln' => 0, 'gelernt' => []];

    $offen = [];
    foreach ($eintraege as $id => $e) {
        $s = SZ_soll($e);
        if ($s === null || !isset($kat[$id])) continue;
        // Lampe ohne Farbe (z. B. Hue White Ambiance): statt der Farbe den Weißton der Szene verwenden.
        // Wichtig auch für Hue-Gruppen: Gemischte Räume werden dann nicht mit EINEM Farbbefehl geschaltet.
        if (isset($s['color']) && !in_array('farbe', $kat[$id]['caps'], true)) {
            unset($s['color']);
            if (isset($e['ct']) && in_array('weißton', $kat[$id]['caps'], true)) $s['ct'] = (int)$e['ct'];
        }
        $offen[$id] = $s;
    }
    // v32: zwei Links auf dieselbe Lampe → beide bekommen den Wert des ersten, gesendet wird nur einmal
    $doppelt = SZ_doppelte(array_keys($offen), $kat);
    foreach ($doppelt as $id => $erst) $offen[$id] = $offen[$erst];

    $mit = Licht_GruppenMitglieder();
    $gruppen = [];
    foreach (Licht_RaumGruppen() as $gs) foreach ($gs as $g) $gruppen[$g] = true;
    if (Licht_HausGruppe()) $gruppen[Licht_HausGruppe()] = true;
    $kand = [];
    foreach (array_keys($gruppen) as $g) {
        $m = array_map('intval', $mit[(string)$g] ?? $mit[$g] ?? []);
        if (count($m) >= 2) $kand[$g] = $m;
    }
    uasort($kand, fn($a, $b) => count($b) <=> count($a));
    $alleSoll = $offen;                                                    // für die Sollwert-Kontrolle

    $hue = array_keys(array_filter($kat, fn($l) => $l['sys'] === 'Hue' && $l['typ'] === 'geraet'));
    $vorher = [];
    if ($kand) foreach ($hue as $id) $vorher[$id] = Licht_Get($id);
    // v27: keine Wartesekunde mehr vor dem Senden (kostete bei jedem Gruppenbefehl 1 s). „Geändert“ zählt erst ab der nächsten
    // vollen Sekunde (IP-Symcon speichert die Änderungszeit nur sekundengenau); wer in derselben Sekunde reagiert, wird in
    // SZ_lernen über den tatsächlichen Zustand erkannt (SZ_passt). Eine fremde Lampe, die in dieser Sekunde reagiert, bleibt unerkannt.
    $t0 = time() + 1;

    $gesendet = [];
    foreach ($kand as $g => $m) {
        if (count(array_intersect($m, array_keys($offen))) !== count($m)) continue;
        $key = json_encode($offen[$m[0]]);
        foreach ($m as $id) if (json_encode($offen[$id]) !== $key) continue 2;
        $soll = $offen[$m[0]];
        Licht_GruppeSet($g, $soll);
        foreach ($m as $id) { Licht_Merke($id, $soll); unset($offen[$id]); }
        $gesendet[$g] = $m;
        $bericht['gruppen'][$g] = count($m);
    }

    foreach ($offen as $id => $s) {
        if (isset($doppelt[$id])) { Licht_Merke($id, $s); continue; }      // v32: dieselbe Lampe wie ein anderer Link
        Licht_Set($id, $s); $bericht['einzeln']++;
    }
    $tSend = microtime(true);
    if (function_exists('LA_sollMelden')) LA_sollMelden($alleSoll);       // v40: Raumkacheln zeigen sofort die Zielwerte

    $pruef = ['gesendet' => $gesendet, 'eintraege' => $eintraege, 'vorher' => $vorher, 't0' => $t0, 'hue' => $hue,
              'einzeln' => array_keys($offen), 'soll' => $alleSoll, 'tSend' => $tSend];
    // v25: Wer nicht warten will (Auslöser), lässt die Nachprüfung in einem eigenen Lauf erledigen
    if (is_callable($GLOBALS['SZ_HINTERGRUND'] ?? null)) { ($GLOBALS['SZ_HINTERGRUND'])($pruef); return $bericht; }
    return $bericht + Szene_Nachpruefen($pruef);
}
// Nachprüfung nach dem Schalten: Hue-Gruppen (wer hat nicht reagiert?) und „Befehl übernommen?“
function Szene_Nachpruefen(array $p): array
{
    $erg = ['gelernt' => []]; $tSend = (float)$p['tSend']; $soll = (array)$p['soll'];
    if (!empty($p['gesendet'])) {
        $nach = [];
        $erg['gelernt'] = SZ_lernen((array)$p['gesendet'], (array)$p['eintraege'], (array)$p['vorher'], (int)$p['t0'], (array)$p['hue'], (array)$p['einzeln'], $nach, $tSend);
        if ($nach) {
            // v48: wer inzwischen von woanders einen neueren Befehl bekam, wird nicht mehr geprüft (nachgeschaltete zählen nicht)
            foreach (array_keys($soll) as $id) if (!in_array($id, $nach) && SZ_neuerBefehl((int)$id, $tSend)) unset($soll[$id]);
            $tSend = microtime(true);                                     // nachgeschaltete Lampen brauchen wieder etwas Zeit
        }
    }
    $erg['kontrolle'] = SZ_kontrolle($soll, $tSend);
    return $erg;
}

// v48: Hat die Lampe nach $seit (Zeitpunkt des geprüften Befehls) einen neueren Befehl bekommen (Taste, Oberfläche, Automatik …)?
// Dann gilt der alte Sollwert nicht mehr – die neue Nachprüfung kümmert sich darum.
function SZ_neuerBefehl(int $id, float $seit): bool
{
    return $seit > 0 && function_exists('Licht_BefehlSeit') && Licht_BefehlSeit($id) > $seit;
}

function SZ_lernen(array $gesendet, array $eintraege, array $vorher, int $t0, array $hue, array $einzeln, &$nach = null, float $tSend = 0): array
{
    $nach = [];
    IPS_Sleep(3000);
    $frisch = function_exists('Licht_HueFrisch') && !SZ_bridgeWeg();   // v47: Zustand direkt von der Bridge (nicht nach Verbindungsfehler im Lauf)
    if ($frisch) Licht_HueFrisch();
    $kat  = Licht_Katalog();
    $auff = SZ_auff();
    $meld = [];

    $geaendert = [];
    foreach ($hue as $id) {
        foreach (['schalten', 'dimmen'] as $r) {
            if (isset($kat[$id]['vars'][$r]) && IPS_GetVariable($kat[$id]['vars'][$r])['VariableChanged'] >= $t0) { $geaendert[$id] = true; break; }
        }
    }
    $alleMitglieder = $gesendet ? array_merge(...array_values($gesendet)) : [];
    // v25: zweiter Blick – wer noch nicht reagiert hat und auch noch nicht passt, bekommt 3 s mehr
    $offenM = [];
    foreach ($gesendet as $g => $m) foreach ($m as $id) {
        $s = SZ_soll($eintraege[$id] ?? []);
        if ($s && !isset($geaendert[$id]) && !SZ_passt($s, Licht_Get($id), SZ_toleranz($kat[$id] ?? []))) $offenM[$id] = true;
    }
    if ($offenM) {
        IPS_Sleep(3000);
        if ($frisch) Licht_HueFrisch();
        foreach (array_keys($offenM) as $id) {
            foreach (['schalten', 'dimmen'] as $r)
                if (isset($kat[$id]['vars'][$r]) && IPS_GetVariable($kat[$id]['vars'][$r])['VariableChanged'] >= $t0) { $geaendert[$id] = true; break; }
        }
    }

    // 1. Mitglied hat nicht reagiert (z. B. stromlos): einzeln nachschalten und als Auffälligkeit merken.
    //    Die Zuordnung wird NICHT automatisch geändert – das entscheidest du in der Verwaltung.
    foreach ($gesendet as $g => $m) {
        foreach ($m as $id) {
            $s = SZ_soll($eintraege[$id]); $v = $vorher[$id] ?? null;
            if (!$s || !$v) continue;
            if (($v['erreichbar'] ?? null) === false) continue;                  // laut Bridge ohne Verbindung (stromlos) – nicht melden, nicht nachschalten
            $erwartet = $s['on'] !== $v['on'] || ($s['on'] && isset($s['bri']) && abs(($v['bri'] ?? 0) - $s['bri']) > 1);
            if (!$erwartet) continue;
            if (SZ_neuerBefehl((int)$id, $tSend)) continue;                    // v48: inzwischen anders geschaltet – nicht melden, NICHT nachschalten
            $k = $g . ':' . $id;
            if (isset($geaendert[$id]) || SZ_passt($s, Licht_Get($id), SZ_toleranz($kat[$id] ?? []))) { unset($auff['reagiert'][$k]); continue; }   // reagiert (wieder) -> Hinweis weg
            Licht_Set($id, $s);
            $nach[] = $id;
            if (isset($auff['stumm'][$id])) continue;                             // Meldungen für diese Lampe ausgeschaltet
            $n = ($auff['reagiert'][$k]['anzahl'] ?? 0) + 1;
            $auff['reagiert'][$k] = ['lampe' => $id, 'gruppe' => $g, 'anzahl' => $n, 'zuletzt' => time()];
            if ($n === 2) $meld[] = '„' . ($kat[$id]['name'] ?? $id) . '“ hat zweimal in Folge nicht auf die Hue-Gruppe „' . SZ_name((int)$g) . '“ reagiert (stromlos?)';
        }
    }

    // 2. Lampe außerhalb der Gruppe hat reagiert: zurücksetzen und als Auffälligkeit merken
    $extra = array_values(array_diff(array_keys($geaendert), $alleMitglieder, $einzeln));
    $extra = SZ_extraEcht($extra, $gesendet, $eintraege, $t0, $kat);   // v46: nur, was wirklich nach dem Gruppenbefehl aussieht
    foreach ($extra as $id) {
        $v = $vorher[$id];
        if (!$v['on']) Licht_Set($id, ['on' => false]);
        else {
            $zur = ['on' => true, 'bri' => $v['bri'] ?? 50];
            if ($v['modus'] === 'farbe' && $v['color']) $zur['color'] = $v['color']; elseif ($v['ct']) $zur['ct'] = $v['ct'];
            Licht_Set($id, $zur);
        }
        if (count($gesendet) === 1) {
            $g = array_key_first($gesendet);
            $auff['extra'][$g . ':' . $id] = ['lampe' => $id, 'gruppe' => $g, 'zuletzt' => time()];
            $meld[] = '„' . ($kat[$id]['name'] ?? $id) . '“ hat auf die Hue-Gruppe „' . SZ_name((int)$g) . '“ reagiert, gehört aber nicht dazu';
        } else {
            $meld[] = '„' . ($kat[$id]['name'] ?? $id) . '“ hat unerwartet auf einen Gruppenbefehl reagiert – bitte unter Verwaltung › Hue-Gruppen „Von der Bridge lesen“ ausführen';
        }
    }

    if ($frisch) Licht_HueFrisch(false);
    SZ_auff($auff);
    foreach ($meld as $m) LA_meldung('Szenen', $m, 'hinweis');
    return $meld;
}

// v46: Von den Lampen außerhalb der Gruppe, die sich seit dem Gruppenbefehl verändert haben, nur die, die wirklich darauf reagiert haben
// können: Sie haben jetzt den Zustand einer eingeschalteten Gruppe (an + Helligkeit) und die Lichtsteuerung hat sie seit t0 nicht selbst
// geschaltet. Alles andere wurde gleichzeitig woanders geschaltet (Taste, Melder, Oberfläche, Hue-App …) und bleibt, wie es ist.
// Gruppenbefehle „aus“ prüfen das nicht: Eine Lampe, die gleichzeitig woanders ausgeschaltet wurde, ist davon nicht zu unterscheiden.
function SZ_extraEcht(array $extra, array $gesendet, array $eintraege, int $t0, array $kat): array
{
    if (!$extra) return [];
    $ziele = [];
    foreach ($gesendet as $g => $m) {
        $s = $m ? SZ_soll($eintraege[$m[0]] ?? []) : null;
        if ($s && ($s['on'] ?? true)) $ziele[] = $s;
    }
    if (!$ziele) return [];
    $sp = LA_speicher(); $echt = [];
    foreach ($extra as $id) {
        if ((int)($sp[(string)$id]['t'] ?? 0) >= $t0) continue;          // selbst geschaltet (anderer Lauf, z. B. zweite Taste)
        if ((float)($sp[(string)$id]['b'] ?? 0) >= $t0 - 1) continue;    // v48: dto., jeder Befehl seit dem Gruppenbefehl
        $ist = Licht_Get($id);
        if (!$ist || !($ist['on'] ?? false)) continue;
        foreach ($ziele as $s) {
            if (SZ_passt($s, $ist, SZ_toleranz($kat[$id] ?? []))) { $echt[] = $id; break; }
        }
    }
    return $echt;
}

// ================= Sollwert-Kontrolle =================
function SZ_sollText(array $s): string
{
    if (!($s['on'] ?? true)) return 'aus';
    return 'an' . (isset($s['bri']) && $s['bri'] !== null ? ', ' . (int)$s['bri'] . ' %' : '');
}
function SZ_passt(array $s, array $ist, int $tol = 3): bool
{
    if (!$ist) return true;
    $sollAn = (bool)($s['on'] ?? true);
    if ($sollAn !== (bool)$ist['on']) return false;
    if ($sollAn && isset($s['bri']) && $ist['bri'] !== null && abs($ist['bri'] - (int)$s['bri']) > $tol) return false;
    return true;
}
// v25: erlaubte Abweichung der Helligkeit (Prozentpunkte). Mindestens 3; grobe Dimm-Stufen (kleiner Wertebereich oder
// Schrittweite im Profil) entsprechend mehr; Farbkanal ohne eigene Helligkeit 5 (Helligkeit wird aus der Farbe zurückgerechnet).
function SZ_toleranz(array $l): int
{
    $vars = $l['vars'] ?? [];
    if (empty($vars['dimmen'])) return isset($vars['farbe']) ? 5 : 3;
    $v = (int)$vars['dimmen']; $tol = 3;
    [$min, $max] = LA_bereich($v); $r = $max - $min;
    if ($r > 0 && $r <= 50) $tol = max($tol, (int)ceil(100 / $r) + 1);
    $p = LA_profil(IPS_GetVariable($v));
    if ($p !== '' && IPS_VariableProfileExists($p) && $r > 0) {
        $st = (float)(IPS_GetVariableProfile($p)['StepSize'] ?? 0);
        if ($st > 0) $tol = max($tol, (int)ceil($st / $r * 100) + 1);
    }
    return min($tol, 15);
}
// Prüft einige Sekunden nach dem Senden, ob die Lampen den Befehl übernommen haben.
// Govee wird ausgelassen (Status kommt nur verzögert per Polling).
function SZ_kontrolle(array $sollListe, float $tSend): array
{
    $kat = Licht_Katalog();
    $pruef = [];
    foreach ($sollListe as $id => $s) if (isset($kat[$id]) && $kat[$id]['sys'] !== 'Govee') $pruef[$id] = $s;
    if (!$pruef) return [];
    // v25: Wartezeit 4 s + weicher Übergang, danach zweiter Blick nach weiteren 3 s (868-Funk u. ä. ist langsam)
    // v26: Übergang je Lampe vom Adapter (Hue und RGBW-868-Streifen)
    $ueb = 0;
    foreach (array_keys($pruef) as $id)
        $ueb = max($ueb, function_exists('Licht_Uebergang') ? Licht_Uebergang((int)$id) : ($kat[$id]['sys'] === 'Hue' ? (int)(SZ_einst()['_uebergang'] ?? 400) / 1000 : 0));
    $rest = $tSend + 4 + $ueb - microtime(true);
    if ($rest > 0) IPS_Sleep((int)($rest * 1000));
    $frisch = function_exists('Licht_HueFrisch') && !SZ_bridgeWeg();   // v47: Zustand direkt von der Bridge (nicht nach Verbindungsfehler im Lauf)
    if ($frisch) Licht_HueFrisch();
    $falsch = [];
    foreach ($pruef as $id => $s) {
        $ist = Licht_Get($id);
        if (($ist['erreichbar'] ?? null) !== false && !SZ_passt($s, $ist, SZ_toleranz($kat[$id]))) $falsch[$id] = true;
    }
    if ($falsch) { IPS_Sleep(3000); if ($frisch) Licht_HueFrisch(); }

    $auff = SZ_auff(); $meld = [];
    foreach ($pruef as $id => $s) {
        if (isset($auff['stumm'][$id])) continue;                             // Meldungen für diese Lampe ausgeschaltet
        if (!isset($falsch[$id])) { unset($auff['befehl'][$id]); continue; }
        if (SZ_neuerBefehl((int)$id, $tSend)) continue;                       // v48: inzwischen neuer Befehl – nicht zählen, eigene Nachprüfung folgt
        if (function_exists('Licht_Nachtragen')) Licht_Nachtragen((int)$id);   // v26: nach PJ_DimRGBW ggf. Zielwert selbst eintragen
        $ist = Licht_Get($id);
        if (($ist['erreichbar'] ?? null) === false) continue;                 // laut Bridge ohne Verbindung – wird schon in der Oberfläche angezeigt
        if (SZ_passt($s, $ist, SZ_toleranz($kat[$id]))) { unset($auff['befehl'][$id]); continue; }
        $n = ($auff['befehl'][$id]['anzahl'] ?? 0) + 1;                      // v25: gemeldet wird erst beim 2. Mal in Folge
        $auff['befehl'][$id] = ['lampe' => $id, 'anzahl' => $n, 'zuletzt' => time(),
                                'soll' => SZ_sollText($s), 'ist' => SZ_sollText(['on' => $ist['on'], 'bri' => $ist['bri']])];
        if ($n === 2) $meld[] = '„' . $kat[$id]['name'] . '“ hat zweimal in Folge einen Befehl nicht übernommen (stromlos?)';
    }
    if ($frisch) Licht_HueFrisch(false);
    SZ_auff($auff);
    foreach ($meld as $m) LA_meldung('Szenen', $m, 'hinweis');
    return $meld;
}
// Lampen mit offener Auffälligkeit (für den Hinweis in der Oberfläche)
function Szene_ProblemLampen(): array
{
    $a = SZ_auff(); $ids = [];
    foreach ($a['befehl'] as $x) if (($x['anzahl'] ?? 1) >= 2) $ids[(int)$x['lampe']] = true;
    foreach ($a['reagiert'] as $x) if (($x['anzahl'] ?? 1) >= 2) $ids[(int)$x['lampe']] = true;
    foreach (array_keys($a['stumm']) as $l) unset($ids[(int)$l]);
    return $ids;
}

// ================= Zustand & Sperre =================
// v22: Wird ein Raum mit laufender Szene von Hand verändert ('manuell'), merkt sich der Zustand diese Szene als 'vorher'
// (für „Nach der Pause: zurück“). Weitere Handänderungen behalten das ursprüngliche 'vorher'.
function SZ_setzeZustand(int $raum, string $aktiv, ?int $sperreBis): void
{
    $z = SZ_zustand(); $alt = $z[$raum] ?? [];
    $neu = ['aktiv' => $aktiv, 'sperre_bis' => $sperreBis, 't' => time()];
    if (!empty($alt['besuch'])) $neu['besuch'] = true;                    // v23: Besuch bleibt, bis er beendet wird
    if ($aktiv === 'manuell') {
        $v = ($alt['aktiv'] ?? '') === 'manuell' ? ($alt['vorher'] ?? null) : ($alt['aktiv'] ?? null);
        if (is_string($v) && $v !== '' && !in_array($v, ['aus', 'manuell'], true)) $neu['vorher'] = $v;
    }
    $z[$raum] = $neu;
    SZ_zustand($z);
}
// „vorher“ vergessen (Rückfall erledigt oder nicht mehr möglich)
function SZ_vorherWeg(int $raum): void
{
    $z = SZ_zustand();
    if (isset($z[$raum]['vorher'])) { unset($z[$raum]['vorher']); SZ_zustand($z); }
}
function Szene_Zustand(int $raum): array
{
    $z = SZ_zustand()[$raum] ?? ['aktiv' => 'aus', 'sperre_bis' => null];
    $aktiv = $z['aktiv'] ?? 'aus';
    $name = $aktiv === 'aus' ? 'Aus' : ($aktiv === 'manuell' ? 'Benutzerdefiniert'
          : (SZ_vorlage($aktiv)['name'] ?? SZ_raumszene($raum, $aktiv)['name'] ?? 'Benutzerdefiniert'));
    $bis = $z['sperre_bis'] ?? null;
    return ['aktiv' => $aktiv, 'name' => $name, 'gesperrt_bis' => ($bis && $bis > time()) ? $bis : null];
}
// Gesperrt für alles Automatische: Pause nach Handbedienung ODER Besuch (v23)
function Szene_Gesperrt(int $raum): bool
{
    return Szene_Zustand($raum)['gesperrt_bis'] !== null || SZ_besuch($raum);
}
// ================= Besuch (v23) =================
// Je Raum ein- und ausschaltbar: Automatik, Bewegungsmelder, Abwesend-Aus und automatische Gute Nacht lassen den Raum
// in Ruhe, bis der Besuch beendet wird. Schalter, Knöpfe „Alles aus“/„Gute Nacht“ und direktes Schalten wirken weiter.
function SZ_besuch(int $raum): bool
{
    return !empty(SZ_zustand()[$raum]['besuch']);
}
function Szene_Besuch(int $raum, bool $an): array
{
    if (!isset(Szene_Raeume()[$raum])) return ['fehler' => ['Raum unbekannt']];
    $z = SZ_zustand();
    $z[$raum] = ($z[$raum] ?? ['aktiv' => 'aus', 'sperre_bis' => null, 't' => time()]);
    if ($an) $z[$raum]['besuch'] = true; else unset($z[$raum]['besuch']);
    SZ_zustand($z);
    return ['ok' => true];
}
// ================= Farb-Favoriten (v23) =================
// Je 3 Farben für jede Lampe ('l:<id>'), jeden Raum ('r:<id>') und den Szenen-Editor ('_'); in LS_Einstellungen['_favoriten'].
function Szene_Favoriten(): array
{
    $f = SZ_einst()['_favoriten'] ?? [];
    return is_array($f) ? $f : [];
}
function Szene_FavoritSetzen(string $key, array $farben): array
{
    if (!preg_match('/^(_|[lr]:\d+)$/', $key)) return ['fehler' => ['Ungültiger Favorit']];
    $farben = array_values($farben);
    if (count($farben) !== 3) return ['fehler' => ['Es braucht genau 3 Farben']];
    foreach ($farben as $i => $c) { if (!preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$c)) return ['fehler' => ['Ungültige Farbe']]; $farben[$i] = strtoupper($c); }
    $e = SZ_einst(); $f = is_array($e['_favoriten'] ?? null) ? $e['_favoriten'] : [];
    $f[$key] = $farben; $e['_favoriten'] = $f; SZ_einst($e);
    return ['ok' => true];
}
function Szene_Entsperren(int $raum): void
{
    $z = SZ_zustand();
    if (isset($z[$raum])) { $z[$raum]['sperre_bis'] = null; SZ_zustand($z); }
}

// ================= Bridge-Szenen (Hue) =================
// Die Lichtsteuerung ist die Hauptstelle für Szenen. Je Szene und Raum mit verknüpfter Hue-Gruppe liegt in der
// Hue-Bridge eine Szene mit demselben Namen (sichtbar in Hue-App/iConnectHue). Erkannt wird sie an der Markierung
// metadata.appdata und an der Zuordnung in LS_BridgeSzenen ("<Szene>|<Raum>" => id, Gruppe, Fingerabdruck).
// - Nach jedem Speichern der Szenendaten: Abgleich am Ende des Laufs (anlegen / aktualisieren / löschen).
//   Beim Aktualisieren bleibt die Kennung gleich (Schalter/Widgets in der Hue-App funktionieren weiter).
// - Beim Aktivieren: je Raum EIN Abruf mit Übergangszeit – alle Hue-Lampen schalten gleichzeitig.
// - Es werden nur Szenen aus der eigenen Zuordnung verändert oder gelöscht, nie fremde.
// - Rückfall bei jedem Problem: Einzelbefehle wie bisher. Abschaltbar: Konfiguration 'hue_bridge_szenen' => false.
const SZ_MARKE = 'lichtsteuerung';

function SZ_bridgeAn(): bool
{
    return (bool)(Licht_Konfig()['hue_bridge_szenen'] ?? true) && function_exists('LA_hueAnfrage') && LA_hueBridge() && !SZ_bridgeWeg();
}
// Nach einem Verbindungsfehler im selben Lauf die Bridge nicht weiter fragen (keine langen Wartezeiten)
function SZ_bridgeWeg(?bool $setzen = null): bool
{
    static $weg = false;
    if ($setzen !== null) $weg = $setzen;
    return $weg;
}
function SZ_bridge(string $methode, string $pfad, ?array $inhalt = null): array
{
    $r = LA_hueAnfrage($methode, $pfad, $inhalt);
    if ($r['code'] === 0) SZ_bridgeWeg(true);
    return $r;
}
function SZ_bridgeMap(?array $neu = null): array { return LA_json('LS_BridgeSzenen', 'Bridge-Szenen (intern)', $neu); }

// Raum oder Zone der Bridge (für das Anlegen): 'room' | 'zone' | null
function SZ_bridgeGruppenTyp(string $rid): ?string
{
    static $typ = null;
    if ($typ === null) {
        $typ = [];
        foreach (['room', 'zone'] as $t) {
            if (SZ_bridgeWeg()) break;
            $r = SZ_bridge('GET', $t);
            foreach ($r['daten'] as $g) if (!empty($g['id'])) $typ[$g['id']] = $t;
        }
    }
    return $typ[$rid] ?? null;
}

// Wie soll die Bridge-Szene für Szene $id in Raum $raum aussehen? null = nicht abbildbar (dann Einzelbefehle).
// Liefert ['name', 'gruppe', 'aktionen', 'lampen' => [Lampe => Soll], 'h' => Fingerabdruck]
function SZ_bridgeSoll(int $raum, string $id): ?array
{
    if ($id === 'aus' || $id === 'manuell') return null;
    $gruppe = '';
    foreach ((array)(Licht_RaumGruppen()[$raum] ?? []) as $g) { $gruppe = Licht_HueKennung((int)$g)['raum']; if ($gruppe !== '') break; }
    if ($gruppe === '') return null;
    $e = SZ_eintraege($raum, $id);
    if (!$e) return null;
    $kat = Licht_Katalog(); $aktionen = []; $lampen = []; $erst = [];
    foreach ($e as $lid => $x) {
        $l = $kat[$lid] ?? null;
        if (!$l || $l['sys'] !== 'Hue' || $l['typ'] !== 'geraet') continue;
        $s = SZ_soll((array)$x);
        if ($s === null) continue;                                         // „unverändert“: nicht in die Szene
        if (isset($s['effekt'])) return null;                              // Effekte kann eine Bridge-Szene nicht abbilden
        $res = Licht_HueKennung((int)$l['ziel'])['rid'];
        if ($res === '') return null;
        if (isset($erst[$res])) { $lampen[$lid] = $lampen[$erst[$res]]; continue; }   // v32: dieselbe Lampe nur einmal („Duplicate target“)
        $erst[$res] = $lid;
        if (isset($s['color']) && !in_array('farbe', $l['caps'], true)) {  // wie SZ_ausfuehren: ohne Farbe → Weißton
            unset($s['color']);
            if (isset($x['ct']) && in_array('weißton', $l['caps'], true)) $s['ct'] = (int)$x['ct'];
        }
        $a = ['on' => ['on' => $s['on']]];
        if ($s['on']) {
            if (isset($s['bri']) && in_array('dimmen', $l['caps'], true)) $a['dimming'] = ['brightness' => (float)max(1, min(100, $s['bri']))];
            if (isset($s['color'])) $a['color'] = ['xy' => LA_hueXy($s['color'])];
            elseif (isset($s['ct']) && in_array('weißton', $l['caps'], true)) $a['color_temperature'] = ['mirek' => LA_hueMirek($s['ct'])];
        }
        $aktionen[] = ['target' => ['rid' => $res, 'rtype' => 'light'], 'action' => $a];
        $lampen[$lid] = $s;
    }
    if (!$aktionen) return null;
    $t = SZ_vorlage($id);
    $name = $t ? $t['name'] : (SZ_raumszene($raum, $id)['name'] ?? $id);
    $name = mb_substr($name, 0, 32);                                       // Grenze der Bridge
    return ['name' => $name, 'gruppe' => $gruppe, 'aktionen' => $aktionen, 'lampen' => $lampen,
            'h' => md5(json_encode([$name, $gruppe, $aktionen]))];
}

// Bridge-Szene anlegen oder aktualisieren, falls nötig. Gibt die Kennung zurück oder null.
function SZ_bridgeSichern(int $raum, string $id, array $soll, array &$map): ?string
{
    $k = $id . '|' . $raum; $m = $map[$k] ?? null;
    if ($m && $m['h'] === $soll['h']) return $m['id'];
    $meta = ['name' => $soll['name'], 'appdata' => SZ_MARKE];
    if ($m && $m['g'] === $soll['gruppe']) {
        $r = SZ_bridge('PUT', 'scene/' . $m['id'], ['metadata' => $meta, 'actions' => $soll['aktionen']]);
        if (LA_hueOk($r)) { $map[$k]['h'] = $soll['h']; return $m['id']; }
        if ($r['code'] !== 404) return null;                               // 404: in der Hue-App gelöscht → neu anlegen
    } elseif ($m) {
        SZ_bridge('DELETE', 'scene/' . $m['id']);                          // Raum hat jetzt eine andere Hue-Gruppe
    }
    unset($map[$k]);
    $typ = SZ_bridgeGruppenTyp($soll['gruppe']);
    if ($typ === null) return null;
    $r = SZ_bridge('POST', 'scene', ['type' => 'scene', 'metadata' => $meta, 'group' => ['rid' => $soll['gruppe'], 'rtype' => $typ], 'actions' => $soll['aktionen']]);
    $neu = (string)($r['daten'][0]['rid'] ?? '');
    if (!LA_hueOk($r) || $neu === '') {
        if ($neu !== '') SZ_bridge('DELETE', 'scene/' . $neu);             // trotz Fehler angelegt → sofort wieder weg
        if ($r['fehler']) LA_meldung('Bridge', 'Bridge-Szene „' . $soll['name'] . '“ nicht angelegt: ' . implode('; ', $r['fehler']), 'fehler');
        return null;
    }
    $map[$k] = ['id' => $neu, 'g' => $soll['gruppe'], 'h' => $soll['h']];
    return $neu;
}

// Szene $id in Raum $raum über die Bridge abrufen. Bei Erfolg werden die abgedeckten Hue-Lampen aus $eintraege
// entfernt (der Rest – Govee/IPS – wird danach wie bisher geschaltet). false = Rückfall auf Einzelbefehle.
function SZ_bridgeAbrufen(int $raum, string $id, array &$eintraege): bool
{
    if (!SZ_bridgeAn()) return false;
    $soll = SZ_bridgeSoll($raum, $id);
    if (!$soll) return false;
    $map = SZ_bridgeMap(); $vorher = $map;
    if (!$map) SZ_bridgeAbgleichPlanen();                                  // erstes Mal: alle Szenen in die Bridge bringen
    $ms = function_exists('LA_uebergangMs') ? LA_uebergangMs() : (int)(SZ_einst()['_uebergang'] ?? 400);
    $ok = false;
    for ($versuch = 0; $versuch < 2 && !$ok; $versuch++) {
        $bid = SZ_bridgeSichern($raum, $id, $soll, $map);
        if ($bid === null) break;
        $r = SZ_bridge('PUT', 'scene/' . $bid, ['recall' => ['action' => 'active', 'duration' => max(0, $ms)]]);
        $ok = LA_hueOk($r) || (function_exists('LA_hueFunkweg') && LA_hueFunkweg($r));   // v35: stromlose Lampe in der Szene ist kein Fehler
        if (!$ok && $r['code'] === 404) unset($map[$id . '|' . $raum]);    // in der Hue-App gelöscht → neu anlegen, nochmal
        elseif (!$ok) break;
    }
    if ($map !== $vorher) SZ_bridgeMap($map);
    if (!$ok) return false;
    foreach ($soll['lampen'] as $lid => $s) { Licht_Merke($lid, $s); unset($eintraege[$lid]); }
    if (function_exists('LA_sollMelden')) LA_sollMelden($soll['lampen']); // v40: Raumkacheln zeigen sofort die Zielwerte
    return true;
}

// Abgleich: alle Szenen der Lichtsteuerung in die Bridge spiegeln, eigene überflüssige Bridge-Szenen löschen.
function SZ_bridgeAbgleich(): array
{
    $b = ['angelegt' => 0, 'aktualisiert' => 0, 'geloescht' => 0, 'unveraendert' => 0, 'fehler' => 0];
    if (!SZ_bridgeAn()) return $b;
    $map = SZ_bridgeMap(); $vorher = $map; $soll = [];
    $d = SZ_daten();
    foreach (array_keys(Szene_Raeume()) as $rid) {
        $ids = array_column($d['vorlagen'], 'id');
        foreach ((array)($d['raumszenen'][$rid] ?? []) as $s) $ids[] = $s['id'];
        foreach (array_unique($ids) as $id) {
            $x = SZ_bridgeSoll((int)$rid, (string)$id);
            if ($x) $soll[$id . '|' . $rid] = [(int)$rid, (string)$id, $x];
        }
    }
    foreach ($soll as $k => [$rid, $id, $x]) {
        if (SZ_bridgeWeg()) break;
        $alt = $map[$k] ?? null;
        $bid = SZ_bridgeSichern($rid, $id, $x, $map);
        if ($bid === null) $b['fehler']++;
        elseif (!$alt || $alt['id'] !== $bid) $b['angelegt']++;
        elseif ($alt['h'] !== $x['h']) $b['aktualisiert']++;
        else $b['unveraendert']++;
    }
    foreach ($map as $k => $m) {
        if (isset($soll[$k]) || SZ_bridgeWeg()) continue;
        $r = SZ_bridge('DELETE', 'scene/' . $m['id']);
        if (LA_hueOk($r) || $r['code'] === 404) { unset($map[$k]); $b['geloescht']++; } else $b['fehler']++;
    }
    if ($map !== $vorher) SZ_bridgeMap($map);
    return $b;
}
// Abgleich einmal am Ende des Laufs (nach dem Speichern der Szenendaten)
function SZ_bridgeAbgleichPlanen(): void
{
    static $geplant = false;
    if ($geplant) return;
    $geplant = true;
    register_shutdown_function(function () { try { SZ_bridgeAbgleich(); } catch (Throwable $e) { LA_meldung('Bridge', 'Abgleich: ' . $e->getMessage(), 'fehler'); } });
}

// ================= Verwaltung: Szenen in der Bridge (Übersicht, Löschen mit Sicherung, Wiederherstellen) =================
// Fremde Szenen (Hue-App, iConnectHue) anzeigen und auf Wunsch löschen. Szenen der Lichtsteuerung werden hier nie gelöscht.
// „benutzt“ = eine Schalter-/Melder-Regel ruft sie auf: iConnectHue legt seine Logik als v1-Regeln an (/rules), die Hue-App
// als behavior_instance. Vor dem Löschen wird jede Szene vollständig in LS_BridgeSicherung gesichert (letzte 30).
function SZ_bridgeSicherung(?array $neu = null): array { return LA_json('LS_BridgeSicherung', 'Bridge-Szenen Sicherung (intern)', $neu); }
function SZ_bridgeEigen(array $szene, array $map): bool
{
    if (($szene['metadata']['appdata'] ?? '') === SZ_MARKE) return true;
    foreach ($map as $m) if (($m['id'] ?? '') === ($szene['id'] ?? '')) return true;
    return false;
}
// Wer ruft welche Szene auf? Ergebnis: v2-Szenen-ID => 'Schalter' | 'Melder' | 'Regel'
function SZ_bridgeNutzung(array $szenen): array
{
    $v1zuV2 = [];
    foreach ($szenen as $s) if (!empty($s['id_v1'])) $v1zuV2[basename((string)$s['id_v1'])] = $s['id'];
    $wer = [];
    $merke = function (string $id, string $art) use (&$wer) {
        $rang = ['Schalter' => 3, 'Melder' => 2, 'Regel' => 1];
        if (!isset($wer[$id]) || $rang[$art] > $rang[$wer[$id]]) $wer[$id] = $art;
    };
    $regeln = LA_hueV1('rules') ?? []; $sens = LA_hueV1('sensors') ?? [];
    foreach ($regeln as $r) {
        $art = 'Regel';
        foreach ((array)($r['conditions'] ?? []) as $c) {
            if (!preg_match('#^/sensors/([^/]+)/#', (string)($c['address'] ?? ''), $m)) continue;
            $typ = (string)($sens[$m[1]]['type'] ?? '');
            if (preg_match('/Switch|Button|Rotary/i', $typ)) { $art = 'Schalter'; break; }
            if (preg_match('/Presence/i', $typ)) $art = 'Melder';
        }
        foreach ((array)($r['actions'] ?? []) as $a) {
            $sz = (string)($a['body']['scene'] ?? '');
            if ($sz !== '' && isset($v1zuV2[$sz])) $merke($v1zuV2[$sz], $art);
        }
    }
    foreach ((array)(LA_hueV1('resourcelinks') ?? []) as $l)
        foreach ((array)($l['links'] ?? []) as $x) if (preg_match('#^/scenes/(.+)$#', (string)$x, $m) && isset($v1zuV2[$m[1]])) $merke($v1zuV2[$m[1]], 'Regel');
    $ids = array_flip(array_column($szenen, 'id'));
    foreach ((array)(LA_hueAbruf('behavior_instance') ?? []) as $b) {
        $texte = []; array_walk_recursive($b, function ($v) use (&$texte) { if (is_string($v)) $texte[$v] = true; });
        foreach (array_keys(array_intersect_key($texte, $ids)) as $sid) $merke($sid, 'Regel');
    }
    return $wer;
}
function Szene_BridgeUebersicht(): array
{
    if (!function_exists('LA_hueAbruf') || !LA_hueBridge()) return ['fehler' => ['Keine Hue-Bridge eingerichtet']];
    $szenen = LA_hueAbruf('scene');
    if ($szenen === null) return ['fehler' => ['Die Hue-Bridge ist gerade nicht erreichbar']];
    $raum = [];
    foreach (['room', 'zone'] as $t) foreach ((array)(LA_hueAbruf($t) ?? []) as $g) $raum[$g['id']] = (string)($g['metadata']['name'] ?? '?');
    $map = SZ_bridgeMap(); $wer = SZ_bridgeNutzung($szenen);
    $liste = [];
    foreach ($szenen as $s) {
        $t = isset($s['status']['last_recall']) ? strtotime((string)$s['status']['last_recall']) : false;
        $liste[] = ['id' => $s['id'], 'name' => (string)($s['metadata']['name'] ?? '?'), 'raum' => $raum[$s['group']['rid'] ?? ''] ?? 'ohne Raum',
                    'eigen' => SZ_bridgeEigen($s, $map), 'benutzt' => $wer[$s['id']] ?? null, 'zuletzt' => $t ?: null];
    }
    usort($liste, fn($a, $b) => strnatcasecmp($a['raum'], $b['raum']) ?: ($b['eigen'] <=> $a['eigen']) ?: strnatcasecmp($a['name'], $b['name']));
    $v1 = LA_hueV1('scenes');
    $alt = $v1 === null ? 0 : count(array_diff(array_keys($v1), array_map(fn($s) => basename((string)($s['id_v1'] ?? '')), $szenen)));
    $geloescht = array_map(fn($x) => ['key' => $x['key'], 'name' => $x['name'], 'raum' => $x['raumName'], 't' => $x['t']], SZ_bridgeSicherung());
    return ['ok' => true, 'szenen' => $liste, 'alt' => $alt, 'geloescht' => $geloescht];
}
function Szene_BridgeLoeschen(array $ids): array
{
    if (!function_exists('LA_hueAnfrage') || !LA_hueBridge()) return ['fehler' => ['Keine Hue-Bridge eingerichtet']];
    $map = SZ_bridgeMap(); $sich = SZ_bridgeSicherung(); $n = 0; $fehler = [];
    $raum = [];
    foreach (['room', 'zone'] as $t) foreach ((array)(LA_hueAbruf($t) ?? []) as $g) $raum[$g['id']] = (string)($g['metadata']['name'] ?? '?');
    foreach (array_unique(array_map('strval', $ids)) as $id) {
        if (!preg_match('/^[0-9a-f\-]{8,}$/i', $id)) { $fehler[] = 'Ungültige Szene'; continue; }
        $r = LA_hueAnfrage('GET', 'scene/' . $id);
        $s = $r['daten'][0] ?? null;
        if (!LA_hueOk($r) || !$s) { $fehler[] = 'Szene nicht gefunden (schon gelöscht?)'; continue; }
        $name = (string)($s['metadata']['name'] ?? '?');
        if (SZ_bridgeEigen($s, $map)) { $fehler[] = "„{$name}“ gehört zur Lichtsteuerung – bitte im Szenen-Editor löschen"; continue; }
        array_unshift($sich, ['key' => 'k' . substr(md5($id . microtime()), 0, 10), 't' => time(), 'name' => $name,
                              'raumName' => $raum[$s['group']['rid'] ?? ''] ?? 'ohne Raum', 'daten' => $s]);
        SZ_bridgeSicherung(array_slice($sich, 0, 30));                     // erst sichern, dann löschen
        $d = LA_hueAnfrage('DELETE', 'scene/' . $id);
        if (LA_hueOk($d)) $n++;
        else { array_shift($sich); SZ_bridgeSicherung(array_slice($sich, 0, 30)); $fehler[] = "„{$name}“ nicht gelöscht: " . implode('; ', $d['fehler']); }
    }
    return ['ok' => $n > 0 || !$fehler, 'geloescht' => $n, 'fehler' => $fehler];
}
function Szene_BridgeWiederherstellen(string $key): array
{
    if (!function_exists('LA_hueAnfrage') || !LA_hueBridge()) return ['fehler' => ['Keine Hue-Bridge eingerichtet']];
    $sich = SZ_bridgeSicherung(); $x = null;
    foreach ($sich as $i => $e) if (($e['key'] ?? '') === $key) { $x = $e; unset($sich[$i]); break; }
    if (!$x) return ['fehler' => ['Sicherung nicht gefunden']];
    $s = (array)$x['daten'];
    $neu = ['type' => 'scene', 'metadata' => array_intersect_key((array)($s['metadata'] ?? []), ['name' => 1, 'image' => 1, 'appdata' => 1]),
            'group' => $s['group'] ?? null, 'actions' => array_map(fn($a) => ['target' => $a['target'], 'action' => $a['action']], (array)($s['actions'] ?? []))];
    foreach (['palette', 'speed', 'auto_dynamic'] as $k) if (isset($s[$k])) $neu[$k] = $s[$k];
    if (!$neu['group'] || !$neu['actions']) return ['fehler' => ['Sicherung unvollständig']];
    $r = LA_hueAnfrage('POST', 'scene', $neu);
    $id = (string)($r['daten'][0]['rid'] ?? '');
    if (!LA_hueOk($r) || $id === '') {
        if ($id !== '') LA_hueAnfrage('DELETE', 'scene/' . $id);
        return ['fehler' => ['„' . $x['name'] . '“ nicht wiederhergestellt: ' . implode('; ', $r['fehler'] ?: ['HTTP ' . $r['code']])]];
    }
    SZ_bridgeSicherung(array_values($sich));
    return ['ok' => true, 'id' => $id, 'name' => $x['name']];
}

// ================= Verwaltung: Schalter & Sensoren (nur Anzeige) =================
// Liest die Variablen unter „Schalter & Sensoren“ (angelegt von „Eventstream einrichten“, befüllt von „Ereignisse“).
function Szene_Geraete(): array
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $erg = [];
    foreach ((array)($map['geraete'] ?? []) as $key => $g) {
        $i = (int)($g['i'] ?? 0);
        if ($i <= 0 || !IPS_ObjectExists($i) || ($g['a'] ?? '') === 'Sensor') continue;
        $wert = function (string $ident) use ($i) { $v = (int)@IPS_GetObjectIDByIdent($ident, $i); return $v ? GetValue($v) : null; };
        $e = ['id' => (string)$key, 'name' => IPS_GetName($i), 'art' => ($g['a'] ?? '') === 'Bewegungsmelder' ? 'melder' : 'schalter', 'produkt' => (string)($g['p'] ?? ''),
              'batterie' => $wert('Batterie'), 'verbunden' => $wert('Verbindung')];
        if ($e['art'] === 'melder') {
            $bv = (int)@IPS_GetObjectIDByIdent('Bewegung', $i);
            $e += ['bewegung' => $bv ? (bool)GetValue($bv) : null, 'seit' => $bv ? IPS_GetVariable($bv)['VariableChanged'] : null,
                   'lux' => $wert('Helligkeit'), 'temp' => $wert('Temperatur')];
        } else {
            $tasten = 0; $letzte = null;
            foreach (IPS_GetChildrenIDs($i) as $c) {
                if (!preg_match('/^Taste(\d+)$/', (string)IPS_GetObject($c)['ObjectIdent'], $m)) continue;
                $tasten++;
                $t = IPS_GetVariable($c)['VariableUpdated'];
                if ((string)GetValue($c) !== '' && (!$letzte || $t > $letzte['t'])) $letzte = ['taste' => (int)$m[1], 'wert' => (string)GetValue($c), 't' => $t];
            }
            $e += ['tasten' => $tasten, 'letzte' => $letzte];
        }
        $erg[] = $e;
    }
    usort($erg, fn($a, $b) => ($b['art'] === 'melder') <=> ($a['art'] === 'melder') ?: strnatcasecmp($a['name'], $b['name']));
    return $erg;
}

// ================= Szenen ausführen =================
// $quelle: 'manuell' (setzt Sperre) oder 'auto' (respektiert Sperre)
function Szene_Anwenden(int $raum, string $szene, string $quelle = 'manuell'): array
{
    $id = SZ_finde($raum, $szene);
    if ($id === null) return ['fehler' => ["Szene „{$szene}“ im Raum {$raum} unbekannt"]];
    if ($quelle !== 'manuell' && Szene_Gesperrt($raum)) return ['gesperrt' => true];
    $e = SZ_eintraege($raum, $id);
    if ($e === null && $id !== 'aus' && SZ_vorlage($id)) return ['ok' => true, 'gilt_nicht' => true];   // Szene gibt es in diesem Raum nicht
    if (!$e) return ['fehler' => ["Raum {$raum} hat keine Lampen"]];

    $rest = $e;
    $ueberBridge = SZ_bridgeAbrufen($raum, $id, $rest);                    // Hue-Lampen gleichzeitig über die Bridge-Szene
    $b = $rest ? SZ_ausfuehren($rest) : ['gruppen' => [], 'einzeln' => 0, 'gelernt' => []];
    $b['bridge'] = $ueberBridge ? 1 : 0;
    $an = false;
    foreach ($e as $x) if (($x['mode'] ?? '') === 'on') { $an = true; break; }
    SZ_setzeZustand($raum, $an ? $id : 'aus', ($quelle === 'manuell' && $an) ? time() + SZ_sperreSek($raum) : null);
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// v24: „an“ ohne Szene – 100 % in Warmweiß (Weißton-Lampen 2700 K, reine Farblampen die passende Farbe)
const SZ_AN_CT = 2700;
function SZ_anEintraege(array $lampen, int $bri = 100): array
{
    $kat = Licht_Katalog(); $e = [];
    foreach ($lampen as $id) {
        $caps = $kat[(int)$id]['caps'] ?? [];
        $x = ['mode' => 'on', 'bri' => $bri];
        if (in_array('weißton', $caps, true)) $x['ct'] = SZ_AN_CT;
        elseif (in_array('farbe', $caps, true)) $x['color'] = LA_kelvinHex(SZ_AN_CT);
        $e[(int)$id] = $x;
    }
    return $e;
}
// Raum einschalten ohne Szene (Raum-Schalter, Taste „an“). Zählt als Handbedienung (Pause der Automatik).
function Szene_RaumAn(int $raum, int $bri = 100): array
{
    $e = SZ_anEintraege(SZ_lampenImRaum($raum), $bri);
    if (!$e) return ['fehler' => ["Raum {$raum} hat keine Lampen"]];
    $b = SZ_ausfuehren($e);
    SZ_setzeZustand($raum, 'manuell', time() + SZ_sperreSek($raum));
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// Hausszene: alle Räume, in denen es die Szene gibt; die übrigen bleiben oder gehen aus (Einstellung „rest“)
function SZ_hausEintraege(string $szene): array
{
    $t = SZ_vorlage($szene); $e = []; $aktiv = [];
    if (!$t) return [$e, $aktiv];
    $ausn = Szene_Ausnahmen();
    foreach (array_keys(Szene_Raeume()) as $rid) {
        if (SZ_ohneHaus($rid)) continue;
        if (SZ_gilt($t, $rid)) { foreach (SZ_eintraege($rid, $szene) ?? [] as $lid => $x) $e[$lid] = $x; $aktiv[$rid] = $szene; }
        elseif (($t['rest'] ?? 'keep') === 'aus') { foreach (SZ_lampenImRaum($rid) as $lid) if (!in_array($lid, $ausn, true)) $e[$lid] = ['mode' => 'off']; $aktiv[$rid] = 'aus'; }
    }
    return [$e, $aktiv];
}
function Szene_Haus(string $vorlage): array
{
    $id = null;
    foreach (SZ_daten()['vorlagen'] as $t) if ($t['id'] === $vorlage || mb_strtolower($t['name']) === mb_strtolower(trim($vorlage))) { $id = $t['id']; break; }
    if ($id === null) return ['fehler' => ["„{$vorlage}“ ist keine Szene"]];
    [$alle, $raeume] = SZ_hausEintraege($id);
    $rest = $alle; $ueberBridge = 0;
    // v32: zweiter Link auf dieselbe Lampe (auch in einem anderen Raum): bekommt keinen eigenen Befehl, sein Raum keine Bridge-Szene
    $kat = Licht_Katalog(); $ohneBridge = [];
    foreach (array_keys(SZ_doppelte(array_keys(array_filter($alle, fn($x) => SZ_soll((array)$x) !== null)), $kat)) as $d) {
        $ohneBridge[(int)($kat[$d]['raum'] ?? 0)] = true; unset($rest[$d]);
    }
    foreach ($raeume as $rid => $sid) if ($sid !== 'aus' && !isset($ohneBridge[(int)$rid]) && SZ_bridgeAbrufen((int)$rid, (string)$sid, $rest)) $ueberBridge++;
    $b = $rest ? SZ_ausfuehren($rest) : [];
    $b['bridge'] = $ueberBridge;
    foreach ($raeume as $rid => $sid) {
        $an = false; foreach (SZ_lampenImRaum($rid) as $lid) if (($alle[$lid]['mode'] ?? '') === 'on') { $an = true; break; }
        SZ_setzeZustand($rid, $an ? $sid : 'aus', null);
    }
    $b['raeume'] = count($raeume);
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// $ohneBesuch (v23): Räume mit Besuch bleiben, wie sie sind (für „Abwesend“ der Automatik; der Knopf schaltet alles)
function Szene_AllesAus(bool $ohneBesuch = false): array
{
    $ausnahmen = Szene_Ausnahmen();
    $besuch = $ohneBesuch ? array_filter(array_keys(Szene_Raeume()), 'SZ_besuch') : [];
    $alle = [];
    foreach (Licht_Katalog() as $id => $l) $alle[$id] = (in_array($id, $ausnahmen) || in_array((int)($l['raum'] ?? 0), $besuch, true)) ? ['mode' => 'keep'] : ['mode' => 'off'];
    $b = SZ_ausfuehren($alle);
    foreach (array_keys(Szene_Raeume()) as $rid) if (!in_array($rid, $besuch, true)) SZ_setzeZustand($rid, 'aus', null);
    $b['ausnahmen'] = count($ausnahmen);
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// Szene ausprobieren, ohne sie zu speichern
function Szene_Testen(int $raum, array $lampen): array
{
    $b = SZ_ausfuehren(SZ_lampenPruefen($raum, $lampen));
    SZ_setzeZustand($raum, 'manuell', time() + SZ_sperreSek($raum));
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// ================= Raumszenen =================
function SZ_eintragAusZustand(int $id): array
{
    $s = Licht_Get($id);
    if (!$s['on']) return ['mode' => 'off'];
    $caps = Licht_Katalog()[$id]['caps'] ?? [];
    $e = ['mode' => 'on', 'bri' => $s['bri']];
    if ($s['modus'] === 'effekt' && $s['effekt'] !== null) $e['effekt'] = $s['effekt'];
    elseif ($s['modus'] === 'farbe' && $s['color'])        $e['color'] = $s['color'];
    elseif ($s['ct'])                                      $e['ct'] = $s['ct'];
    elseif (in_array('effekt', $caps))                     $e['ct'] = 2700;      // Govee: Weißlicht -> beendet Effekte
    return $e;
}

// „+ Aktuellen Zustand speichern“ im Raum: legt eine Szene für diesen Raum an.
// Gibt es schon eine Szene mit diesem Namen, wird dieser Raum mit seinem jetzigen Zustand hinzugefügt bzw. überschrieben.
function Szene_AusZustand(int $raum, string $name): array
{
    $name = trim($name);
    $lampen = []; $extern = 0;
    foreach (SZ_lampenImRaum($raum) as $id) {
        $lampen[$id] = SZ_eintragAusZustand($id);
        if (($lampen[$id]['mode'] ?? '') === 'on' && Licht_Get($id)['extern']) $extern++;
    }
    $d = SZ_daten(); $tid = null;
    foreach ($d['vorlagen'] as $t) if (mb_strtolower($t['name']) === mb_strtolower($name)) $tid = $t['id'];
    if ($tid === null) {
        if ($f = SZ_nameFrei($name, $raum, null, true)) return ['fehler' => [$f]];
        $on = array_filter($lampen, fn($x) => ($x['mode'] ?? '') === 'on');
        $bri = $on ? (int)round(array_sum(array_map(fn($x) => (int)($x['bri'] ?? 60), $on)) / count($on)) : 40;
        $tid = SZ_neueId('t');
        $d['vorlagen'][] = ['id' => $tid, 'name' => $name, 'bri' => max(1, $bri), 'ct' => 2700, 'color' => null, 'nacht' => false, 'haus' => false, 'raeume' => [$raum], 'rest' => 'keep'];
    } else {
        foreach ($d['vorlagen'] as &$t) if ($t['id'] === $tid && $t['raeume'] !== null && !in_array($raum, array_map('intval', (array)$t['raeume']), true)) $t['raeume'][] = $raum;
        unset($t);
    }
    $d['anpassungen'][$raum][$tid] = $lampen;
    SZ_daten($d);
    SZ_setzeZustand($raum, $tid, Szene_Zustand($raum)['gesperrt_bis']);
    return ['ok' => true, 'id' => $tid, 'extern' => $extern, 'lampen' => count($lampen)];
}

// Neue Raumszene anlegen ($id = null) oder bestehende überschreiben
function Szene_RaumszeneSpeichern(int $raum, ?string $id, string $name, array $lampen): array
{
    $name = trim($name);
    if ($id !== null && !SZ_raumszene($raum, $id)) return ['fehler' => ['Raumszene nicht gefunden']];
    if ($f = SZ_nameFrei($name, $raum, $id, false)) return ['fehler' => [$f]];
    $d = SZ_daten();
    $eintraege = SZ_lampenPruefen($raum, $lampen);
    if ($id === null) {
        $id = SZ_neueId('s');
        $d['raumszenen'][$raum][] = ['id' => $id, 'name' => $name, 'lampen' => $eintraege];
    } else {
        foreach ($d['raumszenen'][$raum] as &$s) if ($s['id'] === $id) { $s['name'] = $name; $s['lampen'] = $eintraege; }
        unset($s);
    }
    SZ_daten($d);
    return ['ok' => true, 'id' => $id];
}

function Szene_Loeschen(int $raum, string $szene): bool
{
    $id = SZ_finde($raum, $szene);
    if ($id === null || !SZ_raumszene($raum, $id)) return false;            // nur Raumszenen löschbar
    $d = SZ_daten();
    $d['raumszenen'][$raum] = array_values(array_filter($d['raumszenen'][$raum], fn($s) => $s['id'] !== $id));
    if (isset($d['reihenfolge'][$raum])) $d['reihenfolge'][$raum] = array_values(array_diff($d['reihenfolge'][$raum], [$id]));
    SZ_daten($d);
    $z = SZ_zustand();
    if (($z[$raum]['aktiv'] ?? '') === $id) { $z[$raum]['aktiv'] = 'manuell'; SZ_zustand($z); }
    return true;
}

// ================= Vorlagen =================
function Szene_VorlageSpeichern(?string $id, array $w): array
{
    $name = trim((string)($w['name'] ?? ''));
    if ($f = SZ_nameFrei($name, 0, $id, true)) return ['fehler' => [$f]];
    $t = ['name'  => $name,
          'bri'   => max(1, min(100, (int)($w['bri'] ?? 50))),
          'ct'    => max(2000, min(6500, (int)($w['ct'] ?? 2700))),
          'color' => (!empty($w['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$w['color'])) ? strtoupper($w['color']) : null,
          'nacht' => !empty($w['nacht']),
          'haus'  => !empty($w['haus'])];
    $d = SZ_daten();
    if ($id === null) {
        $id = SZ_neueId('t');
        $d['vorlagen'][] = ['id' => $id] + $t;
    } else {
        $gefunden = false;
        foreach ($d['vorlagen'] as &$v) if ($v['id'] === $id) { $v = array_merge($v, $t); $gefunden = true; }
        unset($v);
        if (!$gefunden) return ['fehler' => ['Vorlage nicht gefunden']];
    }
    SZ_daten($d);
    return ['ok' => true, 'id' => $id];
}

function Szene_VorlageLoeschen(string $id): array
{
    $d = SZ_daten();
    if (count($d['vorlagen']) <= 1) return ['fehler' => ['Die letzte Vorlage kann nicht gelöscht werden']];
    $vorher = count($d['vorlagen']);
    $d['vorlagen'] = array_values(array_filter($d['vorlagen'], fn($t) => $t['id'] !== $id));
    if (count($d['vorlagen']) === $vorher) return ['fehler' => ['Vorlage nicht gefunden']];
    foreach ($d['anpassungen'] as $r => $a) unset($d['anpassungen'][$r][$id]);
    foreach ($d['reihenfolge'] as $r => $ids) $d['reihenfolge'][$r] = array_values(array_diff($ids, [$id]));
    SZ_daten($d);
    $z = SZ_zustand();
    foreach ($z as $r => $x) if (($x['aktiv'] ?? '') === $id) $z[$r]['aktiv'] = 'manuell';
    SZ_zustand($z);
    return ['ok' => true];
}

// Reihenfolge der Vorlagen (= Reihenfolge der Hausszenen)
function Szene_VorlagenReihenfolge(array $ids): array
{
    $d = SZ_daten();
    $pos = array_flip(array_map('strval', $ids));
    usort($d['vorlagen'], fn($a, $b) => ($pos[$a['id']] ?? PHP_INT_MAX) <=> ($pos[$b['id']] ?? PHP_INT_MAX));
    SZ_daten($d);
    return ['ok' => true];
}

// Vorlage für einen Raum anpassen / Anpassung entfernen
function Szene_AnpassungSpeichern(int $raum, string $vorlage, array $lampen): array
{
    if (!SZ_vorlage($vorlage)) return ['fehler' => ['Vorlage nicht gefunden']];
    $d = SZ_daten();
    $d['anpassungen'][$raum][$vorlage] = SZ_lampenPruefen($raum, $lampen);
    SZ_daten($d);
    return ['ok' => true];
}
function Szene_AnpassungLoeschen(int $raum, string $vorlage): array
{
    $d = SZ_daten();
    unset($d['anpassungen'][$raum][$vorlage]);
    SZ_daten($d);
    return ['ok' => true];
}

// ================= Gemeinsam =================
function Szene_Umbenennen(int $raum, string $id, string $name): array
{
    $name = trim($name);
    $d = SZ_daten();
    if (SZ_vorlage($id)) {
        if ($f = SZ_nameFrei($name, 0, $id, true)) return ['fehler' => [$f]];
        foreach ($d['vorlagen'] as &$v) if ($v['id'] === $id) $v['name'] = $name;
        unset($v);
    } elseif (str_starts_with($id, 'h-')) {
        if ($f = SZ_nameFrei($name, 0, $id, true)) return ['fehler' => [$f]];
        $gef = false;
        foreach ($d['hausszenen'] as &$h) if ($h['id'] === $id) { $h['name'] = $name; $gef = true; }
        unset($h);
        if (!$gef) return ['fehler' => ['Hausszene nicht gefunden']];
    } elseif (SZ_raumszene($raum, $id)) {
        if ($f = SZ_nameFrei($name, $raum, $id, false)) return ['fehler' => [$f]];
        foreach ($d['raumszenen'][$raum] as &$s) if ($s['id'] === $id) $s['name'] = $name;
        unset($s);
    } else {
        return ['fehler' => ['Szene nicht gefunden']];
    }
    SZ_daten($d);
    return ['ok' => true];
}

// Reihenfolge der Szenen-Knöpfe eines Raums
function Szene_Reihenfolge(int $raum, array $ids): array
{
    $d = SZ_daten();
    $d['reihenfolge'][$raum] = array_values(array_map('strval', $ids));
    SZ_daten($d);
    return ['ok' => true];
}

// Szene für den Editor: Name, Art und Sollzustand jeder Lampe im Raum
function Szene_Details(int $raum, string $id): array
{
    $e = SZ_eintraege($raum, $id);
    if ($e === null) return ['fehler' => ['Szene nicht gefunden']];
    $t = SZ_vorlage($id);
    $s = $t ? null : SZ_raumszene($raum, $id);
    return ['ok' => true, 'id' => $id, 'name' => $t['name'] ?? $s['name'] ?? '', 'typ' => $t ? 'vorlage' : 'raum',
            'angepasst' => $t ? isset(SZ_daten()['anpassungen'][$raum][$id]) : false, 'lampen' => (object)$e];
}

// Szenen eines Raums in Reihenfolge: [['id','name','typ'=>vorlage|raum,'angepasst','haus']]
function Szene_Liste(int $raum): array
{
    $d = SZ_daten();
    $alle = [];
    foreach ($d['vorlagen'] as $t) {
        if (!SZ_gilt($t, $raum)) continue;
        $alle[$t['id']] = ['id' => $t['id'], 'name' => $t['name'], 'typ' => 'vorlage',
                           'angepasst' => isset($d['anpassungen'][$raum][$t['id']]), 'haus' => $t['haus']];
    }
    foreach ($d['raumszenen'][$raum] ?? [] as $s) {
        $alle[$s['id']] = ['id' => $s['id'], 'name' => $s['name'], 'typ' => 'raum', 'angepasst' => false, 'haus' => false];
    }
    $erg = [];
    foreach ($d['reihenfolge'][$raum] ?? [] as $id) if (isset($alle[$id])) { $erg[] = $alle[$id]; unset($alle[$id]); }
    return array_merge($erg, array_values($alle));
}

// ================= Einstellungen je Raum (Sperre, Nachlauf) =================
function SZ_einst(?array $neu = null): array
{
    return LA_json('LS_Einstellungen', 'Einstellungen (intern)', $neu);
}
function SZ_sperreSek(int $raum): int
{
    return 60 * (int)(SZ_einst()[$raum]['sperre'] ?? (SZ_SPERRE_SEK / 60));
}
// [Raum => ['sperre' => Minuten (Pause nach Handbedienung), 'rueck' => nach der Pause zurück zur Szene?]]
// v22: „Nachlauf“ entfällt (wurde nie benutzt – der Melder hat seine eigene Ausschaltzeit). Alte Werte bleiben gespeichert.
function SZ_rueck(int $raum): bool
{
    return (bool)(SZ_einst()[$raum]['rueck'] ?? false);
}
function Szene_Einstellungen(): array
{
    $e = SZ_einst(); $erg = [];
    foreach (array_keys(Szene_Raeume()) as $r) {
        $erg[$r] = ['sperre' => (int)($e[$r]['sperre'] ?? (SZ_SPERRE_SEK / 60)), 'rueck' => (bool)($e[$r]['rueck'] ?? false)];
    }
    return $erg;
}
function Szene_EinstellungSetzen(int $raum, array $w): array
{
    if (!isset(Szene_Raeume()[$raum])) return ['fehler' => ['Raum unbekannt']];
    $e = SZ_einst();
    if (isset($w['sperre'])) { $v = (int)$w['sperre']; if (!in_array($v, [15, 30, 60, 120, 240], true)) return ['fehler' => ['Ungültige Pausendauer']]; $e[$raum]['sperre'] = $v; }
    if (array_key_exists('rueck', $w)) $e[$raum]['rueck'] = (bool)$w['rueck'];
    SZ_einst($e);
    return ['ok' => true];
}

// ================= Nachtlicht / Ausnahmen per Oberfläche pflegen =================
function Szene_GruppeSetzen(string $gruppe, int $lampe, bool $an): array
{
    $teil = ['nacht' => 'nachtlicht', 'ausnahme' => 'ausnahmen', 'rueckkehr' => 'rueckkehr'][$gruppe] ?? null;
    if ($teil === null) return ['fehler' => ['Unbekannte Gruppe']];
    if (!isset(Licht_Katalog()[$lampe])) return ['fehler' => ['Lampe nicht gefunden']];
    $s = LA_struktur(); $liste = array_map('intval', (array)($s[$teil] ?? []));
    $liste = $an ? array_values(array_unique(array_merge($liste, [$lampe]))) : array_values(array_diff($liste, [$lampe]));
    $s[$teil] = $liste; LA_struktur($s);
    return ['ok' => true];
}

// ================= Auffälligkeiten =================
function SZ_auff(?array $neu = null): array
{
    if ($neu !== null) return LA_json('LS_Auffaelligkeiten', 'Auffälligkeiten (intern)', $neu);
    $a = LA_json('LS_Auffaelligkeiten', 'Auffälligkeiten (intern)');
    foreach (['befehl', 'reagiert', 'extra', 'fehler', 'ausgeblendet', 'stumm'] as $k) if (!isset($a[$k]) || !is_array($a[$k])) $a[$k] = [];
    return $a;
}

// v32: Welche Lampe steckt hinter einem Link? Hue: Bridge-Kennung (Modul-Instanz und eigene Hue-Lampe sind dieselbe), sonst das Ziel
function SZ_lampenSchluessel(array $l): string
{
    $rid = ($l['sys'] ?? '') === 'Hue' && ($l['typ'] ?? '') === 'geraet' && function_exists('Licht_HueKennung') ? Licht_HueKennung((int)$l['ziel'])['rid'] : '';
    return $rid !== '' ? 'h:' . $rid : 'z:' . (int)$l['ziel'];
}
// v32: Links, die auf dieselbe Lampe zeigen (Hue: gleiche Bridge-Kennung, z. B. Modul-Instanz und eigene Hue-Lampe; sonst gleiches
// Ziel). Ergebnis: [Link => erster Link mit derselben Lampe]. Neue Fälle kommen unter Meldungen › Zu tun (24 h) und in den Verlauf.
function SZ_doppelte(array $ids, array $kat): array
{
    $erst = []; $d = [];
    foreach ($ids as $id) {
        $l = $kat[$id] ?? null;
        if (!$l) continue;
        $k = SZ_lampenSchluessel($l);
        if (isset($erst[$k])) $d[$id] = $erst[$k]; else $erst[$k] = $id;
    }
    if (!$d) return [];
    $texte = [];
    foreach ($d as $id => $e) {
        $wo = fn($x) => '„' . ($kat[$x]['name'] ?? $x) . '“' . (!empty($kat[$x]['raum']) ? ' (' . SZ_name((int)$kat[$x]['raum']) . ')' : '');
        $texte[] = $wo($e) . ' und ' . $wo($id) . ' schalten dieselbe Lampe – bitte einen der beiden Links löschen'
                 . (($kat[$id]['sys'] ?? '') === 'Hue' ? ' (meist der alte Link auf das Hue-Modul)' : '');
    }
    $alt = array_column(SZ_auff()['fehler'], 'text');
    foreach ($texte as $t) if (!in_array($t, $alt, true)) LA_meldung('Szenen', $t, 'hinweis');
    SZ_fehlerMerken($texte);
    return $d;
}

// Fehlermeldungen beim Schalten für 24 Stunden merken (gleiche Meldung wird nur aktualisiert)
function SZ_fehlerMerken(array $liste): void
{
    if (!$liste) return;
    $a = SZ_auff();
    foreach ($liste as $text) {
        $text = (string)$text; $da = false;
        foreach ($a['fehler'] as &$f) if ($f['text'] === $text) { $f['t'] = time(); $da = true; }
        unset($f);
        if (!$da) $a['fehler'][] = ['t' => time(), 'text' => $text];
    }
    $a['fehler'] = array_slice(array_values(array_filter($a['fehler'], fn($f) => $f['t'] > time() - 86400)), -30);
    SZ_auff($a);
}

// Liste aller Auffälligkeiten für die Verwaltung
function Szene_Auffaelligkeiten(): array
{
    $a = SZ_auff(); $kat = Licht_Katalog(); $aus = $a['ausgeblendet']; $erg = [];
    $nm = fn($id) => $kat[$id]['name'] ?? ('Lampe ' . $id);
    $gn = fn($g) => SZ_name((int)$g);

    foreach ($a['befehl'] as $id => $x) {
        if (isset($a['stumm'][$x['lampe']]) || ($x['anzahl'] ?? 1) < 2) continue;   // v25: erst ab dem 2. Mal in Folge
        $erg[] = ['id' => 'b:' . $x['lampe'], 'typ' => 'befehl', 'titel' => '„' . $nm($x['lampe']) . '“ übernimmt Befehle nicht',
                  'text' => 'Sollte am ' . date('d.m. \u\m H:i', $x['zuletzt']) . ' auf „' . $x['soll'] . '“, blieb aber bei „' . $x['ist'] . '“'
                          . ($x['anzahl'] > 1 ? ' (' . $x['anzahl'] . '-mal in Folge)' : '') . '. Vielleicht stromlos, z. B. über einen Wandschalter? Der Hinweis verschwindet, sobald sie wieder einen Befehl annimmt.',
                  'aktionen' => ['pruefen', 'ausblenden', 'stumm']];
    }
    foreach ($a['reagiert'] as $k => $x) {
        if (($x['anzahl'] ?? 1) < 2 || (($a['befehl'][$x['lampe']]['anzahl'] ?? 0) >= 2) || isset($a['stumm'][$x['lampe']])) continue;   // erst ab dem 2. Mal; schon gemeldet bzw. stumm
        $erg[] = ['id' => 'r:' . $k, 'typ' => 'reagiert', 'titel' => '„' . $nm($x['lampe']) . '“ reagiert nicht',
                  'text' => $x['anzahl'] . '-mal nicht auf die Hue-Gruppe „' . $gn($x['gruppe']) . '“ reagiert, zuletzt am ' . date('d.m. \u\m H:i', $x['zuletzt']) . '. Vielleicht stromlos? Bis dahin wird sie einzeln nachgeschaltet.',
                  'aktionen' => ['pruefen', 'aus_gruppe', 'ausblenden', 'stumm']];
    }
    foreach ($a['extra'] as $k => $x) {
        $erg[] = ['id' => 'x:' . $k, 'typ' => 'extra', 'titel' => '„' . $nm($x['lampe']) . '“ reagiert auf eine fremde Hue-Gruppe',
                  'text' => 'Hat auf die Hue-Gruppe „' . $gn($x['gruppe']) . '“ reagiert, ist dort aber nicht eingetragen. Sie wurde zurückgesetzt.',
                  'aktionen' => ['zur_gruppe', 'ausblenden']];
    }

    // Gemessene Hue-Gruppen, die nicht zum Raum passen
    $mit = Licht_GruppenMitglieder();
    $hueL = array_filter($kat, fn($l) => $l['sys'] === 'Hue' && $l['typ'] === 'geraet');
    $gr = [];
    foreach (Licht_RaumGruppen() as $rid => $gs) foreach ($gs as $g) $gr[$g] = $rid;
    if (Licht_HausGruppe()) $gr[Licht_HausGruppe()] = -1;
    foreach ($gr as $g => $rid) {
        if (!isset($mit[(string)$g])) continue;
        $ist  = array_map('intval', $mit[(string)$g]);
        $soll = $rid === -1 ? array_keys($hueL) : array_keys(array_filter($hueL, fn($l) => $l['raum'] === $rid));
        $zu = array_diff($ist, $soll); $fe = array_diff($soll, $ist);
        if (!$zu && !$fe) continue;
        $id = 'h:' . $g . ':' . md5(json_encode([array_values($zu), array_values($fe)]));
        if (isset($aus[$id])) continue;
        $t = [];
        if ($zu) $t[] = 'zusätzlich in der Hue-Gruppe: ' . implode(', ', array_map($nm, $zu));
        if ($fe) $t[] = 'fehlt in der Hue-Gruppe: ' . implode(', ', array_map($nm, $fe));
        $erg[] = ['id' => $id, 'typ' => 'hue', 'titel' => 'Hue-Gruppe „' . $gn($g) . '“ passt nicht zum Raum',
                  'text' => ucfirst(implode(' · ', $t)) . '. Ursache korrigieren (Hue-App oder Raum) und dann unter Hue-Gruppen „Von der Bridge lesen“ klicken.',
                  'aktionen' => ['ausblenden']];
    }

    // Lampen, deren Gerät es nicht mehr gibt
    foreach ((array)(LA_strukturCache()['lampen'] ?? []) as $nr => $l) {
        $z = (int)($l['z'] ?? 0);
        if ($z > 0 && !IPS_ObjectExists($z) && !LA_eigen($z))
            $erg[] = ['id' => 'v:' . $nr, 'typ' => 'verwaist', 'titel' => 'Lampe „' . ($l['n'] ?? $nr) . '“ ohne Gerät',
                      'text' => 'Das Gerät dazu gibt es in IP-Symcon nicht mehr' . (!empty($l['r']) ? ' (Raum „' . SZ_name((int)$l['r']) . '“)' : '') . '.',
                      'aktionen' => ['link_entfernen']];
    }

    // Lampen in "Neu"
    $anzNeu = count(SZ_sRaumStruktur()['neu']);
    if ($anzNeu) {
        $erg[] = ['id' => 'n', 'typ' => 'neu', 'titel' => $anzNeu . ' Lampe' . ($anzNeu > 1 ? 'n' : '') . ' noch keinem Raum zugeordnet',
                  'text' => 'Sie liegen in „Neu“ und werden von der Lichtsteuerung noch nicht geschaltet.', 'aktionen' => ['erkennung']];
    }

    // Konfiguration: neutrale Govee-Szenen
    foreach (Licht_Konfig()['govee_neutral'] ?? [] as $lid => $name) {
        $id = 'k:' . $lid . ':' . md5((string)$name);
        if (isset($aus[$id])) continue;
        if (!isset($kat[$lid])) {
            $erg[] = ['id' => $id, 'typ' => 'konfig', 'titel' => 'Konfiguration: unbekannte Lampe',
                      'text' => "Bei „govee_neutral“ steht die ID {$lid}, die keine Lampe in deinen Räumen ist.", 'aktionen' => ['ausblenden']];
        } elseif (LA_neutral((int)$lid) === null) {
            $erg[] = ['id' => $id, 'typ' => 'konfig', 'titel' => 'Konfiguration: neutrale Govee-Szene nicht gefunden',
                      'text' => '„' . $name . '“ gibt es im Szenen-Dropdown von „' . $nm($lid) . '“ nicht. Schreibweise prüfen (Instanz „Lichtsteuerung“ › Einstellungen bzw. Skript „Konfiguration“).', 'aktionen' => ['ausblenden']];
        }
    }

    // Fehler beim Schalten (letzte 24 Stunden)
    foreach (array_reverse($a['fehler']) as $f) {
        if ($f['t'] <= time() - 86400) continue;
        $erg[] = ['id' => 'f:' . md5($f['t'] . $f['text']), 'typ' => 'fehler', 'titel' => 'Fehler beim Schalten (' . date('d.m. H:i', $f['t']) . ')',
                  'text' => $f['text'], 'aktionen' => ['ausblenden']];
    }
    return $erg;
}

// Lampe kurz antesten: reagiert sie auf einen Einzelbefehl? (helligkeit ±1 % bzw. kurz an mit 1 %, danach zurück)
function SZ_pruefeLampe(int $id): bool
{
    $l = Licht_Katalog()[$id] ?? null;
    if (!$l) return false;
    $vor = Licht_Get($id);
    IPS_Sleep(1100);
    $t0 = time();
    $test = ($vor['on'] && $vor['bri'] !== null) ? ['on' => true, 'bri' => $vor['bri'] >= 50 ? $vor['bri'] - 1 : $vor['bri'] + 1] : ['on' => true, 'bri' => 1];
    Licht_Set($id, $test);
    IPS_Sleep(4000);
    $ok = SZ_passt($test, Licht_Get($id));                                   // hat sie den Testwert übernommen?
    if (!$vor['on']) Licht_Set($id, ['on' => false]);
    else { $z = ['on' => true]; if ($vor['bri'] !== null) $z['bri'] = $vor['bri']; Licht_Set($id, $z); }
    return $ok;
}

// Aktion zu einer Auffälligkeit
function Szene_AuffAktion(string $id, string $aktion): array
{
    $a = SZ_auff();
    [$typ, $rest] = array_pad(explode(':', $id, 2), 2, '');
    switch ($aktion) {
        case 'ausblenden':
            if ($typ === 'b')     unset($a['befehl'][(int)$rest]);
            elseif ($typ === 'r') unset($a['reagiert'][$rest]);
            elseif ($typ === 'x') unset($a['extra'][$rest]);
            elseif ($typ === 'f') $a['fehler'] = array_values(array_filter($a['fehler'], fn($f) => md5($f['t'] . $f['text']) !== $rest));
            else {
                $titel = 'Hinweis';
                foreach (Szene_Auffaelligkeiten() as $x) if ($x['id'] === $id) $titel = $x['titel'];
                $a['ausgeblendet'][$id] = ['titel' => $titel, 'seit' => time()];
            }
            SZ_auff($a);
            return ['ok' => true, 'meldung' => 'Ausgeblendet'];

        case 'stumm':                                                          // Lampe dauerhaft nicht mehr melden
            $l = $typ === 'b' ? (int)$rest : (int)(array_pad(explode(':', $rest), 2, 0)[1]);
            if ($l <= 0) return ['fehler' => ['Lampe unbekannt']];
            $a['stumm'][$l] = ['seit' => time()];
            unset($a['befehl'][$l]);
            foreach ($a['reagiert'] as $k => $x) if ((int)$x['lampe'] === $l) unset($a['reagiert'][$k]);
            SZ_auff($a);
            return ['ok' => true, 'meldung' => 'Für diese Lampe dauerhaft ausgeblendet'];

        case 'laut':                                                           // wieder anzeigen
            if ($typ === 's') unset($a['stumm'][(int)$rest]);
            elseif ($typ === 'a') unset($a['ausgeblendet'][$rest]);
            SZ_auff($a);
            return ['ok' => true, 'meldung' => 'Wird wieder angezeigt'];

        case 'aus_gruppe':
        case 'zur_gruppe':
            [$g, $l] = array_map('intval', array_pad(explode(':', $rest), 2, 0));
            $mit = Licht_GruppenMitglieder();
            $liste = array_map('intval', $mit[(string)$g] ?? []);
            $liste = $aktion === 'aus_gruppe' ? array_values(array_diff($liste, [$l])) : array_values(array_unique(array_merge($liste, [$l])));
            $mit[(string)$g] = $liste;
            Licht_GruppenMitglieder($mit);
            unset($a['reagiert'][$rest], $a['extra'][$rest]);
            SZ_auff($a);
            return ['ok' => true, 'meldung' => $aktion === 'aus_gruppe' ? 'Aus der Hue-Gruppe genommen – wird künftig einzeln geschaltet' : 'Zur Hue-Gruppe hinzugefügt'];

        case 'pruefen':
            if ($typ === 'b') $l = (int)$rest;
            else [$g, $l] = array_map('intval', array_pad(explode(':', $rest), 2, 0));
            if (SZ_pruefeLampe($l)) {
                $a = SZ_auff(); unset($a['befehl'][$l]);
                foreach ($a['reagiert'] as $k => $x) if ((int)$x['lampe'] === $l) unset($a['reagiert'][$k]);
                SZ_auff($a);
                return ['ok' => true, 'meldung' => 'Die Lampe reagiert wieder – Hinweis entfernt'];
            }
            $a = SZ_auff();
            if ($typ === 'b' && isset($a['befehl'][$l]))      { $a['befehl'][$l]['anzahl']++; $a['befehl'][$l]['zuletzt'] = time(); }
            if ($typ === 'r' && isset($a['reagiert'][$rest])) { $a['reagiert'][$rest]['anzahl']++; $a['reagiert'][$rest]['zuletzt'] = time(); }
            SZ_auff($a);
            return ['ok' => true, 'meldung' => 'Die Lampe reagiert weiterhin nicht'];

        case 'link_entfernen':
            $lnk = (int)$rest;                                        // Lampe ohne Gerät aus der Struktur nehmen
            $s = LA_struktur(); $l = $s['lampen'][(string)$lnk] ?? null; $z = (int)($l['z'] ?? 0);
            if (!$l || ($z > 0 && (IPS_ObjectExists($z) || LA_eigen($z)))) return ['fehler' => ['Lampe nicht gefunden oder hat noch ein Gerät']];
            unset($s['lampen'][(string)$lnk]);
            foreach (['nachtlicht', 'ausnahmen', 'rueckkehr'] as $k) $s[$k] = array_values(array_diff(array_map('intval', (array)($s[$k] ?? [])), [$lnk]));
            LA_struktur($s); LA_daten(true);
            return ['ok' => true, 'meldung' => 'Lampe entfernt'];
    }
    return ['fehler' => ['Unbekannte Aktion']];
}

// Dauerhaft ausgeblendete Hinweise und stumm geschaltete Lampen (zum Wieder-Anzeigen)
function Szene_Ausgeblendet(): array
{
    $a = SZ_auff(); $kat = Licht_Katalog(); $erg = [];
    foreach ($a['stumm'] as $l => $x) {
        $erg[] = ['id' => 's:' . $l, 'titel' => '„' . ($kat[$l]['name'] ?? ('Lampe ' . $l)) . '“ – Meldungen ausgeschaltet',
                  'text' => 'Seit ' . date('d.m.Y', $x['seit'] ?? time()) . '. Die Lampe wird weiter geschaltet, nur nicht mehr gemeldet.'];
    }
    foreach ($a['ausgeblendet'] as $k => $x) {
        $erg[] = ['id' => 'a:' . $k, 'titel' => is_array($x) ? $x['titel'] : 'Hinweis',
                  'text' => is_array($x) && isset($x['seit']) ? 'Ausgeblendet seit ' . date('d.m.Y', $x['seit']) . '.' : 'Ausgeblendet.'];
    }
    return $erg;
}

// ================= Hue-Gruppen von der Bridge lesen =================
// Mitglieder jeder Hue-Gruppe der Räume/des Hauses direkt aus der Zuordnung (Hue-Lampen: Bridge-Räume/-Zonen/„Zuhause“). Kein Flackern,
// keine Lampe wird geschaltet. Gruppen mit Hue-Lampen, die nicht in der Lichtsteuerung sind, werden nicht genutzt (sie würden fremde Lampen
// mitschalten).
function Szene_HueGruppenLesen(): array
{
    $kat = Licht_Katalog();
    $hue = array_filter($kat, fn($l) => $l['sys'] === 'Hue' && $l['typ'] === 'geraet');
    $dienst = [];                                                         // Bridge-Kennung der Lampe -> Lampe(n) der Lichtsteuerung
    foreach ($hue as $id => $l) {
        $k = Licht_HueKennung((int)$l['ziel']);
        if ($k['rid'] !== '') $dienst[$k['rid']][] = $id;
    }
    $neu = SZ_hueGruppenVerlinkenEigen($dienst);
    $gruppen = [];
    foreach (Licht_RaumGruppen() as $gs) foreach ($gs as $g) $gruppen[$g] = true;
    $haus = Licht_HausGruppe();
    if ($haus) $gruppen[$haus] = true;
    $eigeneLampen = (array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? []);

    $mit = Licht_GruppenMitglieder(); $bericht = []; $fehler = []; $hinweise = [];
    foreach (array_keys($gruppen) as $g) {
        $name = SZ_name((int)$g);
        $e = LA_eigen((int)$g);
        if (!$e) { $fehler[] = "„{$name}“ ist keine Hue-Gruppe der Bridge (mehr)"; continue; }
        $m = []; $fremd = [];
        foreach ((array)($e['lampen'] ?? []) as $rid) {
            if (!empty($dienst[$rid])) foreach ($dienst[$rid] as $id) $m[$id] = true;
            else $fremd[] = (string)($eigeneLampen[$rid]['n'] ?? 'Hue-Lampe');
        }
        if ($fremd) {
            unset($mit[(string)$g]);
            $hinweise[(string)$g] = $g === $haus
                ? 'schaltet auch ' . count($fremd) . ' Hue-Lampe(n), die nicht in der Lichtsteuerung sind (' . implode(', ', array_slice($fremd, 0, 4)) . (count($fremd) > 4 ? ' …' : '') . ') – wird deshalb nicht genutzt'
                : 'enthält ' . count($fremd) . ' Hue-Lampe(n), die nicht in der Lichtsteuerung sind (' . implode(', ', $fremd) . ') – wird deshalb nicht genutzt. Lampe einem Raum zuordnen (Räume › Neue Lampen) und erneut lesen.';
            $bericht[] = ['name' => $name, 'anzahl' => $g === $haus ? 0 : count($m), 'fremd' => count($fremd)];
        } else {
            $mit[(string)$g] = array_keys($m);
            $bericht[] = ['name' => $name, 'anzahl' => count($m), 'fremd' => 0];
        }
    }
    $mit['_hinweise'] = (object)$hinweise;
    Licht_GruppenMitglieder($mit);
    return ['ok' => true, 'gruppen' => $bericht, 'verlinkt' => $neu['verlinkt'], 'nicht' => $neu['nicht'], 'fehler' => $fehler];
}

// v31: Eigene Gruppen (Hue-Räume, keine Zonen) automatisch dem passenden Raum zuordnen – nur, wenn alle ihre Lampen der
// Lichtsteuerung in genau einem Raum liegen und dieser noch keine Hue-Gruppe hat. Übliche Fälle (Raum hat schon eine Gruppe,
// keine Lampe der Lichtsteuerung) ohne Meldung.
function SZ_hueGruppenVerlinkenEigen(array $dienst): array
{
    $erg = ['verlinkt' => [], 'nicht' => []];
    $raumGr = Licht_RaumGruppen(); $verlinkt = [Licht_HausGruppe() => true];
    foreach ($raumGr as $gs) foreach ($gs as $g) $verlinkt[$g] = true;
    $kat = Licht_Katalog(); $neu = false;
    foreach ((array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['gruppen'] ?? []) as $g) {
        $i = (int)($g['i'] ?? 0);
        if (!$i || isset($verlinkt[$i]) || ($g['typ'] ?? '') !== 'room') continue;
        $raeume = [];
        foreach ((array)($g['lampen'] ?? []) as $rid) foreach ((array)($dienst[$rid] ?? []) as $id) if (!empty($kat[$id]['raum'])) $raeume[$kat[$id]['raum']] = true;
        if (!$raeume) continue;
        $name = SZ_name($i);
        if (count($raeume) > 1) { $erg['nicht'][] = "„{$name}“: Lampen liegen in mehreren Räumen der Lichtsteuerung"; continue; }
        $rid = (int)array_key_first($raeume);
        if (!empty($raumGr[$rid])) continue;
        $s = LA_struktur(); $s['hueRaum'][(string)$rid] = [$i]; LA_struktur($s);   // Hue-Gruppe des Raums in der Struktur
        $raumGr[$rid] = [$i]; $neu = true;
        $erg['verlinkt'][] = "„{$name}“ → Raum „" . SZ_name($rid) . "“";
    }
    if ($neu) LA_daten(true);
    return $erg;
}

// ================= Räume verwalten (v37; ab v41 in der Ablage „Struktur“) =================
// Aufbau: Bereiche → Räume → Lampen (Nummern der Struktur); Lampen ohne Raum stehen in „Neu“. Die Oberfläche ruft nur diese Funktionen.
function SZ_istBereich(int $b): bool { return $b > 0 && isset(LA_strukturCache()['bereiche'][(string)$b]); }
function SZ_istRaum(int $raum): bool { return $raum > 0 && isset(LA_strukturCache()['raeume'][(string)$raum]); }
function SZ_raumName(string $name): ?string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    return ($name === '' || mb_strlen($name) > 40) ? null : $name;
}
// Gibt es den Raumnamen schon (außer $ohne)?
function SZ_raumNameFrei(string $name, int $ohne = 0): bool
{
    foreach (Szene_RaumStruktur()['bereiche'] as $b) foreach ($b['raeume'] as $r)
        if ($r['id'] !== $ohne && mb_strtolower($r['name']) === mb_strtolower($name)) return false;
    return true;
}
// Öffentlich: Bereiche mit Räumen und Lampen, dazu die Lampen in „Neu“
function Szene_RaumStruktur(): array { return SZ_sRaumStruktur(); }
// Nach jeder Änderung: Katalog neu, Bridge-Szenen abgleichen (welche Lampen in welchem Raum), Hue-App angleichen (v38, wenn eingeschaltet)
function SZ_raeumeGeaendert(string $text): void
{
    LA_daten(true);
    SZ_bridgeAbgleichPlanen();
    LA_meldung('Bedienung', $text);
    SZ_hueSyncPlanen();
}
function Szene_RaumAnlegen(int $bereich, string $name): array { return SZ_sRaumAendern('anlegen', 0, $bereich, $name); }
function Szene_RaumUmbenennen(int $raum, string $name): array { return SZ_sRaumAendern('umbenennen', $raum, 0, $name); }
function Szene_RaumBereich(int $raum, int $bereich): array { return SZ_sRaumAendern('bereich', $raum, $bereich, ''); }
// Raum löschen: Lampen nach „Neu“
function Szene_RaumLoeschen(int $raum): array { return SZ_sRaumAendern('loeschen', $raum, 0, ''); }
// Lampe in einen anderen Raum legen; $raum = 0 → nach „Neu“
function Szene_LampeVerschieben(int $lampe, int $raum): array { return SZ_sLampeVerschieben($lampe, $raum); }

// ================= v41: Räume verwalten in der Ablage „Struktur“ (Stufe A) =================
// Gleiche Ausgaben wie die Fassungen für den Objektbaum; Nummern aus der Struktur. Bereiche lassen sich hier auch anlegen/umbenennen/löschen.
function SZ_sSortiert(array $eintraege): array
{
    uasort($eintraege, fn($a, $b) => [(int)($a['p'] ?? 0), mb_strtolower((string)($a['n'] ?? ''))] <=> [(int)($b['p'] ?? 0), mb_strtolower((string)($b['n'] ?? ''))]);
    return $eintraege;
}
function SZ_sLampenEintrag(int $nr, array $l): ?array
{
    $z = (int)($l['z'] ?? 0);
    if (function_exists('LA_eigeneGruppe') && LA_eigeneGruppe($z)) return ['id' => $nr, 'name' => (string)($l['n'] ?? ''), 'sys' => 'Hue'];   // v45
    if ($z <= 0 || !IPS_ObjectExists($z)) return ['id' => $nr, 'name' => (string)($l['n'] ?? ''), 'sys' => '', 'weg' => true];
    $sys = IPS_GetObject($z)['ObjectType'] === 2 ? LA_system(IPS_GetParent($z)) : LA_system($z);
    return ['id' => $nr, 'name' => (string)($l['n'] ?? ''), 'sys' => $sys];
}
function SZ_sRaumStruktur(): array
{
    $s = LA_strukturCache(); $erg = ['bereiche' => [], 'neu' => []]; $je = [];
    foreach ((array)($s['lampen'] ?? []) as $nr => $l) $je[(int)($l['r'] ?? 0)][] = SZ_sLampenEintrag((int)$nr, (array)$l);
    $lampen = function (int $r) use ($je) { $l = $je[$r] ?? []; usort($l, fn($a, $b) => strnatcasecmp($a['name'], $b['name'])); return $l; };
    foreach (SZ_sSortiert((array)($s['bereiche'] ?? [])) as $b => $bx) {
        $raeume = [];
        foreach (SZ_sSortiert(array_filter((array)($s['raeume'] ?? []), fn($r) => (int)($r['b'] ?? 0) === (int)$b)) as $r => $rx)
            $raeume[] = ['id' => (int)$r, 'name' => (string)$rx['n'], 'lampen' => $lampen((int)$r)];
        $erg['bereiche'][] = ['id' => (int)$b, 'name' => (string)$bx['n'], 'raeume' => $raeume];
    }
    $neu = $lampen(0);
    foreach ($je as $r => $l) if ($r !== 0 && !isset($s['raeume'][(string)$r])) $neu = array_merge($neu, $l);   // Raum fehlt → wie „Neu“
    $erg['neu'] = $neu;
    $erg['bereicheBearbeitbar'] = true;                                    // Oberfläche: Bereiche anlegen/umbenennen/löschen
    return $erg;
}
// $art: anlegen | umbenennen | bereich | loeschen
function SZ_sRaumAendern(string $art, int $raum, int $bereich, string $name): array
{
    $s = LA_struktur();
    if ($art !== 'anlegen' && !isset($s['raeume'][(string)$raum])) return ['fehler' => ['Raum nicht gefunden']];
    if (in_array($art, ['anlegen', 'bereich'], true) && !isset($s['bereiche'][(string)$bereich])) return ['fehler' => ['Bitte einen Bereich wählen']];
    if (in_array($art, ['anlegen', 'umbenennen'], true)) {
        $name = SZ_raumName($name);
        if ($name === null) return ['fehler' => ['Bitte einen Namen eingeben (höchstens 40 Zeichen)']];
        if (!SZ_raumNameFrei($name, $raum)) return ['fehler' => ["Einen Raum „{$name}“ gibt es schon"]];
    }
    switch ($art) {
        case 'anlegen':
            $raum = LA_neueNr($s);
            $s['raeume'][(string)$raum] = ['n' => $name, 'b' => $bereich, 'p' => 0];
            $text = "Raum „{$name}“ angelegt"; break;
        case 'umbenennen':
            $alt = (string)$s['raeume'][(string)$raum]['n']; $s['raeume'][(string)$raum]['n'] = $name;
            $text = "Raum „{$alt}“ heißt jetzt „{$name}“"; break;
        case 'bereich':
            if ((int)$s['raeume'][(string)$raum]['b'] === $bereich) return ['ok' => true];
            $s['raeume'][(string)$raum]['b'] = $bereich;
            $text = 'Raum „' . $s['raeume'][(string)$raum]['n'] . '“ liegt jetzt in „' . $s['bereiche'][(string)$bereich]['n'] . '“'; break;
        default:                                                           // loeschen: Lampen nach „Neu“, Hue-Gruppe des Raums weg
            $name = (string)$s['raeume'][(string)$raum]['n']; $n = 0;
            foreach ($s['lampen'] as $nr => $l) if ((int)($l['r'] ?? 0) === $raum) { $s['lampen'][$nr]['r'] = 0; $n++; }
            unset($s['raeume'][(string)$raum], $s['hueRaum'][(string)$raum]);
            $text = "Raum „{$name}“ gelöscht" . ($n ? " – {$n} Lampen liegen jetzt in „Neu“" : '');
    }
    LA_struktur($s);
    if ($art === 'loeschen') { $z = SZ_zustand(); if (isset($z[$raum])) { unset($z[$raum]); SZ_zustand($z); } }
    SZ_raeumeGeaendert($text);
    if ($art === 'loeschen') { SZ_einrichtenDaten([], [], true); return ['ok' => true, 'neu' => $n]; }
    return ['ok' => true] + ($art === 'anlegen' ? ['raum' => $raum] : []);
}
function SZ_sLampeVerschieben(int $lampe, int $raum): array
{
    $s = LA_struktur();
    if (!isset($s['lampen'][(string)$lampe])) return ['fehler' => ['Lampe nicht gefunden']];
    if ($raum !== 0 && !isset($s['raeume'][(string)$raum])) return ['fehler' => ['Bitte einen Raum wählen']];
    if ((int)($s['lampen'][(string)$lampe]['r'] ?? 0) === $raum) return ['ok' => true];
    $s['lampen'][(string)$lampe]['r'] = $raum;
    LA_struktur($s);
    SZ_raeumeGeaendert('„' . $s['lampen'][(string)$lampe]['n'] . '“ liegt jetzt in „' . ($raum ? $s['raeume'][(string)$raum]['n'] : 'Neu') . '“');
    return ['ok' => true];
}
// Öffentlich: Bereiche anlegen, umbenennen, löschen (nur leer)
function Szene_BereichAendern(string $art, int $bereich, string $name): array
{
    $s = LA_struktur();
    if ($art !== 'anlegen' && !isset($s['bereiche'][(string)$bereich])) return ['fehler' => ['Bereich nicht gefunden']];
    if ($art !== 'loeschen') {
        $name = SZ_raumName($name);
        if ($name === null) return ['fehler' => ['Bitte einen Namen eingeben (höchstens 40 Zeichen)']];
        foreach ((array)$s['bereiche'] as $b => $x) if ((int)$b !== $bereich && mb_strtolower((string)$x['n']) === mb_strtolower($name)) return ['fehler' => ["Einen Bereich „{$name}“ gibt es schon"]];
    }
    if ($art === 'anlegen') { $bereich = LA_neueNr($s); $s['bereiche'][(string)$bereich] = ['n' => $name, 'p' => 1 + max(array_merge([0], array_map(fn($x) => (int)($x['p'] ?? 0), (array)$s['bereiche'])))]; $text = "Bereich „{$name}“ angelegt"; }
    elseif ($art === 'umbenennen') { $alt = $s['bereiche'][(string)$bereich]['n']; $s['bereiche'][(string)$bereich]['n'] = $name; $text = "Bereich „{$alt}“ heißt jetzt „{$name}“"; }
    else {
        foreach ((array)$s['raeume'] as $r) if ((int)($r['b'] ?? 0) === $bereich) return ['fehler' => ['Im Bereich liegen noch Räume – erst verschieben oder löschen']];
        $text = 'Bereich „' . $s['bereiche'][(string)$bereich]['n'] . '“ gelöscht'; unset($s['bereiche'][(string)$bereich]);
    }
    LA_struktur($s);
    SZ_raeumeGeaendert($text);
    return ['ok' => true, 'bereich' => $bereich];
}

// v41: Einrichten & Aufräumen mit der Struktur: doppelte Lampen im selben Raum zusammenführen (es bleibt die mit den meisten Einstellungen),
// Lampe im Raum und zusätzlich in „Neu“, Lampen ohne Gerät, doppelte Einträge in Nachtlicht/Ausnahmen/Rückkehr, Namen aus der Hue-App, Datenreste.
function SZ_sEinrichten(bool $ausfuehren): array
{
    LA_eigen(0, true);
    $s = LA_struktur(); $punkte = []; $loeschen = []; $umhaengen = []; $namen = [];
    $p = function (string $art, string $text, bool $tun = true) use (&$punkte) { $punkte[] = ['art' => $art, 'text' => $text, 'tun' => $tun]; };
    $wo = fn(int $nr) => '„' . ($s['lampen'][(string)$nr]['n'] ?? $nr) . '“ (' . (!empty($s['lampen'][(string)$nr]['r']) ? ($s['raeume'][(string)$s['lampen'][(string)$nr]['r']]['n'] ?? '?') : 'Neu') . ')';
    $schluessel = function (int $z): string {
        $typ = IPS_ObjectExists($z) && IPS_GetObject($z)['ObjectType'] === 2 ? 'kanal' : 'geraet';
        return SZ_lampenSchluessel(['ziel' => $z, 'sys' => $typ === 'geraet' ? LA_system($z) : '', 'typ' => $typ]);
    };
    $imRaum = []; $inNeu = [];
    foreach ((array)$s['lampen'] as $nr => $l) {
        $z = (int)($l['z'] ?? 0);
        if ($z <= 0 || (!IPS_ObjectExists($z) && !LA_eigen($z))) { $loeschen[(int)$nr] = 'waise'; $p('waise', $wo((int)$nr) . ' – das Gerät gibt es nicht mehr → Lampe entfernen'); continue; }
        if (!empty($l['r'])) $imRaum[$schluessel($z)][(int)$l['r']][] = (int)$nr; else $inNeu[$schluessel($z)][] = (int)$nr;
    }
    $punktzahl = SZ_einrichtenBezuege();
    foreach ($imRaum as $k => $nachRaum) {
        if (count($nachRaum) > 1) $p('hinweis', 'Dieselbe Lampe liegt in mehreren Räumen: ' . implode(', ', array_map($wo, array_merge(...array_values($nachRaum)))) . ' – bitte selbst entscheiden, welcher Raum richtig ist', false);
        foreach ($nachRaum as $gleich) {
            if (count($gleich) < 2) continue;
            usort($gleich, fn($a, $b) => [($punktzahl[$b] ?? 0), $a] <=> [($punktzahl[$a] ?? 0), $b]);
            $bleibt = array_shift($gleich);
            foreach ($gleich as $weg) {
                $umhaengen[$weg] = $bleibt; $loeschen[$weg] = 'doppelt';
                $p('doppelt', $wo($weg) . ' und ' . $wo($bleibt) . ' sind dieselbe Lampe → ' . $wo($bleibt) . ' bleibt mit ' . (int)($punktzahl[$bleibt] ?? 0) . ' Einstellungen, übernimmt fehlende');
            }
        }
        foreach ($inNeu[$k] ?? [] as $nr) { $loeschen[$nr] = 'neu'; $p('neu', $wo($nr) . ' liegt schon in einem Raum → aus „Neu“ entfernen'); }
    }
    foreach (['nachtlicht' => 'Nachtlicht', 'ausnahmen' => 'Ausnahmen', 'rueckkehr' => 'Lampen beim Heimkommen'] as $teil => $titel) {
        $l = array_map('intval', (array)($s[$teil] ?? []));
        if (count($l) !== count(array_unique($l))) $p('gruppe', "Lampen stehen doppelt in „{$titel}“ → einmal behalten");
    }
    $map = LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)');
    foreach ((array)$s['lampen'] as $nr => $l) {
        if (isset($loeschen[(int)$nr]) || !($e = LA_eigen((int)$l['z'])) || $e['art'] !== 'lampe') continue;
        $soll = trim((string)($map['lampen'][$e['rid']]['n'] ?? ''));
        if ($soll !== '' && trim((string)($l['n'] ?? '')) !== $soll) { $namen[(int)$nr] = $soll; $p('name', $wo((int)$nr) . ' → „' . $soll . '“ (Name aus der Hue-App)'); }
    }
    $reste = SZ_einrichtenDaten($umhaengen, array_keys($loeschen), false);
    if ($reste) $p('daten', "{$reste} Einträge zu Lampen/Räumen, die es nicht mehr gibt → entfernen");

    $offen = array_column(array_filter($punkte, fn($x) => !$x['tun']), 'text');
    if (!$ausfuehren || !array_filter($punkte, fn($x) => $x['tun'])) return ['punkte' => $punkte, 'erledigt' => [], 'offen' => $ausfuehren ? array_column($punkte, 'text') : $offen];

    $sich = ['zeit' => time(), 'daten' => [], 'struktur' => $s];
    foreach (['LS_Szenen', 'LS_Ausloeser', 'LS_Automatik', 'LS_Einstellungen', 'LS_Speicher', 'LS_Auffaelligkeiten', 'LS_Zustand'] as $i) $sich['daten'][$i] = LA_json($i, $i);
    LA_json('LS_EinrichtenSicherung', 'Einrichten Sicherung (intern)', $sich);
    $erledigt = [];
    $n = SZ_einrichtenDaten($umhaengen, array_keys($loeschen), true);      // erst die Daten (prüft gegen die Struktur vor dem Löschen)
    $s = LA_struktur();
    foreach ($namen as $nr => $soll) $s['lampen'][(string)$nr]['n'] = $soll;
    foreach (array_keys($loeschen) as $nr) unset($s['lampen'][(string)$nr]);
    foreach (['nachtlicht', 'ausnahmen', 'rueckkehr'] as $teil) {
        $neu = [];
        foreach (array_map('intval', (array)($s[$teil] ?? [])) as $l) { $l = $umhaengen[$l] ?? $l; if (isset($s['lampen'][(string)$l]) && !in_array($l, $neu, true)) $neu[] = $l; }
        $s[$teil] = $neu;
    }
    LA_struktur($s); LA_daten(true);
    if ($namen) $erledigt[] = count($namen) . ' Lampen wie in der Hue-App benannt';
    if ($umhaengen) $erledigt[] = count($umhaengen) . ' doppelte Lampen zusammengeführt';
    if ($loeschen) $erledigt[] = count($loeschen) . ' Einträge entfernt';
    if ($n) $erledigt[] = "{$n} Einträge in den Daten angepasst";
    LA_meldung('Skript', 'Einrichten & Aufräumen: ' . ($erledigt ? implode(', ', $erledigt) : 'nichts zu tun'));
    return ['punkte' => $punkte, 'erledigt' => $erledigt, 'offen' => $offen];
}

// ================= Hue-App angleichen (v38) =================
// Die Lichtsteuerung ist Hauptstelle für Räume: je Raum mit Hue-Lampen ein Hue-Raum mit genau diesen Lampen (Geräten). Vorhandene Hue-Räume
// werden weiter genutzt (Kennung bleibt – Schalterregeln und Szenen der Hue-App bleiben gültig), umbenannt und angepasst; fehlende angelegt;
// Hue-Räume ohne Gegenstück, die danach leer sind, gelöscht (die Bridge löscht dabei deren Szenen). Geräte, die keiner Lampe in einem Raum
// der Lichtsteuerung gehören (Schalter, Melder, Lampen in „Neu“), bleiben, wo sie sind. Bereiche optional als Zonen (nie gelöscht).
// Zustand in LS_HueRaeumeSync: aktiv (danach automatisch), zonen, seit. Im Modul: Teil der Bridge-Instanz.
function SZ_hueSync(?array $neu = null): array { return LA_json('LS_HueRaeumeSync', 'Hue-Räume angleichen (intern)', $neu); }
// Nach Raum-Änderungen (einmal am Laufende) die Bridge nachziehen – nur wenn „angeglichen“ eingeschaltet ist
function SZ_hueSyncPlanen(): void
{
    static $geplant = false;
    if ($geplant || empty(SZ_hueSync()['aktiv'])) return;
    $geplant = true;
    register_shutdown_function(function () { try { Szene_HueRaeumeAngleichen(null, true); } catch (Throwable $e) { LA_meldung('Bridge', 'Hue-Räume angleichen: ' . $e->getMessage(), 'fehler'); } });
}
// Raumtyp für die Hue-App (Symbol) aus dem Namen; sonst „other“
function SZ_hueArchetyp(string $name, bool $zone = false): string
{
    $n = mb_strtolower($name);
    $liste = $zone ? ['erdgeschoss' => 'downstairs', 'obergeschoss' => 'upstairs', 'dachgeschoss' => 'attic', 'keller' => 'downstairs', 'außen' => 'garden', 'aussen' => 'garden', 'garten' => 'garden']
                   : ['wohnzimmer' => 'living_room', 'küche' => 'kitchen', 'kueche' => 'kitchen', 'esszimmer' => 'dining', 'schlafzimmer' => 'bedroom', 'kinder' => 'kids_bedroom',
                      'bad' => 'bathroom', 'wc' => 'toilet', 'toilette' => 'toilet', 'gäste' => 'guest_room', 'büro' => 'office', 'arbeitszimmer' => 'office', 'flur' => 'hallway',
                      'diele' => 'hallway', 'treppe' => 'staircase', 'garage' => 'garage', 'garten' => 'garden', 'terrasse' => 'terrace', 'balkon' => 'balcony', 'eingang' => 'front_door',
                      'keller' => 'storage', 'schrank' => 'closet', 'wasch' => 'laundry_room', 'dach' => 'attic'];
    foreach ($liste as $k => $t) if (str_contains($n, $k)) return $t;
    return 'other';
}
// Plan: was müsste in der Bridge geändert werden? $mitDetails = Szenen/Regeln gelöschter Räume (für die Vorschau).
// Ergebnis: ['ok', 'raeume' (passende Hue-Räume), 'neu', 'loeschen', 'zonen', 'hinweise', 'unterschiede', 'intern' (für das Angleichen)] oder ['fehler']
function SZ_hueRaeumePlan(bool $zonen, bool $mitDetails): array
{
    $room = LA_hueAbruf('room'); $device = LA_hueAbruf('device'); $zone = $zonen ? LA_hueAbruf('zone') : [];
    if ($room === null || $device === null || $zone === null) return ['fehler' => ['Hue-Bridge nicht erreichbar']];
    $lichtGeraet = [];
    foreach ($device as $d) foreach ((array)($d['services'] ?? []) as $sv) if (($sv['rtype'] ?? '') === 'light') $lichtGeraet[(string)$sv['rid']] = (string)$d['id'];
    $map = (array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? []);
    LA_eigen(0, true);
    $hinweise = []; $zuRaum = []; $ls = [];
    foreach (Szene_RaumStruktur()['bereiche'] as $b) foreach ($b['raeume'] as $r) {
        $devs = []; $lichter = [];
        foreach ($r['lampen'] as $l) {
            $z = SZ_ziel((int)$l['id']);                                      // v41: auch aus der Struktur
            if ($z <= 0 || !IPS_ObjectExists($z)) continue;
            $e = LA_eigen($z);
            if ($e && $e['art'] === 'lampe') $rid = (string)$e['rid'];
            elseif (!$e && IPS_GetObject($z)['ObjectType'] === 1 && LA_system($z) === 'Hue') $rid = (string)Licht_HueKennung($z)['rid'];
            else continue;
            $dev = $lichtGeraet[$rid] ?? (string)($map[$rid]['d'] ?? '');
            if ($rid === '' || $dev === '') continue;
            if (isset($zuRaum[$dev]) && $zuRaum[$dev] !== $r['id']) { $hinweise[] = '„' . $l['name'] . '“ gehört zu einem Gerät mit mehreren Lampen, das schon in „' . $ls[$zuRaum[$dev]]['name'] . '“ liegt – in der Hue-App bleibt es dort'; continue; }
            $zuRaum[$dev] = $r['id']; $devs[$dev] = true; $lichter[$rid] = true;
        }
        $ls[$r['id']] = ['name' => mb_substr($r['name'], 0, 32), 'bereich' => $b['id'], 'bname' => mb_substr($b['name'], 0, 32), 'devs' => array_keys($devs), 'lichter' => array_keys($lichter)];
    }
    // Hue-Räume
    $H = [];
    foreach ($room as $x) {
        $kinder = [];
        foreach ((array)($x['children'] ?? []) as $c) if (($c['rtype'] ?? '') === 'device') $kinder[] = (string)$c['rid'];
        $H[(string)$x['id']] = ['name' => (string)($x['metadata']['name'] ?? ''), 'typ' => (string)($x['metadata']['archetype'] ?? 'other'), 'kinder' => $kinder, 'v1' => (string)($x['id_v1'] ?? '')];
    }
    // Zuordnung: meiste gemeinsame Lampen, bei Gleichstand gleicher Name
    $paare = [];
    foreach ($ls as $rid => $r) foreach ($H as $hid => $h) {
        $p = count(array_intersect($r['devs'], $h['kinder'])) * 10 + (mb_strtolower(trim($h['name'])) === mb_strtolower(trim($r['name'])) ? 5 : 0);
        if ($p > 0 && $r['devs']) $paare[] = [$p, $rid, $hid];
    }
    usort($paare, fn($a, $b) => $b[0] <=> $a[0]);
    $zuH = []; $vonH = [];
    foreach ($paare as [$p, $rid, $hid]) if (!isset($zuH[$rid]) && !isset($vonH[$hid])) { $zuH[$rid] = $hid; $vonH[$hid] = $rid; }
    // Soll je Hue-Raum
    $M = $zuRaum; $raeume = []; $loeschen = []; $neu = []; $ziel = []; $n = 0;
    $szenen = $mitDetails ? (array)LA_hueAbruf('scene') : [];
    $regeln = $mitDetails ? (array)LA_hueV1('rules') : [];
    foreach ($H as $hid => $h) {
        $fremd = array_values(array_filter($h['kinder'], fn($d) => !isset($M[$d])));   // Schalter, Melder, Lampen außerhalb der Räume
        if (isset($vonH[$hid])) {
            $r = $ls[$vonH[$hid]];
            $soll = array_values(array_unique(array_merge($fremd, $r['devs'])));
            $dazu = count(array_diff($r['devs'], $h['kinder'])); $weg = count(array_diff($h['kinder'], $soll));
            $um = trim($h['name']) !== $r['name'];
            $aendern = $um || $dazu || $weg;
            $raeume[] = ['hue' => $h['name'], 'ls' => $r['name'], 'umbenennen' => $um, 'dazu' => $dazu, 'weg' => $weg, 'aendern' => $aendern];
            $ziel[$hid] = $soll; if ($aendern) $n++;
        } else {
            $weg = count($h['kinder']) - count($fremd);
            if (!$fremd) {
                $sz = []; foreach ($szenen as $x) if (($x['group']['rid'] ?? '') === $hid && ($x['metadata']['appdata'] ?? '') !== SZ_MARKE) $sz[] = (string)($x['metadata']['name'] ?? '?');
                $rg = 0;
                if ($h['v1'] !== '') foreach ($regeln as $x) { $t = json_encode([$x['conditions'] ?? [], $x['actions'] ?? []], JSON_UNESCAPED_SLASHES); if (str_contains($t, '"' . $h['v1'] . '/') || str_contains($t, '"' . $h['v1'] . '"')) $rg++; }
                $loeschen[] = ['name' => $h['name'], 'szenen' => $sz, 'regeln' => $rg, 'id' => $hid]; $n++;
            } elseif ($weg) {
                $raeume[] = ['hue' => $h['name'], 'ls' => '', 'umbenennen' => false, 'dazu' => 0, 'weg' => $weg, 'aendern' => true];
                $ziel[$hid] = $fremd; $n++;
            }
        }
    }
    foreach ($ls as $rid => $r) if ($r['devs'] && !isset($zuH[$rid])) { $neu[] = ['name' => $r['name'], 'lampen' => count($r['devs']), 'raum' => $rid]; $n++; }
    // Zonen = Bereiche
    $zon = [];
    if ($zonen) {
        $Z = [];
        foreach ($zone as $x) $Z[mb_strtolower(trim((string)($x['metadata']['name'] ?? '')))] = ['id' => (string)$x['id'], 'lichter' => array_values(array_map(fn($c) => (string)$c['rid'], array_filter((array)($x['children'] ?? []), fn($c) => ($c['rtype'] ?? '') === 'light')))];
        $proB = [];
        foreach ($ls as $r) { $proB[$r['bereich']]['name'] = $r['bname']; $proB[$r['bereich']]['lichter'] = array_merge($proB[$r['bereich']]['lichter'] ?? [], $r['lichter']); }
        foreach ($proB as $bid => $b) {
            if (!$b['lichter']) continue;
            $vorh = $Z[mb_strtolower(trim($b['name']))] ?? null;
            $gleich = $vorh && !array_diff($b['lichter'], $vorh['lichter']) && !array_diff($vorh['lichter'], $b['lichter']);
            $zon[] = ['name' => $b['name'], 'art' => !$vorh ? 'neu' : ($gleich ? 'gleich' : 'aendern'), 'lampen' => count($b['lichter']), 'id' => $vorh['id'] ?? '', 'lichter' => $b['lichter']];
            if (!$gleich) $n++;
        }
    }
    return ['ok' => true, 'raeume' => $raeume, 'neu' => $neu, 'loeschen' => $loeschen, 'zonen' => $zon, 'hinweise' => array_values(array_unique($hinweise)), 'unterschiede' => $n,
            'intern' => ['H' => $H, 'ziel' => $ziel, 'zuH' => $zuH, 'ls' => $ls, 'M' => $M]];
}
// Öffentlich: Vorschau für die Oberfläche (ändert nichts). $zonen = null → wie zuletzt eingestellt (Standard: ja)
function Szene_HueRaeumeVorschau(?bool $zonen = null): array
{
    $sy = SZ_hueSync(); $zonen = $zonen ?? (bool)($sy['zonen'] ?? true);
    if (empty(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'])) return ['fehler' => ['Erst die Hue-Lampen einrichten: Verwaltung › Hue-Bridge › „Von der Bridge lesen“.']];
    $p = SZ_hueRaeumePlan($zonen, true);
    if (isset($p['fehler'])) return $p;
    unset($p['intern']);
    foreach ($p['loeschen'] as &$x) unset($x['id']);
    unset($x);
    foreach ($p['zonen'] as &$x) unset($x['id'], $x['lichter']);
    unset($x);
    return $p + ['aktiv' => !empty($sy['aktiv']), 'mitZonen' => $zonen, 'seit' => (int)($sy['seit'] ?? 0)];
}
// Öffentlich: Hue-Räume in der Bridge angleichen. $still = automatisch nach einer Raum-Änderung (Meldung nur bei Änderung/Fehler).
function Szene_HueRaeumeAngleichen(?bool $zonen = null, bool $still = false): array
{
    $sy = SZ_hueSync(); $zonen = $zonen ?? (bool)($sy['zonen'] ?? true);
    $p = SZ_hueRaeumePlan($zonen, false);
    if (isset($p['fehler'])) { if ($still) LA_meldung('Bridge', 'Hue-Räume nicht angeglichen: ' . $p['fehler'][0], 'hinweis'); return $p; }
    ['H' => $H, 'ziel' => $ziel, 'zuH' => $zuH, 'ls' => $ls] = $p['intern'];
    $fehler = []; $weg = false; $erg = ['geaendert' => 0, 'neu' => 0, 'geloescht' => 0, 'zonen' => 0]; $geaendert = [];
    $anfrage = function (string $m, string $pfad, ?array $inhalt = null) use (&$fehler, &$weg): ?array {
        if ($weg) return null;
        LA_hueTakt(false);
        $r = LA_hueAnfrage($m, $pfad, $inhalt);
        if (LA_hueOk($r)) return $r;
        if ($r['code'] === 0) $weg = true;
        $fehler[] = "{$m} {$pfad}: " . ($r['fehler'][0] ?? ('Antwort ' . $r['code']));
        return null;
    };
    $kinder = fn(array $devs) => array_map(fn($d) => ['rid' => $d, 'rtype' => 'device'], array_values($devs));
    // 1. Lampen, die einen Hue-Raum verlassen, zuerst herausnehmen (ein Gerät kann nur in einem Raum sein)
    foreach ($ziel as $hid => $soll) {
        $bleiben = array_values(array_intersect($H[$hid]['kinder'], $soll));
        if (count($bleiben) < count($H[$hid]['kinder']) && $anfrage('PUT', 'room/' . $hid, ['children' => $kinder($bleiben)])) { $H[$hid]['kinder'] = $bleiben; $geaendert[$hid] = true; }
    }
    foreach ($p['loeschen'] as $x) {                                       // gelöschte Räume: Lampen ebenfalls zuerst heraus
        if ($H[$x['id']]['kinder']) $anfrage('PUT', 'room/' . $x['id'], ['children' => []]);
    }
    // 2. Neue Hue-Räume
    $neuH = [];
    foreach ($p['neu'] as $x) {
        $r = $ls[$x['raum']];
        $a = $anfrage('POST', 'room', ['metadata' => ['name' => $r['name'], 'archetype' => SZ_hueArchetyp($r['name'])], 'children' => $kinder($r['devs'])]);
        if ($a && !empty($a['daten'][0]['rid'])) { $neuH[$x['raum']] = (string)$a['daten'][0]['rid']; $erg['neu']++; }
    }
    // 3. Vorhandene: Name und Lampen
    foreach ($zuH as $rid => $hid) {
        $soll = $ziel[$hid]; $inhalt = [];
        if (array_diff($soll, $H[$hid]['kinder']) || array_diff($H[$hid]['kinder'], $soll)) $inhalt['children'] = $kinder($soll);
        if (trim($H[$hid]['name']) !== $ls[$rid]['name']) $inhalt['metadata'] = ['name' => $ls[$rid]['name'], 'archetype' => $H[$hid]['typ'] ?: 'other'];
        if ($inhalt && $anfrage('PUT', 'room/' . $hid, $inhalt)) $geaendert[$hid] = true;
    }
    $erg['geaendert'] = count($geaendert);
    // 4. Leere Hue-Räume ohne Gegenstück löschen
    foreach ($p['loeschen'] as $x) if ($anfrage('DELETE', 'room/' . $x['id'])) $erg['geloescht']++;
    // 5. Zonen
    foreach ($p['zonen'] as $z) {
        if ($z['art'] === 'gleich') continue;
        $ch = array_map(fn($l) => ['rid' => $l, 'rtype' => 'light'], $z['lichter']);
        $ok = $z['art'] === 'neu' ? $anfrage('POST', 'zone', ['metadata' => ['name' => $z['name'], 'archetype' => SZ_hueArchetyp($z['name'], true)], 'children' => $ch])
                                  : $anfrage('PUT', 'zone/' . $z['id'], ['children' => $ch]);
        if ($ok) $erg['zonen']++;
    }
    $sum = array_sum($erg);
    // 6. Eigene Gruppen auffrischen und die Räume der Lichtsteuerung mit „ihrem“ Hue-Raum verknüpfen
    if ($sum) {
        LA_hueEinrichten();
        LA_eigen(0, true); LA_daten(true);
        $gr = [];
        foreach ((array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['gruppen'] ?? []) as $g) if (($g['typ'] ?? '') === 'room') $gr[(string)$g['raum']] = (int)$g['i'];
        $s = LA_struktur();                                               // Hue-Raum je Raum der Lichtsteuerung (Struktur)
        foreach ($zuH + $neuH as $rid => $hid) if (!empty($gr[$hid]) && isset($s['raeume'][(string)$rid])) $s['hueRaum'][(string)$rid] = [(int)$gr[$hid]];
        foreach ((array)($s['hueRaum'] ?? []) as $r => $gs) {             // Gruppen, die es in der Bridge nicht mehr gibt
            $gs = array_values(array_filter((array)$gs, fn($g) => LA_eigen((int)$g) !== null));
            if ($gs) $s['hueRaum'][$r] = $gs; else unset($s['hueRaum'][$r]);
        }
        LA_struktur($s);
        LA_eigen(0, true); LA_daten(true);
        Szene_HueGruppenLesen();
        SZ_bridgeAbgleichPlanen();
    }
    if (!$still || $sum || $fehler) SZ_hueSync(['aktiv' => true, 'zonen' => $zonen, 'seit' => (int)($sy['seit'] ?? 0) ?: time()]);
    $text = [];
    if ($erg['geaendert']) $text[] = "{$erg['geaendert']} Hue-Räume angepasst";
    if ($erg['neu']) $text[] = "{$erg['neu']} neu angelegt";
    if ($erg['geloescht']) $text[] = "{$erg['geloescht']} gelöscht";
    if ($erg['zonen']) $text[] = "{$erg['zonen']} Zonen";
    if ($text || !$still) LA_meldung('Bridge', 'Hue-App angeglichen: ' . ($text ? implode(', ', $text) : 'schon gleich'));
    if ($fehler) LA_meldung('Bridge', 'Hue-App angleichen – nicht alles geklappt: ' . implode('; ', array_slice($fehler, 0, 3)), 'fehler');
    return ['ok' => !$fehler, 'fehler' => $fehler] + $erg;
}

// ================= Einrichten & Aufräumen (v33) =================
// Bringt die Lichtsteuerung in den Soll-Zustand. $ausfuehren = false: nur prüfen (ändert nichts), true: in Ordnung bringen.
// Ergebnis: ['punkte' => [['art', 'text', 'tun']], 'erledigt' => [Texte], 'offen' => [Texte]]. Ändert nur Objekte UNTER der Lichtsteuerung.
// Vor dem Ändern Sicherung in LS_EinrichtenSicherung (Daten + gelöschte Links: Name, Ort, Ziel). Im Modul: ApplyChanges / Knopf „Prüfen“.
//  1. Links auf Lampen/Gruppen des Hue-Moduls mit eigenem Gegenstück → umstellen (nur wenn die Räume schon umgestellt sind)
//  2. Doppelte Links im selben Raum → zusammenführen: es bleibt der Link, der schon auf die eigene Hue-Lampe zeigt (hat die Effekte;
//     vor allem nicht der, der noch aufs Modul zeigt – der wird nicht umgestellt, sondern gelöscht), sonst der mit den meisten
//     Einstellungen; fehlende Einstellungen kommen
//     vom anderen (Szenen-Werte, Raumszenen, Tasten, Rückkehr-Licht, Favoriten), dann wird der andere gelöscht.
//     Dieselbe Lampe in ZWEI Räumen: nur Hinweis (welcher Raum richtig ist, entscheidest du).
//  3. Lampe im Raum UND in „Neu“ → Link in „Neu“ löschen; doppelte Links in Nachtlicht/Ausnahmen/Rückkehr → einer bleibt
//  3b. Links auf eigene Hue-Lampen heißen wie in der Hue-App (v36)
//  4. Links ohne Ziel (Lampe gelöscht) → löschen
//  5. Datenreste: Einträge zu Links/Räumen, die es nicht mehr gibt → entfernen
function Szene_Einrichten(bool $ausfuehren = false): array { return SZ_sEinrichten($ausfuehren); }

// Wie viele Einstellungen hängen an jedem Link? (Szenen-Werte, Raumszenen, Tasten, Rückkehr-Licht, Favoriten)
function SZ_einrichtenBezuege(): array
{
    $n = [];
    $d = SZ_daten();
    foreach ((array)$d['anpassungen'] as $sz) foreach ((array)$sz as $m) foreach (array_keys((array)$m) as $l) $n[(int)$l] = ($n[(int)$l] ?? 0) + 1;
    foreach ((array)$d['raumszenen'] as $liste) foreach ((array)$liste as $s) foreach (array_keys((array)($s['lampen'] ?? [])) as $l) $n[(int)$l] = ($n[(int)$l] ?? 0) + 1;
    foreach ((array)(LA_json('LS_Ausloeser', 'Auslöser (intern)')['geraete'] ?? []) as $g) foreach ((array)($g['tasten'] ?? []) as $t) {
        foreach ((array)($t['lampen'] ?? []) as $l) $n[(int)$l] = ($n[(int)$l] ?? 0) + 1;
        if (preg_match('/^l:(\d+)$/', (string)($t['ziel'] ?? ''), $m)) $n[(int)$m[1]] = ($n[(int)$m[1]] ?? 0) + 1;
    }
    foreach ((array)(LA_json('LS_Automatik', 'Automatik (intern)')['rueckkehr'] ?? []) as $r) foreach (array_keys((array)($r['lampen'] ?? [])) as $l) $n[(int)$l] = ($n[(int)$l] ?? 0) + 1;
    foreach (array_keys((array)(SZ_einst()['_favoriten'] ?? [])) as $k) if (preg_match('/^l:(\d+)$/', (string)$k, $m)) $n[(int)$m[1]] = ($n[(int)$m[1]] ?? 0) + 1;
    return $n;
}
// Daten umhängen ($umhaengen: weg => bleibt) und Reste entfernen (Links in $weg oder nicht mehr vorhanden, Räume weg).
// $schreiben = false: nur zählen. Gibt die Anzahl der geänderten Einträge zurück.
function SZ_einrichtenDaten(array $umhaengen, array $weg, bool $schreiben): int
{
    $n = 0;
    $struktur = LA_strukturCache();                                       // Lampen/Räume der Struktur sind keine Objekte
    $gibt = function ($l) use ($weg, $struktur): bool { $l = (int)$l; return $l > 0 && !in_array($l, $weg, true) && isset($struktur['lampen'][(string)$l]); };
    // Map lampe => Eintrag: weg → bleibt (wenn dort leer), Reste raus
    $karte = function (array $m) use ($umhaengen, $gibt, &$n): array {
        foreach ($umhaengen as $w => $b) if (array_key_exists($w, $m) || array_key_exists((string)$w, $m)) {
            if (!array_key_exists($b, $m)) $m[$b] = $m[$w];
            unset($m[$w]); $n++;
        }
        foreach (array_keys($m) as $l) if (!$gibt($l)) { unset($m[$l]); $n++; }
        return $m;
    };
    $liste = function (array $a) use ($umhaengen, $gibt, &$n): array {
        $neu = [];
        foreach ($a as $l) {
            $l = (int)$l; if (isset($umhaengen[$l])) { $l = $umhaengen[$l]; $n++; }
            if (!$gibt($l)) { $n++; continue; }
            if (!in_array($l, $neu, true)) $neu[] = $l; else $n++;
        }
        return $neu;
    };
    $raumGibt = fn($r) => (int)$r > 0 && isset($struktur['raeume'][(string)(int)$r]);

    $d = SZ_daten(); $alt = $d;
    foreach ($d['anpassungen'] as $r => $sz) {
        if (!$raumGibt($r)) { unset($d['anpassungen'][$r]); $n++; continue; }
        foreach ((array)$sz as $id => $m) $d['anpassungen'][$r][$id] = $karte((array)$m);
    }
    foreach ($d['raumszenen'] as $r => $ls) {
        if (!$raumGibt($r)) { unset($d['raumszenen'][$r]); $n++; continue; }
        foreach ((array)$ls as $i => $s) if (isset($s['lampen'])) $d['raumszenen'][$r][$i]['lampen'] = $karte((array)$s['lampen']);
    }
    if ($schreiben && $d !== $alt) SZ_daten($d);

    $a = LA_json('LS_Ausloeser', 'Auslöser (intern)'); $aAlt = $a;
    foreach ((array)($a['geraete'] ?? []) as $k => $g) {
        if (isset($g['lampen'])) $a['geraete'][$k]['lampen'] = $liste((array)$g['lampen']);
        foreach ((array)($g['tasten'] ?? []) as $t => $x) {
            if (isset($x['lampen'])) $a['geraete'][$k]['tasten'][$t]['lampen'] = $liste((array)$x['lampen']);
            if (preg_match('/^l:(\d+)$/', (string)($x['ziel'] ?? ''), $m)) {
                $l = (int)$m[1]; if (isset($umhaengen[$l])) { $a['geraete'][$k]['tasten'][$t]['ziel'] = 'l:' . $umhaengen[$l]; $n++; }
                elseif (!$gibt($l)) { $a['geraete'][$k]['tasten'][$t]['ziel'] = ''; $n++; }
            }
        }
    }
    if ($schreiben && $a !== $aAlt) LA_json('LS_Ausloeser', 'Auslöser (intern)', $a);

    $au = LA_json('LS_Automatik', 'Automatik (intern)'); $auAlt = $au;
    foreach ((array)($au['rueckkehr'] ?? []) as $ph => $r) if (isset($r['lampen'])) $au['rueckkehr'][$ph]['lampen'] = $karte((array)$r['lampen']);
    if ($schreiben && $au !== $auAlt) LA_json('LS_Automatik', 'Automatik (intern)', $au);

    $e = SZ_einst(); $eAlt = $e;
    if (is_array($e['_favoriten'] ?? null)) {
        foreach ($e['_favoriten'] as $k => $f) {
            if (!preg_match('/^l:(\d+)$/', (string)$k, $m)) continue;
            $l = (int)$m[1];
            if (isset($umhaengen[$l])) { if (!isset($e['_favoriten']['l:' . $umhaengen[$l]])) $e['_favoriten']['l:' . $umhaengen[$l]] = $f; unset($e['_favoriten'][$k]); $n++; }
            elseif (!$gibt($l)) { unset($e['_favoriten'][$k]); $n++; }
        }
    }
    if ($schreiben && $e !== $eAlt) SZ_einst($e);

    // Laufende Daten: Speicher und Hinweise zu Links, die es nicht mehr gibt (ohne Zählung – nur aufräumen)
    if ($schreiben) {
        $sp = LA_speicher(); $spAlt = $sp;
        foreach (array_keys($sp) as $l) if (!$gibt($l)) unset($sp[$l]);
        if ($sp !== $spAlt) LA_speicher($sp);
        $f = SZ_auff(); $fAlt = $f;
        foreach (['befehl', 'stumm'] as $t) foreach (array_keys($f[$t]) as $l) if (!$gibt($l)) unset($f[$t][$l]);
        foreach (['reagiert', 'extra'] as $t) foreach ($f[$t] as $k => $x) if (!$gibt($x['lampe'] ?? 0)) unset($f[$t][$k]);
        if ($f !== $fAlt) SZ_auff($f);
    }
    return $n;
}

// ================= Hausszenen aus Räumen =================
// Eine Hausszene legt für jeden Raum eine Szene fest (Vorlage, Raumszene, „aus“ oder „keep“ = unverändert).
// Räume ohne eigene Angabe bekommen den Wert „rest“.
function Szene_Hausszenen(): array
{
    return array_values(SZ_daten()['hausszenen']);
}
function SZ_hausszene(string $id): ?array
{
    foreach (SZ_daten()['hausszenen'] as $h) if ($h['id'] === $id) return $h;
    return null;
}
function Szene_HausszeneSpeichern(?string $id, string $name, array $raeume, string $rest): array
{
    $name = trim($name);
    if ($f = SZ_nameFrei($name, 0, $id, true)) return ['fehler' => [$f]];
    if (!in_array($rest, ['keep', 'aus'], true)) $rest = 'keep';
    $alle = Szene_Raeume(); $zu = [];
    foreach ($raeume as $rid => $sz) {
        $rid = (int)$rid; $sz = (string)$sz;
        if (!isset($alle[$rid])) continue;
        if ($sz === '' || $sz === $rest) continue;                          // entspricht „übrige Räume“
        if ($sz !== 'keep' && $sz !== 'aus' && SZ_finde($rid, $sz) === null) return ['fehler' => ["Unbekannte Szene in „{$alle[$rid]['name']}“"]];
        $zu[$rid] = $sz;
    }
    $d = SZ_daten();
    $neu = ['id' => $id ?: SZ_neueId('h'), 'name' => $name, 'raeume' => (object)$zu, 'rest' => $rest];
    $gef = false;
    foreach ($d['hausszenen'] as &$h) if ($h['id'] === $neu['id']) { $h = $neu; $gef = true; }
    unset($h);
    if (!$gef) $d['hausszenen'][] = $neu;
    SZ_daten($d);
    return ['ok' => true, 'id' => $neu['id']];
}
function Szene_HausszeneLoeschen(string $id): array
{
    $d = SZ_daten();
    $d['hausszenen'] = array_values(array_filter($d['hausszenen'], fn($h) => $h['id'] !== $id));
    SZ_daten($d);
    return ['ok' => true];
}
// Eine Raumszene/Vorlage eines Raums in eine bestehende Hausszene übernehmen
function Szene_HausszeneRaumSetzen(string $id, int $raum, string $szene): array
{
    $h = SZ_hausszene($id);
    if (!$h) return ['fehler' => ['Hausszene nicht gefunden']];
    $r = (array)$h['raeume']; $r[$raum] = $szene;
    return Szene_HausszeneSpeichern($id, $h['name'], $r, $h['rest'] ?? 'keep');
}
// Einträge je Lampe für eine Hausszene (ohne auszuführen)
function SZ_hausszeneEintraege(array $h): array
{
    $e = []; $raeume = (array)$h['raeume']; $rest = $h['rest'] ?? 'keep'; $aktiv = [];
    foreach (array_keys(Szene_Raeume()) as $rid) {
        $sz = (string)($raeume[$rid] ?? $raeume[(string)$rid] ?? $rest);
        if ($sz === 'keep') continue;
        $id = SZ_finde($rid, $sz);
        if ($id === null) continue;
        foreach (SZ_eintraege($rid, $id) ?? [] as $lid => $x) $e[$lid] = $x;
        $aktiv[$rid] = $id;
    }
    return [$e, $aktiv];
}
function Szene_HausszeneAnwenden(string $id): array
{
    $h = SZ_hausszene($id);
    if (!$h) return ['fehler' => ['Hausszene nicht gefunden']];
    [$e, $aktiv] = SZ_hausszeneEintraege($h);
    $rest = $e; $ueberBridge = 0;
    foreach ($aktiv as $rid => $sid) if (SZ_bridgeAbrufen((int)$rid, (string)$sid, $rest)) $ueberBridge++;
    $b = $rest ? SZ_ausfuehren($rest) : [];
    $b['bridge'] = $ueberBridge;
    foreach ($aktiv as $rid => $sid) {
        $an = false;
        foreach (SZ_lampenImRaum($rid) as $lid) if ((($e[$lid]['mode'] ?? '') === 'on')) { $an = true; break; }
        SZ_setzeZustand($rid, $an ? $sid : 'aus', null);
    }
    $b['fehler'] = Licht_Fehler();
    return $b;
}

// ================= Szenen-Editor (Verwaltung) =================
// Eine Szene = Grundlicht + Räume (+ optional „Lampen einzeln“ je Raum) + Hausszene ja/nein + übrige Räume bei Hausszene
function Szene_SzeneDetails(string $id): array
{
    $t = SZ_vorlage($id);
    if (!$t) return ['fehler' => ['Szene nicht gefunden']];
    $d = SZ_daten(); $alle = array_keys(Szene_Raeume()); $eigen = [];
    $raeume = $t['raeume'] === null ? $alle : array_values(array_intersect($alle, array_map('intval', (array)$t['raeume'])));
    foreach ($raeume as $rid) if (isset($d['anpassungen'][$rid][$id])) $eigen[$rid] = (object)$d['anpassungen'][$rid][$id];
    return ['ok' => true, 'id' => $id, 'name' => $t['name'], 'bri' => $t['bri'], 'ct' => $t['ct'], 'color' => $t['color'], 'nacht' => (bool)$t['nacht'],
            'haus' => (bool)$t['haus'], 'rest' => $t['rest'] ?? 'keep', 'alle' => $t['raeume'] === null, 'raeume' => $raeume, 'eigen' => (object)$eigen];
}
function SZ_editorPruefen(array $p): array
{
    $alle = array_keys(Szene_Raeume());
    $raeume = array_values(array_intersect($alle, array_map('intval', (array)($p['raeume'] ?? []))));
    $eigen = [];
    foreach ((array)($p['eigen'] ?? []) as $rid => $lampen) if (in_array((int)$rid, $raeume, true)) $eigen[(int)$rid] = SZ_lampenPruefen((int)$rid, (array)$lampen);
    $t = ['bri' => max(1, min(100, (int)($p['bri'] ?? 50))), 'ct' => max(2000, min(6500, (int)($p['ct'] ?? 2700))),
          'color' => (!empty($p['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$p['color'])) ? strtoupper($p['color']) : null,
          'nacht' => !empty($p['nacht']), 'haus' => !empty($p['haus']), 'rest' => ($p['rest'] ?? '') === 'aus' ? 'aus' : 'keep',
          'raeume' => count($raeume) === count($alle) ? null : $raeume];
    return [$t, $raeume, $eigen];
}
function Szene_SzeneSpeichern(array $p): array
{
    $id = isset($p['id']) && $p['id'] !== '' && $p['id'] !== null ? (string)$p['id'] : null;
    $name = trim((string)($p['name'] ?? ''));
    if ($f = SZ_nameFrei($name, 0, $id, true)) return ['fehler' => [$f]];
    [$t, $raeume, $eigen] = SZ_editorPruefen($p);
    if (!$raeume) return ['fehler' => ['Bitte mindestens einen Raum wählen']];
    $d = SZ_daten();
    if ($id === null) { $id = SZ_neueId('t'); $d['vorlagen'][] = ['id' => $id, 'name' => $name] + $t; }
    else {
        $gef = false;
        foreach ($d['vorlagen'] as &$v) if ($v['id'] === $id) { $v = array_merge($v, ['name' => $name], $t); $gef = true; }
        unset($v);
        if (!$gef) return ['fehler' => ['Szene nicht gefunden']];
    }
    foreach ($d['anpassungen'] as $rid => $a) unset($d['anpassungen'][$rid][$id]);
    foreach ($eigen as $rid => $e) $d['anpassungen'][$rid][$id] = $e;
    SZ_daten($d);
    return ['ok' => true, 'id' => $id];
}
// Einträge je Lampe für den Editor-Stand (Testen, Vorhersage) – ohne zu speichern
function SZ_editorEintraege(array $p): array
{
    [$t, $raeume, $eigen] = SZ_editorPruefen($p);
    $e = [];
    foreach ($raeume as $rid) {
        if (isset($eigen[$rid])) { $e += $eigen[$rid]; continue; }
        foreach (SZ_lampenImRaum($rid) as $id) $e[$id] = ['mode' => 'on', 'bri' => $t['bri'], 'ct' => $t['ct'], 'color' => $t['color']];
    }
    return $e;
}
function Szene_SzeneTesten(array $p): array
{
    $e = SZ_editorEintraege($p);
    $b = $e ? SZ_ausfuehren($e) : [];
    $b['fehler'] = Licht_Fehler();
    return $b;
}
