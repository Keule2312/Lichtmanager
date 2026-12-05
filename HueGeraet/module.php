<?php

declare(strict_types=1);

// IPSLight – Hue Gerät v3 (v3: Modulname/Ordner/Klasse HueGeraet statt HueLampe – der Objektbaum zeigt den Modulnamen; gleiche Modul-Kennung)
// v2 (Bibliothek 0.8): ein Modul für alle Geräte der Hue-Bridge – Lampe, Schalter, Melder. Welche Variablen es gibt, bestimmt die Lichtsteuerung
// nach den Fähigkeiten des Geräts. Angelegt von der Lichtsteuerung (Abgleich, „Von der Bridge lesen“, Umzug), nicht von Hand. Variablen, Werte und Schalten kommen aus der Lichtsteuerung (libs/IPSLight.php, Baustein IPSL_HueGeraet).
require_once __DIR__ . '/../libs/IPSLight.php';

class HueGeraet extends IPSModuleStrict
{
    use IPSL_HueGeraet;

    protected const FORM = __DIR__ . '/form.json';
}
