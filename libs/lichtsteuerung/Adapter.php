<?php
// Lichtsteuerung – Adapter v40 (Bibliothek des Moduls IPSLight)
// v40 (Build 49): LA_referenzen – fremde Objekte, die die Lichtsteuerung benutzt (für RegisterReference der Kern-Instanz).
// v39: Zeit des letzten Befehls je Lampe (LS_Speicher[..]['b'], auch bei „aus“) – die Nachprüfung lässt Lampen aus, die inzwischen einen neueren
//      Befehl bekommen haben (vorher „übernimmt Befehle nicht“, wenn man kurz nach dem Einschalten wieder ausschaltete).
// v38: Licht_HueFrisch() – für die Nachprüfung An/Helligkeit eigener Hue-Lampen direkt von der Bridge (eine Anfrage für alle), nicht aus den
//      Variablen: der Eventstream liefert gebündelt bzw. bei viel Betrieb verspätet → vorher Fehlmeldungen „reagiert nicht“.
// v37: Hue-Gruppen (Nummer = alte, gelöschte Instanz-ID) gehen vor dem Objektbaum – IP-Symcon vergibt freie IDs neu (beim Nutzer: Ems-Esp-Instanz), vorher Name/Variablen der fremden Instanz.
// v36: „Aktiv“ des SSE Client nur beim Anlegen per Knopf setzen, nie danach (Forum: keinen geschlossenen Socket öffnen); Status meldet „deaktiviert“.
// v35: Store-Regeln – kein IPS_LogMessage mehr (Meldungsfenster nur über den Dienst „log“ der Kern-Instanz); Eventstream nur noch per Knopf anlegen
//      (Licht_EventstreamAnlegen), Soll-Einstellungen in LA_eventstreamSoll (auch GetConfigurationForParent), IPS_SetProperty nur noch als begründete Ausnahme.
// v34: Hue-Lampe „an“ mit Helligkeit genau 0 (tint u. a. nach weichem Aus: an, aber dunkel) gilt als aus (LA_hueBri, LA_hueDirektGet).
// v33: Übergang 0 wird als dynamics.duration 0 mitgeschickt (ohne Angabe nimmt die Bridge 0,4 s – Build 28 blendete deshalb doch weich aus)
// v32: Übergang für einen Lauf abschaltbar ($GLOBALS['LS_UEBERGANG_MS'], z. B. Melder schaltet hart aus)
// Lampen lesen/schalten (Hue über die Bridge, Govee, andere IP-Symcon-Geräte), Ablage, Struktur, Meldungen, Kopplung mit der Bridge.
// v31: nur noch Modul – Skript-Betrieb (Wurzel aus dem Skript, Skript „Konfiguration“, JSON-Variablen), Objektbaum-Betrieb (Kategorien/Links)
//      und das frühere Hue-Modul (PHUE, Lampentypen, Schalter „direkt“, Zugang über das Modul, transition-Variable) entfernt.
// v30: Hue-Schalter/-Melder sind im Modul Instanzen „Hue Gerät“ (= Modul LA_MOD_HUE_LAMPE) – Variablen schreibt nur die Instanz (LA_werte).
// v29: Ablage in der Instanz (Bibliothek 0.7) – im Modul liegen die internen Daten (Szenen, Zustand, Einstellungen …) als Attribute der
//      Kern-Instanz statt als JSON-Variablen (LA_text/LA_json über LA_ablage). Wurzel ist die Kern-Instanz selbst (Hue-Lampen, Schalter &
//      Sensoren liegen darunter). Fehlt der Eventstream (neu eingerichtet), legt ihn die Instanz nach dem Koppeln an (Dienst sseAnlegen).
// v28: Stufe A – Ablage „Struktur“ (LS_Struktur): Bereiche, Räume, Lampen, Nachtlicht/Ausnahmen/Rückkehr, Ignoriert, Hue-Räume stehen als Daten
//      in der Instanz statt als Kategorien/Links. Gleiche Nummern wie vorher (Link- bzw. Kategorie-IDs), neue ab 1 000 000. LA_daten liest
//      daraus, sobald sie aktiv ist; Namen/Reihenfolge/Eltern über LA_name/LA_pos/LA_eltern. Hue-Gruppen ohne Instanz: feste Nummer je
//      grouped_light (LS_HueLampenMap gruppen.i), geschaltet direkt über die Bridge. Speicher (JSON-Variablen) unter der Kern-Instanz.
//      Konfiguration aus den Einstellungen der Kern-Instanz, wenn es kein Skript „Konfiguration“ mehr gibt.
// v27: LA_sollMelden – beim Senden eines Befehls erfahren die Raumkacheln (Instanz „Lichtsteuerung Raum“) sofort die Zielwerte,
//      statt auf die Rückmeldung der Lampen zu warten (die je nach Lampe Sekunden dauert).
// v26: Eigene Hue-Lampen/-Gruppen können Instanzen der Module „Hue Lampe“/„Hue Gruppe“ (IPSLight) sein. Deren Variablen sind schreibgeschützt –
//      Werte immer über LA_wert/LA_werte schreiben (reicht sie per IPS_RequestAction an die Instanz weiter, sonst SetValue wie bisher).
// v25: Läuft auch im Modul IPSLight (Kern-Instanz „Lichtsteuerung“): Hauptkategorie kommt dann aus der Instanz (LA_root),
//      Dinge, die im Skript an „ihr“ Skript gebunden sind (Timer, Ereignisse, Hintergrund-Läufe), erledigt das Modul (LA_dienst).
// v24: Licht_HueNamen – Links in den Räumen, die auf eigene Hue-Lampen zeigen, heißen wie die Lampe in der Hue-App (automatisch nach
//      „Von der Bridge lesen“ und beim Abgleich von „Hue-Lampen“ ab v8, wenn sich ein Name geändert hat).
// v23: Antwort der Bridge „device … has communication issues, command … may not have effect“ (Lampe ohne Funkverbindung, z. B. stromlos)
//      gilt als angenommen (LA_hueFunkweg) – kein „Fehler beim Schalten“, kein zweiter Versuch über die Variable.
// v22: Licht_BridgeStatus meldet auch den Stand der Umstellung der Räume (umzug: aktiv, seit, lampen, gruppen).
// v21: „kein Effekt“ (Wert 0) wird bei eigenen Hue-Lampen gesendet – vorher galt 0 als „kein Effekt gewählt“ und es passierte nichts.
// v20: Eigene Hue-Lampen/-Gruppen (Skript „Hue-Lampen“ ab v5) sind vollwertige Hue-Lampen/-Gruppen: Licht_HueKennung liefert
//      Kennungen aus der eigenen Zuordnung (sonst Eigenschaften des Moduls); eigene schalten/lesen immer direkt, Effekte über ihre Variable.
// v19: Schalter „Hue direkt“ (LS_Einstellungen._hueDirekt): Hue-Lampen und -Gruppen mit EINEM Befehl direkt an die Bridge
//      (Übergang, Weißton-Bereich je Lampe, Tempo-Grenze), Zustand aus den eigenen Hue-Lampen (LS_HueLampenMap). Fehler → Modul.
// v18: Eigene Eventstream-Verbindung nutzt nach dem Koppeln Adresse und Key der eigenen Kopplung (LA_eventstreamZugang),
//      nach dem Entkoppeln wieder die des Hue-Moduls.
// v17: Eigene Kopplung mit der Hue-Bridge (Knopf an der Bridge → eigener Key in LS_Bridge), Bridge im Netz suchen;
//      Zugang in der Reihenfolge: eigene Kopplung → eigene Eventstream-Verbindung → Hue-Modul.
// v16: Meldungen (LA_meldung) – eigene Liste LS_Meldungen statt Meldungsfenster; nur Fehler gehen weiter ins Meldungsfenster.

// ================= Basis =================
// v25: Umgebung. Im Modul setzt die Kern-Instanz vor jedem Aufruf $GLOBALS['LS_ROOT'] (Hauptkategorie) und $GLOBALS['LS_DIENSTE']
// (Name => Funktion). Im Skript gibt es beides nicht – dann gilt der bisherige Weg.
function LA_modul(): bool { return isset($GLOBALS['LS_ROOT']); }
function LA_dienst(string $name, ...$args)
{
    $f = $GLOBALS['LS_DIENSTE'][$name] ?? null;
    return is_callable($f) ? $f(...$args) : null;
}
// v26: Module der Bibliothek IPSLight, deren Variablen nur die Instanz selbst schreiben darf
const LA_MOD_HUE_LAMPE = '{A907ED51-9261-4A46-98C3-0C3A58A5BE9E}';
function LA_modulInstanz(int $inst): bool
{
    return $inst > 0 && IPS_InstanceExists($inst) && in_array(IPS_GetInstance($inst)['ModuleInfo']['ModuleID'], [LA_MOD_HUE_LAMPE], true);
}
const LA_MOD_RAUM = '{0D089115-FA15-4943-B05B-2489A814FFE0}';            // v27: „Lichtsteuerung Raum“ (Raumkachel)
// v27: Zielwerte gesendeter Befehle (Lampe => Soll wie SZ_soll) an die Raumkacheln der betroffenen Räume – im Hintergrund, der Befehl wartet nicht
function LA_sollMelden(array $soll): void
{
    if (!$soll || !function_exists('IPS_GetInstanceListByModuleID') || !function_exists('IPS_ModuleExists') || !IPS_ModuleExists(LA_MOD_RAUM)) return;
    $kacheln = IPS_GetInstanceListByModuleID(LA_MOD_RAUM);
    if (!$kacheln) return;
    $kat = Licht_Katalog(); $je = [];
    foreach ($soll as $id => $s) { $r = (int)($kat[(int)$id]['raum'] ?? 0); if ($r && is_array($s) && isset($s['on'])) $je[$r][(int)$id] = $s; }
    foreach ($kacheln as $k) {
        $c = json_decode((string)@IPS_GetConfiguration($k), true);         // nicht IPS_GetProperty (scheitert je nach Lauf an der Instanz)
        $r = (int)(is_array($c) ? ($c['Raum'] ?? 0) : 0);
        if (isset($je[$r])) IPS_RunScriptText('IPS_RequestAction(' . (int)$k . ', "LS_Soll", ' . var_export(json_encode($je[$r]), true) . ');');
    }
}
// Wert in eine Variable schreiben – auch in Variablen einer Modul-Instanz (dort über die Instanz)
function LA_wert(int $v, $w): void { LA_werte([$v => $w]); }
// Mehrere Werte (Variable => Wert): je Modul-Instanz EIN Aufruf, sonst SetValue
function LA_werte(array $werte): void
{
    $je = [];
    foreach ($werte as $v => $w) {
        $v = (int)$v;
        if ($v <= 0 || !IPS_VariableExists($v)) continue;
        if (LA_dienst('wertSetzen', $v, $w) === true) continue;            // läuft gerade in genau dieser Instanz
        $p = IPS_GetParent($v);
        if (LA_modulInstanz($p)) $je[$p][IPS_GetObject($v)['ObjectIdent']] = $w;
        else SetValue($v, $w);
    }
    foreach ($je as $inst => $w) IPS_RequestAction($inst, 'LS_Werte', json_encode($w));
}
// Eigene Hue-Lampen/-Gruppen und Schalter/Melder neu einrichten (+ Namen der Räume) – Dienst der Kern-Instanz
function LA_hueEinrichten(): bool { return LA_dienst('hueEinrichten') !== null; }
// Wurzel der Lichtsteuerung = die Kern-Instanz (darunter Hue-Lampen, Schalter & Sensoren)
function LA_root(): int { return (int)($GLOBALS['LS_ROOT'] ?? 0); }
function LA_kat(string $ident): int
{
    $id = @IPS_GetObjectIDByIdent($ident, LA_root());
    if (!$id && in_array($ident, ['LS_HueLampen', 'LS_Geraete'], true)) {   // v28: vom Nutzer verschoben?
        foreach (IPS_GetCategoryList() as $c) if (IPS_GetObject($c)['ObjectIdent'] === $ident) return $c;
    }
    return $id ?: 0;
}
function Licht_Konfig(): array
{
    static $k = null;
    if ($k !== null) return $k;
    $k = [];
    if (($kern = LA_kern()) > 0) {                                        // Einstellungen der Kern-Instanz
        $c = json_decode((string)@IPS_GetConfiguration($kern), true) ?: [];
        if (array_key_exists('HueFarbkorrektur', $c)) $k['hue_farbkorrektur'] = (bool)$c['HueFarbkorrektur'];
        if (array_key_exists('HueErreichbarkeit', $c)) $k['hue_erreichbarkeit'] = (bool)$c['HueErreichbarkeit'];
        if (array_key_exists('HueBridgeSzenen', $c)) $k['hue_bridge_szenen'] = (bool)$c['HueBridgeSzenen'];
        $k['hue_namen'] = !empty($c['HueNamen']);                         // v35: Instanzen nur mit Zustimmung umbenennen (Store-Regel)
        $oh = json_decode((string)($c['OhneHausszenen'] ?? '[]'), true) ?: [];
        if ($oh) $k['ohne_hausszenen'] = array_values(array_filter(array_map(fn($x) => (int)($x['Raum'] ?? 0), $oh)));
        $gn = json_decode((string)($c['GoveeNeutral'] ?? '[]'), true) ?: [];
        foreach ($gn as $x) if ((int)($x['Lampe'] ?? 0) > 0 && trim((string)($x['Szene'] ?? '')) !== '') $k['govee_neutral'][(int)$x['Lampe']] = trim((string)$x['Szene']);
    }
    return $k;
}
// Kern-Instanz „Lichtsteuerung“ (0 = keine)
const LA_MOD_KERN = '{DCC97C77-FEB7-4E28-8FF4-C516062CA651}';
function LA_kern(): int
{
    if (!function_exists('IPS_GetInstanceListByModuleID') || !function_exists('IPS_ModuleExists') || !@IPS_ModuleExists(LA_MOD_KERN)) return 0;
    $l = IPS_GetInstanceListByModuleID(LA_MOD_KERN);
    return $l ? (int)$l[0] : 0;
}
// SSE Client der Lichtsteuerung (Ident LS_Eventstream): oben bei den I/O-Instanzen (früher unter der Kern-Instanz)
function LA_finde(string $ident): int
{
    $k = LA_kern();
    if ($k && ($id = (int)@IPS_GetObjectIDByIdent($ident, $k))) return $id;
    return (int)@IPS_GetObjectIDByIdent($ident, 0);
}

// ================= Variablen-Analyse =================
function LA_hatAktion(array $v): bool
{
    $c = $v['VariableCustomAction'] ?? 0;                  // 0 = Standardaktion, 1 = deaktiviert, sonst Skript
    if ($c > 1)  return true;
    if ($c == 1) return false;
    return ($v['VariableAction'] ?? 0) > 0;
}
function LA_profil(array $v): string
{
    return ($v['VariableCustomProfile'] ?? '') !== '' ? $v['VariableCustomProfile'] : ($v['VariableProfile'] ?? '');
}
function LA_praes(int $vid): array
{
    static $cv = [], $cc = [];
    if (isset($cv[$vid])) return $cv[$vid];
    $erg = [];
    if (function_exists('IPS_GetVariablePresentation')) {
        $p = @IPS_GetVariablePresentation($vid);
        if (is_array($p) && !empty($p['PRESENTATION'])) {
            $g = $p['PRESENTATION'];
            if (!isset($cc[$g])) {
                $d = function_exists('IPS_GetPresentation') ? @IPS_GetPresentation($g) : null;
                $cc[$g] = is_array($d) ? (string)($d['caption'] ?? '') : '';
            }
            $erg = ['cap' => $cc[$g], 'suffix' => trim((string)($p['SUFFIX'] ?? '')), 'min' => $p['MIN'] ?? null, 'max' => $p['MAX'] ?? null, 'raw' => $p];
        }
    }
    return $cv[$vid] = $erg;
}
function LA_rolle(int $vid): string
{
    $v = IPS_GetVariable($vid);
    if (!LA_hatAktion($v)) return '';
    $o = IPS_GetObject($vid);
    $pr = LA_praes($vid); $cap = $pr['cap'] ?? ''; $suf = $pr['suffix'] ?? ''; $prof = LA_profil($v);
    $typ = $v['VariableType'];
    $t = $o['ObjectIdent'] . ' ' . $o['ObjectName'] . ' ' . $prof . ' ' . $cap;
    if (preg_match('/rollladen|shutter/i', $cap)) return '';
    if (($typ === 1 || $typ === 3) && preg_match('/scene|szene|effekt|effect/i', $o['ObjectIdent'] . ' ' . $o['ObjectName'])) return 'effekt';
    if ($typ === 0) return 'schalten';
    if ($typ === 1 || $typ === 2) {
        if (stripos($prof, '~Intensity') === 0) return 'dimmen';
        if (stripos($prof, '~HexColor') === 0)  return 'farbe';
        if (stripos($prof, '~TWColor') === 0)   return 'weißton';
        $min = $pr['min'] ?? 0; $max = $pr['max'] ?? 0;
        if ($suf === 'K' || ($min >= 1000 && $max > 0 && $max <= 10000)) return 'weißton';
        if (preg_match('/farbe|colou?r/i', $cap) && !preg_match('/temp/i', $t)) return 'farbe';
        if ($suf === '%') return 'dimmen';
        if (preg_match('/kelvin|\bct\b|twcolor|farbtemp|colou?r.?temp|wei(ß|ss)ton/i', $t)) return 'weißton';
        if (preg_match('/hexcolor|colou?r|farbe|\brgb/i', $t)) return 'farbe';
        if (preg_match('/intensity|bright|helligkeit|dimm|level|\bdim\b/i', $t)) return 'dimmen';
    }
    return '';
}
function LA_system(int $id): string
{
    if (LA_eigen($id)) return 'Hue';                                      // v20: eigene Hue-Lampe/-Gruppe
    $modul = ''; $lib = '';
    if ($id > 0 && IPS_GetObject($id)['ObjectType'] === 1) {
        $mi = IPS_GetInstance($id)['ModuleInfo']; $modul = $mi['ModuleName'];
        $m = @IPS_GetModule($mi['ModuleID']);
        if (is_array($m) && !empty($m['LibraryID'])) {
            $l = @IPS_GetLibrary($m['LibraryID']);
            if (is_array($l)) $lib = ($l['Name'] ?? '') . ' ' . ($l['Author'] ?? '');
        }
    }
    if (preg_match('/hue/i', $modul)) return 'Hue';
    if (preg_match('/govee/i', $modul . ' ' . $lib . ' ' . IPS_GetLocation($id))) return 'Govee';
    return 'IPS';
}
function LA_istHueGruppe(int $id): bool
{
    if ($id > 0 && ($e = LA_eigen($id))) return $e['art'] === 'gruppe';  // v20: eigene Hue-Gruppe (v28: auch ohne Instanz)
    if ($id <= 0 || !IPS_ObjectExists($id) || IPS_GetObject($id)['ObjectType'] !== 1) return false;
    $modul = IPS_GetInstance($id)['ModuleInfo']['ModuleName'];
    return (bool)preg_match('/hue/i', $modul) && (bool)preg_match('/group/i', $modul);
}
function LA_bereich(int $vid): array
{
    $pr = LA_praes($vid);
    if (isset($pr['min'], $pr['max']) && $pr['max'] > $pr['min']) return [(float)$pr['min'], (float)$pr['max']];
    $p = LA_profil(IPS_GetVariable($vid));
    if ($p !== '' && IPS_VariableProfileExists($p)) {
        $pp = IPS_GetVariableProfile($p);
        if ($pp['MaxValue'] > $pp['MinValue']) return [(float)$pp['MinValue'], (float)$pp['MaxValue']];
    }
    return [0.0, 100.0];
}

// ================= v28: Ablage „Struktur“ (Stufe A) =================
// {aktiv, bereiche: {Nr: {n, p}}, raeume: {Nr: {n, b, p}}, lampen: {Nr: {z (Ziel), r (Raum, 0 = Neu), n, p}}, nachtlicht/ausnahmen/rueckkehr:
//  [Lampe], ignoriert: {Ziel: Name}, hueRaum: {Raum: [Gruppe]}, hueHaus: Gruppe, gruppenNr: {grouped_light: Nr}, naechste: Nr}
const LA_NR_START = 1000000;                                              // neue Nummern: nie eine Objekt-ID von IP-Symcon (5-stellig)
function LA_struktur(?array $neu = null): array
{
    if ($neu === null) return LA_json('LS_Struktur', 'Struktur (intern)');
    $r = LA_json('LS_Struktur', 'Struktur (intern)', $neu);
    LA_strukturCache(true);
    return $r;
}
function LA_neueNr(array &$s): int
{
    $n = max(LA_NR_START, (int)($s['naechste'] ?? LA_NR_START));
    $s['naechste'] = $n + 1;
    return $n;
}
// Name / Position / Eltern einer Nummer der Struktur (Bereich, Raum, Lampe) – sonst das Objekt in IP-Symcon
function LA_strukturEintrag(int $id): ?array
{
    $s = LA_strukturCache();
    foreach (['lampen' => 'l', 'raeume' => 'r', 'bereiche' => 'b'] as $teil => $art)
        if (isset($s[$teil][(string)$id])) return ['art' => $art] + (array)$s[$teil][(string)$id];
    return null;
}
function LA_strukturCache(bool $neu = false): array
{
    static $s = null;
    if ($s === null || $neu) $s = LA_struktur();
    return $s;
}
function LA_name(int $id): string
{
    if ($e = LA_strukturEintrag($id)) return (string)($e['n'] ?? '');
    if ($g = LA_eigeneGruppe($id)) return (string)($g['n'] ?? 'Hue-Gruppe');   // v37: vor dem Objektbaum (ID evtl. neu vergeben)
    return IPS_ObjectExists($id) ? IPS_GetName($id) : (string)$id;
}
// v37: Hue-Gruppe ohne Instanz. Ihre Nummer ist oft die ID der früheren (gelöschten) Gruppen-Instanz – IP-Symcon vergibt freie IDs
// neu, unter derselben Nummer kann also ein fremdes Objekt liegen. Darum bei Nummern IMMER zuerst hier fragen, dann im Objektbaum.
function LA_eigeneGruppe(int $id): ?array
{
    $e = $id > 0 ? LA_eigen($id) : null;
    return ($e && $e['art'] === 'gruppe') ? $e : null;
}
function LA_pos(int $id): int
{
    if ($e = LA_strukturEintrag($id)) return (int)($e['p'] ?? 0);
    if (LA_eigeneGruppe($id)) return 0;
    return IPS_ObjectExists($id) ? (int)IPS_GetObject($id)['ObjectPosition'] : 0;
}
// Gerät hinter einer Lampe der Lichtsteuerung (Link-Ziel bzw. Struktur „z“)
// v40: Fremde Objekte, die die Lichtsteuerung benutzt – Ziele der Lampen, Variablen übernommener Taster/Melder, Anwesenheit, Sonnenzeiten.
//      Die Kern-Instanz meldet sie als Referenz an (Referenzsuche von IP-Symcon findet dann die Lichtsteuerung). Eigene Objekte zählen nicht.
function LA_referenzen(): array
{
    $ids = [];
    foreach (array_keys((array)(LA_struktur()['lampen'] ?? [])) as $nr) $ids[] = LA_ziel((int)$nr);
    if (function_exists('AL_soll')) $ids = array_merge($ids, array_keys(AL_soll()));
    if (function_exists('AL_taster')) foreach ((array)(AL_taster()['uebernommen'] ?? []) as $t) { $ids[] = (int)($t['bewegung'] ?? 0); $ids[] = (int)($t['lux'] ?? 0); }
    $a = LA_json('LS_Automatik', 'Automatik (intern)');
    array_push($ids, (int)($a['anwesenheit'] ?? 0), (int)($a['sonne']['auf'] ?? 0), (int)($a['sonne']['unter'] ?? 0));
    $root = LA_root(); $out = [];
    foreach ($ids as $id) {
        $id = (int)$id;
        if ($id <= 0 || isset($out[$id]) || !IPS_ObjectExists($id) || LA_unter($id, $root)) continue;
        $out[$id] = true;
    }
    $out = array_keys($out); sort($out);
    return $out;
}
// Liegt das Objekt unter $root (oder ist es $root)?
function LA_unter(int $id, int $root): bool
{
    for ($i = 0; $id > 0 && $i < 50; $i++) { if ($id === $root) return true; $id = (int)IPS_GetParent($id); }
    return false;
}
function LA_ziel(int $lampe): int
{
    if ($e = LA_strukturEintrag($lampe)) return (int)($e['z'] ?? 0);
    return (IPS_ObjectExists($lampe) && IPS_GetObject($lampe)['ObjectType'] === 6) ? (int)IPS_GetLink($lampe)['TargetID'] : 0;
}
function LA_eltern(int $id): int
{
    if ($e = LA_strukturEintrag($id)) return (int)($e['art'] === 'l' ? ($e['r'] ?? 0) : ($e['art'] === 'r' ? ($e['b'] ?? 0) : 0));
    if (LA_eigeneGruppe($id)) return 0;
    return IPS_ObjectExists($id) ? IPS_GetParent($id) : 0;
}
// Katalog, Raum-Gruppen und Haus-Gruppe aus der Struktur
function LA_datenStruktur(): array
{
    $s = LA_strukturCache(true); $kat = []; $grp = [];
    foreach ((array)($s['lampen'] ?? []) as $nr => $l) {
        $r = (int)($l['r'] ?? 0); $z = (int)($l['z'] ?? 0);
        if ($r <= 0 || !isset($s['raeume'][(string)$r]) || $z <= 0) continue;   // „Neu“ gehört zu keinem Raum
        if (!IPS_ObjectExists($z) && !LA_eigen($z)) continue;
        $b = (int)($s['raeume'][(string)$r]['b'] ?? 0);
        $kat[(int)$nr] = LA_lampe((int)$nr, $z, $b ? [$b, $r] : [$r]);
    }
    foreach ((array)($s['hueRaum'] ?? []) as $r => $gs) foreach ((array)$gs as $g) if (LA_istHueGruppe((int)$g)) $grp[(int)$r][] = (int)$g;
    $haus = (int)($s['hueHaus'] ?? 0);
    return ['kat' => $kat, 'grp' => $grp, 'haus' => LA_istHueGruppe($haus) ? $haus : 0];
}
// Feste Nummer einer Hue-Gruppe (grouped_light) ohne Instanz
function LA_gruppenNr(array &$s, string $rid): int
{
    if (!isset($s['gruppenNr'][$rid])) $s['gruppenNr'][$rid] = LA_neueNr($s);
    return (int)$s['gruppenNr'][$rid];
}
// ================= Katalog (Lampen + Hue-Gruppen) =================
function LA_daten(bool $neuLaden = false): array
{
    static $d = null;
    if ($d !== null && !$neuLaden) return $d;
    $GLOBALS['LS_DATEN_STAND'] = ($GLOBALS['LS_DATEN_STAND'] ?? 0) + 1;    // v28: abhängige Zwischenspeicher (Szene_Raeume) neu
    return $d = LA_datenStruktur();
}
function Licht_Katalog(bool $neuLaden = false): array { return LA_daten($neuLaden)['kat']; }
function Licht_RaumGruppen(): array { return LA_daten()['grp']; }     // Raum-ID => [Hue-Gruppen-Instanz-IDs]
function Licht_HausGruppe(): int    { return LA_daten()['haus']; }    // Hue-Gruppe für das ganze Haus (oder 0)

function LA_lampe(int $link, int $ziel, array $pfad): array
{
    $vars = [];
    if ($e = LA_eigeneGruppe($ziel)) {                                    // v28: Hue-Gruppe ohne Instanz (nur über die Bridge); v37: auch wenn die ID neu vergeben ist
        $caps = array_values(array_intersect_key(['on' => 'schalten', 'bri' => 'dimmen', 'ct' => 'weißton', 'farbe' => 'farbe'], array_flip((array)($e['c'] ?? ['on']))));
        return ['id' => $link, 'name' => $link ? LA_name($link) : (string)($e['n'] ?? 'Hue-Gruppe'), 'ziel' => $ziel, 'typ' => 'geraet', 'sys' => 'Hue',
                'raum' => $pfad ? end($pfad) : 0, 'bereich' => $pfad[0] ?? 0, 'vars' => [], 'caps' => $caps];
    }
    if (IPS_GetObject($ziel)['ObjectType'] === 2) {
        $typ = 'kanal';
        $r = LA_rolle($ziel);
        if ($r !== '') $vars[$r] = $ziel;
        $sys = LA_system(IPS_GetParent($ziel));
    } else {
        $typ = 'geraet';
        foreach (IPS_GetChildrenIDs($ziel) as $c) {
            if (IPS_GetObject($c)['ObjectType'] !== 2) continue;
            $r = LA_rolle($c);
            if ($r !== '' && !isset($vars[$r])) $vars[$r] = $c;
        }
        $sys = LA_system($ziel);                                          // eigene Hue-Lampen haben nur Variablen, die sie können
    }
    return ['id' => $link, 'name' => $link ? LA_name($link) : IPS_GetName($ziel), 'ziel' => $ziel, 'typ' => $typ, 'sys' => $sys,
            'raum' => $pfad ? end($pfad) : 0, 'bereich' => $pfad[0] ?? 0, 'vars' => $vars, 'caps' => array_keys($vars)];
}

// ================= Umrechnung =================
function LA_inProzent(int $vid): int
{
    [$min, $max] = LA_bereich($vid);
    return (int)round((GetValue($vid) - $min) / ($max - $min) * 100);
}
function LA_ausProzent(int $vid, float $p): float
{
    [$min, $max] = LA_bereich($vid);
    return $min + max(0, min(100, $p)) / 100 * ($max - $min);
}
function LA_kelvinAusRoh(int $vid, $roh): int
{
    [, $max] = LA_bereich($vid);
    return ($max <= 1000 && $roh > 0) ? (int)round(1000000 / $roh) : (int)$roh;   // Mired -> Kelvin
}
function LA_inKelvin(int $vid): int
{
    return LA_kelvinAusRoh($vid, GetValue($vid));
}
function LA_ausKelvin(int $vid, float $k): float
{
    [$min, $max] = LA_bereich($vid);
    $w = ($max <= 1000) ? 1000000 / max(1, $k) : $k;
    return max($min, min($max, $w));
}
function LA_zerlege(int $farbe): array                    // Farbwert -> [#Farbton voll, Helligkeit %]
{
    $r = ($farbe >> 16) & 255; $g = ($farbe >> 8) & 255; $b = $farbe & 255;
    $m = max($r, $g, $b);
    if ($m === 0) return ['#000000', 0];
    $f = 255 / $m;
    return [sprintf('#%02X%02X%02X', round($r * $f), round($g * $f), round($b * $f)), (int)round($m / 255 * 100)];
}
function LA_mische(string $hex, float $bri): int          // #Farbton + Helligkeit -> Farbwert
{
    $n = hexdec(ltrim($hex, '#')); $k = max(0, min(100, $bri)) / 100;
    return ((int)round((($n >> 16) & 255) * $k) << 16) | ((int)round((($n >> 8) & 255) * $k) << 8) | (int)round(($n & 255) * $k);
}
function LA_kelvinHex(float $k): string
{
    $t = $k / 100;
    if ($t <= 66) { $r = 255; $g = 99.47 * log($t) - 161.12; $b = $t <= 19 ? 0 : 138.52 * log($t - 10) - 305.04; }
    else { $r = 329.7 * pow($t - 60, -0.1332); $g = 288.12 * pow($t - 60, -0.0755); $b = 255; }
    $c = fn($x) => (int)max(0, min(255, round($x)));
    return sprintf('#%02X%02X%02X', $c($r), $c($g), $c($b));
}
function LA_farbAbstand(string $a, string $b): int
{
    return max(array_map(fn($i) => abs(hexdec(substr($a, $i, 2)) - hexdec(substr($b, $i, 2))), [1, 3, 5]));
}

// ================= Hue-Farbtreue =================
// Das Hue-Modul (Philips HUE V2) rechnet RGB mit der Hue-„Wide-Gamut“-Matrix in xy um. Bildschirmfarben sind aber sRGB –
// dadurch werden Farben auf der Lampe zu satt und verschoben (Orange -> Rot, Gelb -> Orange, Pink -> Magenta).
// LA_hueAus() rechnet eine sRGB-Farbe so um, dass das Modul genau den richtigen xy-Farbort an die Lampe schickt.
// LA_hueEin() macht das Gegenstück für den Rückweg (Farbwert des Moduls -> sRGB für die Anzeige).
// Abschalten: in „Konfiguration“  'hue_farbkorrektur' => false
const LA_M_SRGB = [[0.4124564, 0.3575761, 0.1804375], [0.2126729, 0.7151522, 0.0721750], [0.0193339, 0.1191920, 0.9503041]];
const LA_M_HUE  = [[0.664511, 0.154324, 0.162028], [0.283881, 0.668433, 0.047685], [0.000088, 0.072310, 0.986039]];
function LA_hueKorrektur(): bool { return (bool)(Licht_Konfig()['hue_farbkorrektur'] ?? true); }
function LA_inv3(array $m): array
{
    [[$a, $b, $c], [$d, $e, $f], [$g, $h, $i]] = $m;
    $det = $a * ($e * $i - $f * $h) - $b * ($d * $i - $f * $g) + $c * ($d * $h - $e * $g);
    return [[($e * $i - $f * $h) / $det, ($c * $h - $b * $i) / $det, ($b * $f - $c * $e) / $det],
            [($f * $g - $d * $i) / $det, ($a * $i - $c * $g) / $det, ($c * $d - $a * $f) / $det],
            [($d * $h - $e * $g) / $det, ($b * $g - $a * $h) / $det, ($a * $e - $b * $d) / $det]];
}
function LA_mal3(array $m, array $v): array
{
    return [$m[0][0] * $v[0] + $m[0][1] * $v[1] + $m[0][2] * $v[2], $m[1][0] * $v[0] + $m[1][1] * $v[1] + $m[1][2] * $v[2], $m[2][0] * $v[0] + $m[2][1] * $v[1] + $m[2][2] * $v[2]];
}
// Farbe zwischen zwei RGB-Räumen umrechnen (beide mit sRGB-Gammakurve, so wie das Modul rechnet). Ergebnis: volle Helligkeit.
function LA_farbRaum(string $hex, array $von, array $nach): string
{
    $n = hexdec(ltrim($hex, '#'));
    $lin = array_map(function ($c) { $c /= 255; return $c > 0.04045 ? pow(($c + 0.055) / 1.055, 2.4) : $c / 12.92; }, [($n >> 16) & 255, ($n >> 8) & 255, $n & 255]);
    if (max($lin) <= 0) return '#000000';
    $rgb = LA_mal3(LA_inv3($nach), LA_mal3($von, $lin));
    $rgb = array_map(fn($c) => max(0.0, $c), $rgb);                       // außerhalb des Zielraums: auf den Rand
    $m = max($rgb);
    if ($m <= 0) return strtoupper($hex);
    $out = array_map(function ($c) use ($m) { $c /= $m; $c = $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow($c, 1 / 2.4) - 0.055; return (int)max(0, min(255, round($c * 255))); }, $rgb);
    return sprintf('#%02X%02X%02X', $out[0], $out[1], $out[2]);
}
function LA_hueAus(string $hex): string { return LA_hueKorrektur() ? LA_farbRaum($hex, LA_M_SRGB, LA_M_HUE) : strtoupper($hex); }
function LA_hueEin(string $hex): string { return LA_hueKorrektur() ? LA_farbRaum($hex, LA_M_HUE, LA_M_SRGB) : strtoupper($hex); }

// Weiß- oder Farbmodus bestimmen. Liefert [weiss (bool), extern (bool)]
function LA_modus(array $vars, array $sp): array
{
    $tf = IPS_GetVariable($vars['farbe'])['VariableChanged'];
    $tw = IPS_GetVariable($vars['weißton'])['VariableChanged'];
    $tl = max($tf, $tw);
    // 1. Eigenes Gedächtnis gilt, solange seitdem nichts von außen geändert wurde (5 s Puffer)
    if (isset($sp['modus'], $sp['t']) && in_array($sp['modus'], ['weiss', 'farbe'], true) && $tl <= $sp['t'] + 5) {
        return [$sp['modus'] === 'weiss', false];
    }
    // 2. Nur die Farbe wurde deutlich später geändert -> Farbmodus
    if ($tf > $tw + 2) return [false, true];
    // 3. Beide gleichzeitig geändert -> Farbvergleich (kalibriert: Warmweiß ~40, Orange ~57)
    $f = (int)GetValue($vars['farbe']);
    if ($f === 0) return [($sp['modus'] ?? 'weiss') !== 'farbe', true];
    $diff = LA_farbAbstand(LA_zerlege($f)[0], LA_kelvinHex(LA_inKelvin($vars['weißton'])));
    return [$diff <= 48, true];
}

// ================= Speicher (Ablage der Kern-Instanz) =================
// v29: Zugriff auf die Ablage der Kern-Instanz (Attribute): fn(Ident, ?Text) → Text. Läuft der Aufruf in der Kern-Instanz, setzt sie
// $GLOBALS['LS_ABLAGE'] (direkt); in anderen Instanzen (Raumkachel, Hue Lampe) und Prüfskripten über ihre Befehle LS_Ablage/LS_AblageSetzen.
// null = keine Kern-Instanz (bzw. noch nicht eingerichtet) → lesen leer, schreiben geht nicht.
function LA_ablage(): ?callable
{
    if (isset($GLOBALS['LS_ABLAGE']) && is_callable($GLOBALS['LS_ABLAGE'])) return $GLOBALS['LS_ABLAGE'];
    static $f = false;
    if ($f !== false) return $f;
    $k = LA_modul() ? LA_kern() : 0;
    if (!$k || !function_exists('LS_AblageAktiv') || !@LS_AblageAktiv($k)) return $f = null;
    return $f = function (string $ident, ?string $neu = null) use ($k): string {
        if ($neu === null) return (string)LS_Ablage($k, $ident);
        LS_AblageSetzen($k, $ident, $neu);
        return $neu;
    };
}
// v29: Text aus der Ablage (Attribut der Kern-Instanz); mit $neu schreiben (nur bei Änderung). $name nur noch zur Beschreibung.
function LA_text(string $ident, string $name, ?string $neu = null): string
{
    $a = LA_ablage();
    if ($a) return (string)$a($ident, $neu);
    return $neu ?? '';
}
function LA_json(string $ident, string $name, ?array $neu = null): array
{
    if ($neu !== null) { LA_text($ident, $name, (string)json_encode($neu)); return $neu; }
    return json_decode(LA_text($ident, $name), true) ?: [];
}
function LA_speicher(?array $neu = null): array { return LA_json('LS_Speicher', 'Speicher (intern)', $neu); }
function Licht_GruppenMitglieder(?array $neu = null): array { return LA_json('LS_HueGruppen', 'Hue-Gruppen (intern)', $neu); }

function LA_merkAus(array $soll): array
{
    $m = [];
    if (!empty($soll['effekt']))    $m += ['modus' => 'effekt', 'effekt' => $soll['effekt']];
    elseif (!empty($soll['color'])) $m += ['modus' => 'farbe', 'color' => strtoupper($soll['color'])];
    elseif (isset($soll['ct']))     $m += ['modus' => 'weiss', 'ct' => (int)$soll['ct']];
    if (isset($soll['bri'])) $m['bri'] = max(1, (int)$soll['bri']);
    return $m;
}
function LA_merke(int $lampe, array $werte): void
{
    $sp = LA_speicher();
    $sp[(string)$lampe] = array_merge($sp[(string)$lampe] ?? [], $werte, ['t' => time()]);
    LA_speicher($sp);
}
// v39: Zeit des letzten Befehls (jeder Art, auch „aus“) – für die Nachprüfung (SZ_neuerBefehl)
function LA_befehlZeit(array $lampen): void
{
    if (!$lampen) return;
    $sp = LA_speicher(); $jetzt = microtime(true);
    foreach ($lampen as $l) $sp[(string)$l] = array_merge($sp[(string)$l] ?? [], ['b' => $jetzt]);
    LA_speicher($sp);
}
function Licht_BefehlSeit(int $lampe): float { return (float)(LA_speicher()[(string)$lampe]['b'] ?? 0); }
// Für Gruppenbefehle: gesetzten Zustand bei den Mitglieds-Lampen vermerken
function Licht_Merke(int $lampe, array $soll): void
{
    LA_befehlZeit([$lampe]);
    if (($soll['on'] ?? true) === false) return;
    $m = LA_merkAus($soll);
    if ($m) LA_merke($lampe, $m);
}

// ================= Meldungen (v16) =================
// Eine Liste für alles, was die Lichtsteuerung meldet (Automatik, Schalter, Melder, Szenen, Bridge, Fehler).
// Nur Fehler gehen zusätzlich ins Meldungsfenster von IP-Symcon. Im späteren Modul: Liste als Attribut/Buffer.
// Eintrag: z = Zeit (Sekunden, mit ms), a = info|hinweis|fehler, q = Herkunft, x = Text
const LA_MELDUNGEN_MAX = 300;
function LA_meldung(string $quelle, string $text, string $art = 'info'): void
{
    if (!in_array($art, ['info', 'hinweis', 'fehler'], true)) $art = 'info';
    $ort = LA_ablage() !== null;                                          // ohne Kern-Instanz nur ins Meldungsfenster
    if ($art === 'fehler' || !$ort) LA_dienst('log', $quelle . ': ' . $text);   // v35: Meldungsfenster nur über die Kern-Instanz ($this->LogMessage), nie IPS_LogMessage
    if (!$ort) return;
    $sem = IPS_SemaphoreEnter('LS_Meldungen', 500);                     // mehrere Skripte gleichzeitig → nichts verlieren
    try {
        $m = LA_json('LS_Meldungen', 'Meldungen (intern)');
        array_unshift($m, ['z' => round(microtime(true), 3), 'a' => $art, 'q' => $quelle, 'x' => $text]);
        LA_json('LS_Meldungen', 'Meldungen (intern)', array_slice($m, 0, LA_MELDUNGEN_MAX));
    } finally {
        if ($sem) IPS_SemaphoreLeave('LS_Meldungen');
    }
}
// Neueste zuerst; optional nur bestimmte Herkunft(e)
function Licht_Meldungen(int $max = LA_MELDUNGEN_MAX, array $quellen = []): array
{
    $m = array_values(array_filter(LA_json('LS_Meldungen', 'Meldungen (intern)'), fn($e) => is_array($e) && (!$quellen || in_array($e['q'] ?? '', $quellen, true))));
    return array_slice($m, 0, max(0, $max));
}
function Licht_MeldungenLeeren(): void { LA_json('LS_Meldungen', 'Meldungen (intern)', []); }

// ================= Senden =================
function Licht_Fehler(?string $neu = null): array
{
    static $f = [];
    if ($neu !== null) $f[] = $neu;
    return $f;
}
function LA_senden(int $vid, $wert, string $sys): bool
{
    $typ  = IPS_GetVariable($vid)['VariableType'];
    $wert = match ($typ) { 0 => (bool)$wert, 1 => (int)round((float)$wert), 2 => (float)$wert, default => (string)$wert };
    if ($sys === 'Govee' && GetValue($vid) === $wert) return true;          // Govee-Limit schonen
    $ok = @RequestAction($vid, $wert);
    if ($ok === false) { $e = error_get_last(); Licht_Fehler("Variable {$vid}: " . ($e['message'] ?? 'RequestAction fehlgeschlagen')); }
    if ($sys === 'Govee') IPS_Sleep(400);
    return $ok !== false;
}

// Neutrale Govee-Szene einer Lampe (Wert der Szenen-Variable) oder null
function LA_neutral(int $lampe)
{
    static $cache = [];
    if (array_key_exists($lampe, $cache)) return $cache[$lampe];
    $name = Licht_Konfig()['govee_neutral'][$lampe] ?? null;
    if ($name === null) return $cache[$lampe] = null;
    foreach (Licht_Effekte($lampe) as $wert => $n) {
        if (mb_strtolower(trim((string)$n)) === mb_strtolower(trim((string)$name))) return $cache[$lampe] = $wert;
    }
    Licht_Fehler("Neutrale Govee-Szene „{$name}“ für Lampe {$lampe} nicht im Dropdown gefunden");
    return $cache[$lampe] = null;
}

// ================= Hue-Bridge direkt (lesen und – für Bridge-Szenen – schreiben) =================
// Adresse aus der Bridge-Instanz (Eigenschaft „Host“), App-Key aus den „Headers“ der übergeordneten Instanz
// (Eventstream-Verbindung des Moduls). Zugriff ohne Zertifikatsprüfung: Das Zertifikat der Bridge lautet auf
// ihre Bridge-ID, nicht auf die IP-Adresse. Abschaltbar in „Konfiguration“ mit 'hue_erreichbarkeit' => false.
const LA_ERREICHBAR_SEK = 10;     // so lange gilt der gelesene Verbindungsstatus
const LA_ERREICHBAR_ALT_SEK = 600;  // bei Fehlversuch: so alt darf die zuletzt gelesene Liste sein
const LA_BRIDGE_PAUSE_SEK = 60;   // so lange wird nach einem Fehlversuch nicht neu gefragt

function LA_hueKeyAusHeaders(string $h): string
{
    $j = json_decode($h, true);
    if (is_array($j)) {
        foreach ($j as $k => $e) {
            $n = is_array($e) ? (string)($e['Name'] ?? $e['name'] ?? $e['Key'] ?? $e['key'] ?? '') : (string)$k;
            $v = is_array($e) ? ($e['Value'] ?? $e['value'] ?? '') : $e;
            if (preg_match('/application.?key/i', $n) && is_string($v) && trim($v) !== '') return trim($v);
        }
    }
    return preg_match('/hue-application-key\W+([A-Za-z0-9_\-]{20,})/i', $h, $m) ? $m[1] : '';
}
// ['host' => …, 'key' => …, 'quelle' => 'eigen'] – Zugang über die eigene Kopplung (LS_Bridge). [] = keine Bridge. $neu = Zwischenspeicher leeren.
function LA_hueBridge(bool $neu = false): array
{
    static $b = null;
    if ($b !== null && !$neu) return $b;
    $e = LA_bridgeDaten();
    return $b = (!empty($e['host']) && !empty($e['key'])) ? ['host' => (string)$e['host'], 'key' => (string)$e['key'], 'quelle' => 'eigen'] : [];
}
// Headers (JSON-Liste mit Name/Value) mit anderem Key – übrige Einträge bleiben; ohne lesbare Headers eine neue Liste
function LA_headersMitKey(string $headers, string $key): string
{
    $j = json_decode($headers, true); $neu = []; $gesetzt = false;
    if (is_array($j) && array_is_list($j)) foreach ($j as $e) {
        if (!is_array($e)) continue;
        if (preg_match('/application.?key/i', (string)($e['Name'] ?? $e['name'] ?? ''))) { $e[isset($e['value']) && !isset($e['Value']) ? 'value' : 'Value'] = $key; $gesetzt = true; }
        $neu[] = $e;
    }
    if (!$gesetzt) $neu[] = ['Name' => 'hue-application-key', 'Value' => $key];
    return json_encode($neu);
}
// v35: Soll-Einstellungen des SSE Client für die eigene Kopplung (Adresse, Key, ohne Zertifikatsprüfung – das Zertifikat der Bridge lautet auf
// ihre Kennung, nicht auf die IP). Übrige Header und der Pfad einer vorhandenen Adresse bleiben. [] = nicht gekoppelt.
// Wird von der Kern-Instanz auch als GetConfigurationForParent gemeldet (IP-Symcon setzt und sperrt diese Felder beim Verbinden/Anlegen).
function LA_eventstreamSoll(int $sse = 0): array
{
    $e = LA_bridgeDaten();
    if (empty($e['host']) || empty($e['key'])) return [];
    $host = (string)$e['host']; $key = (string)$e['key'];
    $altUrl = $sse ? (string)@IPS_GetProperty($sse, 'URL') : ''; $altH = $sse ? (string)@IPS_GetProperty($sse, 'Headers') : '';
    $url = $altUrl !== '' && LA_hostAusUrl($altUrl) !== '' ? preg_replace('#^([a-z]+://)[^/]+#i', '${1}' . $host, $altUrl) : 'https://' . $host . '/eventstream/clip/v2';
    $headers = LA_hueKeyAusHeaders($altH) === $key ? $altH : LA_headersMitKey($altH, $key);
    return ['URL' => $url, 'Headers' => $headers, 'VerifyPeer' => false, 'VerifyHost' => false];   // v36: „Aktiv“ gehört dem Benutzer (nur beim Anlegen)
}
// v18/v35: SSE Client (LS_Eventstream) auf den Zugang der eigenen Kopplung bringen. Legt ihn NICHT mehr an (v35: nur per Knopf,
// Licht_EventstreamAnlegen). Ändert nur, wenn nötig (Neuverbindung dauert ein paar Sekunden). Ergebnis: 'eigen' | '' (nichts geändert/nicht möglich)
//
// BEGRÜNDETE AUSNAHME von den Store-Regeln (kein IPS_SetProperty/IPS_ApplyChanges): Die Vorgabe über GetConfigurationForParent setzt
// IP-Symcon nur beim Verbinden bzw. Anlegen des SSE Client. Nach einem neuen Koppeln mit der Bridge (neuer App-Key) oder einer neuen
// Adresse der Bridge käme der neue Zugang sonst nie beim SSE Client an – Tasten, Melder und Live-Zustände fielen aus, bis der Benutzer
// die Instanz von Hand neu verbindet. Geändert werden nur Adresse, Key und die Zertifikatsprüfung des eigenen, mit der Kern-Instanz
// verbundenen SSE Client (Ident LS_Eventstream) – und nur nach einer Aktion des Benutzers (Koppeln, Eventstream anlegen). „Aktiv“ wird nur
// beim Anlegen per Knopf gesetzt: Hat der Benutzer den SSE Client deaktiviert, bleibt er aus (kein geschlossener Socket wird geöffnet).
function LA_eventstreamZugang(bool $einschalten = false): string
{
    $sse = LA_finde('LS_Eventstream');                                      // v28: auch unter der Kern-Instanz
    if (!$sse) return '';
    $soll = LA_eventstreamSoll($sse);
    if (!$soll) return '';
    $geaendert = false;
    if ($einschalten) $soll['Active'] = true;                               // v36: nur beim Anlegen per Knopf – ein deaktivierter SSE Client bleibt sonst aus
    foreach ($soll as $k => $w) if (@IPS_GetProperty($sse, $k) !== $w) { IPS_SetProperty($sse, $k, $w); $geaendert = true; }
    if (!$geaendert) return '';
    IPS_ApplyChanges($sse);
    return 'eigen';
}
// v35: Öffentlich – Eventstream (SSE Client) anlegen, nur auf Knopfdruck in Verwaltung › Hue-Bridge › Verbindung (Store-Regel:
// neue Objekte außerhalb der Instanz nur mit Bestätigung). Vorher gekoppelt sein.
function Licht_EventstreamAnlegen(): array
{
    if (!LA_hueBridge(true)) return ['fehler' => ['Bitte zuerst mit der Bridge koppeln.']];
    if (!LA_finde('LS_Eventstream')) {
        $sse = (int)(LA_dienst('sseAnlegen') ?? 0);
        if (!$sse) return ['fehler' => ['Der Eventstream ließ sich nicht anlegen.']];
        LA_meldung('Bridge', 'Eventstream angelegt (Hue-Eventstream bei den I/O-Instanzen)');
        LA_eventstreamZugang(true);                                         // v36: neu angelegt → einmal aktivieren (Zustimmung = Knopf)
        return ['ok' => true];
    }
    LA_eventstreamZugang();
    return ['ok' => true];
}
// "https://192.168.1.20/eventstream/clip/v2" → "192.168.1.20"
function LA_hostAusUrl(string $u): string
{
    $h = preg_replace('#^[a-z]+://#i', '', rtrim(trim($u), '/'));
    return explode('/', (string)$h)[0];
}

// ================= Eigene Kopplung und Suche (v17) =================
// Gespeichert in LS_Bridge: host, key (App-Key der Lichtsteuerung), id (Kennung der Bridge), name, seit. Im Modul: Attribut.
const LA_BRIDGE_APP = 'Lichtsteuerung#IP-Symcon';
function LA_bridgeDaten(?array $neu = null): array { return LA_json('LS_Bridge', 'Hue-Bridge (intern)', $neu); }
// Nur Adressen im eigenen Netz (privat, Link-Local oder .local-Name) – die Oberfläche kann keine fremden Ziele anfragen lassen
function LA_hostErlaubt(string $h): bool
{
    if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}(\.[a-z0-9-]{1,63})*\.local$/i', $h)) return true;
    if (!filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return false;
    return !filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) || str_starts_with($h, '169.254.');
}
// Eine HTTP(S)-Anfrage an die Bridge (für Tests austauschbar). Ergebnis ['code' => HTTP-Status (0 = keine Verbindung), 'json' => …]
function LA_bridgeHttp(string $methode, string $url, ?array $inhalt = null, int $zeitMs = 3000): array
{
    if (!function_exists('curl_init')) return ['code' => 0, 'json' => null];
    $c = curl_init($url);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_CONNECTTIMEOUT_MS => min(1500, $zeitMs),
            CURLOPT_TIMEOUT_MS => $zeitMs, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0];
    if ($inhalt !== null) { $opt[CURLOPT_POSTFIELDS] = json_encode($inhalt); $opt[CURLOPT_HTTPHEADER] = ['Content-Type: application/json']; }
    curl_setopt_array($c, $opt);
    $a = curl_exec($c);
    return ['code' => $a === false ? 0 : (int)curl_getinfo($c, CURLINFO_HTTP_CODE), 'json' => is_string($a) ? json_decode($a, true) : null];
}
// Steckbrief einer Bridge ohne Key (/api/0/config): ['host','id','name','modell'] oder null, wenn dort keine Hue-Bridge antwortet
function LA_bridgeSteckbrief(string $host): ?array
{
    $r = LA_bridgeHttp('GET', 'https://' . $host . '/api/0/config', null, 2500);
    $j = $r['json'];
    if ($r['code'] !== 200 || !is_array($j) || empty($j['bridgeid'])) return null;
    return ['host' => $host, 'id' => strtoupper((string)$j['bridgeid']), 'name' => (string)($j['name'] ?? 'Hue Bridge'), 'modell' => (string)($j['modelid'] ?? '')];
}
// Viele Adressen gleichzeitig nach einer Hue-Bridge fragen (für Tests austauschbar) → Liste der antwortenden Adressen
function LA_bridgeScan(array $hosts): array
{
    if (!function_exists('curl_multi_init')) return [];
    $treffer = [];
    foreach (array_chunk($hosts, 64) as $teil) {
        $mh = curl_multi_init(); $hs = [];
        foreach ($teil as $h) {
            $c = curl_init('https://' . $h . '/api/0/config');                // https: neuere Bridges leiten http um
            curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 700, CURLOPT_TIMEOUT_MS => 2000,
                                   CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
            curl_multi_add_handle($mh, $c); $hs[$h] = $c;
        }
        do { $st = curl_multi_exec($mh, $laeuft); if ($laeuft) curl_multi_select($mh, 0.2); } while ($laeuft && $st === CURLM_OK);
        foreach ($hs as $h => $c) {
            $j = json_decode((string)curl_multi_getcontent($c), true);
            if (is_array($j) && !empty($j['bridgeid'])) $treffer[] = $h;
            curl_multi_remove_handle($mh, $c);
        }
        curl_multi_close($mh);
    }
    return $treffer;
}
// Alle IPv4-Adressen in einem Wert (beliebig verschachtelt) – für Antworten, deren Aufbau nicht genau bekannt ist
function LA_ipsIn($w): array
{
    $ips = [];
    if (is_array($w)) { foreach ($w as $x) $ips = array_merge($ips, LA_ipsIn($x)); }
    elseif (is_string($w) && preg_match_all('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $w, $m)) $ips = $m[0];
    return array_values(array_unique(array_filter($ips, fn($i) => (bool)filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))));
}
// Gerätesuche von IP-Symcon (DNS-SD / mDNS, Dienst _hue._tcp) – nur wenn es die Instanz und die Befehle gibt
function LA_bridgeDnsSd(): array
{
    if (!function_exists('ZC_QueryServiceType')) return [];
    $zc = 0;
    foreach (IPS_GetInstanceList() as $i) if (preg_match('/dns.?sd/i', (string)IPS_GetInstance($i)['ModuleInfo']['ModuleName'])) { $zc = $i; break; }
    if (!$zc) return [];
    $ips = [];
    try {
        foreach ((array)@ZC_QueryServiceType($zc, '_hue._tcp', '') as $d) {
            $ips = array_merge($ips, LA_ipsIn($d));
            $name = is_array($d) ? (string)($d['Name'] ?? $d['name'] ?? '') : '';
            if ($name !== '' && function_exists('ZC_QueryService')) $ips = array_merge($ips, LA_ipsIn(@ZC_QueryService($zc, $name, '_hue._tcp', '')));
        }
    } catch (Throwable $e) { return []; }
    return array_values(array_unique($ips));
}
// Eigene private IPv4-Adressen (für den Suchlauf im eigenen Netz)
function LA_eigeneIps(): array
{
    $q = [];
    if (function_exists('Sys_GetNetworkInfo')) { try { $q = array_merge($q, LA_ipsIn(@Sys_GetNetworkInfo())); } catch (Throwable $e) {} }
    $q = array_merge($q, LA_ipsIn((string)($_SERVER['SERVER_ADDR'] ?? '')), LA_ipsIn((string)@gethostbyname((string)gethostname())));
    return array_values(array_unique(array_filter($q, fn($i) => LA_hostErlaubt($i) && !str_starts_with($i, '169.254.') && !preg_match('/\.(0|255)$/', $i))));
}
// Öffentlich: Bridges im eigenen Netz finden. Bekannte Adressen → Gerätesuche (DNS-SD) → Suchlauf im /24-Netz.
// Liste ['host','id','name','modell','wie' => bekannt|dnssd|suchlauf]; je Bridge-Kennung ein Eintrag.
function Licht_BridgeSuchen(bool $suchlauf = true): array
{
    $kand = [];
    $b = LA_hueBridge(true);
    if ($b) $kand[$b['host']] = 'bekannt';
    $e = LA_bridgeDaten(); if (!empty($e['host'])) $kand[(string)$e['host']] = 'bekannt';
    foreach (LA_bridgeDnsSd() as $h) $kand[$h] = $kand[$h] ?? 'dnssd';
    $gef = [];
    foreach ($kand as $h => $wie) if (LA_hostErlaubt($h) && ($s = LA_bridgeSteckbrief($h))) $gef[$s['id']] = $s + ['wie' => $wie];
    if ($suchlauf && !$gef) {
        $netz = [];
        foreach (LA_eigeneIps() as $ip) { $p = explode('.', $ip); for ($n = 1; $n < 255; $n++) $netz["{$p[0]}.{$p[1]}.{$p[2]}.{$n}"] = true; }
        foreach (array_slice(LA_bridgeScan(array_keys($netz)), 0, 5) as $h) if ($s = LA_bridgeSteckbrief($h)) $gef[$s['id']] = $gef[$s['id']] ?? ($s + ['wie' => 'suchlauf']);
    }
    return array_values($gef);
}
// Öffentlich: EIN Kopplungsversuch. Solange der Knopf an der Bridge nicht gedrückt ist: ['warten' => true].
// Erfolg: eigener Key gespeichert, ['ok' => true, 'name', 'id', 'lampen']. Die Oberfläche wiederholt den Versuch bis zu 30 s.
function Licht_BridgeKoppeln(string $host): array
{
    $host = trim($host);
    if (!LA_hostErlaubt($host)) return ['fehler' => ['Bitte eine Adresse im eigenen Netz eintragen (z. B. 192.168.1.20).']];
    $s = LA_bridgeSteckbrief($host);
    if (!$s) return ['fehler' => ["Unter {$host} antwortet keine Hue-Bridge."]];
    $r = LA_bridgeHttp('POST', 'https://' . $host . '/api', ['devicetype' => LA_BRIDGE_APP, 'generateclientkey' => true], 4000);
    $e = is_array($r['json']) ? ($r['json'][0] ?? []) : [];
    if ((int)($e['error']['type'] ?? 0) === 101) return ['warten' => true];
    $key = (string)($e['success']['username'] ?? '');
    if ($r['code'] !== 200 || $key === '') return ['fehler' => ['Kopplung fehlgeschlagen: ' . (string)($e['error']['description'] ?? ('Antwort ' . $r['code']))]];
    $alt = LA_bridgeDaten();
    LA_bridgeDaten(['host' => $host, 'key' => $key, 'id' => $s['id'], 'name' => $s['name'], 'seit' => time()]);
    LA_hueBridge(true);
    $t = Licht_BridgeTesten();
    if (empty($t['ok'])) {                                                // neuer Key klappt nicht → alten Stand behalten
        LA_bridgeDaten($alt); LA_hueBridge(true);
        return ['fehler' => ['Gekoppelt, aber der Test mit dem neuen Key schlug fehl – es bleibt beim bisherigen Zugang.']];
    }
    $es = LA_eventstreamZugang();                                         // v18: Eventstream auch auf den eigenen Key
    LA_meldung('Bridge', "Eigene Kopplung eingerichtet ({$s['name']})" . ($es === 'eigen' ? ' – Eventstream nutzt jetzt den eigenen Key' : (LA_finde('LS_Eventstream') ? '' : ' – Eventstream noch anlegen (Verwaltung › Hue-Bridge › Verbindung)')));
    return ['ok' => true, 'eventstream' => $es === 'eigen', 'name' => $s['name'], 'id' => substr($s['id'], -4), 'lampen' => $t['lampen'], 'ms' => $t['ms']];
}
// Öffentlich: Zugang prüfen (eine lesende Anfrage) → ['ok', 'ms', 'lampen', 'quelle'] oder ['fehler']
function Licht_BridgeTesten(): array
{
    $b = LA_hueBridge(true);
    if (!$b) return ['fehler' => ['Keine Bridge eingerichtet.']];
    $t = microtime(true);
    $r = LA_hueAnfrage('GET', 'light');
    if (!LA_hueOk($r)) return ['fehler' => ['Bridge nicht erreichbar oder Key ungültig' . ($r['fehler'] ? ': ' . $r['fehler'][0] : '') . '.'], 'quelle' => $b['quelle']];
    return ['ok' => true, 'ms' => (int)round((microtime(true) - $t) * 1000), 'lampen' => count($r['daten']), 'quelle' => $b['quelle']];
}
// Öffentlich: eigene Kopplung vergessen (der Key bleibt in der Bridge eingetragen) → keine Verbindung zur Bridge, bis neu gekoppelt
function Licht_BridgeEntkoppeln(): array
{
    LA_bridgeDaten([]); LA_hueBridge(true);
    LA_meldung('Bridge', 'Kopplung mit der Hue-Bridge entfernt – bitte neu koppeln');
    return ['ok' => true];
}
// Öffentlich: Stand für die Oberfläche (ohne Key, Kennung nur gekürzt, keine Anfrage an die Bridge)
function Licht_BridgeStatus(): array
{
    $b = LA_hueBridge(); $e = LA_bridgeDaten();
    return ['quelle' => $b['quelle'] ?? '', 'host' => (string)($b['host'] ?? ''), 'eigen' => !empty($e['key']),
            'hueLampen' => count((array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? [])),
            'name' => (string)($e['name'] ?? ''), 'id' => !empty($e['id']) ? substr((string)$e['id'], -4) : '', 'seit' => (int)($e['seit'] ?? 0),
            'eventstream' => LA_finde('LS_Eventstream') > 0,
            'eventstreamAktiv' => ($sse = LA_finde('LS_Eventstream')) ? (bool)@IPS_GetProperty($sse, 'Active') : null];   // v36: vom Benutzer deaktiviert?                // v35: fehlt er, bietet die Oberfläche „Eventstream anlegen“ an
}
// Anfrage an die CLIP API v2 (GET, POST, PUT, DELETE). Ergebnis: ['code' => HTTP-Status (0 = keine Verbindung),
// 'daten' => data[], 'fehler' => [Texte]]. Achtung: Anlegen (POST) antwortet mit 201, nicht 200 → LA_hueOk() verwenden.
function LA_hueAnfrage(string $methode, string $pfad, ?array $inhalt = null): array
{
    $b = LA_hueBridge();
    if ($b && isset($GLOBALS['LS_TEST_BRIDGE'])) return ($GLOBALS['LS_TEST_BRIDGE'])($methode, $pfad, $inhalt);   // v29: Prüfstände (Bridge-Attrappe)
    if (!$b || !function_exists('curl_init')) return ['code' => 0, 'daten' => [], 'fehler' => ['keine Bridge eingerichtet']];
    $c = curl_init('https://' . $b['host'] . '/clip/v2/resource/' . $pfad);
    $kopf = ['hue-application-key: ' . $b['key']];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0];
    if ($inhalt !== null) { $opt[CURLOPT_POSTFIELDS] = json_encode($inhalt); $kopf[] = 'Content-Type: application/json'; }
    $opt[CURLOPT_HTTPHEADER] = $kopf;
    curl_setopt_array($c, $opt);
    $a = curl_exec($c);
    $code = $a === false ? 0 : (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $j = is_string($a) ? json_decode($a, true) : null;
    $fehler = $a === false ? [curl_error($c)] : array_map(fn($e) => (string)($e['description'] ?? '?'), (array)($j['errors'] ?? []));
    return ['code' => $code, 'daten' => is_array($j['data'] ?? null) ? $j['data'] : [], 'fehler' => $fehler];
}
// Erfolg = 2xx UND keine Fehlermeldung der Bridge
function LA_hueOk(array $r): bool { return $r['code'] >= 200 && $r['code'] < 300 && !$r['fehler']; }
// v23: Bridge hat den Befehl angenommen, meldet aber nur, dass die Lampe gerade keine Funkverbindung hat (stromlos?).
// Das ist kein Fehler der Lichtsteuerung: die Lampe gilt laut Bridge ohnehin als „nicht erreichbar“ (zigbee_connectivity).
function LA_hueFunkweg(array $r): bool
{
    if ($r['code'] < 200 || $r['code'] >= 300 || !$r['fehler']) return false;
    foreach ($r['fehler'] as $t) if (stripos((string)$t, 'communication issues') === false) return false;
    return true;
}
// Lesender Abruf über die ALTE Schnittstelle (v1): https://<bridge>/api/<key>/<pfad>, z. B. 'rules', 'sensors', 'scenes'.
// Nötig, weil iConnectHue seine Schalter-/Melder-Logik als v1-Regeln anlegt. null = nicht erreichbar/Fehler.
function LA_hueV1(string $pfad): ?array
{
    $b = LA_hueBridge();
    if (!$b || !function_exists('curl_init')) return null;
    $c = curl_init('https://' . $b['host'] . '/api/' . $b['key'] . '/' . $pfad);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 6,
                           CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
    $a = curl_exec($c);
    if ($a === false || (int)curl_getinfo($c, CURLINFO_HTTP_CODE) !== 200) return null;
    $j = json_decode($a, true);
    return (is_array($j) && !isset($j[0]['error'])) ? $j : null;
}
// Lesender Abruf einer Ressource (z. B. 'zigbee_connectivity'). null = Bridge nicht erreichbar/Fehler.
function LA_hueAbruf(string $pfad): ?array
{
    $r = LA_hueAnfrage('GET', $pfad);
    return LA_hueOk($r) ? $r['daten'] : null;
}
// Farbe (#RRGGBB) als Hue-Farbort xy. Rechnet wie der bisherige Weg über das Modul: mit Farbtreue-Korrektur
// (Standard) der echte sRGB-Farbort, ohne Korrektur mit der Wide-Gamut-Matrix des Moduls. Die Bridge begrenzt
// selbst auf den Farbraum der Lampe.
function LA_hueXy(string $hex): array
{
    $n = hexdec(ltrim($hex, '#'));
    $lin = array_map(function ($c) { $c /= 255; return $c > 0.04045 ? pow(($c + 0.055) / 1.055, 2.4) : $c / 12.92; }, [($n >> 16) & 255, ($n >> 8) & 255, $n & 255]);
    [$x, $y, $z] = LA_mal3(LA_hueKorrektur() ? LA_M_SRGB : LA_M_HUE, $lin);
    $s = $x + $y + $z;
    if ($s <= 0) return ['x' => 0.3127, 'y' => 0.329];                     // Schwarz: Weißpunkt
    return ['x' => round($x / $s, 4), 'y' => round($y / $s, 4)];
}
// Weißton in Kelvin → Mired (Hue: 153 = 6500 K … 500 = 2000 K)
function LA_hueMirek(int $kelvin): int
{
    return max(153, min(500, (int)round(1000000 / max(1, $kelvin))));
}
// Geräte-IDs der Hue-Geräte ohne Verbindung (laut Bridge, z. B. stromlos). null = keine Information.
// Zwischengespeichert in LS_Erreichbar, damit nicht jede Abfrage der Oberfläche (alle 3 s) zur Bridge geht.
function LA_hueOhneVerbindung(): ?array
{
    static $fertig = false, $weg = null;
    if ($fertig) return $weg;
    $fertig = true;
    if (!(Licht_Konfig()['hue_erreichbarkeit'] ?? true) || !LA_hueBridge()) return $weg = null;
    $s = LA_json('LS_Erreichbar', 'Erreichbarkeit (intern)');
    $bis = (int)($s['bis'] ?? 0);
    if ($bis > time() && $bis <= time() + LA_BRIDGE_PAUSE_SEK) return $weg = (isset($s['weg']) && is_array($s['weg']) ? $s['weg'] : null);
    $daten = LA_hueAbruf('zigbee_connectivity');
    if ($daten === null) {
        // v14: Fehlversuch – die zuletzt gelesene Liste weiter nutzen (höchstens 10 Min. alt). Sonst würden stromlose Lampen
        // eine Minute lang mit ihrem letzten Bridge-Zustand („an“) angezeigt.
        $stand = (int)($s['stand'] ?? 0);
        $alt = (isset($s['weg']) && is_array($s['weg']) && time() - $stand <= LA_ERREICHBAR_ALT_SEK) ? $s['weg'] : null;
        LA_json('LS_Erreichbar', 'Erreichbarkeit (intern)', ['bis' => time() + LA_BRIDGE_PAUSE_SEK, 'weg' => $alt, 'stand' => $stand, 'fehl' => time()]);
        return $weg = $alt;
    }
    $weg = [];
    foreach ($daten as $z) {
        $d = (string)($z['owner']['rid'] ?? '');
        if ($d !== '' && ($z['status'] ?? 'connected') !== 'connected') $weg[] = $d;
    }
    LA_json('LS_Erreichbar', 'Erreichbarkeit (intern)', ['bis' => time() + LA_ERREICHBAR_SEK, 'weg' => $weg, 'stand' => time()]);
    return $weg;
}
// Hat die Hue-Lampe (Instanz) Verbindung? false = nein, true = ja, null = unbekannt
function LA_hueErreichbar(int $inst): ?bool
{
    $weg = LA_hueOhneVerbindung();
    if ($weg === null) return null;
    $d = Licht_HueKennung($inst)['device'];                                // v20: auch eigene Lampen
    return $d === '' ? null : !in_array($d, $weg, true);
}

// ================= Eigene Hue-Lampen und -Gruppen (v20) =================
// Instanz → ['art' => lampe|gruppe, 'rid', 'd' (Gerät), 'k' (Weißton-Bereich), 'e' (Effekte), 'raum' (Raum/Zone), 'lampen'] oder null
function LA_eigen(int $inst, bool $neu = false): ?array
{
    static $idx = null;
    if ($idx === null || $neu) {
        $idx = []; $m = LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)');
        foreach ((array)($m['lampen'] ?? []) as $rid => $x) if (!empty($x['i'])) $idx[(int)$x['i']] = ['art' => 'lampe', 'rid' => (string)$rid] + $x;
        foreach ((array)($m['gruppen'] ?? []) as $rid => $x) if (!empty($x['i'])) $idx[(int)$x['i']] = ['art' => 'gruppe', 'rid' => (string)$rid] + $x;
    }
    return $idx[$inst] ?? null;
}
// Öffentlich: Kennungen einer eigenen Hue-Lampe/-Gruppe. rid = light bzw. grouped_light, device = Gerät, raum = Bridge-Raum/-Zone (Gruppen).
// Leere Texte, wenn es keine eigene Hue-Lampe/-Gruppe ist.
function Licht_HueKennung(int $inst): array
{
    $e = LA_eigen($inst);
    if (!$e) return ['eigen' => false, 'gruppe' => false, 'rid' => '', 'device' => '', 'raum' => ''];
    return $e['art'] === 'gruppe'
        ? ['eigen' => true, 'gruppe' => true, 'rid' => $e['rid'], 'device' => '', 'raum' => (string)($e['raum'] ?? '')]
        : ['eigen' => true, 'gruppe' => false, 'rid' => $e['rid'], 'device' => (string)($e['d'] ?? ''), 'raum' => ''];
}

// ================= Namen wie in der Hue-App (v24) =================
// Die Hue-App ist die Hauptstelle für Namen: Links unter „Räume“ (auch „Neu“), die auf eine eigene Hue-Lampe zeigen, bekommen ihren Namen
// (LS_HueLampenMap → n, von „Hue-Lampen“ aus dem Gerätenamen gelesen). Ergebnis: ['alt' => 'neu', …] der umbenannten Links.
function Licht_HueNamen(): array
{
    $map = (array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? []);
    if (!$map) return [];
    LA_eigen(0, true); $s = LA_struktur(); $erg = [];
    foreach ((array)$s['lampen'] as $nr => $l) {
        $e = LA_eigen((int)($l['z'] ?? 0));
        if (!$e || $e['art'] !== 'lampe') continue;
        $soll = trim((string)($map[$e['rid']]['n'] ?? '')); $ist = (string)($l['n'] ?? '');
        if ($soll !== '' && trim($ist) !== $soll) { $s['lampen'][$nr]['n'] = $soll; $erg[$ist] = $soll; }
    }
    if ($erg) { LA_struktur($s); LA_daten(true); LA_meldung('Bridge', 'Namen aus der Hue-App übernommen: ' . implode(', ', array_map(fn($a, $n) => "„{$a}“ → „{$n}“", array_keys($erg), $erg))); }
    return $erg;
}

// ================= Hue über die Bridge (v19) =================
// Eigene Hue-Lampen und -Gruppen gehen mit EINEM Befehl direkt an die Bridge (Übergang, Weißton-Bereich je Lampe, Tempo-Grenze).
// Eigene Hue-Lampe zur Bridge-Kennung: ['v' => Variablen, 'k' => [min K, max K]] oder null
function LA_hueEigene(string $rid): ?array
{
    static $map = null;
    if ($map === null) $map = (array)(LA_json('LS_HueLampenMap', 'Hue-Lampen (intern)')['lampen'] ?? []);
    return $rid !== '' && isset($map[$rid]['v']) ? $map[$rid] : null;
}
// Tempo-Grenze der Bridge: ~10 Lampenbefehle/s, 1 Gruppenbefehl/s
function LA_hueTakt(bool $gruppe): void
{
    static $zuletzt = ['l' => 0.0, 'g' => 0.0];
    $k = $gruppe ? 'g' : 'l'; $min = $gruppe ? 1.0 : 0.1;
    $warte = $zuletzt[$k] + $min - microtime(true);
    if ($warte > 0) IPS_Sleep((int)ceil($warte * 1000));
    $zuletzt[$k] = microtime(true);
}
// Inhalt des Befehls (on, dimming, color/color_temperature, dynamics) für Lampe oder Gruppe
function LA_hueBefehl(array $l, array $soll, ?array $kBereich): array
{
    $an = (bool)($soll['on'] ?? true); $caps = (array)($l['caps'] ?? []);
    $a = ['on' => ['on' => $an]];
    if ($an) {
        if (isset($soll['bri']) && in_array('dimmen', $caps, true)) $a['dimming'] = ['brightness' => (float)max(1, min(100, (float)$soll['bri']))];
        if (!empty($soll['color']) && in_array('farbe', $caps, true)) $a['color'] = ['xy' => LA_hueXy((string)$soll['color'])];
        elseif (isset($soll['ct']) && in_array('weißton', $caps, true)) {
            $k = (int)$soll['ct'];
            if ($kBereich) $k = max((int)$kBereich[0], min((int)$kBereich[1], $k));
            $a['color_temperature'] = ['mirek' => LA_hueMirek($k)];
        }
    }
    $ms = LA_uebergangMs();
    $a['dynamics'] = ['duration' => max(0, $ms)];                        // auch 0 mitschicken – ohne Angabe blendet die Bridge 0,4 s
    return $a;
}
// Direkt schalten. null = geht nicht direkt (Effekt, keine eigene Hue-Lampe) → über die Variablen; true/false = Ergebnis
function LA_hueDirektSet(array $l, array $soll): ?bool
{
    static $weg = false, $gemeldet = false;                               // nach Verbindungsfehler im selben Lauf nicht weiter versuchen
    if ($weg || ($l['sys'] ?? '') !== 'Hue' || (isset($soll['effekt']) && $soll['effekt'] !== '') || !LA_hueBridge()) return null;   // Effekte: über die Variable
    if (!LA_eigen((int)$l['ziel'])) return null;
    $kn = Licht_HueKennung((int)$l['ziel']);
    $gruppe = $kn['gruppe']; $rid = $kn['rid'];
    if ($rid === '') return null;
    $eig = $gruppe ? null : LA_hueEigene($rid);
    LA_hueTakt($gruppe);
    $r = LA_hueAnfrage('PUT', ($gruppe ? 'grouped_light/' : 'light/') . $rid, LA_hueBefehl($l, $soll, $eig['k'] ?? null));
    if (LA_hueOk($r) || LA_hueFunkweg($r)) return true;         // v23: Lampe ohne Verbindung – kein Fehler, kein zweiter Versuch
    if ($r['code'] === 0) $weg = true;
    if (!$gemeldet) {
        $gemeldet = true;
        LA_meldung('Bridge', 'Befehl an „' . ($l['name'] ?? '?') . '“ fehlgeschlagen – zweiter Versuch über die Variablen' . ($r['fehler'] ? ': ' . $r['fehler'][0] : ''), 'hinweis');
    }
    return false;
}
// v38: An/Helligkeit aller Hue-Lampen EINMAL direkt von der Bridge lesen; danach liefert Licht_Get diese Werte (bis zum nächsten Aufruf bzw.
// Licht_HueFrisch(false)). Schlägt die Anfrage fehl, gilt wieder der Stand der Variablen. Gibt zurück, ob frische Werte da sind.
function Licht_HueFrisch(bool $an = true): bool
{
    unset($GLOBALS['LS_HUE_FRISCH']);
    if (!$an || !LA_hueBridge()) return false;
    $r = LA_hueAbruf('light');
    if (!is_array($r)) return false;
    $f = [];
    foreach ($r as $l) {
        if (empty($l['id'])) continue;
        $f[(string)$l['id']] = ['on' => !empty($l['on']['on']), 'bri' => isset($l['dimming']['brightness']) ? LA_hueBri((float)$l['dimming']['brightness']) : null];
    }
    $GLOBALS['LS_HUE_FRISCH'] = $f;
    return true;
}
// Zustand einer Hue-Lampe aus ihrer Instanz „Hue Gerät“ oder null (keine eigene Hue-Lampe)
// v34: Helligkeit der Bridge (0–100, Kommazahl) → Variable. Echte 0 bleibt 0 (Hue-Lampen melden nie genau 0, ihre kleinste Stufe liegt
// darüber); alles andere mindestens 1 %. Fremdlampen wie tint stehen nach einem weichen Aus oft auf „an, Helligkeit 0“ – dunkel.
function LA_hueBri(float $b): int { return $b <= 0.01 ? 0 : (int)max(1, round($b)); }
function LA_hueDirektGet(array $l, array $sp): ?array
{
    if (!LA_eigen((int)$l['ziel'])) return null;
    $kn = Licht_HueKennung((int)$l['ziel']);
    $x = LA_hueEigene($kn['rid']);
    if (!$x) return null;
    $v = $x['v']; $ok = fn($k) => isset($v[$k]) && IPS_VariableExists((int)$v[$k]);
    if (!$ok('on')) return null;
    $st = ['on' => (bool)GetValue((int)$v['on']), 'bri' => $ok('bri') ? (int)GetValue((int)$v['bri']) : null, 'modus' => null, 'ct' => null, 'color' => null,
           'effekt' => null, 'extern' => false, 'erreichbar' => null];
    $fr = $GLOBALS['LS_HUE_FRISCH'][$kn['rid']] ?? null;                   // v38: frisch von der Bridge (Nachprüfung)
    if ($fr) { $st['on'] = $fr['on']; if ($fr['bri'] !== null) $st['bri'] = $fr['bri']; }
    if ($st['on'] && $st['bri'] === 0) $st['on'] = false;                // v34: an mit Helligkeit 0 = dunkel → aus
    $weiss = $ok('modus') ? (int)GetValue((int)$v['modus']) === 0 : ($ok('ct') && !$ok('farbe'));
    if ($ok('farbe') && !$weiss) { $st['modus'] = 'farbe'; $st['color'] = sprintf('#%06X', (int)GetValue((int)$v['farbe'])); }
    elseif ($ok('ct')) { $st['modus'] = 'weiss'; $st['ct'] = (int)GetValue((int)$v['ct']); }
    elseif ($st['on']) $st['modus'] = 'weiss';
    if ($ok('effekt') && ($e = (int)GetValue((int)$v['effekt'])) > 0) { $st['effekt'] = $e; if ($st['on']) $st['modus'] = 'effekt'; }   // v20
    // „von außen geändert“: Modus anders als zuletzt gesendet und danach geändert (z. B. in der Hue-App)
    if ($ok('modus') && isset($sp['modus'], $sp['t']) && in_array($sp['modus'], ['weiss', 'farbe'], true) && $sp['modus'] !== $st['modus']
        && (int)IPS_GetVariable((int)$v['modus'])['VariableChanged'] > (int)$sp['t'] + 5) $st['extern'] = true;
    return $st;
}

// ================= Öffentliche Funktionen =================
// Liefert: on, bri (%), modus (weiss|farbe|effekt|null), ct (K), color (#RRGGBB), effekt, extern
// Farbwert einer Geräte-Variable lesen: volle Helligkeit, bei Hue in sRGB zurückgerechnet
function LA_farbeLesen(int $f, string $sys): string
{
    $hex = LA_zerlege($f)[0];
    return $sys === 'Hue' ? LA_hueEin($hex) : $hex;
}
function Licht_Get(int $lampe): array
{
    $l = Licht_Katalog()[$lampe] ?? null;
    if (!$l) return [];
    $v  = $l['vars'];
    $sp = LA_speicher()[(string)$lampe] ?? [];
    // erreichbar: false = keine Verbindung (derzeit nur Hue, laut Bridge), sonst null (unbekannt/egal)
    $st = ['on' => false, 'bri' => null, 'modus' => null, 'ct' => null, 'color' => null, 'effekt' => null, 'extern' => false, 'erreichbar' => null];

    if ($l['typ'] === 'kanal') {
        if (isset($v['dimmen'])) {
            $st['bri'] = LA_inProzent($v['dimmen']); $st['on'] = $st['bri'] > 0; $st['modus'] = 'weiss';
        } elseif (isset($v['farbe'])) {
            [$st['color'], $st['bri']] = LA_zerlege((int)GetValue($v['farbe']));
            $st['on'] = $st['bri'] > 0; $st['modus'] = 'farbe';
            if (!$st['on']) $st['color'] = $sp['color'] ?? null;
        }
        return $st;
    }

    if ($l['sys'] === 'Hue' && ($d = LA_hueDirektGet($l, $sp)) !== null) {     // v19: Zustand aus der eigenen Hue-Lampe
        if (LA_hueErreichbar($l['ziel']) === false) { $d['on'] = false; $d['erreichbar'] = false; }
        return $d;
    }
    if (isset($v['schalten'])) $st['on'] = (bool)GetValue($v['schalten']);
    if (isset($v['dimmen'])) {
        $st['bri'] = LA_inProzent($v['dimmen']);
        if (isset($v['schalten'])) { if ($st['on'] && $st['bri'] < 1) $st['bri'] = 1; }
        else $st['on'] = $st['bri'] > 0;
    }
    if (isset($v['farbe'], $v['weißton'])) {
        [$weiss, $st['extern']] = LA_modus($v, $sp);
        if ($weiss) { $st['modus'] = 'weiss'; $st['ct'] = LA_inKelvin($v['weißton']); }
        else {
            $st['modus'] = 'farbe';
            $f = (int)GetValue($v['farbe']);
            $st['color'] = $f > 0 ? LA_farbeLesen($f, $l['sys']) : ($sp['color'] ?? null);
        }
    } elseif (isset($v['weißton'])) {
        $st['modus'] = 'weiss'; $st['ct'] = LA_inKelvin($v['weißton']);
    } elseif (isset($v['farbe'])) {
        $st['modus'] = 'farbe';
        $f = (int)GetValue($v['farbe']);
        $st['color'] = $f > 0 ? LA_farbeLesen($f, $l['sys']) : ($sp['color'] ?? null);
    }
    if (isset($v['effekt'])) {
        $e = GetValue($v['effekt']);
        $neutral = LA_neutral($lampe);
        $leer = ($e === 0 || $e === '' || $e === null || ($neutral !== null && $e == $neutral));
        $st['effekt'] = $leer ? null : $e;
        if ($st['effekt'] !== null && $st['on']) $st['modus'] = 'effekt';
        elseif ($st['modus'] === null && $st['on']) $st['modus'] = 'weiss';
    }
    // Ohne Verbindung (z. B. stromlos) gilt die Lampe als aus – das Modul zeigt sonst den letzten bekannten Zustand
    if ($l['sys'] === 'Hue' && LA_hueErreichbar($l['ziel']) === false) { $st['on'] = false; $st['erreichbar'] = false; }
    return $st;
}

function Licht_Set(int $lampe, array $soll): bool
{
    $l = Licht_Katalog()[$lampe] ?? null;
    if (!$l) { Licht_Fehler("Lampe {$lampe} nicht im Katalog"); return false; }
    LA_befehlZeit([$lampe]);                                              // v39
    if ($l['typ'] === 'kanal') return LA_setKanal($l, $soll);
    return LA_setGeraet($l, $soll, true);
}

// Hue-Gruppe mit EINEM Befehl schalten (Instanz-ID der Gruppe)
function Licht_GruppeSet(int $gruppe, array $soll): bool
{
    if (!LA_istHueGruppe($gruppe)) { Licht_Fehler("{$gruppe} ist keine Hue-Gruppe"); return false; }
    return LA_setGeraet(LA_lampe(0, $gruppe, []), $soll, false);
}

function LA_setGeraet(array $l, array $soll, bool $merken): bool
{
    $v = $l['vars']; $sys = $l['sys']; $ok = true;
    if ($sys === 'Hue' && LA_hueDirektSet($l, $soll) === true) {          // v19: direkt über die Bridge, sonst über die Variablen der Instanz
        if ($merken) { $m = LA_merkAus($soll); if ($m) LA_merke($l['id'], $m); }
        return true;
    }
    $an = $soll['on'] ?? true;
    if (!$an) {
        if (isset($v['schalten'])) return LA_senden($v['schalten'], false, $sys);
        if (isset($v['dimmen']))   return LA_senden($v['dimmen'], LA_ausProzent($v['dimmen'], 0), $sys);
        return false;
    }
    if (isset($v['schalten'])) $ok = LA_senden($v['schalten'], true, $sys) && $ok;

    $eff = $soll['effekt'] ?? null;                                       // v21: 0 = „kein Effekt“ nur bei eigenen Hue-Lampen (Govee: 0 = nichts gewählt)
    if ($eff !== null && $eff !== '' && ($eff != 0 || LA_eigen((int)$l['ziel'])) && isset($v['effekt'])) {
        $ok = LA_senden($v['effekt'], $eff, $sys) && $ok;                            // erst Effekt …
    } elseif (!empty($soll['color']) && isset($v['farbe'])) {
        $hex = $sys === 'Hue' ? LA_hueAus($soll['color']) : $soll['color'];           // Hue: Farbtreue-Korrektur
        $ok = LA_senden($v['farbe'], hexdec(ltrim($hex, '#')), $sys) && $ok;
    } elseif (isset($soll['ct']) && isset($v['weißton'])) {
        $ok = LA_senden($v['weißton'], LA_ausKelvin($v['weißton'], $soll['ct']), $sys) && $ok;
    } elseif (isset($soll['ct']) && isset($v['effekt']) && !isset($v['farbe']) && !isset($v['weißton']) && $l['id'] > 0) {
        // Szene verlangt normales Weißlicht, Lampe hat nur Effekte (Govee): laufenden Effekt über die neutrale Szene beenden.
        // Reines Ein-/Ausschalten oder Dimmen lässt einen laufenden Effekt dagegen in Ruhe.
        $n = LA_neutral($l['id']);
        if ($n !== null && GetValue($v['effekt']) != $n) $ok = LA_senden($v['effekt'], $n, $sys) && $ok;
    }
    if (isset($soll['bri']) && isset($v['dimmen'])) {
        $ok = LA_senden($v['dimmen'], LA_ausProzent($v['dimmen'], max(1, $soll['bri'])), $sys) && $ok;   // … dann Helligkeit
    }
    if ($merken) { $m = LA_merkAus($soll); if ($m) LA_merke($l['id'], $m); }
    return $ok;
}

// ================= Weicher Übergang für den RGBW-868-Streifen (v15) =================
// Das Modul „IPS-868 Stripe“ kann mit PJ_DimRGBW selbst überblenden – Zeit je Kanal in GANZEN Sekunden (laut IP-Symcon-Doku).
// Einstellung „Weicher Übergang“: aus → hart, 0,4 s → 1 s, 1 s → 1 s, 2 s → 2 s. Der Befehl setzt immer alle vier Kanäle:
// der unveränderte Kanal (Weiß bzw. Farbe) bekommt seinen aktuellen Wert. Klappt der Befehl nicht, wird wie bisher hart geschaltet.
function LA_uebergangMs(): int { return isset($GLOBALS['LS_UEBERGANG_MS']) ? (int)$GLOBALS['LS_UEBERGANG_MS'] : (int)(LA_json('LS_Einstellungen', 'Einstellungen (intern)')['_uebergang'] ?? 400); }
function LA_pjSekunden(): int { $ms = LA_uebergangMs(); return $ms <= 0 ? 0 : max(1, (int)round($ms / 1000)); }
// Weiß- und Farbvariable der Stripe-Instanz, zu der eine Variable gehört – sonst null
function LA_pjKanaele(int $vid): ?array
{
    static $cache = [];
    if (!function_exists('PJ_DimRGBW') || $vid <= 0) return null;
    $inst = IPS_GetParent($vid);
    if (array_key_exists($inst, $cache)) return $cache[$inst];
    $erg = null;
    if ($inst > 0 && IPS_InstanceExists($inst) && preg_match('/868/', (string)(IPS_GetInstance($inst)['ModuleInfo']['ModuleName'] ?? ''))) {
        $w = 0; $c = 0;
        foreach (IPS_GetChildrenIDs($inst) as $k) {
            if (!IPS_VariableExists($k)) continue;
            $r = LA_rolle($k);
            if ($r === 'dimmen' && !$w) $w = $k;
            if ($r === 'farbe' && !$c) $c = $k;
        }
        if ($w || $c) $erg = ['inst' => $inst, 'w' => $w, 'c' => $c];
    }
    return $cache[$inst] = $erg;
}
// Wert des ANDEREN Kanals: wurde er eben erst (noch im Überblenden) gesendet, zählt der gesendete Wert – nicht der alte
// Variablenwert. Sonst würde eine Szene, die Weiß und Farbe kurz nacheinander setzt, den ersten Kanal zurückdrehen.
function LA_pjWert(int $vid): int
{
    foreach (LA_speicher() as $x) {
        $p = is_array($x) ? ($x['pj'] ?? null) : null;
        if (is_array($p) && (int)$p['v'] === $vid && time() <= (int)$p['bis'] + 30) return (int)$p['wert'];
    }
    return (int)round((float)GetValue($vid));
}
function LA_kanalSenden(int $lampe, int $vid, $wert, string $sys): bool
{
    $s = LA_pjSekunden(); $pj = $s > 0 ? LA_pjKanaele($vid) : null;
    if ($pj) {
        $w   = $pj['w'] ? ($vid === $pj['w'] ? (int)round((float)$wert) : LA_pjWert($pj['w'])) : 0;
        $rgb = $pj['c'] ? ($vid === $pj['c'] ? (int)$wert : LA_pjWert($pj['c'])) : 0;
        $w = max(0, min(255, $w));
        if (@PJ_DimRGBW($pj['inst'], ($rgb >> 16) & 255, $s, ($rgb >> 8) & 255, $s, $rgb & 255, $s, $w, $s)) {
            LA_merke($lampe, ['pj' => ['v' => $vid, 'wert' => (int)round((float)$wert), 'bis' => time() + $s]]);
            return true;
        }
    }
    return LA_senden($vid, $wert, $sys);
}
// Nach dem Überblenden: zeigt die Variable den Zielwert noch nicht, trägt die Lichtsteuerung ihn selbst ein (true = nachgetragen).
// Die Doku sagt nicht, ob IP-Symcon die Variablen nach PJ_DimRGBW nachführt – so stimmen Anzeige und Prüfung in jedem Fall.
function Licht_Nachtragen(int $lampe): bool
{
    $p = LA_speicher()[(string)$lampe]['pj'] ?? null;
    if (!is_array($p) || time() < (int)$p['bis'] || time() > (int)$p['bis'] + 120) return false;
    $vid = (int)$p['v'];
    if (!IPS_VariableExists($vid) || (int)round((float)GetValue($vid)) === (int)$p['wert']) return false;
    SetValue($vid, (int)$p['wert']);
    return true;
}
// Sekunden, die eine Lampe zum Überblenden braucht (für die Nachprüfung „Befehl übernommen?“)
function Licht_Uebergang(int $lampe): float
{
    $l = Licht_Katalog()[$lampe] ?? null;
    if (!$l) return 0.0;
    if ($l['sys'] === 'Hue') return LA_uebergangMs() / 1000;
    if ($l['typ'] === 'kanal' && LA_pjSekunden() > 0 && LA_pjKanaele((int)$l['ziel'])) return (float)LA_pjSekunden();
    return 0.0;
}
function LA_setKanal(array $l, array $soll): bool
{
    $id = $l['id']; $v = $l['vars']; $sys = $l['sys'];
    $sp = LA_speicher()[(string)$id] ?? [];
    $an = $soll['on'] ?? true;
    if (isset($v['dimmen'])) {                                                   // z. B. Arbeitsplatte
        $vid = $v['dimmen'];
        if (!$an) {
            $akt = LA_inProzent($vid);
            if ($akt > 0) LA_merke($id, ['bri' => $akt]);
            return LA_kanalSenden($id, $vid, LA_ausProzent($vid, 0), $sys);
        }
        $bri = max(1, $soll['bri'] ?? ($sp['bri'] ?? 100));
        LA_merke($id, ['bri' => $bri, 'modus' => 'weiss']);
        return LA_kanalSenden($id, $vid, LA_ausProzent($vid, $bri), $sys);
    }
    if (isset($v['farbe'])) {                                                    // z. B. Deckenstimmung
        $vid = $v['farbe'];
        [$f0, $b0] = LA_zerlege((int)GetValue($vid));
        if (!$an) {
            if ($b0 > 0) LA_merke($id, ['color' => $f0, 'bri' => $b0]);
            return LA_kanalSenden($id, $vid, 0, $sys);
        }
        $farbe = !empty($soll['color']) ? strtoupper($soll['color'])
               : (isset($soll['ct']) ? LA_kelvinHex($soll['ct']) : ($b0 > 0 ? $f0 : ($sp['color'] ?? '#FFB060')));
        $bri   = max(1, $soll['bri'] ?? ($b0 > 0 ? $b0 : ($sp['bri'] ?? 60)));
        LA_merke($id, ['color' => $farbe, 'bri' => $bri, 'modus' => 'farbe']);
        return LA_kanalSenden($id, $vid, LA_mische($farbe, $bri), $sys);
    }
    Licht_Fehler("Kanal-Lampe {$id}: keine passende Variable");
    return false;
}

function Licht_Effekte(int $lampe): array
{
    $l = Licht_Katalog()[$lampe] ?? null;
    $vid = $l['vars']['effekt'] ?? 0;
    if (!$vid) return [];
    $liste = [];
    $p = LA_profil(IPS_GetVariable($vid));
    if ($p !== '' && IPS_VariableProfileExists($p)) {
        foreach (IPS_GetVariableProfile($p)['Associations'] as $a) $liste[$a['Value']] = $a['Name'];
    }
    if (!$liste) {
        $opt = LA_praes($vid)['raw']['OPTIONS'] ?? null;
        if (is_string($opt)) $opt = json_decode($opt, true);
        if (is_array($opt)) foreach ($opt as $o) if (isset($o['Value'])) $liste[$o['Value']] = $o['Caption'] ?? (string)$o['Value'];
    }
    return $liste;
}
