<?php
// Lichtsteuerung – Ereignisse v12 (Bibliothek des Moduls IPSLight)
// v12: Helligkeit roh 0 (Fremdlampen wie tint nach weichem Aus) wird als 0 gespeichert, nicht auf 1 % gerundet (LA_hueBri) – „an mit 0“ = aus.
// Jede Nachricht des Hue-Eventstreams (SSE Client → Kern-Instanz → ER_empfang): Werte in die Variablen der Instanzen „Hue Gerät“, Zählung.
// v11: nur noch Modul – Register-Variable, Zählvariable und Bericht von Hand (Skript-Betrieb) entfernt.
// v2: Schreibt Tasten, Bewegung, Helligkeit, Temperatur, Batterie und Verbindung der Hue-Schalter/-Melder in die Variablen
//     unter „Schalter & Sensoren“ (angelegt von „Eventstream einrichten“ v2, Zuordnung in LS_GeraeteMap). Schaltet NICHTS.
//     Tastendrücke werden immer neu geschrieben (auch bei gleichem Wert) – Auslöser „bei Aktualisierung“ erkennt jeden Druck.
//     Zählung wie in v1 (nur Aufbau/Arten, nie Werte oder Kennungen).
// v3: Lampen-Ereignisse (Typ light) gehen in die Variablen unter „Hue-Lampen“ (Skript „Hue-Lampen“, Zuordnung LS_HueLampenMap).
//     Nur Lesen – es wird nichts geschaltet.
// v10: Schalter/Melder können Instanzen „Hue Gerät“ sein → Werte über LA_werte. Neue Dienste: Drehregler (relative_rotary,
//      Schritte ±), Kontakt (offen), Sabotage, Doppelklick; Zusatzwerte je Dienst (x): Melder aktiv (motion.enabled), Batterie schwach.
// v9: Im Modul liegen Zuordnungen und Zählung in der Ablage der Kern-Instanz (Attribute, Adapter v29) – ER_lesen/ER_schreibenAblage.
// v8: Werte eigener Hue-Lampen/-Gruppen über LA_werte (Adapter v26) – Instanzen „Hue Lampe/Gruppe“ haben schreibgeschützte Variablen.
// v7: Läuft auch im Modul IPSLight: Empfang in ER_empfang() – im Modul ruft die Kern-Instanz sie mit den Daten des SSE Client auf.
// v6: Ereignisse der Hue-Gruppen (grouped_light: an/aus, Helligkeit) in die eigenen Gruppen unter „Hue-Räume“ (Hue-Lampen ab v5).
// v5: Effekt der Lampe (Variable „Effekt“ ab Hue-Lampen v4, Position in der Liste der Lampe).
// v4: Setzt bei Lampen-Ereignissen auch „Modus“ (0 = Weißton, 1 = Farbe; Variable ab Hue-Lampen v3) – gleiche Regel wie HL_modus.

// Hue-Tastenereignis → Wert der Tasten-Variable (gleich in „Eventstream einrichten“)
const ER_TASTE = ['initial_press' => 'gedrückt', 'short_release' => 'kurz', 'long_press' => 'lang', 'repeat' => 'gehalten', 'long_release' => 'losgelassen',
                  'double_short_release' => 'doppelt'];
// Wert einer Hue-Ressource für ihre Variable (gleiche Regeln wie in „Eventstream einrichten“). null = kein Wert enthalten.
function ER_wert(string $art, array $d)
{
    switch ($art) {
        case 'button':       $e = $d['button']['button_report']['event'] ?? $d['button']['last_event'] ?? null; return $e === null ? null : (ER_TASTE[$e] ?? (string)$e);
        case 'motion':       $m = $d['motion']['motion_report']['motion'] ?? $d['motion']['motion'] ?? null; return $m === null ? null : (bool)$m;
        case 'light_level':  $l = $d['light']['light_level_report']['light_level'] ?? $d['light']['light_level'] ?? null; return $l === null ? null : (int)round(pow(10, ((float)$l - 1) / 10000));
        case 'temperature':  $t = $d['temperature']['temperature_report']['temperature'] ?? $d['temperature']['temperature'] ?? null; return $t === null ? null : round((float)$t, 1);
        case 'device_power': $b = $d['power_state']['battery_level'] ?? null; return $b === null ? null : (int)$b;
        case 'zigbee_connectivity': return isset($d['status']) ? $d['status'] === 'connected' : null;
        case 'relative_rotary':                                          // v10: Schritte, rechts +, links −
            $r = $d['relative_rotary']['rotary_report']['rotation'] ?? $d['relative_rotary']['last_event']['rotation'] ?? null;
            return $r === null ? null : (int)($r['steps'] ?? 0) * (($r['direction'] ?? '') === 'counter_clock_wise' ? -1 : 1);
        case 'contact':      $c = $d['contact_report']['state'] ?? null; return $c === null ? null : $c === 'no_contact';   // v10: true = offen
        case 'tamper':       $s = $d['tamper_reports'][0]['state'] ?? null; return $s === null ? null : $s === 'tampered';
    }
    return null;
}
// v10: Zusatzwerte eines Dienstes: Melder aktiv (enabled), Batterie schwach (battery_state low/critical). [Name => Wert]
function ER_zusatz(string $art, array $d): array
{
    $z = [];
    if ($art === 'motion' && isset($d['enabled'])) $z['aktiv'] = (bool)$d['enabled'];
    if ($art === 'device_power' && isset($d['power_state']['battery_state'])) $z['schwach'] = $d['power_state']['battery_state'] !== 'normal';
    return $z;
}
// Farbort xy → Farbwert (int) mit der Matrix aus „Hue-Lampen“ (gleiche Rechnung wie dort)
function ER_farbe(float $x, float $y, array $inv): int
{
    if ($y <= 0) return 0xFFFFFF;
    $v = [$x / $y, 1.0, (1 - $x - $y) / $y]; $rgb = [];
    for ($i = 0; $i < 3; $i++) $rgb[$i] = max(0.0, $inv[$i][0] * $v[0] + $inv[$i][1] * $v[1] + $inv[$i][2] * $v[2]);
    $m = max($rgb) ?: 1; $w = 0;
    foreach ($rgb as $c) { $c /= $m; $c = $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow($c, 1 / 2.4) - 0.055; $w = $w * 256 + (int)max(0, min(255, round($c * 255))); }
    return $w;
}
// Teil-Update einer Lampe in ihre Variablen (nur Felder, die im Ereignis stehen)
function ER_lampe(array $d, array $vars, array $inv, array $effekte = []): int
{
    $n = 0; $neu = [];
    $setze = function ($k, $w) use ($vars, &$n, &$neu) { $v = (int)($vars[$k] ?? 0); if ($v && IPS_VariableExists($v)) { $neu[$v] = $w; $n++; } };
    if (isset($d['on']['on'])) $setze('on', (bool)$d['on']['on']);
    if (isset($d['dimming']['brightness'])) $setze('bri', LA_hueBri((float)$d['dimming']['brightness']));
    $ct = $d['color_temperature'] ?? null;
    if (isset($ct['mirek']) && ($ct['mirek_valid'] ?? true) && $ct['mirek'] !== null) $setze('ct', (int)round(1000000 / max(1, (int)$ct['mirek']) / 10) * 10);
    if (isset($d['color']['xy']['x']) && $inv && !(($ct['mirek_valid'] ?? false) === true)) $setze('farbe', ER_farbe((float)$d['color']['xy']['x'], (float)$d['color']['xy']['y'], $inv));
    $g = $ct['mirek_valid'] ?? null;                                     // v4: Modus wie HL_modus in „Hue-Lampen“
    $modus = $g === true ? 0 : ($g === false ? 1 : (isset($d['color']['xy']['x']) && $ct === null ? 1 : null));
    if ($modus !== null) $setze('modus', $modus);
    if (isset($d['effects']['status']) && ($i = array_search((string)$d['effects']['status'], $effekte, true)) !== false) $setze('effekt', (int)$i);   // v5
    LA_werte($neu);                                                       // Instanzen „Hue Gerät“ schreiben ihre Variablen selbst
    return $n;
}
// Werte der Ereignisse in die Variablen schreiben. Gibt die Anzahl geschriebener Werte zurück.
function ER_schreiben(array $ereignisse, array $dienste, array $lampen = [], array $inv = [], array $gruppen = []): int
{
    $n = 0;
    foreach ($ereignisse as $e) {
        if (!is_array($e) || ($e['type'] ?? '') !== 'update') continue;
        foreach ((array)($e['data'] ?? []) as $d) {
            if (($d['type'] ?? '') === 'grouped_light') { $x = $gruppen[(string)($d['id'] ?? '')] ?? null; if ($x) $n += ER_lampe((array)$d, (array)$x['v'], []); continue; }   // v6
            if (($d['type'] ?? '') === 'light') { $x = $lampen[(string)($d['id'] ?? '')] ?? null; if ($x) $n += ER_lampe((array)$d, (array)$x['v'], $inv, (array)($x['e'] ?? [])); continue; }
            $z = $dienste[(string)($d['id'] ?? '')] ?? null;
            if (!$z) continue;
            $neu = [];
            $w = ER_wert((string)$z['a'], (array)$d);
            if ($w !== null && IPS_VariableExists((int)$z['v'])) $neu[(int)$z['v']] = $w;
            foreach (ER_zusatz((string)$z['a'], (array)$d) as $k => $zw) {   // v10
                $zv = (int)($z['x'][$k] ?? 0);
                if ($zv && IPS_VariableExists($zv)) $neu[$zv] = $zw;
            }
            if (!$neu) continue;
            LA_werte($neu);
            $n += count($neu);
        }
    }
    return $n;
}

// Aufbau eines Werts als kurze Beschreibung: {a,b,c} für Objekte, [..] für Listen, sonst der Typ – ohne Inhalte
function ER_aufbau($x, int $tiefe = 0): string
{
    if (!is_array($x)) return gettype($x);
    if ($tiefe >= 2) return array_is_list($x) ? '[…]' : '{…}';
    if (array_is_list($x)) return '[' . ($x ? ER_aufbau($x[0], $tiefe + 1) : '') . ']';
    $k = array_keys($x); sort($k);
    return '{' . implode(',', array_map(fn($n) => is_array($x[$n]) ? $n . ':' . ER_aufbau($x[$n], $tiefe + 1) : $n, $k)) . '}';
}
// Nachricht zerlegen: [Format, Liste der Ereignisse (Arrays) oder null]
function ER_zerlegen(string $roh): array
{
    $j = json_decode($roh, true);
    if ($j === null && preg_match_all('/^data:\s?(.*)$/m', $roh, $m)) {                   // Eventstream als Text
        $j2 = json_decode(implode("\n", $m[1]), true);
        return ['Text (data:-Zeilen)', is_array($j2) ? (array_is_list($j2) ? $j2 : [$j2]) : null];
    }
    if (!is_array($j)) return ['kein JSON', null];
    if (!array_is_list($j)) {                                                              // Hülle mit Datenfeld
        foreach (['Data', 'data', 'Buffer', 'Payload'] as $f) {
            if (!isset($j[$f])) continue;
            $innen = is_string($j[$f]) ? json_decode($j[$f], true) : $j[$f];
            if (is_array($innen)) return ['Hülle ' . ER_aufbau($j), array_is_list($innen) ? $innen : [$innen]];
        }
        return ['Objekt ' . ER_aufbau($j), [$j]];
    }
    return ['Liste', $j];
}

// ---------- Empfang (Register-Variable bzw. Kern-Instanz): schreiben und zählen ----------
// Eine Nachricht des Eventstreams: in die Variablen schreiben und zählen (Zuordnungen und Zählung in der Ablage der Kern-Instanz)
function ER_empfang(string $roh, int $kat = 0): void
{
    [$format, $ereignisse] = ER_zerlegen($roh);
    $gm = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $lm = LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)');
    $geschrieben = (($gm || $lm) && $ereignisse) ? ER_schreiben($ereignisse, (array)($gm['dienste'] ?? []),
                                                  (array)($lm['lampen'] ?? []), (array)($lm['inv'] ?? []), (array)($lm['gruppen'] ?? [])) : 0;
    if (!IPS_SemaphoreEnter('LS_EventStat', 2000)) return;
    try {
        $s = LA_json('LS_EventStat', 'Eventstream-Statistik (intern)');
        $jetzt = time(); $minute = intdiv($jetzt, 60);
        $s += ['seit' => $jetzt, 'nachrichten' => 0, 'bytes' => 0, 'formate' => [], 'ereignisse' => [], 'arten' => [], 'aufbau' => [],
               'unlesbar' => 0, 'spitze' => 0, 'min' => $minute, 'min_zahl' => 0];
        $s['nachrichten']++; $s['bytes'] += strlen($roh); $s['zuletzt'] = $jetzt;
        $s['geschrieben'] = ($s['geschrieben'] ?? 0) + $geschrieben;
        $s['formate'][$format] = ($s['formate'][$format] ?? 0) + 1;
        if ($ereignisse === null) $s['unlesbar']++;
        foreach ((array)$ereignisse as $e) {
            if (!is_array($e)) continue;
            $t = (string)($e['type'] ?? '?');
            $s['ereignisse'][$t] = ($s['ereignisse'][$t] ?? 0) + 1;
            foreach ((array)($e['data'] ?? []) as $d) {
                if (!is_array($d)) continue;
                $a = (string)($d['type'] ?? '?');
                $s['arten'][$a] = ($s['arten'][$a] ?? 0) + 1;
                if (!isset($s['aufbau'][$a])) $s['aufbau'][$a] = ER_aufbau($d);
            }
        }
        if ($s['min'] !== $minute) { $s['min'] = $minute; $s['min_zahl'] = 0; }
        $s['min_zahl']++;
        $s['spitze'] = max($s['spitze'], $s['min_zahl']);
        LA_json('LS_EventStat', 'Eventstream-Statistik (intern)', $s);
    } finally {
        IPS_SemaphoreLeave('LS_EventStat');
    }
}
