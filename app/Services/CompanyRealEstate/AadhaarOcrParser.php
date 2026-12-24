<?php

namespace App\Services\CompanyRealEstate;

class AadhaarOcrParser
{
    public function __construct(private TesseractOcrTextParser $textParser) {}

    /**
     * @param  list<string>  $tsvPages
     * @return array{name: string, last_four: string, confidence: float}|null
     */
    public function parse(array $tsvPages): ?array
    {
        return $this->parseAttempts([$tsvPages]);
    }

    /**
     * @param  list<list<string>>  $attempts
     * @return array{name: string, last_four: string, confidence: float}|null
     */
    public function parseAttempts(array $attempts): ?array
    {
        $names = [];
        $numbers = [];

        foreach ($attempts as $tsvPages) {
            $lines = $this->textParser->linesFromPages($tsvPages);
            $name = $this->textParser->findName($lines);
            $number = $this->findLastFour($lines);

            if ($name !== null) {
                $names[$name['value']] = [
                    'value' => $name['value'],
                    'confidence' => max($names[$name['value']]['confidence'] ?? 0, $name['confidence']),
                ];
            }

            if ($number !== null) {
                $numberKey = 'last-four:'.$number['value'];
                $numbers[$numberKey] = [
                    'value' => $number['value'],
                    'confidence' => max($numbers[$numberKey]['confidence'] ?? 0, $number['confidence']),
                ];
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
            'last_four' => $number['value'],
            'confidence' => round($confidence, 2),
        ];
    }

    /**
     * @param  list<array{text: string, confidence: float}>  $lines
     * @return array{value: string, confidence: float}|null
     */
    private function findLastFour(array $lines): ?array
    {
        $candidates = [];

        foreach ($this->textParser->adjacentLineWindows($lines, 3) as $line) {
            $compact = preg_replace('/[\s\p{Z}-]+/u', '', $line['text']) ?? '';
            if (preg_match_all('/(?<!\d)\d{12}(?!\d)/', $compact, $fullNumbers) > 0) {
                foreach ($fullNumbers[0] as $fullNumber) {
                    $lastFour = substr($fullNumber, -4);
                    $candidateKey = 'last-four:'.$lastFour;
                    $candidates[$candidateKey] = [
                        'value' => $lastFour,
                        'confidence' => max($candidates[$candidateKey]['confidence'] ?? 0, $line['confidence']),
                    ];
                }
            }

            if (preg_match_all('/(?:[xX*]{4}[\s-]*){2}(\d{4})/u', $line['text'], $maskedNumbers) > 0) {
                foreach ($maskedNumbers[1] as $lastFour) {
                    $candidateKey = 'last-four:'.$lastFour;
                    $candidates[$candidateKey] = [
                        'value' => $lastFour,
                        'confidence' => max($candidates[$candidateKey]['confidence'] ?? 0, $line['confidence']),
                    ];
                }
            }
        }

        if (count($candidates) !== 1) {
            return null;
        }

        return array_values($candidates)[0];
    }
}
