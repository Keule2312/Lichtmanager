<?php
// Lichtsteuerung – Automatik v1.21 (Bibliothek des Moduls IPSLight)
// v1.21 (Build 51): Timer je Raum ('timer' => [Raum => [nach (min), was (nacht|aus), gilt (nacht|immer|zeit), von, bis]]).
//        Im Minuten-Takt: brennt im Raum Licht und hat sich seit „nach“ Minuten nichts geändert (innerhalb der Gültigkeit,
//        nicht bei Besuch), wird es langsam (30 s) auf Nachtlicht gedimmt bzw. ausgeschaltet. Egal, wie es eingeschaltet wurde.
//        Zustand je Raum in LS_AutoStatus['timer'] (fp = Lampen an + Helligkeit, seit, fertig, eigen = Zeit des eigenen Befehls).
// v1.20 (Build 47): Meldungen sagen „Tageszeit“ statt „Phase“ und „Lampen beim Heimkommen“ statt „Rückkehr-Licht“.
// v1.19: Sonnenaufgang/-untergang wahlweise aus einer Variable ('sonne' => ['auf' => VarID, 'unter' => VarID], 0 = Standort wie bisher):
//        Variablen der Standort-Instanz (Dämmerung, Offsets) oder jede andere Integer-Variable mit Unix-Zeit. Fehlt sie, gilt der Standort.
// v1.18: kein IPS_LogMessage-Rückfall mehr (Store-Regeln).
// Tagesphasen, Anwesenheit, Rückkehr-Licht, Gute Nacht. Minuten-Takt und Anwesenheits-Nachricht kommen von der Kern-Instanz (LA_dienst).
// v1.17: Eigene Phasen mit fester Uhrzeit (eine für alle Tage, 'eigene' => [[id, n, zeit]]), Grundphasen umbenennbar ('namen'),
//        Szene beim Heimkommen je Phase ('heimSzene': '' = wie beim Wechsel | 'nichts' | Szene). Eine eigene Phase gehört zu einer
//        Grundphase (AU_rolle: bis 10 Uhr Morgen, bis 17 Uhr Tag, bis zur Nacht Abend, sonst Nacht) – die zählt für Selbst an,
//        Wochenende, Heimkommen, Rückkehr-Licht. Tag/Abend beginnen spätestens mit ihren eigenen Phasen (im Sommer entfällt dann der Abend).
// v1.16: nur noch Modul – Skript-Betrieb (Skript-Timer, eigenes Ereignis LS_AutoAnwesenheit, Aufruf von Hand) entfernt.
// v1.13: Protokoll über LA_meldung (Adapter v16) in Verwaltung › Meldungen statt eigener Liste und Meldungsfenster.
// v1.12: Keine Ersatz-Szene „Gemütlich“ mehr. Ist für eine Phase keine Szene eingetragen, schalten „Selbst an“ und
//        „Beim Heimkommen (Szene)“ nichts ein. Grundeinstellung: keine Szenen vorbelegt.

// v1.15: Stufe A – frühere Rückkehr-Lampen auch aus der Struktur (Adapter v28).
// v1.14: Läuft auch im Modul IPSLight (Adapter v25): Takt und Anwesenheit übernimmt dort die Kern-Instanz (LA_dienst).
const AU_PHASEN = ['morgen' => 'Morgen', 'tag' => 'Tag', 'abend' => 'Abend', 'nacht' => 'Nacht'];

// ================= Einstellungen & Status =================
function AU_standard(): array
{
    return ['aktiv' => true, 'anwesenheit' => 0, 'umkehren' => false,
            'morgen' => '06:30', 'nacht' => '22:30', 'tagVersatz' => 0, 'abendVersatz' => -30,
            'szenen' => ['morgen' => '', 'tag' => '', 'abend' => '', 'nacht' => ''],
            'gnMinuten' => 10, 'raeume' => [], 'rueckkehr' => null,
            // v1.11: Abweichungen fürs Wochenende (nur gesetzte Werte; der Rest wie Mo–Fr)
            'we' => [],
            // Beim Heimkommen je Phase: nichts | szene (Szene der Phase in Räumen mit Haken) | eigen (eigenes Rückkehr-Licht)
            'heim' => ['morgen' => 'eigen', 'tag' => 'nichts', 'abend' => 'eigen', 'nacht' => 'eigen'],
            // Beim Heimkommen im Dunkeln (Morgen, Abend, Nacht): nichts | szene | eigen. null = aus „heim“ (ältere Version) ableiten
            'heimArt' => null,
            // v1.17: eigene Phasen, Namen der Grundphasen, Szene beim Heimkommen je Phase
            'eigene' => [], 'namen' => [], 'heimSzene' => [],
            // v1.19: Sonnenzeiten aus Variable (0 = Standort)
            'sonne' => ['auf' => 0, 'unter' => 0],
            // v1.21: Timer je Raum
            'timer' => []];
}
function AU_daten(?array $neu = null): array
{
    if ($neu !== null) return LA_json('LS_Automatik', 'Automatik (intern)', $neu);
    $d = LA_json('LS_Automatik', 'Automatik (intern)');
    $s = AU_standard();
    $d = array_merge($s, $d);
    $d['szenen'] = array_merge($s['szenen'], (array)$d['szenen']);
    $d['heim'] = array_merge($s['heim'], (array)$d['heim']);
    if (!in_array($d['heimArt'], ['nichts', 'szene', 'eigen'], true)) {
        $h = array_values(array_intersect_key($d['heim'], ['morgen' => 1, 'abend' => 1, 'nacht' => 1]));
        $d['heimArt'] = in_array('eigen', $h, true) ? 'eigen' : (in_array('szene', $h, true) ? 'szene' : 'nichts');
    }
    if (!is_array($d['raeume'])) $d['raeume'] = [];
    if (!is_array($d['we'])) $d['we'] = [];
    foreach (['eigene', 'namen', 'heimSzene', 'timer'] as $k) if (!is_array($d[$k])) $d[$k] = [];
    $d['sonne'] = ['auf' => (int)(((array)$d['sonne'])['auf'] ?? 0), 'unter' => (int)(((array)$d['sonne'])['unter'] ?? 0)];
    return $d;
}
// ================= Mo–Fr / Sa–So (v1.11) =================
// Satz der Einstellungen: Mo–Fr = die normalen Werte, Sa–So = normale Werte + Abweichungen aus 'we'
function AU_satz(array $d, bool $we): array
{
    if (!$we) return $d;
    $w = (array)($d['we'] ?? []);
    foreach (['morgen', 'nacht', 'tagVersatz', 'abendVersatz'] as $k) if (isset($w[$k])) $d[$k] = $w[$k];
    $d['szenen'] = array_merge((array)$d['szenen'], (array)($w['szenen'] ?? []));
    return $d;
}
// Gilt zum Zeitpunkt $t für diese Phase der Wochenend-Satz? Morgen/Tag: Sa, So. Abend/Nacht: Fr, Sa (am nächsten Tag frei);
// die Nacht nach Mitternacht gehört zum Abend davor.
function AU_istWe(string $phase, int $t): bool
{
    if (in_array(AU_rolle($phase), ['abend', 'nacht'], true)) {
        $tag = (int)date('G', $t) < 12 ? $t - 86400 : $t;
        return in_array((int)date('N', $tag), [5, 6], true);
    }
    return (int)date('N', $t) >= 6;
}
function AU_status(?array $neu = null): array
{
    return LA_json('LS_AutoStatus', 'Automatik-Status (intern)', $neu);
}
function AU_raum(array $d, int $rid): array
{
    return array_merge(['auto' => true, 'einschalten' => false, 'morgens' => false, 'heim' => false], (array)($d['raeume'][$rid] ?? $d['raeume'][(string)$rid] ?? []));
}
function AU_log(string $text): void
{
    LA_meldung('Automatik', $text);
}

// ================= Phasen (v1.17) =================
// Alle Phasen in ihrer Reihenfolge: Schlüssel => ['n' => Name, 'zu' => Grundphase, 'eigen' => bool, 'zeit' => 'HH:MM' (nur eigene)]
function AU_phasen(?array $d = null): array
{
    $d = $d ?? AU_daten();
    $mo = AU_minuten((string)$d['morgen']);
    $pos = fn($e) => ($m = AU_minuten((string)$e['zeit'])) < $mo ? $m + 1440 : $m;   // nach Mitternacht hinter die Nacht
    $eig = array_values(array_filter((array)$d['eigene'], fn($e) => is_array($e) && isset($e['id'], $e['zeit'])));
    usort($eig, fn($a, $b) => $pos($a) <=> $pos($b));
    $l = [];
    foreach (AU_PHASEN as $k => $n) {
        $l[$k] = ['n' => (string)(($d['namen'][$k] ?? '') ?: $n), 'zu' => $k, 'eigen' => false];
        foreach ($eig as $e) if (AU_rolleZeit($d, (string)$e['zeit']) === $k)
            $l[(string)$e['id']] = ['n' => (string)($e['n'] ?? 'Phase'), 'zu' => $k, 'eigen' => true, 'zeit' => (string)$e['zeit']];
    }
    return $l;
}
function AU_minuten(string $hm): int { return preg_match('/^(\d{1,2}):(\d{2})$/', $hm, $m) ? 60 * (int)$m[1] + (int)$m[2] : 0; }
// Grundphase einer eigenen Phase nach ihrer Uhrzeit (feste Regel, unabhängig von der Jahreszeit)
function AU_rolleZeit(array $d, string $zeit): string
{
    $m = AU_minuten($zeit); $mo = AU_minuten((string)$d['morgen']); $na = AU_minuten((string)$d['nacht']);
    if ($na <= $mo) $na += 1440;
    if ($m < $mo) $m += 1440;
    if ($m >= $na) return 'nacht';
    if ($m < 600) return 'morgen';
    return $m < 1020 ? 'tag' : 'abend';
}
function AU_rolle(string $phase, ?array $d = null): string
{
    if (isset(AU_PHASEN[$phase])) return $phase;
    return AU_phasen($d)[$phase]['zu'] ?? 'tag';
}
function AU_name(string $phase, ?array $d = null): string
{
    return AU_phasen($d)[$phase]['n'] ?? (AU_PHASEN[$phase] ?? $phase);
}

// ================= Sonne & Tagesphasen =================
// Sonnenauf-/-untergang: aus der Standort-Instanz von IP-Symcon („Location“, unter Kern Instanzen).
// 1. deren Variablen Sonnenaufgang/-untergang, falls aktiviert – 2. sonst aus ihren Koordinaten berechnet – 3. sonst Ersatzzeiten 08:00 / 17:00.
function AU_standort(): int
{
    static $c = null;
    if ($c !== null) return $c;
    $st = AU_status();
    $id = (int)($st['standort'] ?? 0);                                      // gemerkt, damit nicht bei jeder Abfrage gesucht wird
    if ($id > 0 && IPS_InstanceExists($id)) return $c = $id;
    $id = AU_standortSuchen();
    if ($id) { $st['standort'] = $id; AU_status($st); }
    return $c = $id;
}
function AU_standortSuchen(): int
{
    $liste = function_exists('IPS_GetInstanceListByModuleID') ? @IPS_GetInstanceListByModuleID('{45E97A63-F870-408A-B259-2933F7EABF74}') : [];
    if (!empty($liste)) return (int)$liste[0];
    foreach (IPS_GetInstanceList() as $i) {
        if (preg_match('/location|standort/i', IPS_GetInstance($i)['ModuleInfo']['ModuleName'])) return $i;
    }
    return 0;
}
function AU_koordinaten(int $i): ?array
{
    $loc = @IPS_GetProperty($i, 'Location');
    if (is_string($loc) && ($j = json_decode($loc, true)) && isset($j['latitude'], $j['longitude'])) return [(float)$j['latitude'], (float)$j['longitude']];
    $lat = @IPS_GetProperty($i, 'Latitude'); $lon = @IPS_GetProperty($i, 'Longitude');
    if (is_numeric($lat) && is_numeric($lon) && ((float)$lat != 0 || (float)$lon != 0)) return [(float)$lat, (float)$lon];
    return null;
}
function AU_sonne(): array
{
    static $s = null, $schluessel = null;
    $w = AU_daten()['sonne']; $sk = $w['auf'] . '|' . $w['unter'];        // nach einer Änderung der Auswahl neu bestimmen
    if ($s !== null && $schluessel === $sk) return $s;
    $schluessel = $sk;
    $auf = strtotime('today 08:00'); $unter = strtotime('today 17:00'); $quelle = '';
    $i = AU_standort();
    if ($i) {
        $a = @IPS_GetObjectIDByIdent('Sunrise', $i); $u = @IPS_GetObjectIDByIdent('Sunset', $i);
        if ($a && $u && (int)GetValue($a) > 0 && (int)GetValue($u) > 0) {
            $auf = strtotime('today ' . date('H:i', (int)GetValue($a)));      // auf heute übertragen
            $unter = strtotime('today ' . date('H:i', (int)GetValue($u)));
            $quelle = 'Standort';
        } elseif ($k = AU_koordinaten($i)) {
            $info = date_sun_info(strtotime('today 12:00'), $k[0], $k[1]);
            if (is_int($info['sunrise'] ?? null) && is_int($info['sunset'] ?? null)) { $auf = $info['sunrise']; $unter = $info['sunset']; $quelle = 'Standort (berechnet)'; }
        }
    }
    $std = ['auf' => $auf, 'unter' => $unter]; $var = ['auf' => null, 'unter' => null];
    foreach (['auf', 'unter'] as $k) if ($w[$k] > 0) {                     // v1.19: gewählte Variable – nur wenn sie eine Uhrzeit liefert
        $t = AU_sonneVar($w[$k]);
        $var[$k] = ['id' => $w[$k], 'n' => IPS_VariableExists($w[$k]) ? IPS_GetName($w[$k]) : '', 'fehlt' => $t === null];
        if ($t !== null) { if ($k === 'auf') $auf = $t; else $unter = $t; }
    }
    return $s = ['auf' => $auf, 'unter' => $unter, 'standort' => $quelle !== '', 'quelle' => $quelle, 'instanz' => $i > 0, 'std' => $std, 'var' => $var];
}
// v1.19: Uhrzeit einer Integer-Variable (Unix-Zeit) auf heute übertragen; null = gibt es nicht / kein Integer / kein Wert
function AU_sonneVar(int $v): ?int
{
    if ($v <= 0 || !IPS_VariableExists($v) || (int)IPS_GetVariable($v)['VariableType'] !== 1) return null;
    $t = (int)GetValue($v);
    return $t > 0 ? strtotime('today ' . date('H:i', $t)) : null;
}
// v1.19: Auswahl für die Oberfläche – Integer-Variablen der Standort-Instanz außer Sonnenauf-/-untergang (die sind „Standort“)
function AU_sonneWahl(): array
{
    $i = AU_standort(); $l = [];
    if (!$i) return $l;
    foreach (IPS_GetChildrenIDs($i) as $v) {
        if (!IPS_VariableExists($v) || (int)IPS_GetVariable($v)['VariableType'] !== 1) continue;
        if (in_array(IPS_GetObject($v)['ObjectIdent'], ['Sunrise', 'Sunset'], true)) continue;
        $t = AU_sonneVar($v);
        $l[] = ['id' => $v, 'n' => IPS_GetName($v), 'zeit' => $t ? date('H:i', $t) : ''];
    }
    usort($l, fn($a, $b) => strcmp($a['zeit'] ?: '99', $b['zeit'] ?: '99'));
    return $l;
}
function AU_uhr(string $hm, int $tag): int
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $hm, $m)) $m = [0, 0, 0];
    return $tag + 3600 * min(23, (int)$m[1]) + 60 * min(59, (int)$m[2]);
}
// Grenzen des heutigen Tages: [Phase => Beginn]. v1.17: mit eigenen Phasen. Tag/Abend beginnen spätestens mit ihrer ersten eigenen
// Phase; eine eigene Phase beginnt frühestens mit ihrer Grundphase. Eigene Nacht-Phasen nach Mitternacht stehen mit +1 Tag drin.
function AU_grenzen(?array $d = null): array
{
    $d = $d ?? AU_daten();
    $heute = strtotime('today');
    $so = AU_sonne();
    $sm = AU_satz($d, (int)date('N', $heute) >= 6);                         // Morgen/Tag: Satz des Kalendertags
    $sa = AU_satz($d, in_array((int)date('N', $heute), [5, 6], true));      // Abend/Nacht: Fr/Sa = Wochenende
    $morgen = AU_uhr($sm['morgen'], $heute);
    $nacht  = AU_uhr($sa['nacht'], $heute);
    if ($nacht <= $morgen) $nacht += 86400;                               // Nacht beginnt erst nach Mitternacht (z. B. 00:30)
    $eig = [];
    foreach (AU_phasen($d) as $k => $p) if ($p['eigen']) {
        $t = AU_uhr($p['zeit'], $heute);
        if ($t < $morgen) $t += 86400;
        $eig[$k] = [$p['zu'], $t];
    }
    $frueh = fn($zu, $x) => array_reduce($eig, fn($c, $e) => $e[0] === $zu ? min($c, $e[1]) : $c, $x);
    $tag    = max(min($so['auf'] + 60 * (int)$sm['tagVersatz'], $frueh('tag', PHP_INT_MAX)), $morgen);   // Sonne schon auf -> Morgen entfällt
    $abend  = min(max(min($so['unter'] + 60 * (int)$sa['abendVersatz'], $frueh('abend', PHP_INT_MAX)), $tag), $nacht);
    $g = ['morgen' => $morgen, 'tag' => $tag, 'abend' => $abend, 'nacht' => $nacht];
    $naechste = ['morgen' => $tag, 'tag' => $abend, 'abend' => $nacht, 'nacht' => $morgen + 86400];
    foreach ($eig as $k => [$zu, $t]) $g[$k] = min(max($t, $g[$zu]), $naechste[$zu]);
    return $g;
}
// Ablauf des Tages: [[Phase, Beginn], …] nach Zeit, Phasen ohne Dauer entfallen. Eigene Nacht-Phasen nach Mitternacht kommen
// zusätzlich mit dem heutigen frühen Beginn vor (sie gehören zur Nacht von gestern).
function AU_ablauf(array $d, array $g): array
{
    $ph = AU_phasen($d); $ord = array_flip(array_keys($ph));
    $l = [];
    foreach ($g as $k => $t) {
        $l[] = [$k, $t];
        if (!empty($ph[$k]['eigen']) && $t >= strtotime('tomorrow') && $t - 86400 < $g['morgen']) $l[] = [$k, $t - 86400];
    }
    usort($l, fn($a, $b) => [$a[1], $ord[$a[0]] ?? 99] <=> [$b[1], $ord[$b[0]] ?? 99]);
    $r = [];
    foreach ($l as $i => $e) if (!isset($l[$i + 1]) || $l[$i + 1][1] > $e[1]) $r[] = $e;   // gleicher Beginn wie die nächste → ohne Dauer
    return $r;
}
// Aktuelle Phase und nächster Wechsel
function Automatik_Phase(?int $t = null): array
{
    $t = $t ?? time();
    $dd = AU_daten();
    $g = AU_grenzen($dd);
    $gestern = strtotime('yesterday');                                    // Nachtbeginn des Vortags (nur relevant, wenn er nach Mitternacht liegt)
    $nachtGestern = AU_uhr(AU_satz($dd, in_array((int)date('N', $gestern), [5, 6], true))['nacht'], $gestern);
    if ($nachtGestern <= AU_uhr(AU_satz($dd, (int)date('N', $gestern) >= 6)['morgen'], $gestern)) $nachtGestern += 86400;
    $vorMitternachtsNacht = $t < $g['morgen'] && $nachtGestern > strtotime('today') && $t < $nachtGestern;
    $ablauf = AU_ablauf($dd, $g);
    $phase = 'nacht';
    if ($vorMitternachtsNacht) $phase = 'abend';                          // noch Abend von gestern
    else foreach ($ablauf as [$k, $s]) if ($s <= $t) $phase = $k;
    if (!$vorMitternachtsNacht && $t < $g['morgen'] && AU_rolle($phase, $dd) !== 'nacht') $phase = 'nacht';
    if (!$vorMitternachtsNacht && $t < $g['morgen'] && $phase === 'nacht') {   // nach Mitternacht: eigene Nacht-Phase von gestern Abend?
        $pos = fn($m) => $m < AU_minuten((string)$dd['morgen']) ? $m + 1440 : $m;
        $jetzt = $pos((int)date('G', $t) * 60 + (int)date('i', $t)); $best = $pos(AU_minuten((string)AU_satz($dd, in_array((int)date('N', $gestern), [5, 6], true))['nacht']));
        foreach (AU_phasen($dd) as $k => $p) if ($p['eigen'] && $p['zu'] === 'nacht' && ($q = $pos(AU_minuten($p['zeit']))) <= $jetzt && $q >= $best) { $best = $q; $phase = $k; }
    }
    $next = $vorMitternachtsNacht ? ['nacht', $nachtGestern] : null;
    if (!$next) foreach ($ablauf as [$k, $s]) if ($s > $t && $k !== $phase) { $next = [$k, $s]; break; }
    if ($next === null) {
        $mo = AU_uhr(AU_satz($dd, (int)date('N', strtotime('tomorrow')) >= 6)['morgen'], strtotime('tomorrow'));
        $next = [AU_sonne()['auf'] + 86400 <= $mo ? 'tag' : 'morgen', $mo];
    }
    return ['phase' => $phase, 'name' => AU_name($phase, $dd), 'rolle' => AU_rolle($phase, $dd), 'dunkel' => AU_rolle($phase, $dd) !== 'tag',
            'naechste' => $next[0], 'naechsteName' => AU_name($next[0], $dd), 'naechsteUm' => date('H:i', $next[1]), 'grenzen' => $g];
}

// ================= Anwesenheit =================
// true = anwesend, false = abwesend, null = keine Variable eingestellt
function Automatik_Anwesend(?array $d = null)
{
    $d = $d ?? AU_daten();
    $vid = (int)$d['anwesenheit'];
    if ($vid <= 0 || !IPS_VariableExists($vid)) return null;
    $w = GetValue($vid);
    $an = is_bool($w) ? $w : (is_numeric($w) ? ((float)$w > 0) : (bool)preg_match('/^(an|ja|true|anwesend|zuhause|home)/i', (string)$w));
    return $d['umkehren'] ? !$an : $an;
}

// ================= Aktionen =================
// Szene der Phase zum Zeitpunkt $t (Mo–Fr bzw. Sa–So). 'gute-nacht' ist keine Szene → hier '' (siehe AU_szeneRoh).
function AU_szeneRoh(array $d, string $phase, ?int $t = null): string
{
    return (string)(AU_satz($d, AU_istWe($phase, $t ?? time()))['szenen'][$phase] ?? '');
}
function AU_szene(array $d, string $phase, ?int $t = null): string
{
    $id = AU_szeneRoh($d, $phase, $t);
    return ($id !== '' && SZ_vorlage($id)) ? $id : '';
}
// „Gute Nacht“ für einen Raum: Nachtlicht-Lampen an (Helligkeit/Weißton der Szene „Nachtlicht“), Ausnahmen bleiben,
// der Rest geht aus. Das Nachtlicht geht wie beim Knopf nach der eingestellten Zeit aus.
function AU_guteNachtRaum(array $d, int $rid): void
{
    $nl = Szene_Nachtlichter(); $ausn = Szene_Ausnahmen(); $t = SZ_vorlage('t-nacht');
    $bri = (int)($t['bri'] ?? 5); $ct = (int)($t['ct'] ?? 2200);
    $e = []; $an = [];
    foreach (SZ_lampenImRaum($rid) as $id) {
        if (in_array($id, $nl, true)) { $e[$id] = ['mode' => 'on', 'bri' => $bri, 'ct' => $ct]; $an[] = $id; }
        elseif (in_array($id, $ausn, true)) $e[$id] = ['mode' => 'keep'];
        else $e[$id] = ['mode' => 'off'];
    }
    if ($e) SZ_ausfuehren($e);
    SZ_setzeZustand($rid, $an ? 't-nacht' : 'aus', null);
    if ($an) {
        $st = AU_status(); $min = (int)$d['gnMinuten'];
        $st['gnLampen'] = array_values(array_unique(array_merge(array_map('intval', $st['gnLampen'] ?? []), $an)));
        $st['gnBis'] = $min > 0 ? time() + 60 * $min : null;
        AU_status($st);
    }
}
function AU_lichtAn(int $rid): bool
{
    foreach (SZ_lampenImRaum($rid) as $id) if (Licht_Get($id)['on']) return true;
    return false;
}
// Phasenwechsel: brennendes Licht anpassen, Dämmerungs-Räume ein-/ausschalten
function AU_werktag(?int $t = null): bool { return (int)date('N', $t ?? time()) <= 5; }   // Mo–Fr
function AU_phasenwechsel(string $phase, ?string $alt = null): void
{
    $d = AU_daten();
    $rolle = AU_rolle($phase, $d); $neuRolle = $alt === null || AU_rolle($alt, $d) !== $rolle;   // v1.17: Wechsel der Grundphase
    $anw = Automatik_Anwesend($d);
    $tpl = AU_szene($d, $phase);
    $guteNacht = $phase === 'nacht' && AU_szeneRoh($d, $phase) === 'gute-nacht';   // v1.11: Nacht-Szene „Gute Nacht“
    $info = [];
    $gn = AU_status()['gnLampen'] ?? [];                                   // „Gute Nacht“ läuft: diese Räume in Ruhe lassen
    foreach (Szene_Raeume() as $rid => $r) {
        $o = AU_raum($d, $rid);
        if (!$o['auto'] || Szene_Gesperrt($rid)) continue;
        if ($gn && array_intersect(SZ_lampenImRaum($rid), array_map('intval', $gn))) continue;
        // „Selbst an“ (v1.10): abends → an zu Beginn des Abends, aus zur Nacht (und spätestens zum Tag);
        // morgens → nur Mo–Fr an zu Beginn des Morgens, aus zu Beginn des Tages. Sonst wie jeder Raum: brennt Licht, kommt die Szene.
        if ($o['einschalten'] || $o['morgens']) {
            $an = $neuRolle && (($rolle === 'abend' && $o['einschalten']) || ($rolle === 'morgen' && $o['morgens'] && AU_werktag()));
            $aus = $neuRolle && (($o['einschalten'] && in_array($rolle, ['nacht', 'tag'], true)) || ($o['morgens'] && $rolle === 'tag'));
            if ($an && $anw !== false) {
                if ($tpl !== '') { Szene_Anwenden($rid, $tpl, 'auto'); $info[] = $r['name'] . ' an'; }
                else $info[] = $r['name'] . ': keine Szene für ' . AU_name($phase, $d) . ' – bleibt aus';
            } elseif ($aus && AU_lichtAn($rid)) {
                Szene_Anwenden($rid, 'aus', 'auto'); $info[] = $r['name'] . ' aus';
            } elseif (!$an && !$aus && $guteNacht && AU_lichtAn($rid)) {
                AU_guteNachtRaum($d, $rid); $info[] = $r['name'] . ' Gute Nacht';
            } elseif (!$an && !$aus && $tpl !== '' && AU_lichtAn($rid)) {
                Szene_Anwenden($rid, $tpl, 'auto'); $info[] = $r['name'];
            }
            continue;
        }
        if ($guteNacht && AU_lichtAn($rid)) { AU_guteNachtRaum($d, $rid); $info[] = $r['name'] . ' Gute Nacht'; }
        elseif ($tpl !== '' && AU_lichtAn($rid)) { Szene_Anwenden($rid, $tpl, 'auto'); $info[] = $r['name']; }
    }
    AU_log('Tageszeit ' . AU_name($phase, $d) . ($info ? ': ' . implode(', ', $info) : ' – nichts zu tun'));
}
// ================= Rückfall nach der Pause (v1.9) =================
// Ziel-Szene, wenn der Raum jetzt „zurück“ ginge – sonst null. Nur bei eingeschalteter Automatik, Raum mit Haken „Automatik“
// und Einstellung „danach zurück“, wenn der Raum von Hand verändert wurde ('manuell') und vorher eine Szene lief.
// Hat seit der Handänderung die Tagesphase gewechselt, gilt die Szene der neuen Phase (die die Automatik verpasst hat).
function AU_rueckZiel(array $d, int $rid): ?string
{
    if (!$d['aktiv'] || !AU_raum($d, $rid)['auto'] || !SZ_rueck($rid) || SZ_besuch($rid)) return null;
    $z = SZ_zustand()[$rid] ?? [];
    if (($z['aktiv'] ?? '') !== 'manuell' || empty($z['vorher'])) return null;
    $jetzt = Automatik_Phase()['phase'];
    $tpl = AU_szene($d, $jetzt);
    $gewechselt = Automatik_Phase((int)($z['t'] ?? time()))['phase'] !== $jetzt;
    if ($gewechselt && $jetzt === 'nacht' && AU_szeneRoh($d, $jetzt) === 'gute-nacht') return 'gute-nacht';
    $ziel = ($tpl !== '' && $gewechselt) ? $tpl : (string)$z['vorher'];
    return SZ_finde($rid, $ziel);
}
// Räume zurückschalten. $nur = ein Raum sofort („Jetzt zurück“), sonst alle Räume mit abgelaufener Pause.
// Gibt die Namen der zurückgeschalteten Räume zurück.
function AU_rueckfall(array $d, ?int $nur = null): array
{
    $info = [];
    foreach (Szene_Raeume() as $rid => $r) {
        if ($nur !== null && $rid !== $nur) continue;
        $z = SZ_zustand()[$rid] ?? [];
        if (($z['aktiv'] ?? '') !== 'manuell' || empty($z['vorher'])) continue;
        if ($nur === null && (empty($z['sperre_bis']) || $z['sperre_bis'] > time())) continue;   // Pause läuft noch (oder keine Pause)
        $ziel = AU_rueckZiel($d, $rid);
        if ($ziel === null) { if (!SZ_rueck($rid) || !$d['aktiv']) continue; SZ_vorherWeg($rid); continue; }
        if (!AU_lichtAn($rid)) { SZ_vorherWeg($rid); continue; }                         // Raum ist aus: bleibt aus
        Szene_Entsperren($rid);
        if ($ziel === 'gute-nacht') { AU_guteNachtRaum($d, $rid); $info[] = $r['name'] . ' → „Gute Nacht“'; continue; }
        $erg = Szene_Anwenden($rid, $ziel, 'auto');
        if (!empty($erg['fehler']) || !empty($erg['gilt_nicht'])) { SZ_vorherWeg($rid); continue; }
        $info[] = $r['name'] . ' → „' . (SZ_vorlage($ziel)['name'] ?? $ziel) . '“';
    }
    if ($info) AU_log(($nur !== null ? 'Jetzt zurück: ' : 'Pause vorbei – zurück: ') . implode(', ', $info));
    return $info;
}
// Für WebHook: Name der Szene, zu der der Raum nach der Pause zurückgeht (oder null)
function Automatik_RueckZiel(int $rid): ?string
{
    $ziel = AU_rueckZiel(AU_daten(), $rid);
    if ($ziel === null) return null;
    if ($ziel === 'gute-nacht') return 'Gute Nacht';
    $v = SZ_vorlage($ziel);
    return $v ? $v['name'] : (SZ_raumszene($rid, $ziel)['name'] ?? $ziel);
}
// Für WebHook („Jetzt zurück“): true = zurückgeschaltet
function Automatik_Zurueck(int $rid): bool
{
    return (bool)AU_rueckfall(AU_daten(), $rid);
}

// Anwesenheit geändert
function AU_anwesenheit(bool $an): void
{
    $d = AU_daten();
    if (!$d['aktiv']) return;
    if (!$an) {
        Szene_AllesAus(true);
        AU_log('Abwesend – alles aus (außer Ausnahmen und Räumen mit Besuch)');
        return;
    }
    $ph = Automatik_Phase(); $phase = $ph['phase'];
    $rolle = AU_rolle($phase, $d); $pn = AU_name($phase, $d);
    $art = $rolle === 'tag' ? 'nichts' : $d['heimArt'];                    // tagsüber geht beim Heimkommen nichts an
    $kat = Licht_Katalog();
    if ($art === 'szene') {                                               // Szene der Phase in den Räumen mit Haken „Beim Heimkommen“
        $tpl = AU_heimSzene($d, $phase);                                   // v1.17: eigene Szene beim Heimkommen; ohne Szene geht nichts an
        $info = [];
        foreach (Szene_Raeume() as $rid => $r) {
            $o = AU_raum($d, $rid);
            if ($tpl === '' || !$o['auto'] || !$o['heim'] || Szene_Gesperrt($rid) || AU_lichtAn($rid)) continue;
            Szene_Anwenden($rid, $tpl, 'auto'); $info[] = $r['name'];
        }
        $tn = $tpl !== '' ? (SZ_vorlage($tpl)['name'] ?? $tpl) : '';
        AU_log('Anwesend (' . $pn . ') – ' . ($tpl === '' ? 'keine Szene für diese Tageszeit – nichts an' : ($info ? "„{$tn}“ in " . implode(', ', $info) : 'kein Raum mit Haken „Beim Heimkommen“ oder Licht schon an')));
        return;
    }
    if ($art !== 'eigen') { AU_log('Anwesend (' . $pn . ') – ' . ($rolle === 'tag' ? 'hell, kein Licht nötig' : 'beim Heimkommen nichts eingestellt')); return; }
    $cfg = AU_rkConfig($d)[$rolle];
    $e = []; $namen = []; $raeume = [];
    foreach ($cfg['lampen'] as $id => $x) {
        $id = (int)$id; $rid = $kat[$id]['raum'] ?? 0;
        if (($x['mode'] ?? '') !== 'on' || !$rid || !AU_raum($d, $rid)['auto'] || SZ_besuch($rid) || Licht_Get($id)['on']) continue;
        $e[$id] = $x; $namen[] = $kat[$id]['name']; $raeume[$rid] = true;
    }
    if ($e) {
        SZ_ausfuehren($e);
        foreach (array_keys($raeume) as $rid) SZ_setzeZustand($rid, 'manuell', null);
        $st = AU_status();
        $st['rk'] = (int)$cfg['aus'] > 0 ? ['bis' => time() + 60 * (int)$cfg['aus'], 'start' => time(), 'lampen' => array_map(fn($x) => $x['bri'] ?? null, $e)] : null;
        AU_status($st);
    }
    AU_log('Anwesend (' . $pn . ') – Lampen beim Heimkommen' . ($e ? ': ' . implode(', ', $namen) . ((int)$cfg['aus'] > 0 ? " – aus in {$cfg['aus']} min" : '') : ($cfg['lampen'] ? ': schon an' : ': keine Lampen eingestellt')));
}
// v1.17: Szene beim Heimkommen ('heimSzene'): '' = Szene der Phase, 'nichts', sonst diese Szene
function AU_heimSzene(array $d, string $phase): string
{
    $h = (string)($d['heimSzene'][$phase] ?? '');
    if ($h === 'nichts') return '';
    if ($h !== '' && SZ_vorlage($h)) return $h;
    return AU_szene($d, $phase);
}
// Eigenes Rückkehr-Licht je Phase. Ältere Einstellungen (abends/nachts) werden übernommen:
// „abends“ gilt dann auch für Morgen und Tag. Ohne Einstellung: früher gewählte Rückkehr-Lampen.
function AU_rkConfig(array $d): array
{
    $c = [];
    if (is_array($d['rueckkehr'] ?? null)) {
        $r = $d['rueckkehr'];
        foreach (array_keys(AU_PHASEN) as $p) {
            $x = (array)($r[$p] ?? ($p === 'nacht' ? [] : ($r['abend'] ?? [])));
            $c[$p] = ['lampen' => (array)($x['lampen'] ?? []), 'aus' => (int)($x['aus'] ?? 0)];
        }
        return $c;
    }
    $t = SZ_vorlage(AU_szene($d, 'abend')) ?? [];
    $l = [];
    $alt = !empty(LA_strukturCache()['rueckkehr']);                      // frühere Lampenauswahl „Rückkehr“ (nur lesen)
    foreach ($alt ? Szene_Rueckkehr() : [] as $id) $l[$id] = ['mode' => 'on', 'bri' => (int)($t['bri'] ?? 40), 'ct' => (int)($t['ct'] ?? 2700)];
    foreach (array_keys(AU_PHASEN) as $p) $c[$p] = ['lampen' => $l, 'aus' => 0];
    return $c;
}
function AU_rkAblauf(): void
{
    $st = AU_status();
    $rk = $st['rk'] ?? null;
    if (!$rk || time() < (int)$rk['bis']) return;
    $kat = Licht_Katalog(); $z = SZ_zustand(); $e = [];
    foreach ($rk['lampen'] as $id => $bri) {
        $id = (int)$id; $rid = $kat[$id]['raum'] ?? 0;
        if (!$rid || (($z[$rid]['t'] ?? 0) > $rk['start'] + 10)) continue;     // Raum inzwischen von Hand/Szene geändert
        $ist = Licht_Get($id);
        if (!$ist['on']) continue;
        if ($bri !== null && $ist['bri'] !== null && abs($ist['bri'] - $bri) > 2) continue;   // von Hand gedimmt
        $e[$id] = ['mode' => 'off'];
    }
    if ($e) SZ_ausfuehren($e);
    $st = AU_status(); $st['rk'] = null; AU_status($st);
    AU_log('Lampen vom Heimkommen aus' . ($e ? '' : ' – nichts mehr an oder von Hand geändert'));
}
function Automatik_RueckkehrSpeichern(array $a): array
{
    $kat = Licht_Katalog(); $neu = [];
    foreach (array_keys(AU_PHASEN) as $v) {
        $x = (array)($a[$v] ?? []);
        $aus = (int)($x['aus'] ?? 0);
        if (!in_array($aus, [0, 2, 5, 10, 15, 30, 60], true)) return ['fehler' => ['Ungültige Ausschaltzeit']];
        $l = [];
        foreach ((array)($x['lampen'] ?? []) as $id => $e) {
            if (!isset($kat[(int)$id])) continue;
            $e = SZ_eintrag((array)$e);
            if ($e['mode'] === 'on') $l[(int)$id] = $e;                         // „Ignorieren“ wird nicht gespeichert
        }
        $neu[$v] = ['lampen' => $l, 'aus' => $aus];
    }
    $d = AU_daten(); $d['rueckkehr'] = $neu; AU_daten($d);
    return ['ok' => true];
}
function Automatik_RueckkehrTesten(array $lampen): array
{
    $kat = Licht_Katalog(); $e = [];
    foreach ($lampen as $id => $x) {
        if (!isset($kat[(int)$id])) continue;
        $x = SZ_eintrag((array)$x);
        if ($x['mode'] === 'on') $e[(int)$id] = $x;
    }
    $b = $e ? SZ_ausfuehren($e) : [];
    $b['fehler'] = Licht_Fehler();
    return $b;
}
// „Gute Nacht“: alles aus außer Nachtlicht (und Ausnahmen); Nachtlicht geht nach eingestellter Zeit aus
function Automatik_GuteNacht(): array
{
    $d = AU_daten();
    $nl = Szene_Nachtlichter();
    $t = SZ_vorlage('t-nacht');
    $bri = (int)($t['bri'] ?? 5); $ct = (int)($t['ct'] ?? 2200);
    $ausn = Szene_Ausnahmen();
    $e = [];
    foreach (Licht_Katalog() as $id => $l) {
        if (in_array($id, $nl, true)) $e[$id] = ['mode' => 'on', 'bri' => $bri, 'ct' => $ct];
        elseif (in_array($id, $ausn, true)) $e[$id] = ['mode' => 'keep'];
        else $e[$id] = ['mode' => 'off'];
    }
    $b = SZ_ausfuehren($e);
    foreach (array_keys(Szene_Raeume()) as $rid) {
        $hatNl = (bool)array_intersect(SZ_lampenImRaum($rid), $nl);
        SZ_setzeZustand($rid, $hatNl ? 't-nacht' : 'aus', null);
    }
    $st = AU_status();
    $min = (int)$d['gnMinuten'];
    $st['gnBis'] = $min > 0 ? time() + 60 * $min : null;
    $st['gnLampen'] = $nl;
    AU_status($st);
    AU_log('Gute Nacht' . ($nl ? ' – Nachtlicht ' . ($min > 0 ? "für {$min} min" : 'bis morgens') : ' – kein Nachtlicht eingestellt'));
    $b['fehler'] = Licht_Fehler();
    return $b;
}
function AU_guteNachtAblauf(): void
{
    $st = AU_status();
    $bis = $st['gnBis'] ?? null;
    $ende = $bis ? time() >= $bis : (!empty($st['gnLampen']) && in_array(Automatik_Phase()['rolle'], ['morgen', 'tag'], true));
    if (!$ende || empty($st['gnLampen'])) return;
    $e = [];
    foreach ($st['gnLampen'] as $id) if (Licht_Get((int)$id)['on']) $e[(int)$id] = ['mode' => 'off'];
    if ($e) SZ_ausfuehren($e);
    $st = AU_status(); $st['gnBis'] = null; $st['gnLampen'] = []; AU_status($st);
    AU_log('Gute Nacht – Nachtlicht aus');
}
// ================= Timer (v1.21) =================
const AU_TIMER_NACH = [15, 30, 60, 120, 240];
const AU_TIMER_UEBERGANG = 30000;                                        // ms – langsam, damit es nicht weckt
// Prüft und vervollständigt einen Timer-Eintrag; null = ungültig
function AU_timerCfg($x): ?array
{
    $x = (array)$x;
    $uhr = fn($z) => preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', (string)$z) === 1;
    $c = ['nach' => (int)($x['nach'] ?? 30), 'was' => (string)($x['was'] ?? 'nacht'), 'gilt' => (string)($x['gilt'] ?? 'nacht'),
          'von' => (string)($x['von'] ?? '22:00'), 'bis' => (string)($x['bis'] ?? '06:30')];
    if (!in_array($c['nach'], AU_TIMER_NACH, true) || !in_array($c['was'], ['nacht', 'aus'], true)
        || !in_array($c['gilt'], ['nacht', 'immer', 'zeit'], true) || !$uhr($c['von']) || !$uhr($c['bis'])) return null;
    return $c;
}
// Gilt der Timer gerade? $rolle = Grundphase jetzt (morgen|tag|abend|nacht)
function AU_timerGilt(array $c, string $rolle, int $t): bool
{
    if ($c['gilt'] === 'immer') return true;
    if ($c['gilt'] === 'nacht') return $rolle === 'nacht';
    $m = (int)date('G', $t) * 60 + (int)date('i', $t);
    $von = AU_minuten($c['von']); $bis = AU_minuten($c['bis']);
    if ($von === $bis) return true;
    return $von < $bis ? ($m >= $von && $m < $bis) : ($m >= $von || $m < $bis);   // über Mitternacht
}
// Ein Schritt für einen Raum. $an = [Lampe => Helligkeit] der brennenden Lampen.
// Rückgabe [neuer Zustand (null = vergessen), auslösen?]
function AU_timerSchritt(array $c, array $st, array $an, bool $gilt, bool $besuch, int $t): array
{
    if (!$an) return [null, false];                                       // Raum ist aus: von vorn
    ksort($an);
    $fp = json_encode(array_map(fn($b) => (int)round($b / 5), $an));
    if (($st['fp'] ?? null) !== $fp) {
        $eigen = !empty($st['eigen']) && $t - (int)$st['eigen'] < 180;    // Änderung durch den eigenen Befehl (Übergang läuft)
        $st = $eigen ? array_merge($st, ['fp' => $fp]) : ['fp' => $fp, 'seit' => $t, 'fertig' => false];
    }
    if (!empty($st['fertig'])) return [$st, false];
    if (!$gilt || $besuch) { $st['seit'] = $t; return [$st, false]; }    // die Zeit zählt erst, wenn der Timer gilt
    if ($t - (int)($st['seit'] ?? $t) < 60 * $c['nach']) return [$st, false];
    $st['fertig'] = true; $st['eigen'] = $t;
    return [$st, true];
}
// Einträge für „auf Nachtlicht dimmen“ bzw. „ausschalten“; null = nichts zu tun (schon so dunkel)
function AU_timerEintraege(int $rid, string $was, array $an): ?array
{
    $lampen = SZ_lampenImRaum($rid);
    if ($was === 'aus') { $e = []; foreach (array_keys($an) as $id) $e[$id] = ['mode' => 'off']; return $e; }
    $t = SZ_vorlage('t-nacht'); $bri = (int)($t['bri'] ?? 5); $ct = (int)($t['ct'] ?? 2200);
    $nl = array_values(array_intersect($lampen, Szene_Nachtlichter())); $ausn = Szene_Ausnahmen();
    $schon = true;                                                         // brennen nur noch Nachtlichter, höchstens so hell?
    foreach ($an as $id => $b) if (($nl && !in_array($id, $nl, true)) || $b > $bri + 2) $schon = false;
    if ($schon) return null;
    $e = [];
    foreach ($lampen as $id) {
        if ($nl ? in_array($id, $nl, true) : isset($an[$id])) $e[$id] = ['mode' => 'on', 'bri' => $bri, 'ct' => $ct];
        elseif (in_array($id, $ausn, true)) $e[$id] = ['mode' => 'keep'];
        elseif (isset($an[$id])) $e[$id] = ['mode' => 'off'];
    }
    return $e;
}
function AU_timerTakt(array $d): void
{
    $st = AU_status(); $alt = $st['timer'] ?? []; $neu = [];
    if (!$d['timer'] && !$alt) return;
    $rolle = Automatik_Phase()['rolle']; $t = time(); $raeume = Szene_Raeume(); $z = SZ_zustand();
    foreach ($d['timer'] as $rid => $x) {
        $rid = (int)$rid; $c = AU_timerCfg($x);
        if (!$c || !isset($raeume[$rid])) continue;
        $an = [];
        foreach (SZ_lampenImRaum($rid) as $id) { $g = Licht_Get($id); if (!empty($g['on'])) $an[$id] = (int)($g['bri'] ?? 100); }
        [$s, $los] = AU_timerSchritt($c, (array)($alt[$rid] ?? $alt[(string)$rid] ?? []), $an, AU_timerGilt($c, $rolle, $t), !empty($z[$rid]['besuch']), $t);
        if ($s !== null) $neu[$rid] = $s;
        if (!$los) continue;
        $e = AU_timerEintraege($rid, $c['was'], $an);
        if ($e === null) continue;                                         // leuchtet schon nur als Nachtlicht
        $GLOBALS['LS_UEBERGANG_MS'] = AU_TIMER_UEBERGANG;
        $GLOBALS['SZ_HINTERGRUND'] = function (array $p) {};               // keine Nachprüfung (Übergang dauert 30 s)
        try { SZ_ausfuehren($e); } finally { unset($GLOBALS['LS_UEBERGANG_MS'], $GLOBALS['SZ_HINTERGRUND']); }
        $nachtAn = array_keys(array_filter($e, fn($v) => $v['mode'] === 'on'));
        SZ_setzeZustand($rid, $nachtAn ? 't-nacht' : 'aus', null);
        $dauer = $c['nach'] < 60 ? $c['nach'] . ' min' : ($c['nach'] / 60) . ' h';
        AU_log('Timer: ' . $raeume[$rid]['name'] . " – Licht brannte {$dauer}, " . ($c['was'] === 'aus' ? 'ausgeschaltet' : 'auf Nachtlicht gedimmt'));
    }
    $st = AU_status(); $st['timer'] = (object)$neu; AU_status($st);
}

// Minuten-Takt
function Automatik_Takt(): void
{
    $d = AU_daten();
    AU_guteNachtAblauf();
    AU_rkAblauf();
    AU_timerTakt($d);
    if ($d['aktiv']) AU_rueckfall($d);                                     // Pause abgelaufen → zurück zur Szene (je Raum einstellbar)
    $ph = Automatik_Phase()['phase'];
    $st = AU_status();
    $alt = $st['phase'] ?? null;
    if ($alt === $ph) return;
    $st['phase'] = $ph; AU_status($st);
    if ($alt === null || !$d['aktiv']) return;                            // erster Lauf / Automatik aus: nur merken
    AU_phasenwechsel($ph, $alt);
}

// ================= Einrichtung (Takt, Anwesenheit) =================
// Die Kern-Instanz beobachtet die Anwesenheits-Variable und hält den Minuten-Takt (Dienst automatikEinrichten).
function Automatik_Einrichten(): array
{
    return LA_dienst('automatikEinrichten') ?? ['ok' => true, 'hinweis' => []];
}

// ================= Für die Oberfläche =================
function Automatik_Status(): array
{
    $d = AU_daten(); $ph = Automatik_Phase(); $st = AU_status();
    return ['aktiv' => (bool)$d['aktiv'], 'phase' => $ph['phase'], 'phaseName' => $ph['name'],
            'naechsteName' => $ph['naechsteName'], 'naechsteUm' => $ph['naechsteUm'],
            'anwesend' => Automatik_Anwesend($d), 'guteNachtBis' => !empty($st['gnBis']) ? date('H:i', $st['gnBis']) : null];
}
function Automatik_Einstellungen(): array
{
    $d = AU_daten(); $ph = Automatik_Phase(); $so = AU_sonne(); $st = AU_status();
    $vid = (int)$d['anwesenheit'];
    $var = null;
    if ($vid > 0 && IPS_VariableExists($vid)) {
        $var = ['name' => IPS_GetName($vid), 'wert' => GetValueFormatted($vid)];
    }
    $raeume = [];
    foreach (array_keys(Szene_Raeume()) as $rid) $raeume[$rid] = AU_raum($d, $rid);
    $g = $ph['grenzen'];
    return ['aktiv' => (bool)$d['aktiv'], 'anwesenheit' => $vid, 'umkehren' => (bool)$d['umkehren'], 'variable' => $var,
            'anwesend' => Automatik_Anwesend($d), 'morgen' => $d['morgen'], 'nacht' => $d['nacht'], 'abendVersatz' => (int)$d['abendVersatz'], 'tagVersatz' => (int)$d['tagVersatz'],
            'szenen' => $d['szenen'], 'heuteSatz' => (int)date('N') >= 6 ? 'we' : 'wt',
            'we' => (fn($w) => ['morgen' => $w['morgen'], 'nacht' => $w['nacht'], 'tagVersatz' => (int)$w['tagVersatz'], 'abendVersatz' => (int)$w['abendVersatz'], 'szenen' => $w['szenen']])(AU_satz($d, true)),
            'heimArt' => $d['heimArt'], 'gnMinuten' => (int)$d['gnMinuten'], 'raeume' => (object)$raeume,
            'phase' => $ph['name'], 'phaseKey' => $ph['phase'], 'naechste' => $ph['naechsteName'] . ' ab ' . $ph['naechsteUm'],
            'sonne' => ['auf' => date('H:i', $so['auf']), 'unter' => date('H:i', $so['unter']), 'standort' => $so['standort'],
                        'std' => ['auf' => date('H:i', $so['std']['auf']), 'unter' => date('H:i', $so['std']['unter'])],
                        'var' => $so['var'], 'wahl' => AU_sonneWahl()],
            'plan' => array_map(fn($t) => date('H:i', $t), $g),
            'phasen' => array_map(fn($k, $p) => ['k' => (string)$k, 'n' => $p['n'], 'zu' => $p['zu'], 'eigen' => $p['eigen'], 'zeit' => $p['zeit'] ?? null], array_keys(AU_phasen($d)), AU_phasen($d)),
            'leiste' => AU_leiste($d),
            'heimSzene' => (object)$d['heimSzene'],
            'timer' => (object)array_filter(array_map('AU_timerCfg', $d['timer'])),
            'laeuft' => LA_dienst('automatikLaeuft'),
            'rueckkehr' => array_map(fn($v) => ['lampen' => (object)$v['lampen'], 'aus' => $v['aus']], AU_rkConfig($d))];
}
// Zeitleiste von heute für die Oberfläche: [[Phase, von (Minuten), bis (Minuten)], …]
function AU_leiste(array $d): array
{
    $heute = strtotime('today'); $punkte = [$heute];
    foreach (AU_ablauf($d, AU_grenzen($d)) as [, $s]) if ($s > $heute && $s < $heute + 86400) $punkte[] = $s;
    sort($punkte); $l = [];
    foreach ($punkte as $i => $s) {
        $bis = $punkte[$i + 1] ?? $heute + 86400; if ($bis <= $s) continue;
        $k = Automatik_Phase($s)['phase'];
        if ($l && $l[count($l) - 1][0] === $k) { $l[count($l) - 1][2] = (int)(($bis - $heute) / 60); continue; }
        $l[] = [$k, (int)(($s - $heute) / 60), (int)(($bis - $heute) / 60)];
    }
    return $l;
}
function Automatik_EinstellungSetzen(array $w): array
{
    $d = AU_daten();
    // v1.17: eigene Phasen anlegen/ändern/löschen, Grundphasen umbenennen, Szene beim Heimkommen
    $uhr = fn($z) => preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', (string)$z);
    $nameOk = fn($n) => ($n = trim((string)$n)) !== '' && mb_strlen($n) <= 30;
    if (isset($w['phase_neu'])) {
        $x = (array)$w['phase_neu'];
        if (!$nameOk($x['n'] ?? '')) return ['fehler' => ['Bitte einen Namen eingeben (höchstens 30 Zeichen)']];
        if (!$uhr($x['zeit'] ?? '')) return ['fehler' => ['Ungültige Uhrzeit']];
        $nr = 1; foreach ($d['eigene'] as $e) $nr = max($nr, (int)substr((string)$e['id'], 1) + 1);
        $d['eigene'][] = ['id' => 'p' . $nr, 'n' => trim((string)$x['n']), 'zeit' => (string)$x['zeit']];
    }
    if (isset($w['phase_name'], $w['phase'])) {
        if (!$nameOk($w['phase_name'])) return ['fehler' => ['Bitte einen Namen eingeben (höchstens 30 Zeichen)']];
        $n = trim((string)$w['phase_name']);
        if (isset(AU_PHASEN[$w['phase']])) { if ($n === AU_PHASEN[$w['phase']]) unset($d['namen'][$w['phase']]); else $d['namen'][$w['phase']] = $n; }
        else { $ok = false; foreach ($d['eigene'] as &$e) if ($e['id'] === $w['phase']) { $e['n'] = $n; $ok = true; } unset($e); if (!$ok) return ['fehler' => ['Phase unbekannt']]; }
    }
    if (isset($w['phase_zeit'], $w['phase'])) {
        if (!$uhr($w['phase_zeit'])) return ['fehler' => ['Ungültige Uhrzeit']];
        $ok = false; foreach ($d['eigene'] as &$e) if ($e['id'] === $w['phase']) { $e['zeit'] = (string)$w['phase_zeit']; $ok = true; } unset($e);
        if (!$ok) return ['fehler' => ['Phase unbekannt']];
    }
    if (isset($w['phase_loeschen'])) {
        $id = (string)$w['phase_loeschen'];
        $d['eigene'] = array_values(array_filter($d['eigene'], fn($e) => $e['id'] !== $id));
        unset($d['szenen'][$id], $d['we']['szenen'][$id], $d['heimSzene'][$id]);
    }
    if (isset($w['heimSzene'], $w['phase'])) {
        if (!isset(AU_phasen($d)[$w['phase']])) return ['fehler' => ['Phase unbekannt']];
        $v = (string)$w['heimSzene'];
        if ($v !== '' && $v !== 'nichts' && !SZ_vorlage($v)) return ['fehler' => ['Unbekannte Vorlage']];
        if ($v === '') unset($d['heimSzene'][$w['phase']]); else $d['heimSzene'][$w['phase']] = $v;
    }
    foreach (['auf', 'unter'] as $k) if (array_key_exists('sonne_' . $k, $w)) {   // v1.19: Sonnenzeit aus Variable, 0 = Standort
        $v = (int)$w['sonne_' . $k];
        if ($v !== 0 && (!IPS_VariableExists($v) || (int)IPS_GetVariable($v)['VariableType'] !== 1)) return ['fehler' => ['Bitte eine Zahl-Variable mit Uhrzeit wählen']];
        $d['sonne'][$k] = $v;
    }
    if (array_key_exists('aktiv', $w))    $d['aktiv'] = (bool)$w['aktiv'];
    if (array_key_exists('umkehren', $w)) $d['umkehren'] = (bool)$w['umkehren'];
    if (array_key_exists('anwesenheit', $w)) {
        $v = (int)$w['anwesenheit'];
        if ($v !== 0 && !IPS_VariableExists($v)) return ['fehler' => ["Variable {$v} gibt es nicht"]];
        $d['anwesenheit'] = $v;
    }
    // v1.11: mit 'satz' => 'we' gelten Uhrzeiten/Versatz/Szene für Sa–So (Abweichungen in $d['we'])
    $we = ($w['satz'] ?? '') === 'we';
    $setz = function (string $k, $v) use (&$d, $we) { if ($we) $d['we'][$k] = $v; else $d[$k] = $v; };
    foreach (['morgen', 'nacht'] as $k) if (isset($w[$k])) {
        if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', (string)$w[$k])) return ['fehler' => ['Ungültige Uhrzeit']];
        $setz($k, (string)$w[$k]);
    }
    if (isset($w['tagVersatz'])) { $v = (int)$w['tagVersatz']; if ($v < -120 || $v > 120) return ['fehler' => ['Ungültiger Versatz']]; $setz('tagVersatz', $v); }
    if (isset($w['abendVersatz'])) { $v = (int)$w['abendVersatz']; if ($v < -120 || $v > 120) return ['fehler' => ['Ungültiger Versatz']]; $setz('abendVersatz', $v); }
    if (isset($w['gnMinuten']))    { $v = (int)$w['gnMinuten'];    if (!in_array($v, [0, 5, 10, 15, 30, 60], true)) return ['fehler' => ['Ungültige Dauer']]; $d['gnMinuten'] = $v; }
    if (isset($w['szene'], $w['phase']) && isset(AU_phasen($d)[$w['phase']])) {
        $id = (string)$w['szene'];
        if ($id === 'gute-nacht' && $w['phase'] !== 'nacht') return ['fehler' => ['„Gute Nacht“ gibt es nur für die Nacht']];
        if ($id !== '' && $id !== 'gute-nacht' && !SZ_vorlage($id)) return ['fehler' => ['Unbekannte Vorlage']];
        if ($we) $d['we']['szenen'][$w['phase']] = $id; else $d['szenen'][$w['phase']] = $id;
    }
    if (isset($w['heimArt'])) {
        if (!in_array($w['heimArt'], ['nichts', 'szene', 'eigen'], true)) return ['fehler' => ['Ungültige Auswahl']];
        $d['heimArt'] = $w['heimArt'];
    }
    if (isset($w['raum'], $w['feld']) && in_array($w['feld'], ['auto', 'einschalten', 'morgens', 'heim', 'selbst'], true)) {
        $rid = (int)$w['raum'];
        if (!isset(Szene_Raeume()[$rid])) return ['fehler' => ['Raum unbekannt']];
        $o = AU_raum($d, $rid);
        if ($w['feld'] === 'selbst') {                                     // Auswahl „Selbst an“: '' | morgens | abends | beide
            if (!in_array($w['wert'], ['', 'morgens', 'abends', 'beide'], true)) return ['fehler' => ['Ungültige Auswahl']];
            $o['morgens'] = in_array($w['wert'], ['morgens', 'beide'], true);
            $o['einschalten'] = in_array($w['wert'], ['abends', 'beide'], true);
        } else $o[$w['feld']] = !empty($w['wert']);
        $d['raeume'][$rid] = $o;
    }
    if (isset($w['timer_raum'])) {                                        // v1.21: Timer je Raum anlegen/ändern (Werte) bzw. entfernen (null)
        $rid = (int)$w['timer_raum'];
        if (!isset(Szene_Raeume()[$rid])) return ['fehler' => ['Raum unbekannt']];
        if (($w['timer'] ?? null) === null) unset($d['timer'][$rid], $d['timer'][(string)$rid]);
        else {
            $c = AU_timerCfg(array_merge((array)($d['timer'][$rid] ?? []), (array)$w['timer']));
            if (!$c) return ['fehler' => ['Ungültige Einstellung']];
            $d['timer'][$rid] = $c;
        }
    }
    AU_daten($d);
    $e = Automatik_Einrichten();
    return ['ok' => true, 'fehler' => $e['hinweis']];
}

// Anwesenheit hat sich geändert (Ereignis im Skript, Nachricht im Modul)
function Automatik_AnwesenheitGeaendert(): void
{
    $an = Automatik_Anwesend(AU_daten());
    if ($an !== null) AU_anwesenheit($an);
}
