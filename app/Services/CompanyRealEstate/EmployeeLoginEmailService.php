<?php

namespace App\Services\CompanyRealEstate;

use App\Models\Candidate;
use App\Models\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class EmployeeLoginEmailService
{
    private const DOMAIN = 'maxusindia.com';

    public function suggestForName(string $candidateName, Company $currentCompany): string
    {
        $base = $this->emailLocalPart($candidateName);
        $usedEmails = $this->usedEmails($currentCompany);

        return $this->firstAvailableEmail($base, $usedEmails);
    }

    public function suggestForCandidate(Candidate $candidate, Company $currentCompany): string
    {
        $base = $this->emailLocalPart((string) $candidate->candidate_name);
        $usedEmails = $this->usedEmails($currentCompany, $candidate);
        $currentEmail = Str::lower(trim((string) $candidate->login_email));

        if ($this->matchesName($currentEmail, $base) && ! isset($usedEmails[$currentEmail])) {
            return $currentEmail;
        }

        return $this->firstAvailableEmail($base, $usedEmails);
    }

    public function reserveForNewCandidate(string $candidateName, Company $company): string
    {
        $base = $this->emailLocalPart($candidateName);
        $usedEmails = $this->usedEmails($company);

        for ($suffix = 0; ; $suffix++) {
            $email = $this->emailForSuffix($base, $suffix);

            if (isset($usedEmails[$email])) {
                continue;
            }

            if ($this->tryReserve($email, (int) $company->id)) {
                return $email;
            }

            $usedEmails[$email] = true;
        }
    }

    public function reserveForCandidate(Candidate $candidate, Company $company): string
    {
        $base = $this->emailLocalPart((string) $candidate->candidate_name);
        $usedEmails = $this->usedEmails($company, $candidate);
        $currentEmail = Str::lower(trim((string) $candidate->login_email));

        if ($this->matchesName($currentEmail, $base) && ! isset($usedEmails[$currentEmail])) {
            if ($this->tryReserve($currentEmail, (int) $company->id, (int) $candidate->id)) {
                return $currentEmail;
            }

            $usedEmails[$currentEmail] = true;
        }

        for ($suffix = 0; ; $suffix++) {
            $email = $this->emailForSuffix($base, $suffix);

            if (isset($usedEmails[$email])) {
                continue;
            }

            if ($this->tryReserve($email, (int) $company->id, (int) $candidate->id)) {
                return $email;
            }

            $usedEmails[$email] = true;
        }
    }

    public function associateWithCandidate(string $email, Company $company, Candidate $candidate): void
    {
        $reservations = DB::connection($this->landlordConnection())->table('employee_login_email_reservations');
        $updated = $reservations
            ->where('email', Str::lower(trim($email)))
            ->where('company_id', $company->id)
            ->whereNull('candidate_id')
            ->update([
                'candidate_id' => $candidate->id,
                'updated_at' => now(),
            ]);

        if ($updated === 0 && ! DB::connection($this->landlordConnection())->table('employee_login_email_reservations')
            ->where('email', Str::lower(trim($email)))
            ->where('company_id', $company->id)
            ->where('candidate_id', $candidate->id)
            ->exists()) {
            throw new RuntimeException('The employee login email reservation could not be associated with the candidate.');
        }
    }

    public function releaseReservation(string $email, Company $company): void
    {
        DB::connection($this->landlordConnection())->table('employee_login_email_reservations')
            ->where('email', Str::lower(trim($email)))
            ->where('company_id', $company->id)
            ->delete();
    }

    public function releaseOtherCandidateReservations(Candidate $candidate, Company $company, string $email): void
    {
        DB::connection($this->landlordConnection())->table('employee_login_email_reservations')
            ->where('company_id', $company->id)
            ->where('candidate_id', $candidate->id)
            ->where('email', '!=', Str::lower(trim($email)))
            ->delete();
    }

    /**
     * @return array<string, true>
     */
    private function usedEmails(Company $currentCompany, ?Candidate $excludeCandidate = null): array
    {
        $usedEmails = [];
        $addEmails = static function (iterable $emails) use (&$usedEmails): void {
            foreach ($emails as $email) {
                $normalized = Str::lower(trim((string) $email));
                if ($normalized !== '' && str_ends_with($normalized, '@'.self::DOMAIN)) {
                    $usedEmails[$normalized] = true;
                }
            }
        };

        $reservations = DB::connection($this->landlordConnection())->table('employee_login_email_reservations');
        if ($excludeCandidate) {
            $reservations->where(function (Builder $query) use ($excludeCandidate, $currentCompany): void {
                $query->where('company_id', '!=', $currentCompany->id)
                    ->orWhereNull('candidate_id')
                    ->orWhere('candidate_id', '!=', $excludeCandidate->id);
            });
        }
        $addEmails($reservations->pluck('email'));

        $addEmails(DB::connection($this->landlordConnection())->table('users')
            ->whereRaw('LOWER(TRIM(email)) LIKE ?', ['%@'.self::DOMAIN])
            ->pluck('email'));

        $companies = Company::on($this->landlordConnection())
            ->withTrashed()
            ->get(['id', 'database'])
            ->push($currentCompany)
            ->unique(fn (Company $company): string => $company->getDatabaseName());

        $currentDatabase = $currentCompany->getDatabaseName();
        $switchedCompany = false;

        try {
            foreach ($companies as $company) {
                if ($company->getDatabaseName() !== $currentDatabase) {
                    $company->makeCurrent();
                    $switchedCompany = true;
                }

                if (Schema::connection('tenant')->hasTable('employees')) {
                    $employeeQuery = DB::connection('tenant')->table('employees')
                        ->whereRaw('LOWER(TRIM(email)) LIKE ?', ['%@'.self::DOMAIN]);

                    if (
                        $excludeCandidate
                        && Schema::connection('tenant')->hasColumn('employees', 'candidate_id')
                        && Schema::connection('tenant')->hasColumn('employees', 'company_id')
                    ) {
                        $employeeQuery->where(function (Builder $query) use ($excludeCandidate, $currentCompany): void {
                            $query->where('company_id', '!=', $currentCompany->id)
                                ->orWhereNull('candidate_id')
                                ->orWhere('candidate_id', '!=', $excludeCandidate->id);
                        });
                    }

                    $addEmails($employeeQuery->pluck('email'));
                }

                if (
                    Schema::connection('tenant')->hasTable('candidates')
                    && Schema::connection('tenant')->hasColumn('candidates', 'login_email')
                ) {
                    $candidateQuery = DB::connection('tenant')->table('candidates')
                        ->whereRaw('LOWER(TRIM(login_email)) LIKE ?', ['%@'.self::DOMAIN]);

                    if ($excludeCandidate) {
                        $candidateQuery->where(function (Builder $query) use ($excludeCandidate, $currentCompany): void {
                            $query->where('company_id', '!=', $currentCompany->id)
                                ->orWhere('id', '!=', $excludeCandidate->id);
                        });
                    }

                    $addEmails($candidateQuery->pluck('login_email'));
                }
            }
        } finally {
            if ($switchedCompany) {
                $currentCompany->makeCurrent();
            }
        }

        return $usedEmails;
    }

    /**
     * @param  array<string, true>  $usedEmails
     */
    private function firstAvailableEmail(string $base, array $usedEmails): string
    {
        for ($suffix = 0; ; $suffix++) {
            $email = $this->emailForSuffix($base, $suffix);
            if (! isset($usedEmails[$email])) {
                return $email;
            }
        }
    }

    private function emailLocalPart(string $candidateName): string
    {
        $name = Str::ascii(Str::lower(trim($candidateName)));
        $localPart = preg_replace('/[^a-z0-9]/', '', $name) ?: 'employee';

        return substr($localPart, 0, 64);
    }

    private function emailForSuffix(string $base, int $suffix): string
    {
        $suffixText = $suffix === 0 ? '' : (string) $suffix;
        $localPart = substr($base, 0, 64 - strlen($suffixText)).$suffixText;

        return $localPart.'@'.self::DOMAIN;
    }

    private function matchesName(string $email, string $base): bool
    {
        return preg_match('/^'.preg_quote($base, '/').'[0-9]*@'.preg_quote(self::DOMAIN, '/').'$/', $email) === 1;
    }

    private function tryReserve(string $email, int $companyId, ?int $candidateId = null): bool
    {
        $existing = DB::connection($this->landlordConnection())->table('employee_login_email_reservations')
            ->where('email', $email)
            ->first();

        if ($existing) {
            return $candidateId !== null
                && (int) $existing->company_id === $companyId
                && (int) $existing->candidate_id === $candidateId;
        }

        return DB::connection($this->landlordConnection())->table('employee_login_email_reservations')->insertOrIgnore([
            'email' => $email,
            'company_id' => $companyId,
            'candidate_id' => $candidateId,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    private function landlordConnection(): string
    {
        return (string) (config('multitenancy.landlord_database_connection_name')
            ?: config('database.default'));
    }
}
