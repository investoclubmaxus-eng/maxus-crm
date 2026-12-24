<?php

namespace Tests\Unit\CompanyRealEstate;

use App\Services\CompanyRealEstate\AadhaarOcrParser;
use App\Services\CompanyRealEstate\TesseractOcrTextParser;
use PHPUnit\Framework\TestCase;

class AadhaarOcrParserTest extends TestCase
{
    public function test_parse_extracts_name_and_only_the_last_four_digits(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name:'],
                ['1', 'Test'],
                ['1', 'Candidate'],
                ['2', '1234'],
                ['2', '5678'],
                ['2', '9012'],
            ]),
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'last_four' => '9012',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_rejects_multiple_explicit_name_candidates(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name:'],
                ['1', 'Test'],
                ['1', 'Candidate'],
                ['2', 'Name:'],
                ['2', 'Other'],
                ['2', 'Candidate'],
                ['3', '1234'],
                ['3', '5678'],
                ['3', '9012'],
            ]),
        ]);

        $this->assertNull($result);
    }

    public function test_parse_rejects_low_confidence_identity_text(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name:'],
                ['1', 'Test'],
                ['1', 'Candidate'],
                ['2', '1234'],
                ['2', '5678'],
                ['2', '9012'],
            ], 59.9),
        ]);

        $this->assertNull($result);
    }

    public function test_parse_extracts_aadhaar_number_split_across_adjacent_ocr_lines(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parse([
            $this->tsvPage([
                ['1', 'Name: Test Candidate'],
                ['2', '1234'],
                ['3', '5678'],
                ['4', '9012'],
            ]),
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'last_four' => '9012',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_attempts_combines_confident_fields_found_by_different_layouts(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts([
            [$this->tsvPage([
                ['1', 'Name: Test Candidate'],
            ])],
            [$this->tsvPage([
                ['1', '1234'],
                ['2', '5678'],
                ['3', '9012'],
            ])],
        ]);

        $this->assertSame([
            'name' => 'Test Candidate',
            'last_four' => '9012',
            'confidence' => 92.5,
        ], $result);
    }

    public function test_parse_attempts_rejects_conflicting_names_across_layouts(): void
    {
        $parser = new AadhaarOcrParser(new TesseractOcrTextParser);

        $result = $parser->parseAttempts([
            [$this->tsvPage([
                ['1', 'Name: Test Candidate'],
            ])],
            [$this->tsvPage([
                ['1', 'Name: Other Candidate'],
            ])],
            [$this->tsvPage([
                ['1', '1234'],
                ['2', '5678'],
                ['3', '9012'],
            ])],
        ]);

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
