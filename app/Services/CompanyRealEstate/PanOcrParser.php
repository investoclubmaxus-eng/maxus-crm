<?php

namespace App\Services\CompanyRealEstate;

class PanOcrParser
{
    public function __construct(private TesseractOcrTextParser $textParser) {}

    /**
     * @param  list<string>  $tsvPages
     * @return array{name: string, number: string, confidence: float}|null
     */
    public function parse(array $tsvPages): ?array
    {
        return $this->parseAttempts([$tsvPages]);
    }

    /**
     * @param  list<list<string>>  $attempts
     * @param  list<list<string>>  $preferredNameAttempts
     * @return array{name: string, number: string, confidence: float}|null
     */
    public function parseAttempts(array $attempts, array $preferredNameAttempts = []): ?array
    {
        $names = [];
        $numbers = [];

        foreach ($attempts as $tsvPages) {
            $lines = $this->textParser->linesFromPages($tsvPages);
            $name = $this->textParser->findName($lines);
            $number = $this->findPanNumber($lines);

            if ($name !== null) {
                $names[$name['value']] = [
                    'value' => $name['value'],
                    'confidence' => max($names[$name['value']]['confidence'] ?? 0, $name['confidence']),
                ];
            }

            if ($number !== null) {
                $numbers[$number['value']] = [
                    'value' => $number['value'],
                    'confidence' => max($numbers[$number['value']]['confidence'] ?? 0, $number['confidence']),
                ];
            }
        }

        if ($preferredNameAttempts !== []) {
            $names = [];

            foreach ($preferredNameAttempts as $tsvPages) {
                $lines = $this->textParser->linesFromPages($tsvPages);
                $name = $this->textParser->findName($lines);

                if ($name !== null) {
                    $names[$name['value']] = [
                        'value' => $name['value'],
                        'confidence' => max($names[$name['value']]['confidence'] ?? 0, $name['confidence']),
                    ];
                }
            }
        }

        if (count($names) !== 1 || count($numbers) !== 1) {
            return null;
        }

        $name = array_values($names)[0];
        $number = array_values($numbers)[0];
        $confidence = min($name['confidence'], $number['confidence']);
        if ($confidence < 60) {
            return null;
        }

        return [
            'name' => $name['value'],
            'number' => $number['value'],
            'confidence' => round($confidence, 2),
        ];
    }

    /**
     * @param  list<array{text: string, confidence: float}>  $lines
     * @return array{value: string, confidence: float}|null
     */
    private function findPanNumber(array $lines): ?array
    {
        $candidates = [];

        foreach ($this->textParser->adjacentLineWindows($lines, 2) as $line) {
            $compact = mb_strtoupper(preg_replace('/[^A-Z0-9]/i', '', $line['text']) ?? '');

            if (preg_match_all('/[A-Z]{5}\d{4}[A-Z]/', $compact, $matches) === 0) {
                continue;
            }

            foreach ($matches[0] as $number) {
                $candidates[$number] = max($candidates[$number] ?? 0, $line['confidence']);
            }
        }

        if (count($candidates) !== 1) {
            return null;
        }

        $number = (string) array_key_first($candidates);

        return [
            'value' => $number,
            'confidence' => $candidates[$number],
        ];
    }
}
