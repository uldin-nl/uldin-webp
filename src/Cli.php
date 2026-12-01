<?php

declare(strict_types=1);

namespace Uldin\WebP;

use WP_CLI;

/**
 * Zet afbeeldingen in de mediabibliotheek om naar WebP.
 */
class Cli
{
    public function __construct(private Library $library)
    {
    }

    /**
     * Zet bestaande afbeeldingen in de mediabibliotheek om naar WebP.
     *
     * Per bijlage worden het bestand en alle verkleiningen vervangen, en worden
     * de URL's in de inhoud van berichten en pagina's bijgewerkt. Maak eerst een
     * back-up van de database en de uploads: dit is niet terug te draaien.
     *
     * ## OPTIONS
     *
     * [--ids=<ids>]
     * : Alleen deze bijlagen, gescheiden door komma's.
     *
     * [--dry-run]
     * : Laat zien wat er omgezet zou worden, zonder iets te wijzigen.
     *
     * [--keep-original]
     * : Laat de originele bestanden op schijf staan.
     *
     * [--yes]
     * : Sla de bevestiging over.
     *
     * ## EXAMPLES
     *
     *     wp uldin-webp convert --dry-run
     *     wp uldin-webp convert --ids=12,34
     *
     * @param string[] $args
     * @param array<string, mixed> $assocArgs
     */
    public function convert(array $args, array $assocArgs): void
    {
        $converter = $this->library->converter();

        if (! $converter->isSupported()) {
            WP_CLI::error('De server kan geen WebP maken (GD of Imagick mist WebP-ondersteuning).');
        }

        $only = array_filter(array_map('intval', explode(',', (string) ($assocArgs['ids'] ?? ''))));
        $dryRun = (bool) ($assocArgs['dry-run'] ?? false);
        $keepOriginal = (bool) ($assocArgs['keep-original'] ?? false) || $converter->keepOriginal();
        $ids = $this->library->candidates($only);

        if (! $ids) {
            WP_CLI::success('Geen afbeeldingen om om te zetten.');

            return;
        }

        if ($dryRun) {
            foreach ($ids as $id) {
                $file = (string) get_attached_file($id);
                $mimeType = (string) get_post_mime_type($id);
                $status = is_file($file) && $converter->shouldConvert($file, $mimeType) ? 'omzetten' : 'overslaan';

                WP_CLI::line(sprintf('#%d  %-10s %s', $id, $status, wp_basename($file)));
            }

            WP_CLI::success(sprintf('%d afbeelding(en) gevonden. Er is niets gewijzigd.', count($ids)));

            return;
        }

        WP_CLI::confirm(sprintf('%d afbeelding(en) omzetten naar WebP? Dit is niet terug te draaien.', count($ids)), $assocArgs);

        $converted = 0;
        $skipped = 0;
        $saved = 0;

        foreach ($ids as $id) {
            $result = $this->library->convertAttachment($id, $keepOriginal);

            if (is_wp_error($result)) {
                $skipped++;
                WP_CLI::warning(sprintf('#%d overgeslagen: %s', $id, $result->get_error_message()));

                continue;
            }

            $converted++;
            $saved += $result['before'] - $result['after'];

            WP_CLI::line(sprintf(
                '#%d  %s → %s  (%d verwijzing(en) bijgewerkt)',
                $id,
                size_format($result['before']),
                size_format($result['after']),
                $result['replaced']
            ));
        }

        WP_CLI::success(sprintf(
            '%d omgezet, %d overgeslagen, %s bespaard.',
            $converted,
            $skipped,
            size_format(max(0, $saved)) ?: '0 B'
        ));
    }
}
