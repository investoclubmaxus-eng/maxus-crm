<?php

namespace Tests\Unit\CompanyRealEstate;

use App\Services\CompanyRealEstate\TesseractOcrTextParser;
use PHPUnit\Framework\TestCase;

class TesseractOcrTextParserTest extends TestCase
{
    public function test_finds_bounds_for_the_detected_name_line(): void
    {
        $parser = new TesseractOcrTextParser;
        $tsv = $this->tsvPage([
            ['Name:', 10, 20, 30, 10],
            ['Example', 45, 20, 70, 10],
            ['Person', 120, 20, 50, 10],
        ]);

        $result = $parser->findNameLineBounds($tsv);

        $this->assertSame([
            'value' => 'Example Person',
            'confidence' => 92.5,
            'left' => 10,
            'top' => 20,
            'width' => 160,
            'height' => 10,
        ], $result);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3: int, 4: int}>  $words
     */
    private function tsvPage(array $words): string
    {
        $rows = ['level	page_num	block_num	par_num	line_num	word_num	left	top	width	height	conf	text'];

        foreach ($words as $index => [$word, $left, $top, $width, $height]) {
            $rows[] = implode("\t", [
                '5',
                '1',
                '1',
                '1',
                '1',
                (string) ($index + 1),
                (string) $left,
                (string) $top,
                (string) $width,
                (string) $height,
                '92.5',
                $word,
            ]);
        }

        return implode("\n", $rows);
    }
}
