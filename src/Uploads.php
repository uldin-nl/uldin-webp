<?php

declare(strict_types=1);

namespace Uldin\WebP;

/**
 * Zet nieuwe uploads om voordat WordPress er een bijlage van maakt.
 *
 * Omdat het bestand zelf wordt vervangen, maakt WordPress daarna ook alle
 * verkleiningen in WebP.
 */
class Uploads
{
    public function __construct(private Converter $converter)
    {
    }

    public function register(): void
    {
        // Geldt voor uploads via de mediabibliotheek, de REST API en sideloads
        // (zoals `wp media import`).
        add_filter('wp_handle_upload', [$this, 'convertUpload'], 10, 2);
    }

    /**
     * @param array{file?: string, url?: string, type?: string} $upload
     * @return array{file?: string, url?: string, type?: string}
     */
    public function convertUpload(array $upload, string $context = 'upload'): array
    {
        $file = $upload['file'] ?? '';
        $type = $upload['type'] ?? '';

        if ($file === '' || ! $this->converter->shouldConvert($file, $type)) {
            return $upload;
        }

        $target = $this->converter->convert($file);

        if (is_wp_error($target)) {
            return $upload;
        }

        if (! $this->converter->keepOriginal()) {
            wp_delete_file($file);
        }

        $upload['file'] = $target;
        $upload['type'] = 'image/webp';

        if (! empty($upload['url'])) {
            $upload['url'] = trailingslashit(dirname($upload['url'])) . wp_basename($target);
        }

        return $upload;
    }
}
