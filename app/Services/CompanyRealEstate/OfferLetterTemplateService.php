<?php

namespace App\Services\CompanyRealEstate;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\OfferLetterTemplate;
use App\Models\OfferLetterTemplateVersion;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class OfferLetterTemplateService
{
    private const SAFE_HTML_TAGS = [
        'a', 'b', 'blockquote', 'br', 'code', 'del', 'em', 'h1', 'h2', 'h3',
        'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 's',
        'strong', 'u', 'ul',
    ];

    private const VERSION_FIELDS = [
        'name',
        'company_name',
        'company_address',
        'company_email',
        'company_phone',
        'logo_path',
        'authorized_person_name',
        'authorized_person_designation',
        'authorized_person_signature_path',
        'content_html',
    ];

    private const EDITABLE_VERSION_FIELDS = [
        'name',
        'authorized_person_designation',
        'content_html',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function index(Company $company): array
    {
        return OfferLetterTemplate::on('tenant')
            ->where('company_id', $company->id)
            ->orderBy('template_type')
            ->get()
            ->map(fn (OfferLetterTemplate $template): array => $this->serialize(
                $template,
                $template->versions()->first()
            ))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Company $company, int $templateId): array
    {
        $template = $this->findTemplate($company, $templateId);

        return $this->serialize($template, $template->versions()->first());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(Company $company, User $user, array $data): array
    {
        $signaturePath = $this->storeSignature($company, $data['signature_image'] ?? null);
        unset($data['signature_image']);
        $data['authorized_person_signature_path'] = $signaturePath;

        try {
            return DB::connection('tenant')->transaction(function () use ($company, $user, $data): array {
                $alreadyExists = OfferLetterTemplate::on('tenant')
                    ->where('company_id', $company->id)
                    ->where('template_type', $data['template_type'])
                    ->exists();

                if ($alreadyExists) {
                    throw ValidationException::withMessages([
                        'template_type' => ['A template for this candidate type already exists for the selected company.'],
                    ]);
                }

                $template = OfferLetterTemplate::on('tenant')->create([
                    'company_id' => $company->id,
                    'template_type' => $data['template_type'],
                    'is_active' => true,
                    'created_by' => $user->id,
                ]);

                $version = $template->versions()->create([
                    ...$this->initialVersionValues($company, $data),
                    'version' => 1,
                    'created_by' => $user->id,
                ]);

                $this->writeAudit($company, $user, 'created', $template, null, [
                    'template_type' => $template->template_type,
                    'version' => $version->version,
                ]);

                return $this->serialize($template, $version);
            });
        } catch (Throwable $exception) {
            if ($signaturePath !== null) {
                Storage::disk('public')->delete($signaturePath);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(Company $company, User $user, int $templateId, array $data): array
    {
        $signatureImage = $data['signature_image'] ?? null;
        $removeSignature = (bool) ($data['remove_signature_image'] ?? false);

        if ($signatureImage !== null && $removeSignature) {
            throw ValidationException::withMessages([
                'signature_image' => ['Upload a signature image or remove the current one, not both.'],
            ]);
        }

        $signaturePath = $this->storeSignature($company, $signatureImage);
        unset($data['signature_image'], $data['remove_signature_image']);
        $changes = Arr::only($data, self::EDITABLE_VERSION_FIELDS);
        if ($signaturePath !== null) {
            $changes['authorized_person_signature_path'] = $signaturePath;
        } elseif ($removeSignature) {
            $changes['authorized_person_signature_path'] = null;
        }

        if ($changes === []) {
            throw ValidationException::withMessages([
                'template' => ['Provide at least one template field to create a new version.'],
            ]);
        }

        try {
            return DB::connection('tenant')->transaction(function () use (
                $company,
                $user,
                $templateId,
                $changes
            ): array {
                $template = OfferLetterTemplate::on('tenant')
                    ->where('company_id', $company->id)
                    ->whereKey($templateId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentVersion = $template->versions()->firstOrFail();
                $nextVersion = $template->versions()->create([
                    ...array_replace(
                        Arr::only($currentVersion->getAttributes(), self::VERSION_FIELDS),
                        $changes,
                        $this->companyDetails($company)
                    ),
                    'authorized_person_name' => null,
                    'version' => $currentVersion->version + 1,
                    'created_by' => $user->id,
                ]);

                $this->writeAudit($company, $user, 'version_created', $template, [
                    'version' => $currentVersion->version,
                ], [
                    'version' => $nextVersion->version,
                ]);

                return $this->serialize($template, $nextVersion);
            });
        } catch (Throwable $exception) {
            if ($signaturePath !== null) {
                Storage::disk('public')->delete($signaturePath);
            }

            throw $exception;
        }
    }

    public function updateStatus(
        Company $company,
        User $user,
        int $templateId,
        bool $isActive
    ): array {
        return DB::connection('tenant')->transaction(function () use (
            $company,
            $user,
            $templateId,
            $isActive
        ): array {
            $template = OfferLetterTemplate::on('tenant')
                ->where('company_id', $company->id)
                ->whereKey($templateId)
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $template->is_active;

            if ($isActive) {
                $currentVersion = $template->versions()->first();

                if (! $currentVersion || blank($currentVersion->content_html)) {
                    throw ValidationException::withMessages([
                        'is_active' => ['Add letter content before activating this template.'],
                    ]);
                }
            }

            if ($previousStatus !== $isActive) {
                $template->update(['is_active' => $isActive]);

                $this->writeAudit($company, $user, 'status_changed', $template, [
                    'is_active' => $previousStatus,
                ], [
                    'is_active' => $isActive,
                ]);
            }

            $template->refresh();

            return $this->serialize($template, $template->versions()->first());
        });
    }

    public function history(Company $company, int $templateId): LengthAwarePaginator
    {
        $template = $this->findTemplate($company, $templateId);

        return $template->versions()->paginate(25);
    }

    /**
     * @return array{company_name: string, company_address: ?string, company_email: ?string, company_phone: ?string, logo_path: ?string}
     */
    public function companyDetails(Company $company): array
    {
        return [
            'company_name' => $company->name,
            'company_address' => $this->companyAddress($company),
            'company_email' => $company->email,
            'company_phone' => $company->phone,
            'logo_path' => $company->logo_path,
        ];
    }

    public function logoDataUri(?string $logoPath): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        if (blank($logoPath) || str_contains($logoPath, '..') || str_contains($logoPath, '\\')) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($logoPath)) {
            return null;
        }

        $mimeType = $disk->mimeType($logoPath);
        if (! in_array($mimeType, ['image/gif', 'image/jpeg', 'image/png'], true)) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode($disk->get($logoPath));
    }

    public function signatureImageHtml(?string $signaturePath): string
    {
        if (! extension_loaded('gd')) {
            return '';
        }

        if (blank($signaturePath)) {
            return '';
        }

        if (str_contains($signaturePath, '..') || str_contains($signaturePath, '\\')) {
            throw new RuntimeException('The authorized signature image path is invalid.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($signaturePath)) {
            throw new RuntimeException('The authorized signature image could not be found.');
        }

        $mimeType = $disk->mimeType($signaturePath);
        if ($mimeType !== 'image/jpeg') {
            throw new RuntimeException('The authorized signature must be a JPEG image.');
        }

        $dataUri = 'data:'.$mimeType.';base64,'.base64_encode($disk->get($signaturePath));

        return '<img src="'.e($dataUri).'" alt="Authorized signature" style="max-height: 70px; max-width: 180px;">';
    }

    public function sanitizeContentHtml(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                '<?xml encoding="UTF-8"><!DOCTYPE html><html><body>'.$html.'</body></html>',
                LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body) {
            return '';
        }

        foreach (iterator_to_array($body->childNodes) as $node) {
            $this->sanitizeNode($node);
        }

        $content = '';
        foreach ($body->childNodes as $node) {
            $content .= $document->saveHTML($node);
        }

        return $content;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(
        OfferLetterTemplate $template,
        ?OfferLetterTemplateVersion $version
    ): array {
        return [
            'id' => $template->id,
            'company_id' => $template->company_id,
            'template_type' => $template->template_type,
            'is_active' => $template->is_active,
            'current_version' => $version,
        ];
    }

    private function findTemplate(Company $company, int $templateId): OfferLetterTemplate
    {
        return OfferLetterTemplate::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($templateId)
            ->firstOrFail();
    }

    private function sanitizeNode(DOMNode $node): void
    {
        if (! $node instanceof DOMElement) {
            if ($node->nodeType === XML_COMMENT_NODE && $node->parentNode) {
                $node->parentNode->removeChild($node);
            }

            return;
        }

        $tag = strtolower($node->tagName);

        if (! in_array($tag, self::SAFE_HTML_TAGS, true)) {
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math'], true)) {
                $node->parentNode?->removeChild($node);

                return;
            }

            foreach (iterator_to_array($node->childNodes) as $child) {
                $this->sanitizeNode($child);
            }

            while ($node->firstChild) {
                $node->parentNode?->insertBefore($node->firstChild, $node);
            }

            $node->parentNode?->removeChild($node);

            return;
        }

        $attributes = [];
        foreach ($node->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        while ($node->attributes->length > 0) {
            $node->removeAttributeNode($node->attributes->item(0));
        }

        if (in_array($tag, ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)
            && preg_match('/^\s*text-align:\s*(left|center|right|justify)\s*;?\s*$/i', $attributes['style'] ?? '', $matches)) {
            $node->setAttribute('style', 'text-align: '.strtolower($matches[1]).';');
        }

        if ($tag === 'a' && $this->isSafeLink($attributes['href'] ?? '')) {
            $node->setAttribute('href', $attributes['href']);
        }

        if ($tag === 'img' && $this->isSafeImageSource($attributes['src'] ?? '')) {
            if (extension_loaded('gd')) {
                $node->setAttribute('src', $attributes['src']);
            } else {
                $node->parentNode?->removeChild($node);

                return;
            }
            foreach (['alt', 'title'] as $attribute) {
                if (isset($attributes[$attribute])) {
                    $node->setAttribute($attribute, $attributes[$attribute]);
                }
            }
        } elseif ($tag === 'img') {
            $node->parentNode?->removeChild($node);

            return;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->sanitizeNode($child);
        }
    }

    private function isSafeLink(string $url): bool
    {
        return preg_match('/^(https?:\/\/|mailto:|\/(?!\/))[\S]*$/i', $url) === 1;
    }

    private function isSafeImageSource(string $url): bool
    {
        if (preg_match('/^https?:\/\/[^\s]+$/i', $url) === 1) {
            return true;
        }

        return preg_match('/^\/?storage\/[A-Za-z0-9_\/.-]+$/', $url) === 1
            && ! str_contains($url, '..');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function initialVersionValues(Company $company, array $data): array
    {
        return [
            'name' => '',
            'authorized_person_name' => null,
            'authorized_person_designation' => null,
            'authorized_person_signature_path' => $data['authorized_person_signature_path'] ?? null,
            'content_html' => null,
            ...$this->companyDetails($company),
            ...Arr::only($data, self::EDITABLE_VERSION_FIELDS),
        ];
    }

    private function storeSignature(Company $company, mixed $signatureImage): ?string
    {
        if ($signatureImage === null) {
            return null;
        }

        if (! $signatureImage instanceof UploadedFile) {
            throw new RuntimeException('The authorized signature upload is invalid.');
        }

        $path = $signatureImage->store("offer-letter-signatures/{$company->id}", 'public');
        if (! is_string($path)) {
            throw new RuntimeException('The authorized signature image could not be stored.');
        }

        return $path;
    }

    private function companyAddress(Company $company): ?string
    {
        $address = array_filter([
            $company->address,
            implode(', ', array_filter([
                $company->city,
                $company->state,
                $company->postal_code,
                $company->country,
            ])),
        ], fn (?string $part): bool => filled($part));

        return $address === [] ? null : implode("\n", $address);
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function writeAudit(
        Company $company,
        User $user,
        string $action,
        OfferLetterTemplate $template,
        ?array $oldValues,
        array $newValues
    ): void {
        ActivityLog::on((string) config('multitenancy.landlord_database_connection_name'))->create([
            'user_id' => $user->id,
            'module' => 'offer_letter_templates',
            'action' => $action,
            'description' => "Offer letter template {$action}.",
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'metadata' => [
                'company_id' => $company->id,
                'template_id' => $template->id,
                'template_type' => $template->template_type,
            ],
        ]);
    }
}
