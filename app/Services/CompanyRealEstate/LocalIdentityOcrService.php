<?php

namespace App\Services\CompanyRealEstate;

use App\Exceptions\AadhaarOcrException;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class LocalIdentityOcrService
{
    public function __construct(
        private AadhaarOcrParser $aadhaarParser,
        private PanOcrParser $panParser,
        private TesseractOcrTextParser $textParser
    ) {}

    /**
     * @return array{name: string, last_four: string, confidence: float}|null
     */
    public function extractAadhaar(UploadedFile $document): ?array
    {
        $attempts = [];

        foreach ($this->recognizePageSets($document) as $pages) {
            $extraction = $this->aadhaarParser->parse($pages);
            if ($extraction !== null) {
                return $extraction;
            }

            $attempts[] = $pages;
        }

        $extraction = $this->aadhaarParser->parseAttempts($attempts);
        if ($extraction !== null) {
            return $extraction;
        }

        if ($this->usesOcrSpace()) {
            $this->logOcrSpaceParseFailure('aadhaar', $attempts);

            return null;
        }

        if ($document->getMimeType() === 'application/pdf') {
            $path = $document->getRealPath();
            if ($path === false) {
                throw new AadhaarOcrException('The uploaded identity document could not be read.');
            }

            $embeddedImageAttempts = iterator_to_array($this->recognizeEmbeddedPdfImages($path), false);

            return $this->aadhaarParser->parseAttempts($embeddedImageAttempts);
        }

        return null;
    }

    /**
     * @return array{name: string, number: string, confidence: float}|null
     */
    public function extractPan(UploadedFile $document): ?array
    {
        $attempts = [];

        foreach ($this->recognizePageSets($document) as $pages) {
            $extraction = $this->panParser->parse($pages);
            if ($extraction !== null) {
                return $extraction;
            }

            $attempts[] = $pages;
        }

        $extraction = $this->panParser->parseAttempts($attempts);
        if ($extraction !== null) {
            return $extraction;
        }

        if ($this->usesOcrSpace()) {
            $this->logOcrSpaceParseFailure('pan', $attempts);

            return null;
        }

        if ($document->getMimeType() === 'application/pdf') {
            $path = $document->getRealPath();
            if ($path === false) {
                throw new AadhaarOcrException('The uploaded identity document could not be read.');
            }

            $embeddedImageAttempts = iterator_to_array($this->recognizeEmbeddedPdfImages($path), false);
            $extraction = $this->panParser->parseAttempts($embeddedImageAttempts);
            if ($extraction !== null) {
                return $extraction;
            }

            $centerCropAttempts = $this->recognizePanPdfCenterCrops($path);

            return $this->panParser->parseAttempts(
                $centerCropAttempts['attempts'],
                $centerCropAttempts['preferred_name_attempts']
            );
        }

        return null;
    }

    /**
     * @return Generator<int, list<string>, mixed, void>
     */
    private function recognizePageSets(UploadedFile $document): Generator
    {
        if ($this->usesOcrSpace()) {
            yield from $this->recognizeWithOcrSpace($document);

            return;
        }

        $path = $document->getRealPath();
        if ($path === false) {
            throw new AadhaarOcrException('The uploaded identity document could not be read.');
        }

        if ($document->getMimeType() !== 'application/pdf') {
            foreach ([6, 11, 3, 1] as $pageSegmentationMode) {
                yield [$this->recognizeImage($path, $pageSegmentationMode)];
            }

            return;
        }

        yield from $this->recognizePdf($path);
    }

    /**
     * @return Generator<int, list<string>, mixed, void>
     */
    private function recognizePdf(string $pdfPath): Generator
    {
        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'maxus-identity-ocr-'.Str::uuid();
        if (! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            throw new AadhaarOcrException('Document scanning is temporarily unavailable.');
        }

        try {
            $pdfInfo = $this->runProcess([
                (string) config('services.local_ocr.pdfinfo_binary'),
                $pdfPath,
            ]);

            if (preg_match('/^Pages:\s*(\d+)/mi', $pdfInfo->getOutput(), $matches) !== 1) {
                throw new AadhaarOcrException('The uploaded PDF could not be read. Upload a clearer document.');
            }

            $pageCount = (int) $matches[1];
            if ($pageCount < 1 || $pageCount > 2) {
                throw new AadhaarOcrException('Upload an identity PDF containing no more than two pages.');
            }

            $imagePrefix = $temporaryDirectory.DIRECTORY_SEPARATOR.'page';
            $this->runProcess([
                (string) config('services.local_ocr.pdftoppm_binary'),
                '-f',
                '1',
                '-l',
                (string) $pageCount,
                '-r',
                '300',
                '-png',
                $pdfPath,
                $imagePrefix,
            ]);

            $imagePaths = glob($imagePrefix.'-*.png') ?: [];
            sort($imagePaths, SORT_NATURAL);
            if (count($imagePaths) !== $pageCount) {
                throw new AadhaarOcrException('The uploaded PDF could not be processed. Upload a clearer document.');
            }

            foreach ([6, 11, 3, 1] as $pageSegmentationMode) {
                $pages = [];
                foreach ($imagePaths as $imagePath) {
                    $pages[] = $this->recognizeImage($imagePath, $pageSegmentationMode);
                }

                yield $pages;
            }
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

    /**
     * @return Generator<int, list<string>, mixed, void>
     */
    private function recognizeEmbeddedPdfImages(string $pdfPath): Generator
    {
        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'maxus-identity-ocr-images-'.Str::uuid();
        if (! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            throw new AadhaarOcrException('Document scanning is temporarily unavailable.');
        }

        try {
            $imagePrefix = $temporaryDirectory.DIRECTORY_SEPARATOR.'embedded';
            $this->runProcess([
                $this->pdfImagesBinary(),
                '-png',
                $pdfPath,
                $imagePrefix,
            ]);

            $imagePaths = array_values(array_filter(
                glob($imagePrefix.'-*') ?: [],
                'is_file'
            ));
            usort($imagePaths, static fn (string $first, string $second): int => filesize($second) <=> filesize($first));
            $imagePaths = array_slice($imagePaths, 0, 2);

            if ($imagePaths === []) {
                return;
            }

            foreach ([6, 11, 3, 1] as $pageSegmentationMode) {
                $pages = [];
                foreach ($imagePaths as $imagePath) {
                    $pages[] = $this->recognizeImage($imagePath, $pageSegmentationMode);
                }

                yield $pages;
            }
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

    private function pdfImagesBinary(): string
    {
        $binaryName = PHP_OS_FAMILY === 'Windows' ? 'pdfimages.exe' : 'pdfimages';
        $siblingBinary = dirname((string) config('services.local_ocr.pdfinfo_binary'))
            .DIRECTORY_SEPARATOR
            .$binaryName;

        return is_file($siblingBinary) ? $siblingBinary : 'pdfimages';
    }

    /**
     * @return array{attempts: list<list<string>>, preferred_name_attempts: list<list<string>>}
     */
    private function recognizePanPdfCenterCrops(string $pdfPath): array
    {
        $pdfInfo = $this->runProcess([
            (string) config('services.local_ocr.pdfinfo_binary'),
            $pdfPath,
        ]);

        if (
            preg_match('/^Pages:\s*(\d+)/mi', $pdfInfo->getOutput(), $pageMatches) !== 1
            || preg_match('/^Page size:\s*([\d.]+)\s+x\s+([\d.]+)\s+pts/mi', $pdfInfo->getOutput(), $sizeMatches) !== 1
        ) {
            return ['attempts' => [], 'preferred_name_attempts' => []];
        }

        $pageCount = (int) $pageMatches[1];
        $pageWidth = (float) $sizeMatches[1];
        $pageHeight = (float) $sizeMatches[2];
        if ($pageCount < 1 || $pageCount > 2 || $pageHeight <= $pageWidth) {
            return ['attempts' => [], 'preferred_name_attempts' => []];
        }

        $renderedWidth = (int) round($pageWidth / 72 * 300);
        $renderedHeight = (int) round($pageHeight / 72 * 300);
        // PAN photos are often centered on portrait PDF pages with broad margins.
        $cropX = (int) round($renderedWidth * 0.242);
        $cropY = (int) round($renderedHeight * 0.385);
        $cropWidth = (int) round($renderedWidth * 0.685);
        $cropHeight = (int) round($renderedHeight * 0.285);

        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'maxus-pan-ocr-crop-'.Str::uuid();
        if (! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            throw new AadhaarOcrException('Document scanning is temporarily unavailable.');
        }

        try {
            $imagePrefix = $temporaryDirectory.DIRECTORY_SEPARATOR.'page';
            $this->runProcess([
                (string) config('services.local_ocr.pdftoppm_binary'),
                '-f',
                '1',
                '-l',
                (string) $pageCount,
                '-r',
                '300',
                '-x',
                (string) $cropX,
                '-y',
                (string) $cropY,
                '-W',
                (string) $cropWidth,
                '-H',
                (string) $cropHeight,
                '-png',
                $pdfPath,
                $imagePrefix,
            ]);

            $imagePaths = glob($imagePrefix.'-*.png') ?: [];
            sort($imagePaths, SORT_NATURAL);
            if (count($imagePaths) !== $pageCount) {
                return ['attempts' => [], 'preferred_name_attempts' => []];
            }

            $attempts = [[], []];
            $preferredNamePages = [];
            foreach ($imagePaths as $pageIndex => $imagePath) {
                $nameLayout = $this->recognizeImage($imagePath, 4);
                $attempts[0][] = $nameLayout;
                $attempts[1][] = $this->recognizeImage($imagePath, 1);

                $nameBounds = $this->textParser->findNameLineBounds($nameLayout);
                if ($nameBounds === null) {
                    continue;
                }

                $nameCropX = $cropX + max(0, $nameBounds['left'] - 50);
                $nameCropY = $cropY + max(0, $nameBounds['top'] - 40);
                $nameCropWidth = min($nameBounds['width'] + 100, $renderedWidth - $nameCropX);
                $nameCropHeight = min($nameBounds['height'] + 80, $renderedHeight - $nameCropY);
                if ($nameCropWidth <= 0 || $nameCropHeight <= 0) {
                    continue;
                }

                $nameImagePrefix = $temporaryDirectory.DIRECTORY_SEPARATOR.'name-'.$pageIndex;
                $this->runProcess([
                    (string) config('services.local_ocr.pdftoppm_binary'),
                    '-f',
                    (string) ($pageIndex + 1),
                    '-l',
                    (string) ($pageIndex + 1),
                    '-r',
                    '300',
                    '-x',
                    (string) $nameCropX,
                    '-y',
                    (string) $nameCropY,
                    '-W',
                    (string) $nameCropWidth,
                    '-H',
                    (string) $nameCropHeight,
                    '-png',
                    $pdfPath,
                    $nameImagePrefix,
                ]);

                $nameImagePaths = glob($nameImagePrefix.'-*.png') ?: [];
                if (count($nameImagePaths) === 1) {
                    $preferredNamePages[] = $this->recognizeImage($nameImagePaths[0], 6);
                }
            }

            return [
                'attempts' => $attempts,
                'preferred_name_attempts' => $preferredNamePages === [] ? [] : [$preferredNamePages],
            ];
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

    private function recognizeImage(string $imagePath, int $pageSegmentationMode): string
    {
        return $this->runProcess([
            (string) config('services.local_ocr.tesseract_binary'),
            $imagePath,
            'stdout',
            '-l',
            'eng',
            '--dpi',
            '300',
            '--psm',
            (string) $pageSegmentationMode,
            'tsv',
        ])->getOutput();
    }

    /**
     * @param  list<string>  $command
     */
    private function runProcess(array $command): Process
    {
        $process = new Process($command);
        $process->setTimeout((float) config('services.local_ocr.timeout_seconds', 45));

        try {
            $process->mustRun();
        } catch (ProcessStartFailedException $exception) {
            throw new AadhaarOcrException(
                'Local document scanning is unavailable. You may request authorized manual review.',
                0,
                $exception
            );
        } catch (ProcessTimedOutException $exception) {
            throw new AadhaarOcrException(
                'Document scanning took too long. Upload a clearer document or request authorized manual review.',
                0,
                $exception
            );
        } catch (ProcessFailedException $exception) {
            throw new AadhaarOcrException(
                'The document could not be read. Upload a clearer document or request authorized manual review.',
                0,
                $exception
            );
        }

        return $process;
    }

    private function usesOcrSpace(): bool
    {
        return trim((string) config('services.ocr_space.api_key')) !== '';
    }

    /**
     * @return Generator<int, list<string>, mixed, void>
     */
    private function recognizeWithOcrSpace(UploadedFile $document): Generator
    {
        $path = $document->getRealPath();
        if ($path === false) {
            throw new AadhaarOcrException('The uploaded identity document could not be read.');
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new AadhaarOcrException('The uploaded identity document could not be read.');
        }

        $filename = $document->getClientOriginalName();
        if ($filename === '') {
            $extension = $document->guessExtension() ?: 'bin';
            $filename = 'document.'.$extension;
        }

        $isPdf = $document->getMimeType() === 'application/pdf';

        foreach ([2, 1] as $engine) {
            $pages = $this->requestOcrSpace($contents, $filename, $engine, $isPdf);
            if ($pages !== []) {
                yield $pages;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function requestOcrSpace(string $contents, string $filename, int $engine, bool $isPdf): array
    {
        $apiKey = trim((string) config('services.ocr_space.api_key'));
        $endpoint = (string) config('services.ocr_space.endpoint', 'https://api.ocr.space/parse/image');
        $timeout = (int) config('services.ocr_space.timeout_seconds', 45);

        try {
            $response = Http::withHeaders([
                'apikey' => $apiKey,
            ])
                ->withOptions([
                    'verify' => $this->resolveSslVerifyOption(),
                ])
                ->timeout($timeout)
                ->attach('file', $contents, $filename)
                ->post($endpoint, [
                    'language' => 'eng',
                    'isOverlayRequired' => 'true',
                    'detectOrientation' => 'true',
                    'scale' => 'true',
                    'OCREngine' => (string) $engine,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('OCR.space connection failed', [
                'engine' => $engine,
                'message' => $exception->getMessage(),
            ]);

            if (str_contains(strtolower($exception->getMessage()), 'timed out')) {
                throw new AadhaarOcrException(
                    'Document scanning took too long. Upload a clearer document or request authorized manual review.',
                    0,
                    $exception
                );
            }

            throw new AadhaarOcrException(
                'Document scanning is temporarily unavailable. You may request authorized manual review.',
                0,
                $exception
            );
        }

        if ($response->failed()) {
            Log::warning('OCR.space HTTP error', [
                'engine' => $engine,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new AadhaarOcrException(
                'Document scanning is temporarily unavailable. You may request authorized manual review.'
            );
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new AadhaarOcrException(
                'The document could not be read. Upload a clearer document or request authorized manual review.'
            );
        }

        if (($payload['IsErroredOnProcessing'] ?? false) === true) {
            $errorMessage = is_array($payload['ErrorMessage'] ?? null)
                ? implode(' ', $payload['ErrorMessage'])
                : (string) ($payload['ErrorMessage'] ?? '');

            if (stripos($errorMessage, 'file size') !== false) {
                throw new AadhaarOcrException(
                    'The uploaded document exceeds the OCR file size limit. Upload a smaller file or request authorized manual review.'
                );
            }

            throw new AadhaarOcrException(
                'The document could not be read. Upload a clearer document or request authorized manual review.'
            );
        }

        $parsedResults = $payload['ParsedResults'] ?? [];
        if (! is_array($parsedResults) || $parsedResults === []) {
            return [];
        }

        if ($isPdf && count($parsedResults) > 2) {
            throw new AadhaarOcrException('Upload an identity PDF containing no more than two pages.');
        }

        $pages = [];
        foreach (array_values($parsedResults) as $pageIndex => $result) {
            if (! is_array($result)) {
                continue;
            }

            $tsv = $this->convertOcrSpaceResultToTsv($result, $pageIndex + 1);
            if ($tsv !== '') {
                $pages[] = $tsv;
            }
        }

        return $pages;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function convertOcrSpaceResultToTsv(array $result, int $pageNumber): string
    {
        $exitCode = (int) ($result['FileParseExitCode'] ?? 0);
        if (! in_array($exitCode, [1, 2], true)) {
            return '';
        }

        $confidence = $exitCode === 1 ? '85.00' : '75.00';
        $rows = [];
        $overlayLines = $result['TextOverlay']['Lines'] ?? null;

        if (is_array($overlayLines) && $overlayLines !== []) {
            foreach (array_values($overlayLines) as $lineIndex => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $lineNumber = $lineIndex + 1;
                $words = $line['Words'] ?? [];

                if (is_array($words) && $words !== []) {
                    foreach (array_values($words) as $wordIndex => $word) {
                        if (! is_array($word)) {
                            continue;
                        }

                        $wordText = trim((string) ($word['WordText'] ?? ''));
                        if ($wordText === '') {
                            continue;
                        }

                        $rows[] = implode("\t", [
                            '5',
                            (string) $pageNumber,
                            '1',
                            '1',
                            (string) $lineNumber,
                            (string) ($wordIndex + 1),
                            (string) (int) round((float) ($word['Left'] ?? 0)),
                            (string) (int) round((float) ($word['Top'] ?? 0)),
                            (string) (int) round((float) ($word['Width'] ?? 0)),
                            (string) (int) round((float) ($word['Height'] ?? 0)),
                            $confidence,
                            $wordText,
                        ]);
                    }

                    continue;
                }

                $lineText = trim((string) ($line['LineText'] ?? ''));
                if ($lineText === '') {
                    continue;
                }

                foreach (preg_split('/\s+/u', $lineText) ?: [] as $wordIndex => $wordText) {
                    $rows[] = implode("\t", [
                        '5',
                        (string) $pageNumber,
                        '1',
                        '1',
                        (string) $lineNumber,
                        (string) ($wordIndex + 1),
                        '0',
                        '0',
                        '0',
                        '0',
                        $confidence,
                        $wordText,
                    ]);
                }
            }

            return implode("\n", $rows);
        }

        $parsedText = trim((string) ($result['ParsedText'] ?? ''));
        if ($parsedText === '') {
            return '';
        }

        foreach (preg_split('/\r\n|\n|\r/', $parsedText) ?: [] as $lineIndex => $lineText) {
            $lineText = trim($lineText);
            if ($lineText === '') {
                continue;
            }

            $lineNumber = $lineIndex + 1;
            foreach (preg_split('/\s+/u', $lineText) ?: [] as $wordIndex => $wordText) {
                $rows[] = implode("\t", [
                    '5',
                    (string) $pageNumber,
                    '1',
                    '1',
                    (string) $lineNumber,
                    (string) ($wordIndex + 1),
                    '0',
                    '0',
                    '0',
                    '0',
                    $confidence,
                    $wordText,
                ]);
            }
        }

        return implode("\n", $rows);
    }

    /**
     * @param  list<list<string>>  $attempts
     */
    private function logOcrSpaceParseFailure(string $documentType, array $attempts): void
    {
        $summary = [];

        foreach ($attempts as $attemptIndex => $pages) {
            $lines = $this->textParser->linesFromPages($pages);
            $name = $this->textParser->findName($lines);
            $lineReasons = [];
            foreach ($lines as $idx => $line) {
                $text = $line['text'];
                $words = preg_split('/\s+/u', trim($text)) ?: [];
                $wordShapes = array_map(
                    static fn (string $w): string => preg_replace('/\p{L}/u', 'A', preg_replace('/\d/', '0', $w) ?? $w) ?? $w,
                    $words
                );
                $lineReasons[] = [
                    'i' => $idx,
                    'shapes' => $wordShapes,
                    'has_marker' => preg_match('/\b(?:father(?:\'?s)?\s+name|dob|date of birth|year of birth|male|female|permanent\s+account\s+number)\b|\b\d{2}[\/\-]\d{2}[\/\-]\d{4}\b/iu', $text) === 1,
                ];
            }
            $summary[] = [
                'attempt' => $attemptIndex,
                'page_count' => count($pages),
                'line_count' => count($lines),
                'name_found' => $name !== null,
                'lines' => $lineReasons,
            ];
        }

        Log::info('OCR.space extraction returned null', [
            'document_type' => $documentType,
            'attempts' => $summary,
        ]);
    }

    private function resolveSslVerifyOption(): bool|string
    {
        if (trim((string) ini_get('curl.cainfo')) !== '' || trim((string) ini_get('openssl.cafile')) !== '') {
            return true;
        }

        foreach ([
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return true;
    }
}
