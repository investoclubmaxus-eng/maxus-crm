<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $landlordConnection = config('multitenancy.landlord_database_connection_name');

        if (
            ! Schema::connection('tenant')->hasTable('candidates')
            || ! Schema::connection('tenant')->hasTable('employees')
            || ! Schema::connection('tenant')->hasColumn('candidates', 'login_user_id')
            || ! Schema::connection($landlordConnection)->hasTable('users')
            || ! Schema::connection($landlordConnection)->hasTable('company_user_access')
        ) {
            return;
        }

        $candidates = DB::connection('tenant')->table('candidates')
            ->whereNotNull('login_user_id')
            ->get([
                'id',
                'company_id',
                'candidate_name',
                'phone',
                'login_email',
                'login_user_id',
            ]);

        if ($candidates->isEmpty()) {
            return;
        }

        $userIds = $candidates->pluck('login_user_id')->unique()->all();
        $userColumns = ['id', 'name', 'email', 'password', 'status'];

        if (Schema::connection($landlordConnection)->hasColumn('users', 'last_login_at')) {
            $userColumns[] = 'last_login_at';
        }

        $users = DB::connection($landlordConnection)->table('users')
            ->whereIn('id', $userIds)
            ->where('user_type', 'Employee')
            ->get($userColumns)
            ->keyBy('id');

        $accessRows = DB::connection($landlordConnection)->table('company_user_access')
            ->whereIn('user_id', $userIds)
            ->where('role', 'employee')
            ->get(['company_id', 'user_id', 'status'])
            ->keyBy(fn (object $row): string => $row->company_id.':'.$row->user_id);

        foreach ($candidates as $candidate) {
            $user = $users->get($candidate->login_user_id);
            $access = $accessRows->get($candidate->company_id.':'.$candidate->login_user_id);
            $email = strtolower(trim((string) ($user?->email ?: $candidate->login_email)));

            if (
                ! $user
                || ! $access
                || $email === ''
                || ! filled($user->password)
                || DB::connection('tenant')->table('employees')->where('candidate_id', $candidate->id)->exists()
                || DB::connection('tenant')->table('employees')
                    ->where('company_id', $candidate->company_id)
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->exists()
            ) {
                continue;
            }

            $status = in_array($user->status, ['inactive', 'disabled'], true)
                || in_array($access->status, ['inactive', 'revoked'], true)
                ? 'inactive'
                : ($user->status === 'active' && $access->status === 'active' ? 'active' : 'pending');

            DB::connection('tenant')->table('employees')->insert([
                'company_id' => $candidate->company_id,
                'candidate_id' => $candidate->id,
                'name' => $user->name ?: $candidate->candidate_name,
                'email' => $email,
                'password' => $user->password,
                'phone' => $candidate->phone,
                'status' => $status,
                'last_login_at' => $user->last_login_at ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // The landlord records remain intact as the source for any manual rollback.
    }
};
