<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Employment Details | {{ $company->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px 14px; background: #f1f5f9; color: #172033; font: 14px/1.55 Arial, Helvetica, sans-serif; }
        [hidden] { display: none !important; }
        .card { max-width: 1000px; margin: auto; overflow: hidden; border: 1px solid #dbe3ee; border-radius: 16px; background: #fff; box-shadow: 0 12px 32px rgba(15, 23, 42, .08); }
        header { padding: 22px 24px; background: #0c2854; color: #fff; text-align: center; }
        header h1 { margin: 0; font-size: 22px; }
        header p { margin: 5px 0 0; color: #d9e5fa; font-size: 13px; }
        main { padding: 22px 26px; }
        .intro { margin-top: 0; font-size: 14px; }
        .section-nav { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 0; background: #fff; }
        .section-nav button { flex: 1 1 auto; padding: 9px 13px; border: 1px solid #dbe3ee; border-radius: 7px; background: #fff; color: #475569; font: inherit; font-size: 13px; font-weight: 700; white-space: nowrap; cursor: pointer; }
        .section-nav button:hover, .section-nav button:focus-visible { background: #eff6ff; color: #102f5b; }
        .section-nav button.active { border-color: #102f5b; background: #102f5b; color: #fff; }
        .step-progress { margin: 4px 0 12px; color: #64748b; font-size: 13px; text-align: right; }
        .step-panel { margin-top: 18px; padding: 20px; border: 1px solid #dbe3ee; border-top: 3px solid #102f5b; border-radius: 12px; }
        .step-panel[hidden] { display: none; }
        .previous-employment-entry { margin-top: 16px; padding: 16px; border: 1px solid #dbe3ee; border-radius: 10px; }
        .previous-employment-entry h3 { margin: 0 0 14px; color: #14284a; font-size: 15px; }
        h2 { margin: 0 0 16px; color: #14284a; font-size: 17px; }
        .grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 15px; }
        .field { min-width: 0; }
        .wide { grid-column: 1 / -1; }
        label { display: block; margin-bottom: 5px; font-weight: 700; }
        input, select, textarea { display: block; width: 100%; min-height: 44px; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; color: #172033; font: inherit; }
        textarea { min-height: 88px; resize: vertical; }
        input[type=file] { padding: 7px; }
        .date-picker { position: relative; }
        .date-control { position: relative; }
        .date-picker .date-display { padding-left: 44px; cursor: pointer; }
        .calendar-enhanced .date-control { cursor: pointer; }
        .date-picker.has-error .date-control input { border-color: #b91c1c; }
        .date-picker-trigger { position: absolute; top: 50%; left: 8px; z-index: 1; display: grid; width: 28px; height: 28px; padding: 0; transform: translateY(-50%); place-items: center; border: 0; border-radius: 6px; background: transparent; color: #292a86; cursor: pointer; }
        .date-picker-trigger:hover { background: #eef2ff; }
        .date-popover { position: absolute; top: calc(100% + 8px); left: 0; z-index: 5; width: 300px; max-width: calc(100vw - 48px); padding: 10px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 12px 30px rgba(15, 23, 42, .16); }
        .date-popover[hidden] { display: none; }
        .date-calendar-header { display: grid; grid-template-columns: 34px 1fr 34px; align-items: center; margin-bottom: 6px; }
        .date-calendar-period-trigger { padding: 5px 8px; border: 0; border-radius: 6px; background: transparent; color: #1e293b; font: inherit; font-size: 15px; font-weight: 700; text-align: center; cursor: pointer; }
        .date-calendar-period-trigger:hover { background: #f1f5f9; }
        .date-calendar-period-trigger::after { margin-left: 6px; color: #64748b; content: "▾"; font-size: 11px; }
        .date-month-button { width: 30px; height: 30px; padding: 0; border: 0; border-radius: 7px; background: transparent; color: #292a86; font: inherit; font-size: 21px; cursor: pointer; }
        .date-month-button:hover { background: #eef2ff; }
        .date-period-selector { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; padding: 4px 0 8px; }
        .date-period-selector label { margin: 0; color: #64748b; font-size: 11px; }
        .date-period-selector select { min-height: 34px; padding: 5px 8px; font-size: 12px; }
        .date-period-done { grid-column: 1 / -1; justify-self: end; padding: 5px 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #334155; font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
        .date-period-done:hover { background: #f8fafc; }
        .date-weekdays, .date-calendar-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 2px; text-align: center; }
        .date-weekdays { margin-bottom: 3px; color: #64748b; font-size: 11px; font-weight: 700; }
        .date-calendar-days button, .date-calendar-days span { display: grid; min-height: 34px; padding: 0; place-items: center; border: 0; border-radius: 7px; background: transparent; color: #334155; font: inherit; font-size: 13px; }
        .date-calendar-days button { cursor: pointer; }
        .date-calendar-days button:hover:not(:disabled) { background: #eef2ff; color: #292a86; }
        .date-calendar-days button.is-selected { background: #292a86; color: #fff; font-weight: 700; }
        .date-calendar-days button.is-today:not(.is-selected) { box-shadow: inset 0 0 0 1px #c7d2fe; color: #292a86; font-weight: 700; }
        .date-calendar-days button:disabled { color: #cbd5e1; cursor: not-allowed; }
        input:focus-visible, select:focus-visible, textarea:focus-visible, button:focus-visible, a:focus-visible { outline: 1px solid #2563eb; outline-offset: 1px; }
        .read-only { padding: 12px; border-radius: 8px; background: #f8fafc; }
        .read-only strong { display: block; font-size: 12px; color: #64748b; }
        .read-only span { display: block; overflow-wrap: anywhere; font-weight: 700; }
        .help { margin: 4px 0 0; color: #64748b; font-size: 12px; }
        .error { margin: 4px 0 0; color: #b91c1c; font-size: 13px; }
        .alert { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; background: #fee2e2; color: #991b1b; }
        .step-actions { display: flex; justify-content: space-between; gap: 10px; margin-top: 24px; }
        .step-button { min-width: 105px; padding: 11px 18px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #334155; font: inherit; font-weight: 700; cursor: pointer; }
        .step-button:hover { background: #f8fafc; }
        .step-button.primary { margin: 0; border-color: #102f5b; background: #102f5b; color: #fff; }
        .step-button.primary:hover { background: #0c2854; }
        footer { padding: 16px 22px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 12px; text-align: center; }
        @media (max-width: 760px) { .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 600px) {
            body { padding: 8px 5px; }
            main { padding: 18px 13px; }
            header { padding: 18px 16px; }
            header h1 { font-size: 20px; }
            .grid { grid-template-columns: 1fr; }
            .step-panel { padding: 15px; }
            .section-nav button { padding: 8px 10px; font-size: 12px; }
        }
    </style>
</head>
<body>
<div class="card">
    <header>
        <h1>{{ $company->name }}</h1>
        <p>Employee onboarding · Secure personal details form</p>
    </header>
    <main>
        <p class="intro">Hello {{ $candidate->candidate_name }}, please complete your personal, banking, and emergency contact information. Your link expires {{ $candidate->employee?->employment_form_token_expires_at?->format('d M Y, h:i A') }}. Your information is stored securely.</p>

        @if($errors->any())
            <div class="alert" role="alert">Please review the highlighted fields and submit the form again.</div>
        @endif

        <nav class="section-nav" aria-label="Employment form sections" data-step-navigation>
            <button type="button" class="active" data-step-target="personal" aria-current="step">Personal Details</button>
            <button type="button" data-step-target="employment">Employment Details</button>
            <button type="button" data-step-target="bank-work">Bank &amp; Work</button>
            @if($hasPreviousEmployment)
                <button type="button" data-step-target="previous-employment">Previous Employment</button>
            @endif
            <button type="button" data-step-target="emergency">Emergency Contact</button>
            <button type="button" data-step-target="documents">Documents</button>
        </nav>
        <p class="step-progress" data-step-progress aria-live="polite"></p>

        @php
            $oldPreviousEmployments = old('previous_employments', []);
            $oldPreviousEmployments = is_array($oldPreviousEmployments) ? array_values($oldPreviousEmployments) : [];
        @endphp
        <form method="POST" action="{{ $formUrl }}" enctype="multipart/form-data" data-employment-form data-initial-step="{{ old('active_step', 'personal') }}" novalidate>
            @csrf
            <input type="hidden" name="active_step" value="{{ old('active_step', 'personal') }}" data-active-step>
            <section id="personal" class="step-panel" data-form-step="personal" aria-labelledby="personal-heading">
                <h2 id="personal-heading">Personal Details</h2>
                <div class="grid">
                    <div class="field"><label>Candidate Name</label><div class="read-only"><span>{{ $candidate->candidate_name }}</span></div></div>
                    <div class="field"><label>Personal Email</label><div class="read-only"><span>{{ $candidate->email }}</span></div></div>
                    <div class="field"><label>Mobile Number</label><div class="read-only"><span>{{ $candidate->phone }}</span></div></div>
                    <div class="field"><label>Experience</label><div class="read-only"><span>{{ $experienceLabel }}</span></div></div>
                    <div class="field">
                        <label for="father_mother_name">Father / Mother Name *</label>
                        <input id="father_mother_name" name="father_mother_name" value="{{ old('father_mother_name') }}" maxlength="150" required>
                        @error('father_mother_name')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="date_of_birth">Date of Birth *</label>
                        <div class="date-picker" data-calendar-picker data-max-date="{{ today()->subDay()->toDateString() }}">
                            <div class="date-control">
                                <button class="date-picker-trigger" type="button" data-calendar-trigger aria-label="Choose date of birth" aria-haspopup="dialog" aria-controls="date_of_birth_calendar" aria-expanded="false">
                                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M9 14l2 2 4-4"></path>
                                    </svg>
                                </button>
                                <input id="date_of_birth" class="date-display" type="text" data-calendar-display autocomplete="off" placeholder="Select date" aria-haspopup="dialog" aria-controls="date_of_birth_calendar" readonly required>
                                <input name="date_of_birth" type="hidden" data-calendar-input value="{{ old('date_of_birth') }}">
                            </div>
                            <p class="error" data-calendar-error hidden>Please choose a date.</p>
                            <div id="date_of_birth_calendar" class="date-popover" data-calendar-popover role="dialog" aria-label="Choose date of birth" hidden>
                                <div class="date-calendar-header">
                                    <button class="date-month-button" type="button" data-calendar-previous aria-label="Previous month">‹</button>
                                    <button class="date-calendar-period-trigger" type="button" data-calendar-month aria-haspopup="true" aria-controls="date_of_birth_period_selector" aria-expanded="false" aria-live="polite">Choose month and year</button>
                                    <button class="date-month-button" type="button" data-calendar-next aria-label="Next month">›</button>
                                </div>
                                <div id="date_of_birth_period_selector" class="date-period-selector" data-calendar-period-selector hidden>
                                    <label>Month<select data-calendar-month-select aria-label="Select month"></select></label>
                                    <label>Year<select data-calendar-year-select aria-label="Select year"></select></label>
                                    <button class="date-period-done" type="button" data-calendar-period-done>Done</button>
                                </div>
                                <div class="date-weekdays" aria-hidden="true">
                                    <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                                </div>
                                <div class="date-calendar-days" data-calendar-days role="grid"></div>
                            </div>
                        </div>
                        @error('date_of_birth')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" required>
                            <option value="">Select</option>
                            @foreach(['Male', 'Female', 'Other', 'Prefer not to say'] as $option)
                                <option value="{{ $option }}" @selected(old('gender') === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('gender')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="marital_status">Marital Status *</label>
                        <select id="marital_status" name="marital_status" required>
                            <option value="">Select</option>
                            @foreach(['Single', 'Married', 'Divorced', 'Widowed'] as $option)
                                <option value="{{ $option }}" @selected(old('marital_status') === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('marital_status')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="nationality">Nationality *</label>
                        <input id="nationality" name="nationality" value="{{ old('nationality', 'Indian') }}" maxlength="100" required>
                        @error('nationality')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="blood_group">Blood Group *</label>
                        <select id="blood_group" name="blood_group" required>
                            <option value="">Select</option>
                            @foreach(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $option)
                                <option value="{{ $option }}" @selected(old('blood_group') === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('blood_group')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="alternate_mobile">Alternate Mobile *</label>
                        <input id="alternate_mobile" name="alternate_mobile" type="tel" inputmode="numeric" pattern="[0-9]+" data-max-digits="10"  oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" value="{{ old('alternate_mobile') }}" maxlength="30" required>
                        @error('alternate_mobile')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="highest_education">Highest Educational Qualification *</label>
                        <input id="highest_education" name="highest_education" value="{{ old('highest_education') }}" maxlength="200" required>
                        @error('highest_education')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field wide">
                        <label for="current_address_line">Current Address *</label>
                        <textarea id="current_address_line" name="current_address_line" required>{{ old('current_address_line', $candidate->address) }}</textarea>
                        @error('current_address_line')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="current_city">Current City *</label>
                        <input id="current_city" name="current_city" value="{{ old('current_city') }}" maxlength="150" required>
                        @error('current_city')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="current_pincode">Current Pincode *</label>
                        <input id="current_pincode" name="current_pincode" type="text" inputmode="numeric" pattern="[0-9]{6}" data-digits-only data-max-digits="6" value="{{ old('current_pincode') }}" required>
                        @error('current_pincode')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field wide">
                        <label for="permanent_address_line">Permanent Address *</label>
                        <textarea id="permanent_address_line" name="permanent_address_line" required>{{ old('permanent_address_line') }}</textarea>
                        @error('permanent_address_line')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="permanent_city">Permanent City *</label>
                        <input id="permanent_city" name="permanent_city" value="{{ old('permanent_city') }}" maxlength="150" required>
                        @error('permanent_city')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="permanent_pincode">Permanent Pincode *</label>
                        <input id="permanent_pincode" name="permanent_pincode" type="text" inputmode="numeric" pattern="[0-9]{6}" data-digits-only data-max-digits="6" value="{{ old('permanent_pincode') }}" required>
                        @error('permanent_pincode')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="step-actions">
                    <span></span>
                    <button class="step-button primary" type="button" data-next-step>Next</button>
                </div>
            </section>

            <section id="employment" class="step-panel" data-form-step="employment" aria-labelledby="employment-heading" hidden>
                <h2 id="employment-heading">Employment Details</h2>
                <p class="help">These details are supplied by HR and cannot be changed in this form.</p>
                <div class="grid">
                    <div class="read-only"><strong>Department</strong><span>{{ $application?->department?->name ?? '—' }}</span></div>
                    <div class="read-only"><strong>Grade</strong><span>{{ $candidate->grade?->grade_name ?? '—' }}</span></div>
                    <div class="read-only"><strong>Designation</strong><span>{{ $application?->designation?->name ?? '—' }}</span></div>
                    <div class="read-only"><strong>Reporting Manager</strong><span>{{ $manager?->name ?? '—' }}</span></div>
                    <div class="read-only"><strong>Company Location</strong><span>{{ $companyLocation }}</span></div>
                    <div class="read-only"><strong>Date of Joining</strong><span>{{ $offer?->joining_date?->format('d M Y') ?? '—' }}</span></div>
                    <div class="read-only"><strong>Employment Type</strong><span>{{ $offer?->offer_type ?? $candidate->employment_type ?? '—' }}</span></div>
                    <div class="read-only"><strong>Proposed Salary / CTC</strong><span>{{ $candidate->currency ?? 'INR' }} {{ number_format((float) ($offer?->annual_ctc ?? $offer?->stipend_amount ?? 0), 2) }}</span></div>
                </div>
                <div class="step-actions">
                    <button class="step-button" type="button" data-previous-step>Back</button>
                    <button class="step-button primary" type="button" data-next-step>Next</button>
                </div>
            </section>

            <section id="bank-work" class="step-panel" data-form-step="bank-work" aria-labelledby="bank-work-heading" hidden>
                <h2 id="bank-work-heading">Bank &amp; Work Details</h2>
                <div class="grid">
                    <div class="field">
                        <label for="uan">UAN</label>
                        <input id="uan" name="uan" value="{{ old('uan') }}" maxlength="30">
                        @error('uan')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="esic_number">ESIC Number</label>
                        <input id="esic_number" name="esic_number" value="{{ old('esic_number') }}" maxlength="30">
                        @error('esic_number')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="passport_number">Passport Number</label>
                        <input id="passport_number" name="passport_number" value="{{ old('passport_number') }}" maxlength="30">
                        @error('passport_number')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="bank_name">Bank Name *</label>
                        <input id="bank_name" name="bank_name" value="{{ old('bank_name') }}" maxlength="150" required>
                        @error('bank_name')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="account_number">Account Number *</label>
                        <input id="account_number" name="account_number" type="text" inputmode="numeric" pattern="[0-9]+" data-digits-only data-max-digits="50" value="{{ old('account_number') }}" required>
                        @error('account_number')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="ifsc_code">IFSC Code *</label>
                        <input id="ifsc_code" name="ifsc_code" value="{{ old('ifsc_code') }}" maxlength="11" pattern="[A-Za-z]{4}0[A-Za-z0-9]{6}" required>
                        @error('ifsc_code')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="bank_branch">Branch *</label>
                        <input id="bank_branch" name="bank_branch" value="{{ old('bank_branch') }}" maxlength="150" required>
                        @error('bank_branch')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="step-actions">
                    <button class="step-button" type="button" data-previous-step>Back</button>
                    <button class="step-button primary" type="button" data-next-step>Next</button>
                </div>
            </section>

            @if($hasPreviousEmployment)
                <section id="previous-employment" class="step-panel" data-form-step="previous-employment" aria-labelledby="previous-heading" hidden>
                    <h2 id="previous-heading">Previous Employment Details</h2>
                    <div class="field">
                        <label for="previous_employments_count">Total Previous Organizations *</label>
                        <input id="previous_employments_count" name="previous_employments_count" type="number" min="1" max="50" value="{{ old('previous_employments_count', max(1, count($oldPreviousEmployments))) }}" required data-previous-employment-count>
                        <p class="help">Enter the number of previous organizations. A detail section will appear for each one.</p>
                        @error('previous_employments_count')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="wide" data-previous-employment-entries></div>
                    <template data-previous-employment-template>
                        <article class="previous-employment-entry" data-previous-employment-entry>
                            <h3 data-previous-employment-heading></h3>
                            <div class="grid">
                                @foreach([
                                    'company_name' => ['Company Name', 'text', 200],
                                    'designation' => ['Designation', 'text', 150],
                                ] as $field => [$label, $type, $maxLength])
                                    <div class="field">
                                        <label data-entry-label="{{ $field }}">{{ $label }} *</label>
                                        <input type="{{ $type }}" maxlength="{{ $maxLength }}" data-entry-field="{{ $field }}" required>
                                        <p class="error" data-entry-error="{{ $field }}" hidden></p>
                                    </div>
                                @endforeach
                                @foreach([
                                    'start_date' => 'Employment Start Date',
                                    'end_date' => 'Employment End Date',
                                ] as $field => $label)
                                    <div class="field">
                                        <label data-entry-label="{{ $field }}">{{ $label }} *</label>
                                        <div class="date-picker" data-calendar-picker>
                                            <div class="date-control">
                                                <button class="date-picker-trigger" type="button" data-calendar-trigger aria-haspopup="dialog" aria-expanded="false">
                                                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                                        <rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M9 14l2 2 4-4"></path>
                                                    </svg>
                                                </button>
                                                <input class="date-display" type="text" data-calendar-display autocomplete="off" placeholder="Select date" aria-haspopup="dialog" readonly required>
                                                <input type="hidden" data-calendar-input data-entry-field="{{ $field }}">
                                            </div>
                                            <p class="error" data-calendar-error hidden>Please choose a date.</p>
                                            <div class="date-popover" data-calendar-popover role="dialog" hidden>
                                                <div class="date-calendar-header">
                                                    <button class="date-month-button" type="button" data-calendar-previous aria-label="Previous month">‹</button>
                                                    <button class="date-calendar-period-trigger" type="button" data-calendar-month aria-haspopup="true" aria-expanded="false" aria-live="polite">Choose month and year</button>
                                                    <button class="date-month-button" type="button" data-calendar-next aria-label="Next month">›</button>
                                                </div>
                                                <div class="date-period-selector" data-calendar-period-selector hidden>
                                                    <label>Month<select data-calendar-month-select aria-label="Select month"></select></label>
                                                    <label>Year<select data-calendar-year-select aria-label="Select year"></select></label>
                                                    <button class="date-period-done" type="button" data-calendar-period-done>Done</button>
                                                </div>
                                                <div class="date-weekdays" aria-hidden="true">
                                                    <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                                                </div>
                                                <div class="date-calendar-days" data-calendar-days role="grid"></div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                                <div class="field">
                                    <label data-entry-label="last_ctc">Last CTC *</label>
                                    <input type="number" min="0" step="0.01" data-entry-field="last_ctc" required>
                                    <p class="error" data-entry-error="last_ctc" hidden></p>
                                </div>
                                <div class="field">
                                    <label data-entry-label="notice_period_served">Notice Period Served *</label>
                                    <input maxlength="100" data-entry-field="notice_period_served" required>
                                    <p class="error" data-entry-error="notice_period_served" hidden></p>
                                </div>
                                <div class="field wide">
                                    <label data-entry-label="reason_for_leaving">Reason of Leaving *</label>
                                    <textarea data-entry-field="reason_for_leaving" required></textarea>
                                    <p class="error" data-entry-error="reason_for_leaving" hidden></p>
                                </div>
                            </div>
                        </article>
                    </template>
                    <div class="step-actions">
                        <button class="step-button" type="button" data-previous-step>Back</button>
                        <button class="step-button primary" type="button" data-next-step>Next</button>
                    </div>
                </section>
            @endif

            <section id="emergency" class="step-panel" data-form-step="emergency" aria-labelledby="emergency-heading" hidden>
                <h2 id="emergency-heading">Emergency Contact Details</h2>
                <div class="grid">
                    <div class="field"><label for="emergency_contact_name">Name *</label><input id="emergency_contact_name" name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" maxlength="150" required>@error('emergency_contact_name')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="emergency_contact_number">Contact Number *</label><input id="emergency_contact_number" name="emergency_contact_number" type="tel" inputmode="numeric" pattern="[0-9]+" data-max-digits="10"  oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" value="{{ old('emergency_contact_number') }}" maxlength="30" required>@error('emergency_contact_number')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="emergency_contact_relationship">Relationship *</label><input id="emergency_contact_relationship" name="emergency_contact_relationship" value="{{ old('emergency_contact_relationship') }}" maxlength="100" required>@error('emergency_contact_relationship')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field wide"><label for="emergency_contact_address">Address *</label><textarea id="emergency_contact_address" name="emergency_contact_address" required>{{ old('emergency_contact_address') }}</textarea>@error('emergency_contact_address')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="emergency_contact_city">City *</label><input id="emergency_contact_city" name="emergency_contact_city" value="{{ old('emergency_contact_city') }}" maxlength="150" required>@error('emergency_contact_city')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="emergency_contact_pincode">Pincode *</label><input id="emergency_contact_pincode" name="emergency_contact_pincode" type="text" inputmode="numeric" pattern="[0-9]{6}" data-digits-only data-max-digits="6" value="{{ old('emergency_contact_pincode') }}" required>@error('emergency_contact_pincode')<p class="error">{{ $message }}</p>@enderror</div>
                </div>
                <div class="step-actions">
                    <button class="step-button" type="button" data-previous-step>Back</button>
                    <button class="step-button primary" type="button" data-next-step>Next</button>
                </div>
            </section>

            <section id="documents" class="step-panel" data-form-step="documents" aria-labelledby="documents-heading" hidden>
                <h2 id="documents-heading">Documents</h2>
                <p class="help">Upload the requested documents as PDF, JPG or PNG files up to 10 MB. Required documents are marked with *.</p>
                <div class="grid">
                    @foreach([
                        'photo' => ['Passport-size Photo *', true],
                        'education_certificate' => ['Highest Education Certificate *', true],
                        'cancelled_cheque' => ['Cancelled Cheque *', true],
                    ] as $field => [$label, $required])
                        <div class="field">
                            <label for="{{ $field }}">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="file" accept=".pdf,.jpg,.jpeg,.png" @required($required)>
                            @error($field)<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    @if($hasPreviousEmployment)
                        <div class="field">
                            <label for="relieving_letter">Relieving Letter *</label>
                            <input id="relieving_letter" name="relieving_letter" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
                            @error('relieving_letter')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                </div>
                <div class="step-actions">
                    <button class="step-button" type="button" data-previous-step>Back</button>
                    <button class="step-button primary" type="submit">Submit Employment Details</button>
                </div>
            </section>
        </form>
    </main>
    <footer>This secure form is private to {{ $company->name }}. Do not share your personal form link.</footer>
</div>
<script>
    (() => {
        const form = document.querySelector('[data-employment-form]');
        if (!form) {
            return;
        }

        const panels = Array.from(form.querySelectorAll('[data-form-step]'));
        const navigation = document.querySelector('[data-step-navigation]');
        const tabs = Array.from(navigation.querySelectorAll('[data-step-target]'));
        const progress = document.querySelector('[data-step-progress]');
        const activeStepInput = form.querySelector('[data-active-step]');
        const steps = panels.map((panel) => panel.dataset.formStep);

        const formatDateValue = (date) => {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        };
        const parseDateValue = (value) => {
            const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
            if (!match) {
                return null;
            }

            const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
            return formatDateValue(date) === value ? date : null;
        };
        const formatDateLabel = (date) => new Intl.DateTimeFormat('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        }).format(date);

        const initializeCalendarPicker = (picker) => {
            const dateInput = picker.querySelector('[data-calendar-input]');
            const displayInput = picker.querySelector('[data-calendar-display]');
            const trigger = picker.querySelector('[data-calendar-trigger]');
            const control = picker.querySelector('.date-control');
            const calendar = picker.querySelector('[data-calendar-popover]');
            const monthLabel = picker.querySelector('[data-calendar-month]');
            const periodSelector = picker.querySelector('[data-calendar-period-selector]');
            const monthSelect = picker.querySelector('[data-calendar-month-select]');
            const yearSelect = picker.querySelector('[data-calendar-year-select]');
            const weekdays = picker.querySelector('.date-weekdays');
            const dayGrid = picker.querySelector('[data-calendar-days]');
            const nextMonthButton = picker.querySelector('[data-calendar-next]');
            const calendarError = picker.querySelector('[data-calendar-error]');
            const maxDate = picker.dataset.maxDate || '';
            const today = new Date();
            const selectedDate = parseDateValue(dateInput.value);
            if (selectedDate) {
                displayInput.value = formatDateLabel(selectedDate);
            }
            let visibleMonth = new Date(
                selectedDate?.getFullYear() ?? today.getFullYear(),
                selectedDate?.getMonth() ?? today.getMonth(),
                1
            );
            const maximumYear = maxDate
                ? parseDateValue(maxDate).getFullYear()
                : today.getFullYear() + 20;
            const minimumYear = Math.min(1900, selectedDate?.getFullYear() ?? 1900);

            for (let month = 0; month < 12; month += 1) {
                const option = document.createElement('option');
                option.value = String(month);
                option.textContent = new Intl.DateTimeFormat('en-US', { month: 'long' })
                    .format(new Date(2000, month, 1));
                monthSelect.append(option);
            }

            for (let year = maximumYear; year >= minimumYear; year -= 1) {
                const option = document.createElement('option');
                option.value = String(year);
                option.textContent = String(year);
                yearSelect.append(option);
            }

            picker.classList.add('calendar-enhanced');

            const setExpanded = (expanded) => {
                trigger.setAttribute('aria-expanded', String(expanded));
                displayInput.setAttribute('aria-expanded', String(expanded));
            };
            const setPeriodSelectorVisible = (visible) => {
                periodSelector.hidden = !visible;
                weekdays.hidden = visible;
                dayGrid.hidden = visible;
                monthLabel.setAttribute('aria-expanded', String(visible));
                if (visible) {
                    monthSelect.value = String(visibleMonth.getMonth());
                    yearSelect.value = String(visibleMonth.getFullYear());
                    monthSelect.focus();
                }
            };
            const closeCalendar = (returnFocus = false) => {
                setPeriodSelectorVisible(false);
                calendar.hidden = true;
                setExpanded(false);
                if (returnFocus) {
                    trigger.focus();
                }
            };
            const renderCalendar = () => {
                const year = visibleMonth.getFullYear();
                const month = visibleMonth.getMonth();
                monthLabel.textContent = new Intl.DateTimeFormat('en-US', {
                    month: 'long',
                    year: 'numeric',
                }).format(visibleMonth);
                monthSelect.value = String(month);
                yearSelect.value = String(year);
                dayGrid.replaceChildren();

                const firstWeekday = new Date(year, month, 1).getDay();
                const daysInMonth = new Date(year, month + 1, 0).getDate();
                for (let index = 0; index < firstWeekday; index += 1) {
                    dayGrid.append(document.createElement('span'));
                }

                for (let day = 1; day <= daysInMonth; day += 1) {
                    const date = new Date(year, month, day);
                    const value = formatDateValue(date);
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = String(day);
                    button.dataset.calendarDate = value;
                    button.setAttribute('aria-label', new Intl.DateTimeFormat('en-US', {
                        dateStyle: 'full',
                    }).format(date));
                    button.setAttribute('aria-pressed', String(dateInput.value === value));
                    button.disabled = Boolean(maxDate && value > maxDate);
                    button.classList.toggle('is-selected', dateInput.value === value);
                    button.classList.toggle('is-today', value === formatDateValue(today));
                    dayGrid.append(button);
                }

                const firstOfNextMonth = new Date(year, month + 1, 1);
                const lastVisibleDate = formatDateValue(new Date(year, month + 1, 0));
                nextMonthButton.disabled = Boolean(maxDate && lastVisibleDate >= maxDate)
                    && firstOfNextMonth > new Date(`${maxDate}T00:00:00`);
            };
            const openCalendar = () => {
                const currentValue = parseDateValue(dateInput.value);
                if (currentValue) {
                    visibleMonth = new Date(currentValue.getFullYear(), currentValue.getMonth(), 1);
                }
                renderCalendar();
                calendar.hidden = false;
                setExpanded(true);
            };

            trigger.addEventListener('click', openCalendar);
            monthLabel.addEventListener('click', () => {
                setPeriodSelectorVisible(periodSelector.hidden);
            });
            const updateVisibleMonthFromSelectors = () => {
                visibleMonth = new Date(Number(yearSelect.value), Number(monthSelect.value), 1);
                renderCalendar();
            };
            monthSelect.addEventListener('change', updateVisibleMonthFromSelectors);
            yearSelect.addEventListener('change', updateVisibleMonthFromSelectors);
            picker.querySelector('[data-calendar-period-done]').addEventListener('click', () => {
                setPeriodSelectorVisible(false);
                monthLabel.focus();
            });
            control.addEventListener('click', (event) => {
                if (!event.target.closest('[data-calendar-trigger]')) {
                    openCalendar();
                }
            });
            picker.querySelector('[data-calendar-previous]').addEventListener('click', () => {
                visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
                renderCalendar();
            });
            nextMonthButton.addEventListener('click', () => {
                if (!nextMonthButton.disabled) {
                    visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
                    renderCalendar();
                }
            });
            dayGrid.addEventListener('click', (event) => {
                const dayButton = event.target.closest('[data-calendar-date]');
                if (!dayButton || dayButton.disabled) {
                    return;
                }

                dateInput.value = dayButton.dataset.calendarDate;
                displayInput.value = formatDateLabel(parseDateValue(dateInput.value));
                calendarError.hidden = true;
                picker.classList.remove('has-error');
                dateInput.dispatchEvent(new Event('input', { bubbles: true }));
                dateInput.dispatchEvent(new Event('change', { bubbles: true }));
                closeCalendar();
                displayInput.focus();
            });
            calendar.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    if (!periodSelector.hidden) {
                        setPeriodSelectorVisible(false);
                        monthLabel.focus();
                    } else {
                        closeCalendar(true);
                    }
                }
            });
            dateInput.addEventListener('change', renderCalendar);
            document.addEventListener('click', (event) => {
                if (!picker.contains(event.target)) {
                    closeCalendar();
                }
            });
        };
        Array.from(form.querySelectorAll('[data-calendar-picker]')).forEach(initializeCalendarPicker);

        const previousEmploymentContainer = form.querySelector('[data-previous-employment-entries]');
        if (previousEmploymentContainer) {
            const previousEmploymentCount = form.querySelector('[data-previous-employment-count]');
            const previousEmploymentTemplate = form.querySelector('[data-previous-employment-template]');
            const previousEmploymentValues = @json($oldPreviousEmployments);
            const validationErrors = @json($errors->getMessages());
            const previousEmploymentEntries = [];
            const maximumPreviousEmployments = 50;

            const createPreviousEmploymentEntry = (index, values = {}) => {
                const entry = previousEmploymentTemplate.content.firstElementChild.cloneNode(true);
                const entryNumber = index + 1;
                entry.querySelector('[data-previous-employment-heading]').textContent = `Previous Organization ${entryNumber}`;

                entry.querySelectorAll('[data-entry-field]').forEach((field) => {
                    const fieldName = field.dataset.entryField;
                    const inputName = `previous_employments[${index}][${fieldName}]`;
                    const fieldId = `previous_employment_${index}_${fieldName}`;
                    const datePicker = field.closest('[data-calendar-picker]');
                    const value = values && typeof values === 'object' ? values[fieldName] : '';

                    field.name = inputName;
                    if (datePicker) {
                        const displayInput = datePicker.querySelector('[data-calendar-display]');
                        const trigger = datePicker.querySelector('[data-calendar-trigger]');
                        const calendar = datePicker.querySelector('[data-calendar-popover]');
                        const periodTrigger = datePicker.querySelector('[data-calendar-month]');
                        const periodSelector = datePicker.querySelector('[data-calendar-period-selector]');

                        displayInput.id = `${fieldId}_display`;
                        displayInput.setAttribute('aria-controls', `${fieldId}_calendar`);
                        trigger.setAttribute('aria-label', `Choose ${fieldName === 'start_date' ? 'employment start' : 'employment end'} date`);
                        trigger.setAttribute('aria-controls', `${fieldId}_calendar`);
                        calendar.id = `${fieldId}_calendar`;
                        calendar.setAttribute('aria-label', `Choose ${fieldName === 'start_date' ? 'employment start' : 'employment end'} date`);
                        periodTrigger.setAttribute('aria-controls', `${fieldId}_period_selector`);
                        periodSelector.id = `${fieldId}_period_selector`;
                        field.value = typeof value === 'string' ? value : '';
                        entry.querySelector(`[data-entry-label="${fieldName}"]`).htmlFor = displayInput.id;
                    } else {
                        field.id = fieldId;
                        if (field instanceof HTMLTextAreaElement) {
                            field.value = typeof value === 'string' ? value : '';
                        } else {
                            field.value = typeof value === 'string' || typeof value === 'number' ? value : '';
                        }
                        entry.querySelector(`[data-entry-label="${fieldName}"]`).htmlFor = fieldId;
                    }

                    const error = entry.querySelector(`[data-entry-error="${fieldName}"]`)
                        || datePicker?.querySelector('[data-calendar-error]');
                    const messages = validationErrors[`previous_employments.${index}.${fieldName}`];
                    if (error && Array.isArray(messages) && messages.length > 0) {
                        error.textContent = messages[0];
                        error.hidden = false;
                    }
                });

                previousEmploymentContainer.append(entry);
                entry.querySelectorAll('[data-calendar-picker]').forEach(initializeCalendarPicker);

                return entry;
            };

            const syncPreviousEmploymentEntries = () => {
                const requestedCount = Number.parseInt(previousEmploymentCount.value, 10);
                if (!Number.isInteger(requestedCount)) {
                    return;
                }

                const desiredCount = Math.max(1, Math.min(requestedCount, maximumPreviousEmployments));
                if (requestedCount > maximumPreviousEmployments) {
                    previousEmploymentCount.value = String(maximumPreviousEmployments);
                }

                while (previousEmploymentEntries.length < desiredCount) {
                    const index = previousEmploymentEntries.length;
                    const entry = createPreviousEmploymentEntry(index, previousEmploymentValues[index]);
                    previousEmploymentEntries.push(entry);
                }

                previousEmploymentEntries.forEach((entry, index) => {
                    const isVisible = index < desiredCount;
                    entry.hidden = !isVisible;
                    entry.querySelectorAll('input, select, textarea').forEach((field) => {
                        field.disabled = !isVisible;
                    });
                });
            };

            previousEmploymentCount.addEventListener('input', syncPreviousEmploymentEntries);
            previousEmploymentCount.addEventListener('change', syncPreviousEmploymentEntries);
            const initialPreviousEmploymentCount = Number.parseInt(previousEmploymentCount.value, 10)
                || previousEmploymentValues.length
                || 1;
            previousEmploymentCount.value = String(Math.max(
                1,
                Math.min(initialPreviousEmploymentCount, maximumPreviousEmployments)
            ));
            syncPreviousEmploymentEntries();
        }

        form.addEventListener('input', (event) => {
            const field = event.target.closest('[data-digits-only]');
            if (field) {
                const maxDigits = Number(field.dataset.maxDigits);
                field.value = field.value.replace(/\D/g, '').slice(
                    0,
                    Number.isInteger(maxDigits) && maxDigits > 0 ? maxDigits : undefined
                );
            }
        });

        const activateStep = (step, focusHeading = false) => {
            const activeIndex = steps.indexOf(step);
            if (activeIndex < 0) {
                return;
            }

            panels.forEach((panel) => {
                panel.hidden = panel.dataset.formStep !== step;
            });
            tabs.forEach((tab) => {
                const isActive = tab.dataset.stepTarget === step;
                tab.classList.toggle('active', isActive);
                if (isActive) {
                    tab.setAttribute('aria-current', 'step');
                } else {
                    tab.removeAttribute('aria-current');
                }
            });

            activeStepInput.value = step;
            progress.textContent = `Step ${activeIndex + 1} of ${steps.length}`;

            if (focusHeading) {
                const heading = panels[activeIndex].querySelector('h2');
                heading.setAttribute('tabindex', '-1');
                heading.focus({ preventScroll: true });
                navigation.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        const findInvalidField = (panel) => Array.from(
            panel.querySelectorAll('input, select, textarea')
        ).find((field) => !field.disabled && (
            !field.checkValidity()
            || (
                field.matches('[data-calendar-display]')
                && !field.closest('[data-calendar-picker]').querySelector('[data-calendar-input]').value
            )
        ));
        const reportInvalidField = (field) => {
            if (field.matches('[data-calendar-display]')) {
                const picker = field.closest('[data-calendar-picker]');
                picker.classList.add('has-error');
                picker.querySelector('[data-calendar-error]').hidden = false;
                field.focus();

                return;
            }

            field.reportValidity();
        };

        navigation.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-step-target]');
            if (tab) {
                activateStep(tab.dataset.stepTarget, true);
            }
        });

        form.addEventListener('click', (event) => {
            const nextButton = event.target.closest('[data-next-step]');
            const previousButton = event.target.closest('[data-previous-step]');
            const currentIndex = steps.indexOf(activeStepInput.value);

            if (nextButton) {
                const invalidField = findInvalidField(panels[currentIndex]);
                if (invalidField) {
                    reportInvalidField(invalidField);
                    return;
                }
                activateStep(steps[currentIndex + 1], true);
            }

            if (previousButton) {
                activateStep(steps[currentIndex - 1], true);
            }
        });

        form.addEventListener('submit', (event) => {
            for (const panel of panels) {
                const invalidField = findInvalidField(panel);
                if (invalidField) {
                    event.preventDefault();
                    activateStep(panel.dataset.formStep, true);
                    reportInvalidField(invalidField);
                    return;
                }
            }
        });

        const errorPanel = panels.find((panel) => panel.querySelector('.error:not([hidden])'));
        const requestedStep = errorPanel?.dataset.formStep || form.dataset.initialStep;
        activateStep(steps.includes(requestedStep) ? requestedStep : steps[0]);
    })();
</script>
</body>
</html>
