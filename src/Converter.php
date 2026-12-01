<?php

declare(strict_types=1);

namespace Uldin\WebP;

use WP_Error;

/**
 * Zet één afbeeldingsbestand om naar WebP.
 *
 * Gebruikt de afbeeldingseditor van WordPress (Imagick of GD), zodat
 * transparantie en kleurprofielen hetzelfde behandeld worden als bij de
 * verkleiningen die WordPress zelf maakt.
 */
class Converter
{
    /**
     * Bestandstypen die omgezet worden.
     *
     * @return string[]
     */
    public function mimeTypes(): array
    {
        /**
         * Filter: welke bestandstypen naar WebP omgezet worden.
         * Voeg bijvoorbeeld 'image/jpeg' toe om ook JPEG's om te zetten.
         */
        return (array) apply_filters('uldin_webp/mime_types', ['image/png']);
    }

    public function quality(): int
    {
        /** Filter: WebP-kwaliteit, 1–100. */
        return max(1, min(100, (int) apply_filters('uldin_webp/quality', 82)));
    }

    public function keepOriginal(): bool
    {
        /** Filter: bewaar het originele bestand naast de WebP-versie. */
        return (bool) apply_filters('uldin_webp/keep_original', false);
    }

    public function isSupported(): bool
    {
        return wp_image_editor_supports(['mime_type' => 'image/webp']);
    }

    /**
     * Moet dit bestand omgezet worden?
     */
    public function shouldConvert(string $file, string $mimeType): bool
    {
        $should = in_array($mimeType, $this->mimeTypes(), true)
            && $this->isSupported()
            && is_readable($file)
            && ! $this->isAnimatedPng($file, $mimeType);

        /** Filter: sla specifieke bestanden over (of dwing ze juist af). */
        return (bool) apply_filters('uldin_webp/should_convert', $should, $file, $mimeType);
    }

    /**
     * Zet $source om naar WebP in dezelfde map.
     *
     * Geeft het pad van het nieuwe bestand terug, of een WP_Error als omzetten
     * niet lukt of geen winst oplevert. Het origineel blijft altijd staan; de
     * aanroeper beslist of het weg mag.
     *
     * @return string|WP_Error
     */
    public function convert(string $source)
    {
        $editor = wp_get_image_editor($source);

        if (is_wp_error($editor)) {
            return $editor;
        }

        $directory = dirname($source);
        $filename = wp_unique_filename($directory, pathinfo($source, PATHINFO_FILENAME) . '.webp');
        $target = trailingslashit($directory) . $filename;

        $editor->set_quality($this->quality());
        $saved = $editor->save($target, 'image/webp');

        if (is_wp_error($saved)) {
            return $saved;
        }

        $target = $saved['path'] ?? $target;

        if (! is_file($target) || filesize($target) === 0) {
            return new WP_Error('uldin_webp_empty', 'Het WebP-bestand kon niet worden geschreven.');
        }

        // Geen winst: laat het origineel staan.
        if (filesize($target) >= filesize($source)) {
            wp_delete_file($target);

            return new WP_Error('uldin_webp_no_gain', 'De WebP-versie is niet kleiner dan het origineel.');
        }

        return $target;
    }

    /**
     * Geanimeerde PNG's (APNG) zouden hun animatie verliezen.
     */
    private function isAnimatedPng(string $file, string $mimeType): bool
    {
        if ($mimeType !== 'image/png') {
            return false;
        }

        $handle = @fopen($file, 'rb');

        if (! $handle) {
            return false;
        }

        // Het acTL-blok staat altijd vóór de beelddata (IDAT).
        $head = (string) fread($handle, 64 * 1024);
        fclose($handle);

        $animation = strpos($head, 'acTL');
        $data = strpos($head, 'IDAT');

        return $animation !== false && ($data === false || $animation < $data);
    }
}
