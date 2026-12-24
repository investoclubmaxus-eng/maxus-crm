<?php

namespace App\Services\CompanyRealEstate;

use App\Exceptions\AadhaarOcrException;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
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
}
