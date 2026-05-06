<?php
// ============================================================
//  student_academic_helper.php
//  Student department / program catalog helpers
//  Also includes event audience compatibility helpers below.
// ============================================================

if (!function_exists('student_academic_catalog')) {
    /**
     * Return the supported CTU department/program catalog.
     *
     * The values here drive the profile page selects and the
     * event audience selects in admin/organizer forms.
     */
    function student_academic_catalog(): array
    {
        return [
            'COT' => [
                'label' => 'COT - College of Technology',
                'programs' => [
                    'BSIT' => 'BSIT - Information Technology',
                    'BSMX' => 'BSMx - Mechatronics',
                    'BIT-COMPUTER-TECHNOLOGY' => 'BIT - Computer Technology',
                    'BIT-DRAFTING-TECHNOLOGY' => 'BIT - Drafting Technology',
                    'BIT-ELECTRICAL-TECHNOLOGY' => 'BIT - Electrical Technology',
                    'BIT-ELECTRONICS-TECHNOLOGY' => 'BIT - Electronics Technology',
                ],
            ],
            'CEAS' => [
                'label' => 'CEAS - College of Education',
                'programs' => [
                    'BEED' => 'BEEd - Elementary Education',
                    'BTLED-HOME-ECONOMICS' => 'BTLEd - Home Economics',
                    'BSED-MATHEMATICS' => 'BSEd - Mathematics',
                    'BSED-SCIENCE' => 'BSEd - Science',
                    'BSED-ENGLISH' => 'BSEd - English',
                    'BSED-SOCIAL-STUDIES' => 'BSEd - Social Studies',
                    'DPE' => 'DPE - Professional Education',
                ],
            ],
            'CME' => [
                'label' => 'CME - College of Management and Entrepreneurship',
                'programs' => [
                    'BSHM' => 'BSHM - Hospitality Management',
                    'BSTM' => 'BSTM - Tourism Management',
                    'BSBA-MARKETING' => 'BSBA - Marketing Management',
                ],
            ],
            'COE' => [
                'label' => 'COE - College of Engineering',
                'programs' => [
                    'BSIE' => 'BSIE - Industrial Engineering',
                    'BSME' => 'BSME - Mechanical Engineering',
                    'BSCE' => 'BSCE - Civil Engineering',
                    'BSEE' => 'BSEE - Electrical Engineering',
                    'BSCPE' => 'BSCpE - Computer Engineering',
                ],
            ],
        ];
    }
}

if (!function_exists('student_academic_catalog_json')) {
    function student_academic_catalog_json(): string
    {
        return json_encode(student_academic_catalog(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}

if (!function_exists('student_department_options')) {
    function student_department_options(): array
    {
        $options = [];
        foreach (student_academic_catalog() as $code => $meta) {
            $options[$code] = (string) ($meta['label'] ?? $code);
        }
        return $options;
    }
}

if (!function_exists('student_department_code')) {
    function student_department_code(string $department): string
    {
        $department = strtoupper(trim($department));
        if ($department === '') {
            return '';
        }

        if (array_key_exists($department, student_academic_catalog())) {
            return $department;
        }

        foreach (student_department_options() as $code => $label) {
            if (strtoupper(trim($label)) === $department) {
                return $code;
            }
        }

        return $department;
    }
}

if (!function_exists('student_department_label')) {
    function student_department_label(string $department): string
    {
        $department = student_department_code($department);
        if ($department === '') {
            return '';
        }

        $options = student_department_options();
        return $options[$department] ?? $department;
    }
}

if (!function_exists('student_department_is_valid')) {
    function student_department_is_valid(string $department): bool
    {
        return student_department_code($department) !== '';
    }
}

if (!function_exists('student_program_options')) {
    function student_program_options(string $department): array
    {
        $department = student_department_code($department);
        $catalog = student_academic_catalog();
        if (!isset($catalog[$department])) {
            return [];
        }

        return $catalog[$department]['programs'] ?? [];
    }
}

if (!function_exists('student_program_code')) {
    function student_program_code(string $department, string $program): string
    {
        $department = student_department_code($department);
        $program = strtoupper(trim($program));
        if ($department === '' || $program === '') {
            return '';
        }

        $programs = student_program_options($department);
        if (array_key_exists($program, $programs)) {
            return $program;
        }

        foreach ($programs as $code => $label) {
            if (strtoupper(trim($label)) === $program) {
                return $code;
            }
        }

        return $program;
    }
}

if (!function_exists('student_program_label')) {
    function student_program_label(string $department, string $program): string
    {
        $department = student_department_code($department);
        $program = student_program_code($department, $program);
        if ($program === '') {
            return '';
        }

        $programs = student_program_options($department);
        return $programs[$program] ?? $program;
    }
}

if (!function_exists('student_program_is_valid')) {
    function student_program_is_valid(string $department, string $program): bool
    {
        $department = student_department_code($department);
        $program = student_program_code($department, $program);
        if ($department === '' || $program === '') {
            return false;
        }

        $programs = student_program_options($department);
        return array_key_exists($program, $programs);
    }
}

// ============================================================
//  event_audience helpers
// ============================================================

if (!function_exists('event_audience_scope_options')) {
    function event_audience_scope_options(): array
    {
        return [
            'all'       => 'Open to all students',
            'department'=> 'Specific department only',
            'program'   => 'Specific program only',
        ];
    }
}

if (!function_exists('event_audience_scope_is_valid')) {
    function event_audience_scope_is_valid(string $scope): bool
    {
        return array_key_exists($scope, event_audience_scope_options());
    }
}

if (!function_exists('event_audience_normalize')) {
    /**
     * Normalize and validate audience settings.
     *
     * @return array{ok:bool, scope:string, department:?string, program:?string, error:string}
     */
    function event_audience_normalize(string $scope, ?string $department, ?string $program): array
    {
        $scope = event_audience_scope_is_valid($scope) ? $scope : 'all';
        $department = student_department_code((string) $department);
        $program = student_program_code($department, (string) $program);

        if ($scope === 'all') {
            return ['ok' => true, 'scope' => 'all', 'department' => null, 'program' => null, 'error' => ''];
        }

        if ($scope === 'department') {
            if ($department === '' || !student_department_is_valid($department)) {
                return ['ok' => false, 'scope' => $scope, 'department' => null, 'program' => null, 'error' => 'Please choose a valid department.'];
            }

            return ['ok' => true, 'scope' => 'department', 'department' => $department, 'program' => null, 'error' => ''];
        }

        if ($department === '' || !student_department_is_valid($department)) {
            return ['ok' => false, 'scope' => $scope, 'department' => null, 'program' => null, 'error' => 'Please choose a valid department.'];
        }
        if ($program === '' || !student_program_is_valid($department, $program)) {
            return ['ok' => false, 'scope' => $scope, 'department' => null, 'program' => null, 'error' => 'Please choose a valid program for the selected department.'];
        }

        return ['ok' => true, 'scope' => 'program', 'department' => $department, 'program' => $program, 'error' => ''];
    }
}

if (!function_exists('event_audience_label')) {
    function event_audience_label(string $scope, ?string $department = null, ?string $program = null): string
    {
        $scope = strtolower(trim($scope));
        if ($scope === '' || $scope === 'all' || $scope === 'all students' || $scope === 'open to all students' || $scope === 'public' || $scope === 'everyone') {
            return 'All students';
        }
        if ($scope === 'department') {
            return student_department_label((string) $department) ?: 'Specific department';
        }
        if ($scope === 'program') {
            $dept_label = student_department_label((string) $department);
            $prog_label = student_program_label((string) $department, (string) $program);
            if ($dept_label && $prog_label) {
                return $dept_label . ' / ' . $prog_label;
            }
            return $prog_label ?: ($dept_label ?: 'Specific program');
        }
        return 'All students';
    }
}

if (!function_exists('event_audience_matches_student')) {
    /**
     * Check whether the logged-in student can register for the event.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $student
     */
    function event_audience_matches_student(array $event, array $student): bool
    {
        $scope = strtolower(trim((string) ($event['audience_scope'] ?? 'all')));
        if ($scope === '' || $scope === 'all' || $scope === 'all students' || $scope === 'open to all students' || $scope === 'public' || $scope === 'everyone') {
            return true;
        }

        $student_department = student_department_code((string) ($student['department'] ?? ''));
        $student_program = student_program_code($student_department, (string) ($student['program'] ?? ''));
        $event_department = student_department_code((string) ($event['audience_department'] ?? ''));
        $event_program = student_program_code($event_department, (string) ($event['audience_program'] ?? ''));

        if ($scope === 'department') {
            return $student_department !== '' && $student_department === $event_department;
        }

        if ($scope === 'program') {
            return $student_department !== ''
                && $student_program !== ''
                && $student_department === $event_department
                && $student_program === $event_program;
        }

        return true;
    }
}

if (!function_exists('event_audience_reason')) {
    /**
     * Return a friendly message when a student cannot register.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $student
     */
    function event_audience_reason(array $event, array $student): string
    {
        $scope = strtolower(trim((string) ($event['audience_scope'] ?? 'all')));
        if ($scope === '' || $scope === 'all' || $scope === 'all students' || $scope === 'open to all students' || $scope === 'public' || $scope === 'everyone') {
            return '';
        }

        $required = event_audience_label(
            $scope,
            $event['audience_department'] ?? null,
            $event['audience_program'] ?? null
        );

        $student_department = student_department_code((string) ($student['department'] ?? ''));
        $student_program = student_program_code($student_department, (string) ($student['program'] ?? ''));
        if ($student_department === '' && $student_program === '') {
            return 'Your account does not have a department or program set yet, so you cannot register for this event.';
        }

        return 'This event is limited to ' . $required . '.';
    }
}
