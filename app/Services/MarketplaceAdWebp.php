<?php

namespace App\Services;

/**
 * Converts a stored ad GIF into a much lighter animated WebP using whatever the host provides,
 * tried in preference order: Imagick, cwebp, ffmpeg, img2webp. GD can only write single-frame
 * WebP, so it is used only for the still (prefers-reduced-motion) frame.
 *
 * Everything here is best effort and never throws: if no converter exists the caller keeps the
 * GIF and the site behaves exactly as before.
 */
class MarketplaceAdWebp
{
    public function animatedDriver(): ?string
    {
        if (extension_loaded('imagick')) {
            return 'imagick';
        }
        foreach (['cwebp', 'ffmpeg', 'img2webp'] as $bin) {
            if ($this->which($bin)) {
                return $bin;
            }
        }

        return null;
    }

    public function stillAvailable(): bool
    {
        return function_exists('imagecreatefromgif') && function_exists('imagewebp');
    }

    /** Absolute input/output paths. True when an animated WebP was written. */
    public function writeAnimated(string $gif, string $out): bool
    {
        $driver = $this->animatedDriver();
        if ($driver === null) {
            return false;
        }
        $ok = match ($driver) {
            'imagick' => $this->viaImagick($gif, $out),
            'cwebp' => $this->viaCommand(['cwebp', '-quiet', '-q', '82', '-loop', '0', $gif, '-o', $out]),
            'ffmpeg' => $this->viaCommand(['ffmpeg', '-y', '-loglevel', 'error', '-i', $gif, '-loop', '0', '-c:v', 'libwebp', '-q:v', '80', '-pix_fmt', 'yuva420p', $out]),
            'img2webp' => $this->viaCommand(['img2webp', '-loop', '0', '-q', '82', $gif, '-o', $out]),
            default => false,
        };

        return $ok && is_file($out) && filesize($out) > 0;
    }

    /** Absolute input/output paths. True when a single-frame WebP still was written. */
    public function writeStill(string $gif, string $out): bool
    {
        if (! $this->stillAvailable()) {
            return false;
        }
        $img = @imagecreatefromgif($gif);
        if (! $img) {
            return false;
        }
        // GD refuses to write WebP from a palette image, and GIF is always paletted.
        if (function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($img);
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);
        $ok = @imagewebp($img, $out, 82);
        imagedestroy($img);

        return $ok && is_file($out) && filesize($out) > 0;
    }

    /** WebP frames are far lighter than GIF, but never trust a bigger "lighter" file. */
    public function smallerThan(string $webp, string $gif): bool
    {
        return is_file($webp) && is_file($gif) && filesize($webp) < filesize($gif);
    }

    private function viaImagick(string $gif, string $out): bool
    {
        try {
            $im = new \Imagick($gif);
            $im = $im->coalesceImages();
            $im->setImageFormat('webp');
            $im->setImageCompressionQuality(82);
            $im->setOption('webp:loop', 0);
            $im->writeImages($out, true);
            $im->clear();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function viaCommand(array $command): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $proc = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return false;
        }
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($proc) === 0;
    }

    private function which(string $bin): bool
    {
        $cmd = stripos(PHP_OS_FAMILY, 'win') === 0 ? ['where', $bin] : ['which', $bin];

        return $this->viaCommand($cmd);
    }
}
