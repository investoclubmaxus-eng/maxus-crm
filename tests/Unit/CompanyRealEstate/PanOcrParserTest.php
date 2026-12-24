<?php

namespace Tests\Unit\CompanyRealEstate;

use App\Services\CompanyRealEstate\PanOcrParser;
use App\Services\CompanyRealEstate\TesseractOcrTextParser;
use PHPUnit\Framework\TestCase;

class PanOcrParserTest extends TestCase
{
    public function test_parse_extracts_pan_name_and_valid_pan_number(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name: Test Candidate'],
                ['2', 'ABCDE1234F'],
            ]),
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'number' => 'ABCDE1234F',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_rejects_multiple_pan_numbers(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name: Test Candidate'],
                ['2', 'ABCDE1234F'],
                ['3', 'FGHIJ5678K'],
            ]),
        ]);

        $this->assertNull($result);
    }

    public function test_parse_extracts_pan_number_split_across_adjacent_ocr_lines(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name: Test Candidate'],
                ['2', 'ABCDE'],
                ['3', '1234F'],
            ]),
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'number' => 'ABCDE1234F',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_attempts_combines_confident_fields_found_by_different_layouts(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts([
            [$this->tsvPage([
                ['1', 'Name: Test Candidate'],
            ])],
            [$this->tsvPage([
                ['1', 'ABCDE1234F'],
            ])],
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'number' => 'ABCDE1234F',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_attempts_rejects_conflicting_pan_numbers_across_layouts(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts([
            [$this->tsvPage([
                ['1', 'Name: Test Candidate'],
                ['2', 'ABCDE1234F'],
            ])],
            [$this->tsvPage([
                ['1', 'FGHIJ5678K'],
            ])],
        ]);

        $this->assertNull($result);
    }

    public function test_parse_attempts_uses_focused_name_read_and_keeps_pan_from_full_card(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts(
            [[$this->tsvPage([
                ['1', 'Name: Misread Candidate'],
                ['2', 'ABCDE1234F'],
            ])]],
            [[$this->tsvPage([
                ['1', 'Name: Correct Candidate'],
            ])]]
        );

        $this->assertSame([
            'name' => 'Correct Candidate',
            'number' => 'ABCDE1234F',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_attempts_rejects_conflicting_focused_name_reads(): void
    {
        $parser = new PanOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts(
            [[$this->tsvPage([
                ['1', 'Name: Full Card Candidate'],
                ['2', 'ABCDE1234F'],
            ])]],
            [
                [$this->tsvPage([
                    ['1', 'Name: First Candidate'],
                ])],
                [$this->tsvPage([
                    ['1', 'Name: Second Candidate'],
                ])],
            ]
        );

        $this->assertNull($result);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $wordsByLine
     */
    private function tsvPage(array $wordsByLine, float $confidence = 92.5): string
    {
        $rows = ['level	page_num	block_num	par_num	line_num	word_num	left	top	width	height	conf	text'];

        foreach ($wordsByLine as $index => [$line, $word]) {
            $rows[] = implode("\t", [
                '5',
                '1',
                '1',
                '1',
                $line,
                (string) ($index + 1),
                '0',
                '0',
                '0',
                '0',
                (string) $confidence,
                $word,
            ]);
        }

        return implode("\n", $rows);
    }
}
