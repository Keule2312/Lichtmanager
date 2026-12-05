<?php
// Lichtsteuerung – Erkennung v7 (Bibliothek des Moduls IPSLight, Bereich „Verwaltung › Räume › Neue Lampen“)
// Sucht Lampen im Objektbaum, die noch keinem Raum zugeordnet sind, und trägt sie auf Wunsch in die Ablage „Struktur“ ein.
// v7: nur noch Struktur (keine Links unter „Räume“/„Ignoriert“); Hue-Lampen kommen nur noch als eigene Instanzen „Hue Gerät“ – Instanzen des
//     früheren Hue-Moduls werden nicht mehr vorgeschlagen.
// v6: Im Modul schlägt sie die eigenen Hue-Lampen (Instanzen „Hue Lampe“ unter der Kern-Instanz) immer vor – auch bei einer Neuinstallation.
// v5: Stufe A – mit der Ablage „Struktur“ (Adapter v28): zugeordnete/neue/ignorierte Lampen aus der Struktur, Übernehmen/Ignorieren schreiben
//     dorthin statt Links anzulegen.
// v4: Raum-Vorschlag für Hue-Lampen aus der Hue-App: liegt die Lampe dort in einem Raum, der in der Lichtsteuerung genauso heißt.
// v3: Hue-Lampen werden an ihrer Bridge-Kennung erkannt: Ist dieselbe Lampe schon zugeordnet (z. B. als eigene Hue-Lampe), wird die
//     Instanz des Hue-Moduls nicht mehr vorgeschlagen (vorher entstanden so wieder doppelte Links). Nach der Umstellung auf eigene
//     Hue-Lampen wird statt der Modul-Instanz die eigene Hue-Lampe vorgeschlagen – auch neue Lampen, die es nur in der Bridge gibt.

const ER_LICHT  = '/licht|lampe|leuchte|light|lamp|spot|strip|stripe|\bled\b|stehl|pendel|nachtl|lichterkette|bulb/i';
const ER_KEIN   = '/steckdose|plug|pumpe|heiz|ventil|thermostat|roll+aden|jalousie|markise|rollo|shutter|blind|t(ü|ue)r|\btor\b|alarm|sirene|l(ü|ue)fter|\bfan\b|kamera|camera|radio|lautsprecher|speaker|awtrix|pixel|display|wallbox|charg|w(ä|ae)rmepumpe|boiler|bew(ä|ae)sser/i';
const ER_HUE_SKIP = '/group|gruppe|room|zone|scene|szene|bridge|sensor|motion|button|config|konfig|discovery|splitter|gateway/i';
const ER_EIGEN_ROLLE = ['on' => 'schalten', 'bri' => 'dimmen', 'ct' => 'weißton', 'farbe' => 'farbe'];   // v3: Variablen eigener Hue-Lampen
const ER_MEDIA  = '/~volume|~playback|~shuffle|~repeat|~mute/i';
const ER_SENSOR = '/~temperature|~humidity|°C|feuchte/i';

// Rolle einer Variable für die Erkennung (feiner als im Adapter: unterscheidet "schalten" und "schalten?")
function ER_rolle(int $vid): string
{
    $v = IPS_GetVariable($vid);
    if (!LA_hatAktion($v)) return '';
    $o = IPS_GetObject($vid);
    $pr = LA_praes($vid); $cap = $pr['cap'] ?? ''; $suf = $pr['suffix'] ?? ''; $prof = LA_profil($v);
    if (preg_match('/rollladen|shutter/i', $cap)) return '';
    $praes = '';
    foreach ($v as $k => $val) if (stripos($k, 'Presentation') !== false && !empty($val)) $praes .= ' ' . json_encode($val);
    $t = $o['ObjectIdent'] . ' ' . $o['ObjectName'] . ' ' . $prof . $praes . ' ' . $cap;
    $typ = $v['VariableType'];
    if ($typ === 0) {
        if (preg_match('/schalter|switch/i', $cap)) return 'schalten';
        return preg_match('/state|status|\bon\b|power|switch|schalt|an\/aus|ein\/aus|licht|light/i', $t) ? 'schalten' : 'schalten?';
    }
    if ($typ === 1 || $typ === 2) {
        if (stripos($prof, '~Intensity') === 0) return 'dimmen';
        if (stripos($prof, '~HexColor') === 0)  return 'farbe';
        if (stripos($prof, '~TWColor') === 0)   return 'weißton';
        $min = $pr['min'] ?? 0; $max = $pr['max'] ?? 0;
        if ($suf === 'K' || ($min >= 1000 && $max > 0 && $max <= 10000)) return 'weißton';
        if (preg_match('/farbe|colou?r/i', $cap)) return 'farbe';
        if ($suf === '%') return 'dimmen';
        if (preg_match('/kelvin|\bct\b|twcolor|farbtemp|colou?r.?temp|wei(ß|ss)ton/i', $t)) return 'weißton';
        if (preg_match('/hexcolor|colou?r|farbe|\brgb/i', $t)) return 'farbe';
        if (preg_match('/intensity|bright|helligkeit|dimm|level|\bdim\b/i', $t)) return 'dimmen';
    }
    return '';
}
function ER_istUnter(int $id, int $root): bool
{
    while ($id > 0) { if ($id === $root) return true; $id = IPS_GetParent($id); }
    return false;
}
function ER_capsText(array $rollen): string
{
    if (in_array('farbe', $rollen)) return 'Farbe';
    if (in_array('weißton', $rollen)) return 'Weißton';
    if (in_array('dimmen', $rollen)) return 'Dimmbar';
    return 'Schalten';
}

// Alle Objekte mit Licht-typischen Variablen, bewertet von 0 bis 100
function ER_kandidaten(int $root): array
{
    $gruppen = [];
    foreach (IPS_GetVariableList() as $vid) { $p = IPS_GetParent($vid); if ($p > 0) $gruppen[$p][] = $vid; }
    $erg = [];
    foreach ($gruppen as $cid => $vars) {
        if (ER_istUnter($cid, $root)) continue;                        // eigene Objekte der Lichtsteuerung ignorieren
        $pfad = IPS_GetLocation($cid);
        $modul = IPS_GetObject($cid)['ObjectType'] === 1 ? IPS_GetInstance($cid)['ModuleInfo']['ModuleName'] : '';
        $sys  = LA_system($cid);
        if ($sys === 'Hue' && preg_match(ER_HUE_SKIP, $modul)) continue;
        $proVar = [];
        foreach ($vars as $vid) { $r = ER_rolle($vid); if ($r !== '') $proVar[$vid] = $r; }
        $r = array_values(array_unique($proVar));
        if (!array_intersect($r, ['schalten', 'schalten?', 'dimmen', 'farbe'])) continue;
        $mm = '';
        foreach ($vars as $vid) { $pr = LA_praes($vid); $mm .= ' ' . LA_profil(IPS_GetVariable($vid)) . ' ' . ($pr['suffix'] ?? '') . ' ' . ($pr['cap'] ?? ''); }
        $lichtR = (bool)array_intersect($r, ['dimmen', 'farbe', 'weißton']);
        if (preg_match(ER_MEDIA, $mm)) continue;
        if (!$lichtR && preg_match(ER_SENSOR, $mm)) continue;

        $s = 0;
        if ($sys === 'Hue')   $s += 40;
        if ($sys === 'Govee') $s += 20;
        if (in_array('schalten', $r)) $s += 25; elseif (in_array('schalten?', $r)) $s += 10;
        if (in_array('dimmen', $r))  $s += 20;
        if (in_array('farbe', $r))   $s += 15;
        if (in_array('weißton', $r)) $s += 15;
        if (preg_match('/~intensity|~hexcolor|~twcolor/i', $mm)) $s += 15;
        $licht = (bool)preg_match(ER_LICHT, $pfad);
        if ($licht) $s += 20;
        if (preg_match(ER_KEIN, $pfad)) $s -= $licht ? 15 : 50;
        $erg[] = ['cid' => $cid, 'sys' => $sys, 'pfad' => $pfad, 'score' => max(0, min(100, $s)), 'proVar' => $proVar];
    }
    return $erg;
}

// Raum-Vorschlag: die Raum-Kategorie, deren Name im Pfad vorkommt (längster Treffer gewinnt)
function ER_raumVorschlag(string $pfad, array $kategorien): int
{
    $best = 0; $len = 0; $p = mb_strtolower($pfad);
    foreach ($kategorien as $id => $name) {
        $n = mb_strtolower($name);
        if (mb_strlen($n) > $len && mb_strpos($p, $n) !== false) { $best = $id; $len = mb_strlen($n); }
    }
    return $best;
}

// Lampen, die noch keinem Raum zugeordnet sind (inkl. denen in "Neu")
function Erkennung_Suchen(int $minPunkte = 20): array
{
    $s = LA_strukturCache(); $bekannt = []; $inNeu = []; $kategorien = [];   // Ziel => Lampe aus der Struktur
    foreach ((array)($s['lampen'] ?? []) as $nr => $l) { $bekannt[(int)$l['z']] = (int)$nr; if (empty($l['r'])) $inNeu[(int)$l['z']] = (int)$nr; }
    foreach (array_keys((array)($s['ignoriert'] ?? [])) as $z) $bekannt[(int)$z] = 0;
    foreach ((array)($s['raeume'] ?? []) as $r => $x) $kategorien[(int)$r] = (string)$x['n'];
    $eigene = (array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? []);
    $hueRaum = [];                                                         // v4: Lampe → Raum laut Hue-App → Raum der Lichtsteuerung (gleicher Name)
    $nachName = [];
    foreach ($kategorien as $kid => $kn) $nachName[mb_strtolower(trim($kn))] = $kid;
    foreach ((array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['gruppen'] ?? []) as $g)
        if (($g['typ'] ?? '') === 'room' && isset($nachName[mb_strtolower(trim((string)($g['n'] ?? '')))])) foreach ((array)($g['lampen'] ?? []) as $lr) $hueRaum[(string)$lr] = $nachName[mb_strtolower(trim((string)$g['n']))];

    $lampen = [];
    foreach (ER_kandidaten(LA_root()) as $k) {
        if ($k['score'] < $minPunkte || $k['sys'] === 'Hue') continue;    // v7: Hue nur als eigene Lampe (unten), nie Instanzen anderer Hue-Module
        $cid = $k['cid']; $rv = $k['proVar'];
        $hatSchalter = (bool)array_intersect($rv, ['schalten', 'schalten?']);
        $farb = array_keys($rv, 'farbe'); $dimm = array_keys($rv, 'dimmen');
        $teile = [];
        if (!$hatSchalter && $farb && $dimm && IPS_GetObject($cid)['ObjectType'] === 1) {      // Kanal-Controller aufteilen
            foreach (array_merge($dimm, $farb) as $vid) $teile[] = [$vid, IPS_GetName($cid) . ' – ' . IPS_GetName($vid), [$rv[$vid]]];
        } else {
            $teile[] = [$cid, IPS_GetName($cid), array_values(array_unique($rv))];
        }
        foreach ($teile as [$ziel, $name, $rollen]) {
            if (isset($bekannt[$ziel]) && !isset($inNeu[$ziel])) continue;                     // schon zugeordnet oder ignoriert
            $lampen[] = ['ziel' => $ziel, 'name' => $name, 'sys' => $k['sys'], 'pfad' => $k['pfad'],
                         'caps' => ER_capsText($rollen), 'score' => $k['score'], 'raum' => ER_raumVorschlag($k['pfad'], $kategorien), 'inNeu' => isset($inNeu[$ziel])];
        }
    }
    foreach ($eigene as $r => $x) {                                        // eigene Hue-Lampen (Instanzen „Hue Gerät“ unter der Lichtsteuerung)
        $eig = (int)($x['i'] ?? 0);
        if (!$eig || !IPS_ObjectExists($eig) || (isset($bekannt[$eig]) && !isset($inNeu[$eig]))) continue;
        $rollen = [];
        foreach (array_keys((array)($x['v'] ?? [])) as $v) if (isset(ER_EIGEN_ROLLE[$v])) $rollen[] = ER_EIGEN_ROLLE[$v];
        $lampen[] = ['ziel' => $eig, 'name' => IPS_GetName($eig), 'sys' => 'Hue', 'pfad' => IPS_GetLocation($eig), 'caps' => ER_capsText($rollen),
                     'score' => 100, 'raum' => $hueRaum[(string)$r] ?? 0, 'inNeu' => isset($inNeu[$eig])];
    }
    usort($lampen, fn($a, $b) => $b['score'] <=> $a['score'] ?: strnatcasecmp($a['name'], $b['name']));
    return $lampen;
}

// Lampe einem Raum zuordnen (aus „Neu“ verschieben oder neu eintragen)
function Erkennung_Uebernehmen(int $ziel, int $raum, string $name): array { return ER_sUebernehmen($ziel, $raum, $name); }
// Gerät dauerhaft ausblenden
function Erkennung_Ignorieren(int $ziel, string $name): array { return ER_sIgnoriert('ignorieren', $ziel, $name); }
// v2: ignorierte Geräte anzeigen und wieder vorschlagen
function Erkennung_Ignoriert(): array { return ER_sIgnoriert('liste', 0, ''); }
function Erkennung_Wieder(int $ziel): array { return ER_sIgnoriert('wieder', $ziel, ''); }

// ================= Ablage „Struktur“ (v5) =================
function ER_sUebernehmen(int $ziel, int $raum, string $name): array
{
    $s = LA_struktur();
    if ($raum <= 0 || !isset($s['raeume'][(string)$raum])) return ['fehler' => ['Bitte einen Raum auswählen']];
    if ($ziel <= 0 || !IPS_ObjectExists($ziel)) return ['fehler' => ['Gerät nicht gefunden']];
    $name = trim($name) !== '' ? trim($name) : IPS_GetName($ziel);
    $nr = 0;
    foreach ((array)$s['lampen'] as $n => $l) {
        $z = (int)($l['z'] ?? 0);
        if ($z === $ziel && empty($l['r'])) { $nr = (int)$n; continue; }  // liegt in „Neu“ → dorthin verschieben
        if ($z === $ziel) return ['fehler' => ['Diese Lampe ist bereits als „' . ($l['n'] ?? $n) . '“ zugeordnet']];
    }
    if (!$nr) $nr = LA_neueNr($s);
    $s['lampen'][(string)$nr] = ['z' => $ziel, 'r' => $raum, 'n' => $name, 'p' => 0];
    unset($s['ignoriert'][(string)$ziel]);
    LA_struktur($s); LA_daten(true);
    return ['ok' => true, 'lampe' => $nr];
}
// $art: ignorieren | liste | wieder – ignoriert = {Ziel: Name}
function ER_sIgnoriert(string $art, int $ziel, string $name): array
{
    $s = LA_struktur(); $ign = (array)($s['ignoriert'] ?? []);
    if ($art === 'liste') {
        $erg = [];
        foreach ($ign as $z => $n) $erg[] = ['ziel' => (int)$z, 'name' => (string)$n, 'info' => IPS_ObjectExists((int)$z) ? (string)@IPS_GetLocation((int)$z) : 'Gerät gibt es nicht mehr'];
        usort($erg, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $erg;
    }
    if ($art === 'wieder') {
        if (!isset($ign[(string)$ziel])) return ['fehler' => ['Nicht in „Ignoriert“ gefunden']];
        unset($s['ignoriert'][(string)$ziel]); LA_struktur($s);
        return ['ok' => true];
    }
    if ($ziel <= 0 || !IPS_ObjectExists($ziel)) return ['fehler' => ['Gerät nicht gefunden']];
    foreach ((array)$s['lampen'] as $n => $l) if ((int)($l['z'] ?? 0) === $ziel && empty($l['r'])) unset($s['lampen'][$n]);   // aus „Neu“ nehmen
    $s['ignoriert'][(string)$ziel] = trim($name) !== '' ? trim($name) : IPS_GetName($ziel);
    LA_struktur($s);
    return ['ok' => true];
}
