<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Strict byte-signature inspection; decoded text is an internal matching view only. */
final class SourceTextEncoding
{
    private const CONTAINERS = [
        '%PDF-' => 'PDF', "PK\x03\x04" => 'ZIP', "\x89PNG\r\n\x1A\n" => 'PNG',
        "\xFF\xD8\xFF" => 'JPEG', 'GIF87a' => 'GIF', 'GIF89a' => 'GIF',
        "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" => 'OLE',
    ];
    private const BOMS = [
        "\x00\x00\xFE\xFF" => ['UTF-32BE', 'UTF-32BE'],
        "\xFF\xFE\x00\x00" => ['UTF-32LE', 'UTF-32LE'],
        "\xEF\xBB\xBF" => ['UTF-8-BOM', 'UTF-8'],
        "\xFE\xFF" => ['UTF-16BE', 'UTF-16BE'],
        "\xFF\xFE" => ['UTF-16LE', 'UTF-16LE'],
    ];

    /** @return array{status:string,encoding:string,round_trip:bool,text:?string} */
    public function inspect(string $bytes): array
    {
        foreach (self::CONTAINERS as $signature => $container) {
            if (str_starts_with($bytes, $signature)) {
                return ['status' => 'non_text', 'encoding' => $container, 'round_trip' => false, 'text' => null];
            }
        }
        if (strlen($bytes) >= 8 && substr($bytes, 4, 4) === 'ftyp') {
            return ['status' => 'non_text', 'encoding' => 'MP4', 'round_trip' => false, 'text' => null];
        }
        $encoding = 'UTF-8';
        $payload = $bytes;
        $bom = '';
        foreach (self::BOMS as $signature => [$encodingName, $codec]) {
            if (str_starts_with($bytes, $signature)) {
                $encoding = $encodingName;
                $codecName = $codec;
                $bom = $signature;
                $payload = substr($bytes, strlen($signature));
                break;
            }
        }
        if ($bom === '') {
            if (str_contains($bytes, "\0")) {
                return ['status' => 'non_text', 'encoding' => 'NON_TEXT', 'round_trip' => false, 'text' => null];
            }
            if (! mb_check_encoding($bytes, 'UTF-8')) {
                return ['status' => 'unsupported', 'encoding' => 'UNSUPPORTED', 'round_trip' => false, 'text' => null];
            }

            return ['status' => 'supported', 'encoding' => 'UTF-8', 'round_trip' => hash_equals($bytes, $bytes), 'text' => $bytes];
        }

        if ($encoding === 'UTF-8-BOM') {
            if (! mb_check_encoding($payload, 'UTF-8')) {
                return ['status' => 'unsupported', 'encoding' => $encoding, 'round_trip' => false, 'text' => null];
            }
            $roundTrip = $bom.$payload;

            return ['status' => hash_equals($bytes, $roundTrip) ? 'supported' : 'unsupported', 'encoding' => $encoding,
                'round_trip' => hash_equals($bytes, $roundTrip), 'text' => $payload];
        }

        $decoded = $this->convert($payload, 'UTF-8', $codecName);
        if (! is_string($decoded) || ! mb_check_encoding($decoded, 'UTF-8')) {
            return ['status' => 'unsupported', 'encoding' => $encoding, 'round_trip' => false, 'text' => null];
        }
        $roundTrip = $this->convert($decoded, $codecName, 'UTF-8');
        $exact = is_string($roundTrip) && hash_equals($bytes, $bom.$roundTrip);

        return ['status' => $exact ? 'supported' : 'unsupported', 'encoding' => $encoding,
            'round_trip' => $exact, 'text' => $exact ? $decoded : null];
    }

    private function convert(string $input, string $to, string $from): string|false
    {
        set_error_handler(static fn (): bool => true);
        try {
            return iconv($from, $to, $input);
        } finally {
            restore_error_handler();
        }
    }
}
