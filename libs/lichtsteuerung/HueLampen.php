<?php
// Lichtsteuerung – Hue-Lampen v18 (Bibliothek des Moduls IPSLight)
// v18: Store-Regeln – Variablen nur über die Instanz „Hue Gerät“, Kennung ohne IPS_SetProperty, Namen aus der Hue-App nur mit Schalter.
// v17: Helligkeit roh 0 bleibt 0 (LA_hueBri) – „an mit 0“ gilt in der Lichtsteuerung als aus.
// v16: Übergang 0 wird als dynamics.duration 0 mitgeschickt (ohne Angabe nimmt die Bridge 0,4 s)
// v15: nur noch Modul – Skript-Betrieb (Aufruf von Hand, Skript-Timer, Vergleich mit dem Hue-Modul, Skript als Aktion), Dummy-Lampen
//      und Gruppen-Instanzen entfernt. Lampen sind Instanzen „Hue Gerät“, Gruppen nur Daten (Struktur).
// In die Kategorie „System“ legen (Skriptname genau: „Hue-Lampen“). Braucht Adapter ab v13 und den eigenen Eventstream.
// Schritt 3b „Lampen direkt über die Bridge“: legt für jede Lampe der Hue-Bridge eine eigene Instanz unter „Hue-Lampen“
// (Ident LS_HueLampen) an – Variablen Status, Helligkeit, Weißton, Farbe (je nach Fähigkeit der Lampe).
// Die Werte kommen live über den Eventstream („Ereignisse“ ab v3) und per Abgleich mit der Bridge (beim Einrichten, alle 5 Min.).
// Von Hand ausführen = einrichten, abgleichen und mit den Werten des Hue-Moduls vergleichen (Bericht ohne Namen).
// v2: Stromlose Lampen (keine Verbindung) zählen im Vergleich nicht als Abweichung – die Bridge meldet für sie den letzten
//     Zustand, die Lichtsteuerung zeigt sie als aus. Kennung des Hue-Geräts je Lampe wird gemerkt (für Schritt 3c).
// v3: Variable „Modus“ (Weißton/Farbe) bei Lampen, die beides können – direkt aus der Bridge (mirek_valid), auch live über
//     „Ereignisse“ v4. Die Lichtsteuerung muss den Modus damit in Schritt 3c nicht mehr aus Änderungszeiten erraten.
//     Vergleich: liest die Lichtsteuerung über das Modul „Farbe“, obwohl die Lampe im Weißton steht (Modul rechnet die Farbe
//     aus dem Weißton nach), zählt das nicht als Abweichung, sondern wird eigens genannt. Weißton nie gesetzt (0 K) →
//     beim Einrichten auf den wärmsten Weißton der Lampe vorbelegt.
// v4: Die eigenen Hue-Lampen sind schaltbar: Status, Helligkeit, Weißton, Farbe und Effekt haben dieses Skript als Aktion –
//     in IP-Symcon geschaltet, geht der Befehl direkt an die Bridge (mit Übergang, Weißton im Bereich der Lampe). „Modus“ zeigt
//     nur an. Neue Variable „Effekt“ bei Lampen mit Effekten (Liste laut Bridge, Profil LS.HueEffekte.*), live ab „Ereignisse“ v5.
//     Die Lichtsteuerung selbst nutzt die eigenen Lampen erst nach der Umstellung der Räume (Stufe 3).
// v14: Schalter/Melder im Modul als Instanzen „Hue Gerät“ (dasselbe Modul wie die Lampen; statt Dummy – HL_geraeteUmzug zieht bestehende um,
//      gleiche Objektnummern). Variablen nur aus den Diensten laut Bridge: Tasten, Drehung (relative_rotary), Bewegung + „Melder aktiv“ (schaltbar →
//      PUT motion enabled), Helligkeit, Temperatur, Offen (contact), Sabotage (tamper), Batterie + „Batterie schwach“, Verbindung. Geräte nur mit
//      Kontakt/Sabotage = „Sensor“. HL_info: Angaben der Bridge für die Seite der Instanz (Lampe, Schalter, Melder).
// v13: Hue-Gruppen ohne Instanz, deren Zuordnung noch Variablen der gelöschten Gruppen-Instanzen nennt (nach „Alte Ablage löschen“) oder keine
//      Fähigkeiten (c) hat, richtet der Abgleich neu ein – vorher Warnungen „Variable #… existiert nicht“ alle 5 Min. und Gruppenbefehle nur an/aus.
//      HL_setzen überspringt Variablen, die es nicht gibt.
// v12: Im Modul sind neue Lampen immer Instanzen „Hue Lampe“ (der Umzug der Dummy-Instanzen, HL_umzug, ist erledigt und entfällt).
//      Schalter & Melder der Bridge legt HL_geraete an (vorher Skript „Eventstream einrichten“) – beim Einrichten und wenn der Abgleich
//      ein neues Gerät sieht. Kategorien „Hue-Lampen“ und „Schalter & Sensoren“ unter der Wurzel (im Modul: Kern-Instanz).
// v11: Stufe A – ist die Ablage „Struktur“ aktiv, bekommen Hue-Räume/-Zonen/„Zuhause“ KEINE Instanz mehr: nur eine feste Nummer
//      (Struktur gruppenNr) in der Zuordnung (gruppen.i), Fähigkeiten in gruppen.c; geschaltet direkt über die Bridge. Kategorien werden auch
//      gefunden, wenn du sie verschoben hast (LA_kat).
// v10: Stufe L – eigene Hue-Lampen/-Gruppen als Instanzen der Module „Hue Lampe“/„Hue Gruppe“ (Adapter v26): HL_umzug zieht die Dummy-
//      Instanzen um (Variablen mit gleicher Objektnummer, Links umgestellt, leere Dummy gelöscht) und zurück. Danach legt HL_einrichten neue
//      Lampen gleich als Modul-Instanz an. Werte immer über LA_wert (Modul-Variablen sind schreibgeschützt).
// v9: Läuft auch im Modul IPSLight (Adapter v25): Abgleich als Timer der Kern-Instanz; Aktion der Variablen ist dann das kleine
//     Skript „Hue-Aktion“ unter der Instanz (LA_dienst 'hueAktionSkript'), das an die Instanz weiterreicht.
// v8: Namen automatisch: Der Abgleich (alle 5 Min.) und „Von der Bridge lesen“ übernehmen in der Hue-App geänderte Namen –
//     in die eigenen Lampen und in die Links der Räume (Adapter ab v24, Licht_HueNamen).
// v7: Name der Lampe = Name aus der Hue-App. Der steht in der Bridge beim GERÄT (device.metadata.name), nicht beim Licht-Dienst
//     (light.metadata.name ist veraltet). Hat ein Gerät mehrere Lichter, bleibt der Name des Lichts.
// v6: Meldet die Bridge nur „Lampe hat keine Funkverbindung“ (stromlos?), gilt der Befehl als angenommen – kein Fehler mehr
//     „Variable …: Hue-Bridge: device … has communication issues“. Die Anzeige bleibt, wie die Bridge sie meldet. Braucht Adapter v23.
// v5: Eigene Hue-GRUPPEN: je Bridge-Raum, -Zone und „Zuhause“ eine Instanz unter „Hue-Räume“ (Ident LS_HueRaeume, Instanz LS_G_<Kennung>)
//     mit Status, Helligkeit, Weißton, Farbe (schaltbar → PUT grouped_light). Mitglieder genau aus der Bridge (Map 'gruppen').
//     Werte: Abgleich + live über „Ereignisse“ v6. Die Lichtsteuerung behandelt sie wie Hue-Gruppen (Adapter ab v20).

const HL_WEISS = 0, HL_FARBE = 1;                                    // Werte der Variable „Modus“
// v4: Effekte der Bridge → Anzeige
const HL_EFFEKTE = ['no_effect' => 'kein Effekt', 'candle' => 'Kerze', 'fire' => 'Kaminfeuer', 'prism' => 'Prisma', 'sparkle' => 'Funkeln',
                    'opal' => 'Opal', 'glisten' => 'Glitzern', 'underwater' => 'Unterwasser', 'cosmos' => 'Kosmos', 'sunbeam' => 'Sonnenstrahl', 'enchant' => 'Verzaubert'];

function HL_map(?array $neu = null): array { return LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)', $neu); }

// Matrix für den Rückweg xy → Bildschirmfarbe (passend zur Farbtreue-Korrektur, wie LA_hueXy auf dem Hinweg)
function HL_matrix(): array { return LA_inv3(LA_hueKorrektur() ? LA_M_SRGB : LA_M_HUE); }
// Farbort xy → #RRGGBB (volle Helligkeit). Gleiche Rechnung in „Ereignisse“.
function HL_hex(float $x, float $y, array $inv): string
{
    if ($y <= 0) return '#FFFFFF';
    $xyz = [$x / $y, 1.0, (1 - $x - $y) / $y];
    $rgb = array_map(fn($c) => max(0.0, $c), LA_mal3($inv, $xyz));
    $m = max($rgb) ?: 1;
    $out = array_map(function ($c) use ($m) { $c /= $m; $c = $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow($c, 1 / 2.4) - 0.055; return (int)max(0, min(255, round($c * 255))); }, $rgb);
    return sprintf('#%02X%02X%02X', $out[0], $out[1], $out[2]);
}
function HL_kelvin(int $mirek): int { return (int)round(1000000 / max(1, $mirek) / 10) * 10; }
function HL_variable(int $inst, string $ident, string $name, int $typ, string $profil, int $pos, ?bool $schaltbar = null): int
{
    // v18: nur noch Instanzen „Hue Gerät“ – sie legen ihre Variablen selbst an (der alte Weg mit IPS_CreateVariable/benutzerdefiniertem Profil ist entfernt)
    if (!LA_modulInstanz($inst)) return 0;
    IPS_RequestAction($inst, 'LS_Variable', json_encode($schaltbar === null ? [$ident, $name, $typ, $profil, $pos] : [$ident, $name, $typ, $profil, $pos, $schaltbar]));
    return (int)@IPS_GetObjectIDByIdent($ident, $inst);
}
function HL_profilWeisston(): string
{
    if (IPS_VariableProfileExists('~TWColor')) return '~TWColor';
    if (!IPS_VariableProfileExists('LS.Weisston')) {
        IPS_CreateVariableProfile('LS.Weisston', 1);
        IPS_SetVariableProfileText('LS.Weisston', '', ' K');
        IPS_SetVariableProfileValues('LS.Weisston', 1800, 6600, 100);
    }
    return 'LS.Weisston';
}
// v4: Profil für die Effekte einer Lampe (je Kombination ein Profil, Wert = Position in der Liste)
function HL_profilEffekte(array $werte): string
{
    $p = 'LS.HueEffekte.' . substr(md5(implode(',', $werte)), 0, 8);
    if (!IPS_VariableProfileExists($p)) {
        IPS_CreateVariableProfile($p, 1);
        IPS_SetVariableProfileValues($p, 0, count($werte) - 1, 1);
        foreach ($werte as $i => $w) IPS_SetVariableProfileAssociation($p, $i, HL_EFFEKTE[$w] ?? ucfirst(str_replace('_', ' ', (string)$w)), '', -1);
    }
    return $p;
}
// v4: Effekte laut Bridge, „kein Effekt“ zuerst. [] = Lampe ohne Effekte
function HL_effektListe(array $l): array
{
    $w = (array)($l['effects']['effect_values'] ?? $l['effects']['status_values'] ?? []);
    $w = array_values(array_unique(array_merge(['no_effect'], array_map('strval', $w))));
    return count($w) > 1 ? $w : [];
}
// v3: Profil für „Modus“ – 0 = Weißton, 1 = Farbe
function HL_profilModus(): string
{
    if (!IPS_VariableProfileExists('LS.HueModus')) {
        IPS_CreateVariableProfile('LS.HueModus', 1);
        IPS_SetVariableProfileValues('LS.HueModus', 0, 1, 1);
        IPS_SetVariableProfileAssociation('LS.HueModus', HL_WEISS, 'Weißton', '', -1);
        IPS_SetVariableProfileAssociation('LS.HueModus', HL_FARBE, 'Farbe', '', -1);
    }
    return 'LS.HueModus';
}
// v3: Modus aus einer (Teil-)Ressource der Bridge: Weißton gültig → Weißton, ungültig → Farbe, sonst unbekannt (null).
// Steht nur die Farbe im Ereignis (ohne Weißton-Angabe), gilt Farbe – wie beim Schreiben der Farbe.
function HL_modus(array $l): ?int
{
    $g = $l['color_temperature']['mirek_valid'] ?? null;
    if ($g === true) return HL_WEISS;
    if ($g === false) return HL_FARBE;
    return isset($l['color']['xy']['x']) && !isset($l['color_temperature']) ? HL_FARBE : null;
}
function HL_setzen(int $v, $w): void { if ($v > 0 && IPS_VariableExists($v) && GetValue($v) !== $w) LA_wert($v, $w); }

// Neue Instanz „Hue Gerät“ (Lampe, Schalter, Melder) mit ihrer Kennung in der Bridge
function HL_instanz(int $kat, string $ident, string $name, string $rid): int
{
    $inst = IPS_CreateInstance(LA_MOD_HUE_LAMPE);
    IPS_SetParent($inst, $kat); IPS_SetIdent($inst, $ident); IPS_SetName($inst, $name);
    IPS_RequestAction($inst, 'LS_Kennung', $rid);                        // v18: Kennung ins Attribut der Instanz (Store-Regel: kein IPS_SetProperty)
    return $inst;
}

// Werte einer Lampe (vollständige oder Teil-Ressource der Bridge) in ihre Variablen schreiben
function HL_werte(array $vars, array $l, array $inv, array $effekte = []): int
{
    $n = 0;
    if (isset($l['on']['on']) && isset($vars['on'])) { HL_setzen((int)$vars['on'], (bool)$l['on']['on']); $n++; }
    if (isset($l['dimming']['brightness']) && isset($vars['bri'])) { HL_setzen((int)$vars['bri'], LA_hueBri((float)$l['dimming']['brightness'])); $n++; }
    $ctGueltig = $l['color_temperature']['mirek_valid'] ?? null;
    if (isset($vars['ct']) && $ctGueltig && isset($l['color_temperature']['mirek'])) { HL_setzen((int)$vars['ct'], HL_kelvin((int)$l['color_temperature']['mirek'])); $n++; }
    if (isset($vars['farbe']) && isset($l['color']['xy']['x']) && $ctGueltig !== true) {
        HL_setzen((int)$vars['farbe'], hexdec(substr(HL_hex((float)$l['color']['xy']['x'], (float)$l['color']['xy']['y'], $inv), 1))); $n++;
    }
    if (isset($vars['modus']) && ($m = HL_modus($l)) !== null) { HL_setzen((int)$vars['modus'], $m); $n++; }
    if (isset($vars['effekt'], $l['effects']['status']) && ($i = array_search((string)$l['effects']['status'], $effekte, true)) !== false) { HL_setzen((int)$vars['effekt'], (int)$i); $n++; }
    return $n;
}

// v7: Name je Lampe wie in der Hue-App: Gerätename (device.metadata.name), bei Geräten mit mehreren Lichtern der Name des Lichts
function HL_namen(array $lights, ?array $geraete = null): array
{
    $geraet = [];
    foreach ((array)($geraete ?? LA_hueAbruf('device')) as $d) {
        $lichter = array_filter((array)($d['services'] ?? []), fn($x) => ($x['rtype'] ?? '') === 'light');
        if (count($lichter) === 1 && trim((string)($d['metadata']['name'] ?? '')) !== '') $geraet[(string)$d['id']] = trim((string)$d['metadata']['name']);
    }
    $n = [];
    foreach ($lights as $l) if (($rid = (string)($l['id'] ?? '')) !== '') $n[$rid] = $geraet[(string)($l['owner']['rid'] ?? '')] ?? trim((string)($l['metadata']['name'] ?? 'Hue-Lampe'));
    return $n;
}
// v8: Namen in den Räumen nachziehen (Adapter ab v24)
function HL_raumNamen(): array { return function_exists('Licht_HueNamen') ? Licht_HueNamen() : []; }

// Instanzen anlegen/ergänzen und Zuordnung speichern
function HL_einrichten(?array $lights = null): array
{
    $lights = $lights ?? LA_hueAbruf('light');
    if ($lights === null) return ['fehler' => 'Bridge nicht abrufbar'];
    $root = LA_root();
    $kat = LA_kat('LS_HueLampen');                                          // v11: auch, wenn du die Kategorie verschoben hast
    if (!$kat) { $kat = IPS_CreateCategory(); IPS_SetParent($kat, $root); IPS_SetIdent($kat, 'LS_HueLampen'); IPS_SetName($kat, 'Hue-Lampen'); }
    $alt = HL_map(); $map = ['lampen' => [], 'inv' => HL_matrix()]; $neu = 0;
    $tw = HL_profilWeisston();
    $namen = HL_namen($lights);                                            // v7: Name aus der Hue-App
    foreach ($lights as $l) {
        $rid = (string)($l['id'] ?? ''); if ($rid === '') continue;
        $ident = 'LS_L_' . preg_replace('/[^0-9a-f]/i', '', $rid);
        $name = $namen[$rid] ?? 'Hue-Lampe';
        $inst = (int)@IPS_GetObjectIDByIdent($ident, $kat);
        if (!$inst) { $inst = HL_instanz($kat, $ident, $name, $rid); $neu++; }
        elseif (!empty(Licht_Konfig()['hue_namen']) && IPS_GetName($inst) === ($alt['lampen'][$rid]['n'] ?? null) && $name !== IPS_GetName($inst)) IPS_SetName($inst, $name);   // v18: nur mit Schalter
        $vars = ['on' => HL_variable($inst, 'Status', 'Status', 0, '~Switch', 1)];
        if (isset($l['dimming'])) $vars['bri'] = HL_variable($inst, 'Helligkeit', 'Helligkeit', 1, '~Intensity.100', 2);
        if (isset($l['color_temperature'])) $vars['ct'] = HL_variable($inst, 'Weisston', 'Weißton', 1, $tw, 3);
        if (isset($l['color'])) $vars['farbe'] = HL_variable($inst, 'Farbe', 'Farbe', 1, '~HexColor', 4);
        if (isset($l['color'], $l['color_temperature'])) $vars['modus'] = HL_variable($inst, 'Modus', 'Modus', 1, HL_profilModus(), 5);
        $eff = HL_effektListe($l);
        if ($eff) $vars['effekt'] = HL_variable($inst, 'Effekt', 'Effekt', 1, HL_profilEffekte($eff), 6);
        $s = $l['color_temperature']['mirek_schema'] ?? null;
        if (isset($vars['ct']) && $s && (int)GetValue($vars['ct']) <= 0) LA_wert($vars['ct'], HL_kelvin((int)$s['mirek_maximum']));   // v3: nie gesetzt → wärmster Weißton
        $map['lampen'][$rid] = ['i' => $inst, 'n' => $name, 'v' => $vars, 'd' => (string)($l['owner']['rid'] ?? ''),
                                'k' => $s ? [HL_kelvin((int)$s['mirek_maximum']), HL_kelvin((int)$s['mirek_minimum'])] : null, 'e' => $eff];
    }
    $g = HL_gruppenEinrichten($map, $alt);                                 // v5
    HL_map($map);
    $sw = HL_geraete();                                                    // v12: Schalter & Melder
    return ['lampen' => count($map['lampen']), 'neu' => $neu, 'gruppen' => $g['gruppen'], 'gruppenNeu' => $g['neu'], 'geraete' => $sw['geraete'] ?? 0];
}
// v5: Eigene Gruppen je Bridge-Raum, -Zone und „Zuhause“ (grouped_light). Mitglieder = Lampen-Kennungen laut Bridge.
function HL_gruppenEinrichten(array &$map, array $alt): array
{
    $gl = LA_hueAbruf('grouped_light'); $raeume = LA_hueAbruf('room'); $zonen = LA_hueAbruf('zone'); $geraete = LA_hueAbruf('device'); $heim = LA_hueAbruf('bridge_home');
    $map['gruppen'] = (array)($alt['gruppen'] ?? []);
    if ($gl === null || $raeume === null || $zonen === null || $geraete === null) return ['gruppen' => count($map['gruppen']), 'neu' => 0];
    $lichtVon = [];                                                        // Gerät → seine Lampen-Kennungen
    foreach ($geraete as $d) foreach ((array)($d['services'] ?? []) as $sv) if (($sv['rtype'] ?? '') === 'light') $lichtVon[(string)$d['id']][] = (string)$sv['rid'];
    $besitzer = [];                                                        // Raum/Zone/Zuhause → [typ, name, kinder]
    foreach ($raeume as $x) $besitzer[(string)$x['id']] = ['room', (string)($x['metadata']['name'] ?? 'Raum'), (array)($x['children'] ?? [])];
    foreach ($zonen as $x) $besitzer[(string)$x['id']] = ['zone', (string)($x['metadata']['name'] ?? 'Zone'), (array)($x['children'] ?? [])];
    foreach ((array)$heim as $x) $besitzer[(string)$x['id']] = ['bridge_home', 'Zuhause', (array)($x['children'] ?? [])];
    $lampen = function (array $kinder) use (&$lampen, $lichtVon, $besitzer): array {
        $l = [];
        foreach ($kinder as $c) {
            $rid = (string)($c['rid'] ?? ''); $t = (string)($c['rtype'] ?? '');
            if ($t === 'light') $l[] = $rid;
            elseif ($t === 'device') $l = array_merge($l, $lichtVon[$rid] ?? []);
            elseif (($t === 'room' || $t === 'zone') && isset($besitzer[$rid])) $l = array_merge($l, $lampen($besitzer[$rid][2]));
        }
        return $l;
    };
    $s = LA_struktur(); $map['gruppen'] = [];                             // v11: Gruppen ohne Instanz – feste Nummer, Fähigkeiten als Liste
    foreach ($gl as $g) {
        $rid = (string)($g['id'] ?? ''); $own = (string)($g['owner']['rid'] ?? '');
        if ($rid === '' || !isset($besitzer[$own])) continue;
        [$typ, $name, $kinder] = $besitzer[$own];
        $mit = array_values(array_unique($lampen($kinder)));
        if ($typ === 'bridge_home') $mit = array_keys((array)$map['lampen']);           // „Zuhause“ = alle Lampen der Bridge
        $kann = fn($k) => (bool)array_filter($mit, fn($m) => isset($map['lampen'][$m]['v'][$k]));
        $c = array_values(array_filter(['on', 'bri', 'ct', 'farbe'], fn($k) => $k === 'on' || $kann($k)));
        $map['gruppen'][$rid] = ['i' => LA_gruppenNr($s, (string)$rid), 'n' => $name, 'v' => [], 'c' => $c, 'raum' => $own, 'typ' => $typ, 'lampen' => $mit];
    }
    LA_struktur($s);                                                      // neue Gruppennummern merken
    return ['gruppen' => count($map['gruppen']), 'neu' => 0];
}

// v13: Zuordnung der Gruppen passt nicht zur Ablage „Struktur“ (Gruppen ohne Instanz): Variablen, die es nicht mehr gibt, oder keine Fähigkeiten
function HL_gruppenVeraltet(array $map): bool
{
    foreach ((array)($map['gruppen'] ?? []) as $g) {
        if (!isset($g['c'])) return true;
        foreach ((array)($g['v'] ?? []) as $v) if (!IPS_VariableExists((int)$v)) return true;
    }
    return false;
}
// Alle Werte von der Bridge holen (nach Neustart, Verbindungsabbruch, alle 5 Min.)
function HL_abgleich(): array
{
    $lights = LA_hueAbruf('light');
    if ($lights === null) return ['fehler' => 'Bridge nicht abrufbar'];
    $map = HL_map();
    $dev = LA_hueAbruf('device');
    if ($dev !== null && HL_geraetNeu($dev)) HL_geraete($dev);            // v12: neuer Schalter/Melder in der Bridge
    $neuName = false;                                                      // v8: Name in der Hue-App geändert?
    foreach (HL_namen($lights, $dev) as $rid => $n) if (isset($map['lampen'][$rid]) && ($map['lampen'][$rid]['n'] ?? '') !== $n) { $neuName = true; break; }
    if ($neuName || HL_gruppenVeraltet($map) || count(array_diff(array_column($lights, 'id'), array_keys($map['lampen'] ?? []))) > 0) {   // neue Lampe, neuer Name, v13: alte Gruppen
        HL_einrichten($lights); $map = HL_map();
        if ($neuName) HL_raumNamen();
    }
    $n = 0;
    foreach ($lights as $l) if (isset($map['lampen'][$l['id']])) $n += HL_werte($map['lampen'][$l['id']]['v'], $l, $map['inv'], (array)($map['lampen'][$l['id']]['e'] ?? []));
    if (!empty($map['gruppen'])) foreach ((array)LA_hueAbruf('grouped_light') as $g) if (isset($map['gruppen'][$g['id'] ?? ''])) $n += HL_werte($map['gruppen'][$g['id']]['v'], $g, []);   // v5
    return ['lampen' => count($lights), 'werte' => $n];
}

// ================= Schalten (v4) =================
// Zu welcher Lampe und Rolle gehört die Variable? [Kennung, Rolle, Eintrag] oder null
function HL_ziel(int $var): ?array
{
    $m = HL_map();
    foreach ((array)($m['lampen'] ?? []) as $rid => $x) foreach ((array)$x['v'] as $rolle => $v) if ((int)$v === $var) return [(string)$rid, (string)$rolle, $x];
    foreach ((array)($m['gruppen'] ?? []) as $rid => $x) foreach ((array)$x['v'] as $rolle => $v) if ((int)$v === $var) return [(string)$rid, (string)$rolle, $x + ['gruppe' => true]];   // v5
    return null;
}
// Befehl an die Bridge für EINE geänderte Variable. null = diese Variable schaltet nichts (Modus)
function HL_befehl(string $rolle, $wert, array $x): ?array
{
    switch ($rolle) {
        case 'on':    $a = ['on' => ['on' => (bool)$wert]]; break;
        case 'bri':   $a = ['on' => ['on' => true], 'dimming' => ['brightness' => (float)max(1, min(100, (int)$wert))]]; break;
        case 'ct':    $k = (int)$wert; if (!empty($x['k'])) $k = max((int)$x['k'][0], min((int)$x['k'][1], $k));
                      $a = ['on' => ['on' => true], 'color_temperature' => ['mirek' => LA_hueMirek($k)]]; break;
        case 'farbe': $a = ['on' => ['on' => true], 'color' => ['xy' => LA_hueXy(sprintf('#%06X', (int)$wert & 0xFFFFFF))]]; break;
        case 'effekt':
            $e = ((array)($x['e'] ?? []))[(int)$wert] ?? null;
            if ($e === null) return null;
            return $e === 'no_effect' ? ['effects' => ['effect' => 'no_effect']] : ['on' => ['on' => true], 'effects' => ['effect' => $e]];
        default: return null;
    }
    $ms = LA_uebergangMs();
    $a['dynamics'] = ['duration' => max(0, $ms)];                        // auch 0 mitschicken – ohne Angabe blendet die Bridge 0,4 s
    return $a;
}
// Öffentlich: Variable einer eigenen Hue-Lampe schalten (Aktion). ['ok' => true] oder ['fehler' => Text]
// ================= v12/v14: Schalter & Melder der Bridge (vorher Skript „Eventstream einrichten“ v2–v4) =================
// Je Hue-Schalter/-Melder eine Instanz unter „Schalter & Sensoren“ (Ident LS_G_<Kennung>; im Modul „Hue Gerät“, sonst Dummy),
// Variablen nur für die Dienste, die das Gerät laut Bridge hat. Zuordnung Hue-Dienst → Variable in LS_GeraeteMap (dienste: rid → v, a, x =
// Zusatzwerte), „Ereignisse“ hält die Werte aktuell. Nichts doppelt, selbst vergebene Namen bleiben.
const HL_GERAETE_STAND = 2;                                               // v14: Zuordnung mit Zusatzwerten (x) und neuen Diensten
// Dienst → [Ident, Name, Typ, Profil, Position]; Tasten (button) kommen je Taste dazu
const HL_GERAET_FEST = ['relative_rotary' => ['Drehung', 'Drehung', 1, '', 9], 'motion' => ['Bewegung', 'Bewegung', 0, '~Motion', 10],
                       'light_level' => ['Helligkeit', 'Helligkeit', 1, '~Illumination', 11], 'temperature' => ['Temperatur', 'Temperatur', 2, '~Temperature', 12],
                       'contact' => ['Offen', 'Offen', 0, '~Window', 14], 'tamper' => ['Sabotage', 'Sabotage', 0, '~Alert', 15],
                       'device_power' => ['Batterie', 'Batterie', 1, '~Battery.100', 20], 'zigbee_connectivity' => ['Verbindung', 'Verbindung', 0, '', 21]];
// Zusatzwerte je Dienst: Name in der Zuordnung → [Ident, Name, Typ, Profil, Position, schaltbar]
const HL_GERAET_ZUSATZ = ['motion' => ['aktiv' => ['Aktiv', 'Melder aktiv', 0, '~Switch', 13, true]],
                          'device_power' => ['schwach' => ['BatterieSchwach', 'Batterie schwach', 0, '~Battery', 22, false]]];
function HL_geraeteArt(array $dev): string
{
    $t = array_column((array)($dev['services'] ?? []), 'rtype');
    if (in_array('light', $t, true) || in_array('bridge', $t, true)) return '';
    if (in_array('motion', $t, true)) return 'Bewegungsmelder';
    if (in_array('button', $t, true) || in_array('relative_rotary', $t, true)) return 'Schalter';
    return in_array('contact', $t, true) || in_array('tamper', $t, true) ? 'Sensor' : '';   // v14: z. B. Hue Secure Kontakt
}
// Gibt es in der Bridge einen Schalter/Melder, der noch nicht angelegt ist, oder ist die Zuordnung von früher?
function HL_geraetNeu(array $geraete): bool
{
    $map = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    if ((int)($map['stand'] ?? 1) < HL_GERAETE_STAND && !empty($map['geraete'])) return true;
    $bekannt = (array)($map['geraete'] ?? []);
    foreach ($geraete as $d) if (HL_geraeteArt((array)$d) !== '' && !isset($bekannt[(string)($d['id'] ?? '')])) return true;
    return false;
}
function HL_geraete(?array $geraete = null): array
{
    $daten = ['device' => $geraete ?? LA_hueAbruf('device')];
    if ($daten['device'] === null) return ['fehler' => 'Bridge nicht abrufbar'];
    foreach (array_merge(['button'], array_keys(HL_GERAET_FEST)) as $p) {
        $r = LA_hueAbruf($p);
        if ($r === null && in_array($p, ['button', 'motion', 'device_power'], true)) return ['fehler' => 'Bridge nicht abrufbar'];
        foreach ((array)$r as $x) if (!empty($x['id'])) $daten[$p][(string)$x['id']] = $x;
    }
    $kat = LA_kat('LS_Geraete');
    if (!$kat) { $kat = IPS_CreateCategory(); IPS_SetParent($kat, LA_root()); IPS_SetIdent($kat, 'LS_Geraete'); IPS_SetName($kat, 'Schalter & Sensoren'); }
    $alt = LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)');
    $map = ['stand' => HL_GERAETE_STAND, 'dienste' => [], 'geraete' => []]; $neu = 0; $werte = [];
    foreach ($daten['device'] as $dev) {
        $art = HL_geraeteArt((array)$dev);
        if ($art === '') continue;
        $dienste = [];
        foreach ((array)($dev['services'] ?? []) as $s) $dienste[(string)$s['rtype']][] = (string)$s['rid'];
        $hueName = (string)($dev['metadata']['name'] ?? $art);
        $ident = 'LS_G_' . preg_replace('/[^0-9a-f]/i', '', (string)$dev['id']);
        $inst = (int)@IPS_GetObjectIDByIdent($ident, $kat);
        if (!$inst) {
            $inst = HL_instanz($kat, $ident, $hueName, (string)$dev['id']);
            $neu++;
        } elseif (!empty(Licht_Konfig()['hue_namen']) && IPS_GetName($inst) === ($alt['geraete'][$dev['id']]['n'] ?? null) && $hueName !== IPS_GetName($inst)) IPS_SetName($inst, $hueName);   // in der Hue-App umbenannt
        $map['geraete'][(string)$dev['id']] = ['i' => $inst, 'n' => $hueName, 'a' => $art, 'p' => (string)($dev['product_data']['product_name'] ?? '')];
        foreach ($dienste['button'] ?? [] as $nr => $rid) {                // eine Text-Variable je Taste (Nummer aus metadata.control_id)
            $b = $daten['button'][$rid] ?? [];
            $n = (int)($b['metadata']['control_id'] ?? ($nr + 1));
            $vorher = (int)@IPS_GetObjectIDByIdent('Taste' . $n, $inst);
            $v = HL_variable($inst, 'Taste' . $n, 'Taste ' . $n, 3, '', $n, false);
            $map['dienste'][$rid] = ['v' => $v, 'a' => 'button'];
            $w = ER_wert('button', $b);
            if ($w !== null && !$vorher) $werte[$v] = $w;
        }
        foreach (HL_GERAET_FEST as $typ => [$vid, $vname, $vtyp, $profil, $pos]) {
            foreach ($dienste[$typ] ?? [] as $rid) {
                $v = HL_variable($inst, $vid, $vname, $vtyp, $profil, $pos, false);
                $z = ['v' => $v, 'a' => $typ];
                $d = $daten[$typ][$rid] ?? [];
                if ($typ !== 'relative_rotary' && ($w = ER_wert($typ, $d)) !== null) $werte[$v] = $w;   // Drehung: nur Ereignisse
                foreach (HL_GERAET_ZUSATZ[$typ] ?? [] as $k => [$zi, $zn, $zt, $zp, $zpos, $zs]) {
                    $z['x'][$k] = HL_variable($inst, $zi, $zn, $zt, $zp, $zpos, $zs);
                    if (array_key_exists($k, $zw = ER_zusatz($typ, $d))) $werte[$z['x'][$k]] = $zw[$k];
                }
                $map['dienste'][$rid] = $z;
                break;
            }
        }
    }
    LA_werte($werte);
    LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)', $map);
    return ['geraete' => count($map['geraete']), 'neu' => $neu];
}
// v14: Angaben der Bridge zu einer Instanz (Lampe, Schalter, Melder) für deren Seite: [Bezeichnung => Wert]. [] = nicht zuzuordnen/Bridge weg.
function HL_info(int $inst): array
{
    $rid = ''; $dev = '';
    foreach ((array)(HL_map()['lampen'] ?? []) as $r => $l) if ((int)($l['i'] ?? 0) === $inst) { $rid = (string)$r; $dev = (string)($l['d'] ?? ''); }
    foreach ((array)(LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)')['geraete'] ?? []) as $d => $g) if ((int)($g['i'] ?? 0) === $inst) $dev = (string)$d;
    if ($dev === '') return [];
    $d = LA_hueAbruf('device/' . $dev)[0] ?? null;
    if (!$d) return [];
    $p = (array)($d['product_data'] ?? []);
    $i = ['Name in der Hue-App' => (string)($d['metadata']['name'] ?? ''), 'Produkt' => (string)($p['product_name'] ?? ''),
          'Modell' => (string)($p['model_id'] ?? ''), 'Hersteller' => (string)($p['manufacturer_name'] ?? ''), 'Firmware' => (string)($p['software_version'] ?? ''),
          'Hue-zertifiziert' => isset($p['certified']) ? ($p['certified'] ? 'ja' : 'nein') : ''];
    foreach ((array)($d['services'] ?? []) as $s) {
        if (($s['rtype'] ?? '') !== 'zigbee_connectivity') continue;
        $st = (string)(LA_hueAbruf('zigbee_connectivity/' . $s['rid'])[0]['status'] ?? '');
        $i['Verbindung'] = ['connected' => 'verbunden', 'disconnected' => 'getrennt', 'connectivity_issue' => 'gestört', 'unidirectional_incoming' => 'nur empfangend'][$st] ?? $st;
    }
    $i['Geräte-Kennung'] = $dev;
    if ($rid !== '') $i['Licht-Kennung'] = $rid;
    return array_filter($i, fn($w) => $w !== '');
}

function HL_aktion(int $var, $wert): array
{
    $z = HL_ziel($var);
    if (!$z) return HL_geraetAktion($var, $wert);                         // v14: z. B. „Melder aktiv“
    [$rid, $rolle, $x] = $z;
    $a = HL_befehl($rolle, $wert, $x);
    if ($a === null) return ['fehler' => 'Diese Variable lässt sich nicht schalten.'];
    $r = LA_hueAnfrage('PUT', (!empty($x['gruppe']) ? 'grouped_light/' : 'light/') . $rid, $a);
    if (function_exists('LA_hueFunkweg') && LA_hueFunkweg($r)) return ['ok' => true, 'erreichbar' => false];   // v6: stromlos – nichts eintragen
    if (!LA_hueOk($r)) return ['fehler' => 'Hue-Bridge: ' . ($r['fehler'][0] ?? ('Antwort ' . $r['code']))];
    // gleich anzeigen – der Eventstream bestätigt kurz danach
    $v = (array)$x['v'];
    $neu = match ($rolle) { 'on' => (bool)$wert, 'ct' => HL_kelvin((int)$a['color_temperature']['mirek']), default => (int)$wert };
    LA_wert($var, $rolle === 'bri' ? (int)max(1, min(100, (int)$wert)) : $neu);
    if ($rolle !== 'on' && isset($v['on']) && !empty($a['on']['on'])) HL_setzen((int)$v['on'], true);
    if (isset($v['modus']) && in_array($rolle, ['ct', 'farbe'], true)) HL_setzen((int)$v['modus'], $rolle === 'ct' ? HL_WEISS : HL_FARBE);
    return ['ok' => true];
}

// v14: Schaltbare Variable eines Schalters/Melders (bisher nur „Melder aktiv“ → PUT motion/<Kennung> enabled)
function HL_geraetAktion(int $var, $wert): array
{
    foreach ((array)(LA_json('LS_GeraeteMap', 'Schalter & Sensoren (intern)')['dienste'] ?? []) as $rid => $z) {
        if ((int)($z['x']['aktiv'] ?? 0) !== $var) continue;
        $r = LA_hueAnfrage('PUT', 'motion/' . $rid, ['enabled' => (bool)$wert]);
        if (!LA_hueOk($r)) return ['fehler' => 'Hue-Bridge: ' . ($r['fehler'][0] ?? ('Antwort ' . $r['code']))];
        LA_wert($var, (bool)$wert);
        return ['ok' => true];
    }
    return ['fehler' => 'Diese Variable gehört zu keiner Hue-Lampe der Lichtsteuerung.'];
}
