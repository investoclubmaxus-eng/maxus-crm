<?php

namespace App\Services\CompanyRealEstate;

use App\Models\CandidateLoiSubmission;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;

class CandidateIdentityOcrProofService
{
    /**
     * @param  array{name: string, identifier: string, confidence: float}  $extraction
     */
    public function issueExtracted(
        CandidateLoiSubmission $submission,
        UploadedFile $document,
        string $documentType,
        array $extraction
    ): string {
        return $this->issue($submission, $document, $documentType, 'extracted', $extraction);
    }

    public function issueManualReview(
        CandidateLoiSubmission $submission,
        UploadedFile $document,
        string $documentType
    ): string {
        return $this->issue($submission, $document, $documentType, 'manual_review_required', null);
    }

    /**
     * @return array{status: string, name: string|null, identifier: string|null, confidence: float|null}
     */
    public function resolve(
        string $proof,
        CandidateLoiSubmission $submission,
        UploadedFile $document,
        string $documentType
    ): array {
        try {
            $payload = json_decode(Crypt::decryptString($proof), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            $this->invalidProof($documentType);
        }

        $filePath = $document->getRealPath();
        $fileHash = $filePath === false ? false : hash_file('sha256', $filePath);
        $expiresAt = is_array($payload) ? ($payload['expires_at'] ?? null) : null;

        if (
            ! is_array($payload)
            || ($payload['document_type'] ?? null) !== $documentType
            || (int) ($payload['submission_id'] ?? 0) !== (int) $submission->id
            || (int) ($payload['application_id'] ?? 0) !== (int) $submission->application_id
            || (int) ($payload['company_id'] ?? 0) !== (int) $submission->company_id
            || ! is_string($payload['file_hash'] ?? null)
            || ! is_string($fileHash)
            || ! hash_equals($payload['file_hash'], $fileHash)
            || ! is_int($expiresAt)
            || $expiresAt < now()->timestamp
        ) {
            $this->invalidProof($documentType);
        }

        if (($payload['status'] ?? null) === 'manual_review_required') {
            return [
                'status' => 'manual_review_required',
                'name' => null,
                'identifier' => null,
                'confidence' => null,
            ];
        }

        if (
            ($payload['status'] ?? null) !== 'extracted'
            || ! is_string($payload['name'] ?? null)
            || ! is_string($payload['identifier'] ?? null)
            || ! $this->isValidIdentifier($payload['identifier'], $documentType)
            || ! is_numeric($payload['confidence'] ?? null)
            || (float) $payload['confidence'] < 60
            || (float) $payload['confidence'] > 100
        ) {
            $this->invalidProof($documentType);
        }

        return [
            'status' => 'extracted',
            'name' => $payload['name'],
            'identifier' => $payload['identifier'],
            'confidence' => (float) $payload['confidence'],
        ];
    }

    /**
     * @param  array{name: string, identifier: string, confidence: float}|null  $extraction
     */
    private function issue(
        CandidateLoiSubmission $submission,
        UploadedFile $document,
        string $documentType,
        string $status,
        ?array $extraction
    ): string {
        $filePath = $document->getRealPath();
        $fileHash = $filePath === false ? false : hash_file('sha256', $filePath);

        if (! is_string($fileHash)) {
            throw ValidationException::withMessages([
                $this->documentField($documentType) => ['The uploaded identity document could not be verified. Upload it again.'],
            ]);
        }

        $payload = [
            'submission_id' => $submission->id,
            'application_id' => $submission->application_id,
            'company_id' => $submission->company_id,
            'document_type' => $documentType,
            'file_hash' => $fileHash,
            'status' => $status,
            'expires_at' => now()->addMinutes(15)->timestamp,
        ];

        if ($extraction !== null) {
            $payload['name'] = $extraction['name'];
            $payload['identifier'] = $extraction['identifier'];
            $payload['confidence'] = $extraction['confidence'];
        }

        return Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function isValidIdentifier(string $identifier, string $documentType): bool
    {
        return match ($documentType) {
            'aadhaar' => preg_match('/^\d{4}$/D', $identifier) === 1,
            'pan' => preg_match('/^[A-Z]{5}\d{4}[A-Z]$/D', $identifier) === 1,
            default => false,
        };
    }

    private function documentField(string $documentType): string
    {
        return $documentType === 'pan' ? 'pan_document' : 'identity_document';
    }

    private function invalidProof(string $documentType): never
    {
        $field = $documentType === 'pan' ? 'pan_ocr_proof' : 'aadhaar_ocr_proof';
        $documentName = $documentType === 'pan' ? 'PAN' : 'Aadhaar';

        throw ValidationException::withMessages([
            $field => ["Scan this {$documentName} document again before submitting."],
        ]);
    }
}
