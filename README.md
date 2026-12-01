# Uldin WebP

WordPress-plugin die PNG-afbeeldingen omzet naar WebP.

- **Nieuwe uploads** worden bij het uploaden omgezet. Omdat het bestand zelf wordt vervangen, maakt WordPress ook alle verkleiningen in WebP.
- **Bestaande afbeeldingen** zet je om met WP-CLI.
- Transparantie blijft behouden.

Er is geen instellingenpagina; de plugin werkt zodra hij actief is.

## Vereisten

- WordPress 6.0 of hoger
- PHP 8.1 of hoger
- GD of Imagick met WebP-ondersteuning

## Installatie

Met Composer (Bedrock/Radicle), zodra de repository bereikbaar is:

```json
{
    "repositories": [
        { "type": "vcs", "url": "<url van deze repository>" }
    ]
}
```

```bash
composer require uldin/webp
wp plugin activate uldin-webp
```

Zonder Composer: zet de map in `wp-content/plugins/uldin-webp` en activeer de plugin.

## Wat wordt overgeslagen

Een bestand blijft ongewijzigd als:

- de server geen WebP kan maken;
- het een geanimeerde PNG (APNG) is, omdat de animatie verloren zou gaan;
- de WebP-versie niet kleiner is dan het origineel.

## Bestaande afbeeldingen omzetten

Maak eerst een back-up van de database en de uploads. Het omzetten is niet terug te draaien.

```bash
# Bekijk wat er omgezet zou worden
wp uldin-webp convert --dry-run

# Zet alles om
wp uldin-webp convert

# Alleen bepaalde bijlagen
wp uldin-webp convert --ids=12,34

# Laat de originele bestanden staan
wp uldin-webp convert --keep-original
```

Per bijlage gebeurt het volgende:

1. Het bestand wordt omgezet en de verkleiningen worden opnieuw gemaakt in WebP.
2. Het bestandstype en de metadata van de bijlage worden bijgewerkt. Het ID blijft gelijk.
3. Oude URL's in de inhoud van berichten en pagina's worden vervangen.
4. De oude bestanden worden verwijderd, tenzij je `--keep-original` meegeeft.

Metavelden worden niet doorzocht op URL's, omdat die vaak geserialiseerde data bevatten. Velden die het ID van de bijlage bewaren (zoals ACF-afbeeldingen en galerijen) werken vanzelf door. Staat er ergens een URL hard in een metaveld of een optie, dan moet je die zelf aanpassen.

## Filters

| Filter | Standaard | Doel |
| --- | --- | --- |
| `uldin_webp/mime_types` | `['image/png']` | Welke bestandstypen worden omgezet. |
| `uldin_webp/quality` | `82` | WebP-kwaliteit, 1–100. |
| `uldin_webp/keep_original` | `false` | Bewaar het originele bestand naast de WebP-versie. |
| `uldin_webp/should_convert` | – | Sla specifieke bestanden over. Krijgt `$should`, `$file` en `$mimeType`. |

Ook JPEG's omzetten:

```php
add_filter('uldin_webp/mime_types', fn (array $types) => [...$types, 'image/jpeg']);
```
