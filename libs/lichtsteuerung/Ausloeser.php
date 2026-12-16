<?php
// Lichtsteuerung – Auslöser v21 (Bibliothek des Moduls IPSLight)
// v21 (Build 47): Meldungen sagen „Tageszeit“ statt „Phase“, „feste Helligkeit“ statt „eigenes Licht“ (Begriffe wie in der Oberfläche).
// v20: Bewegungsmelder aus IP-Symcon (z. B. Shelly): Variable „Bewegung“ (Ja/Nein oder Zahl, ≠ 0 = Bewegung) und optional eine Helligkeits-
//      Variable werden gewählt (Ausloeser_MelderHinzufuegen) und in LS_Taster.uebernommen als 'mv:<Variable>' (art 'melder') gemerkt.
//      Gleiche Belegung und gleicher Ablauf wie Hue-Melder; AL_melder bekommt Name + Helligkeits-Variable statt der Instanz (AL_melderQuelle).
// v19: Hue-Taste, die nur „kurz“ belegt hat (kein „lang“/„gehalten“), schaltet schon bei „gedrückt“ – das „kurz“ danach wird übersprungen.
//      Die Bridge liefert „kurz“ oft erst ~1 s nach „gedrückt“ (gebündelt). Wert der Variable kommt aus der Nachricht (AL_ausloesen $wert).
// v18: Melder schaltet ohne Übergang aus (Tint-Lampe blieb nach weichem Aus auf „an, 0 %“ stehen → Wache schaltete alle 2 Min.);
//      für Melder/Wache zählt „an mit höchstens 1 %“ als aus (AL_melderAn) – Hue meldet die unterste Stufe und „an, 0 %“ beide als 1 %.
// v17: Melder-Einstellung „Nur der Melder schaltet“ (melder.immer): bei Bewegung immer einschalten (auch wenn eine Lampe schon als an
//      gilt, keine Pause nach Handbedienung), nach der Zeit immer aus; geht eine Lampe ohne Bewegung an, ist sie nach der Zeit wieder aus
//      (AL_wache im Minuten-Takt der Kern-Instanz). Phasen der Automatik inkl. eigener Phasen (Automatik v1.17); leere Zeile einer
//      eigenen Phase = wie ihre Grundphase, 'nichts' = nichts.
// v16: nur noch Modul – Skript-Betrieb (eigene Ereignisse LS_AL_<Variable>, Skript-Timer, Aufruf von Hand) entfernt. Die Kern-Instanz beobachtet
//      die Tasten/Melder (Nachricht „aktualisiert“) und hält den Melder-Timer (LA_dienst).
// Führt die Belegungen aus Verwaltung › „Schalter & Sensoren“ aus:
//   - Tasten (Hue-Schalter, Variablen „TasteN“ unter „Schalter & Sensoren“): je Taste × kurz/lang/gehalten eine Aktion
//   - Bewegungsmelder (Variable „Bewegung“): Licht je Tagesphase, Helligkeitsschwelle, Ausschalten nach frei wählbarer Zeit
// Nur für Geräte mit „Von der Lichtsteuerung steuern“ = An.
// Tasten zählen als Handbedienung (Automatik pausiert), der Melder als Automatik (respektiert diese Pause).
// v13: Protokoll über LA_meldung (Adapter v16) – Verwaltung › Meldungen (Herkunft „Schalter“/„Melder“); Ausloeser_Protokoll liest dort.
// v2: Von Hand ausgeführt zeigt es zusätzlich, wie die iConnectHue-/Bridge-Regeln den Geräten zugeordnet werden (Diagnose).
// v3: Unterscheidet aktive und abgeschaltete Regeln – die Warnung „steuert noch“ zählt nur aktive.
// v4: Zählt für die Warnung nur Regeln, die auf Bewegung bzw. Tasten reagieren (nicht nur auf Helligkeit/Temperatur).
// v6: Externe Taster (Homematic, Shelly BLU Button, Shelly-Eingang): finden, übernehmen (LS_Taster), ignorieren, auslösen.
//     Die Lichtsteuerung hört direkt auf deren Variablen (eigene Ereignisse LS_AL_<Variable>); fremde Ereignisse bleiben unberührt.
// v7: Tasten mit AKTIVEM fremdem Ereignis in IP-Symcon sind gesperrt: werden beim Speichern nicht belegt und lösen nichts aus.
//     Ereignis in IP-Symcon löschen oder deaktivieren → Taste frei.
// v8: Aktion „Szenen im Wechsel“ (wechsel:A,B[,C,D]): 1. Druck A, 2. Druck B, … danach wieder A.
//     Neu bei A beginnen: Raum aus oder Pause länger als „neu beginnen“ (10/30/60 s).
// v9: Jede Taste hat eigene Räume/Lampen (tasten[n].raeume/.lampen; Belegung 'v' => 2). „an“ = 100 % Warmweiß ohne Szene
//     (Szene_RaumAn). Im Nacheinander steht „phase“ für die Szene der aktuellen Phase – ohne eingetragene Szene wird dieser
//     Druck übersprungen. Keine Ersatz-Szene „Gemütlich“ mehr. Alte Belegungen (ohne 'v') schalten „an“ wie bisher.
// v10: Die Nachprüfung nach dem Schalten (reagiert? Befehl übernommen?) läuft in einem eigenen Lauf dieses Skripts
//      (LS_NACHPRUEFEN) – der nächste Tastendruck muss nicht mehr darauf warten. Braucht Szenen ab v25.
// v11: Schneller: Die Liste der fremden Ereignisse (Tasten-Sperre) wird gemerkt und beim Tastendruck höchstens alle 5 Min. neu
//      gelesen (beim Speichern und in der Taster-Liste immer frisch). Zeitmessung je Druck im Protokoll (Einlesen · Prüfen · Schalten).
// v12: Öffentliche Funktionen für die Oberfläche (spätere Modul-Methoden): Ausloeser_Zustand, Ausloeser_Protokoll,
//      Ausloeser_Testen (Aktion einer Taste auslösen, ohne zu drücken). Homematic-Taster: Batterie schwach (LOW_BAT) und
//      Verbindung (UNREACH) aus dem Wartungskanal :0 des Geräts.

$GLOBALS['AL_T0'] = $GLOBALS['AL_T0'] ?? microtime(true);                // v11: Zeitmessung – Start des Laufs
// v15: aufgeräumt (ungenutzte Hilfsfunktion entfernt).
// v14: Läuft auch im Modul IPSLight (Adapter v25): statt eigener Ereignisse beobachtet die Kern-Instanz die Variablen (Nachricht
//      „aktualisiert“), der Melder-Timer ist ein Timer der Instanz (LA_dienst). Im Skript ändert sich nichts.

$GLOBALS['AL_T1'] = microtime(true);                                    // Skripte eingelesen
const AL_SCHRITT = 15;                                                 // heller/dunkler: Prozentpunkte je Druck
const AL_PHASEN = ['morgen', 'tag', 'abend', 'nacht'];

function AL_cfg(?array $neu = null): array { return LA_json('LS_Ausloeser', 'Auslöser (intern)', $neu); }
function AL_status(?array $neu = null): array
{
    $s = LA_json('LS_AusloeserStatus', 'Auslöser-Status (intern)', $neu);
    foreach (['log', 'tasten', 'melder', 'halten'] as $k) if (!isset($s[$k]) || !is_array($s[$k])) $s[$k] = [];
    return $s;
}
// v13: Protokoll in die gemeinsame Meldungsliste (Adapter v16); quelle = Schalter | Melder
function AL_log(string $text, string $quelle = 'Schalter', string $art = 'info'): void
{
    if (function_exists('LA_meldung')) { LA_meldung($quelle, $text, $art); return; }
    $s = AL_status();                                                     // alter Adapter: wie bis v12
    array_unshift($s['log'], date('d.m. H:i:s') . ' – ' . $text);
    $s['log'] = array_slice($s['log'], 0, 30);
    AL_status($s);
}

// ================= Belegung lesen / speichern =================
// Gültige Aktion oder '' (an, aus, um, heller, dunkler, allesaus, sz:…, haus:…, wechsel:A,B[,C,D])
function AL_aktGueltig(string $x): string
{
    return preg_match('/^(|an|aus|um|heller|dunkler|allesaus|sz:[\w\-]+|haus:[\w\-]+|wechsel:[\w\-]+(,[\w\-]+){0,3})$/', $x) ? $x : '';
}
function Ausloeser_Daten(): array { return (array)(AL_cfg()['geraete'] ?? []); }
// Belegung eines Geräts prüfen und speichern, danach Ereignisse neu einrichten
function Ausloeser_Speichern(string $key, array $c): array
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    if (!isset($map['geraete'][$key]) && !isset(AL_taster()['uebernommen'][$key])) return ['fehler' => ['Gerät unbekannt – bitte „Eventstream einrichten“ ausführen bzw. den Taster neu übernehmen']];
    $raeume = array_keys(Szene_Raeume()); $kat = Licht_Katalog();
    $akt = fn($x) => AL_aktGueltig((string)$x);
    $neu = ['v' => 2, 'steuern' => !empty($c['steuern']),
            'raeume' => array_values(array_filter(array_map('intval', (array)($c['raeume'] ?? [])), fn($r) => in_array($r, $raeume, true))),
            'lampen' => array_values(array_filter(array_map('intval', (array)($c['lampen'] ?? [])), fn($l) => isset($kat[$l]))),
            'tasten' => [], 'melder' => []];
    foreach ((array)($c['tasten'] ?? []) as $n => $t) {
        if ((int)$n < 1 || (int)$n > 12) continue;
        $t = (array)$t;
        $neu['tasten'][(int)$n] = ['kurz' => $akt($t['kurz'] ?? ''), 'lang' => $akt($t['lang'] ?? ''), 'gehalten' => $akt($t['gehalten'] ?? ''),
                                   'doppelt' => $akt($t['doppelt'] ?? ''), 'dreifach' => $akt($t['dreifach'] ?? ''), 'betaetigt' => $akt($t['betaetigt'] ?? ''),
                                   'ziel' => preg_match('/^(|[rbl]:\d+)$/', (string)($t['ziel'] ?? '')) ? (string)($t['ziel'] ?? '') : '',
                                   'raeume' => array_values(array_filter(array_map('intval', (array)($t['raeume'] ?? [])), fn($r) => in_array($r, $raeume, true))),
                                   'lampen' => array_values(array_filter(array_map('intval', (array)($t['lampen'] ?? [])), fn($l) => isset($kat[$l]))),
                                   'neu' => in_array((string)($t['neu'] ?? 'aus'), ['aus', '10', '30', '60', 'nie'], true) ? (string)($t['neu'] ?? 'aus') : 'aus'];
    }
    $m = (array)($c['melder'] ?? []);
    $neu['melder'] = ['dunkel' => is_numeric($m['dunkel'] ?? '') ? (string)(int)$m['dunkel'] : '',
                      'ausZahl' => max(1, min(999, (int)($m['ausZahl'] ?? 5))),
                      'ausEinheit' => in_array($m['ausEinheit'] ?? 'min', ['s', 'min', 'nie'], true) ? ($m['ausEinheit'] ?? 'min') : 'min', 'phasen' => []];
    $neu['melder']['immer'] = !empty($m['immer']);                         // v17
    foreach (AL_phasenListe() as $ph) {
        $p = (array)(((array)($m['phasen'] ?? []))[$ph] ?? []);
        $licht = (string)($p['licht'] ?? '');
        if (!preg_match('/^(|nichts|an|eigen|sz:[\w\-]+|haus:[\w\-]+)$/', $licht)) $licht = '';
        $neu['melder']['phasen'][$ph] = ['licht' => $licht, 'bri' => max(1, min(100, (int)($p['bri'] ?? 100))),
                                         'farbe' => preg_match('/^(\d{4}|#[0-9A-Fa-f]{6})$/', (string)($p['farbe'] ?? '')) ? strtoupper((string)$p['farbe']) : '2700'];
    }
    $tl = AL_taster()['uebernommen'][$key] ?? null;                         // v7: in IP-Symcon belegte Tasten bleiben leer
    $gesperrt = [];
    if ($tl) {
        $ev = AL_fremdeEreignisse();
        foreach ((array)$tl['tasten'] as $nr => $t) if (AL_tasteGesperrt((array)$t, $ev) && isset($neu['tasten'][(int)$nr])) { unset($neu['tasten'][(int)$nr]); $gesperrt[] = (int)$nr; }
    }
    $alle = AL_cfg(); $alle['geraete'][$key] = $neu; AL_cfg($alle);
    $e = AL_einrichten();
    return ['ok' => true, 'ereignisse' => $e['aktiv'], 'gesperrt' => $gesperrt];
}

// Wie viele iConnectHue-/v1-Regeln hängen an jedem Schalter/Melder? (für die Warnung „steuert noch …“)
// Zuordnung: die v1-Sensornummern stehen in id_v1 des Geräts und seiner Dienste (button, motion, …).
function AL_regelZuordnung(): ?array
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $geraete = array_flip(array_map('strval', array_keys((array)($map['geraete'] ?? []))));
    $nr = [];
    foreach (['device', 'button', 'motion', 'light_level', 'temperature', 'relative_rotary'] as $typ) {
        foreach ((array)(LA_hueAbruf($typ) ?? []) as $x) {
            $dev = $typ === 'device' ? (string)($x['id'] ?? '') : (string)($x['owner']['rid'] ?? '');
            if (isset($geraete[$dev]) && preg_match('#^/sensors/(\d+)$#', (string)($x['id_v1'] ?? ''), $m)) $nr[$m[1]] = $dev;
        }
    }
    $regeln = LA_hueV1('rules');
    if ($regeln === null) return null;
    $sens = LA_hueV1('sensors') ?? [];
    // Art eines v1-Sensors: auslösend (Taste/Bewegung) oder nur Messwert (Helligkeit/Temperatur)
    $ausloesend = fn($n) => (bool)preg_match('/Switch|Button|Rotary|Presence/i', (string)($sens[$n]['type'] ?? ''));
    $zahl = []; $nurWert = []; $aus = []; $zugeordnet = 0; $fremd = [];
    foreach ($regeln as $r) {
        $aktiv = ($r['status'] ?? 'enabled') === 'enabled';
        $treffer = []; $ohne = [];
        foreach ((array)($r['conditions'] ?? []) as $c) {
            if (!preg_match('#^/sensors/(\d+)/#', (string)($c['address'] ?? ''), $m)) continue;
            if (isset($nr[$m[1]])) $treffer[$nr[$m[1]]] = ($treffer[$nr[$m[1]]] ?? false) || $ausloesend($m[1]);
            elseif ($ausloesend($m[1])) $ohne[(string)$sens[$m[1]]['type']] = true;
        }
        foreach ($treffer as $dev => $los) {
            if (!$aktiv) $aus[$dev] = ($aus[$dev] ?? 0) + 1;
            elseif ($los) $zahl[$dev] = ($zahl[$dev] ?? 0) + 1;
            else $nurWert[$dev] = ($nurWert[$dev] ?? 0) + 1;
        }
        if ($treffer) $zugeordnet++;
        if ($aktiv) foreach (array_keys($ohne) as $t) $fremd[$t] = ($fremd[$t] ?? 0) + 1;
    }
    $nrJe = [];
    foreach ($nr as $n => $dev) $nrJe[$dev] = ($nrJe[$dev] ?? 0) + 1;
    return ['zahl' => $zahl, 'nurWert' => $nurWert, 'aus' => $aus, 'nr' => $nrJe, 'regeln' => count($regeln), 'zugeordnet' => $zugeordnet, 'fremd' => $fremd,
            'abgeschaltet' => count(array_filter($regeln, fn($r) => ($r['status'] ?? 'enabled') !== 'enabled'))];
}
function Ausloeser_IconnectRegeln(): array
{
    $z = AL_regelZuordnung();
    if ($z === null) return ['ok' => true, 'regeln' => (object)[], 'hinweis' => 'Regeln der Bridge nicht lesbar'];
    return ['ok' => true, 'regeln' => (object)$z['zahl']];
}

// ================= Beobachten =================
// Für jedes gesteuerte Gerät: Tasten „bei Aktualisierung“ (jeder Druck zählt), Bewegung „bei Änderung“ – die Kern-Instanz meldet sich an
function AL_einrichten(): array
{
    return LA_dienst('ausloeserEinrichten', AL_soll()) ?? ['aktiv' => 0, 'entfernt' => 0];
}
// v14: Welche Variablen beobachtet werden: Variable => 0 (bei Aktualisierung, jeder Druck) | 1 (bei Änderung, Bewegung)
function AL_soll(): array
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)'); $cfg = Ausloeser_Daten();
    $soll = [];                                                            // Variable => Auslöser-Typ (0 = Aktualisierung, 1 = Änderung)
    foreach ($cfg as $key => $c) {
        if (empty($c['steuern'])) continue;
        $inst = (int)($map['geraete'][$key]['i'] ?? 0);
        if ($inst <= 0 || !IPS_ObjectExists($inst)) continue;
        foreach (IPS_GetChildrenIDs($inst) as $v) {
            $id = (string)IPS_GetObject($v)['ObjectIdent'];
            if (preg_match('/^Taste\d+$/', $id)) $soll[$v] = 0;
            elseif ($id === 'Bewegung') $soll[$v] = 1;
        }
    }
    $tl = AL_taster()['uebernommen'];                                      // v6: externe Taster
    foreach ($cfg as $key => $c) {
        if (empty($c['steuern']) || !isset($tl[$key])) continue;
        foreach ((array)$tl[$key]['tasten'] as $t) foreach ((array)$t['sig'] as $v) if (IPS_VariableExists((int)$v)) $soll[(int)$v] = (int)($t['typ'] ?? 0);
        if (($tl[$key]['art'] ?? '') === 'melder' && IPS_VariableExists((int)$tl[$key]['bewegung'])) $soll[(int)$tl[$key]['bewegung']] = 1;   // v20
    }
    return $soll;
}

// ================= Ziele =================
// [Räume, Lampen] einer Belegung; $ziel: '' = Standard des Geräts, 'r:<id>' Raum, 'b:<id>' Bereich, 'l:<id>' Lampe
function AL_ziel(array $c, string $ziel, ?array $t = null): array
{
    if (!empty($c['v']) && $t !== null) return [array_map('intval', (array)($t['raeume'] ?? [])), array_map('intval', (array)($t['lampen'] ?? []))];   // v9: je Taste
    if ($ziel === '') return [array_map('intval', $c['raeume'] ?? []), array_map('intval', $c['lampen'] ?? [])];
    $n = (int)substr($ziel, 2);
    if ($ziel[0] === 'r') return [[$n], []];
    if ($ziel[0] === 'l') return [[], [$n]];
    return [array_values(array_keys(array_filter(Szene_Raeume(), fn($r) => (int)$r['bereich'] === $n))), []];
}
function AL_alleLampen(array $raeume, array $lampen): array
{
    $l = $lampen;
    foreach ($raeume as $r) $l = array_merge($l, SZ_lampenImRaum($r));
    return array_values(array_unique($l));
}
function AL_istAn(array $raeume, array $lampen): bool
{
    foreach (AL_alleLampen($raeume, $lampen) as $l) if (Licht_Get($l)['on'] ?? false) return true;
    return false;
}
// v18: für Melder und Wache – „an“ mit höchstens 1 % zählt als aus (Hue-Lampen bleiben nach weichem Aus teils auf „an, 0 %“ stehen)
function AL_melderAn(array $raeume, array $lampen): bool
{
    foreach (AL_alleLampen($raeume, $lampen) as $l) { $g = Licht_Get($l); if (($g['on'] ?? false) && (!isset($g['bri']) || $g['bri'] === null || (float)$g['bri'] > 1)) return true; }
    return false;
}
function AL_raumVonLampe(int $l): int { return (int)(Licht_Katalog()[$l]['raum'] ?? 0); }
function AL_manuell(array $raeume, array $lampen): void                 // Handbedienung: Automatik pausiert
{
    foreach (array_unique(array_merge($raeume, array_map('AL_raumVonLampe', $lampen))) as $r)
        if ($r > 0) SZ_setzeZustand($r, 'manuell', time() + SZ_sperreSek($r));
}
// Szene der aktuellen Phase für einen Raum (aus der Automatik); '' = für diese Phase keine Szene eingetragen (v9: kein Ersatz)
function AL_phasenSzene(int $raum): string
{
    if (function_exists('Automatik_Phase') && function_exists('AU_szene')) {
        $id = AU_szene(AU_daten(), Automatik_Phase()['phase']);
        if ($id !== '' && ($t = SZ_vorlage($id)) && SZ_gilt($t, $raum)) return $id;
    }
    return '';
}
function AL_phase(): string { return function_exists('Automatik_Phase') ? Automatik_Phase()['phase'] : 'tag'; }
// v17: alle Phasen der Automatik (mit eigenen Phasen)
function AL_phasenListe(): array { return function_exists('AU_phasen') ? array_map('strval', array_keys(AU_phasen())) : AL_PHASEN; }
function AL_phasenName(string $ph): string { return function_exists('AU_name') ? AU_name($ph) : $ph; }
// Einstellung des Melders für eine Phase; eine eigene Phase ohne Eintrag nimmt die ihrer Grundphase
function AL_melderPhase(array $m, string $ph): array
{
    $phs = (array)($m['phasen'] ?? []); $p = (array)($phs[$ph] ?? []);
    if ((string)($p['licht'] ?? '') === '' && function_exists('AU_rolle') && ($r = AU_rolle($ph)) !== $ph) $p = (array)($phs[$r] ?? []);
    return $p;
}

// ================= Aktionen =================
// v9: „an“ ohne Szene – Räume über Szene_RaumAn, einzelne Lampen 100 % Warmweiß
function AL_anEinfach(array $raeume, array $lampen): string
{
    foreach ($raeume as $r) Szene_RaumAn($r);
    $einzeln = array_diff($lampen, AL_alleLampen($raeume, []));
    if ($einzeln) { SZ_ausfuehren(SZ_anEintraege($einzeln)); AL_manuell([], $einzeln); }
    return 'an';
}
// Alte Belegungen (vor v9): Szene der aktuellen Phase, ohne eingetragene Szene „an“ (früher „Gemütlich“)
function AL_phaseOderAn(int $r): void
{
    $sz = AL_phasenSzene($r);
    if ($sz !== '') Szene_Anwenden($r, $sz, 'manuell'); else Szene_RaumAn($r);
}
// Alte Belegung (vor v9): „An / nächste Szene“
function AL_an(array $raeume, array $lampen, string $key, string $neu, bool $durchschalten): string
{
    $s = AL_status(); $st = $s['tasten'][$key] ?? ['t' => 0, 'sz' => ''];
    $abgelaufen = is_numeric($neu) && time() - (int)$st['t'] > (int)$neu;
    $neuBeginnen = !$durchschalten || $neu === 'nie' || $abgelaufen || !AL_istAn($raeume, $lampen);
    if ($neuBeginnen || !$raeume) {
        foreach ($raeume as $r) AL_phaseOderAn($r);
        foreach ($lampen as $l) Licht_Set($l, ['on' => true]);
        $sz = $raeume ? AL_phasenSzene($raeume[0]) : '';
        $text = 'an (Szene der Automatik)';
    } else {
        $liste = [];
        foreach ($raeume as $r) foreach (Szene_Liste($r) as $x) if (!in_array($x['id'], $liste, true)) $liste[] = $x['id'];
        $i = array_search($st['sz'] !== '' ? $st['sz'] : (Szene_Zustand($raeume[0])['aktiv'] ?? ''), $liste, true);
        $sz = $liste ? $liste[($i === false ? 0 : $i + 1) % count($liste)] : '';
        foreach ($raeume as $r) if ($sz !== '') Szene_Anwenden($r, $sz, 'manuell');
        $text = 'nächste Szene „' . (SZ_vorlage($sz)['name'] ?? $sz) . '“';
    }
    $s = AL_status(); $s['tasten'][$key] = ['t' => time(), 'sz' => $sz]; AL_status($s);
    if ($lampen) AL_manuell([], $lampen);
    return $text;
}
// v8: Szenen im Wechsel – nach der Szene, die gerade im (ersten) Raum läuft, kommt die nächste der Liste
// v9: „phase“ = Szene der aktuellen Phase (ohne eingetragene Szene wird dieser Druck übersprungen).
//     Weiter geht es nur, wenn im Raum noch die zuletzt geschaltete Szene läuft – sonst wieder beim 1. Druck.
function AL_wechsel(array $raeume, string $key, string $neu, array $ids): string
{
    $ids = array_values(array_filter($ids, fn($x) => $x !== ''));
    if (!$ids || !$raeume) return '';
    $liste = [];                                                           // [Position => Szene], ohne leere Phasen-Szene
    foreach ($ids as $p => $x) { $sz = $x === 'phase' ? AL_phasenSzene($raeume[0]) : $x; if ($sz !== '') $liste[$p] = $sz; }
    if (!$liste) return 'nacheinander: keine Szene für die aktuelle Tageszeit';
    $k = $key . '|w'; $s = AL_status(); $st = $s['tasten'][$k] ?? [];
    $abgelaufen = is_numeric($neu) && time() - (int)($st['t'] ?? 0) > (int)$neu;
    $weiter = !$abgelaufen && isset($st['p']) && AL_istAn($raeume, []) && (string)(Szene_Zustand($raeume[0])['aktiv'] ?? '') === (string)($st['sz'] ?? '');
    $pos = array_keys($liste); $p = $pos[0];
    if ($weiter) { $i = array_search((int)$st['p'], $pos, true); $p = $pos[$i === false ? 0 : ($i + 1) % count($pos)]; }
    $sz = $liste[$p];
    foreach ($raeume as $r) Szene_Anwenden($r, $sz, 'manuell');
    $s = AL_status(); $s['tasten'][$k] = ['t' => time(), 'sz' => $sz, 'p' => $p]; AL_status($s);
    return ($p + 1) . '. Druck: Szene „' . (SZ_vorlage($sz)['name'] ?? $sz) . '“';
}
function AL_aus(array $raeume, array $lampen): void
{
    foreach ($raeume as $r) Szene_Anwenden($r, 'aus', 'manuell');
    foreach ($lampen as $l) Licht_Set($l, ['on' => false]);
    if ($lampen) AL_manuell([], $lampen);
}
function AL_dimmen(array $raeume, array $lampen, int $richtung): bool
{
    $kat = Licht_Katalog(); $n = 0;
    foreach (AL_alleLampen($raeume, $lampen) as $l) {
        $ist = Licht_Get($l);
        if (!($ist['on'] ?? false) || !in_array('dimmen', $kat[$l]['caps'] ?? [], true)) continue;
        Licht_Set($l, ['on' => true, 'bri' => max(1, min(100, (int)($ist['bri'] ?? 50) + $richtung * AL_SCHRITT))]);
        $n++;
    }
    if ($n) AL_manuell($raeume, $lampen);
    return $n > 0;
}
// Eine Aktion ausführen. $key = Gerät|Taste (für „nächste Szene“), $neu = „neu beginnen“
function AL_aktion(string $akt, array $raeume, array $lampen, string $key = '', string $neu = 'aus', bool $alt = false): string
{
    $anmachen = fn() => $alt ? AL_an($raeume, $lampen, $key, 'nie', false) : AL_anEinfach($raeume, $lampen);
    switch (true) {
        case $akt === 'an':       return $alt ? AL_an($raeume, $lampen, $key, $neu, true) : AL_anEinfach($raeume, $lampen);
        case $akt === 'aus':      AL_aus($raeume, $lampen); return 'aus';
        case $akt === 'um':       if (AL_istAn($raeume, $lampen)) { AL_aus($raeume, $lampen); return 'umgeschaltet: aus'; }
                                  return 'umgeschaltet: ' . $anmachen();
        case $akt === 'heller':   if (AL_dimmen($raeume, $lampen, +1)) return 'heller';
                                  return 'heller: ' . $anmachen();
        case $akt === 'dunkler':  AL_dimmen($raeume, $lampen, -1); return 'dunkler';
        case $akt === 'allesaus': Szene_AllesAus(); return 'Alles aus';
        case str_starts_with($akt, 'sz:'):
            foreach ($raeume as $r) Szene_Anwenden($r, substr($akt, 3), 'manuell');
            return 'Szene „' . (SZ_vorlage(substr($akt, 3))['name'] ?? substr($akt, 3)) . '“';
        case str_starts_with($akt, 'wechsel:'):
            return AL_wechsel($raeume, $key, $neu, explode(',', substr($akt, 8)));
        case str_starts_with($akt, 'haus:'):
            Szene_Haus(substr($akt, 5)); return 'Hausszene „' . (SZ_vorlage(substr($akt, 5))['name'] ?? substr($akt, 5)) . '“';
    }
    return '';
}

// ================= Melder =================
// v20: $name = Name des Melders, $hv = Helligkeits-Variable (0 = keine)
function AL_melder(string $key, array $c, bool $bewegung, string $name, int $hv): string
{
    $s = AL_status(); $st = $s['melder'][$key] ?? [];
    $m = (array)($c['melder'] ?? []); $immer = !empty($m['immer']);
    [$raeume, $lampen] = [array_map('intval', $c['raeume'] ?? []), array_map('intval', $c['lampen'] ?? [])];
    if ($bewegung) {
        if (!empty($st['an']) && (!$immer || AL_melderAn($raeume, $lampen))) { unset($s['melder'][$key]['bis']); AL_status($s); AL_timer(); return 'Bewegung – Licht bleibt an'; }
        if (($m['dunkel'] ?? '') !== '' && $hv && IPS_VariableExists($hv) && GetValue($hv) >= (int)$m['dunkel']) return 'hell genug (' . GetValue($hv) . ' lx)';
        $ph = AL_phase(); $p = AL_melderPhase($m, $ph); $licht = (string)($p['licht'] ?? ''); $phn = AL_phasenName($ph);
        if ($licht === '' || $licht === 'nichts') return "nichts für Tageszeit {$phn}";
        if (!$immer && AL_melderAn($raeume, $lampen)) return 'schon an – nichts geändert';   // v17: „Nur der Melder schaltet“ schaltet trotzdem
        foreach ($raeume as $r) if (function_exists('SZ_besuch') && SZ_besuch($r)) return 'Besuch – Melder pausiert';
        if (!$immer) foreach ($raeume as $r) if (Szene_Gesperrt($r)) return 'von Hand geschaltet – Melder pausiert';
        if ($licht === 'an' && $raeume && !$lampen && AL_phasenSzene($raeume[0]) === '') return "keine Szene für Tageszeit {$phn}";   // v9
        if ($licht === 'an') foreach ($raeume as $r) if (($sz = AL_phasenSzene($r)) !== '') Szene_Anwenden($r, $sz, 'auto');
        elseif (str_starts_with($licht, 'sz:')) foreach ($raeume as $r) Szene_Anwenden($r, substr($licht, 3), 'auto');
        elseif (str_starts_with($licht, 'haus:')) Szene_Haus(substr($licht, 5));
        if ($licht === 'eigen' || ($licht === 'an' && $lampen)) {
            $kat = Licht_Katalog(); $f = (string)($p['farbe'] ?? '2700');
            foreach (($licht === 'eigen' ? AL_alleLampen($raeume, $lampen) : $lampen) as $l) {
                $caps = $kat[$l]['caps'] ?? []; $soll = ['on' => true];
                if (in_array('dimmen', $caps, true)) $soll['bri'] = (int)($p['bri'] ?? 100);
                if ($f[0] === '#' && in_array('farbe', $caps, true)) $soll['color'] = $f;
                elseif (in_array('weißton', $caps, true)) $soll['ct'] = $f[0] === '#' ? 2700 : (int)$f;
                Licht_Set($l, $soll);
            }
            foreach ($raeume as $r) SZ_setzeZustand($r, 'manuell', null);   // eigenes Licht: keine Szene, keine Sperre
        }
        $s = AL_status(); $s['melder'][$key] = ['an' => time(), 'n' => $name, 'raeume' => $raeume, 'lampen' => AL_alleLampen($raeume, $lampen)]; AL_status($s);
        return 'an (' . ($licht === 'eigen' ? 'feste Helligkeit' : $licht) . ", {$phn})";
    }
    if (empty($st['an'])) return '';
    if (($m['ausEinheit'] ?? 'min') === 'nie') return 'keine Bewegung – bleibt an (nie ausschalten)';
    $sek = max(1, (int)($m['ausZahl'] ?? 5)) * (($m['ausEinheit'] ?? 'min') === 'min' ? 60 : 1);
    $s['melder'][$key]['bis'] = time() + $sek; AL_status($s); AL_timer();
    return "keine Bewegung – aus in {$sek} s";
}
// Ablauf: Melder-Licht ausschalten, wenn die Zeit um ist – außer es wurde zwischendurch von Hand geschaltet
function AL_ablauf(): void
{
    $s = AL_status(); $jetzt = time(); $sp = LA_speicher(); $meld = [];
    foreach ($s['melder'] as $key => $st) {
        if (empty($st['bis']) || $st['bis'] > $jetzt) continue;
        $hand = false;
        $immer = !empty(((array)((Ausloeser_Daten()[$key] ?? [])['melder'] ?? []))['immer']);   // v17: Licht gehört dem Melder
        if (!$immer) foreach ($st['raeume'] ?? [] as $r) { $z = SZ_zustand()[$r] ?? []; if (!empty($z['sperre_bis']) && $z['sperre_bis'] > $jetzt && ($z['t'] ?? 0) > $st['an'] + 2) $hand = true; }
        if (!$immer) foreach ($st['lampen'] ?? [] as $l) if (($sp[(string)$l]['t'] ?? 0) > $st['an'] + 5) $hand = true;
        foreach ($st['raeume'] ?? [] as $r) if (function_exists('SZ_besuch') && SZ_besuch((int)$r)) $hand = true;   // v5: Besuch → Licht bleibt
        if (!$hand) {
            $GLOBALS['LS_UEBERGANG_MS'] = 0;                                 // v18: ohne Übergang aus (weiches Aus lässt manche Lampen auf „an, 0 %“)
            try {
                foreach ($st['raeume'] ?? [] as $r) Szene_Anwenden($r, 'aus', 'auto');
                foreach (array_diff($st['lampen'] ?? [], AL_alleLampen($st['raeume'] ?? [], [])) as $l) Licht_Set((int)$l, ['on' => false]);
            } finally { unset($GLOBALS['LS_UEBERGANG_MS']); }
        }
        unset($s['melder'][$key]);
        $meld[] = ($st['n'] ?? 'Melder') . ': ' . ($hand ? 'von Hand geschaltet – bleibt an' : 'Zeit um – aus');
    }
    AL_status($s);
    foreach ($meld as $x) AL_log($x, 'Melder');
    AL_timer();
}
// v17: Minuten-Takt – Melder mit „Nur der Melder schaltet“: Licht an, ohne dass der Melder es eingeschaltet hat (und ohne Bewegung)
// → nach der eingestellten Zeit aus
function AL_wache(): void
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)'); $neu = [];
    foreach (Ausloeser_Daten() as $key => $c) {
        $m = (array)($c['melder'] ?? []);
        if (empty($c['steuern']) || empty($m['immer']) || ($m['ausEinheit'] ?? 'min') === 'nie') continue;
        $s = AL_status(); if (!empty($s['melder'][$key])) continue;          // Melder ist schon dran
        $q = AL_melderQuelle((string)$key, $map); if (!$q) continue;         // v20: Hue-Melder oder Variable aus IP-Symcon
        if ($q['b'] && GetValue($q['b'])) continue;
        [$raeume, $lampen] = [array_map('intval', $c['raeume'] ?? []), array_map('intval', $c['lampen'] ?? [])];
        if (!AL_melderAn($raeume, $lampen)) continue;
        $sek = max(1, (int)($m['ausZahl'] ?? 5)) * (($m['ausEinheit'] ?? 'min') === 'min' ? 60 : 1);
        $s['melder'][$key] = ['an' => time(), 'n' => $q['n'], 'raeume' => $raeume, 'lampen' => AL_alleLampen($raeume, $lampen), 'bis' => time() + $sek];
        AL_status($s); $neu[] = $q['n'] . ": Licht ohne Bewegung an – aus in {$sek} s";
    }
    foreach ($neu as $x) AL_log($x, 'Melder');
    if ($neu) AL_timer();
}
function AL_timer(): void
{
    $bis = array_filter(array_column(AL_status()['melder'], 'bis'));
    $sek = $bis ? max(1, min($bis) - time()) : 0;
    LA_dienst('ausloeserTimer', $sek);                                    // Timer „Melder“ der Kern-Instanz
}

// ================= Auslösen =================
function AL_ausloesen(int $var, ?string $wertNachricht = null): void
{
    if ($var <= 0 || !IPS_ObjectExists($var)) return;
    if ($x = AL_tasterSignal($var)) {                                       // v6: externer Taster
        [$key, $nr, $sig, $d] = $x;
        $c = Ausloeser_Daten()[$key] ?? null;
        if (!$c || empty($c['steuern'])) return;
        $art = AL_tasterArt($key, $nr, $sig, $var, $d);
        if ($art === '') return;
        if (AL_tasteGesperrt((array)$d['tasten'][$nr], AL_fremdeEreignisse(false))) { AL_log("{$d['name']}, Taste {$nr}: in IP-Symcon belegt – gesperrt", 'Schalter', 'hinweis'); return; }
        AL_taste($key, $c, $nr, $art, (string)$d['name']);
        return;
    }
    if ($x = AL_melderVar($var)) {                                          // v20: Bewegungsmelder aus IP-Symcon
        [$key, $d] = $x;
        $c = Ausloeser_Daten()[$key] ?? null;
        if (!$c || empty($c['steuern'])) return;
        $text = AL_melder($key, $c, (bool)GetValue($var), (string)$d['name'], (int)($d['lux'] ?? 0));
        if ($text !== '') AL_log("{$d['name']}: {$text}", 'Melder');
        return;
    }
    $inst = IPS_GetParent($var); $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $key = null;
    foreach ((array)($map['geraete'] ?? []) as $k => $g) if ((int)($g['i'] ?? 0) === $inst) { $key = (string)$k; break; }
    $c = $key !== null ? (Ausloeser_Daten()[$key] ?? null) : null;
    if (!$c || empty($c['steuern'])) return;
    $ident = (string)IPS_GetObject($var)['ObjectIdent']; $name = IPS_GetName($inst);
    if (preg_match('/^Taste(\d+)$/', $ident, $m)) {
        $wert = $wertNachricht ?? (string)GetValue($var); $t = (array)(((array)($c['tasten'] ?? []))[$m[1]] ?? []);
        $fk = $key . '|' . $m[1];
        if (($wert === 'gedrückt' || $wert === 'kurz') && AL_frueh($t)) {   // v19: nur „kurz“ belegt → schon beim Drücken schalten
            // Wer von „gedrückt“/„kurz“ zuerst drankommt, schaltet; der andere wird übersprungen. Merker: [Zeit, Wert]
            $s = AL_status(); $f = (array)($s['frueh'][$fk] ?? []); $alt = microtime(true) - (float)($f[0] ?? 0);
            if ($wert === 'kurz' && ($f[1] ?? '') === 'gedrückt' && $alt < 10) { unset($s['frueh'][$fk]); AL_status($s); return; }   // schon beim Drücken geschaltet
            if ($wert === 'gedrückt' && ($f[1] ?? '') === 'kurz' && $alt < 1.5) { unset($s['frueh'][$fk]); AL_status($s); return; }  // „kurz“ kam zuerst dran (gleichzeitige Läufe)
            $s['frueh'][$fk] = [microtime(true), $wert]; AL_status($s);
            $wert = 'kurz';
        }
        $akt = (string)($t[$wert] ?? '');
        if ($akt === '') return;                                         // z. B. „gedrückt“/„losgelassen“ oder nicht belegt
        [$raeume, $lampen] = AL_ziel($c, (string)($t['ziel'] ?? ''), $t);
        AL_zeitMarke();
        $text = AL_aktion($akt, $raeume, $lampen, $key . '|' . $m[1], (string)($t['neu'] ?? 'aus'), empty($c['v']));
        if ($text !== '' && $wert !== 'gehalten') AL_log("{$name}, Taste {$m[1]} {$wert}: {$text}" . AL_zeit());
    } elseif ($ident === 'Bewegung') {
        $text = AL_melder($key, $c, (bool)GetValue($var), $name, (int)@IPS_GetObjectIDByIdent('Helligkeit', $inst));
        if ($text !== '') AL_log("{$name}: {$text}", 'Melder');
    }
}

// v19: Darf diese Hue-Taste schon bei „gedrückt“ schalten? Nur wenn „kurz“ belegt ist und weder „lang“ noch „gehalten“ –
// dann gibt es nichts zu unterscheiden.
function AL_frueh(array $t): bool
{
    return (string)($t['kurz'] ?? '') !== '' && (string)($t['lang'] ?? '') === '' && (string)($t['gehalten'] ?? '') === '';
}

// ================= Externe Taster (v6) =================
// LS_Taster: ['uebernommen' => [id => Aufbau], 'ignoriert' => [id => ['n' => Name, 'p' => Bauart]]]
// Aufbau: ['id', 'quelle', 'produkt', 'name', 'arten', 'tasten' => [Nr => ['sig' => [Signal => Variable], 'typ' => 0|1]], 'batterie' => Variable|0]
// Signale: Homematic kurz/start/lang/cont/ende (PRESS_SHORT/_LONG_START/_LONG/_CONT/_LONG_RELEASE), Shelly BLU „wert“, Shelly-Eingang „wechsel“
function AL_taster(?array $neu = null): array
{
    $t = LA_json('LS_Taster', 'Taster (intern)', $neu);
    foreach (['uebernommen', 'ignoriert'] as $k) if (!isset($t[$k]) || !is_array($t[$k])) $t[$k] = [];
    return $t;
}
function AL_inLS(int $id): bool
{
    $root = LA_root();
    for ($i = $id, $n = 0; $i > 0 && $n < 30; $i = IPS_GetParent($i), $n++) if ($i === $root) return true;
    return false;
}
// Alle Taster in IP-Symcon (außerhalb der Lichtsteuerung, ohne Hue)
function AL_tasterFinden(): array
{
    $hm = []; $erg = [];
    foreach (IPS_GetInstanceList() as $i) {
        if (AL_inLS($i)) continue;
        $mod = (string)(IPS_GetInstance($i)['ModuleInfo']['ModuleName'] ?? '');
        $vars = [];
        foreach (IPS_GetChildrenIDs($i) as $v) if (IPS_VariableExists($v)) $vars[strtoupper((string)IPS_GetObject($v)['ObjectIdent'])] = $v;
        if (preg_match('/homematic/i', $mod) && isset($vars['PRESS_SHORT'])) {
            if (!preg_match('/^(.+):(\d+)$/', (string)@IPS_GetProperty($i, 'Address'), $m)) continue;
            $sig = [];
            foreach (['PRESS_SHORT' => 'kurz', 'PRESS_LONG_START' => 'start', 'PRESS_LONG' => 'lang', 'PRESS_CONT' => 'cont', 'PRESS_LONG_RELEASE' => 'ende'] as $k => $sg)
                if (isset($vars[$k])) $sig[$sg] = $vars[$k];
            $hm[$m[1]][(int)$m[2]] = ['inst' => $i, 'sig' => $sig];
        } elseif (preg_match('/ShellyBLUButton/i', $mod) && isset($vars['SHELLY_BUTTON'])) {
            $erg['sb:' . $i] = ['id' => 'sb:' . $i, 'quelle' => 'Shelly BLU', 'produkt' => 'Shelly BLU Button', 'name' => IPS_GetName($i),
                                'arten' => ['kurz', 'lang', 'doppelt', 'dreifach'], 'tasten' => [1 => ['sig' => ['wert' => $vars['SHELLY_BUTTON']], 'typ' => 0]],
                                'batterie' => (int)($vars['SHELLY_BATTERY'] ?? 0)];
        } elseif (preg_match('/^Shelly/i', $mod)) {
            $in = [];
            foreach ($vars as $k => $v) if (preg_match('/^INPUT(\d*)$/', $k, $m)) $in[(int)($m[1] === '' ? 0 : $m[1])] = $v;
            if (!$in) continue;
            ksort($in); $t = []; $n = 1;
            foreach ($in as $v) $t[$n++] = ['sig' => ['wechsel' => $v], 'typ' => 1];
            $erg['si:' . $i] = ['id' => 'si:' . $i, 'quelle' => 'Shelly', 'produkt' => 'Shelly · Eingang', 'name' => IPS_GetName($i),
                                'arten' => ['betaetigt'], 'tasten' => $t, 'batterie' => 0];
        }
    }
    foreach ($hm as $adr => $k) {                                         // Homematic: Kanäle eines Geräts = Tasten
        ksort($k); $t = []; $n = 1; $start = false;
        foreach ($k as $kanal => $x) { $t[$n++] = ['sig' => $x['sig'], 'typ' => 0, 'kanal' => $kanal]; if (isset($x['sig']['start'])) $start = true; }
        $erste = reset($k)['inst']; $p = IPS_GetParent($erste);
        $name = ($p > 0 && IPS_InstanceExists($p)) ? IPS_GetName($p) : IPS_GetName($erste);
        if (count($k) > 1 && !($p > 0 && IPS_InstanceExists($p))) $name = trim((string)preg_replace('/\s*[:\-–]?\s*(Kanal|Taste|Ch\.?|Channel)?\s*\d+\s*$/iu', '', $name)) ?: $name;
        $id = 'hm:' . substr(md5((string)$adr), 0, 12);
        $erg[$id] = ['id' => $id, 'quelle' => 'Homematic', 'produkt' => $start ? 'Homematic IP Taster' : 'Homematic Taster', 'name' => $name,
                     'arten' => ['kurz', 'lang', 'gehalten'], 'tasten' => $t, 'batterie' => 0];
    }
    return $erg;
}
// Trigger-Ereignisse außerhalb der Lichtsteuerung je Variable
// $frisch = false (Tastendruck): gemerkte Liste nutzen, wenn sie jünger als 5 Minuten ist
function AL_fremdeEreignisse(bool $frisch = true): array
{
    $s = AL_status();
    if (!$frisch && isset($s['ev']['t']) && time() - (int)$s['ev']['t'] < 300) return array_map('intval', (array)$s['ev']['z']);
    $z = [];
    foreach (IPS_GetEventList() as $e) {
        $d = IPS_GetEvent($e);
        if ((int)($d['EventType'] ?? -1) !== 0 || empty($d['EventActive']) || AL_inLS($e)) continue;   // nur aktive zählen
        if (str_starts_with((string)IPS_GetObject($e)['ObjectIdent'], 'LS_AL_')) continue;            // eigene Ereignisse des Auslösers
        $v = (int)($d['TriggerVariableID'] ?? 0);
        if ($v) $z[$v] = ($z[$v] ?? 0) + 1;
    }
    $s = AL_status(); $s['ev'] = ['t' => time(), 'z' => $z]; AL_status($s);
    return $z;
}
// Zeitmessung für das Protokoll: Einlesen (Skripte laden) · Prüfen (Belegung, Sperre) · Schalten (Befehle senden)
function AL_zeitMarke(): void { $GLOBALS['AL_T2'] = microtime(true); }
function AL_zeit(): string
{
    $t0 = $GLOBALS['AL_T0'] ?? null; $t1 = $GLOBALS['AL_T1'] ?? null; $t2 = $GLOBALS['AL_T2'] ?? null;
    if (!$t0 || !$t1 || !$t2) return '';
    $ms = fn($a, $b) => (int)round(($b - $a) * 1000);
    return ' (Einlesen ' . $ms($t0, $t1) . ' ms · Prüfen ' . $ms($t1, $t2) . ' ms · Schalten ' . $ms($t2, microtime(true)) . ' ms)';
}
// Ist eine Taste gesperrt (aktives fremdes Ereignis auf einem ihrer Signale)?
function AL_tasteGesperrt(array $t, array $ev): bool
{
    foreach ((array)($t['sig'] ?? []) as $v) if (($ev[(int)$v] ?? 0) > 0) return true;
    return false;
}
// Druckart aus Signal und Wert (für Anzeige „zuletzt“)
function AL_signalArt(string $sig, int $v): string
{
    if ($sig === 'wert') return ['1' => 'kurz', '2' => 'doppelt', '3' => 'dreifach', '4' => 'lang'][(string)(int)@GetValue($v)] ?? 'kurz';
    return ['kurz' => 'kurz', 'start' => 'lang', 'lang' => 'lang', 'cont' => 'gehalten', 'ende' => 'lang', 'wechsel' => 'betaetigt'][$sig] ?? $sig;
}
// Anzeige-Daten eines Tasters (wie Szene_Geraete für Hue)
// Homematic: Wartungskanal (Adresse „Serie:0“) eines Geräts → [LOW_BAT-Variable, UNREACH-Variable] (0 = gibt es nicht)
function AL_hmWartung(string $serie): array
{
    static $karte = null;
    if ($karte === null) {
        $karte = [];
        foreach (IPS_GetInstanceList() as $i) {
            if (!preg_match('/homematic/i', (string)(IPS_GetInstance($i)['ModuleInfo']['ModuleName'] ?? ''))) continue;
            if (!preg_match('/^(.+):0$/', (string)@IPS_GetProperty($i, 'Address'), $m)) continue;
            $bat = 0; $weg = 0;
            foreach (IPS_GetChildrenIDs($i) as $v) {
                if (!IPS_VariableExists($v)) continue;
                $id = strtoupper((string)IPS_GetObject($v)['ObjectIdent']);
                if (in_array($id, ['LOW_BAT', 'LOWBAT'], true)) $bat = $v;
                if ($id === 'UNREACH') $weg = $v;
            }
            $karte[$m[1]] = [$bat, $weg];
        }
    }
    return $karte[$serie] ?? [0, 0];
}
// Serie eines Homematic-Tasters aus der Adresse der Instanz seiner ersten Tasten-Variable
function AL_hmSerie(array $d): string
{
    foreach ((array)$d['tasten'] as $t) foreach ((array)$t['sig'] as $v) {
        $inst = IPS_VariableExists((int)$v) ? IPS_GetParent((int)$v) : 0;
        if ($inst > 0 && preg_match('/^(.+):\d+$/', (string)@IPS_GetProperty($inst, 'Address'), $m)) return $m[1];
    }
    return '';
}
function AL_tasterInfo(array $d, array $ev): array
{
    if (($d['art'] ?? '') === 'melder') return AL_melderInfo($d);          // v20
    $e = []; $letzte = null; $tMax = 0;
    foreach ((array)$d['tasten'] as $nr => $t) {
        $n = 0;
        foreach ((array)$t['sig'] as $sig => $v) {
            $n += $ev[(int)$v] ?? 0;
            if (!IPS_VariableExists((int)$v)) continue;
            $u = (int)(IPS_GetVariable((int)$v)['VariableUpdated'] ?? 0);
            if ($u > $tMax && $sig !== 'ende') { $tMax = $u; $letzte = ['taste' => (int)$nr, 'wert' => AL_signalArt((string)$sig, (int)$v), 't' => $u]; }
        }
        if ($n) $e[(int)$nr] = $n;
    }
    $bat = (int)($d['batterie'] ?? 0); $leer = null; $verbunden = null;
    if (($d['quelle'] ?? '') === 'Homematic' && ($serie = AL_hmSerie($d)) !== '') {        // v12: Wartungskanal
        [$lb, $ur] = AL_hmWartung($serie);
        if ($lb) $leer = (bool)GetValue($lb);
        if ($ur) $verbunden = !GetValue($ur);
    }
    return ['id' => $d['id'], 'name' => $d['name'], 'art' => 'schalter', 'quelle' => $d['quelle'], 'produkt' => $d['produkt'],
            'tasten' => count((array)$d['tasten']), 'arten' => $d['arten'], 'ereignisse' => (object)$e, 'letzte' => $letzte,
            'batterie' => ($bat && IPS_VariableExists($bat)) ? (int)GetValue($bat) : null, 'batterieLeer' => $leer, 'verbunden' => $verbunden];
}
// Übernommene Taster für „Schalter & Sensoren“
function Ausloeser_TasterGeraete(): array
{
    $t = AL_taster()['uebernommen'];
    if (!$t) return [];
    $ev = AL_fremdeEreignisse();
    return array_values(array_map(fn($d) => AL_tasterInfo($d, $ev), $t));
}
// Suche: noch nicht übernommene Taster + ignorierte
function Ausloeser_TasterSuche(): array
{
    $t = AL_taster(); $alle = AL_tasterFinden(); $ev = AL_fremdeEreignisse();
    foreach (array_keys($t['uebernommen']) as $id) if (isset($alle[$id])) $t['uebernommen'][$id] = $alle[$id];   // Namen/Variablen auffrischen
    AL_taster($t);
    $vor = [];
    foreach ($alle as $id => $d) {
        if (isset($t['uebernommen'][$id]) || isset($t['ignoriert'][$id])) continue;
        $i = AL_tasterInfo($d, $ev);
        $vor[] = ['id' => $id, 'name' => $d['name'], 'quelle' => $d['quelle'], 'produkt' => $d['produkt'], 'tasten' => count($d['tasten']),
                  'ereignisse' => $i['ereignisse'], 'letzte' => $i['letzte']['t'] ?? null];
    }
    usort($vor, fn($a, $b) => strnatcasecmp($a['quelle'] . ' ' . $a['name'], $b['quelle'] . ' ' . $b['name']));
    $ign = [];
    foreach ($t['ignoriert'] as $id => $x) $ign[] = ['id' => (string)$id, 'name' => (string)($x['n'] ?? $id), 'info' => (string)($x['p'] ?? '')];
    return ['ok' => true, 'taster' => $vor, 'ignoriert' => $ign];
}
function Ausloeser_TasterUebernehmen(array $ids): array
{
    $alle = AL_tasterFinden(); $t = AL_taster(); $n = 0;
    foreach ($ids as $id) { $id = (string)$id; if (!isset($alle[$id])) continue; $t['uebernommen'][$id] = $alle[$id]; unset($t['ignoriert'][$id]); $n++; }
    if (!$n) return ['fehler' => ['Taster nicht gefunden – bitte neu suchen']];
    AL_taster($t);
    return ['ok' => true, 'anzahl' => $n];
}
function Ausloeser_TasterIgnorieren(string $id): array
{
    $d = AL_tasterFinden()[$id] ?? null;
    if (!$d) return ['fehler' => ['Taster nicht gefunden – bitte neu suchen']];
    $t = AL_taster(); $t['ignoriert'][$id] = ['n' => $d['name'], 'p' => $d['produkt']]; AL_taster($t);
    return ['ok' => true];
}
function Ausloeser_TasterWieder(string $id): array
{
    $t = AL_taster(); unset($t['ignoriert'][$id]); AL_taster($t);
    return ['ok' => true];
}
function Ausloeser_TasterEntfernen(string $id): array
{
    $t = AL_taster(); unset($t['uebernommen'][$id]); AL_taster($t);
    $c = AL_cfg(); unset($c['geraete'][$id]); AL_cfg($c);
    AL_einrichten();
    return ['ok' => true];
}
// ================= Bewegungsmelder aus IP-Symcon (v20) =================
// Aufbau in LS_Taster.uebernommen['mv:<Variable>']: ['id', 'art' => 'melder', 'quelle' => 'IP-Symcon', 'produkt' => 'Variable', 'name',
// 'bewegung' => Variable (Ja/Nein oder Zahl, ≠ 0 = Bewegung), 'lux' => Variable|0, 'tasten' => []]
function AL_melderVar(int $var): ?array
{
    foreach (AL_taster()['uebernommen'] as $key => $d) if (($d['art'] ?? '') === 'melder' && (int)($d['bewegung'] ?? 0) === $var) return [(string)$key, $d];
    return null;
}
// Name, Bewegungs- und Helligkeits-Variable eines Melders (Hue-Gerät oder Variable aus IP-Symcon) oder null
function AL_melderQuelle(string $key, ?array $map = null): ?array
{
    $d = AL_taster()['uebernommen'][$key] ?? null;
    if ($d && ($d['art'] ?? '') === 'melder') {
        $b = (int)($d['bewegung'] ?? 0);
        return IPS_VariableExists($b) ? ['n' => (string)$d['name'], 'b' => $b, 'h' => (int)($d['lux'] ?? 0)] : null;
    }
    $map ??= LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $inst = (int)($map['geraete'][$key]['i'] ?? 0);
    if ($inst <= 0 || !IPS_ObjectExists($inst)) return null;
    return ['n' => IPS_GetName($inst), 'b' => (int)@IPS_GetObjectIDByIdent('Bewegung', $inst), 'h' => (int)@IPS_GetObjectIDByIdent('Helligkeit', $inst)];
}
// Für „Schalter & Sensoren“ (gleiche Felder wie Hue-Melder in Szene_Geraete)
function AL_melderInfo(array $d): array
{
    $b = (int)($d['bewegung'] ?? 0); $h = (int)($d['lux'] ?? 0);
    $da = IPS_VariableExists($b); $hda = $h && IPS_VariableExists($h);
    return ['id' => $d['id'], 'name' => $d['name'], 'art' => 'melder', 'quelle' => 'IP-Symcon', 'produkt' => 'IP-Symcon · Variable',
            'bewegung' => $da ? (bool)GetValue($b) : null, 'seit' => $da ? IPS_GetVariable($b)['VariableChanged'] : null,
            'lux' => $hda ? (int)round((float)GetValue($h)) : null, 'temp' => null, 'batterie' => null, 'verbunden' => null,
            'fehlt' => !$da, 'ort' => $da ? IPS_GetLocation($b) : '', 'luxOrt' => $hda ? IPS_GetLocation($h) : ''];
}
function Ausloeser_MelderHinzufuegen(int $bewegung, int $lux, string $name): array
{
    if (!IPS_VariableExists($bewegung) || !in_array((int)IPS_GetVariable($bewegung)['VariableType'], [0, 1], true))
        return ['fehler' => ['Bitte eine Variable für die Bewegung wählen (Ja/Nein oder Zahl)']];
    if (AL_inLS($bewegung)) return ['fehler' => ['Variablen der Lichtsteuerung gehen hier nicht – Hue-Melder stehen schon in der Liste']];
    if ($lux && (!IPS_VariableExists($lux) || !in_array((int)IPS_GetVariable($lux)['VariableType'], [1, 2], true)))
        return ['fehler' => ['Die Helligkeit muss eine Zahl sein']];
    if (AL_melderVar($bewegung)) return ['fehler' => ['Diese Variable ist schon als Melder hinzugefügt']];
    $name = trim(mb_substr($name, 0, 40));
    if ($name === '') { $p = IPS_GetParent($bewegung); $name = ($p > 0 && IPS_InstanceExists($p)) ? IPS_GetName($p) : IPS_GetName($bewegung); }
    $key = 'mv:' . $bewegung; $t = AL_taster();
    $t['uebernommen'][$key] = ['id' => $key, 'art' => 'melder', 'quelle' => 'IP-Symcon', 'produkt' => 'IP-Symcon · Variable', 'name' => $name,
                               'bewegung' => $bewegung, 'lux' => $lux, 'tasten' => [], 'arten' => []];
    AL_taster($t);
    return ['ok' => true, 'id' => $key, 'name' => $name];
}
// Zu welcher Taste gehört eine Variable? → [Gerät, Taste, Signal, Aufbau] oder null
function AL_tasterSignal(int $var): ?array
{
    foreach (AL_taster()['uebernommen'] as $key => $d)
        foreach ((array)$d['tasten'] as $nr => $t)
            foreach ((array)$t['sig'] as $sig => $v) if ((int)$v === $var) return [(string)$key, (int)$nr, (string)$sig, $d];
    return null;
}
// Signal → Druckart. Homematic IP: LONG_START = lang, jedes PRESS_LONG danach = gehalten. Homematic (alt): erstes PRESS_LONG = lang,
// weitere bzw. PRESS_CONT = gehalten. LONG_RELEASE beendet. Shelly BLU: 1/2/3/4 = kurz/doppelt/dreifach/lang. Shelly-Eingang: betätigt.
function AL_tasterArt(string $key, int $nr, string $sig, int $var, array $d): string
{
    $h = $key . '|' . $nr;
    switch ($sig) {
        case 'kurz':    return 'kurz';
        case 'wechsel': return 'betaetigt';
        case 'wert':    return ['1' => 'kurz', '2' => 'doppelt', '3' => 'dreifach', '4' => 'lang'][(string)(int)GetValue($var)] ?? '';
        case 'ende':    $s = AL_status(); unset($s['halten'][$h]); AL_status($s); return '';
        case 'start':   $s = AL_status(); $s['halten'][$h] = time(); AL_status($s); return 'lang';
        case 'lang':
        case 'cont':
            if (isset($d['tasten'][$nr]['sig']['start']) || $sig === 'cont') return 'gehalten';
            $s = AL_status(); $alt = (int)($s['halten'][$h] ?? 0); $s['halten'][$h] = time(); AL_status($s);
            return time() - $alt > 2 ? 'lang' : 'gehalten';
    }
    return '';
}
// Belegung einer Taste ausführen (wie bei den Hue-Tasten)
function AL_taste(string $key, array $c, int $nr, string $art, string $name): void
{
    $t = (array)(((array)($c['tasten'] ?? []))[$nr] ?? ((array)($c['tasten'] ?? []))[(string)$nr] ?? []);
    $akt = (string)($t[$art] ?? '');
    if ($akt === '') return;
    [$raeume, $lampen] = AL_ziel($c, (string)($t['ziel'] ?? ''), $t);
    AL_zeitMarke();
    $text = AL_aktion($akt, $raeume, $lampen, $key . '|' . $nr, (string)($t['neu'] ?? 'aus'), empty($c['v']));
    $namen = ['betaetigt' => 'betätigt'];
    if ($text !== '' && $art !== 'gehalten') AL_log("{$name}, Taste {$nr} " . ($namen[$art] ?? $art) . ": {$text}" . AL_zeit());
}

// ================= Für die Oberfläche (v12) =================
// Zustand für die Übersicht: gesteuerte Geräte und beobachtete Variablen (Kern-Instanz)
function Ausloeser_Zustand(): array
{
    $geraete = count(array_filter(Ausloeser_Daten(), fn($c) => !empty($c['steuern'])));
    return ['geraete' => $geraete, 'ereignisse' => (int)(LA_dienst('ausloeserZustand') ?? 0)];
}
// Letzte Einträge des Protokolls (neueste zuerst)
// Letzte Einträge von Schaltern/Meldern, Format wie bis v12: „d.m. H:i:s – Text“ (neueste zuerst)
function Ausloeser_Protokoll(int $max = 30): array
{
    if (!function_exists('Licht_Meldungen')) return array_slice((array)(AL_status()['log'] ?? []), 0, $max);
    return array_map(fn($e) => date('d.m. H:i:s', (int)$e['z']) . ' – ' . $e['x'], Licht_Meldungen($max, ['Schalter', 'Melder']));
}
// Aktion einer Taste auslösen, ohne zu drücken – mit der Belegung aus der Oberfläche (auch ungespeichert)
function Ausloeser_Testen(string $geraet, int $taste, string $akt, array $raeume, array $lampen, string $neu = 'aus'): array
{
    $akt = AL_aktGueltig($akt);
    if ($akt === '') return ['fehler' => ['Keine gültige Aktion']];
    $alleR = array_keys(Szene_Raeume()); $kat = Licht_Katalog();
    $raeume = array_values(array_filter(array_map('intval', $raeume), fn($r) => in_array($r, $alleR, true)));
    $lampen = array_values(array_filter(array_map('intval', $lampen), fn($l) => isset($kat[$l])));
    $text = AL_aktion($akt, $raeume, $lampen, 'test|' . $geraet . '|' . $taste, in_array($neu, ['aus', '10', '30', '60'], true) ? $neu : 'aus');
    $name = (string)(AL_taster()['uebernommen'][$geraet]['name'] ?? LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)')['geraete'][$geraet]['n'] ?? $geraet);
    AL_log("{$name}, Taste {$taste}: Test – " . ($text !== '' ? $text : 'nichts zu tun'));
    return ['ok' => true, 'text' => $text];
}

// v14: Taste/Melder ausgelöst ($var) oder Melder-Zeit um ($var = 0) – nie zwei Läufe gleichzeitig. $nachpruefen(array) startet die
// Nachprüfung „Befehl übernommen?“ in einem eigenen Lauf, damit der nächste Druck nicht darauf warten muss.
// v17: Minuten-Takt der Kern-Instanz
function Ausloeser_Wache(callable $nachpruefen): void
{
    $GLOBALS['SZ_HINTERGRUND'] = $nachpruefen;
    if (!IPS_SemaphoreEnter('LS_Ausloeser', 2000)) return;
    try { AL_wache(); }
    finally { IPS_SemaphoreLeave('LS_Ausloeser'); }
}
function Ausloeser_Lauf(int $var, callable $nachpruefen, $wert = null): void
{
    $GLOBALS['SZ_HINTERGRUND'] = $nachpruefen;
    if (!IPS_SemaphoreEnter('LS_Ausloeser', 5000)) { AL_log('Auslöser belegt – Druck übersprungen', 'Schalter', 'hinweis'); return; }
    try { $var ? AL_ausloesen($var, is_string($wert) ? $wert : null) : AL_ablauf(); }   // v19: Wert aus der Nachricht (VM_UPDATE)
    finally { IPS_SemaphoreLeave('LS_Ausloeser'); }
}
