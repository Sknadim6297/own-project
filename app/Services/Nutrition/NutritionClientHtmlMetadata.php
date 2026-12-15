<?php

namespace App\Services\Nutrition;

use App\Support\Nutrition\NutritionCatalog;
use InvalidArgumentException;

/**
 * Safely extracts supplementary relationships from the client HTML
 * without executing prototype JavaScript.
 */
class NutritionClientHtmlMetadata
{
    /**
     * @return array{
     *     side_map: array<string, list<string>>,
     *     deep_fried_ids: list<string>,
     *     search_synonyms: array<string, list<string>>
     * }
     */
    public function extract(?string $htmlPath = null): array
    {
        $path = $htmlPath ?: NutritionCatalog::trackerHtmlPath();
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('Tracker HTML not found: '.$path);
        }

        $html = file_get_contents($path);
        if ($html === false || $html === '') {
            throw new InvalidArgumentException('Tracker HTML could not be read.');
        }

        return [
            'side_map' => $this->parseGwMap($html),
            'deep_fried_ids' => $this->parseDeepFriedIds($html),
            'search_synonyms' => $this->parseSearchSynonyms($html),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function parseGwMap(string $html): array
    {
        $needle = '"gw":{';
        $idx = strpos($html, $needle);
        if ($idx === false) {
            $needle = 'gw:{';
            $idx = strpos($html, $needle);
        }
        if ($idx === false) {
            return [];
        }

        $start = strpos($html, '{', $idx);
        if ($start === false) {
            return [];
        }

        $json = $this->sliceBalanced($html, $start, '{', '}');
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $foodId => $sides) {
            if (! is_string($foodId) || ! is_array($sides)) {
                continue;
            }
            $clean = [];
            foreach ($sides as $sideId) {
                if (is_string($sideId) && $sideId !== '') {
                    $clean[] = $sideId;
                }
            }
            if ($clean !== []) {
                $map[$foodId] = array_values(array_unique($clean));
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    private function parseDeepFriedIds(string $html): array
    {
        $idx = strpos($html, '"dish":[');
        if ($idx === false) {
            return [];
        }
        $start = strpos($html, '[', $idx);
        if ($start === false) {
            return [];
        }

        $chunk = substr($html, $start);
        $depth = 0;
        $begin = null;
        $items = [];
        $length = strlen($chunk);
        for ($pos = 0; $pos < $length; $pos++) {
            $ch = $chunk[$pos];
            if ($ch === '[') {
                if ($depth === 1 && $begin === null) {
                    $begin = $pos;
                }
                $depth++;
            } elseif ($ch === ']') {
                $depth--;
                if ($depth === 1 && $begin !== null) {
                    $items[] = substr($chunk, $begin, $pos - $begin + 1);
                    $begin = null;
                }
                if ($depth === 0) {
                    break;
                }
            }
        }

        $fried = [];
        foreach ($items as $itemJson) {
            $arr = json_decode($itemJson, true);
            if (! is_array($arr) || count($arr) < 11) {
                continue;
            }
            $id = $arr[0] ?? null;
            $fry = $arr[10] ?? 0;
            if (is_string($id) && $id !== '' && (int) $fry === 1) {
                $fried[] = $id;
            }
        }

        return array_values(array_unique($fried));
    }

    /**
     * Global search synonym dictionary (not per-food nutrition data).
     *
     * @return array<string, list<string>>
     */
    private function parseSearchSynonyms(string $html): array
    {
        $idx = strpos($html, 'const SYN=');
        if ($idx === false) {
            return [];
        }
        $start = strpos($html, '{', $idx);
        if ($start === false) {
            return [];
        }
        $json = $this->sliceBalanced($html, $start, '{', '}');
        // SYN uses unquoted JS object keys and single-quoted string values — normalize to JSON.
        $normalized = preg_replace('/([{\[,]\s*)([A-Za-z_][A-Za-z0-9_]*)\s*:/', '$1"$2":', $json);
        $normalized = preg_replace("/'([^']*)'/", '"$1"', (string) $normalized);
        $decoded = json_decode((string) $normalized, true);
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $key => $values) {
            if (! is_string($key) || ! is_array($values)) {
                continue;
            }
            $list = [];
            foreach ($values as $value) {
                if (is_string($value) && $value !== '') {
                    $list[] = $value;
                }
            }
            if ($list !== []) {
                $out[$key] = array_values(array_unique($list));
            }
        }

        return $out;
    }

    private function sliceBalanced(string $text, int $start, string $open, string $close): string
    {
        $depth = 0;
        $length = strlen($text);
        for ($i = $start; $i < $length; $i++) {
            $ch = $text[$i];
            if ($ch === $open) {
                $depth++;
            } elseif ($ch === $close) {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }

        throw new InvalidArgumentException('Unbalanced structure while parsing tracker HTML.');
    }
}
