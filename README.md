# IPSMediolaShutterControl

IP-Symcon-Module für Becker-Rollläden (Centronic) am Mediola AIO Gateway V6, nur lokal über die HTTP-Schnittstelle des Gateways. Oberfläche auf Deutsch und Englisch.

## Module

- **Mediola Gateway** (`MEDIOLA_…`): Adresse und Gateway-Passwort. „Verbindung testen“ zeigt die Firmware und die Adressen der angelernten Becker-Rollläden.
- **Mediola Konfigurator**: liest die Becker-Rollläden aus dem Gateway und legt sie per Klick als Instanzen an.
- **Becker Rollladen (Mediola)** (`BECKER_…`): ein Rollladen mit den Variablen
  - **Steuerung**: Auf / Stopp / Ab
  - **Position**: 0 % offen … 100 % zu
  - **Lage**: eigene Lagen mit Namen, z. B. „Lüftung“ (unten, Schlitze offen), „80 %“, „30 %“

## Einrichten

1. Instanz „Mediola Konfigurator“ anlegen. Symcon legt dabei das „Mediola Gateway“ an.
2. Im Gateway IP-Adresse und Gateway-Passwort eintragen, „Verbindung testen“.
3. Im Konfigurator die Rollläden anlegen und umbenennen.
4. In jedem Rollladen die Laufzeiten messen (siehe unten) oder von Hand eintragen. Ohne Laufzeiten gehen nur Auf, Stopp und Ab.
5. Lagen nach Wunsch anlegen.

## Laufzeiten messen

Im Rollladen unter „Laufzeiten messen“:

- **Zu:** Rollladen ganz offen, „Messung ab starten“. Klicken bei „Unten, Schlitze offen“, sobald er aufsetzt, und bei „Ganz zu“, wenn er stoppt. Das setzt die Laufzeit zu und die Lage „Lüftung“.
- **Auf:** Rollladen ganz zu, „Messung auf starten“, „Ganz offen“, wenn er stoppt.

## Fahren

- Ganz auf oder ganz zu: nur der Fahrbefehl, der Motor stoppt in der Endlage selbst.
- Zwischenlage: Fahrbefehl, nach der berechneten Zeit Stopp. Von einer Zwischenlage in eine andere (z. B. 30 % → 80 %) wird nur die Differenz gefahren.

```php
BECKER_Open($id);
BECKER_Close($id);
BECKER_Stop($id);
BECKER_MoveTo($id, 80);      // 80 % zu
BECKER_MoveToPreset($id, 1); // erste Lage aus der Liste
```

## Grenzen

Becker Centronic meldet nichts zurück. Die Position ist aus der Laufzeit geschätzt; fährt jemand mit der Fernbedienung, der App oder den Zeitschaltungen im Gateway, stimmt sie nicht mehr. Jedes ganze Auf oder Ab gleicht sie wieder ab. Laufzeiten ändern sich mit der Zeit etwas, dann neu messen.
