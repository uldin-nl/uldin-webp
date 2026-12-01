<?php

declare(strict_types=1);

namespace Uldin\WebP;

use WP_Error;

/**
 * Zet bijlagen om die al in de mediabibliotheek staan.
 */
class Library
{
    public function __construct(private Converter $converter)
    {
    }

    public function converter(): Converter
    {
        return $this->converter;
    }

    /**
     * ID's van bijlagen die voor omzetten in aanmerking komen.
     *
     * @param int[] $only Beperk tot deze ID's (leeg = alles).
     * @return int[]
     */
    public function candidates(array $only = []): array
    {
        return array_map('intval', get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => $this->converter->mimeTypes(),
            'posts_per_page' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'post__in' => $only,
        ]));
    }

    /**
     * Zet één bijlage om: het bestand, de verkleiningen, de metadata en de
     * verwijzingen in de inhoud van berichten en pagina's.
     *
     * @return array{before: int, after: int, replaced: int}|WP_Error
     */
    public function convertAttachment(int $id, bool $keepOriginal = false)
    {
        $file = get_attached_file($id);
        $mimeType = (string) get_post_mime_type($id);

        if (! $file || ! is_file($file)) {
            return new WP_Error('uldin_webp_missing', 'Het bestand staat niet op schijf.');
        }

        if (! $this->converter->shouldConvert($file, $mimeType)) {
            return new WP_Error('uldin_webp_skipped', 'Dit bestand wordt niet omgezet.');
        }

        $oldUrls = $this->urls($id);
        $oldFiles = $this->files($id, $file);
        $before = (int) array_sum(array_map('filesize', array_filter($oldFiles, 'is_file')));

        $target = $this->converter->convert($file);

        if (is_wp_error($target)) {
            return $target;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        update_attached_file($id, $target);
        wp_update_post(['ID' => $id, 'post_mime_type' => 'image/webp']);

        $metadata = wp_generate_attachment_metadata($id, $target);
        wp_update_attachment_metadata($id, $metadata);

        $replaced = $this->replaceUrls($oldUrls, $this->urls($id));

        if (! $keepOriginal) {
            foreach ($oldFiles as $oldFile) {
                if ($oldFile !== $target) {
                    wp_delete_file($oldFile);
                }
            }
        }

        clean_post_cache($id);

        $after = (int) array_sum(array_map('filesize', array_filter($this->files($id, $target), 'is_file')));

        return ['before' => $before, 'after' => $after, 'replaced' => $replaced];
    }

    /**
     * URL's van het origineel en van elke verkleining, per formaatnaam.
     *
     * @return array<string, string>
     */
    private function urls(int $id): array
    {
        $urls = ['full' => (string) wp_get_attachment_url($id)];
        $metadata = wp_get_attachment_metadata($id);
        $base = trailingslashit(dirname($urls['full']));

        foreach ((array) ($metadata['sizes'] ?? []) as $name => $size) {
            if (! empty($size['file'])) {
                $urls[$name] = $base . $size['file'];
            }
        }

        if (! empty($metadata['original_image'])) {
            $urls['original'] = $base . $metadata['original_image'];
        }

        return $urls;
    }

    /**
     * Alle bestanden op schijf die bij de bijlage horen.
     *
     * @return string[]
     */
    private function files(int $id, string $file): array
    {
        $directory = trailingslashit(dirname($file));
        $metadata = wp_get_attachment_metadata($id);
        $files = [$file];

        foreach ((array) ($metadata['sizes'] ?? []) as $size) {
            if (! empty($size['file'])) {
                $files[] = $directory . $size['file'];
            }
        }

        if (! empty($metadata['original_image'])) {
            $files[] = $directory . $metadata['original_image'];
        }

        return array_values(array_unique($files));
    }

    /**
     * Vervangt oude afbeeldings-URL's in de inhoud van berichten.
     *
     * Formaten die na het omzetten niet meer bestaan vallen terug op het
     * volledige bestand. Metavelden worden bewust niet aangeraakt: die bevatten
     * vaak geserialiseerde data. Velden die het ID van de bijlage bewaren (zoals
     * ACF-afbeeldingen) werken vanzelf door.
     *
     * @param array<string, string> $old
     * @param array<string, string> $new
     */
    private function replaceUrls(array $old, array $new): int
    {
        global $wpdb;

        $replaced = 0;

        // Langste URL's eerst, zodat "foto-300x200.png" vóór "foto.png" komt.
        uasort($old, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($old as $name => $url) {
            $replacement = $new[$name] ?? $new['full'];

            if ($url === '' || $url === $replacement) {
                continue;
            }

            $replaced += (int) $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
                $url,
                $replacement,
                '%' . $wpdb->esc_like($url) . '%'
            ));
        }

        return $replaced;
    }
}
