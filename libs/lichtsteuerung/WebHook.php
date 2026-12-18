<?php
// Lichtsteuerung – WebHook v45 (Bibliothek des Moduls IPSLight)
// v45: Pause nach Handbedienung auch, wenn im dunklen Raum eine einzelne Lampe/Farbe eingeschaltet wird – LW_raumManuell zählt die eben gesendeten
//      Befehle (die Variablen der Hue-Geräte kommen erst Zehntelsekunden später über den Eventstream; vorher: Raum blieb „Aus“, kein Schloss).
// v44: Aktion melder_hinzufuegen (Bewegungsmelder aus IP-Symcon); api/variablen liefert auch Kommazahlen (Helligkeit) und den Typ.
// v43: Zustands-Zeile nennt einen vom Benutzer deaktivierten Eventstream „deaktiviert“.
// v42: kein IPS_LogMessage-Rückfall mehr (Store-Regeln); Aktion eventstream_anlegen (Eventstream nur per Knopf).
// /hook/lichtsteuerung der Kern-Instanz: liefert Oberfläche + API (LW_anfrage), Aktionen im Hintergrund (LW_hintergrund).
// v41: nur noch Modul – Skript-Einstieg entfernt; ohne Hue-Modul: keine Lampentypen (hue_typ), kein „Räume umstellen“ (hue_umstellen),
//      kein Schalter „direkt“ (hue_direkt).
// v40: Token und Eventstream-Zählung über die Ablage (Adapter v29: im Modul Attribute der Kern-Instanz); LW_kachelInhalt = Inhalt der
//      Variable „Licht“ (Kachel mit der Oberfläche, vorher Skript „Oberfläche einrichten“).
// v39: Stufe A – Namen/Reihenfolge über LA_name/LA_pos (Räume, Bereiche, Lampen der Struktur sind keine Objekte); Kategorienliste für
//      „Neue Lampen“ aus der Struktur; Aktionen bereich_anlegen/umbenennen/loeschen; Übernahme (struktur_*) über die Kern-Instanz.
// v38: Raumkachel sieht aus wie die Oberfläche: LW_raumKachel liefert den Raum im Format von api/zustand (+ Effekte, Favoriten),
//      LW_kachelAktion nimmt dieselben Aktionen wie die Oberfläche (typ …) für den eigenen Raum.
// v37: Einzelne Lampe geschaltet → Zielwert an die Raumkachel (LA_sollMelden).
// v36: Raumkachel zeigt nach einer Bedienung die Zielwerte (LW_vorhersage), bis die Lampen sie melden – vorher sprangen die Schalter
//      einzeln um. An/Aus aus der Kachel meldet, ob ein Gruppenbefehl ging oder einzeln geschaltet wurde.
// v35: Raumkachel (Stufe K, Instanz „Lichtsteuerung Raum“): LW_raumKachel liefert den Zustand eines Raums, LW_kachelAktion führt
//      eine Bedienung der Kachel aus (über dieselben Aktionen wie die Oberfläche).
// v34: Läuft auch im Modul IPSLight (Adapter v25): die Anfrage steckt in LW_anfrage(), Hintergrund-Läufe und der zweite Lauf für
//      die Hue-Lampentypen gehen dort über LA_dienst. Im Skript ändert sich nichts.
// v33: Hue-App angleichen – api/hueraeume (Vorschau, ?zonen=0|1, liest die Bridge erst beim Öffnen der Karte „Räume“), Aktion
//      hue_raeume_angleichen {zonen} (Szenen v38); nach „Lampe übernehmen“ wird die Bridge nachgezogen, wenn eingeschaltet.
// v32: Räume verwalten – api/verwaltung liefert struktur (Bereiche/Räume/Lampen, „Neu“); Aktionen raum_anlegen, raum_umbenennen,
//      raum_bereich, raum_loeschen, lampe_verschieben, einrichten {ausfuehren} (Szenen v37).
// v31: Aktion hue_umstellen {art: vorschau|hin|zurueck} – Räume auf eigene Hue-Lampen umstellen und zurück (Szenen v30).
// v30: „Von der Bridge lesen“ richtet vorher die eigenen Hue-Lampen/-Räume neu ein (Skript „Hue-Lampen“ ab v5, Mitglieder aktuell).
// v29: Aktion hue_direkt {an} – Hue-Lampen direkt über die Bridge schalten (Adapter v19), Stand in bridge.direkt.
// v28: Eigene Kopplung mit der Hue-Bridge – Stand in api/verwaltung (bridge), Aktionen bridge_suchen|bridge_koppeln|bridge_testen|bridge_entkoppeln (Adapter v17).
// v27: Meldungen (Adapter v16) in api/verwaltung, Aktion meldungen_leeren; eigene Meldungen über LW_meldung statt Meldungsfenster.

const LW_HOOK = '/hook/lichtsteuerung';

// ================= Hilfsfunktionen =================
// Meldung in die Liste der Lichtsteuerung (v42: ohne Rückfall auf IPS_LogMessage – Store-Regeln)
function LW_meldung(string $quelle, string $text, string $art = 'info'): void
{
    LA_meldung($quelle, $text, $art);
}
function LW_sortiert(array $ids): array
{
    usort($ids, function ($a, $b) {
        return (LA_pos($a) <=> LA_pos($b)) ?: strnatcasecmp(LA_name($a), LA_name($b));   // v39: auch für Nummern der Struktur
    });
    return $ids;
}
function LW_effekte(int $id): array
{
    $e = [];
    foreach (Licht_Effekte($id) as $wert => $name) $e[] = ['wert' => $wert, 'name' => $name];
    return $e;
}
function LW_json($daten): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

// Gesamtzustand für die Oberfläche
function LW_zustand(bool $voll): array
{
    $kat  = Licht_Katalog();
    $grp  = Licht_RaumGruppen();
    $alle = Szene_Raeume();
    $raeume = []; $bereiche = []; $eff = [];
    $problem = Szene_ProblemLampen();
    $mit = Licht_GruppenMitglieder();
    $sp = LA_speicher();                                                    // zuletzt gemerkte Helligkeit (für Regler bei ausgeschalteten Lampen)

    foreach (LW_sortiert(array_keys($alle)) as $rid) {
        $r = $alle[$rid];
        $b = ($r['bereich'] && $r['bereich'] !== $rid) ? $r['bereich'] : 0;
        if (!isset($bereiche[$b])) $bereiche[$b] = ['id' => $b, 'name' => $b ? LA_name($b) : 'Räume', 'raeume' => []];
        $bereiche[$b]['raeume'][] = $rid;

        $lampen = [];
        foreach (LW_sortiert($r['lampen']) as $id) {
            $l = $kat[$id];
            $lampen[] = array_merge(['id' => $id, 'name' => $l['name'], 'sys' => $l['sys'], 'typ' => $l['typ'], 'caps' => $l['caps'],
                                     'problem' => isset($problem[$id]), 'briZuletzt' => $sp[(string)$id]['bri'] ?? null], Licht_Get($id));
            if ($voll && in_array('effekt', $l['caps'])) $eff[$id] = LW_effekte($id);
        }
        $z = Szene_Zustand($rid);
        $raeume[] = ['id' => $rid, 'name' => $r['name'], 'bereich' => $b,
                     'aktiv' => $z['aktiv'], 'aktivName' => $z['name'],
                     'gesperrtBis' => $z['gesperrt_bis'], 'gesperrtBisText' => $z['gesperrt_bis'] ? date('H:i', $z['gesperrt_bis']) : null,
                     'zurueck' => ($z['gesperrt_bis'] && LW_automatik() && function_exists('Automatik_RueckZiel')) ? Automatik_RueckZiel($rid) : null,
                     'besuch' => function_exists('SZ_besuch') && SZ_besuch($rid),
                     'hueGruppe' => !empty($grp[$rid]) && (bool)array_filter($grp[$rid], fn($g) => count($mit[(string)$g] ?? []) >= 2), 'szenen' => Szene_Liste($rid), 'lampen' => $lampen];
    }

    $reihe = LW_sortiert(array_values(array_filter(array_keys($bereiche))));
    if (isset($bereiche[0])) $reihe[] = 0;
    $vorlagen = array_map(fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'haus' => $t['haus'], 'nacht' => $t['nacht'], 'bri' => $t['bri'], 'ct' => $t['ct'], 'color' => $t['color'],
                                         'raeume' => $t['raeume'] ?? null, 'rest' => $t['rest'] ?? 'keep'], SZ_daten()['vorlagen']);

    $erg = ['ok' => true, 'zeit' => date('H:i'), 'vorlagen' => $vorlagen,
            'bereiche' => array_map(fn($b) => $bereiche[$b], $reihe), 'raeume' => $raeume,
            'auffaelligkeiten' => count(Szene_Auffaelligkeiten()),
            'favoriten' => (object)(function_exists('Szene_Favoriten') ? Szene_Favoriten() : []),
            'automatik' => LW_automatik() ? Automatik_Status() : null,
            'hausszenen' => function_exists('Szene_Hausszenen') ? array_map(fn($h) => ['id' => $h['id'], 'name' => $h['name'], 'raeume' => (object)$h['raeume'], 'rest' => $h['rest'] ?? 'keep'], Szene_Hausszenen()) : []];
    if ($voll) $erg['effekte'] = (object)$eff;
    return $erg;
}

// Daten für den Bereich "Verwaltung"
function LW_verwaltung(): array
{
    $kat = Licht_Katalog();
    $mit = Licht_GruppenMitglieder();
    $hueL = array_filter($kat, fn($l) => $l['sys'] === 'Hue' && $l['typ'] === 'geraet');
    $gr = [];
    foreach (Licht_RaumGruppen() as $rid => $gs) foreach ($gs as $g) $gr[$g] = $rid;
    if (Licht_HausGruppe()) $gr[Licht_HausGruppe()] = -1;
    $namen = fn(array $ids) => array_values(array_map(fn($i) => $kat[$i]['name'] ?? (string)$i, $ids));
    $hue = [];
    foreach ($gr as $g => $rid) {
        $soll = $rid === -1 ? array_keys($hueL) : array_keys(array_filter($hueL, fn($l) => $l['raum'] === $rid));
        $ist  = isset($mit[(string)$g]) ? array_map('intval', $mit[(string)$g]) : null;
        $hue[] = ['id' => $g, 'name' => LA_name((int)$g), 'raum' => $rid === -1 ? 'ganzes Haus' : ($rid ? LA_name((int)$rid) : 'ohne Raum'),
                  'gemessen' => $ist !== null, 'anzahl' => $ist ? count($ist) : 0, 'hinweis' => ((array)($mit['_hinweise'] ?? []))[(string)$g] ?? null,
                  'zuviel' => $ist !== null ? $namen(array_diff($ist, $soll)) : [], 'fehlt' => $ist !== null ? $namen(array_diff($soll, $ist)) : []];
    }
    $kats = [];                                                            // Bereich › Raum (für die Zuordnung neuer Lampen)
    foreach (Szene_RaumStruktur()['bereiche'] as $b) foreach ($b['raeume'] as $r) $kats[] = ['id' => $r['id'], 'name' => $b['name'] . ' › ' . $r['name']];
    return ['ok' => true, 'nacht' => Szene_Nachtlichter(), 'ausnahmen' => Szene_Ausnahmen(), 'hue' => $hue,
            'einstellungen' => (object)Szene_Einstellungen(), 'raumKategorien' => $kats, 'auff' => Szene_Auffaelligkeiten(),
            'ausgeblendet' => Szene_Ausgeblendet(),
            'struktur' => function_exists('Szene_RaumStruktur') ? Szene_RaumStruktur() : null,
            'automatik' => LW_automatik() ? Automatik_Einstellungen() : null,
            'uebergang' => (int)(SZ_einst()['_uebergang'] ?? 400),
            'geraete' => LW_geraete(), 'zustand' => LW_systemzustand(),
            'meldungen' => function_exists('Licht_Meldungen') ? Licht_Meldungen() : [],
            'bridge' => function_exists('Licht_BridgeStatus') ? Licht_BridgeStatus() : null,
            'ausloeserLog' => (LW_ausloeser() && function_exists('Ausloeser_Protokoll')) ? Ausloeser_Protokoll() : []];
}
// v26: Läuft alles? Automatik-Takt, Hue-Eventstream, Hue-Bridge, Auslöser – je ['name', 'ok' (true|false|null = nicht genutzt), 'text']
function LW_systemzustand(): array
{
    $z = []; $sys = LA_kat('LS_System');
    $vor = function (int $t): string { $d = time() - $t; return $d < 90 ? 'gerade eben' : ($d < 5400 ? 'vor ' . round($d / 60) . ' Min.' : 'vor ' . round($d / 3600) . ' Std.'); };
    if (LW_automatik()) {
        $a = Automatik_Einstellungen();
        $z[] = ['name' => 'Automatik', 'ok' => !$a['aktiv'] ? null : $a['laeuft'] !== false,
                'text' => !$a['aktiv'] ? 'ausgeschaltet' : ($a['laeuft'] === false ? 'Takt läuft nicht – Instanz „Lichtsteuerung“ prüfen (Status „Läuft“?)' : 'läuft')];
    } else $z[] = ['name' => 'Automatik', 'ok' => null, 'text' => 'Skript fehlt'];
    $sse = LA_finde('LS_Eventstream');                                      // v38+: auch unter der Kern-Instanz
    if (!$sse) $z[] = ['name' => 'Hue-Eventstream', 'ok' => null, 'text' => 'nicht eingerichtet'];
    else {
        $st = (int)(IPS_GetInstance($sse)['InstanceStatus'] ?? 0);
        $zu = (int)(LA_json('LS_EventStat', 'Eventstream-Statistik (intern)')['zuletzt'] ?? 0);   // v40: Ablage
        $z[] = ['name' => 'Hue-Eventstream', 'ok' => $st === 102 && $zu > time() - 3600,
                'text' => !@IPS_GetProperty($sse, 'Active') ? 'deaktiviert (in IP-Symcon ausgeschaltet)'   // v43: Entscheidung des Benutzers
                    : ($st !== 102 ? "Verbindung gestört (Status {$st})" : ($zu ? 'letzte Meldung ' . $vor($zu) : 'noch keine Meldung'))];
    }
    $e = LA_json('LS_Erreichbar', 'Erreichbarkeit (intern)');
    $fehl = (int)($e['fehl'] ?? 0);
    $z[] = ['name' => 'Hue-Bridge', 'ok' => $fehl < time() - 600, 'text' => $fehl >= time() - 600 ? 'zuletzt nicht erreichbar (' . $vor($fehl) . ')' : 'erreichbar'];
    if (LW_ausloeser() && function_exists('Ausloeser_Zustand')) {
        $a = Ausloeser_Zustand();
        $z[] = ['name' => 'Schalter', 'ok' => $a['geraete'] === 0 ? null : $a['ereignisse'] > 0,
                'text' => $a['geraete'] === 0 ? 'nichts belegt' : ($a['ereignisse'] > 0 ? "{$a['geraete']} " . ($a['geraete'] === 1 ? 'Gerät' : 'Geräte') . ' aktiv'
                          : 'keine Tasten beobachtet – Instanz „Lichtsteuerung“ prüfen')];
    }
    return $z;
}
// v26: Variablen zur Auswahl (Anwesenheit, v44 auch Melder): Bool-, Integer- und Float-Variablen außerhalb der Lichtsteuerung, mit Ort und Typ
function LW_variablen(): array
{
    $root = LA_root(); $erg = [];
    foreach (IPS_GetVariableList() as $v) {
        $typ = (int)IPS_GetVariable($v)['VariableType'];
        if ($typ < 0 || $typ > 2) continue;
        for ($p = $v, $n = 0, $drin = false; $p > 0 && $n < 30; $p = IPS_GetParent($p), $n++) if ($p === $root) { $drin = true; break; }
        if ($drin) continue;
        $erg[] = ['id' => $v, 'ort' => IPS_GetLocation($v), 'wert' => (string)@GetValueFormatted($v), 'typ' => $typ];
        if (count($erg) >= 5000) break;
    }
    usort($erg, fn($a, $b) => strnatcasecmp($a['ort'], $b['ort']));
    return ['ok' => true, 'variablen' => $erg];
}
// Bibliotheken des Moduls (immer geladen; Abfrage nur für Prüfstände mit Attrappen)
function LW_ausloeser(): bool { return function_exists('Ausloeser_Daten'); }
// Schalter & Sensoren mit ihrer Belegung (cfg); ohne Skript „Auslöser“ ohne Belegung
function LW_geraete(): array
{
    if (!function_exists('Szene_Geraete')) return [];
    $g = Szene_Geraete();
    if (LW_ausloeser() && function_exists('Ausloeser_TasterGeraete')) $g = array_merge($g, Ausloeser_TasterGeraete());   // v23: externe Taster
    $cfg = LW_ausloeser() ? Ausloeser_Daten() : null;
    foreach ($g as &$x) $x['cfg'] = $cfg === null ? null : (object)($cfg[$x['id']] ?? []);
    unset($x);
    return $g;
}
function LW_automatik(): bool { return function_exists('Automatik_Status'); }
function LW_erkennung(): bool { return function_exists('Erkennung_Suchen'); }

// Nur erlaubte Werte aus der Oberfläche übernehmen
function LW_soll(array $s): array
{
    $o = [];
    if (array_key_exists('on', $s)) $o['on'] = (bool)$s['on'];
    if (isset($s['bri']))   $o['bri'] = max(1, min(100, (int)$s['bri']));
    if (isset($s['ct']))    $o['ct']  = max(2000, min(6500, (int)$s['ct']));
    if (isset($s['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$s['color'])) $o['color'] = strtoupper($s['color']);
    if (isset($s['effekt']) && is_scalar($s['effekt']) && $s['effekt'] !== '') $o['effekt'] = $s['effekt'];
    return $o;
}

// Raum als "von Hand geändert" markieren (Sperre) oder als "aus"
// v45: $gesendet = [Lampe => an?] der eben gesendeten Befehle – gilt statt des (noch alten) Werts der Variable
function LW_raumManuell(int $raum, array $gesendet = []): void
{
    $an = false;
    foreach (SZ_lampenImRaum($raum) as $id) if (isset($gesendet[$id]) ? (bool)$gesendet[$id] : (bool)(Licht_Get($id)['on'] ?? false)) { $an = true; break; }
    SZ_setzeZustand($raum, $an ? 'manuell' : 'aus', $an ? time() + SZ_sperreSek($raum) : null);
}
// ================= Vorhersage für die Oberfläche =================
// Was eine Aktion an den Lampen ändern wird – damit die Oberfläche das sofort anzeigt, statt auf die Rückmeldung der Geräte zu warten.
function LW_eintragAnzeige(array $l, array $e): ?array
{
    $m = $e['mode'] ?? 'on';
    if ($m === 'keep') return null;
    if ($m === 'off') return ['on' => false];
    $o = ['on' => true];
    if (isset($e['bri']) && (in_array('dimmen', $l['caps'], true) || $l['typ'] === 'kanal')) $o['bri'] = (int)$e['bri'];
    if (isset($e['effekt']) && $e['effekt'] !== '' && $e['effekt'] !== null && in_array('effekt', $l['caps'], true)) { $o['effekt'] = $e['effekt']; $o['modus'] = 'effekt'; }
    elseif (!empty($e['color']) && in_array('farbe', $l['caps'], true)) { $o['color'] = strtoupper($e['color']); $o['modus'] = 'farbe'; }
    elseif (isset($e['ct']) && in_array('weißton', $l['caps'], true)) { $o['ct'] = (int)$e['ct']; $o['modus'] = 'weiss'; }
    return $o;
}
// v25: „Weiß“ für die ganze Raumfarbe – Farblampe auf Weißton (der zuletzt genutzte, sonst warmweiß)
function LW_weissEintrag(int $id): array
{
    $ct = (int)(Licht_Get($id)['ct'] ?? 0); $ct = $ct >= 2000 ? $ct : 2700;
    if (!in_array('weißton', Licht_Katalog()[$id]['caps'] ?? [], true)) return ['mode' => 'on', 'color' => LA_kelvinHex($ct)];   // reine Farblampe
    return ['mode' => 'on', 'ct' => $ct];
}
function LW_vorhersage(array $a): array
{
    $kat = Licht_Katalog(); $raum = (int)($a['raum'] ?? 0); $e = [];
    $szene = function (int $rid, string $sz) use (&$e) { $id = SZ_finde($rid, $sz); if ($id !== null) foreach (SZ_eintraege($rid, $id) ?? [] as $lid => $x) $e[$lid] = $x; };
    switch ($a['typ'] ?? '') {
        case 'lampe':
            $s = LW_soll((array)($a['soll'] ?? []));
            $x = ['mode' => ($s['on'] ?? true) ? 'on' : 'off'] + $s;
            if (($s['on'] ?? true) && !isset($s['bri']) && !isset($s['ct']) && !isset($s['color']) && !isset($s['effekt'])) { $l = $kat[(int)$a['lampe']] ?? null; return $l ? [(int)$a['lampe'] => ['on' => true]] : []; }
            $e[(int)($a['lampe'] ?? 0)] = $x; break;
        case 'raum_szene': $szene($raum, (string)($a['szene'] ?? '')); break;
        case 'raum_an':    $e = SZ_anEintraege(SZ_lampenImRaum($raum)); break;   // v24: „an“ = 100 % Warmweiß, keine Szene
        case 'raum_aus':   $szene($raum, 'aus'); break;
        case 'hausszene':  if (function_exists('SZ_hausszene') && ($h = SZ_hausszene((string)($a['id'] ?? '')))) $e = SZ_hausszeneEintraege($h)[0]; break;
        case 'haus':       if (function_exists('SZ_hausEintraege')) $e = SZ_hausEintraege((string)($a['vorlage'] ?? ''))[0]; break;
        case 'szene_testen': if (function_exists('SZ_editorEintraege')) $e = SZ_editorEintraege($a); break;
        case 'allesaus':
            $ausn = Szene_Ausnahmen();
            foreach (array_keys($kat) as $id) if (!in_array($id, $ausn, true)) $e[$id] = ['mode' => 'off'];
            break;
        case 'gute_nacht':
            $ausn = Szene_Ausnahmen(); $nl = Szene_Nachtlichter(); $t = SZ_vorlage('t-nacht');
            foreach (array_keys($kat) as $id) {
                if (in_array($id, $nl, true)) $e[$id] = ['mode' => 'on', 'bri' => (int)($t['bri'] ?? 5), 'ct' => (int)($t['ct'] ?? 2200)];
                elseif (!in_array($id, $ausn, true)) $e[$id] = ['mode' => 'off'];
            }
            break;
        case 'raum_hell':
            $bri = max(1, min(100, (int)($a['bri'] ?? 50)));
            $an = array_values(array_filter(SZ_lampenImRaum($raum), fn($id) => Licht_Get($id)['on']));
            if (!$an) { $e = SZ_anEintraege(SZ_lampenImRaum($raum), $bri); break; }
            foreach ($an as $id) $e[$id] = array_merge($e[$id] ?? ['mode' => 'on'], ['mode' => 'on', 'bri' => $bri]);
            break;
        case 'raum_farbe':
            $f = (string)($a['color'] ?? ''); if ($f !== 'weiss' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $f)) break;
            $farbig = array_values(array_filter(SZ_lampenImRaum($raum), fn($id) => in_array('farbe', $kat[$id]['caps'] ?? [], true)));
            $ziel = array_values(array_filter($farbig, fn($id) => Licht_Get($id)['on'])) ?: $farbig;
            foreach ($ziel as $id) $e[$id] = $f === 'weiss' ? LW_weissEintrag($id) : ['mode' => 'on', 'color' => $f];
            break;
    }
    $erg = [];
    foreach ($e as $id => $x) if (isset($kat[$id]) && ($o = LW_eintragAnzeige($kat[$id], (array)$x)) !== null) $erg[$id] = $o;
    return $erg;
}

function LW_ausfuehren(array $a): array
{
    $raum = (int)($a['raum'] ?? 0);
    $kat  = Licht_Katalog();
    switch ($a['typ'] ?? '') {
        case 'lampe':
            $id = (int)($a['lampe'] ?? 0);
            if (!isset($kat[$id])) return ['fehler' => ['Lampe unbekannt']];
            $soll = LW_soll((array)($a['soll'] ?? []));
            Licht_Set($id, $soll);
            if (function_exists('LA_sollMelden')) LA_sollMelden([$id => $soll + ['on' => true]]);   // v37
            $t = microtime(true);
            if ($kat[$id]['raum']) LW_raumManuell($kat[$id]['raum'], [$id => (bool)($soll['on'] ?? true)]);
            SZ_kontrolle([$id => $soll + ['on' => true]], $t);                    // Befehl übernommen?
            return ['ok' => true, 'fehler' => Licht_Fehler()];
        case 'raum_szene': return Szene_Anwenden($raum, (string)($a['szene'] ?? ''));
        case 'raum_an':    return Szene_RaumAn($raum);
        case 'raum_aus':   return Szene_Anwenden($raum, 'aus');
        case 'raum_hell':
            $bri = max(1, min(100, (int)($a['bri'] ?? 50)));
            $an  = array_values(array_filter(SZ_lampenImRaum($raum), fn($id) => Licht_Get($id)['on']));
            if (!$an) return Szene_RaumAn($raum, $bri);                       // v24: Raum war aus → „an“ mit dieser Helligkeit
            $gesetzt = [];
            foreach ($an as $id) {
                if (in_array('dimmen', $kat[$id]['caps']) || $kat[$id]['typ'] === 'kanal') { Licht_Set($id, ['on' => true, 'bri' => $bri]); $gesetzt[$id] = ['on' => true, 'bri' => $bri]; }
            }
            $t = microtime(true);
            LW_raumManuell($raum, array_map(fn() => true, $gesetzt));
            SZ_kontrolle($gesetzt, $t);
            return ['ok' => true, 'fehler' => Licht_Fehler()];
        case 'raum_farbe':
            $farbe = (string)($a['color'] ?? '');
            if ($farbe !== 'weiss' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $farbe)) return ['fehler' => ['Ungültige Farbe']];
            $farbig = array_values(array_filter(SZ_lampenImRaum($raum), fn($id) => in_array('farbe', $kat[$id]['caps'] ?? [], true)));
            if (!$farbig) return ['fehler' => ['In diesem Raum gibt es keine Farblampe']];
            $ziel = array_values(array_filter($farbig, fn($id) => Licht_Get($id)['on']));
            if (!$ziel) $ziel = $farbig;                                       // alles aus: Farblampen einschalten
            $eintraege = [];
            foreach (SZ_lampenImRaum($raum) as $id) $eintraege[$id] = !in_array($id, $ziel, true) ? ['mode' => 'keep'] : ($farbe === 'weiss' ? LW_weissEintrag($id) : ['mode' => 'on', 'color' => strtoupper($farbe)]);
            SZ_ausfuehren($eintraege);                                           // nutzt die Hue-Gruppe, wenn möglich
            LW_raumManuell($raum, array_fill_keys($ziel, true));
            return ['ok' => true, 'fehler' => Licht_Fehler()];
        case 'hausszene':  return Szene_HausszeneAnwenden((string)($a['id'] ?? ''));
        case 'hausszene_speichern':
            $id = isset($a['id']) && $a['id'] !== '' ? (string)$a['id'] : null;
            return Szene_HausszeneSpeichern($id, (string)($a['name'] ?? ''), (array)($a['raeume'] ?? []), (string)($a['rest'] ?? 'keep'));
        case 'hausszene_loeschen': return Szene_HausszeneLoeschen((string)($a['id'] ?? ''));
        case 'hausszene_raum':     return Szene_HausszeneRaumSetzen((string)($a['id'] ?? ''), $raum, (string)($a['szene'] ?? ''));
        case 'gute_nacht':
            if (!LW_automatik()) return ['fehler' => ['Skript „Automatik“ fehlt – bitte im Ordner „System“ anlegen']];
            return Automatik_GuteNacht();
        case 'rueckkehr_speichern':
            if (!LW_automatik()) return ['fehler' => ['Skript „Automatik“ fehlt']];
            return Automatik_RueckkehrSpeichern($a);
        case 'rueckkehr_testen':
            if (!LW_automatik()) return ['fehler' => ['Skript „Automatik“ fehlt']];
            return Automatik_RueckkehrTesten((array)($a['lampen'] ?? []));
        case 'hue_lesen':
            if (LA_hueEinrichten()) { LA_eigen(0, true); LA_daten(true); }    // v30: eigene Lampen/Gruppen auffrischen
            return Szene_HueGruppenLesen();
        case 'szene_speichern': return Szene_SzeneSpeichern($a);
        case 'szene_loeschen':  return Szene_VorlageLoeschen((string)($a['id'] ?? ''));
        case 'szene_testen':    return Szene_SzeneTesten($a);
        case 'uebergang':
            $ms = (int)($a['ms'] ?? 400);
            if (!in_array($ms, [0, 400, 1000, 2000], true)) return ['fehler' => ['Ungültiger Wert']];
            $e = SZ_einst(); $e['_uebergang'] = $ms; SZ_einst($e);
            return ['ok' => true];
        case 'auto_einstellung':
            if (!LW_automatik()) return ['fehler' => ['Skript „Automatik“ fehlt – bitte im Ordner „System“ anlegen']];
            return Automatik_EinstellungSetzen((array)($a['werte'] ?? []));
        case 'haus':       return Szene_Haus((string)($a['vorlage'] ?? ''));
        case 'allesaus':   return Szene_AllesAus();
        case 'speichern':  return Szene_AusZustand($raum, (string)($a['name'] ?? ''));
        case 'loeschen':   return ['ok' => Szene_Loeschen($raum, (string)($a['szene'] ?? ''))];
        case 'entsperren':                                                 // „Jetzt zurück“ (wenn eingestellt) bzw. Pause beenden
            if (LW_automatik() && function_exists('Automatik_Zurueck') && Automatik_Zurueck($raum)) return ['ok' => true, 'zurueck' => true];
            Szene_Entsperren($raum); return ['ok' => true];
        case 'testen':     return Szene_Testen($raum, (array)($a['lampen'] ?? []));
        case 'besuch':     return Szene_Besuch($raum, !empty($a['an']));
        case 'favoriten':  return Szene_FavoritSetzen((string)($a['key'] ?? ''), (array)($a['farben'] ?? []));

        // ---- Szenen-Editor ----
        case 'raumszene_speichern':
            $id = isset($a['id']) && $a['id'] !== '' ? (string)$a['id'] : null;
            return Szene_RaumszeneSpeichern($raum, $id, (string)($a['name'] ?? ''), (array)($a['lampen'] ?? []));
        case 'vorlage_speichern':
            $id = isset($a['id']) && $a['id'] !== '' ? (string)$a['id'] : null;
            return Szene_VorlageSpeichern($id, $a);
        case 'vorlage_loeschen':     return Szene_VorlageLoeschen((string)($a['id'] ?? ''));
        case 'vorlagen_reihenfolge': return Szene_VorlagenReihenfolge((array)($a['ids'] ?? []));
        case 'anpassung_speichern':  return Szene_AnpassungSpeichern($raum, (string)($a['vorlage'] ?? ''), (array)($a['lampen'] ?? []));
        case 'anpassung_loeschen':   return Szene_AnpassungLoeschen($raum, (string)($a['vorlage'] ?? ''));
        case 'umbenennen':           return Szene_Umbenennen($raum, (string)($a['id'] ?? ''), (string)($a['name'] ?? ''));
        case 'reihenfolge':          return Szene_Reihenfolge($raum, (array)($a['ids'] ?? []));

        // ---- Verwaltung ----
        case 'gruppe_setzen': return Szene_GruppeSetzen((string)($a['gruppe'] ?? ''), (int)($a['lampe'] ?? 0), !empty($a['an']));
        case 'einstellung':   return Szene_EinstellungSetzen($raum, $a);
        case 'auff':          return Szene_AuffAktion((string)($a['id'] ?? ''), (string)($a['aktion'] ?? ''));
        case 'erkennung_uebernehmen':
            if (!LW_erkennung()) return ['fehler' => ['Skript „Erkennung“ fehlt oder ist unvollständig – bitte den Inhalt neu einfügen']];
            $r = Erkennung_Uebernehmen((int)($a['ziel'] ?? 0), $raum, (string)($a['name'] ?? ''));
            if (!empty($r['ok']) && function_exists('SZ_hueSyncPlanen')) { LA_daten(true); SZ_hueSyncPlanen(); }   // v33: Hue-App nachziehen
            return $r;
        case 'erkennung_ignorieren':
            if (!LW_erkennung()) return ['fehler' => ['Skript „Erkennung“ fehlt oder ist unvollständig – bitte den Inhalt neu einfügen']];
            return Erkennung_Ignorieren((int)($a['ziel'] ?? 0), (string)($a['name'] ?? ''));
        case 'erkennung_wieder':
            if (!LW_erkennung() || !function_exists('Erkennung_Wieder')) return ['fehler' => ['Skript „Erkennung“ ist veraltet – bitte die aktuelle Version einspielen']];
            return Erkennung_Wieder((int)($a['ziel'] ?? 0));
        case 'taster_uebernehmen': case 'taster_ignorieren': case 'taster_wieder': case 'taster_entfernen':
            if (!LW_ausloeser() || !function_exists('Ausloeser_TasterSuche')) return ['fehler' => ['Skript „Auslöser“ fehlt oder ist veraltet – bitte die aktuelle Version einspielen']];
            if ($a['typ'] === 'taster_uebernehmen') return Ausloeser_TasterUebernehmen((array)($a['ids'] ?? []));
            if ($a['typ'] === 'taster_ignorieren') return Ausloeser_TasterIgnorieren((string)($a['id'] ?? ''));
            if ($a['typ'] === 'taster_wieder') return Ausloeser_TasterWieder((string)($a['id'] ?? ''));
            return Ausloeser_TasterEntfernen((string)($a['id'] ?? ''));
        case 'melder_hinzufuegen':                                         // v44: Bewegungsmelder aus IP-Symcon
            if (!function_exists('Ausloeser_MelderHinzufuegen')) return ['fehler' => ['Auslöser ist veraltet']];
            return Ausloeser_MelderHinzufuegen((int)($a['bewegung'] ?? 0), (int)($a['lux'] ?? 0), (string)($a['name'] ?? ''));
        case 'hue_raeume_angleichen':                                      // v33: Räume der Lichtsteuerung in die Hue-App
            return Szene_HueRaeumeAngleichen(!empty($a['zonen']));
        case 'raum_anlegen': case 'raum_umbenennen': case 'raum_bereich': case 'raum_loeschen': case 'lampe_verschieben': case 'einrichten': case 'bereich_aendern':   // v32, v39
            if ($a['typ'] === 'raum_anlegen') return Szene_RaumAnlegen((int)($a['bereich'] ?? 0), (string)($a['name'] ?? ''));
            if ($a['typ'] === 'bereich_aendern') return function_exists('Szene_BereichAendern') ? Szene_BereichAendern((string)($a['art'] ?? ''), (int)($a['bereich'] ?? 0), (string)($a['name'] ?? '')) : ['fehler' => ['Szenen veraltet']];   // v39
            if ($a['typ'] === 'raum_umbenennen') return Szene_RaumUmbenennen($raum, (string)($a['name'] ?? ''));
            if ($a['typ'] === 'raum_bereich') return Szene_RaumBereich($raum, (int)($a['bereich'] ?? 0));
            if ($a['typ'] === 'raum_loeschen') return Szene_RaumLoeschen($raum);
            if ($a['typ'] === 'lampe_verschieben') return Szene_LampeVerschieben((int)($a['lampe'] ?? 0), $raum);
            return ['ok' => true] + Szene_Einrichten(!empty($a['ausfuehren']));
        case 'bridge_suchen': case 'bridge_koppeln': case 'bridge_testen': case 'bridge_entkoppeln': case 'eventstream_anlegen':   // v28: eigene Kopplung
            if ($a['typ'] === 'bridge_suchen') return ['ok' => true, 'bridges' => Licht_BridgeSuchen()];
            if ($a['typ'] === 'bridge_koppeln') return Licht_BridgeKoppeln((string)($a['host'] ?? '')) + ['status' => Licht_BridgeStatus()];
            if ($a['typ'] === 'bridge_testen') return Licht_BridgeTesten();
            if ($a['typ'] === 'eventstream_anlegen') return Licht_EventstreamAnlegen() + ['status' => Licht_BridgeStatus()];   // v42
            return Licht_BridgeEntkoppeln() + ['status' => Licht_BridgeStatus()];
        case 'meldungen_leeren':                                           // v27: Verlauf der Meldungen leeren
            Licht_MeldungenLeeren();
            return ['ok' => true];
        case 'taste_testen':                                               // v26: Aktion einer Taste auslösen, ohne zu drücken
            if (!LW_ausloeser() || !function_exists('Ausloeser_Testen')) return ['fehler' => ['Skript „Auslöser“ fehlt oder ist veraltet']];
            return Ausloeser_Testen((string)($a['geraet'] ?? ''), (int)($a['taste'] ?? 0), (string)($a['akt'] ?? ''), (array)($a['raeume'] ?? []), (array)($a['lampen'] ?? []), (string)($a['neu'] ?? 'aus'));
        case 'ausloeser_speichern':
            if (!LW_ausloeser()) return ['fehler' => ['Skript „Auslöser“ fehlt – bitte im Ordner „System“ anlegen']];
            return Ausloeser_Speichern((string)($a['geraet'] ?? ''), (array)($a['cfg'] ?? []));
        case 'bridge_loeschen':
            return Szene_BridgeLoeschen((array)($a['ids'] ?? []));
        case 'bridge_wiederherstellen':
            return Szene_BridgeWiederherstellen((string)($a['key'] ?? ''));
    }
    return ['fehler' => ['Unbekannte Aktion']];
}

// ================= v35: Raumkachel (Instanz „Lichtsteuerung Raum“) =================
// Zustand eines Raums für die Kachel – wie ein Raum in api/zustand (LW_zustand), dazu Effekte und Farb-Favoriten.
// $soll: Zielwerte gesendeter Befehle (Lampe => on/bri/color/ct), gezeigt solange die Lampe noch anders meldet (v36).
// Zusätzlich für die Instanz: an, bri, szene (aktive Szene).
function LW_raumKachel(int $raum, array $soll = []): array
{
    $alle = Szene_Raeume();
    if (!isset($alle[$raum])) return ['fehler' => 'Raum nicht gefunden'];
    $kat = Licht_Katalog(); $r = $alle[$raum];
    $problem = Szene_ProblemLampen(); $sp = LA_speicher(); $eff = [];
    $lampen = []; $an = 0; $briSumme = 0;
    foreach (LW_sortiert($r['lampen']) as $id) {
        $l = $kat[$id] ?? null; if (!$l) continue;
        $s = Licht_Get($id);
        $z = $soll[$id] ?? $soll[(string)$id] ?? null;
        if (is_array($z) && isset($z['on']) && ((bool)$z['on'] !== (bool)$s['on'] || ($z['on'] && isset($z['bri']) && abs((int)$z['bri'] - (int)($s['bri'] ?? 0)) > 3))) {
            $s = array_merge($s, array_intersect_key($z, ['on' => 1, 'bri' => 1, 'color' => 1, 'ct' => 1]));
            if (isset($z['color'])) $s['modus'] = 'farbe'; elseif (isset($z['ct'])) $s['modus'] = 'weiss';
        }
        $lampen[] = array_merge(['id' => $id, 'name' => $l['name'], 'sys' => $l['sys'], 'typ' => $l['typ'], 'caps' => $l['caps'],
                                 'problem' => isset($problem[$id]), 'briZuletzt' => $sp[(string)$id]['bri'] ?? null], $s);
        if (in_array('effekt', $l['caps'], true)) $eff[$id] = LW_effekte($id);
        if ($s['on']) { $an++; $briSumme += (int)($s['bri'] ?? 100); }
    }
    $z = Szene_Zustand($raum);
    return ['id' => $raum, 'name' => $r['name'], 'aktiv' => $z['aktiv'], 'aktivName' => $z['name'],
            'gesperrtBis' => $z['gesperrt_bis'], 'gesperrtBisText' => $z['gesperrt_bis'] ? date('H:i', $z['gesperrt_bis']) : null,
            'zurueck' => ($z['gesperrt_bis'] && LW_automatik() && function_exists('Automatik_RueckZiel')) ? Automatik_RueckZiel($raum) : null,
            'besuch' => function_exists('SZ_besuch') && SZ_besuch($raum), 'szenen' => Szene_Liste($raum), 'lampen' => $lampen,
            'effekte' => (object)$eff, 'favoriten' => (object)(function_exists('Szene_Favoriten') ? Szene_Favoriten() : []),
            'an' => $an > 0, 'bri' => $an ? (int)round($briSumme / $an) : 0, 'szene' => $z['aktiv']];
}
// Bedienung der Kachel: a = power | szene | bri | lampe | lbri | farbe | besuch | zurueck
// Ergebnis + 'soll' (Zielwerte je Lampe für die Anzeige, LW_vorhersage)
function LW_kachelAktion(int $raum, array $k): array
{
    $lampe = (int)($k['lampe'] ?? 0);
    if (isset($k['typ'])) {                                                // v38: Aktion im Format der Oberfläche – nur für diesen Raum
        $typ = (string)$k['typ'];
        if ($typ === 'laden') return ['ok' => true];
        if (!in_array($typ, ['raum_an', 'raum_aus', 'raum_szene', 'raum_hell', 'raum_farbe', 'besuch', 'entsperren', 'lampe'], true)) return ['fehler' => ['Unbekannte Bedienung']];
        $a = $k; $a['raum'] = $raum;
        if ($typ === 'lampe' && !in_array($lampe, SZ_lampenImRaum($raum), true)) return ['fehler' => ['Lampe gehört nicht zu diesem Raum']];
        if (in_array($typ, ['besuch', 'entsperren'], true)) return LW_ausfuehren($a);
        $k = ['a' => ''];                                                  // weiter unten wie gewohnt (Zielwerte, Meldung)
    }
    switch ((string)($k['a'] ?? '')) {
        case 'power':   $a = ['typ' => !empty($k['an']) ? 'raum_an' : 'raum_aus', 'raum' => $raum]; break;
        case 'szene':   $a = ['typ' => 'raum_szene', 'raum' => $raum, 'szene' => (string)($k['szene'] ?? '')]; break;
        case 'bri':     $a = ['typ' => 'raum_hell', 'raum' => $raum, 'bri' => (int)($k['bri'] ?? 50)]; break;
        case 'besuch':  return LW_ausfuehren(['typ' => 'besuch', 'raum' => $raum, 'an' => !empty($k['an'])]);
        case 'zurueck': return LW_ausfuehren(['typ' => 'entsperren', 'raum' => $raum]);
        case 'lampe':   $s = ['on' => !empty($k['an'])]; break;
        case 'lbri':    $s = ['on' => true, 'bri' => (int)($k['bri'] ?? 50)]; break;
        case 'farbe':   $s = ['on' => true, 'color' => (string)($k['farbe'] ?? '')]; break;
        default:        if (!isset($a)) return ['fehler' => ['Unbekannte Bedienung']];
    }
    if (!isset($a)) {
        if (!in_array($lampe, SZ_lampenImRaum($raum), true)) return ['fehler' => ['Lampe gehört nicht zu diesem Raum']];
        $a = ['typ' => 'lampe', 'lampe' => $lampe, 'soll' => $s];
    }
    $soll = [];
    try { $soll = LW_vorhersage($a); } catch (Throwable $e) { $soll = []; }
    $r = LW_ausfuehren($a);
    if (in_array($a['typ'], ['raum_an', 'raum_aus'], true)) {             // v36: Gruppenbefehl oder einzeln? (für die Fehlersuche sichtbar)
        $g = array_sum(array_map('intval', (array)($r['gruppen'] ?? [])));
        $n = (int)($r['einzeln'] ?? 0);
        LW_meldung('Bedienung', 'Raumkachel ' . (Szene_Raeume()[$raum]['name'] ?? $raum) . ': ' . ($a['typ'] === 'raum_an' ? 'an' : 'aus') . ' – '
            . ($g ? count((array)$r['gruppen']) . " Gruppenbefehl(e) für {$g} Lampen" : 'kein Gruppenbefehl') . ($n ? ", {$n} Lampen einzeln" : ''), 'info');
    }
    return $r + ['soll' => $soll];
}

// ================= v40: Inhalt der Variable „Licht“ (Kachel mit der Oberfläche) =================
// Die Oberfläche füllt die Kachel genau aus; gescrollt wird nur in der Oberfläche. Das kleine Skript liest die Farben des Designs
// (--accent-color …) in der Kachel und schickt sie an die Oberfläche (Darstellung „wie IP-Symcon“); antwortet auch auf {ls:'frage'}.
// Gleich wie früher im Skript „Oberfläche einrichten“ (LE_farbSkript) und in test/ui/wrap.html.
function LW_kachelInhalt(string $token): string
{
    return '<style>html,body{margin:0;padding:0;height:100%;overflow:hidden;background:transparent}</style>'
        . '<iframe src="/hook/lichtsteuerung/?t=' . rawurlencode($token) . '" style="width:100%;height:100vh;border:0;display:block;background:transparent"></iframe>'
        . '<script>(function(){var f=document.querySelector("iframe");'
        . 'function farbe(n){var w=window,v="";for(var i=0;i<5&&!v;i++){try{v=(w.getComputedStyle(w.document.documentElement).getPropertyValue(n)||"").trim()'
        . '||(w.document.body?(w.getComputedStyle(w.document.body).getPropertyValue(n)||"").trim():"");}catch(e){break;}if(w===w.parent)break;w=w.parent;}return v;}'
        . 'function senden(){try{f.contentWindow.postMessage({ls:"design",accent:farbe("--accent-color"),card:farbe("--card-color"),text:farbe("--content-color")},"*");}catch(e){}}'
        . 'f.addEventListener("load",senden);window.addEventListener("message",function(e){if(e.source===f.contentWindow&&e.data&&e.data.ls==="frage")senden();});})();</script>';
}

// ================= Anfrage über den WebHook (v34: als Funktion – Skript und Modul) =================
// $uri = angefragte Adresse, $get = Parameter, $eingabe = Rumpf (POST), $hintergrund(array $aktion) startet eine Aktion im
// Hintergrund, $oberflaeche() liefert das HTML der Oberfläche (oder null).
function LW_anfrage(string $uri, array $get, string $eingabe, callable $hintergrund, callable $oberflaeche): void
{
    $token = LA_text('LS_Token', 'Token (intern)');                     // v40: Ablage
    $t = (string)($get['t'] ?? '');
    if ($token === '' || !hash_equals($token, $t)) {
        header('HTTP/1.1 403 Forbidden');
        echo 'Zugriff verweigert';
        return;
    }

    // PHP-Warnungen nicht in die Antwort schreiben (sie würden die Daten für die Oberfläche unlesbar machen), sondern ins Meldungsfenster
    set_error_handler(function ($nr, $text, $datei, $zeile) {
        if (!(error_reporting() & $nr)) return true;
        $sid = (int)basename($datei);
        LW_meldung('Skript', ($sid > 0 && IPS_ObjectExists($sid) ? IPS_GetName($sid) : basename($datei)) . " Zeile {$zeile}: {$text}", 'fehler');
        return true;
    });
    try {
        $pfad = (string)parse_url($uri, PHP_URL_PATH);
        $rest = trim((string)substr($pfad, strlen(LW_HOOK)), '/');

        if ($rest === 'api/zustand') {
            LW_json(LW_zustand(!empty($get['voll'])));
            return;
        }

        if ($rest === 'api/verwaltung') {
            LW_json(LW_verwaltung());
            return;
        }

        if ($rest === 'api/geraete') {                                         // Schalter & Sensoren – Live-Anzeige beim Belegen
            LW_json(['ok' => true, 'geraete' => LW_geraete(), 'ausloeser' => LW_ausloeser(),
                     'ausloeserLog' => (LW_ausloeser() && function_exists('Ausloeser_Protokoll')) ? Ausloeser_Protokoll() : []]);
            return;
        }

        if ($rest === 'api/taster') {                                          // v23: Taster-Erkennung (externe Taster)
            LW_json((LW_ausloeser() && function_exists('Ausloeser_TasterSuche')) ? Ausloeser_TasterSuche() : ['fehler' => ['Skript „Auslöser“ fehlt oder ist veraltet – bitte die aktuelle Version einspielen']]);
            return;
        }

        if ($rest === 'api/variablen') {                                       // v26: Auswahl der Anwesenheits-Variable
            LW_json(LW_variablen());
            return;
        }

        if ($rest === 'api/regeln') {                                          // iConnectHue-Regeln je Gerät – erst beim Aufklappen
            LW_json(LW_ausloeser() ? Ausloeser_IconnectRegeln() : ['ok' => true, 'regeln' => (object)[]]);
            return;
        }

        if ($rest === 'api/bridge') {                                          // Szenen in der Bridge – nur beim Aufklappen der Karte
            LW_json(function_exists('Szene_BridgeUebersicht') ? Szene_BridgeUebersicht() : ['fehler' => ['Das Skript „Szenen“ ist veraltet – bitte die aktuelle Version einspielen']]);
            return;
        }

        if ($rest === 'api/hueraeume') {                                       // v33: Vorschau „Hue-App angleichen“ – nur beim Öffnen der Karte „Räume“
            LW_json(function_exists('Szene_HueRaeumeVorschau') ? Szene_HueRaeumeVorschau(isset($get['zonen']) ? $get['zonen'] === '1' : null)
                                                              : ['fehler' => ['Das Skript „Szenen“ ist veraltet – bitte die aktuelle Version einspielen']]);
            return;
        }

        if ($rest === 'api/erkennung') {
            if (!LW_erkennung()) { LW_json(['fehler' => ['Skript „Erkennung“ fehlt oder ist unvollständig – bitte den Inhalt neu einfügen']]); return; }
            LW_json(['ok' => true, 'lampen' => Erkennung_Suchen(), 'ignoriert' => function_exists('Erkennung_Ignoriert') ? Erkennung_Ignoriert() : []]);
            return;
        }

        if ($rest === 'api/szene') {
            LW_json(isset($get['raum']) ? Szene_Details((int)$get['raum'], (string)($get['id'] ?? '')) : Szene_SzeneDetails((string)($get['id'] ?? '')));
            return;
        }

        if ($rest === 'api/aktion') {
            $a = json_decode($eingabe, true);
            if (!is_array($a) || empty($a['typ'])) { LW_json(['fehler' => ['Ungültige Anfrage']]); return; }
            $sofort = ['hue_raeume_angleichen', 'bereich_aendern', 'raum_anlegen', 'raum_umbenennen', 'raum_bereich', 'raum_loeschen', 'lampe_verschieben', 'einrichten', 'hue_umstellen', 'hue_direkt', 'bridge_suchen', 'bridge_koppeln', 'bridge_testen', 'bridge_entkoppeln', 'eventstream_anlegen', 'meldungen_leeren', 'speichern', 'loeschen', 'entsperren', 'besuch', 'favoriten', 'erkennung_wieder', 'taster_uebernehmen', 'taster_ignorieren', 'taster_wieder', 'taster_entfernen', 'raumszene_speichern', 'vorlage_speichern', 'vorlage_loeschen',
                       'vorlagen_reihenfolge', 'anpassung_speichern', 'anpassung_loeschen', 'umbenennen', 'reihenfolge',
                       'gruppe_setzen', 'einstellung', 'erkennung_uebernehmen', 'erkennung_ignorieren', 'auff', 'auto_einstellung', 'rueckkehr_speichern', 'hue_lesen', 'hue_typ', 'hausszene_speichern', 'hausszene_loeschen', 'hausszene_raum', 'szene_speichern', 'szene_loeschen', 'uebergang', 'bridge_loeschen', 'bridge_wiederherstellen', 'ausloeser_speichern'];
            if (in_array($a['typ'], $sofort, true)) {
                LW_json(LW_ausfuehren($a));                                            // schnell: direkt mit Ergebnis
            } else {
                $soll = [];
                try { $soll = LW_vorhersage($a); } catch (Throwable $e) { $soll = []; }
                $hintergrund($a);                                                    // im Hintergrund, Antwort sofort
                LW_json(['ok' => true, 'soll' => (object)$soll]);                    // erwarteter Zustand für die Anzeige
            }
            return;
        }
    } catch (Throwable $e) {
        $sid = (int)basename($e->getFile());
        $wo  = ($sid > 0 && IPS_ObjectExists($sid) ? '„' . IPS_GetName($sid) . '“' : basename($e->getFile())) . ' Zeile ' . $e->getLine();
        LW_meldung('Skript', "Fehler in {$wo}: " . $e->getMessage(), 'fehler');
        LW_json(['fehler' => ["Fehler in {$wo}: " . $e->getMessage()]]);
        return;
    }

    // Alles andere: die Oberfläche selbst
    $html = $oberflaeche();
    if ($html === null) { echo 'Skript „Oberfläche“ nicht gefunden'; return; }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo str_replace('%%TOKEN%%', $token, (string)$html);
}

// Aktion aus dem Hintergrund-Lauf ausführen (Skript: LS_AKTION, Modul: einmaliger Lauf der Kern-Instanz)
function LW_hintergrund(array $a): void
{
    $erg = LW_ausfuehren($a);
    foreach ($erg['fehler'] ?? [] as $f) LW_meldung('Bedienung', $f, 'hinweis');
    SZ_fehlerMerken($erg['fehler'] ?? []);
}
