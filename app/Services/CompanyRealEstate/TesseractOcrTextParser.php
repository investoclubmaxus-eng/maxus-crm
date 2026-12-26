<?php

namespace App\Services\CompanyRealEstate;

class TesseractOcrTextParser
{
    /**
     * @param  list<string>  $pages
     * @return list<array{text: string, confidence: float}>
     */
    public function linesFromPages(array $pages): array
    {
        return array_map(
            static fn (array $line): array => [
                'text' => $line['text'],
                'confidence' => $line['confidence'],
            ],
            $this->linesWithBoundsFromPages($pages)
        );
    }

    /**
     * @return array{value: string, confidence: float, left: int, top: int, width: int, height: int}|null
     */
    public function findNameLineBounds(string $page): ?array
    {
        $lines = $this->linesWithBoundsFromPages([$page]);
        $name = $this->findName($lines);
        if ($name === null) {
            return null;
        }

        $normalizedName = $this->normalizeName($name['value']);
        foreach ($lines as $start => $line) {
            for ($length = 1; $length <= 2 && isset($lines[$start + $length - 1]); $length++) {
                $window = array_slice($lines, $start, $length);
                $candidate = $this->cleanName(implode(' ', array_column($window, 'text')), true);
                if ($candidate === null || $this->normalizeName($candidate) !== $normalizedName) {
                    continue;
                }

                $left = min(array_column($window, 'left'));
                $top = min(array_column($window, 'top'));
                $right = max(array_map(
                    static fn (array $line): int => $line['left'] + $line['width'],
                    $window
                ));
                $bottom = max(array_map(
                    static fn (array $line): int => $line['top'] + $line['height'],
                    $window
                ));

                return [
                    'value' => $name['value'],
                    'confidence' => $name['confidence'],
                    'left' => $left,
                    'top' => $top,
                    'width' => $right - $left,
                    'height' => $bottom - $top,
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $pages
     * @return list<array{text: string, confidence: float, left: int, top: int, width: int, height: int}>
     */
    private function linesWithBoundsFromPages(array $pages): array
    {
        $lines = [];

        foreach ($pages as $page) {
            $pageLines = [];

            foreach (explode("\n", $page) as $row) {
                $columns = explode("\t", trim($row), 12);
                if (count($columns) !== 12 || $columns[0] !== '5' || trim($columns[11]) === '') {
                    continue;
                }

                $confidence = is_numeric($columns[10]) ? (float) $columns[10] : -1;
                if ($confidence < 0) {
                    continue;
                }

                $lineKey = implode(':', array_slice($columns, 1, 4));
                $pageLines[$lineKey]['words'][] = trim($columns[11]);
                $pageLines[$lineKey]['confidences'][] = $confidence;
                $pageLines[$lineKey]['left'][] = (int) $columns[6];
                $pageLines[$lineKey]['top'][] = (int) $columns[7];
                $pageLines[$lineKey]['right'][] = (int) $columns[6] + (int) $columns[8];
                $pageLines[$lineKey]['bottom'][] = (int) $columns[7] + (int) $columns[9];
            }

            foreach ($pageLines as $pageLine) {
                $left = min($pageLine['left']);
                $top = min($pageLine['top']);

                $lines[] = [
                    'text' => implode(' ', $pageLine['words']),
                    'confidence' => array_sum($pageLine['confidences']) / count($pageLine['confidences']),
                    'left' => $left,
                    'top' => $top,
                    'width' => max($pageLine['right']) - $left,
                    'height' => max($pageLine['bottom']) - $top,
                ];
            }
        }

        return $lines;
    }

    /**
     * @param  list<array{text: string, confidence: float}>  $lines
     * @return list<array{text: string, confidence: float}>
     */
    public function adjacentLineWindows(array $lines, int $maxLines): array
    {
        $windows = [];

        foreach ($lines as $start => $line) {
            for ($length = 1; $length <= $maxLines && isset($lines[$start + $length - 1]); $length++) {
                $window = array_slice($lines, $start, $length);
                $windows[] = [
                    'text' => implode(' ', array_column($window, 'text')),
                    'confidence' => min(array_column($window, 'confidence')),
                ];
            }
        }

        return $windows;
    }

    private function normalizeName(string $value): string
    {
        return mb_strtoupper(preg_replace('/[^\p{L}]+/u', '', $value) ?? '');
    }

    /**
     * @param  list<array{text: string, confidence: float}>  $lines
     * @return array{value: string, confidence: float}|null
     */
    public function findName(array $lines): ?array
    {
        $explicitCandidates = [];

        foreach ($lines as $index => $line) {
            if (preg_match('/\bname\b\s*[:：-]\s*(.+)$/iu', $line['text'], $matches) === 1) {
                $name = $this->cleanName($matches[1], true);
                if ($name !== null && $line['confidence'] >= 60) {
                    $explicitCandidates[$name] = [
                        'value' => $name,
                        'confidence' => $line['confidence'],
                    ];
                }

                continue;
            }

            if (
                preg_match('/(?:^|\/)\s*name\s*[:：-]?\s*$/iu', $line['text']) === 1
                && isset($lines[$index + 1])
            ) {
                $name = $this->cleanName($lines[$index + 1]['text'], true);
                if ($name !== null && $lines[$index + 1]['confidence'] >= 60) {
                    $explicitCandidates[$name] = [
                        'value' => $name,
                        'confidence' => $lines[$index + 1]['confidence'],
                    ];
                }
            }
        }

        if (count($explicitCandidates) === 1) {
            return array_values($explicitCandidates)[0];
        }

        if (count($explicitCandidates) > 1) {
            return null;
        }

        $markerIndex = count($lines);
        $hasDateMarker = false;
        foreach ($lines as $index => $line) {
            if (preg_match('/\b(?:father(?:\'?s)?\s+name|dob|date of birth|year of birth|male|female|permanent\s+account\s+number)\b/iu', $line['text']) === 1) {
                $markerIndex = $index;
                break;
            }

            if (preg_match('/\b\d{2}[\/\-]\d{2}[\/\-]\d{4}\b/', $line['text']) === 1) {
                $markerIndex = $index;
                $hasDateMarker = true;
                break;
            }
        }

        $candidates = [];
        foreach (array_slice($lines, 0, $markerIndex) as $line) {
            $name = $this->cleanName($line['text'], false);
            if ($name !== null && $line['confidence'] >= 60) {
                $candidates[$name] = [
                    'value' => $name,
                    'confidence' => $line['confidence'],
                ];
            }
        }

        if (count($candidates) === 1) {
            return array_values($candidates)[0];
        }

        // Older PAN cards list cardholder name followed by father's name before DOB without labels.
        if ($hasDateMarker && count($candidates) === 2) {
            return array_values($candidates)[0];
        }

        return null;
    }

    private function cleanName(string $value, bool $allowSingleWord): ?string
    {
        $value = preg_split('/\b(?:father(?:\'s)? name|dob|date of birth|year of birth|male|female)\b/iu', $value)[0] ?? '';
        $value = preg_replace('/^\s*(?:name)\s*[:：-]?\s*/iu', '', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if ($value === '' || preg_match('/\b(?:s\/o|d\/o|w\/o|c\/o)\b/iu', $value) === 1) {
            return null;
        }

        $words = preg_split('/\s+/u', $value) ?: [];
        if (count($words) < ($allowSingleWord ? 1 : 2) || count($words) > 5) {
            return null;
        }

        $stopWords = [
            'aadhaar', 'aadhar', 'account', 'authority', 'birth', 'card', 'date',
            'department', 'dob', 'enrolment', 'enrollment', 'father', 'fathers',
            'female', 'government', 'govt', 'identification', 'income', 'india',
            'male', 'mera', 'meri', 'name', 'number', 'of', 'pehchan', 'permanent',
            'republic', 'signature', 'tax', 'uidai', 'unique', 'vid', 'year',
        ];

        foreach ($words as $word) {
            if (
                preg_match('/^\p{Latin}[\p{Latin}\p{M}.\'-]*$/uD', $word) !== 1
                || in_array(mb_strtolower(trim($word, '.')), $stopWords, true)
            ) {
                return null;
            }
        }

        return $value;
    }
}
